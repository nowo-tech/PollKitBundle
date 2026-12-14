<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Event;

use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;

/**
 * A manager deleted every ballot of a poll (Q-PK-5 escape hatch; after the commit).
 */
final readonly class BallotsResetEvent
{
    /**
     * Builds the event.
     */
    public function __construct(public PollId $pollId, public SubjectRef $subject, public ActorRef $actor, public int $ballots)
    {
    }
}
