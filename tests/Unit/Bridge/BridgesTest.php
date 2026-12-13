<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Unit\Bridge;

use DateTimeImmutable;
use Nowo\AuditKitBundle\ActionLog\AbstractActionLog;
use Nowo\AuditKitBundle\ActionLog\ActionLogRecorderInterface;
use Nowo\PollKitBundle\Bridge\AuditKit\AuditKitPollAuditSink;
use Nowo\PollKitBundle\Bridge\RelativeTime\RelativeTimeBridge;
use Nowo\PollKitBundle\Domain\Audit\PollAuditRecord;
use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\RelativeTimeBundle\Contract\RelativeTimeFormatterInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The optional bundle bridges: AuditKit action log and RelativeTimeBundle.
 */
final class BridgesTest extends TestCase
{
    #[Test]
    public function theAuditKitSinkRecordsTheActionWithTheSubjectAsScope(): void
    {
        $at     = new DateTimeImmutable('2026-12-13 10:00:00');
        $record = new PollAuditRecord('poll.open', new ActorRef('owner', Channel::Web), new SubjectRef('quedamos.plan', 'plan-1'), null, ['n' => 2], $at);
        $bare   = new PollAuditRecord('subject.purge', ActorRef::system(), null, null, [], $at);

        $row      = $this->createStub(AbstractActionLog::class);
        $recorder = $this->createMock(ActionLogRecorderInterface::class);
        $calls    = [];
        $recorder->expects(self::exactly(2))->method('recordAndFlush')->willReturnCallback(static function (mixed ...$args) use (&$calls, $row): AbstractActionLog {
            $calls[] = $args;

            return $row;
        });

        $sink = new AuditKitPollAuditSink($recorder);
        $sink->record($record);
        $sink->record($bare);
        self::assertSame(['poll_kit.poll.open', null, null, $record->toArray(), 'quedamos.plan:plan-1'], $calls[0]);
        self::assertSame('poll_kit.subject.purge', $calls[1][0]);
        self::assertNull($calls[1][4]);
    }

    #[Test]
    public function theRelativeTimeBridgeDelegatesToTheFormatter(): void
    {
        $at        = new DateTimeImmutable('2026-12-14 10:00:00');
        $formatter = $this->createMock(RelativeTimeFormatterInterface::class);
        $formatter->expects(self::once())->method('format')->with($at, 'es')->willReturn('en 1 día');

        self::assertSame('en 1 día', (new RelativeTimeBridge($formatter))->format($at, 'es'));
    }
}
