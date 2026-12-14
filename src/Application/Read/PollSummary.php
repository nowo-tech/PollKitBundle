<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Application\Read;

use Nowo\PollKitBundle\Domain\Enum\PollStatus;
use Nowo\PollKitBundle\Domain\Model\Poll;

/**
 * One row of a subject's poll list: the poll, its effective status and whether the viewer has a ballot.
 */
final readonly class PollSummary
{
    /**
     * Builds the row.
     */
    public function __construct(public Poll $poll, public PollStatus $status, public bool $voted)
    {
    }
}
