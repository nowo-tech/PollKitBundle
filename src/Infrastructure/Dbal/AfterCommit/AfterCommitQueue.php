<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Dbal\AfterCommit;

use Closure;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;
use Throwable;
use WeakMap;

use function count;

/**
 * Work (events, audit) of write units that joined a host transaction, held until that transaction has committed
 * (REQ-ARCH-001 rule 7). Keyed weakly by the native connection: {@see AfterCommitConnection} reports the outermost
 * driver COMMIT (the work becomes **committed**) and ROLLBACK (pending work is dropped). Each item remembers the DBAL
 * nesting level it was held at, so a host `ROLLBACK TO SAVEPOINT` of that level (or an outer one) drops it, and a
 * `RELEASE SAVEPOINT` moves it to the enclosing level. Only connections opened through
 * {@see AfterCommitMiddleware} are observed; the runner runs work at once on any other connection.
 *
 * Committed work never runs inside the driver commit: DBAL lowers its nesting level only after the driver commit
 * returns, so a listener writing on the same connection there would open a savepoint outside any transaction (the pattern of DrawKitBundle and SplitKitBundle 0.1.0).
 * {@see drain()} runs it once the DBAL connection is back at nesting level 0 with no transaction open: at the next call
 * of the bundle's write runner and at the end of the main request, console command or Messenger message
 * ({@see AfterCommitBoundaryListener}). A host may also call {@see drain()} itself right after its commit.
 *
 * Worker-safe (FrankenPHP, kernel not reset): at every boundary committed work is drained and whatever cannot run
 * (never committed, or a transaction still open) is dropped with a warning, never carried into the next unit of work;
 * `kernel.reset` drops it too.
 */
final class AfterCommitQueue implements ResetInterface
{
    /** @var WeakMap<object, list<array{int, Closure(): void}>> work of the open host transaction and its level, by native connection */
    private WeakMap $pending;

    /** @var WeakMap<object, list<Closure(): void>> work whose host transaction committed, by native connection */
    private WeakMap $committed;

    /** @var WeakMap<object, Connection> the DBAL connection of each native connection with held work */
    private WeakMap $connections;

    /** @var WeakMap<object, true> */
    private WeakMap $observed;

    /**
     * @param LoggerInterface|null $logger failures of held work are logged here, never thrown (the data is committed)
     */
    public function __construct(private readonly ?LoggerInterface $logger = null)
    {
        // @igor-ignore - weak per-connection state, drained or emptied at every request / command / message boundary and on kernel.reset.
        $this->pending = new WeakMap();
        // @igor-ignore - weak per-connection state, drained or emptied at every request / command / message boundary and on kernel.reset.
        $this->committed = new WeakMap();
        // @igor-ignore - weak per-connection state, drained or emptied at every request / command / message boundary and on kernel.reset.
        $this->connections = new WeakMap();
        // @igor-ignore - weak set of connections opened through the middleware; holds no request data.
        $this->observed = new WeakMap();
    }

    /**
     * The middleware opened this native connection: its commits and rollbacks are reported.
     */
    public function observe(object $nativeConnection): void
    {
        // @igor-ignore - weak set of connections opened through the middleware; holds no request data.
        $this->observed[$nativeConnection] = true;
    }

    /**
     * Whether commits and rollbacks of this native connection are reported.
     */
    public function observes(object $nativeConnection): bool
    {
        return isset($this->observed[$nativeConnection]);
    }

    /**
     * Holds work until the outermost transaction of this connection has committed and DBAL is back at level 0. The
     * work belongs to the connection's current nesting level (the host's innermost open transaction or savepoint).
     *
     * @param Closure(): void $work
     */
    public function hold(object $nativeConnection, Connection $connection, Closure $work): void
    {
        // @igor-ignore - weak per-connection state, drained or emptied at every boundary and on kernel.reset.
        $this->connections[$nativeConnection] = $connection;
        // @igor-ignore - weak per-connection state, drained or emptied at every boundary and on kernel.reset.
        $this->pending[$nativeConnection] = [...($this->pending[$nativeConnection] ?? []), [$connection->getTransactionNestingLevel(), $work]];
    }

