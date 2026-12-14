<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Application\Read;

/**
 * What `forgetVoter()` did (Q-PK-9): ballots deleted (open polls), ballots kept under a tombstone
 * (closed polls), ballots and created polls left because an `access_check` listener denied their poll, and polls
 * whose creator was replaced by a tombstone.
 */
final readonly class ForgetResult
{
    /**
     * Builds the result.
     */
    public function __construct(public int $deleted, public int $tombstoned, public int $skipped = 0, public int $creatorForgotten = 0)
    {
    }
}
