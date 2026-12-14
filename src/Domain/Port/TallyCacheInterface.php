<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Port;

use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\Tally;

/**
 * Optional short cache of tallies (Q-PK-3): a PSR-6 pool with a short TTL, emptied for a poll after every committed
 * ballot or manager change. Never in memory of the worker process.
 */
interface TallyCacheInterface
{
    /**
     * The cached tally of the poll at this version, or null.
     */
    public function get(PollId $poll, int $version): ?Tally;

    /**
     * Stores the tally of the poll at this version.
     */
    public function put(Tally $tally, int $version): void;

    /**
     * Forgets the poll's tally.
     */
    public function forget(PollId $poll): void;
}
