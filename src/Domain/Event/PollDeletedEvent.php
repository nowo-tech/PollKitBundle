<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Event;

use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;

/**
 * A poll and its ballots were deleted (after the commit).
 */
final readonly class PollDeletedEvent
{
    /**
     * Builds the event.
     */
    public function __construct(public PollId $pollId, public SubjectRef $subject, public ActorRef $actor)
    {
    }
}
