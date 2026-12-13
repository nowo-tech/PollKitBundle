<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Application\Read;

/**
 * What `purgeSubject()` deleted.
 */
final readonly class PurgeResult
{
    /**
     * Builds the result.
     */
    public function __construct(public int $polls, public int $ballots)
    {
    }
}
