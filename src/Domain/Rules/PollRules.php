<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Rules;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Nowo\PollKitBundle\Domain\Enum\OptionKind;
use Nowo\PollKitBundle\Domain\Enum\ResultsVisibility;
use Nowo\PollKitBundle\Domain\Enum\VoterVisibility;
use Nowo\PollKitBundle\Domain\Exception\EditLockedException;
use Nowo\PollKitBundle\Domain\Exception\InvalidChoiceException;
use Nowo\PollKitBundle\Domain\Exception\InvalidPollException;
use Nowo\PollKitBundle\Domain\Exception\InvalidValueException;
use Nowo\PollKitBundle\Domain\Exception\LimitReachedException;
use Nowo\PollKitBundle\Domain\Model\ChoiceRule;
use Nowo\PollKitBundle\Domain\Model\OptionId;
use Nowo\PollKitBundle\Domain\Model\OptionInput;
use Nowo\PollKitBundle\Domain\Model\Poll;
use Nowo\PollKitBundle\Domain\Model\PollLimits;
use Nowo\PollKitBundle\Domain\Model\PollOption;

use function array_key_exists;
use function array_values;
use function checkdate;
use function count;
use function in_array;
use function is_string;
use function mb_check_encoding;
use function mb_strlen;
use function normalizer_normalize;
use function preg_match;
use function sprintf;
use function str_replace;
use function substr;
use function trim;
use function usort;

/**
 * Pure validation of poll definitions, edits and choices (contract sections 5 and 8; Q-PK-5, Q-PK-6). Errors map a
 * field path to a translation key, never to a submitted value. No I/O, no clock: `$now` comes from the caller.
 */
