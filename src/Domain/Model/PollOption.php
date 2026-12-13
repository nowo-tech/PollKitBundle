<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Model;

use DateTimeImmutable;
use Nowo\PollKitBundle\Domain\Enum\OptionKind;
use Nowo\PollKitBundle\Domain\Exception\InvalidValueException;
use Nowo\PollKitBundle\Domain\Rules\PollRules;

use function preg_match;

/**
 * One option of a poll (contract section 5.2): its id, its position (manager order; date / date-time polls are sorted
 * chronologically at create) and, by kind, a label, a calendar day (`Y-m-d`, no zone) or a UTC start with an optional
 * later end.
 */
final readonly class PollOption
{
    /**
     * @throws InvalidValueException when the fields do not match the kind
     */
    public function __construct(
        public OptionId $id,
        public int $position,
        public OptionKind $kind,
        public ?string $label = null,
        public ?string $day = null,
        public ?DateTimeImmutable $startsAt = null,
        public ?DateTimeImmutable $endsAt = null,
    ) {
        $valid = $position >= 0 && match ($kind) {
            OptionKind::Text     => $label !== null && $label !== '' && $day === null && !$startsAt instanceof DateTimeImmutable && !$endsAt instanceof DateTimeImmutable,
            OptionKind::Date     => $label === null && $day !== null && preg_match('/\A\d{4}-\d{2}-\d{2}\z/D', $day) === 1 && !$startsAt instanceof DateTimeImmutable && !$endsAt instanceof DateTimeImmutable,
            OptionKind::DateTime => $label === null && $day === null && $startsAt instanceof DateTimeImmutable && (!$endsAt instanceof DateTimeImmutable || $endsAt > $startsAt),
        };
        if (!$valid) {
            throw new InvalidValueException('option');
        }
    }

    /**
     * The value that must be unique in a poll (labels compare after NFC normalisation, see
     * {@see PollRules}).
     */
    public function sortKey(): string
    {
        return match ($this->kind) {
            OptionKind::Text     => (string) $this->label,
            OptionKind::Date     => (string) $this->day,
            OptionKind::DateTime => $this->startsAt?->format('U') . '|' . $this->endsAt?->format('U'),
        };
    }

    /**
     * The same option at another position.
     */
    public function at(int $position): self
    {
        return new self($this->id, $position, $this->kind, $this->label, $this->day, $this->startsAt, $this->endsAt);
    }
}
