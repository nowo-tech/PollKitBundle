<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Event;

use Nowo\PollKitBundle\Domain\Enum\CloseReason;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;

/**
 * A poll closed: by a manager (`manual`) or because its close date passed (`due`, from `nowo:poll-kit:close-due`; correctness never depends on that sweep). After the commit.
 */
final readonly class PollClosedEvent
{
    /**
     * Builds the event.
     */
    public function __construct(public PollId $pollId, public SubjectRef $subject, public ActorRef $actor, public CloseReason $reason)
    {
    }
}
