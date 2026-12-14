<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Integration\Database;

use Doctrine\DBAL\Connection;
use Nowo\PollKitBundle\Domain\Enum\PollStatus;
use Nowo\PollKitBundle\Domain\Model\BallotId;
use Nowo\PollKitBundle\Domain\Model\OptionId;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\VoterRef;
use Nowo\PollKitBundle\Infrastructure\Dbal\DbalPollStore;
use Nowo\PollKitBundle\Infrastructure\Dbal\TableNames;
use Nowo\PollKitBundle\Tests\Fixtures\Application\Harness;
use Nowo\PollKitBundle\Tests\Fixtures\Application\OverridableStore;
use Nowo\PollKitBundle\Tests\Support\TestDatabase;
use Nowo\TransactionContract\ConcurrencyConflict;

use function array_map;

/**
 * REQ-RUNTIME-003 with a second connection on a real server (MySQL, MariaDB, PostgreSQL; skipped on SQLite): a vote
 * holds the poll's shared lock, so a close waits for it (and gives up with a conflict while it lasts); a close holds
 * the exclusive lock, so a vote waits; two first ballots of one voter on two connections end as one ballot; identifiers
 * that differ only by case or trailing space are different voters. The connection stays usable after each conflict.
 */
final class TwoConnectionsTest extends DatabaseTestCase
{
    private Connection $other;

    protected function setUp(): void
    {
        if (!TestDatabase::isServer()) {
            self::markTestSkipped('Two-connection race tests need MySQL, MariaDB or PostgreSQL (CI "Databases" job).');
        }
        parent::setUp();
        TestDatabase::shortLockWait($this->connection);
        $this->other = TestDatabase::connection();
        TestDatabase::shortLockWait($this->other);
    }

    protected function tearDown(): void
    {
        if (isset($this->other)) {
            if ($this->other->isTransactionActive()) {
                $this->other->rollBack();
            }
            $this->other->close();
        }
        parent::tearDown();
    }

    private function lockOnOther(PollId $id, bool $exclusive): void
    {
        $this->other->beginTransaction();
        $suffix = match (TestDatabase::family($this->other)) {
            'postgresql' => $exclusive ? 'FOR UPDATE' : 'FOR SHARE',
            'mariadb'    => $exclusive ? 'FOR UPDATE' : 'LOCK IN SHARE MODE',
            default      => $exclusive ? 'FOR UPDATE' : 'FOR SHARE',
        };
        $this->other->fetchAllAssociative('SELECT id FROM nowo_poll WHERE id = ? ' . $suffix, [$id->value]);
    }

    public function testCloseWaitsForAVoteInFlight(): void
    {
        $id = $this->textPoll();
        $this->lockOnOther($id, false);
        try {
            $this->h->operations->close($id, self::actor('owner'));
            self::fail('the close must wait for the vote');
        } catch (ConcurrencyConflict $e) {
            self::assertSame(3, $e->attempts);
            self::assertFalse($e->committed);
        }
        $this->other->rollBack();
        self::assertSame(PollStatus::Closed, $this->h->operations->close($id, self::actor('owner'))->status, 'the connection is usable');
    }

    public function testVoteWaitsForAClose(): void
    {
        $id     = $this->textPoll();
        $option = $this->h->queries->show($id, self::actor('alice'))->poll->options[0]->id;
        $this->lockOnOther($id, true);
        try {
            $this->h->operations->vote($id, [$option], self::actor('alice'));
            self::fail('the vote must wait for the close');
        } catch (ConcurrencyConflict) {
        }
        $this->other->rollBack();
        self::assertSame(0, $this->h->store->countBallots($id), 'nothing half-written');
        self::assertTrue($this->h->operations->vote($id, [$option], self::actor('alice'))->changed);
    }

    public function testParallelFirstBallotsOfOneVoterMakeOneBallot(): void
    {
        $id      = $this->textPoll();
        $options = $this->h->queries->show($id, self::actor('alice'))->poll->options;
        $other   = new Harness($this->other);
        $this->other->beginTransaction();
        $other->store->claimBallot($id, new VoterRef('alice'), new BallotId('01a2c3d4-0000-7000-8000-00000000b001'), $this->h->clock->now());
        try {
            $this->h->operations->vote($id, [$options[0]->id], self::actor('alice'));
            self::fail('the second claim waits for the first');
        } catch (ConcurrencyConflict) {
        }
        $this->other->commit();
        $receipt = $this->h->operations->vote($id, [$options[1]->id], self::actor('alice'));
        self::assertSame('01a2c3d4-0000-7000-8000-00000000b001', $receipt->ballot->id->value, 'the first claim is reused');
        self::assertSame(1, $this->h->store->countBallots($id));
    }

    public function testLookAlikeVotersAreDifferent(): void
    {
        $id                              = $this->textPoll();
        $option                          = $this->h->queries->show($id, self::actor('alice'))->poll->options[0]->id;
        $this->h->gate->grants['Alice']  = ['view', 'vote'];
        $this->h->gate->grants['alice '] = ['view', 'vote'];
        foreach (['alice', 'Alice', 'alice '] as $voter) {
            $this->h->operations->vote($id, [$option], self::actor($voter));
        }
        self::assertSame(3, $this->h->store->countBallots($id));
        self::assertNull($this->h->store->findBallot($id, new VoterRef('ALICE')));
    }

    public function testASecondTabSeesTheChoiceTheFirstTabJustCommitted(): void
    {
        // QPA-2: alice voted Pizza. Her second tab votes Pizza again while her first tab switches to Sushi and commits
        // after the second tab's unit began (its MySQL / MariaDB snapshot is older). The second tab must see Sushi
        // and store Pizza, never answer "unchanged" while Sushi is stored.
        $id      = $this->textPoll();
        $options = $this->h->queries->show($id, self::actor('alice'))->poll->options;
        $this->h->operations->vote($id, [$options[0]->id], self::actor('alice'));
        $store              = new OverridableStore(new DbalPollStore($this->connection, new TableNames()));
        $tab                = new Harness($this->connection, store: $store);
        $first              = new Harness($this->other);
        $store->beforeClaim = static function () use ($first, $id, $options, &$store): void {
            $store->beforeClaim = null;
            $first->operations->vote($id, [$options[1]->id], self::actor('alice'));
        };

        $receipt = $tab->operations->vote($id, [$options[0]->id], self::actor('alice'));

        self::assertTrue($receipt->changed);
        self::assertSame([$options[0]->id->value], array_map(static fn (OptionId $o): string => $o->value, $this->h->store->findBallot($id, new VoterRef('alice'))->choices ?? []));
        self::assertSame(3, $receipt->ballot->revision);
    }
}
