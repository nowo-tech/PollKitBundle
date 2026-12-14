<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Unit\Infrastructure\Symfony\Event;

use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Enum\PollAction;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Infrastructure\Symfony\Event\PollAccessCheckEvent;
use PHPUnit\Framework\TestCase;

final class PollAccessCheckEventTest extends TestCase
{
    private static function event(bool $default): PollAccessCheckEvent
    {
        return new PollAccessCheckEvent(PollAction::View, new SubjectRef('event', '1'), null, ActorRef::system(Channel::Web), null, $default);
    }

    public function testDefaultDecisionIsKept(): void
    {
        self::assertTrue(self::event(true)->isGranted());
        self::assertFalse(self::event(false)->isGranted());
        self::assertFalse(self::event(true)->isDenied());
    }

    public function testGrantOverridesDefaultDeny(): void
    {
        $event = self::event(false);
        $event->grant();

        self::assertTrue($event->isGranted());
    }

    public function testDenyOverridesDefaultGrant(): void
    {
        $event = self::event(true);
        $event->deny();

        self::assertTrue($event->isDenied());
        self::assertFalse($event->isGranted());
    }

    public function testDenySticksAfterGrant(): void
    {
        $event = self::event(false);
        $event->grant();
        $event->deny();
        $event->grant();

        self::assertFalse($event->isGranted());
        self::assertTrue($event->isDenied());
    }
}
