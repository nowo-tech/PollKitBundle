<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Unit\Infrastructure\Symfony\Security;

use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Enum\PollAction;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\PollView;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Port\PollAccessCheckerInterface;
use Nowo\PollKitBundle\Infrastructure\Symfony\Event\PollAccessCheckEvent;
use Nowo\PollKitBundle\Infrastructure\Symfony\Event\PollKitEvents;
use Nowo\PollKitBundle\Infrastructure\Symfony\Security\PollKitGuard;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class PollKitGuardTest extends TestCase
{
    private static function subject(): SubjectRef
    {
        return new SubjectRef('event', '1');
    }

    /**
     * @param array{can?: bool, forActor?: bool} $answers
     */
    private static function checker(array $answers = []): PollAccessCheckerInterface
    {
        return new class($answers['can'] ?? false, $answers['forActor'] ?? false) implements PollAccessCheckerInterface {
            public function __construct(private readonly bool $can, private readonly bool $forActor)
            {
            }

            public function can(?object $user, PollAction $action, SubjectRef $subject, ?PollView $poll = null): bool
            {
                return $this->can;
            }

            public function canForActor(ActorRef $actor, PollAction $action, SubjectRef $subject, ?PollView $poll = null): bool
            {
                return $this->forActor;
            }
        };
    }

    public function testTrustedChannelIsGrantedOnlyWhenTrusted(): void
    {
        $guard = new PollKitGuard(self::checker(), new EventDispatcher());

        self::assertTrue($guard->allows(ActorRef::system(Channel::Console), PollAction::Manage, self::subject(), null, true));
        self::assertFalse($guard->allows(ActorRef::system(Channel::Console), PollAction::Manage, self::subject()));
        self::assertFalse($guard->allows(ActorRef::system(Channel::Web), PollAction::Manage, self::subject(), null, true));
    }

    public function testSystemActorNeedsAllowUnauthenticatedAndViewActions(): void
    {
        $system = ActorRef::system(Channel::Web);
        $open   = new PollKitGuard(self::checker(['can' => true]), new EventDispatcher(), true);
        $closed = new PollKitGuard(self::checker(['can' => true]), new EventDispatcher(), false);

        self::assertTrue($open->allows($system, PollAction::View, self::subject()));
        self::assertTrue($open->allows($system, PollAction::ViewResults, self::subject()));
        self::assertFalse($open->allows($system, PollAction::Vote, self::subject()));
        self::assertFalse($closed->allows($system, PollAction::View, self::subject()));

        $denying = new PollKitGuard(self::checker(['can' => false]), new EventDispatcher(), true);
        self::assertFalse($denying->allows($system, PollAction::View, self::subject()));
    }

    public function testMatchingUserUsesCan(): void
    {
        $user   = new InMemoryUser('alice', null);
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($user, 'main'));
        $guard = new PollKitGuard(self::checker(['can' => true, 'forActor' => false]), new EventDispatcher(), false, $tokens);

        self::assertTrue($guard->allows(new ActorRef('alice', Channel::Web), PollAction::Vote, self::subject()));
        self::assertFalse($guard->allows(new ActorRef('bob', Channel::Web), PollAction::Vote, self::subject()));
    }

    public function testOtherActorUsesCanForActorAndNullTokenStorage(): void
    {
        $guard = new PollKitGuard(self::checker(['can' => false, 'forActor' => true]), new EventDispatcher(), false, new TokenStorage());

        self::assertTrue($guard->allows(new ActorRef('bob', Channel::Api), PollAction::Vote, self::subject()));
        self::assertTrue((new PollKitGuard(self::checker(['forActor' => true]), new EventDispatcher()))->allowsForUser(new ActorRef('bob', Channel::Api), PollAction::Vote, self::subject(), null, null));
    }

    public function testListenersCanDenyAndGrant(): void
    {
        $dispatcher = new EventDispatcher();
        $guard      = new PollKitGuard(self::checker(['forActor' => true]), $dispatcher);
        $actor      = new ActorRef('bob', Channel::Api);

        $dispatcher->addListener(PollKitEvents::ACCESS_CHECK, static function (PollAccessCheckEvent $e): void {
            if ($e->action === PollAction::Manage) {
                $e->deny();
            }
        });
        self::assertFalse($guard->allows($actor, PollAction::Manage, self::subject()));
        self::assertTrue($guard->allows($actor, PollAction::View, self::subject()));

        $denyAll = new PollKitGuard(self::checker(), $dispatcher);
        $dispatcher->addListener(PollKitEvents::ACCESS_CHECK, static function (PollAccessCheckEvent $e): void {
            $e->grant();
        });
        self::assertTrue($denyAll->allows($actor, PollAction::View, self::subject()));
        self::assertFalse($denyAll->allows($actor, PollAction::Manage, self::subject()));
    }
}
