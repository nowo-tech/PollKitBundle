<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Integration\Kernel;

use Nowo\PollKitBundle\Application\Command\CreatePoll;
use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Enum\VoterVisibility;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\OptionInput;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Tests\Fixtures\Host\AccessListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

use function gc_collect_cycles;
use function memory_get_usage;
use function preg_replace;

/**
 * REQ-RUNTIME-002 / -003 (FrankenPHP worker, kernel reset off): one booted container answers 300 requests of three
 * users through `http_kernel` directly (no `services_resetter`). Each page shows the viewer's own ballot only, the
 * hidden poll never names a voter, the role decisions never leak between users and memory stays flat.
 */
final class WorkerTest extends KernelTestCase
{
    private const ITERATIONS = 300;

    private const WARM_UP = 60;

    public function testOneContainerServesEveryUserWithoutLeaks(): void
    {
        $this->boot([], ['ui' => true, 'no_debug' => true]);
        $listener = $this->container()->get('test.access_listener');
        self::assertInstanceOf(AccessListener::class, $listener);
        $subject         = new SubjectRef('app.plan', 'plan-1');
        $listener->grant = ['owner', 'alice', 'bob'];
        $public          = $this->operations()->create(new CreatePoll($subject, 'Where?', [OptionInput::text('Pizza'), OptionInput::text('Sushi')]), new ActorRef('owner', Channel::Host));
        $hidden          = $this->operations()->create(new CreatePoll($subject, 'Who pays?', [OptionInput::text('Me'), OptionInput::text('You')], voterVisibility: VoterVisibility::Hidden), new ActorRef('owner', Channel::Host));
        foreach (['alice' => 0, 'bob' => 1] as $voter => $index) {
            foreach ([$public, $hidden] as $id) {
                $actor = new ActorRef($voter, Channel::Host);
                $this->operations()->vote($id, [$this->queries()->show($id, $actor)->poll->options[$index]->id], $actor);
            }
        }
        $listener->grant = [];
        $kernel          = $this->kernel?->getContainer()->get('http_kernel');
        self::assertInstanceOf(HttpKernelInterface::class, $kernel);

        $baseline = 0;
        for ($i = 0; $i < self::ITERATIONS; ++$i) {
            if ($i === self::WARM_UP) {
                gc_collect_cycles();
                $baseline = memory_get_usage();
            }
            $user = ['alice', 'bob', 'carol'][$i % 3];
            if ($user === 'carol') {
                self::assertSame(404, $this->get($kernel, '/polls/app.plan/plan-1/' . $public->value, $user)->getStatusCode(), 'iteration ' . $i);
                continue;
            }
            $html = (string) $this->get($kernel, '/polls/app.plan/plan-1/' . $hidden->value, $user)->getContent();
            $mine = $user === 'alice' ? 'Me' : 'You';
            self::assertStringContainsString('data-testid="poll-kit-voted"', $html, 'iteration ' . $i);
            // Random CSRF tokens / nonces may contain the other name by chance: compare the text without attribute values.
            $text = (string) preg_replace('/="[^"]*"/', '=""', $html);
            self::assertDoesNotMatchRegularExpression('/\\b' . ($user === 'alice' ? 'bob' : 'alice') . '\\b/', $text, 'iteration ' . $i . ': no other voter on a hidden poll');
            self::assertStringContainsString($mine, $html);
            $html = (string) $this->get($kernel, '/polls/app.plan/plan-1/' . $public->value, $user)->getContent();
            self::assertStringContainsString('data-testid="poll-kit-voters"', $html, 'iteration ' . $i . ': public poll names voters');
            self::assertStringContainsString('data-votes="1"', $html, 'iteration ' . $i);
        }
        gc_collect_cycles();
        self::assertLessThan(3 * 1024 * 1024, memory_get_usage() - $baseline, 'flat memory without a kernel reset');
    }

    private function get(HttpKernelInterface $kernel, string $path, string $user): Response
    {
        return $kernel->handle(Request::create($path, 'GET', [], [], [], ['PHP_AUTH_USER' => $user, 'PHP_AUTH_PW' => 'x']));
    }
}
