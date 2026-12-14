<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Port;

use DateTimeImmutable;
use Nowo\PollKitBundle\Domain\Model\Ballot;
use Nowo\PollKitBundle\Domain\Model\BallotId;
use Nowo\PollKitBundle\Domain\Model\OptionId;
use Nowo\PollKitBundle\Domain\Model\Poll;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Model\VoterRef;

/**
 * Storage of polls, options, ballots and choices (contract sections 7 and 9). Writes and locks are called inside a
 * write unit; reads outside one see committed data. Every lookup is by exact id (REQ-SEC-006).
 */
interface PollStoreInterface
{
    /**
     * The poll with its options, or null.
     */
    public function find(PollId $id): ?Poll;

    /**
     * The poll with its options under a row lock: `FOR SHARE` (votes, withdrawals; `LOCK IN SHARE MODE` on MariaDB)
     * or `FOR UPDATE` (`$exclusive`: close, edits, reopen, reset, delete), or null.
     */
    public function lock(PollId $id, bool $exclusive): ?Poll;

    /**
     * Inserts a poll and its options.
     */
    public function insert(Poll $poll): void;

    /**
     * Writes the poll row and its options (new options inserted, removed ones deleted, positions updated).
     */
    public function update(Poll $poll): void;

    /**
     * Deletes polls with their options, ballots and choices; returns the number of ballots deleted.
     *
     * @param list<PollId> $ids
     */
    public function delete(array $ids): int;

    /**
     * Number of polls of a subject.
     */
    public function countForSubject(SubjectRef $subject): int;

    /**
     * Polls of a subject, newest first (keyset on the id: UUID v7 ids grow with time).
     *
     * @return list<Poll>
     */
    public function listForSubject(SubjectRef $subject, ?PollId $before, int $limit): array;

    /**
     * Ids of the polls of a subject, oldest first, after `$after`.
     *
     * @return list<PollId>
     */
    public function idsForSubject(SubjectRef $subject, int $limit, ?PollId $after = null): array;

    /**
     * Ids of open polls whose close date passed.
     *
     * @return list<PollId>
     */
    public function dueForClose(DateTimeImmutable $now, int $limit): array;

    /**
     * Inserts the voter's ballot unless one exists (platform upsert, never check-then-insert), then locks it
     * `FOR UPDATE` and returns it (a new ballot has revision 0 and no choices).
     */
    public function claimBallot(PollId $poll, VoterRef $voter, BallotId $id, DateTimeImmutable $now): Ballot;

    /**
     * Replaces the ballot's choices and writes its revision and update time.
     */
    public function saveChoices(Ballot $ballot): void;

    /**
     * The voter's ballot in the poll, or null.
     */
    public function findBallot(PollId $poll, VoterRef $voter): ?Ballot;

    /**
     * Deletes the voter's ballot; whether one was deleted.
     */
    public function deleteBallot(PollId $poll, VoterRef $voter): bool;

    /**
     * Deletes every ballot of the poll; how many.
     */
    public function deleteBallots(PollId $poll): int;

    /**
     * Number of ballots of the poll.
     */
    public function countBallots(PollId $poll): int;

    /**
     * Ballots and votes per option of the poll in one statement (one snapshot).
     *
     * @return array{ballots: int, votes: array<string, int>}
     */
    public function tally(PollId $poll): array;

    /**
     * Voters who chose the option, by voter id, after `$after` (keyset); tombstones are skipped.
     *
     * @return list<VoterRef>
     */
    public function voters(PollId $poll, OptionId $option, ?string $after, int $limit): array;

    /**
     * The voter's ballots with their polls (GDPR access and erasure), by ballot id after `$after`.
     *
     * @return list<array{ballot: Ballot, poll: Poll}>
     */
    public function ballotsOf(VoterRef $voter, int $limit, ?BallotId $after = null): array;

    /**
     * Erases a ballot: deleted, or (`$tombstone`) kept with the voter id replaced by the tombstone id.
     */
    public function forgetBallot(BallotId $ballot, ?string $tombstone): void;

    /**
     * The polls a voter created, by id (GDPR access request; keyset after `$after`; exact creator id).
     *
     * @return list<Poll>
     */
    public function pollsCreatedBy(VoterRef $voter, int $limit, ?PollId $after = null): array;

    /**
     * Replaces the creator of a poll by a random tombstone when it is still exactly `$voter` (GDPR erasure); returns
     * whether the row changed.
     */
    public function forgetCreator(PollId $poll, VoterRef $voter): bool;
}
