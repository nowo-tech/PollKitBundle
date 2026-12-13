<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Unit\Infrastructure\Symfony\Security;

use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Infrastructure\Symfony\Security\SecurityActorResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class SecurityActorResolverTest extends TestCase
{
    public function testNoStorageOrNoTokenGivesNoActor(): void
    {
        self::assertNull((new SecurityActorResolver())->current());
        self::assertNull((new SecurityActorResolver(new TokenStorage()))->current());
    }

    public function testUserBecomesWebActor(): void
    {
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken(new InMemoryUser('alice', null), 'main'));

        $actor = (new SecurityActorResolver($tokens))->current();

        self::assertNotNull($actor);
        self::assertSame('alice', $actor->id);
        self::assertSame(Channel::Web, $actor->channel);
    }

    public function testInvalidIdentifierGivesNoActor(): void
    {
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken(new InMemoryUser("bad\nid", null), 'main'));

        self::assertNull((new SecurityActorResolver($tokens))->current());
    }
}
