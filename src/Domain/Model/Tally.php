<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Model;

use DateTimeImmutable;

use function in_array;
use function max;

/**
 * The counts of a poll at one snapshot (contract section 5.3): ballots, votes per option (option id => count, in the
 * poll's option order), the leaders (every option with the highest non-zero count: ties kept) and whether the poll was
 * effectively closed (final results).
 */
final readonly class Tally
{
    /** @var list<string> */
    public array $leaders;

    /**
     * @param array<string, int> $perOption option id => votes
     */
    public function __construct(
        public PollId $pollId,
        public int $ballots,
        public array $perOption,
        public bool $final,
        public DateTimeImmutable $asOf,
    ) {
        $top     = $perOption === [] ? 0 : max($perOption);
        $leaders = [];
        foreach ($perOption as $option => $votes) {
            if ($top > 0 && $votes === $top) {
                $leaders[] = (string) $option;
            }
        }
        $this->leaders = $leaders;
    }

    /**
     * Votes of an option (0 when unknown).
     */
    public function votes(OptionId $option): int
    {
        return $this->perOption[$option->value] ?? 0;
    }

    /**
     * Share of the ballots that chose the option, 0..100 rounded to one decimal (multiple choice may sum above 100).
     */
    public function percent(OptionId $option): float
    {
        return $this->ballots === 0 ? 0.0 : round($this->votes($option) * 100 / $this->ballots, 1);
    }

    /**
     * Whether the option leads.
     */
    public function leads(OptionId $option): bool
    {
        return in_array($option->value, $this->leaders, true);
    }
}
