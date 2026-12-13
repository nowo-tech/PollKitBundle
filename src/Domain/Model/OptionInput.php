<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Model;

use DateTimeImmutable;

/**
 * An option as submitted, before validation: a label (text polls), a day `Y-m-d` (date polls) or a start and an
 * optional end (date-time polls: an instant, or a `Y-m-d H:i` / `Y-m-d\TH:i` string in the poll's zone).
 */
final readonly class OptionInput
{
    /**
     * Builds the input.
     */
    public function __construct(
        public ?string $label = null,
        public ?string $day = null,
        public DateTimeImmutable|string|null $startsAt = null,
        public DateTimeImmutable|string|null $endsAt = null,
    ) {
    }

    /**
     * A text option.
     */
    public static function text(string $label): self
    {
        return new self(label: $label);
    }

    /**
     * A calendar-day option.
     */
    public static function date(string $day): self
    {
        return new self(day: $day);
    }

    /**
     * A date-time option.
     */
    public static function dateTime(DateTimeImmutable|string $startsAt, DateTimeImmutable|string|null $endsAt = null): self
    {
        return new self(startsAt: $startsAt, endsAt: $endsAt);
    }
}