final readonly class PollRules
{
    /** Accepted local date-time inputs of date-time options (in the poll's zone). */
    private const LOCAL_FORMATS = ['!Y-m-d H:i', '!Y-m-d\TH:i', '!Y-m-d H:i:s', '!Y-m-d\TH:i:s'];

    /**
     * Builds the rules.
     */
    public function __construct(private PollLimits $limits = new PollLimits())
    {
    }

    /**
     * The limits.
     */
    public function limits(): PollLimits
    {
        return $this->limits;
    }

    /**
     * Validates a new poll and returns its options (new ids, positions; date and date-time options sorted
     * chronologically).
     *
     * @param list<OptionInput> $inputs
     * @param callable(): OptionId $ids
     *
     * @throws InvalidPollException
     * @throws LimitReachedException
     *
     * @return list<PollOption>
     */
    public function create(
        string $question,
        string $description,
        OptionKind $kind,
        array $inputs,
        ChoiceRule $choice,
        ?string $timezone,
        ?DateTimeImmutable $opensAt,
        ?DateTimeImmutable $closesAt,
        DateTimeImmutable $now,
        callable $ids,
    ): array {
        $errors = [];
        $this->texts($question, $description, $errors);
        $this->zone($kind, $timezone, $errors);
        if ($closesAt instanceof DateTimeImmutable && $closesAt <= $now) {
            $errors['closes_at'] = 'poll_kit.validation.closes_in_past';
        }
        if ($opensAt instanceof DateTimeImmutable && $closesAt instanceof DateTimeImmutable && $opensAt >= $closesAt) {
            $errors['opens_at'] = 'poll_kit.validation.opens_after_close';
        }
        if (count($inputs) > $this->limits->maxOptions) {
            throw new LimitReachedException();
        }
        $options = $this->options($kind, $inputs, $timezone, $ids, [], $errors);
        if (count($inputs) < 2) {
            $errors['options'] = 'poll_kit.validation.options_min';
        }
        if ($choice->max > count($inputs) && !array_key_exists('options', $errors)) {
            $errors['choice'] = 'poll_kit.validation.choice_max';
        }
        if ($errors !== []) {
            throw new InvalidPollException($errors);
        }

        return $options;
    }

    /**
     * Applies a manager edit (Q-PK-5). Before the first ballot everything listed is editable and `$replace` replaces
     * the options; after it the question, description and close date are editable, the results visibility may only
     * become more open, options may only be added, and the choice rule and voter visibility are frozen.
     *
     * @param list<OptionInput>|null $replace new option list (before the first ballot only)
     * @param list<OptionInput> $add options to append
     * @param callable(): OptionId $ids
     *
     * @throws InvalidPollException
     * @throws EditLockedException
     * @throws LimitReachedException
     */
    public function edit(
        Poll $poll,
        bool $hasBallots,
        string $question,
        string $description,
        ?DateTimeImmutable $closesAt,
        ResultsVisibility $results,
        VoterVisibility $voters,
        ?ChoiceRule $choice,
        ?array $replace,
        array $add,
        DateTimeImmutable $now,
        callable $ids,
    ): Poll {
        $choice ??= $poll->choice;
        if ($hasBallots && ($replace !== null || !$choice->equals($poll->choice) || $voters !== $poll->voterVisibility || $results->openness() < $poll->resultsVisibility->openness())) {
            throw new EditLockedException();
        }
        $errors = [];
        $this->texts($question, $description, $errors);
        $sameClose = $closesAt instanceof DateTimeImmutable ? $this->sameInstant($closesAt, $poll->closesAt) : !$poll->closesAt instanceof DateTimeImmutable;
        if ($poll->isClosed($now) && !$sameClose) {
            // A closed poll (closed by hand or past its close date) changes its close date through reopen(), which
            // dispatches PollReopenedEvent and writes its own audit entry (QPA-9).
            $errors['closes_at'] = 'poll_kit.validation.closed_use_reopen';
        } elseif ($closesAt instanceof DateTimeImmutable && $closesAt <= $now && !$sameClose) {
            $errors['closes_at'] = 'poll_kit.validation.closes_in_past';
        }
        $base  = $replace === null ? $poll->options : [];
        $count = count($base) + count($replace ?? []) + count($add);
        if ($count > $this->limits->maxOptions) {
            throw new LimitReachedException();
        }
        $options = $base;
        if ($replace !== null) {
            $options = $this->options($poll->optionKind, $replace, $poll->timezone, $ids, [], $errors);
        }
        $options = $this->options($poll->optionKind, $add, $poll->timezone, $ids, $options, $errors, 'add_options');
        if ($count < 2) {
            $errors['options'] = 'poll_kit.validation.options_min';
        }
        if ($choice->max > $count && !array_key_exists('options', $errors)) {
            $errors['choice'] = 'poll_kit.validation.choice_max';
        }
        if ($errors !== []) {
            throw new InvalidPollException($errors);
        }

        return $poll->withDefinition($question, $description, $closesAt, $results, $voters, $choice, $options, $now);
    }

    /**
     * The chosen options of a ballot, checked against the poll and its rule (exact ids; duplicates refused).
     *
     * @param list<OptionId|string> $choices
     *
     * @throws InvalidChoiceException
     *
     * @return list<OptionId>
     */
    public function choices(Poll $poll, array $choices): array
    {
        $out  = [];
        $seen = [];
        foreach ($choices as $choice) {
            try {
                $id = $choice instanceof OptionId ? $choice : new OptionId($choice);
            } catch (InvalidValueException) {
                throw new InvalidChoiceException('unknown_option');
            }
            if (!$poll->option($id) instanceof PollOption) {
                throw new InvalidChoiceException('unknown_option');
            }
            if (in_array($id->value, $seen, true)) {
                throw new InvalidChoiceException('duplicate');
            }
            $seen[] = $id->value;
            $out[]  = $id;
        }
        if (count($out) < $poll->choice->min) {
            throw new InvalidChoiceException('too_few');
        }
        if (count($out) > $poll->choice->max) {
            throw new InvalidChoiceException('too_many');
        }

        return $out;
    }

    /**
     * Copies options with new ids (copy of a poll to another subject).
     *
     * @param list<PollOption> $options
     * @param callable(): OptionId $ids
     *
     * @return list<PollOption>
     */
    public function copyOptions(array $options, callable $ids): array
    {
        $out = [];
        foreach ($options as $option) {
            $out[] = new PollOption($ids(), $option->position, $option->kind, $option->label, $option->day, $option->startsAt, $option->endsAt);
        }

        return $out;
    }

    /**
     * Question (1..question_max characters, one line) and description (0..2000, line breaks and tabs allowed).
     *
     * @param array<string, string> $errors
     */
    private function texts(string $question, string $description, array &$errors): void
    {
        if (!$this->plainText($question, false) || trim($question) === '') {
            $errors['question'] = 'poll_kit.validation.question_required';
        } elseif (mb_strlen($question) > $this->limits->questionMax) {
            $errors['question'] = 'poll_kit.validation.question_length';
        }
        if (!$this->plainText($description, true)) {
            $errors['description'] = 'poll_kit.validation.text_invalid';
        } elseif (mb_strlen($description) > $this->limits->descriptionMax) {
            $errors['description'] = 'poll_kit.validation.description_length';
        }
    }

    /**
     * The poll's zone: required for date-time polls, an IANA identifier when given.
     *
     * @param array<string, string> $errors
     */
    private function zone(OptionKind $kind, ?string $timezone, array &$errors): void
    {
        if ($timezone === null) {
            if ($kind === OptionKind::DateTime) {
                $errors['timezone'] = 'poll_kit.validation.timezone_required';
            }

            return;
        }
        if (!in_array($timezone, DateTimeZone::listIdentifiers(), true) && $timezone !== 'UTC') {
            $errors['timezone'] = 'poll_kit.validation.timezone_invalid';
        }
    }

    /**
     * Builds options from inputs after `$existing`, sorted chronologically for date / date-time polls; uniqueness is
     * checked over the whole list (labels after NFC normalisation, days, start / end instants).
     *
     * @param list<OptionInput> $inputs
     * @param callable(): OptionId $ids
     * @param list<PollOption> $existing
     * @param array<string, string> $errors
     *
     * @return list<PollOption>
     */
    private function options(OptionKind $kind, array $inputs, ?string $timezone, callable $ids, array $existing, array &$errors, string $field = 'options'): array
    {
        $options = $existing;
        $seen    = [];
        foreach ($existing as $option) {
            $seen[$this->uniqueness($option)] = true;
        }
        foreach (array_values($inputs) as $index => $input) {
            $path   = sprintf('%s[%d]', $field, $index);
            $option = $this->option($kind, $input, $timezone, $ids, count($options), $path, $errors);
            if (!$option instanceof PollOption) {
                continue;
            }
            $key = $this->uniqueness($option);
            if (isset($seen[$key])) {
                $errors[$path] = 'poll_kit.validation.option_duplicate';

                continue;
            }
            $seen[$key] = true;
            $options[]  = $option;
        }
        if ($kind !== OptionKind::Text) {
            usort($options, static fn (PollOption $a, PollOption $b): int => $a->sortKey() <=> $b->sortKey());
        }
        $positioned = [];
        foreach ($options as $position => $option) {
            $positioned[] = $option->at($position);
        }

        return $positioned;
    }

    /**
     * One option from its input, or null with an error.
     *
     * @param callable(): OptionId $ids
     * @param array<string, string> $errors
     */
    private function option(OptionKind $kind, OptionInput $input, ?string $timezone, callable $ids, int $position, string $path, array &$errors): ?PollOption
    {
        if ($kind === OptionKind::Text) {
            $label = $input->label ?? '';
            if (!$this->plainText($label, false) || trim($label) === '') {
                $errors[$path] = 'poll_kit.validation.option_required';

                return null;
            }
            if (mb_strlen($label) > $this->limits->labelMax) {
                $errors[$path] = 'poll_kit.validation.option_length';

                return null;
            }

            return new PollOption($ids(), $position, $kind, label: $label);
        }
        if ($kind === OptionKind::Date) {
            $day = $input->day ?? '';
            if (preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/D', $day, $m) !== 1 || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                $errors[$path] = 'poll_kit.validation.option_date';

                return null;
            }

            return new PollOption($ids(), $position, $kind, day: $day);
        }
        $starts = $this->instant($input->startsAt, $timezone);
        $ends   = $this->instant($input->endsAt, $timezone);
        if (!$starts instanceof DateTimeImmutable || ($input->endsAt !== null && $input->endsAt !== '' && !$ends instanceof DateTimeImmutable)) {
            $errors[$path] = 'poll_kit.validation.option_datetime';

            return null;
        }
        if ($ends instanceof DateTimeImmutable && $ends <= $starts) {
            $errors[$path] = 'poll_kit.validation.option_end';

            return null;
        }

        return new PollOption($ids(), $position, $kind, startsAt: $starts, endsAt: $ends);
    }

    /**
     * A UTC instant from an instant or a local `Y-m-d H:i` string in the poll's zone; null when absent or invalid.
     */
    private function instant(DateTimeImmutable|string|null $value, ?string $timezone): ?DateTimeImmutable
    {
        $utc = new DateTimeZone('UTC');
        if ($value instanceof DateTimeImmutable) {
            // Whole minutes only: two options a few seconds apart would show the same label (QPA-10).
            return $value->format('s.u') === '00.000000' ? $value->setTimezone($utc) : null;
        }
        if (!is_string($value) || $value === '' || $timezone === null) {
            return null;
        }
        try {
            $zone = new DateTimeZone($timezone);
        } catch (Exception) {
            return null;
        }
        foreach (self::LOCAL_FORMATS as $format) {
            $parsed = DateTimeImmutable::createFromFormat($format, $value, $zone);
            // A local time inside a DST gap does not exist: PHP would move it forward silently, so it is refused.
            // A local time inside a DST fold happens twice: ambiguous, refused too (pass an instant to choose) (QPA-10).
            if ($parsed instanceof DateTimeImmutable && DateTimeImmutable::getLastErrors() === false && $parsed->format('Y-m-d H:i') === str_replace('T', ' ', substr($value, 0, 16)) && !$this->ambiguous($parsed, $zone)) {
                return $parsed->setTimezone($utc);
            }
        }

        return null;
    }

    /**
     * Whether the local wall time of `$at` also happens at another instant in `$zone` (a DST fold): any transition
     * within a day around it whose offset change maps another instant onto the same wall time.
     */
    private function ambiguous(DateTimeImmutable $at, DateTimeZone $zone): bool
    {
        $ts          = $at->getTimestamp();
        $wall        = $at->format('Y-m-d H:i');
        $transitions = $zone->getTransitions($ts - 86400, $ts + 86400);
        $offsets     = [];
        foreach ($transitions === false ? [] : $transitions as $transition) {
            $offsets[] = $transition['offset'];
        }
        foreach ($offsets as $a) {
            foreach ($offsets as $b) {
                $delta = $a - $b;
                if ($delta !== 0 && (new DateTimeImmutable('@' . ($ts + $delta)))->setTimezone($zone)->format('Y-m-d H:i') === $wall) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The uniqueness key of an option: NFC-normalised label (stored as typed), day, or start / end instants.
     */
    private function uniqueness(PollOption $option): string
    {
        if ($option->kind === OptionKind::Text) {
            $label = (string) $option->label;
            $nfc   = normalizer_normalize($label);

            return 't:' . (is_string($nfc) ? $nfc : $label);
        }

        return 'v:' . $option->sortKey();
    }

    /**
     * Plain text: valid UTF-8 without control characters (line breaks and tabs only when `$multiline`).
     */
    private function plainText(string $value, bool $multiline): bool
    {
        if (!mb_check_encoding($value, 'UTF-8')) {
            return false;
        }

        return preg_match($multiline ? '/[^\P{Cc}\n\r\t]/u' : '/\p{Cc}/u', $value) !== 1;
    }

    /**
     * Whether two optional instants are the same.
     */
    private function sameInstant(DateTimeImmutable $a, ?DateTimeImmutable $b): bool
    {
        return $b instanceof DateTimeImmutable && $a->getTimestamp() === $b->getTimestamp();
    }
}
