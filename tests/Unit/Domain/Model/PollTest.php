<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Unit\Domain\Model;

use Nowo\PollKitBundle\Domain\Enum\OptionKind;
use Nowo\PollKitBundle\Domain\Enum\PollStatus;
use Nowo\PollKitBundle\Domain\Enum\ResultsVisibility;
use Nowo\PollKitBundle\Domain\Enum\VoterVisibility;
use Nowo\PollKitBundle\Domain\Model\ChoiceRule;
use Nowo\PollKitBundle\Domain\Model\PollOption;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Tests\Unit\Domain\DomainFactory;
use PHPUnit\Framework\TestCase;

final class PollTest extends TestCase
{
    public function testEffectiveStatus(): void
    {
        $now = DomainFactory::time('2026-06-01 12:00:00');

        self::assertSame(PollStatus::Open, DomainFactory::poll()->effectiveStatus($now));
        self::assertSame(PollStatus::Open, DomainFactory::poll(closesAt: DomainFactory::time('2026-06-01 12:00:01'))->effectiveStatus($now));
        self::assertSame(PollStatus::Closed, DomainFactory::poll(closesAt: $now)->effectiveStatus($now));
        self::assertSame(PollStatus::Closed, DomainFactory::poll(closesAt: DomainFactory::time('2026-05-01'))->effectiveStatus($now));
        self::assertSame(PollStatus::Draft, DomainFactory::poll(PollStatus::Draft, closesAt: DomainFactory::time('2026-05-01'))->effectiveStatus($now));
        self::assertSame(PollStatus::Closed, DomainFactory::poll(PollStatus::Closed)->effectiveStatus($now));
    }

    public function testAcceptsBallots(): void
    {
        $now = DomainFactory::time('2026-06-01 12:00:00');

        self::assertTrue(DomainFactory::poll()->acceptsBallots($now));
        self::assertTrue(DomainFactory::poll(opensAt: $now)->acceptsBallots($now));
        self::assertFalse(DomainFactory::poll(opensAt: DomainFactory::time('2026-06-02'))->acceptsBallots($now));
        self::assertFalse(DomainFactory::poll(PollStatus::Draft)->acceptsBallots($now));
        self::assertFalse(DomainFactory::poll(PollStatus::Closed)->acceptsBallots($now));
        self::assertFalse(DomainFactory::poll(closesAt: $now)->acceptsBallots($now));
    }

    public function testIsClosed(): void
    {
        $now = DomainFactory::time();

        self::assertFalse(DomainFactory::poll()->isClosed($now));
        self::assertTrue(DomainFactory::poll(PollStatus::Closed)->isClosed($now));
        self::assertTrue(DomainFactory::poll(closesAt: DomainFactory::time('2026-01-01'))->isClosed($now));
    }

    public function testOption(): void
    {
        $poll = DomainFactory::poll();

        self::assertSame('B', $poll->option(DomainFactory::optionId(2))?->label);
        self::assertNull($poll->option(DomainFactory::optionId(9)));
    }

    public function testView(): void
    {
        $now  = DomainFactory::time();
        $view = DomainFactory::poll(closesAt: DomainFactory::time('2026-01-01'))->view($now);

        self::assertSame(PollStatus::Closed, $view->status);
        self::assertSame(3, $view->version);
        self::assertSame('alice', $view->createdBy?->id);
        self::assertSame(ResultsVisibility::AfterVote, $view->resultsVisibility);
        self::assertSame(VoterVisibility::Hidden, $view->voterVisibility);
        self::assertSame('event:42', $view->subject->key());
        self::assertEquals(DomainFactory::time('2026-01-01'), $view->closesAt);
        self::assertTrue($view->id->equals(DomainFactory::pollId()));
    }

    public function testWithStateAndBumped(): void
    {
        $poll   = DomainFactory::poll(opensAt: DomainFactory::time('2026-05-05'));
        $now    = DomainFactory::time('2026-07-01');
        $closed = DomainFactory::time('2026-06-30');

        $next = $poll->withState(PollStatus::Closed, null, $closed, $now);
        self::assertSame(PollStatus::Closed, $next->status);
        self::assertSame($closed, $next->closedAt);
        self::assertSame($now, $next->updatedAt);
        self::assertSame(4, $next->version);
        self::assertSame($poll->question, $next->question);
        self::assertSame($poll->options, $next->options);
        self::assertSame($poll->opensAt, $next->opensAt);
        self::assertSame(3, $poll->version);

        $bumped = $poll->bumped($now);
        self::assertSame(PollStatus::Open, $bumped->status);
        self::assertSame(4, $bumped->version);
        self::assertSame($now, $bumped->updatedAt);
    }

    public function testWithDefinition(): void
    {
        $poll    = DomainFactory::poll(PollStatus::Open, timezone: 'Europe/Madrid');
        $now     = DomainFactory::time('2026-07-01');
        $closes  = DomainFactory::time('2026-08-01');
        $options = [new PollOption(DomainFactory::optionId(7), 0, OptionKind::Text, label: 'Z')];

        $next = $poll->withDefinition('Q2', 'D2', $closes, ResultsVisibility::Always, VoterVisibility::Public, ChoiceRule::multiple(1, 2), $options, $now);

        self::assertSame('Q2', $next->question);
        self::assertSame('D2', $next->description);
        self::assertSame($closes, $next->closesAt);
        self::assertSame(ResultsVisibility::Always, $next->resultsVisibility);
        self::assertSame(VoterVisibility::Public, $next->voterVisibility);
        self::assertSame($options, $next->options);
        self::assertSame(4, $next->version);
        self::assertSame($now, $next->updatedAt);
        self::assertSame('Europe/Madrid', $next->timezone);
        self::assertSame($poll->status, $next->status);
    }

    public function testCopyTo(): void
    {
        $poll    = DomainFactory::poll(PollStatus::Closed, DomainFactory::time('2026-05-05'), DomainFactory::time('2026-05-06'), timezone: 'Europe/Madrid');
        $now     = DomainFactory::time('2026-07-01');
        $options = [new PollOption(DomainFactory::optionId(7), 0, OptionKind::Text, label: 'Z')];
        $copy    = $poll->copyTo(DomainFactory::pollId(2), new SubjectRef('event', '43'), $options, $now);

        self::assertSame(DomainFactory::uuid(2), $copy->id->value);
        self::assertSame('event:43', $copy->subject->key());
        self::assertSame(PollStatus::Open, $copy->status);
        self::assertNull($copy->opensAt);
        self::assertNull($copy->closesAt);
        self::assertNull($copy->closedAt);
        self::assertSame($now, $copy->createdAt);
        self::assertSame($now, $copy->updatedAt);
        self::assertSame(1, $copy->version);
        self::assertSame($options, $copy->options);
        self::assertSame($poll->question, $copy->question);
        self::assertSame('Europe/Madrid', $copy->timezone);
    }
}
