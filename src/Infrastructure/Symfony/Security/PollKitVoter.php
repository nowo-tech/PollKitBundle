<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\Security;

use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Enum\PollAction;
use Nowo\PollKitBundle\Domain\Exception\InvalidValueException;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * `POLL_CREATE`, `POLL_VIEW`, `POLL_VOTE`, `POLL_VIEW_RESULTS`, `POLL_VIEW_VOTERS`, `POLL_MANAGE` on a
 * {@see PollPermissionSubject}: the guard's decision for the token's user (checker + `access_check` listeners).
 *
 * @extends Voter<string, PollPermissionSubject>
 */
final class PollKitVoter extends Voter
{
    /**
     * Builds the voter.
     */
    public function __construct(private readonly PollKitGuard $guard)
    {
    }

    /**
     * {@inheritDoc}
     */
    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof PollPermissionSubject && PollAction::fromAttribute($attribute) instanceof PollAction;
    }

    /**
     * {@inheritDoc}
     */
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $action = PollAction::fromAttribute($attribute);
        if (!$action instanceof PollAction || !$subject instanceof PollPermissionSubject) {
            return false;
        }
        $user = $token->getUser();
        try {
            $actor = $user instanceof UserInterface ? new ActorRef($user->getUserIdentifier(), Channel::Web) : ActorRef::system(Channel::Web);
        } catch (InvalidValueException) {
            return false;
        }

        return $this->guard->allowsForUser($actor, $action, $subject->subject, $subject->poll, $user);
    }
}
