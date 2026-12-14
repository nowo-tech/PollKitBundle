<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Event;

use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;

/**
 * Every poll of a subject was deleted (`purgeSubject`, first consumer app; after the last chunk committed).
 */
final readonly class SubjectPurgedEvent
{
    /**
     * Builds the event.
     */
    public function __construct(public SubjectRef $subject, public ActorRef $actor, public int $polls, public int $ballots)
    {
    }
}
