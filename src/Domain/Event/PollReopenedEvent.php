<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Event;

use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;

/**
 * A closed poll was reopened; its ballots are kept (after the commit).
 */
final readonly class PollReopenedEvent
{
    /**
     * Builds the event.
     */
    public function __construct(public PollId $pollId, public SubjectRef $subject, public ActorRef $actor)
    {
    }
}
