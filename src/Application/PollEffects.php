<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Application;

use Nowo\PollKitBundle\Domain\Audit\PollAuditRecord;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Port\PollAuditSinkInterface;
use Nowo\PollKitBundle\Domain\Port\TallyCacheInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Side effects released after a write unit returned (contract sections 9.1 and 11): domain events (ids only), the
 * audit entry and the tally-cache eviction. Never called inside a unit, so a replayed or rolled-back attempt releases
 * nothing. Inside a host transaction they run when the operation returns, before the host commits (docs/CONCURRENCY.md).
 */
final readonly class PollEffects
{
    /**
     * Builds the effects.
     */
    public function __construct(
        private PollAuditSinkInterface $audit,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        private ?TallyCacheInterface $cache = null,
    ) {
    }

    /**
     * Dispatches the events.
     */
    public function dispatch(object ...$events): void
    {
        foreach ($events as $event) {
            $this->events?->dispatch($event);
        }
    }

    /**
     * Records an audit entry (ids and counts only).
     *
     * @param array<string, bool|int|string> $context
     */
    public function audit(string $action, ActorRef $actor, ?SubjectRef $subject, ?PollId $poll, array $context = []): void
    {
        $this->audit->record(new PollAuditRecord($action, $actor, $subject, $poll, $context, $this->clock->now()));
    }

    /**
     * Forgets the cached tally of the poll.
     */
    public function forgetTally(PollId $poll): void
    {
        $this->cache?->forget($poll);
    }
}
