<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Fixtures\Host;

use Nowo\PollKitBundle\Domain\Enum\PollAction;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\PollView;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Port\PollAccessCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

use function in_array;

/**
 * A DDD host checker (Quedamos style): the organiser of plan `plan-1` creates and manages; its members vote and view;
 * nobody reaches other plans (tests only).
 */
final class PlanAccessChecker implements PollAccessCheckerInterface
{
    private const MEMBERS = ['plan-1' => ['organiser' => 'owner', 'members' => ['alice', 'bob']]];

    public function can(?object $user, PollAction $action, SubjectRef $subject, ?PollView $poll = null): bool
    {
        return $user instanceof UserInterface && $this->decide($user->getUserIdentifier(), $action, $subject);
    }

    public function canForActor(ActorRef $actor, PollAction $action, SubjectRef $subject, ?PollView $poll = null): bool
    {
        return $actor->id !== null && $this->decide($actor->id, $action, $subject);
    }

    private function decide(string $id, PollAction $action, SubjectRef $subject): bool
    {
        $plan = self::MEMBERS[$subject->id] ?? null;
        if ($plan === null || $subject->kind !== 'quedamos.plan') {
            return false;
        }
        if ($id === $plan['organiser']) {
            return true;
        }

        return in_array($id, $plan['members'], true) && $action !== PollAction::Create && $action !== PollAction::Manage;
    }
}
