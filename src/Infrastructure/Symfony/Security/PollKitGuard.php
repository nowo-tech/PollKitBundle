<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\Security;

use Nowo\PollKitBundle\Domain\Enum\PollAction;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\PollView;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Port\PollAccessCheckerInterface;
use Nowo\PollKitBundle\Domain\Port\PollAccessGateInterface;
use Nowo\PollKitBundle\Infrastructure\Symfony\Event\PollAccessCheckEvent;
use Nowo\PollKitBundle\Infrastructure\Symfony\Event\PollKitEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * The gate (house access pattern, contract section 11.1): default decision of the checker, then the
 * `nowo_poll_kit.access_check` listeners (a deny sticks).
 *
 * - trusted subject-wide operations (console / host channel, `trusted: true`): granted, listeners may deny;
 * - an actor whose id is the session user's: the checker's `can()` with that user;
 * - any other actor (DDD call, Messenger): the checker's `canForActor()`;
 * - no actor: `View` / `ViewResults` only, and only with `allow_unauthenticated` (demos); never a vote.
 *
 * The user is read from the token storage on every call ({@see allowsForUser()} takes it from the voter's token);
 * nothing is kept between calls (worker safe).
 */
final readonly class PollKitGuard implements PollAccessGateInterface
{
    /**
     * Builds the guard.
     */
    public function __construct(
        private PollAccessCheckerInterface $checker,
        private EventDispatcherInterface $dispatcher,
        private bool $allowUnauthenticated = false,
        private ?TokenStorageInterface $tokens = null,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function allows(ActorRef $actor, PollAction $action, SubjectRef $subject, ?PollView $poll = null, bool $trusted = false): bool
    {
        return $this->allowsForUser($actor, $action, $subject, $poll, $this->tokens?->getToken()?->getUser(), $trusted);
    }

    /**
     * The same decision with a given security user (the voter passes the user of the token being voted on).
     */
    public function allowsForUser(ActorRef $actor, PollAction $action, SubjectRef $subject, ?PollView $poll, ?object $user, bool $trusted = false): bool
    {
        $event = new PollAccessCheckEvent($action, $subject, $poll, $actor, $user, $this->defaultDecision($actor, $action, $subject, $poll, $user, $trusted));
        $this->dispatcher->dispatch($event, PollKitEvents::ACCESS_CHECK);

        return $event->isGranted();
    }

    /**
     * The decision before listeners.
     */
    private function defaultDecision(ActorRef $actor, PollAction $action, SubjectRef $subject, ?PollView $poll, ?object $user, bool $trusted): bool
    {
        if ($trusted && $actor->channel->isTrusted()) {
            return true;
        }
        if ($actor->isSystem()) {
            return $this->allowUnauthenticated
                && ($action === PollAction::View || $action === PollAction::ViewResults)
                && $this->checker->can(null, $action, $subject, $poll);
        }
        if ($user instanceof UserInterface && $user->getUserIdentifier() === $actor->id) {
            return $this->checker->can($user, $action, $subject, $poll);
        }

        return $this->checker->canForActor($actor, $action, $subject, $poll);
    }
}
