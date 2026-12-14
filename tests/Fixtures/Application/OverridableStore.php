<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Fixtures\Application;

use Closure;
use DateTimeImmutable;
use Nowo\PollKitBundle\Domain\Model\Ballot;
use Nowo\PollKitBundle\Domain\Model\BallotId;
use Nowo\PollKitBundle\Domain\Model\OptionId;
use Nowo\PollKitBundle\Domain\Model\Poll;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Model\VoterRef;
use Nowo\PollKitBundle\Domain\Port\PollStoreInterface;

/**
 * A store that delegates to a real one and lets a test replace `find`, `lock` and `dueForClose` with closures (to
 * simulate a concurrent change between two calls).
 */
final class OverridableStore implements PollStoreInterface
{
    /** @var (Closure(PollId): ?Poll)|null */
    public ?Closure $find = null;

    /** @var (Closure(PollId, bool): ?Poll)|null */
    public ?Closure $lock = null;

    /** @var (Closure(DateTimeImmutable, int): list<PollId>)|null */
    public ?Closure $dueForClose = null;

    /** @var (Closure(): void)|null runs before the ballot is claimed (a concurrent change inside the unit) */
    public ?Closure $beforeClaim = null;

    public function __construct(private readonly PollStoreInterface $inner)
    {
    }

    public function find(PollId $id): ?Poll
    {
        return $this->find instanceof Closure ? ($this->find)($id) : $this->inner->find($id);
    }

    public function lock(PollId $id, bool $exclusive): ?Poll
    {
        return $this->lock instanceof Closure ? ($this->lock)($id, $exclusive) : $this->inner->lock($id, $exclusive);
    }

    public function insert(Poll $poll): void
    {
        $this->inner->insert($poll);
    }

    public function update(Poll $poll): void
    {
        $this->inner->update($poll);
    }

    public function delete(array $ids): int
    {
        return $this->inner->delete($ids);
    }

    public function countForSubject(SubjectRef $subject): int
    {
        return $this->inner->countForSubject($subject);
    }

    public function listForSubject(SubjectRef $subject, ?PollId $before, int $limit): array
    {
        return $this->inner->listForSubject($subject, $before, $limit);
    }

    public function idsForSubject(SubjectRef $subject, int $limit, ?PollId $after = null): array
    {
        return $this->inner->idsForSubject($subject, $limit, $after);
    }

    public function dueForClose(DateTimeImmutable $now, int $limit): array
    {
        return $this->dueForClose instanceof Closure ? ($this->dueForClose)($now, $limit) : $this->inner->dueForClose($now, $limit);
    }

    public function claimBallot(PollId $poll, VoterRef $voter, BallotId $id, DateTimeImmutable $now): Ballot
    {
        if ($this->beforeClaim instanceof Closure) {
            ($this->beforeClaim)();
        }

        return $this->inner->claimBallot($poll, $voter, $id, $now);
    }

    public function saveChoices(Ballot $ballot): void
    {
        $this->inner->saveChoices($ballot);
    }

    public function findBallot(PollId $poll, VoterRef $voter): ?Ballot
    {
        return $this->inner->findBallot($poll, $voter);
    }

    public function deleteBallot(PollId $poll, VoterRef $voter): bool
    {
        return $this->inner->deleteBallot($poll, $voter);
    }

    public function deleteBallots(PollId $poll): int
    {
        return $this->inner->deleteBallots($poll);
    }

    public function countBallots(PollId $poll): int
    {
        return $this->inner->countBallots($poll);
    }

    public function tally(PollId $poll): array
    {
        return $this->inner->tally($poll);
    }

    public function voters(PollId $poll, OptionId $option, ?string $after, int $limit): array
    {
        return $this->inner->voters($poll, $option, $after, $limit);
    }

    public function ballotsOf(VoterRef $voter, int $limit, ?BallotId $after = null): array
    {
        return $this->inner->ballotsOf($voter, $limit, $after);
    }

    public function forgetBallot(BallotId $ballot, ?string $tombstone): void
    {
        $this->inner->forgetBallot($ballot, $tombstone);
    }

    public function pollsCreatedBy(VoterRef $voter, int $limit, ?PollId $after = null): array
    {
        return $this->inner->pollsCreatedBy($voter, $limit, $after);
    }

    public function forgetCreator(PollId $poll, VoterRef $voter): bool
    {
        return $this->inner->forgetCreator($poll, $voter);
    }
}
