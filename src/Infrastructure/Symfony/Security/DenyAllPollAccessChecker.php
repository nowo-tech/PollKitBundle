<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\Security;

use Nowo\PollKitBundle\Domain\Enum\PollAction;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\PollView;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Port\PollAccessCheckerInterface;

/**
 * The default checker while `security.access_checker` is unset (deny by default, Q-PK-8): every web / API decision is
 * denied unless a `nowo_poll_kit.access_check` listener grants it. Trusted channels (console, host) are decided by the
 * guard. With the UI on, the container build requires a real checker.
 */
final readonly class DenyAllPollAccessChecker implements PollAccessCheckerInterface
{
    /**
     * {@inheritDoc}
     */
    public function can(?object $user, PollAction $action, SubjectRef $subject, ?PollView $poll = null): bool
    {
        return false;
    }

    /**
     * {@inheritDoc}
     */
    public function canForActor(ActorRef $actor, PollAction $action, SubjectRef $subject, ?PollView $poll = null): bool
    {
        return false;
    }
}
