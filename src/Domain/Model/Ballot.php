<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Model;

use DateTimeImmutable;

use function array_map;
use function sort;

/**
 * A voter's ballot in a poll (contract section 5.3): one per voter and poll (unique `(poll_id, voter_id)`), holding the
 * chosen options; `revision` grows on every change.
 */
final readonly class Ballot
{
    /**
     * @param list<OptionId> $choices
     */
    public function __construct(
        public BallotId $id,
        public PollId $pollId,
        public VoterRef $voter,
        public array $choices,
        public int $revision,
        public DateTimeImmutable $castAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * Whether the ballot holds exactly these options (order does not matter).
     *
     * @param list<OptionId> $choices
     */
    public function hasChoices(array $choices): bool
    {
        return self::key($this->choices) === self::key($choices);
    }

    /**
     * Whether the ballot holds the option.
     */
    public function holds(OptionId $option): bool
    {
        foreach ($this->choices as $choice) {
            if ($choice->equals($option)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Sorted ids of a choice list.
     *
     * @param list<OptionId> $choices
     *
     * @return list<string>
     */
    private static function key(array $choices): array
    {
        $ids = array_map(static fn (OptionId $id): string => $id->value, $choices);
        sort($ids);

        return $ids;
    }
}
