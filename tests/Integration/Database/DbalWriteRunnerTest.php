<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Integration\Database;

use Closure;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\DeadlockException;
use Nowo\PollKitBundle\Tests\Fixtures\Application\Harness;
use Nowo\PollKitBundle\Tests\Support\TestDatabase;
use Nowo\TransactionContract\ConcurrencyConflict;
use RuntimeException;
use Throwable;

/**
 * The write runner with the real transaction-doctrine write unit on the bundle's connection: commit, rollback, replay
 * after a lock conflict, the conflict after the last attempt, and one nested attempt (a savepoint) in a host transaction.
 */
final class DbalWriteRunnerTest extends DatabaseTestCase
{
    private function polls(): int
    {
        return TestDatabase::int($this->connection->fetchOne('SELECT COUNT(*) FROM nowo_poll'));
    }

    private function insert(string $id): void
    {
        $now = '2026-12-13 10:00:00';
        $this->connection->insert('nowo_poll', ['id' => $id, 'subject_kind' => 'k', 'subject_id' => 'i', 'question' => 'Q', 'description' => '', 'status' => 'open', 'mode' => 'single', 'min_choices' => 1, 'max_choices' => 1, 'option_kind' => 'text', 'results_visibility' => 'always', 'voter_visibility' => 'hidden', 'created_by' => 'o', 'created_at' => $now, 'updated_at' => $now, 'version' => 1]);
    }

    private function deadlock(): DeadlockException
    {
        $driver = new class('Deadlock found', 1213) extends RuntimeException implements DriverException {
            public function getSQLState(): string
            {
                return '40001';
            }
        };

        return new DeadlockException($driver, null);
    }

    /**
     * @param Closure(): mixed $call
     */
    private function failure(Closure $call): Throwable
    {
        try {
            $call();
        } catch (Throwable $e) {
            return $e;
        }
        self::fail('no failure');
    }

    public function testAUnitCommitsOrRollsBack(): void
    {
        $runner = Harness::writer($this->connection);
        self::assertSame('done', $runner->write(function (): string {
            self::assertTrue($this->connection->isTransactionActive());
            $this->insert('a');

            return 'done';
        }));
        self::assertSame(1, $this->polls());
        self::assertFalse($this->connection->isTransactionActive());

        $failure = $this->failure(fn (): mixed => $runner->write(function (): never {
            $this->insert('b');

            throw new RuntimeException('failed');
        }));
        self::assertSame('failed', $failure->getMessage());
        self::assertSame(1, $this->polls());
        self::assertSame(0, $this->connection->getTransactionNestingLevel());
    }

    public function testALockConflictIsReplayedThenSucceeds(): void
    {
        $attempts = 0;
        $result   = Harness::writer($this->connection)->write(function () use (&$attempts): int {
            ++$attempts;
            $this->insert('c' . $attempts);
            if ($attempts < 3) {
                throw $this->deadlock();
            }

            return $attempts;
        });

        self::assertSame(3, $result);
        self::assertSame(['c3'], $this->connection->fetchFirstColumn('SELECT id FROM nowo_poll'), 'the failed attempts were rolled back');
    }

    public function testTheConflictSurfacesAfterTheLastAttempt(): void
    {
        $conflict = $this->failure(fn (): mixed => Harness::writer($this->connection, 2)->write(fn (): never => throw $this->deadlock()));

        self::assertInstanceOf(ConcurrencyConflict::class, $conflict);
        self::assertSame(2, $conflict->attempts);
        self::assertSame(0, $this->connection->getTransactionNestingLevel());
    }

    public function testInsideAHostTransactionTheUnitRunsOnceAsASavepoint(): void
    {
        $runs = 0;
        $this->connection->beginTransaction();
        Harness::writer($this->connection)->write(function () use (&$runs): void {
            ++$runs;
            self::assertSame(2, $this->connection->getTransactionNestingLevel());
            $this->insert('d');
        });
        self::assertSame(1, $runs);
        self::assertSame(1, $this->connection->getTransactionNestingLevel());
        self::assertSame(1, $this->polls());
        $this->connection->rollBack();

        self::assertSame(0, $this->polls());
    }
}
