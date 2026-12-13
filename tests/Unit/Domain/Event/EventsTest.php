<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Unit\Domain\Event;

use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Enum\CloseReason;
use Nowo\PollKitBundle\Domain\Event\BallotCastEvent;
use Nowo\PollKitBundle\Domain\Event\BallotsResetEvent;
use Nowo\PollKitBundle\Domain\Event\BallotWithdrawnEvent;
use Nowo\PollKitBundle\Domain\Event\PollClosedEvent;
use Nowo\PollKitBundle\Domain\Event\PollCreatedEvent;
use Nowo\PollKitBundle\Domain\Event\PollDeletedEvent;
use Nowo\PollKitBundle\Domain\Event\PollOpenedEvent;
use Nowo\PollKitBundle\Domain\Event\PollReopenedEvent;
use Nowo\PollKitBundle\Domain\Event\PollUpdatedEvent;
use Nowo\PollKitBundle\Domain\Event\SubjectPurgedEvent;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Model\VoterRef;
use Nowo\PollKitBundle\Tests\Unit\Domain\DomainFactory;
use PHPUnit\Framework\TestCase;

final class EventsTest extends TestCase
{
    public function testEvents(): void
    {
        $id      = DomainFactory::pollId();
        $subject = new SubjectRef('event', '1');
        $actor   = new ActorRef('alice', Channel::Web);
        $voter   = new VoterRef('bob');

        $cast = new BallotCastEvent($id, $subject, $actor, $voter, 2, true);
        self::assertSame([$id, $subject, $actor, $voter, 2, true], [$cast->pollId, $cast->subject, $cast->actor, $cast->voter, $cast->revision, $cast->changed]);

        $withdrawn = new BallotWithdrawnEvent($id, $subject, $actor, $voter);
        self::assertSame([$id, $subject, $actor, $voter], [$withdrawn->pollId, $withdrawn->subject, $withdrawn->actor, $withdrawn->voter]);

        $reset = new BallotsResetEvent($id, $subject, $actor, 7);
        self::assertSame(7, $reset->ballots);
        self::assertSame($id, $reset->pollId);

        $closed = new PollClosedEvent($id, $subject, $actor, CloseReason::Due);
        self::assertSame(CloseReason::Due, $closed->reason);
        self::assertSame($actor, $closed->actor);

        foreach ([new PollCreatedEvent($id, $subject, $actor), new PollDeletedEvent($id, $subject, $actor), new PollOpenedEvent($id, $subject, $actor), new PollReopenedEvent($id, $subject, $actor)] as $event) {
            self::assertSame([$id, $subject, $actor], [$event->pollId, $event->subject, $event->actor]);
        }

        $updated = new PollUpdatedEvent($id, $subject, $actor, 9);
        self::assertSame(9, $updated->version);
        self::assertSame($subject, $updated->subject);

        $purged = new SubjectPurgedEvent($subject, $actor, 3, 12);
        self::assertSame([$subject, $actor, 3, 12], [$purged->subject, $purged->actor, $purged->polls, $purged->ballots]);
    }
}
