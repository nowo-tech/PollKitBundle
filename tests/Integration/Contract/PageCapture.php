<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Integration\Contract;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use LogicException;
use Nowo\PollKitBundle\Application\Command\CreatePoll;
use Nowo\PollKitBundle\Application\PollOperations;
use Nowo\PollKitBundle\Application\PollQueries;
use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Enum\OptionKind;
use Nowo\PollKitBundle\Domain\Enum\ResultsVisibility;
use Nowo\PollKitBundle\Domain\Enum\VoterVisibility;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\ChoiceRule;
use Nowo\PollKitBundle\Domain\Model\OptionInput;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Tests\Fixtures\Host\AccessListener;
use Nowo\PollKitBundle\Tests\Fixtures\Kernel\RecordingTwig;
use Nowo\PollKitBundle\Tests\Integration\Kernel\TestKernel;
use Nowo\UiKitBundle\Test\PageFixture;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DependencyInjection\ContainerInterface;

use function sprintf;

/**
 * Builds the page contract fixtures from the real pages: a test kernel with the pages on renders every page over HTTP
 * (owner = manager, alice = voter, bob = member who has not voted) and {@see RecordingTwig} keeps the template and
 * the context the controller passed to Twig.
 */
final class PageCapture
{
    private const BASE = '/polls/app.plan/plan-1';

    private ContainerInterface $container;

    private KernelBrowser $client;

    private RecordingTwig $twig;

    private function __construct(private readonly TestKernel $kernel)
    {
    }

    /**
     * @return array<string, PageFixture>
     */
    public static function fixtures(): array
    {
        $capture = new self(new TestKernel(['page_size' => 2], ['ui' => true, 'record_pages' => true]));
        try {
            return $capture->run();
        } finally {
            $capture->kernel->shutdown();
        }
    }

    /**
     * @return array<string, PageFixture>
     */
    private function run(): array
    {
        $this->kernel->boot();
        $container = $this->kernel->getContainer()->get('test.service_container');
        $client    = $this->kernel->getContainer()->get('test.client');
        $manager   = $container instanceof ContainerInterface ? $container->get('doctrine.orm.entity_manager') : null;
        $twig      = $container instanceof ContainerInterface ? $container->get('test.recording_twig') : null;
        if (!$container instanceof ContainerInterface || !$client instanceof KernelBrowser || !$manager instanceof EntityManagerInterface || !$twig instanceof RecordingTwig) {
            throw new LogicException('The page capture needs the test container, client, entity manager and recording Twig.');
        }
        $this->twig      = $twig;
        $this->container = $container;
        $this->client    = $client;
        $this->client->disableReboot();
        $this->client->followRedirects(false);
        $tool    = new SchemaTool($manager);
        $classes = $manager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($classes);
        $tool->createSchema($classes);

        $closed = $this->poll(['Pizza', 'Sushi'], ResultsVisibility::AfterClose, VoterVisibility::Hidden);
        $this->vote($closed, 'alice', 1);
        $this->operations()->close($closed, new ActorRef('owner', Channel::Host));
        $hidden = $this->poll(['Monday', 'Tuesday'], ResultsVisibility::AfterVote, closesAt: new DateTimeImmutable('2026-12-20 18:00:00', new DateTimeZone('UTC')));
        $draft  = $this->poll(['Red', 'Blue'], draft: true);
        $open   = $this->poll(['Ham', 'Cheese', 'Olives'], choice: ChoiceRule::multiple(1, 2));
        $this->vote($open, 'alice', 0);
        $this->listener()->grant = [];

        return [
            'list'                          => $this->page('owner', self::BASE),
            'list (older polls)'            => $this->page('owner', self::BASE . '?before=' . $hidden->value),
            'list (empty)'                  => $this->page('alice', '/polls/app.plan/plan-2'),
            'create'                        => $this->page('owner', self::BASE . '/new'),
            'create (errors)'               => $this->createWithErrors(),
            'edit'                          => $this->page('owner', $this->path($draft, '/edit')),
            'edit (locked after a ballot)'  => $this->page('owner', $this->path($open, '/edit')),
            'show (manager, open, ballots)' => $this->page('owner', $this->path($open)),
            'show (manager, draft)'         => $this->page('owner', $this->path($draft)),
            'show (manager, closed)'        => $this->page('owner', $this->path($closed)),
            'show (voter, voted)'           => $this->page('alice', $this->path($open)),
            'show (member, results hidden)' => $this->page('bob', $this->path($hidden)),
            'show (member, closed, hidden)' => $this->page('bob', $this->path($closed)),
            'confirm withdraw'              => $this->page('alice', $this->path($open, '/withdraw')),
            'confirm open'                  => $this->page('owner', $this->path($draft, '/open')),
            'confirm close'                 => $this->page('owner', $this->path($open, '/close')),
            'confirm reopen'                => $this->page('owner', $this->path($closed, '/reopen')),
            'confirm reset'                 => $this->page('owner', $this->path($open, '/reset?return_to=' . self::BASE)),
            'confirm delete'                => $this->page('owner', $this->path($open, '/delete')),
        ];
    }

