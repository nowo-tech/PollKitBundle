<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Application\Read;

use Nowo\PollKitBundle\Domain\Model\PollOption;

/**
 * One option of the results: votes, share of the ballots (0..100) and whether it leads.
 */
final readonly class ResultRow
{
    /**
     * Builds the row.
     */
    public function __construct(public PollOption $option, public int $votes, public float $percent, public bool $leader)
    {
    }
}
