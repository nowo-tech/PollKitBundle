<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Event;

use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Model\VoterRef;

/**
 * A ballot was withdrawn by its voter or, for a departed member, by the host (`withdrawFor`). Carries the voter: server-side listeners only. After the commit.
 */
final readonly class BallotWithdrawnEvent
{
    /**
     * Builds the event.
     */
    public function __construct(public PollId $pollId, public SubjectRef $subject, public ActorRef $actor, public VoterRef $voter)
    {
    }
}
