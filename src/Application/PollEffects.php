<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Application;

use Nowo\PollKitBundle\Domain\Audit\PollAuditRecord;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Port\PollAuditSinkInterface;
use Nowo\PollKitBundle\Domain\Port\TallyCacheInterface;
use Nowo\PollKitBundle\Domain\Port\WriteRunnerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Side effects released after a write unit returned (contract sections 9.1 and 11): domain events (ids only), the
 * audit entry and the tally-cache eviction. Never called inside a unit, so a replayed or rolled-back attempt releases
 * nothing. They go through {@see WriteRunnerInterface::afterCommit()}: at once when the unit committed on its own,
 * after the host's outermost commit when the unit joined a host transaction (dropped if the host rolls back). A
 * failing listener or sink is logged, never thrown: the write is already committed (QPA-12).
 */
final readonly class PollEffects
{
    /**
     * Builds the effects.
     */
    public function __construct(
        private PollAuditSinkInterface $audit,
        private ClockInterface $clock,
        private WriteRunnerInterface $writer,
        private ?EventDispatcherInterface $events = null,
        private ?TallyCacheInterface $cache = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * Dispatches the events after the commit.
     */
    public function dispatch(object ...$events): void
    {
        foreach ($events as $event) {
            $this->release('event', function () use ($event): void {
                $this->events?->dispatch($event);
            });
        }
    }

    /**
     * Records an audit entry (ids and counts only) after the commit; the instant is taken now.
     *
     * @param array<string, bool|int|string> $context
     */
    public function audit(string $action, ActorRef $actor, ?SubjectRef $subject, ?PollId $poll, array $context = []): void
    {
        $record = new PollAuditRecord($action, $actor, $subject, $poll, $context, $this->clock->now());
        $this->release('audit', function () use ($record): void {
            $this->audit->record($record);
        });
    }

    /**
     * Forgets the cached tally of the poll now and again after the commit (a reader may cache the old tally meanwhile).
     */
    public function forgetTally(PollId $poll): void
    {
        $this->evict($poll);
        $this->release('cache', function () use ($poll): void {
            $this->evict($poll);
        });
    }

    /**
     * Evicts one tally; a failing cache is logged.
     */
    private function evict(PollId $poll): void
    {
        try {
            $this->cache?->forget($poll);
        } catch (Throwable $failure) {
            $this->logger?->error('Poll kit could not evict a cached tally.', ['exception' => $failure::class]);
        }
    }

    /**
     * Runs one effect after the commit; a failure is logged with its kind and class only.
     *
     * @param callable(): void $effect
     */
    private function release(string $kind, callable $effect): void
    {
        // @igor-ignore - afterCommit() runs the closure at once or holds it until the host commit; the queue is drained or emptied at every boundary.
        $this->writer->afterCommit(function () use ($kind, $effect): void {
            try {
                $effect();
            } catch (Throwable $failure) {
                $this->logger?->error('Poll kit after-commit effect failed; the write is committed.', ['effect' => $kind, 'exception' => $failure::class]);
            }
        });
    }
}
