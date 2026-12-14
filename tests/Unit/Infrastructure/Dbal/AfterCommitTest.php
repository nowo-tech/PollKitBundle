<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Unit\Infrastructure\Dbal;

use ArrayObject;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use LogicException;
use Nowo\PollKitBundle\Infrastructure\Dbal\AfterCommit\AfterCommitBoundaryListener;
use Nowo\PollKitBundle\Infrastructure\Dbal\AfterCommit\AfterCommitConnection;
use Nowo\PollKitBundle\Infrastructure\Dbal\AfterCommit\AfterCommitQueue;
use Nowo\PollKitBundle\Infrastructure\Dbal\DbalWriteRunner;
use Nowo\PollKitBundle\Tests\Fixtures\Application\RecordingLogger;
use Nowo\TransactionContract\TransactionRunnerInterface;
use Nowo\TransactionDoctrine\WriteUnit\WriteUnitInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\FinishRequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * The after-commit queue, its boundary listener and the write runner's hand-over (QPA-1, the DrawKitBundle 0.1.0
 * pattern): committed work runs only once DBAL is back at nesting level 0, never inside the driver commit.
 */
final class AfterCommitTest extends TestCase
{
    #[Test]
    public function committedWorkRunsOnlyOnceTheConnectionIsBackAtLevelZero(): void
    {
        $logger = new RecordingLogger();
        $queue  = new AfterCommitQueue($logger);
        $native = new stdClass();
        /** @var ArrayObject<string, int> $state */
        $state      = new ArrayObject(['level' => 1]);
        $connection = $this->createMock(Connection::class);
        $connection->method('getTransactionNestingLevel')->willReturnCallback(static fn (): int => (int) $state['level']);
        $connection->method('isTransactionActive')->willReturnCallback(static fn (): bool => $state['level'] > 0);
        /** @var ArrayObject<int, string> $ran */
        $ran = new ArrayObject();
        $queue->hold($native, $connection, static function (): never {
            throw new RuntimeException('listener down');
        });
        $queue->hold($native, $connection, static function () use ($ran): void {
            $ran[] = 'second';
        });

        self::assertSame(0, $queue->drain());
        // The driver COMMIT: DBAL still reports level 1 until it returns, so nothing may run.
        $queue->committed($native);
        self::assertSame(0, $queue->drain());
        self::assertSame([], $ran->getArrayCopy());
        self::assertSame(2, $queue->heldCount());

        $state['level'] = 0;
        self::assertSame(2, $queue->drain());
        self::assertSame(['second'], $ran->getArrayCopy());
        self::assertSame('Poll kit after-commit work failed after the host transaction committed.', $logger->records[0]['message']);
        self::assertSame(0, $queue->heldCount());
        $queue->committed(new stdClass());
        self::assertSame(0, $queue->heldCount(), 'a commit without held work holds nothing');
    }

    #[Test]
    public function aRollbackDropsPendingWorkAndTheBoundaryRunsCommittedWork(): void
    {
        $logger     = new RecordingLogger();
        $queue      = new AfterCommitQueue($logger);
        $listener   = new AfterCommitBoundaryListener($queue);
        $kernel     = $this->createStub(HttpKernelInterface::class);
        $connection = $this->connection(false);
        $rolled     = new stdClass();
        $done       = new stdClass();
        /** @var ArrayObject<int, string> $ran */
        $ran = new ArrayObject();
        $queue->hold($rolled, $connection, static function () use ($ran): void {
            $ran[] = 'rolled back';
        });
        $queue->rolledBack($rolled);
        $queue->hold($done, $connection, static function () use ($ran): void {
            $ran[] = 'committed';
        });
        $queue->committed($done);

        $listener->onFinishRequest(new FinishRequestEvent($kernel, new Request(), HttpKernelInterface::SUB_REQUEST));
        self::assertSame([], $ran->getArrayCopy());
        $listener->onFinishRequest(new FinishRequestEvent($kernel, new Request(), HttpKernelInterface::MAIN_REQUEST));
        self::assertSame(['committed'], $ran->getArrayCopy());
        self::assertSame(0, $queue->heldCount());

        // Work of a transaction still open at the boundary is dropped with a warning, never carried over.
        $open = new stdClass();
        $queue->hold($open, $connection, static function () use ($ran): void {
            $ran[] = 'never';
        });
        $listener->onBoundary();
        self::assertSame(['committed'], $ran->getArrayCopy());
        self::assertSame('Poll kit dropped after-commit work that could not run (no commit, or a transaction still open).', $logger->records[0]['message']);
        self::assertSame(0, $queue->heldCount());
    }

