<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Integration\Database;

use DateTimeImmutable;
use LogicException;
use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\BallotId;
use Nowo\PollKitBundle\Domain\Model\Poll;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Model\VoterRef;
use Nowo\PollKitBundle\Infrastructure\Dbal\DbalPollStore;
use Nowo\PollKitBundle\Infrastructure\Dbal\TableNames;
use Nowo\PollKitBundle\Tests\Fixtures\Application\Harness;
use Nowo\PollKitBundle\Tests\Fixtures\Application\OverridableStore;
use Nowo\PollKitBundle\Tests\Support\TestDatabase;

/**
 * Store and operation edge cases that need a concurrent change or a folding collation: simulated with a decorated
 * store, or by recreating the ballot table with a case-insensitive voter column (SQLite only).
 */
final class StoreEdgeCasesTest extends DatabaseTestCase
{
    private const BALLOT_A = '0197a1b2-c3d4-7e5f-8a6b-7c8d9e0f1a01';

    private const BALLOT_B = '0197a1b2-c3d4-7e5f-8a6b-7c8d9e0f1a02';

    private function store(): DbalPollStore
    {
        return new DbalPollStore($this->connection, new TableNames());
    }

    private function foldingBallotTable(): void
    {
        if (TestDatabase::family($this->connection) !== 'sqlite') {
            self::markTestSkipped('Needs SQLite to recreate the ballot table with a folding collation.');
        }
        $this->connection->executeStatement('DROP TABLE nowo_poll_ballot');
        $this->connection->executeStatement('CREATE TABLE nowo_poll_ballot (id VARCHAR(36) NOT NULL PRIMARY KEY, poll_id VARCHAR(36) NOT NULL, voter_id VARCHAR(191) NOT NULL COLLATE NOCASE, revision INTEGER NOT NULL, cast_at DATETIME NOT NULL, updated_at DATETIME NOT NULL)');
        $this->connection->executeStatement('CREATE UNIQUE INDEX uniq_ballot_voter ON nowo_poll_ballot (poll_id, voter_id)');
    }

    public function testDeletingNoPollsDeletesNothing(): void
    {
        self::assertSame(0, $this->store()->delete([]));
    }

    public function testAFoldingBallotCollationIsRefused(): void
    {
        $this->foldingBallotTable();
        $poll  = $this->textPoll();
        $store = $this->store();
        $now   = new DateTimeImmutable('2026-12-13 10:00:00');
        $store->claimBallot($poll, new VoterRef('bob'), new BallotId(self::BALLOT_A), $now);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('does not compare voter ids exactly');
        $store->claimBallot($poll, new VoterRef('Bob'), new BallotId(self::BALLOT_B), $now);
    }

    public function testALookAlikeBallotIsSkippedWhenListingAVotersBallots(): void
    {
        $this->foldingBallotTable();
        $poll  = $this->textPoll();
        $store = $this->store();
        $store->claimBallot($poll, new VoterRef('bob'), new BallotId(self::BALLOT_A), new DateTimeImmutable('2026-12-13 10:00:00'));

        self::assertSame([], $store->ballotsOf(new VoterRef('Bob'), 10));
        self::assertCount(1, $store->ballotsOf(new VoterRef('bob'), 10));
    }

    public function testBallotsOfPagesByBallotId(): void
    {
        $store = $this->store();
        $now   = new DateTimeImmutable('2026-12-13 10:00:00');
        $voter = new VoterRef('alice');
        $store->claimBallot($this->textPoll(), $voter, new BallotId(self::BALLOT_A), $now);
        $store->claimBallot($this->textPoll(), $voter, new BallotId(self::BALLOT_B), $now);

        $page = $store->ballotsOf($voter, 10, new BallotId(self::BALLOT_A));
        self::assertCount(1, $page);
        self::assertSame(self::BALLOT_B, $page[0]['ballot']->id->value);
    }

    public function testABallotWhosePollIsMissingIsSkipped(): void
    {
        if (TestDatabase::family($this->connection) !== 'sqlite') {
            self::markTestSkipped('Needs SQLite (foreign keys off) to leave a ballot without its poll.');
        }
        $this->connection->insert('nowo_poll_ballot', ['id' => self::BALLOT_A, 'poll_id' => '0197a1b2-c3d4-7e5f-8a6b-7c8d9e0f1aff', 'voter_id' => 'alice', 'revision' => 0, 'cast_at' => '2026-12-13 10:00:00', 'updated_at' => '2026-12-13 10:00:00']);

        self::assertSame([], $this->store()->ballotsOf(new VoterRef('alice'), 10));
    }

    public function testCopySubjectSkipsAPollDeletedBeforeItIsRead(): void
    {
        $first       = $this->textPoll();
        $second      = $this->textPoll();
        $store       = new OverridableStore($this->store());
        $h           = new Harness($this->connection, store: $store);
        $store->lock = fn (PollId $id, bool $exclusive): ?Poll => $id->equals($first) ? null : $this->store()->lock($id, $exclusive);

        $copied = $h->operations->copySubject($this->subject, new SubjectRef('app.plan', 'plan-2'), ActorRef::system(Channel::Host));

        self::assertCount(1, $copied);
        self::assertNotEquals($second, $copied[0]);
    }

    public function testForgetVoterSkipsABallotWhosePollWasDeletedMeanwhile(): void
    {
        $id = $this->textPoll();
        $this->h->operations->vote($id, [$this->h->queries->show($id, self::actor('alice'))->poll->options[0]->id], self::actor('alice'));
        $store       = new OverridableStore($this->store());
        $h           = new Harness($this->connection, store: $store);
        $store->lock = static fn (): ?Poll => null;

        $result = $h->operations->forgetVoter(new VoterRef('alice'), ActorRef::system(Channel::Console));

        self::assertSame([0, 0, 0], [$result->deleted, $result->tombstoned, $result->skipped]);
    }

    public function testCloseDueSkipsAPollThatIsNoLongerDue(): void
    {
        $id                 = $this->textPoll(closesAt: new DateTimeImmutable('2027-01-01 10:00:00'));
        $store              = new OverridableStore($this->store());
        $h                  = new Harness($this->connection, store: $store);
        $store->dueForClose = static fn (): array => [$id];

        self::assertSame(0, $h->operations->closeDue(ActorRef::system(Channel::Console)), 'open but its close date has not passed');

        $store->lock = static fn (): ?Poll => null;
        self::assertSame(0, $h->operations->closeDue(ActorRef::system(Channel::Console)), 'deleted before the lock');
    }
}
