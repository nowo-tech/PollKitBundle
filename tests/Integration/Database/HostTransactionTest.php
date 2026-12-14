<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Integration\Database;

use ArrayObject;
use Doctrine\DBAL\Connection;
use Nowo\PollKitBundle\Domain\Event\BallotCastEvent;
use Nowo\PollKitBundle\Domain\Exception\PollNotOpenException;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\VoterRef;
use Nowo\PollKitBundle\Infrastructure\Dbal\AfterCommit\AfterCommitBoundaryListener;
use Nowo\PollKitBundle\Infrastructure\Dbal\AfterCommit\AfterCommitQueue;
use Nowo\PollKitBundle\Tests\Fixtures\Application\Harness;
use Nowo\PollKitBundle\Tests\Fixtures\Application\RecordingLogger;
use Nowo\PollKitBundle\Tests\Support\TestDatabase;

use function count;

/**
 * QPA-1 (REQ-ARCH-001 rule 7): a host calls the bundle inside its own transaction on the same connection, through the
 * production write runner and the after-commit middleware. The unit runs once as a nested level; the host's rollback
 * (or the rollback of the savepoint it ran in) undoes it and drops its events, audit and cache eviction; they run
 * after the host's outermost commit, once DBAL is back at nesting level 0, never inside the driver commit; a listener
 * may then write on the same connection. On every platform of the matrix.
 */
