<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Nowo\PollKitBundle\Application\PollEffects;
use Nowo\PollKitBundle\Domain\Audit\PollAuditRecord;
use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\Tally;
use Nowo\PollKitBundle\Domain\Port\PollAuditSinkInterface;
use Nowo\PollKitBundle\Domain\Port\TallyCacheInterface;
use Nowo\PollKitBundle\Domain\Port\WriteRunnerInterface;
use Nowo\PollKitBundle\Tests\Fixtures\Application\RecordingLogger;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use RuntimeException;
use stdClass;
use Symfony\Component\Clock\MockClock;

/**
 * QPA-12: effects run through the runner's after-commit hand-over, and a failing listener, sink or cache is logged
 * with its class only, never thrown (the write is already committed).
 */
final class PollEffectsTest extends TestCase
{
    public function testFailuresAfterTheCommitAreLoggedNotThrown(): void
    {
        $writer = new class implements WriteRunnerInterface {
            public int $held = 0;

            public function write(callable $work): mixed
            {
                return $work();
            }

            public function afterCommit(callable $work): void
            {
                ++$this->held;
                $work();
            }
        };
        $sink = new class implements PollAuditSinkInterface {
            public function record(PollAuditRecord $record): void
            {
                throw new RuntimeException('sink down');
            }
        };
        $events = new class implements EventDispatcherInterface {
            public function dispatch(object $event): object
            {
                throw new RuntimeException('listener down');
            }
        };
        $cache = new class implements TallyCacheInterface {
            public function get(PollId $poll, int $version): ?Tally
            {
                return null;
            }

            public function put(Tally $tally, int $version): void
            {
            }

            public function forget(PollId $poll): void
            {
                throw new RuntimeException('cache down');
            }
        };
        $logger  = new RecordingLogger();
        $effects = new PollEffects($sink, new MockClock(new DateTimeImmutable('2026-12-13 10:00:00')), $writer, $events, $cache, $logger);
        $poll    = new PollId('00000000-0000-4000-8000-000000000001');

        $effects->dispatch(new stdClass());
        $effects->audit('poll.close', new ActorRef('owner', Channel::Web), null, $poll);
        $effects->forgetTally($poll);

        self::assertSame(3, $writer->held);
        self::assertSame([
            'Poll kit after-commit effect failed; the write is committed.',
            'Poll kit after-commit effect failed; the write is committed.',
            'Poll kit could not evict a cached tally.',
            'Poll kit could not evict a cached tally.',
        ], array_map(static fn (array $r): string => $r['message'], $logger->records));
        self::assertSame(['effect' => 'event', 'exception' => RuntimeException::class], $logger->records[0]['context']);

        // Without a dispatcher, cache or logger nothing fails.
        (new PollEffects($sink, new MockClock(), $writer))->forgetTally($poll);
        (new PollEffects($sink, new MockClock(), $writer))->dispatch(new stdClass());
    }
}
