<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Unit\Infrastructure\Symfony\Ui;

use DateTimeImmutable;
use DateTimeZone;
use Nowo\PollKitBundle\Domain\Enum\OptionKind;
use Nowo\PollKitBundle\Domain\Model\OptionId;
use Nowo\PollKitBundle\Domain\Model\PollOption;
use Nowo\PollKitBundle\Infrastructure\Symfony\Ui\DateLabels;
use PHPUnit\Framework\TestCase;

final class DateLabelsTest extends TestCase
{
    private const ID = '00000000-0000-4000-8000-000000000101';

    private static function at(string $when): DateTimeImmutable
    {
        return new DateTimeImmutable($when, new DateTimeZone('UTC'));
    }

    public function testTextOptionIsTheLabel(): void
    {
        $option = new PollOption(new OptionId(self::ID), 0, OptionKind::Text, label: 'Pizza');

        self::assertSame('Pizza', DateLabels::option($option, null, 'en'));
    }

    public function testDateOption(): void
    {
        $option = new PollOption(new OptionId(self::ID), 0, OptionKind::Date, day: '2026-12-24');

        $label = DateLabels::option($option, null, 'en');

        self::assertSame('Thursday 24 December 2026', $label);
    }

    public function testInvalidDayIsReturnedAsIs(): void
    {
        $option = new PollOption(new OptionId(self::ID), 0, OptionKind::Date, day: '2026-99-99');

        self::assertSame('2026-99-99', DateLabels::option($option, null, 'en'));
    }

    public function testDateTimeWithoutEndUsesTheZone(): void
    {
        $option = new PollOption(new OptionId(self::ID), 0, OptionKind::DateTime, startsAt: self::at('2026-12-24 17:00'));

        $label = DateLabels::option($option, 'Europe/Madrid', 'en');

        self::assertSame('Thu 24 Dec 2026, 18:00', $label);
    }

    public function testDateTimeSameDayRangeShowsOnlyTheEndTime(): void
    {
        $option = new PollOption(new OptionId(self::ID), 0, OptionKind::DateTime, startsAt: self::at('2026-12-24 17:00'), endsAt: self::at('2026-12-24 19:00'));

        $label = DateLabels::option($option, null, 'en');

        self::assertSame('Thu 24 Dec 2026, 17:00 – 19:00', $label);
    }

    public function testDateTimeRangeAcrossDaysShowsTheFullEnd(): void
    {
        $option = new PollOption(new OptionId(self::ID), 0, OptionKind::DateTime, startsAt: self::at('2026-12-24 22:00'), endsAt: self::at('2026-12-25 01:00'));

        $label = DateLabels::option($option, null, 'en');

        self::assertSame('Thu 24 Dec 2026, 22:00 – Fri 25 Dec 2026, 01:00', $label);
    }

    public function testDateTimeOptionInAnotherLocale(): void
    {
        $option = new PollOption(new OptionId(self::ID), 0, OptionKind::DateTime, startsAt: self::at('2026-12-24 22:00'));

        self::assertStringStartsWith('jue 24 dic 2026', DateLabels::option($option, null, 'es'));
    }

    public function testInstant(): void
    {
        $label = DateLabels::instant(self::at('2026-12-24 17:00'), 'Europe/Madrid', 'en');

        self::assertSame('Thu 24 Dec 2026, 18:00', $label);
        self::assertSame('Thu 24 Dec 2026, 17:00', DateLabels::instant(self::at('2026-12-24 17:00'), null, 'en'));
    }
}