    /**
     * A savepoint of nesting level `$level` was rolled back: the work held at that level or deeper is undone with it.
     */
    public function savepointRolledBack(object $nativeConnection, int $level): void
    {
        $kept = [];
        foreach ($this->pending[$nativeConnection] ?? [] as $item) {
            if ($item[0] < $level) {
                $kept[] = $item;
            }
        }
        $this->replacePending($nativeConnection, $kept);
    }

    /**
     * A savepoint of nesting level `$level` was released: its work now belongs to the enclosing level.
     */
    public function savepointReleased(object $nativeConnection, int $level): void
    {
        $moved = [];
        foreach ($this->pending[$nativeConnection] ?? [] as [$heldAt, $work]) {
            $moved[] = [$heldAt >= $level ? $level - 1 : $heldAt, $work];
        }
        $this->replacePending($nativeConnection, $moved);
    }

    /**
     * The outermost transaction of this connection committed (called from inside the driver commit): its pending work
     * becomes committed work. Nothing runs here.
     */
    public function committed(object $nativeConnection): void
    {
        $work = [];
        foreach ($this->pending[$nativeConnection] ?? [] as $item) {
            $work[] = $item[1];
        }
        unset($this->pending[$nativeConnection]);
        if ($work !== []) {
            // @igor-ignore - weak per-connection state, drained or emptied at every boundary and on kernel.reset.
            $this->committed[$nativeConnection] = [...($this->committed[$nativeConnection] ?? []), ...$work];
        }
    }

    /**
     * The outermost transaction of this connection rolled back: forgets its pending work.
     */
    public function rolledBack(object $nativeConnection): void
    {
        unset($this->pending[$nativeConnection]);
    }

    /**
     * Runs the committed work of every connection that is back at nesting level 0 with no transaction open (work
     * that runs a write may commit more work: drained in the same call). A failure is logged, never thrown.
     *
     * @return int work items run
     */
    public function drain(): int
    {
        $ran = 0;
        do {
            $batch = [];
            foreach ($this->committed as $native => $work) {
                $connection = $this->connections[$native] ?? null;
                if ($connection instanceof Connection && $connection->getTransactionNestingLevel() === 0 && !$connection->isTransactionActive()) {
                    $batch[] = $work;
                    unset($this->committed[$native]);
                }
            }
            foreach ($batch as $work) {
                foreach ($work as $item) {
                    ++$ran;
                    try {
                        $item();
                    } catch (Throwable $failure) {
                        $this->logger?->error('Poll kit after-commit work failed after the host transaction committed.', ['exception' => $failure::class]);
                    }
                }
            }
        } while ($batch !== []);

        return $ran;
    }

    /**
     * How many work items are held, pending or committed (all connections).
     */
    public function heldCount(): int
    {
        $count = 0;
        foreach ([$this->pending, $this->committed] as $map) {
            foreach ($map as $work) {
                $count += count($work);
            }
        }

        return $count;
    }

    /**
     * Drops everything still held (request / command / message boundary after {@see drain()}, `kernel.reset`): work of
     * a transaction that never committed, or committed work whose connection still has a transaction open.
     */
    public function reset(): void
    {
        $count = $this->heldCount();
        if ($count > 0) {
            $this->logger?->warning('Poll kit dropped after-commit work that could not run (no commit, or a transaction still open).', ['count' => $count]);
        }
        // @igor-ignore - weak per-connection state, drained or emptied at every boundary and on kernel.reset.
        $this->pending = new WeakMap();
        // @igor-ignore - weak per-connection state, drained or emptied at every boundary and on kernel.reset.
        $this->committed = new WeakMap();
        // @igor-ignore - weak per-connection state, drained or emptied at every boundary and on kernel.reset.
        $this->connections = new WeakMap();
    }

    /**
     * @param list<array{int, Closure(): void}> $items
     */
    private function replacePending(object $nativeConnection, array $items): void
    {
        if ($items === []) {
            unset($this->pending[$nativeConnection]);

            return;
        }
        // @igor-ignore - weak per-connection state, drained or emptied at every boundary and on kernel.reset.
        $this->pending[$nativeConnection] = $items;
    }
}
