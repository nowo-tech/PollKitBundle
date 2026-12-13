<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Port;

/**
 * Runs one write unit on the bundle's connection (contract section 9.1, REQ-RUNTIME-003): one transaction, replayed
 * after a lock conflict (deadlock, lock wait timeout, serialization failure), transaction-contract's
 * `ConcurrencyConflict` after the last attempt. Inside a host transaction the unit runs once, as a savepoint.
 */
interface WriteRunnerInterface
{
    /**
     * Runs `$work` in a write unit; `$work` re-reads (and locks) what it changes on every attempt.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function write(callable $work): mixed;
}
