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

    /**
     * Runs `$work` once the current write is durable (REQ-ARCH-001 rule 7): at once outside a host transaction; inside
     * one, after the host's outermost commit (dropped if the host rolls back, or rolls back the savepoint it ran in).
     *
     * @param callable(): void $work
     */
    public function afterCommit(callable $work): void;
}