final class HostTransactionTest extends DatabaseTestCase
{
    private AfterCommitQueue $queue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection->close();
        $this->queue                              = new AfterCommitQueue(new RecordingLogger());
        [$this->connection, $this->entityManager] = TestDatabase::fresh(afterCommit: $this->queue);
        $this->h                                  = new Harness($this->connection, afterCommit: $this->queue);
    }

    protected function tearDown(): void
    {
        while (isset($this->connection) && $this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
        parent::tearDown();
    }

    private function boundary(): void
    {
        (new AfterCommitBoundaryListener($this->queue))->onBoundary();
    }

    /**
     * @return array{PollId, string}
     */
    private function pollAndOption(): array
    {
        $id = $this->textPoll();

        return [$id, $this->h->queries->show($id, self::actor('alice'))->poll->options[0]->id->value];
    }

    public function testTheHostRollbackUndoesTheVoteAndDropsItsEffects(): void
    {
        [$id, $option] = $this->pollAndOption();
        $audits        = count($this->h->audit->records);
        $this->connection->beginTransaction();
        $this->h->operations->vote($id, [$option], self::actor('alice'));
        self::assertSame(1, $this->connection->getTransactionNestingLevel());
        self::assertNotContains('BallotCastEvent', $this->h->events->names(), 'dispatched before the host committed');
        $this->connection->rollBack();
        $this->boundary();

        self::assertNull($this->h->store->findBallot($id, new VoterRef('alice')));
        self::assertNotContains('BallotCastEvent', $this->h->events->names());
        self::assertCount($audits, $this->h->audit->records);
        self::assertSame(0, $this->queue->heldCount());
    }

    public function testEffectsFollowTheOuterCommitAndNeverRunInsideIt(): void
    {
        [$id, $option] = $this->pollAndOption();
        $this->connection->beginTransaction();
        $this->connection->beginTransaction();
        $this->h->operations->close($id, self::actor('owner'));
        $this->connection->commit();
        self::assertGreaterThan(0, $this->queue->heldCount(), 'an inner commit runs nothing');
        $this->connection->commit();
        self::assertNotContains('PollClosedEvent', $this->h->events->names(), 'never inside the driver commit');

        $this->boundary();

        self::assertContains('PollClosedEvent', $this->h->events->names());
        self::assertSame('poll.close', $this->h->audit->actions()[count($this->h->audit->actions()) - 1]);
        self::assertSame(0, $this->queue->heldCount());
        self::assertNotSame('', $option);
    }

    public function testTheNextBundleWriteRunsWhatTheHostCommitted(): void
    {
        [$id, $option] = $this->pollAndOption();
        $this->connection->beginTransaction();
        $this->h->operations->vote($id, [$option], self::actor('alice'));
        $this->connection->commit();

        $this->h->operations->vote($id, [$option], self::actor('bob'));

        self::assertCount(2, array_filter($this->h->events->events, static fn (object $e): bool => $e instanceof BallotCastEvent));
        self::assertSame(0, $this->queue->heldCount());
    }

    public function testAListenerMayWriteOnTheSameConnectionAfterTheHostCommit(): void
    {
        [$id, $option] = $this->pollAndOption();
        $connection    = $this->connection;
        $operations    = $this->h->operations;
        /** @var ArrayObject<int, array{int, bool}> $seen */
        $seen                      = new ArrayObject();
        $this->h->events->listener = static function (object $event) use ($connection, $operations, $id, $option, $seen): void {
            if (!$event instanceof BallotCastEvent || $event->voter->id !== 'alice') {
                return;
            }
            $seen[] = [$connection->getTransactionNestingLevel(), $connection->isTransactionActive()];
            // A host listener writes through the bundle (its own write unit) and through its own transaction.
            $operations->vote($id, [$option], self::actor('bob'));
            $connection->transactional(static fn (Connection $c): int => (int) $c->executeStatement('UPDATE nowo_poll SET updated_at = updated_at WHERE id = ?', [$id->value]));
        };

        $this->connection->beginTransaction();
        $this->h->operations->vote($id, [$option], self::actor('alice'));
        $this->connection->commit();
        self::assertSame([], $seen->getArrayCopy());
        $this->boundary();

        self::assertSame([[0, false]], $seen->getArrayCopy());
        self::assertFalse($this->connection->isTransactionActive());
        self::assertSame(2, $this->h->store->countBallots($id));
        self::assertSame(0, $this->queue->heldCount());
    }

    public function testARolledBackHostSavepointDropsTheWorkHeldInsideIt(): void
    {
        [$id, $option] = $this->pollAndOption();
        $this->connection->beginTransaction();
        $this->connection->beginTransaction();
        $this->h->operations->vote($id, [$option], self::actor('alice'));
        self::assertGreaterThan(0, $this->queue->heldCount());
        $this->connection->rollBack();
        self::assertSame(0, $this->queue->heldCount(), 'dropped with the savepoint');
        $this->connection->commit();
        $this->boundary();

        self::assertNull($this->h->store->findBallot($id, new VoterRef('alice')));
        self::assertNotContains('BallotCastEvent', $this->h->events->names());
    }

    public function testWorkOfAReleasedSavepointSurvivesALaterSavepointRollback(): void
    {
        [$id, $option] = $this->pollAndOption();
        $this->connection->beginTransaction();
        $this->connection->beginTransaction();
        $this->h->operations->vote($id, [$option], self::actor('alice'));
        $this->connection->commit();
        $held = $this->queue->heldCount();
        $this->connection->beginTransaction();
        $this->connection->executeStatement('UPDATE nowo_poll SET updated_at = updated_at WHERE id = ?', [$id->value]);
        $this->connection->rollBack();
        self::assertSame($held, $this->queue->heldCount());
        $this->connection->commit();
        $this->boundary();

        self::assertNotNull($this->h->store->findBallot($id, new VoterRef('alice')));
        self::assertContains('BallotCastEvent', $this->h->events->names());
    }

    public function testARefusedOperationLeavesTheHostTransactionUsable(): void
    {
        [$id, $option] = $this->pollAndOption();
        $this->h->operations->close($id, self::actor('owner'));
        $this->connection->beginTransaction();
        try {
            $this->h->operations->vote($id, [$option], self::actor('alice'));
            self::fail('A closed poll accepted a vote.');
        } catch (PollNotOpenException) {
            self::assertSame(1, $this->connection->getTransactionNestingLevel());
        }
        $this->h->operations->reopen($id, self::actor('owner'));
        $this->h->operations->vote($id, [$option], self::actor('alice'));
        $this->connection->commit();
        $this->boundary();

        self::assertNotNull($this->h->store->findBallot($id, new VoterRef('alice')));
        self::assertContains('PollReopenedEvent', $this->h->events->names());
    }
}
