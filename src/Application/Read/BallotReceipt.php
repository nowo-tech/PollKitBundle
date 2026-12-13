<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Application\Read;

use Nowo\PollKitBundle\Domain\Model\Ballot;

/**
 * The outcome of a vote: the stored ballot and whether this call changed it (an identical re-vote changes nothing:
 * no revision bump, no event).
 */
final readonly class BallotReceipt
{
    /**
     * Builds the receipt.
     */
    public function __construct(public Ballot $ballot, public bool $changed)
    {
    }
}
