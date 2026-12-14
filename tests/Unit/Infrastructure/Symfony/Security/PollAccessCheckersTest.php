<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Unit\Infrastructure\Symfony\Security;

use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Enum\PollAction;
use Nowo\PollKitBundle\Domain\Enum\PollStatus;
use Nowo\PollKitBundle\Domain\Enum\ResultsVisibility;
use Nowo\PollKitBundle\Domain\Enum\VoterVisibility;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\PollView;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Model\VoterRef;
use Nowo\PollKitBundle\Infrastructure\Symfony\Security\ConfigurablePollAccessChecker;
use Nowo\PollKitBundle\Infrastructure\Symfony\Security\DenyAllPollAccessChecker;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Security\Core\Role\RoleHierarchy;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class PollAccessCheckersTest extends TestCase
{
    private static function subject(): SubjectRef
    {
        return new SubjectRef('event', '1');
    }

    private static function view(?string $creator): PollView
    {
        return new PollView(new PollId('00000000-0000-4000-8000-000000000001'), self::subject(), PollStatus::Open, $creator === null ? null : new VoterRef($creator), ResultsVisibility::Always, VoterVisibility::Public, null, 1);
    }

    public function testDenyAll(): void
    {
        $checker = new DenyAllPollAccessChecker();

        self::assertFalse($checker->can(new InMemoryUser('a', null, ['ROLE_ADMIN']), PollAction::View, self::subject()));
        self::assertFalse($checker->canForActor(new ActorRef('a', Channel::Web), PollAction::View, self::subject()));
    }

    public function testConfigurableRoles(): void
    {
        $checker = new ConfigurablePollAccessChecker(['vote' => ['ROLE_USER'], 'manage' => ['ROLE_ADMIN']]);
        $user    = new InMemoryUser('a', null, ['ROLE_USER']);

        self::assertTrue($checker->can($user, PollAction::Vote, self::subject()));
        self::assertFalse($checker->can($user, PollAction::Manage, self::subject()));
        self::assertFalse($checker->can($user, PollAction::View, self::subject()));
        self::assertTrue($checker->can(new InMemoryUser('b', null, ['ROLE_ADMIN']), PollAction::Manage, self::subject()));
    }

    public function testNullUserAndActorAreDenied(): void
    {
        $checker = new ConfigurablePollAccessChecker(['vote' => ['ROLE_USER']]);

        self::assertFalse($checker->can(null, PollAction::Vote, self::subject()));
        self::assertFalse($checker->can(new stdClass(), PollAction::Vote, self::subject()));
        self::assertFalse($checker->canForActor(new ActorRef('a', Channel::Web), PollAction::Vote, self::subject()));
    }

    public function testManageOwn(): void
    {
        $user = new InMemoryUser('creator', null, []);

        $on = new ConfigurablePollAccessChecker([], true);
        self::assertTrue($on->can($user, PollAction::Manage, self::subject(), self::view('creator')));
        self::assertFalse($on->can($user, PollAction::Manage, self::subject(), self::view('other')));
        self::assertFalse($on->can($user, PollAction::Manage, self::subject(), self::view(null)), 'a forgotten creator manages nothing');
        self::assertFalse($on->can($user, PollAction::Manage, self::subject()));
        self::assertFalse($on->can($user, PollAction::View, self::subject(), self::view('creator')));

        $off = new ConfigurablePollAccessChecker([], false);
        self::assertFalse($off->can($user, PollAction::Manage, self::subject(), self::view('creator')));
    }

    public function testRoleHierarchy(): void
    {
        $checker = new ConfigurablePollAccessChecker(['view' => ['ROLE_USER']], true, new RoleHierarchy(['ROLE_ADMIN' => ['ROLE_USER']]));

        self::assertTrue($checker->can(new InMemoryUser('a', null, ['ROLE_ADMIN']), PollAction::View, self::subject()));
        self::assertFalse($checker->can(new InMemoryUser('a', null, ['ROLE_OTHER']), PollAction::View, self::subject()));
    }
}