    #[Test]
    public function afterCommitRunsAtOnceWithoutAnObservedHostTransaction(): void
    {
        $ran  = 0;
        $work = static function () use (&$ran): void {
            ++$ran;
        };
        // No transaction open.
        $this->runner($this->connection(false), new AfterCommitQueue())->afterCommit($work);
        // A host transaction, but no queue.
        $this->runner($this->connection(true))->afterCommit($work);
        // A host transaction on a connection the middleware never saw.
        $queue = new AfterCommitQueue();
        $this->runner($this->connection(true), $queue)->afterCommit($work);
        // No connection at all (a runner built without one).
        $this->runner(null, $queue)->afterCommit($work);

        self::assertSame(4, $ran);
        self::assertSame(0, $queue->heldCount());
        self::assertSame(1, $this->runner($this->connection(false), $queue)->write(static fn (): int => 1));
    }

    #[Test]
    public function anObservedHostTransactionHoldsTheWork(): void
    {
        $queue      = new AfterCommitQueue();
        $native     = new stdClass();
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->method('getNativeConnection')->willReturn($native);
        $queue->observe($native);
        $ran = 0;
        $this->runner($connection, $queue)->afterCommit(static function () use (&$ran): void {
            ++$ran;
        });
        self::assertSame([0, 1], [$ran, $queue->heldCount()]);
        $queue->reset();
        self::assertSame(0, $queue->heldCount());
    }

    #[Test]
    public function workFollowsTheSavepointLevelItWasHeldAt(): void
    {
        // rolling back a savepoint drops the work held at its level or deeper; a release moves it up a level.
        $queue  = new AfterCommitQueue();
        $native = new stdClass();
        /** @var ArrayObject<string, int> $state */
        $state      = new ArrayObject(['level' => 2]);
        $connection = $this->createMock(Connection::class);
        $connection->method('getTransactionNestingLevel')->willReturnCallback(static fn (): int => (int) $state['level']);
        $connection->method('isTransactionActive')->willReturnCallback(static fn (): bool => $state['level'] > 0);
        $work = static function (): void {
        };
        $queue->hold($native, $connection, $work);
        $state['level'] = 3;
        $queue->hold($native, $connection, $work);

        $queue->savepointReleased($native, 3);
        $queue->savepointRolledBack($native, 3);
        self::assertSame(2, $queue->heldCount(), 'the released work belongs to level 2 now');
        $queue->savepointRolledBack($native, 2);
        self::assertSame(0, $queue->heldCount());
        $queue->savepointReleased($native, 2);
        $queue->savepointRolledBack(new stdClass(), 2);
        self::assertSame(0, $queue->heldCount());
    }

    #[Test]
    public function theDriverConnectionReportsDoctrineSavepointStatements(): void
    {
        if (interface_exists('Doctrine\\DBAL\\VersionAwarePlatformDriver')) {
            self::markTestSkipped('DBAL 3 declares getNativeConnection() as a @method only; the Database suite covers it there.');
        }
        $queue  = new AfterCommitQueue();
        $native = new stdClass();
        $driver = $this->createMock(DriverConnection::class);
        $driver->method('getNativeConnection')->willReturn($native);
        $driver->method('exec')->willReturn(0);
        $wrapped    = new AfterCommitConnection($driver, $queue);
        $connection = $this->createMock(Connection::class);
        $connection->method('getTransactionNestingLevel')->willReturn(3);
        $connection->method('isTransactionActive')->willReturn(true);
        $queue->hold($native, $connection, static function (): void {
        });

        self::assertSame(0, $wrapped->exec('RELEASE SAVEPOINT DOCTRINE2_SAVEPOINT_3'));
        $wrapped->exec('ROLLBACK TO SAVEPOINT my_own_2');
        $wrapped->exec('SELECT 1');
        $wrapped->exec('rollback to savepoint DOCTRINE_3');
        self::assertSame(1, $queue->heldCount(), 'released to level 2: a rollback of level 3 keeps it');
        $wrapped->exec('ROLLBACK TO SAVEPOINT DOCTRINE_2');
        self::assertSame(0, $queue->heldCount());
    }

    #[Test]
    public function dbal3WithoutSavepointsInsideAnOpenTransactionFailsFast(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->method('getNestTransactionsWithSavepoints')->willReturn(false);
        DbalWriteRunner::requireSavepoints($connection, false);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('use_savepoints: true');
        DbalWriteRunner::requireSavepoints($connection, true);
    }

    private function runner(?Connection $connection, ?AfterCommitQueue $queue = null): DbalWriteRunner
    {
        $unit = new class implements WriteUnitInterface {
            public function run(callable $work): mixed
            {
                return $work(1, null);
            }
        };
        $transactions = new class implements TransactionRunnerInterface {
            public function run(callable $operation): mixed
            {
                return $operation();
            }
        };

        return new DbalWriteRunner($unit, $transactions, $connection, $queue);
    }

    private function connection(bool $inTransaction): Connection
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn($inTransaction);
        $connection->method('getTransactionNestingLevel')->willReturn($inTransaction ? 1 : 0);
        $connection->method('getNativeConnection')->willReturn(new stdClass());

        return $connection;
    }
}
