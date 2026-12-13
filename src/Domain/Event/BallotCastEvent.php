<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Event;

use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Model\VoterRef;

/**
 * A ballot was cast (`changed: false`) or changed (`changed: true`). It carries the voter even for `voters: hidden` polls, for server-side listeners only: never publish it to other users (contract section 11.2). After the commit; not dispatched for an unchanged re-vote.
 */
final readonly class BallotCastEvent
{
    /**
     * Builds the event.
     */
    public function __construct(public PollId $pollId, public SubjectRef $subject, public ActorRef $actor, public VoterRef $voter, public int $revision, public bool $changed)
    {
    }
}