    /**
     * The fixture of the page a user gets.
     */
    private function page(string $user, string $path): PageFixture
    {
        $this->twig->clear();
        $this->as($user)->request('GET', $path);
        $status = $this->client->getResponse()->getStatusCode();
        $last   = $this->twig->last();
        if ($last === null || ($status !== 200 && $status !== 422)) {
            throw new LogicException(sprintf('GET %s as %s answered %d.', $path, $user, $status));
        }

        return new PageFixture($last['template'], $last['context']);
    }

    /**
     * The create form after a refused submission (422 with field errors).
     */
    private function createWithErrors(): PageFixture
    {
        $form = $this->as('owner')->request('GET', self::BASE . '/new')->filter('form')->form();
        $this->twig->clear();
        $this->client->submit($form, ['poll_kit_poll[question]' => 'Only one?', 'poll_kit_poll[options]' => 'Alone']);
        $last = $this->twig->last();
        if ($last === null || $this->client->getResponse()->getStatusCode() !== 422) {
            throw new LogicException('The refused create form did not answer 422.');
        }

        return new PageFixture($last['template'], $last['context']);
    }

    private function as(string $user): KernelBrowser
    {
        $this->client->setServerParameters(['PHP_AUTH_USER' => $user, 'PHP_AUTH_PW' => 'x']);

        return $this->client;
    }

    private function path(PollId $poll, string $suffix = ''): string
    {
        return self::BASE . '/' . $poll->value . $suffix;
    }

    /**
     * @param list<string> $labels
     */
    private function poll(array $labels, ResultsVisibility $results = ResultsVisibility::Always, VoterVisibility $voters = VoterVisibility::Public, ?ChoiceRule $choice = null, bool $draft = false, ?DateTimeImmutable $closesAt = null): PollId
    {
        $inputs = [];
        foreach ($labels as $label) {
            $inputs[] = OptionInput::text($label);
        }
        $this->listener()->grant = ['owner'];

        return $this->operations()->create(new CreatePoll(new SubjectRef('app.plan', 'plan-1'), 'Where do we eat?', $inputs, OptionKind::Text, $choice, 'Pick the places you like.', resultsVisibility: $results, voterVisibility: $voters, closesAt: $closesAt, draft: $draft), new ActorRef('owner', Channel::Host));
    }

    private function vote(PollId $id, string $voter, int $option): void
    {
        $this->listener()->grant = [$voter, 'owner'];
        $queries                 = $this->container->get(PollQueries::class);
        if (!$queries instanceof PollQueries) {
            throw new LogicException('No PollQueries.');
        }
        $options = $queries->show($id, new ActorRef($voter, Channel::Host))->poll->options;
        $this->operations()->vote($id, [$options[$option]->id], new ActorRef($voter, Channel::Host));
    }

    private function operations(): PollOperations
    {
        $operations = $this->container->get(PollOperations::class);
        if (!$operations instanceof PollOperations) {
            throw new LogicException('No PollOperations.');
        }

        return $operations;
    }

    private function listener(): AccessListener
    {
        $listener = $this->container->get('test.access_listener');
        if (!$listener instanceof AccessListener) {
            throw new LogicException('No access listener.');
        }

        return $listener;
    }
}
