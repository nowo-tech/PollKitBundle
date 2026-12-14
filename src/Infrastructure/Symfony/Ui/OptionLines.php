<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\Ui;

use DateTimeZone;
use Nowo\PollKitBundle\Domain\Enum\OptionKind;
use Nowo\PollKitBundle\Domain\Model\OptionInput;
use Nowo\PollKitBundle\Domain\Model\PollOption;

use function preg_match;
use function preg_split;
use function rtrim;
use function substr;
use function trim;

/**
 * The "one option per line" field of the pages: text lines, days (`2026-12-24`) or local date-times
 * (`2026-12-24 18:00`, optionally `- 20:00` or `- 2026-12-25 01:00`). Parsing only splits lines; the domain rules
 * validate every value (format, range, duplicates, NFC) and report errors per line.
 */
final class OptionLines
{
    /**
     * The inputs of the lines (blank lines skipped).
     *
     * @return list<OptionInput>
     */
    public static function parse(OptionKind $kind, string $text): array
    {
        $inputs = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $inputs[] = match ($kind) {
                OptionKind::Text     => OptionInput::text($line),
                OptionKind::Date     => OptionInput::date($line),
                OptionKind::DateTime => self::dateTime($line),
            };
        }

        return $inputs;
    }

    /**
     * The lines of existing options in the poll's zone (the edit form).
     *
     * @param list<PollOption> $options
     */
    public static function format(array $options, ?string $timezone): string
    {
        $zone  = new DateTimeZone($timezone ?? 'UTC');
        $lines = '';
        foreach ($options as $option) {
            $line = match ($option->kind) {
                OptionKind::Text     => (string) $option->label,
                OptionKind::Date     => (string) $option->day,
                OptionKind::DateTime => $option->startsAt?->setTimezone($zone)->format('Y-m-d H:i') . ($option->endsAt !== null ? ' - ' . $option->endsAt->setTimezone($zone)->format('Y-m-d H:i') : ''),
            };
            $lines .= $line . "\n";
        }

        return rtrim($lines, "\n");
    }

    /**
     * A date-time line: start, optional end (a time on the same day or a full date-time).
     */
    private static function dateTime(string $line): OptionInput
    {
        $parts = preg_split('/\s+[-–]\s+/u', $line, 2) ?: [$line];
        $start = $parts[0];
        $end   = isset($parts[1]) ? trim($parts[1]) : null;
        if ($end !== null && preg_match('/\A\d{2}:\d{2}\z/D', $end) === 1) {
            $end = substr($start, 0, 10) . ' ' . $end;
        }

        return OptionInput::dateTime($start, $end);
    }
}
