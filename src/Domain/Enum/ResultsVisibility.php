<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Enum;

/**
 * Who sees the counts of a poll (contract section 5.4). Managers always see them.
 */
enum ResultsVisibility: string
{
    case Always       = 'always';
    case AfterVote    = 'after_vote';
    case AfterClose   = 'after_close';
    case ManagersOnly = 'managers_only';

    /**
     * Openness rank: a poll with ballots may only move to a policy of a higher rank (Q-PK-5).
     */
    public function openness(): int
    {
        return match ($this) {
            self::ManagersOnly => 0,
            self::AfterClose   => 1,
            self::AfterVote    => 2,
            self::Always       => 3,
        };
    }

    /**
     * Whether a viewer sees the counts under this policy.
     *
     * @param bool $hasBallot the viewer has a ballot in the poll
     * @param bool $closed the poll is effectively closed
     * @param bool $manager the viewer may manage the poll
     */
    public function allows(bool $hasBallot, bool $closed, bool $manager): bool
    {
        return $manager || match ($this) {
            self::Always       => true,
            self::AfterVote    => $hasBallot || $closed,
            self::AfterClose   => $closed,
            self::ManagersOnly => false,
        };
    }
}
