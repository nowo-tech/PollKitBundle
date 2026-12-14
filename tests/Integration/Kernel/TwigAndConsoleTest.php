<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Integration\Kernel;

use DateTimeImmutable;
use Nowo\PollKitBundle\Application\Command\CreatePoll;
use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Enum\OptionKind;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\OptionInput;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Infrastructure\Symfony\Command\VoterForgetCommand;
use Nowo\PollKitBundle\Tests\Fixtures\Host\AccessListener;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

use function preg_replace;

/**
 * The Twig functions and UX components on a host page (with and without the pages) and the console commands.
 */
final class TwigAndConsoleTest extends KernelTestCase
{
    private function listener(): AccessListener
    {
        $listener = $this->container()->get('test.access_listener');
        self::assertInstanceOf(AccessListener::class, $listener);

        return $listener;
    }

    private function poll(string $subject = 'plan-1', bool $draft = false, ?DateTimeImmutable $closesAt = null): PollId
    {
        $this->listener()->grant = ['owner'];
        $id                      = $this->operations()->create(new CreatePoll(new SubjectRef('app.plan', $subject), 'Where do we eat?', [OptionInput::text('Pizza'), OptionInput::text('Sushi')], OptionKind::Text, closesAt: $closesAt, draft: $draft), new ActorRef('owner', Channel::Host));
        $this->listener()->grant = [];

        return $id;
    }

    private function page(?string $user, string $query = ''): string
    {
        self::assertNotNull($this->kernel);
        $client = $this->kernel->getContainer()->get('test.client');
        self::assertInstanceOf(KernelBrowser::class, $client);
        $client->disableReboot();
        $client->setServerParameters($user === null ? [] : ['PHP_AUTH_USER' => $user, 'PHP_AUTH_PW' => 'x']);
        $client->request('GET', '/host/app.plan/plan-1' . $query);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        return (string) $client->getResponse()->getContent();
    }

    public function testFunctionsAndComponentsWithThePages(): void
    {
        $this->boot([], ['ui' => true]);
        $id    = $this->poll();
        $other = $this->poll('plan-2');
        $draft = $this->poll(draft: true);

        foreach (['', '?component=1'] as $mode) {
            $owner = $this->page('owner', $mode);
            self::assertStringContainsString('<span id="can-create">yes</span>', $owner);
            self::assertStringContainsString('data-poll="' . $id->value . '"', $owner);
            self::assertStringContainsString('data-testid="poll-kit-open"', $owner, 'a draft offers open to managers');
            self::assertStringContainsString('href="/polls/app.plan/plan-1/new"', $owner);

            $alice = $this->page('alice', $mode);
            self::assertStringContainsString('<span id="can-create">no</span>', $alice);
            self::assertStringContainsString('data-testid="poll-kit-vote"', $alice);
            // owner 2026-12-14: drafts managers-only
            self::assertStringNotContainsString('data-poll="' . $draft->value . '"', $alice, 'members do not see a draft');

            $one = $this->page('alice', ($mode === '' ? '?' : $mode . '&') . 'poll=' . $id->value);
            self::assertStringContainsString('data-poll="' . $id->value . '"', $one);
            self::assertStringNotContainsString('data-poll="' . $other->value . '"', $this->page('alice', ($mode === '' ? '?' : $mode . '&') . 'poll=' . $other->value), 'a poll of another subject');
            self::assertStringNotContainsString('data-testid="poll-kit-card"', $this->page('alice', ($mode === '' ? '?' : $mode . '&') . 'poll=not-a-uuid'));
            self::assertStringNotContainsString('data-testid="poll-kit-card"', $this->page('carol', $mode), 'no view role');
            self::assertStringNotContainsString('data-testid="poll-kit-card"', $this->page(null, $mode), 'anonymous');
        }
    }

    public function testClosedPollOffersReopen(): void
    {
        $this->boot([], ['ui' => true]);
        $id                      = $this->poll();
        $this->listener()->grant = ['owner'];
        $this->operations()->close($id, new ActorRef('owner', Channel::Host));
        $this->listener()->grant = [];
        self::assertStringContainsString('data-testid="poll-kit-reopen"', $this->page('owner'));
    }

    public function testFunctionsWithoutThePagesAreReadOnly(): void
    {
        $this->boot([], ['twig' => true, 'security' => true]);
        $this->poll();
        $html = $this->page('alice');
        self::assertStringContainsString('data-testid="poll-kit-card"', $html);
        self::assertStringNotContainsString('data-testid="poll-kit-vote"', $html);
        self::assertStringNotContainsString('/polls/', $html);
    }

