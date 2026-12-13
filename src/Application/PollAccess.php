<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Application;

use Nowo\PollKitBundle\Domain\Enum\PollAction;
use Nowo\PollKitBundle\Domain\Exception\AccessDeniedException;
use Nowo\PollKitBundle\Domain\Exception\PollNotFoundException;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\PollView;
use Nowo\PollKitBundle\Domain\Model\ResolvedSubject;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Port\PollAccessGateInterface;
use Nowo\PollKitBundle\Domain\Port\PollSubjectResolverInterface;

/**
 * Access of every operation and query (contract sections 8 and 11.1), asked on every call (never cached on a ballot,
 * F10): a subject kind outside `allowed_subject_kinds`, a subject the resolver does not return, or `View` denied ⇒
 * not found (404); the action denied ⇒ access denied (403).
 */
final readonly class PollAccess
{
    /**
     * Builds the access helper.
     */
    public function __construct(
        private PollAccessGateInterface $gate,
        private PollSubjectResolverInterface $resolver,
        private PollKitSettings $settings,
    ) {
    }

    /**
     * The visible subject: allowed kind, resolved for the actor, `View` granted.
     *
     * @throws PollNotFoundException
     */
    public function subject(ActorRef $actor, SubjectRef $subject, ?PollView $poll = null): ResolvedSubject
    {
        $resolved = $this->settings->allowsKind($subject->kind) ? $this->resolver->resolve($actor, $subject) : null;
        if (!$resolved instanceof ResolvedSubject || !$resolved->subject->equals($subject) || !$this->gate->allows($actor, PollAction::View, $subject, $poll)) {
            throw new PollNotFoundException();
        }

        return $resolved;
    }

    /**
     * The visible subject and the action granted.
     *
     * @throws PollNotFoundException
     * @throws AccessDeniedException
     */
    public function require(ActorRef $actor, PollAction $action, SubjectRef $subject, ?PollView $poll = null): ResolvedSubject
    {
        $resolved = $this->subject($actor, $subject, $poll);
        if ($action !== PollAction::View && !$this->gate->allows($actor, $action, $subject, $poll)) {
            throw new AccessDeniedException();
        }

        return $resolved;
    }

    /**
     * Whether the action is granted (no subject check; for the flags of a page already behind {@see subject()}).
     */
    public function allows(ActorRef $actor, PollAction $action, SubjectRef $subject, ?PollView $poll = null): bool
    {
        return $this->gate->allows($actor, $action, $subject, $poll);
    }

    /**
     * Whether a host-channel operation may touch this subject / poll: the channel is trusted and no `access_check`
     * listener denies it (the sweeps skip what is denied instead of failing).
     */
    public function permits(ActorRef $actor, PollAction $action, SubjectRef $subject, ?PollView $poll = null): bool
    {
        return $actor->channel->isTrusted() && $this->gate->allows($actor, $action, $subject, $poll, true);
    }

    /**
     * A host-channel operation: the actor's channel must be trusted (console, host code) and no access-check listener
     * may deny it; a manager on any channel passes too when `$managerMayRun`.
     *
     * @throws AccessDeniedException
     */
    public function trusted(ActorRef $actor, PollAction $action, SubjectRef $subject, ?PollView $poll = null, bool $managerMayRun = false): void
    {
        if ($this->permits($actor, $action, $subject, $poll)) {
            return;
        }
        if ($managerMayRun && !$actor->channel->isTrusted()) {
            $this->require($actor, $action, $subject, $poll);

            return;
        }

        throw new AccessDeniedException();
    }
}
