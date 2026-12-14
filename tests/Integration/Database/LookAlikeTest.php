<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Integration\Database;

use Nowo\PollKitBundle\Application\Command\CreatePoll;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\OptionInput;
use Nowo\PollKitBundle\Domain\Model\Poll;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Model\VoterRef;
use Nowo\PollKitBundle\Tests\Support\TestDatabase;

use function array_map;

/**
 * QPA-3 (REQ-SEC-006): a host whose tables fold case (a DDL that ignored the reference binary collations; MySQL /
 * MariaDB `utf8mb4_general_ci`, SQLite `NOCASE`) still gets exact identifiers on every lookup path: subject lists,
 * counts and keyset scans, ballot deletion, the polls of a creator and the creator erasure. Skipped on PostgreSQL,
 * which compares bytes whatever the DDL.
 */
final class LookAlikeTest extends DatabaseTestCase
{
    private SubjectRef $lookAlike;

    protected function setUp(): void
    {
        parent::setUp();
        if (!TestDatabase::fold($this->connection, 'nowo_poll', ['subject_kind', 'subject_id', 'created_by'])) {
            self::markTestSkipped('PostgreSQL compares bytes whatever the collation.');
        }
        TestDatabase::fold($this->connection, 'nowo_poll_ballot', ['voter_id']);
        $this->lookAlike                = new SubjectRef('app.plan', 'PLAN-1');
        $this->h->gate->grants['Owner'] = ['*'];
        $this->h->gate->grants['Alice'] = ['view', 'vote'];
    }

    /**
     * @param list<PollId> $ids
     *
     * @return list<string>
     */
    private static function values(array $ids): array
    {
        return array_map(static fn (PollId $id): string => $id->value, $ids);
    }

    public function testSubjectLookupsSkipLookAlikeSubjectsAndKeepScanning(): void
    {
        // Two look-alike polls first (older ids), then the exact one: a chunk of 2 holds only look-alikes.
        $this->textPoll(subject: $this->lookAlike);
        $this->textPoll(subject: $this->lookAlike);
        $exact = $this->textPoll();

        self::assertSame(1, $this->h->store->countForSubject($this->subject));
        self::assertSame([$exact->value], self::values($this->h->store->idsForSubject($this->subject, 2)));
        self::assertSame(2, $this->h->store->countForSubject($this->lookAlike));
    }

    public function testSubjectListsSkipLookAlikesAndKeepScanning(): void
    {
        // Newest first: the two newest polls are look-alikes, the exact one is older.
        $exact = $this->textPoll();
        $this->textPoll(subject: $this->lookAlike);
        $this->textPoll(subject: $this->lookAlike);

        $polls = $this->h->store->listForSubject($this->subject, null, 2);
        self::assertSame([$exact->value], array_map(static fn (Poll $poll): string => $poll->id->value, $polls));
        self::assertCount(1, $this->h->queries->listForSubject($this->subject, self::actor('owner'))->items);
    }

    public function testALookAlikeVoterNeverDeletesAnotherBallot(): void
    {
        $id     = $this->textPoll();
        $option = $this->h->queries->show($id, self::actor('alice'))->poll->options[0]->id;
        $this->h->operations->vote($id, [$option], self::actor('alice'));

        self::assertFalse($this->h->store->deleteBallot($id, new VoterRef('Alice')));
        self::assertFalse($this->h->operations->withdraw($id, self::actor('Alice')));
        self::assertNotNull($this->h->store->findBallot($id, new VoterRef('alice')));
    }

    public function testTheCreatorLookupsAndErasureAreExact(): void
    {
        $this->h->operations->create(new CreatePoll($this->subject, 'Q?', [OptionInput::text('A'), OptionInput::text('B')]), self::actor('Owner'));
        $this->h->operations->create(new CreatePoll($this->subject, 'Q?', [OptionInput::text('A'), OptionInput::text('B')]), self::actor('Owner'));
        $mine = $this->textPoll();

        self::assertSame([$mine->value], array_map(static fn (Poll $poll): string => $poll->id->value, $this->h->store->pollsCreatedBy(new VoterRef('owner'), 2)));
        self::assertFalse($this->h->store->forgetCreator($mine, new VoterRef('OWNER')));
        self::assertSame('owner', $this->h->store->find($mine)?->createdBy?->id);

        $result = $this->h->operations->forgetVoter(new VoterRef('owner'), ActorRef::system());
        self::assertSame(1, $result->creatorForgotten);
        self::assertNull($this->h->store->find($mine)?->createdBy);
        self::assertCount(2, $this->h->store->pollsCreatedBy(new VoterRef('Owner'), 10), 'the look-alike creator keeps its polls');
    }
}