    public function testAnonymousReadersWhenAllowed(): void
    {
        $this->boot(['security' => ['allow_unauthenticated' => true]], ['ui' => true]);
        $this->poll();
        $this->listener()->grant = ['system'];
        self::assertStringContainsString('data-testid="poll-kit-card"', $this->page(null));
        self::assertStringNotContainsString('data-testid="poll-kit-vote"', $this->page(null), 'never voting without an actor');
    }

    public function testCardSurvivesVotersRefusedMidRender(): void
    {
        $this->boot([], ['ui' => true]);
        $id                      = $this->poll();
        $this->listener()->grant = ['alice'];
        $this->operations()->vote($id, [$this->queries()->show($id, new ActorRef('alice', Channel::Host))->poll->options[0]->id], new ActorRef('alice', Channel::Host));
        $this->listener()->grant = [];
        $this->listener()->reset();
        $this->listener()->denyFrom = ['view_voters' => 2];
        $html                       = $this->page('alice', '?poll=' . $id->value);
        self::assertStringContainsString('data-votes="1"', $html);
        self::assertStringNotContainsString('data-testid="poll-kit-voters"', $html);
    }

    public function testAnonymousOnePollAndCardsRefusedMidList(): void
    {
        $this->boot([], ['ui' => true]);
        $id = $this->poll();
        self::assertStringNotContainsString('data-testid="poll-kit-card"', $this->page(null, '?poll=' . $id->value));
        $this->poll();
        $this->listener()->reset();
        $this->listener()->denyFrom = ['view' => 2];
        $html                       = $this->page('alice');
        self::assertStringContainsString('data-testid="poll-kit-subject-polls"', $html);
        self::assertStringNotContainsString('data-testid="poll-kit-card"', $html, 'cards refused after the list check are left out');
    }

    public function testCommands(): void
    {
        $this->boot();
        $due                     = $this->poll(closesAt: new DateTimeImmutable('2026-12-13 11:00 UTC'));
        $this->listener()->grant = ['alice'];
        $this->operations()->vote($due, [$this->queries()->show($due, new ActorRef('alice', Channel::Host))->poll->options[0]->id], new ActorRef('alice', Channel::Host));
        $this->listener()->grant = [];
        $clock                   = $this->container()->get('clock');
        self::assertInstanceOf(MockClock::class, $clock);
        $clock->modify('+2 hours');

        self::assertSame(Command::SUCCESS, $this->command('nowo:poll-kit:close-due')->execute([]));

        $forget = $this->command('nowo:poll-kit:voter:forget');
        self::assertSame(Command::INVALID, $forget->execute(['voter' => '']));
        $forget->setInputs(['no']);
        self::assertSame(Command::FAILURE, $forget->execute(['voter' => 'alice']));
        self::assertSame(Command::SUCCESS, $forget->execute(['voter' => 'alice', '--yes' => true]));
        self::assertStringContainsString('1 ballot(s) anonymised', $forget->getDisplay());
        // QPA-13: a listener keeping part of the data makes the erasure incomplete: warning and a distinct exit code.
        $this->listener()->deny = ['system'];
        self::assertSame(VoterForgetCommand::EXIT_INCOMPLETE, $forget->execute(['voter' => 'owner', '--yes' => true]));
        self::assertStringContainsString('The erasure is not complete.', (string) preg_replace('/\s+/', ' ', $forget->getDisplay()));
        $this->listener()->deny = [];

        $purge = $this->command('nowo:poll-kit:purge-subject');
        self::assertSame(Command::INVALID, $purge->execute(['kind' => 'Bad Kind', 'id' => 'x']));
        self::assertSame(Command::FAILURE, $purge->execute(['kind' => 'app.plan', 'id' => 'plan-1'], ['interactive' => false]));
        $this->listener()->deny = ['system'];
        self::assertSame(Command::FAILURE, $purge->execute(['kind' => 'app.plan', 'id' => 'plan-1', '--yes' => true]));
        $this->listener()->deny = [];
        $purge->setInputs(['yes']);
        self::assertSame(Command::SUCCESS, $purge->execute(['kind' => 'app.plan', 'id' => 'plan-1']));
        self::assertStringContainsString('1 poll(s) and 1 ballot(s) deleted', $purge->getDisplay());
    }

    private function command(string $name): CommandTester
    {
        self::assertNotNull($this->kernel);

        return new CommandTester((new Application($this->kernel))->find($name));
    }
}
