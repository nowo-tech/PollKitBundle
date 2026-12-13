<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\Ui;

use DateTimeImmutable;
use DateTimeZone;
use IntlDateFormatter;
use Nowo\PollKitBundle\Domain\Enum\OptionKind;
use Nowo\PollKitBundle\Domain\Model\PollOption;

use function is_string;

/**
 * Display text of options and instants for a locale: text options as typed; days and date-times with the weekday in
 * the poll's zone (ext-intl; ISO text if the formatter fails). Computed per call (no formatter cache: worker safe).
 */
final class DateLabels
{
    /**
     * The label of an option.
     */
    public static function option(PollOption $option, ?string $timezone, string $locale): string
    {
        return match ($option->kind) {
            OptionKind::Text     => (string) $option->label,
            OptionKind::Date     => self::day((string) $option->day, $locale),
            OptionKind::DateTime => $option->startsAt instanceof DateTimeImmutable ? self::range($option->startsAt, $option->endsAt, $timezone, $locale) : '',
        };
    }

    /**
     * An instant in a zone, date and time.
     */
    public static function instant(DateTimeImmutable $at, ?string $timezone, string $locale): string
    {
        $local = $at->setTimezone(new DateTimeZone($timezone ?? 'UTC'));

        return self::intl($local, 'EEE d MMM y, HH:mm', $locale, $local->format('Y-m-d H:i'));
    }

    /**
     * A day (`Y-m-d`).
     */
    private static function day(string $day, string $locale): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $day, new DateTimeZone('UTC'));
        if (!$date instanceof DateTimeImmutable || $date->format('Y-m-d') !== $day) {
            return $day;
        }

        return self::intl($date, 'EEEE d MMMM y', $locale, $day);
    }

    /**
     * A start and optional end in the poll's zone (`Fri 24 Dec 2026, 18:00 – 20:00`).
     */
    private static function range(DateTimeImmutable $start, ?DateTimeImmutable $end, ?string $timezone, string $locale): string
    {
        $zone  = new DateTimeZone($timezone ?? 'UTC');
        $local = $start->setTimezone($zone);
        $text  = self::intl($local, 'EEE d MMM y, HH:mm', $locale, $local->format('Y-m-d H:i'));
        if ($end instanceof DateTimeImmutable) {
            $until = $end->setTimezone($zone);
            $text .= ' – ' . ($until->format('Y-m-d') === $local->format('Y-m-d') ? $until->format('H:i') : self::intl($until, 'EEE d MMM y, HH:mm', $locale, $until->format('Y-m-d H:i')));
        }

        return $text;
    }

    /**
     * ICU formatting in the viewer's locale (ext-intl), or the ISO fallback when the formatter cannot format.
     */
    private static function intl(DateTimeImmutable $at, string $pattern, string $locale, string $fallback): string
    {
        $text = (new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, $at->getTimezone(), null, $pattern))->format($at);

        return is_string($text) ? $text : $fallback;
    }
}
