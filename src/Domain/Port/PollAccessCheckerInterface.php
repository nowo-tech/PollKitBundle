<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Port;

use Nowo\PollKitBundle\Domain\Enum\PollAction;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\PollView;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;

/**
 * The host decides access (contract section 6, Q-PK-8): membership stays in the host (plan members, channel
 * participants). `can()` for the current security user (pages, component), `canForActor()` for an actor without a
 * security token (a DDD host's own API, Messenger, console). `$poll` is null for `Create` and subject-wide checks.
 * Deny by default: anything not mapped answers false.
 */
interface PollAccessCheckerInterface
{
    /**
     * Whether the security user (the host's user object, or null) may run the action.
     */
    public function can(?object $user, PollAction $action, SubjectRef $subject, ?PollView $poll = null): bool;

    /**
     * Whether the actor may run the action.
     */
    public function canForActor(ActorRef $actor, PollAction $action, SubjectRef $subject, ?PollView $poll = null): bool;
}
