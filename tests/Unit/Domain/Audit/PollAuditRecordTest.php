<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Unit\Domain\Audit;

use DateTimeImmutable;
use DateTimeZone;
use Nowo\PollKitBundle\Domain\Audit\PollAuditRecord;
use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Tests\Unit\Domain\DomainFactory;
use PHPUnit\Framework\TestCase;

final class PollAuditRecordTest extends TestCase
{
    public function testToArrayFull(): void
    {
        $at     = new DateTimeImmutable('2026-03-29 03:30:00', new DateTimeZone('Europe/Madrid'));
        $record = new PollAuditRecord('poll.created', new ActorRef('alice', Channel::Api), new SubjectRef('event', '1'), DomainFactory::pollId(), ['votes' => 3], $at);

        self::assertSame([
            'action'  => 'poll.created',
            'actor'   => 'alice',
            'channel' => 'api',
            'subject' => 'event:1',
            'poll'    => DomainFactory::uuid(1),
            'at'      => '2026-03-29T01:30:00Z',
            'votes'   => 3,
        ], $record->toArray());
    }

    public function testToArrayMinimalAndContextCannotOverride(): void
    {
        $at     = DomainFactory::time('2026-01-02 03:04:05');
        $record = new PollAuditRecord('poll.purged', ActorRef::system(), null, null, ['action' => 'forged'], $at);
        $array  = $record->toArray();

        self::assertNull($array['actor']);
        self::assertSame('console', $array['channel']);
        self::assertNull($array['subject']);
        self::assertNull($array['poll']);
        self::assertSame('2026-01-02T03:04:05Z', $array['at']);
        self::assertSame('poll.purged', $array['action']);
    }
}
