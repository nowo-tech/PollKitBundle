<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Application\Read;

use Nowo\PollKitBundle\Domain\Model\Poll;
use Nowo\PollKitBundle\Domain\Model\Tally;

/**
 * Results the viewer may see (the results policy is applied before this object exists): the tally and one row per
 * option in the poll's order.
 */
final readonly class PollResults
{
    /** @var list<ResultRow> */
    public array $rows;

    /**
     * Builds the rows from the tally.
     */
    public function __construct(Poll $poll, public Tally $tally)
    {
        $rows = [];
        foreach ($poll->options as $option) {
            $rows[] = new ResultRow($option, $tally->votes($option->id), $tally->percent($option->id), $tally->leads($option->id));
        }
        $this->rows = $rows;
    }
}
