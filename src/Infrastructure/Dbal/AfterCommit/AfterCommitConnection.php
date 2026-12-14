<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Dbal\AfterCommit;

use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;

use function is_object;
use function preg_match;
use function strtoupper;

/**
 * Driver connection of {@see AfterCommitMiddleware}: reports the outermost COMMIT and ROLLBACK to the
 * {@see AfterCommitQueue}, and the `ROLLBACK TO SAVEPOINT` / `RELEASE SAVEPOINT` statements DBAL sends for its nested
 * transactions (`DOCTRINE_<level>` on DBAL 4, `DOCTRINE2_SAVEPOINT_<level>` on DBAL 3), so work held inside a host
 * savepoint that is rolled back is dropped with it. Savepoints with other names are not tracked.
 */
final class AfterCommitConnection extends AbstractConnectionMiddleware
{
    /** `ROLLBACK TO [SAVEPOINT] DOCTRINE…_<n>` or `RELEASE [SAVEPOINT] DOCTRINE…_<n>` (the names DBAL 3 and 4 generate). */
    private const SAVEPOINT = '/^\s*(ROLLBACK|RELEASE)\s+(?:TO\s+)?(?:SAVEPOINT\s+)?DOCTRINE(?:2_SAVEPOINT)?_(\d+)\s*;?\s*$/i';

    /**
     * Wraps a driver connection and registers it with the queue.
     */
    public function __construct(Connection $wrapped, private readonly AfterCommitQueue $queue)
    {
        parent::__construct($wrapped);
        $native = $wrapped->getNativeConnection();
        if (is_object($native)) {
            $queue->observe($native);
        }
    }

    /**
     * Runs a statement; a DBAL savepoint rollback or release is reported after it succeeded. Returns `int` (DBAL 3's
     * signature, a valid narrowing of DBAL 4's `int|string`, which is a string only beyond `PHP_INT_MAX` rows).
     */
    public function exec(string $sql): int
    {
        $result = (int) parent::exec($sql);
        $native = $this->getNativeConnection();
        if (is_object($native) && preg_match(self::SAVEPOINT, $sql, $match) === 1) {
            $level = (int) $match[2];
            if (strtoupper($match[1]) === 'RELEASE') {
                $this->queue->savepointReleased($native, $level);
            } else {
                $this->queue->savepointRolledBack($native, $level);
            }
        }

        return $result;
    }

    /**
     * Commits, then marks the work held for this connection as committed (it runs later, once DBAL is back at nesting
     * level 0: never inside this driver commit).
     */
    public function commit(): void
    {
        parent::commit();
        $native = $this->getNativeConnection();
        if (is_object($native)) {
            $this->queue->committed($native);
        }
    }

    /**
     * Rolls back and drops the work held for this connection (also when the rollback itself fails).
     */
    public function rollBack(): void
    {
        try {
            parent::rollBack();
        } finally {
            $native = $this->getNativeConnection();
            if (is_object($native)) {
                $this->queue->rolledBack($native);
            }
        }
    }
}
