<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Unit\Infrastructure\Symfony\Ui;

use DateTimeImmutable;
use DateTimeZone;
use Nowo\PollKitBundle\Domain\Enum\OptionKind;
use Nowo\PollKitBundle\Domain\Model\OptionId;
use Nowo\PollKitBundle\Domain\Model\PollOption;
use Nowo\PollKitBundle\Infrastructure\Symfony\Ui\OptionLines;
use PHPUnit\Framework\TestCase;

final class OptionLinesTest extends TestCase
{
    private const ID = '00000000-0000-4000-8000-000000000101';

    public function testParseTextSkipsBlankLines(): void
    {
        $inputs = OptionLines::parse(OptionKind::Text, "  A \r\n\r\n   \nB\n");

        self::assertCount(2, $inputs);
        self::assertSame('A', $inputs[0]->label);
        self::assertSame('B', $inputs[1]->label);
    }

    public function testParseDate(): void
    {
        $inputs = OptionLines::parse(OptionKind::Date, "2026-12-24\nnot a day");

        self::assertSame('2026-12-24', $inputs[0]->day);
        self::assertSame('not a day', $inputs[1]->day);
    }

    public function testParseDateTimeVariants(): void
    {
        $inputs = OptionLines::parse(OptionKind::DateTime, "2026-12-24 18:00\n2026-12-24 18:00 - 20:00\n2026-12-24 18:00 – 2026-12-25 01:00\n2026-12-24 18:00 - soon");

        self::assertSame('2026-12-24 18:00', $inputs[0]->startsAt);
        self::assertNull($inputs[0]->endsAt);
        self::assertSame('2026-12-24 18:00', $inputs[1]->startsAt);
        self::assertSame('2026-12-24 20:00', $inputs[1]->endsAt);
        self::assertSame('2026-12-25 01:00', $inputs[2]->endsAt);
        self::assertSame('soon', $inputs[3]->endsAt);
    }

    public function testParseEmpty(): void
    {
        self::assertSame([], OptionLines::parse(OptionKind::Text, ''));
    }

    public function testFormat(): void
    {
        $utc     = new DateTimeZone('UTC');
        $options = [
            new PollOption(new OptionId(self::ID), 0, OptionKind::Text, label: 'A'),
            new PollOption(new OptionId(self::ID), 1, OptionKind::Date, day: '2026-12-24'),
            new PollOption(new OptionId(self::ID), 2, OptionKind::DateTime, startsAt: new DateTimeImmutable('2026-12-24 17:00', $utc)),
            new PollOption(new OptionId(self::ID), 3, OptionKind::DateTime, startsAt: new DateTimeImmutable('2026-12-24 17:00', $utc), endsAt: new DateTimeImmutable('2026-12-24 19:00', $utc)),
        ];

        self::assertSame("A\n2026-12-24\n2026-12-24 17:00\n2026-12-24 17:00 - 2026-12-24 19:00", OptionLines::format($options, null));
        self::assertStringContainsString('2026-12-24 18:00', OptionLines::format($options, 'Europe/Madrid'));
        self::assertSame('', OptionLines::format([], null));
    }
}
