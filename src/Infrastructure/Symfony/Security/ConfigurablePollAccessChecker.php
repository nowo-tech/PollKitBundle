<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\Security;

use Nowo\PollKitBundle\Domain\Enum\PollAction;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\PollView;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Port\PollAccessCheckerInterface;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;
use Symfony\Component\Security\Core\User\UserInterface;

use function array_intersect;

/**
 * Role-based checker for single-tenant hosts (`security.access_checker: roles`, opt-in): **every user with the role
 * reaches every subject**. A user needs one of the action's roles (`security.roles.<action>`, role hierarchy applied);
 * the poll's creator may also manage their own poll when `manage_own` is on. Without a security user (DDD call with an
 * actor only) nothing is granted: a host that calls operations directly writes its own checker.
 */
final readonly class ConfigurablePollAccessChecker implements PollAccessCheckerInterface
{
    /**
     * @param array<string, list<string>> $roles roles per action value (`create`, `view`, `vote`, `view_results`, `view_voters`, `manage`)
     * @param bool $manageOwn whether a poll's creator may manage it without the manage role
     */
    public function __construct(private array $roles, private bool $manageOwn = true, private ?RoleHierarchyInterface $hierarchy = null)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function can(?object $user, PollAction $action, SubjectRef $subject, ?PollView $poll = null): bool
    {
        if (!$user instanceof UserInterface) {
            return false;
        }
        $held = $this->hierarchy?->getReachableRoleNames($user->getRoles()) ?? $user->getRoles();
        if (array_intersect($this->roles[$action->value] ?? [], $held) !== []) {
            return true;
        }

        return $action === PollAction::Manage
            && $this->manageOwn
            && $poll instanceof PollView
            && $poll->createdBy?->id === $user->getUserIdentifier();
    }

    /**
     * {@inheritDoc}
     */
    public function canForActor(ActorRef $actor, PollAction $action, SubjectRef $subject, ?PollView $poll = null): bool
    {
        return false;
    }
}
