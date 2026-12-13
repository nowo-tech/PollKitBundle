<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Unit\Infrastructure\Support;

use DateTimeImmutable;
use Nowo\PollKitBundle\Domain\Audit\PollAuditRecord;
use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Model\VoterRef;
use Nowo\PollKitBundle\Infrastructure\Support\IdentifierVoterDirectory;
use Nowo\PollKitBundle\Infrastructure\Support\NullRelativeTime;
use Nowo\PollKitBundle\Infrastructure\Support\PassThroughSubjectResolver;
use Nowo\PollKitBundle\Infrastructure\Support\PsrLogAuditSink;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

use function array_keys;
use function is_array;

/**
 * The default infrastructure support classes: audit sink, relative time, subject resolver, voter directory.
 */
final class SupportTest extends TestCase
{
    private function record(): PollAuditRecord
    {
        return new PollAuditRecord('poll.close', new ActorRef('user-7', Channel::Web), new SubjectRef('quedamos.plan', 'plan-1'), new PollId('0197a1b2-c3d4-7e5f-8a6b-7c8d9e0f1a2b'), ['reason' => 'due'], new DateTimeImmutable('2026-12-13 10:00:00'));
    }

    #[Test]
    public function theAuditSinkLogsWithoutTheActorAtNoticeByDefault(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('log')->with(LogLevel::NOTICE, 'Poll kit {action} on {channel}.', self::callback(static fn (mixed $context): bool => is_array($context) && !isset($context['actor']) && $context['action'] === 'poll.close' && $context['reason'] === 'due'));

        (new PsrLogAuditSink($logger))->record($this->record());
    }

    #[Test]
    public function theAuditSinkUsesTheConfiguredLevel(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('log')->with(LogLevel::INFO, self::anything(), self::anything());

        (new PsrLogAuditSink($logger, LogLevel::INFO))->record($this->record());
    }

    #[Test]
    public function theAuditSinkDoesNothingWithoutALogger(): void
    {
        $this->expectNotToPerformAssertions();

        (new PsrLogAuditSink(null))->record($this->record());
    }

    #[Test]
    public function noRelativeTimeIsAnEmptyString(): void
    {
        self::assertSame('', (new NullRelativeTime())->format(new DateTimeImmutable(), 'es'));
    }

    #[Test]
    public function thePassThroughResolverLabelsTheSubjectWithItsKey(): void
    {
        $subject  = new SubjectRef('quedamos.plan', 'plan-1');
        $resolved = (new PassThroughSubjectResolver())->resolve(ActorRef::system(), $subject);

        self::assertSame($subject, $resolved->subject);
        self::assertSame('quedamos.plan:plan-1', $resolved->label);
    }

    #[Test]
    public function theDirectoryShowsTheVoterIdAsName(): void
    {
        $names = (new IdentifierVoterDirectory())->describe([new VoterRef('alice'), new VoterRef('bob')], ActorRef::system());

        self::assertSame(['alice', 'bob'], array_keys($names));
        self::assertSame('alice', $names['alice']->name);
    }
}
