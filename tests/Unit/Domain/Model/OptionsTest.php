<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Unit\Domain\Model;

use DateTimeImmutable;
use Nowo\PollKitBundle\Domain\Enum\OptionKind;
use Nowo\PollKitBundle\Domain\Exception\InvalidValueException;
use Nowo\PollKitBundle\Domain\Model\OptionInput;
use Nowo\PollKitBundle\Domain\Model\PollLimits;
use Nowo\PollKitBundle\Domain\Model\PollOption;
use Nowo\PollKitBundle\Domain\Model\ResolvedSubject;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Model\VoterDisplay;
use Nowo\PollKitBundle\Tests\Unit\Domain\DomainFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OptionsTest extends TestCase
{
    public function testOptionInputFactories(): void
    {
        $text = OptionInput::text('A');
        self::assertSame('A', $text->label);
        self::assertNull($text->day);

        $date = OptionInput::date('2026-01-02');
        self::assertSame('2026-01-02', $date->day);
        self::assertNull($date->label);

        $at = new DateTimeImmutable('2026-01-01 10:00');
        $dt = OptionInput::dateTime($at, '2026-01-01 11:00');
        self::assertSame($at, $dt->startsAt);
        self::assertSame('2026-01-01 11:00', $dt->endsAt);
        self::assertNull(OptionInput::dateTime('x')->endsAt);
    }

    public function testTextOption(): void
    {
        $o = new PollOption(DomainFactory::optionId(), 0, OptionKind::Text, label: 'Hi');

        self::assertSame('Hi', $o->sortKey());
        $moved = $o->at(5);
        self::assertSame(5, $moved->position);
        self::assertSame('Hi', $moved->label);
        self::assertSame(0, $o->position);
    }

    public function testDateOption(): void
    {
        $o = new PollOption(DomainFactory::optionId(), 0, OptionKind::Date, day: '2026-02-03');

        self::assertSame('2026-02-03', $o->sortKey());
    }

    public function testDateTimeOption(): void
    {
        $start = DomainFactory::time('2026-02-03 10:00:00');
        $end   = DomainFactory::time('2026-02-03 11:00:00');
        $o     = new PollOption(DomainFactory::optionId(), 0, OptionKind::DateTime, startsAt: $start, endsAt: $end);
        self::assertSame($start->format('U') . '|' . $end->format('U'), $o->sortKey());

        $open = new PollOption(DomainFactory::optionId(), 0, OptionKind::DateTime, startsAt: $start);
        self::assertSame($start->format('U') . '|', $open->sortKey());
    }

    /**
     * @return iterable<string, array{OptionKind, array{label?: string, day?: string, startsAt?: DateTimeImmutable, endsAt?: DateTimeImmutable, position?: int}}>
     */
    public static function invalid(): iterable
    {
        $t = new DateTimeImmutable('2026-02-03 10:00:00');

        yield 'text without label' => [OptionKind::Text, []];
        yield 'text empty label' => [OptionKind::Text, ['label' => '']];
        yield 'text with day' => [OptionKind::Text, ['label' => 'a', 'day' => '2026-01-01']];
        yield 'text with start' => [OptionKind::Text, ['label' => 'a', 'startsAt' => $t]];
        yield 'negative position' => [OptionKind::Text, ['label' => 'a', 'position' => -1]];
        yield 'date without day' => [OptionKind::Date, []];
        yield 'date with label' => [OptionKind::Date, ['label' => 'a', 'day' => '2026-01-01']];
        yield 'date bad format' => [OptionKind::Date, ['day' => '2026-1-1']];
        yield 'date trailing newline' => [OptionKind::Date, ['day' => "2026-01-01\n"]];
        yield 'date with start' => [OptionKind::Date, ['day' => '2026-01-01', 'startsAt' => $t]];
        yield 'datetime without start' => [OptionKind::DateTime, []];
        yield 'datetime with label' => [OptionKind::DateTime, ['label' => 'a', 'startsAt' => $t]];
        yield 'datetime with day' => [OptionKind::DateTime, ['day' => '2026-01-01', 'startsAt' => $t]];
        yield 'datetime end equals start' => [OptionKind::DateTime, ['startsAt' => $t, 'endsAt' => $t]];
    }

    /**
     * @param array{label?: string, day?: string, startsAt?: DateTimeImmutable, endsAt?: DateTimeImmutable, position?: int} $args
     */
    #[DataProvider('invalid')]
    public function testInvalidOption(OptionKind $kind, array $args): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('Invalid option.');
        new PollOption(DomainFactory::optionId(), $args['position'] ?? 0, $kind, $args['label'] ?? null, $args['day'] ?? null, $args['startsAt'] ?? null, $args['endsAt'] ?? null);
    }

    public function testLimitsDefaultsAndDtos(): void
    {
        $limits = new PollLimits();
        self::assertSame([20, 100, 300, 200, 2000], [$limits->maxOptions, $limits->maxPollsPerSubject, $limits->questionMax, $limits->labelMax, $limits->descriptionMax]);

        $subject  = new SubjectRef('event', '1');
        $resolved = new ResolvedSubject($subject, 'Label');
        self::assertSame($subject, $resolved->subject);
        self::assertNull($resolved->url);
        self::assertNull($resolved->timezone);
        self::assertNull($resolved->tenantKey);

        $full = new ResolvedSubject($subject, 'L', '/u', 'Europe/Madrid', 't1');
        self::assertSame(['/u', 'Europe/Madrid', 't1'], [$full->url, $full->timezone, $full->tenantKey]);

        self::assertSame('Ann', (new VoterDisplay('Ann'))->name);
    }
}
