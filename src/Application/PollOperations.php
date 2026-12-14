<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Application;

use DateTimeImmutable;
use Nowo\PollKitBundle\Application\Command\CreatePoll;
use Nowo\PollKitBundle\Application\Command\EditPoll;
use Nowo\PollKitBundle\Application\Read\BallotReceipt;
use Nowo\PollKitBundle\Application\Read\ForgetResult;
use Nowo\PollKitBundle\Application\Read\PurgeResult;
use Nowo\PollKitBundle\Domain\Enum\CloseReason;
use Nowo\PollKitBundle\Domain\Enum\PollAction;
use Nowo\PollKitBundle\Domain\Enum\PollStatus;
use Nowo\PollKitBundle\Domain\Enum\VoterVisibility;
use Nowo\PollKitBundle\Domain\Event\BallotCastEvent;
use Nowo\PollKitBundle\Domain\Event\BallotsResetEvent;
use Nowo\PollKitBundle\Domain\Event\BallotWithdrawnEvent;
use Nowo\PollKitBundle\Domain\Event\PollClosedEvent;
use Nowo\PollKitBundle\Domain\Event\PollCreatedEvent;
use Nowo\PollKitBundle\Domain\Event\PollDeletedEvent;
use Nowo\PollKitBundle\Domain\Event\PollOpenedEvent;
use Nowo\PollKitBundle\Domain\Event\PollReopenedEvent;
use Nowo\PollKitBundle\Domain\Event\PollUpdatedEvent;
use Nowo\PollKitBundle\Domain\Event\SubjectPurgedEvent;
use Nowo\PollKitBundle\Domain\Exception\AccessDeniedException;
use Nowo\PollKitBundle\Domain\Exception\EditLockedException;
use Nowo\PollKitBundle\Domain\Exception\InvalidChoiceException;
use Nowo\PollKitBundle\Domain\Exception\InvalidPollException;
use Nowo\PollKitBundle\Domain\Exception\LimitReachedException;
use Nowo\PollKitBundle\Domain\Exception\PollNotFoundException;
use Nowo\PollKitBundle\Domain\Exception\PollNotOpenException;
use Nowo\PollKitBundle\Domain\Exception\StaleVersionException;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\Ballot;
use Nowo\PollKitBundle\Domain\Model\BallotId;
use Nowo\PollKitBundle\Domain\Model\ChoiceRule;
use Nowo\PollKitBundle\Domain\Model\OptionId;
use Nowo\PollKitBundle\Domain\Model\Poll;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Model\VoterRef;
use Nowo\PollKitBundle\Domain\Port\IdGeneratorInterface;
use Nowo\PollKitBundle\Domain\Port\PollStoreInterface;
use Nowo\PollKitBundle\Domain\Port\WriteRunnerInterface;
use Nowo\PollKitBundle\Domain\Rules\PollRules;
use Psr\Clock\ClockInterface;

use function count;

/**
 * The write operations (contract section 8): what a DDD host such as the first consumer app calls from its own controllers, and what
 * the pages and the component call. Access is asked on every call through {@see PollAccess}; each write is one unit
 * on the bundle's connection (REQ-RUNTIME-003: the poll row `FOR SHARE` on vote / withdraw, `FOR UPDATE` on manager
 * changes, ballot upsert without check-then-insert, `version` for If-Match); events, audit and the tally-cache
 * eviction come after the unit. Stateless (worker safe).
 */
final readonly class PollOperations
{
    /**
     * Builds the operations.
     */
    public function __construct(
        private PollStoreInterface $store,
        private WriteRunnerInterface $writer,
        private PollAccess $access,
        private PollRules $rules,
        private IdGeneratorInterface $ids,
        private PollEffects $effects,
        private PollKitSettings $settings,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Creates a poll (`Create` on the subject); open, or a draft. The per-subject limit is counted inside the unit (a
     * soft cap: two parallel creates may pass it by one).
     *
     * @throws PollNotFoundException
     * @throws AccessDeniedException
     * @throws InvalidPollException
     * @throws LimitReachedException
     */
    public function create(CreatePoll $command, ActorRef $actor): PollId
    {
        $creator = $actor->voter() ?? throw new AccessDeniedException();
        $this->access->require($actor, PollAction::Create, $command->subject);
        $now     = $this->now();
        $choice  = $command->choice ?? ChoiceRule::single();
        $options = $this->rules->create(
            $command->question,
            $command->description,
            $command->kind,
            $command->options,
            $choice,
            $command->timezone,
            $command->opensAt,
            $command->closesAt,
            $now,
            $this->optionIds(...),
        );
        $poll = new Poll(
            new PollId($this->ids->next()),
            $command->subject,
            $command->question,
            $command->description,
            $command->draft ? PollStatus::Draft : PollStatus::Open,
            $choice,
            $command->kind,
            $command->timezone,
            $command->resultsVisibility ?? $this->settings->defaultResults,
            $command->voterVisibility ?? $this->settings->defaultVoters,
            $command->opensAt,
            $command->closesAt,
            null,
            $creator,
            $now,
            $now,
            1,
            $options,
        );
        // @igor-ignore - WriteRunnerInterface::write() runs the closure in one write unit and returns; it is never kept.
        $this->writer->write(function () use ($poll): void {
            if ($this->store->countForSubject($poll->subject) >= $this->settings->limits->maxPollsPerSubject) {
                throw new LimitReachedException();
            }
            $this->store->insert($poll);
        });
        $this->effects->dispatch(new PollCreatedEvent($poll->id, $poll->subject, $actor));
        $this->effects->audit('poll.create', $actor, $poll->subject, $poll->id, ['options' => count($options), 'draft' => $command->draft]);

        return $poll->id;
    }

    /**
     * Edits a poll (`Manage`; Q-PK-5 rules after the first ballot; `POLL_004` on a stale version).
     *
     * @throws PollNotFoundException
     * @throws AccessDeniedException
     * @throws StaleVersionException
     * @throws EditLockedException
     * @throws InvalidPollException
     * @throws LimitReachedException
     */
    public function edit(EditPoll $command, ActorRef $actor): Poll
    {
        $this->authorize($command->pollId, PollAction::Manage, $actor);
        // @igor-ignore - WriteRunnerInterface::write() runs the closure in one write unit and returns; it is never kept.
        $poll = $this->writer->write(function () use ($command): Poll {
            $poll = $this->locked($command->pollId, true);
            if ($command->version !== null && $command->version !== $poll->version) {
                throw new StaleVersionException();
            }
            $next = $this->rules->edit(
                $poll,
                $this->store->countBallots($poll->id) > 0,
                $command->question,
                $command->description,
                $command->closesAt,
                $command->resultsVisibility,
                $command->voterVisibility,
                $command->choice,
                $command->options,
                $command->addOptions,
                $this->now(),
                $this->optionIds(...),
            );
            $this->store->update($next);

            return $next;
        });
        $this->effects->forgetTally($poll->id);
        $this->effects->dispatch(new PollUpdatedEvent($poll->id, $poll->subject, $actor, $poll->version));
        $this->effects->audit('poll.edit', $actor, $poll->subject, $poll->id, ['version' => $poll->version, 'options' => count($poll->options)]);

        return $poll;
    }

    /**
     * Opens a draft (`Manage`); an open poll stays as it is.
     *
     * @throws PollNotFoundException
     * @throws AccessDeniedException
     *
     * A closed poll is refused with `PollNotOpenException` (use reopen)
     */
    public function open(PollId $id, ActorRef $actor, ?int $version = null): Poll
    {
        return $this->transition($id, $actor, $version, 'poll.open', static function (Poll $poll, DateTimeImmutable $now): ?Poll {
            return match ($poll->effectiveStatus($now)) {
                PollStatus::Draft  => $poll->withState(PollStatus::Open, $poll->closesAt, null, $now),
                PollStatus::Open   => null,
                PollStatus::Closed => throw new PollNotOpenException(),
            };
        }, static fn (Poll $poll): object => new PollOpenedEvent($poll->id, $poll->subject, $actor));
    }

    /**
     * Closes a poll (`Manage`, first consumer app): the poll row `FOR UPDATE` waits for in-flight votes; a vote after
     * the commit sees `POLL_002`. Closing a closed poll changes nothing.
     *
     * @throws PollNotFoundException
     * @throws AccessDeniedException
     *
     * A draft is refused with `PollNotOpenException`
     */
    public function close(PollId $id, ActorRef $actor, ?int $version = null): Poll
    {
        return $this->transition($id, $actor, $version, 'poll.close', static function (Poll $poll, DateTimeImmutable $now): ?Poll {
            if ($poll->status === PollStatus::Draft) {
                throw new PollNotOpenException();
            }
            if ($poll->status === PollStatus::Closed) {
                return null;
            }
            // An open poll past its close date closes at that date; else now.
            $at = $poll->closesAt instanceof DateTimeImmutable && $poll->closesAt <= $now ? $poll->closesAt : $now;

            return $poll->withState(PollStatus::Closed, $poll->closesAt, $at, $now);
        }, static fn (Poll $poll): object => new PollClosedEvent($poll->id, $poll->subject, $actor, CloseReason::Manual));
    }

    /**
     * Reopens a closed poll (`Manage`, QQ-PK-1): ballots are kept, `closedAt` cleared; the new close date must be in
     * the future, or null for none. Reopening an open poll only changes its close date.
     *
     * @throws PollNotFoundException
     * @throws AccessDeniedException
     * @throws InvalidPollException when the close date is not in the future
     * @throws PollNotOpenException when the poll is a draft
     */
    public function reopen(PollId $id, ActorRef $actor, ?DateTimeImmutable $closesAt = null, ?int $version = null): Poll
    {
        if ($closesAt instanceof DateTimeImmutable && $closesAt <= $this->now()) {
            throw new InvalidPollException(['closes_at' => 'poll_kit.validation.closes_in_past']);
        }

        return $this->transition($id, $actor, $version, 'poll.reopen', static function (Poll $poll, DateTimeImmutable $now) use ($closesAt): Poll {
            if ($poll->status === PollStatus::Draft) {
                throw new PollNotOpenException();
            }

            return $poll->withState(PollStatus::Open, $closesAt, null, $now);
        }, static fn (Poll $poll): object => new PollReopenedEvent($poll->id, $poll->subject, $actor));
    }

    /**
     * Deletes a poll with its ballots (`Manage`; hard delete, audited).
     *
     * @throws PollNotFoundException
     * @throws AccessDeniedException
     * @throws StaleVersionException
     */
    public function delete(PollId $id, ActorRef $actor, ?int $version = null): void
    {
        $this->authorize($id, PollAction::Manage, $actor);
        // @igor-ignore - WriteRunnerInterface::write() runs the closure in one write unit and returns; it is never kept.
        [$poll, $ballots] = $this->writer->write(function () use ($id, $version): array {
            $poll = $this->locked($id, true);
            if ($version !== null && $version !== $poll->version) {
                throw new StaleVersionException();
            }

            return [$poll, $this->store->delete([$poll->id])];
        });
        $this->effects->forgetTally($poll->id);
        $this->effects->dispatch(new PollDeletedEvent($poll->id, $poll->subject, $actor));
        $this->effects->audit('poll.delete', $actor, $poll->subject, $poll->id, ['ballots' => $ballots]);
    }

    /**
     * Deletes every ballot of a poll (`Manage`, Q-PK-5 escape hatch): audited, bumps `version`.
     *
     * @throws PollNotFoundException
     * @throws AccessDeniedException
     * @throws StaleVersionException
     */
    public function resetBallots(PollId $id, ActorRef $actor, ?int $version = null): int
    {
        $this->authorize($id, PollAction::Manage, $actor);
        // @igor-ignore - WriteRunnerInterface::write() runs the closure in one write unit and returns; it is never kept.
        [$poll, $ballots] = $this->writer->write(function () use ($id, $version): array {
            $poll = $this->locked($id, true);
            if ($version !== null && $version !== $poll->version) {
                throw new StaleVersionException();
            }
            $deleted = $this->store->deleteBallots($poll->id);
            $next    = $poll->bumped($this->now());
            $this->store->update($next);

            return [$next, $deleted];
        });
        $this->effects->forgetTally($poll->id);
        $this->effects->dispatch(new BallotsResetEvent($poll->id, $poll->subject, $actor, $ballots));
        $this->effects->audit('poll.reset', $actor, $poll->subject, $poll->id, ['ballots' => $ballots]);

        return $ballots;
    }

    /**
     * Casts or replaces the actor's ballot (`Vote`; contract section 9.2): the poll row `FOR SHARE`, the effective
     * status checked with the clock inside the unit, the ballot upserted then locked `FOR UPDATE`, choices replaced
     * only when they differ (an identical re-vote changes nothing). Two tabs of one voter end with exactly one ballot.
     *
     * @param list<OptionId|string> $choices
     *
     * @throws PollNotFoundException
     * @throws AccessDeniedException
     * @throws PollNotOpenException
     * @throws InvalidChoiceException
     */
    public function vote(PollId $id, array $choices, ActorRef $actor): BallotReceipt
    {
        $voter = $actor->voter() ?? throw new AccessDeniedException();
        $poll  = $this->authorize($id, PollAction::Vote, $actor);
        // @igor-ignore - WriteRunnerInterface::write() runs the closure in one write unit and returns; it is never kept.
        $receipt = $this->writer->write(function () use ($id, $choices, $voter): BallotReceipt {
            $poll = $this->locked($id, false);
            $now  = $this->now();
            if (!$poll->acceptsBallots($now)) {
                throw new PollNotOpenException();
            }
            $chosen = $this->rules->choices($poll, $choices);
            $ballot = $this->store->claimBallot($poll->id, $voter, new BallotId($this->ids->next()), $now);
            if ($ballot->revision > 0 && $ballot->hasChoices($chosen)) {
                return new BallotReceipt($ballot, false);
            }
            $next = new Ballot($ballot->id, $ballot->pollId, $ballot->voter, $chosen, $ballot->revision + 1, $ballot->castAt, $now);
            $this->store->saveChoices($next);

            return new BallotReceipt($next, true);
        });
        if ($receipt->changed) {
            $this->effects->forgetTally($id);
            $this->effects->dispatch(new BallotCastEvent($id, $poll->subject, $actor, $voter, $receipt->ballot->revision, $receipt->ballot->revision > 1));
            if ($this->settings->auditBallots) {
                $this->effects->audit('ballot.cast', $this->ballotActor($poll, $actor), $poll->subject, $id, ['revision' => $receipt->ballot->revision]);
            }
        }

        return $receipt;
    }

    /**
     * Withdraws the actor's own ballot (`Vote`, QQ-PK-1 `DELETE …/vote`) while the poll accepts ballots; idempotent
     * (no ballot: nothing happens). Returns whether a ballot was deleted.
     *
     * @throws PollNotFoundException
     * @throws AccessDeniedException
     * @throws PollNotOpenException
     */
    public function withdraw(PollId $id, ActorRef $actor): bool
    {
        $voter = $actor->voter() ?? throw new AccessDeniedException();
        $poll  = $this->authorize($id, PollAction::Vote, $actor);
        // @igor-ignore - WriteRunnerInterface::write() runs the closure in one write unit and returns; it is never kept.
        $deleted = $this->writer->write(function () use ($id, $voter): bool {
            $poll = $this->locked($id, false);
            if (!$poll->acceptsBallots($this->now())) {
                throw new PollNotOpenException();
            }

            return $this->store->deleteBallot($poll->id, $voter);
        });
        if ($deleted) {
            $this->effects->forgetTally($id);
            $this->effects->dispatch(new BallotWithdrawnEvent($id, $poll->subject, $actor, $voter));
            if ($this->settings->auditBallots) {
                $this->effects->audit('ballot.withdraw', $this->ballotActor($poll, $actor), $poll->subject, $id);
            }
        }

        return $deleted;
    }

    /**
     * Removes a departed member's ballot (QQ-PK-3): host channel (console, host code), or `Manage` on a poll whose voters
     * are public; on a hidden-voters poll only a trusted channel may, so a web manager cannot probe who voted (QPA-6).
     * Open polls only; a closed poll keeps the ballot (its result is final). Returns whether a ballot was deleted.
     *
     * @throws PollNotFoundException
     * @throws AccessDeniedException
     */
    public function withdrawFor(PollId $id, VoterRef $voter, ActorRef $actor): bool
    {
        $poll = $this->store->find($id) ?? throw new PollNotFoundException();
        $this->access->trusted($actor, PollAction::Manage, $poll->subject, $poll->view($this->now()), $poll->voterVisibility !== VoterVisibility::Hidden);
        // @igor-ignore - WriteRunnerInterface::write() runs the closure in one write unit and returns; it is never kept.
        $deleted = $this->writer->write(function () use ($id, $voter): bool {
            $poll = $this->locked($id, false);

            return !$poll->isClosed($this->now()) && $this->store->deleteBallot($poll->id, $voter);
        });
        if ($deleted) {
            $this->effects->forgetTally($id);
            $this->effects->dispatch(new BallotWithdrawnEvent($id, $poll->subject, $actor, $voter));
            $this->effects->audit('ballot.withdraw_for', $actor, $poll->subject, $id);
        }

        return $deleted;
    }

    /**
     * Copies the polls of a subject to another one without ballots (first consumer app): host channel only; new
     * ids, drafts stay drafts and the rest is open, dates cleared, the same question, options, rule, policies and
     * creator (a forgotten creator stays forgotten). Returns the new ids.
     *
     * @throws AccessDeniedException
     * @throws InvalidPollException when both subjects are the same
     *
     * @return list<PollId>
     */
    public function copySubject(SubjectRef $from, SubjectRef $to, ActorRef $actor): array
    {
        if ($from->equals($to)) {
            throw new InvalidPollException(['subject' => 'poll_kit.validation.copy_same_subject']);
        }
        $this->access->trusted($actor, PollAction::Manage, $from);
        $this->access->trusted($actor, PollAction::Create, $to);
        $copied = [];
        $after  = null;
        do {
            $ids = $this->store->idsForSubject($from, $this->settings->chunk, $after);
            // @igor-ignore - WriteRunnerInterface::write() runs the closure in one write unit and returns; it is never kept.
            $new = $this->writer->write(function () use ($ids, $to): array {
                $created = [];
                foreach ($ids as $id) {
                    // The source under a shared lock: a concurrent erasure of its creator is either before or after.
                    $poll = $this->store->lock($id, false);
                    if (!$poll instanceof Poll) {
                        continue;
                    }
                    $copy = $poll->copyTo(new PollId($this->ids->next()), $to, $this->rules->copyOptions($poll->options, $this->optionIds(...)), $this->now());
                    $this->store->insert($copy);
                    $created[] = $copy->id;
                }

                return $created;
            });
            foreach ($new as $id) {
                $copied[] = $id;
                $this->effects->dispatch(new PollCreatedEvent($id, $to, $actor));
            }
            $after = $ids === [] ? null : $ids[count($ids) - 1];
        } while (count($ids) === $this->settings->chunk);
        $this->effects->audit('subject.copy', $actor, $to, null, ['from' => $from->key(), 'polls' => count($copied)]);

        return $copied;
    }

    /**
     * Deletes every poll of a subject (first consumer app): host channel only; chunks of
     * `chunk` polls (default 200) per transaction; idempotent (a redelivery deletes what is left).
     *
     * @throws AccessDeniedException
     */
    public function purgeSubject(SubjectRef $subject, ActorRef $actor): PurgeResult
    {
        $this->access->trusted($actor, PollAction::Manage, $subject);
        $polls   = 0;
        $ballots = 0;
        do {
            $ids = $this->store->idsForSubject($subject, $this->settings->chunk);
            if ($ids !== []) {
                $ballots += $this->writer->write(fn (): int => $this->store->delete($ids));
                $polls += count($ids);
                foreach ($ids as $id) {
                    $this->effects->forgetTally($id);
                }
            }
        } while (count($ids) === $this->settings->chunk);
        $this->effects->dispatch(new SubjectPurgedEvent($subject, $actor, $polls, $ballots));
        $this->effects->audit('subject.purge', $actor, $subject, null, ['polls' => $polls, 'ballots' => $ballots]);

        return new PurgeResult($polls, $ballots);
    }

    /**
     * GDPR erasure of a voter (contract section 13, Q-PK-9): host channel only. Ballots in polls still accepting votes
     * are deleted; ballots in closed polls keep counting under a random tombstone that matches no voter. Each poll is
     * locked and its state read inside the write unit, so a poll closing meanwhile tombstones instead of deleting.
     * An `access_check` listener may deny a poll (its ballot is kept and counted as skipped). The audit entry holds
     * the counts only, never the voter id. Then the polls the voter created keep their texts but their `created_by`
     * becomes a random tombstone (the creator reads as unknown, `createdBy` null).
     *
     * @throws AccessDeniedException
     */
    public function forgetVoter(VoterRef $voter, ActorRef $actor): ForgetResult
    {
        if (!$actor->channel->isTrusted()) {
            throw new AccessDeniedException();
        }
        $counts  = ['deleted' => 0, 'tombstoned' => 0, 'skipped' => 0, 'creator' => 0];
        $touched = [];
        $after   = null;
        do {
            $rows = $this->store->ballotsOf($voter, $this->settings->chunk, $after);
            foreach ($rows as ['ballot' => $ballot, 'poll' => $poll]) {
                $after = $ballot->id;
                if (!$this->access->permits($actor, PollAction::Manage, $poll->subject, $poll->view($this->now()))) {
                    ++$counts['skipped'];

                    continue;
                }
                // @igor-ignore - WriteRunnerInterface::write() runs the closure in one write unit and returns; it is never kept.
                $outcome = $this->writer->write(function () use ($ballot): ?string {
                    $poll = $this->store->lock($ballot->pollId, false);
                    if (!$poll instanceof Poll) {
                        return null;
                    }
                    $closed = $poll->isClosed($this->now());
                    $this->store->forgetBallot($ballot->id, $closed ? VoterRef::TOMBSTONE_PREFIX . $this->ids->next() : null);

                    return $closed ? 'tombstoned' : 'deleted';
                });
                if ($outcome !== null) {
                    ++$counts[$outcome];
                    $touched[$ballot->pollId->value] = $ballot->pollId;
                }
            }
        } while (count($rows) === $this->settings->chunk);
        foreach ($touched as $id) {
            $this->effects->forgetTally($id);
        }
        // The polls the voter created: `created_by` becomes a random tombstone (QPA-4).
        $after = null;
        do {
            $polls = $this->store->pollsCreatedBy($voter, $this->settings->chunk, $after);
            foreach ($polls as $poll) {
                $after = $poll->id;
                if (!$this->access->permits($actor, PollAction::Manage, $poll->subject, $poll->view($this->now()))) {
                    ++$counts['skipped'];

                    continue;
                }
                // @igor-ignore - WriteRunnerInterface::write() runs the closure in one write unit and returns; it is never kept.
                $forgotten = $this->writer->write(fn (): bool => $this->store->lock($poll->id, true) instanceof Poll && $this->store->forgetCreator($poll->id, $voter));
                if ($forgotten) {
                    ++$counts['creator'];
                }
            }
        } while (count($polls) === $this->settings->chunk);
        $this->effects->audit('voter.forget', $actor, null, null, $counts);

        return new ForgetResult($counts['deleted'], $counts['tombstoned'], $counts['skipped'], $counts['creator']);
    }

    /**
     * Closes the open polls whose close date passed (`nowo:poll-kit:close-due`): sets `closedAt` to the close date and
     * dispatches {@see PollClosedEvent} with reason `due`. Correctness never depends on it (votes check the clock).
     * Host channel only; an `access_check` listener may deny a poll (it stays open). Returns the number of polls
     * closed.
     *
     * @throws AccessDeniedException
     */
    public function closeDue(ActorRef $actor): int
    {
        if (!$actor->channel->isTrusted()) {
            throw new AccessDeniedException();
        }
        $closed = 0;
        $denied = [];
        do {
            $limit    = $this->settings->chunk + count($denied);
            $ids      = $this->store->dueForClose($this->now(), $limit);
            $progress = false;
            foreach ($ids as $id) {
                if (isset($denied[$id->value])) {
                    continue;
                }
                $current = $this->store->find($id);
                if ($current instanceof Poll && !$this->access->permits($actor, PollAction::Manage, $current->subject, $current->view($this->now()))) {
                    $denied[$id->value] = true;

                    continue;
                }
                // @igor-ignore - WriteRunnerInterface::write() runs the closure in one write unit and returns; it is never kept.
                $poll = $this->writer->write(function () use ($id): ?Poll {
                    $poll = $this->store->lock($id, true);
                    $now  = $this->now();
                    if (!$poll instanceof Poll || $poll->status !== PollStatus::Open || !$poll->isClosed($now)) {
                        return null;
                    }
                    $next = $poll->withState(PollStatus::Closed, $poll->closesAt, $poll->closesAt, $now);
                    $this->store->update($next);

                    return $next;
                });
                if ($poll instanceof Poll) {
                    ++$closed;
                    $progress = true;
                    $this->effects->forgetTally($poll->id);
                    $this->effects->dispatch(new PollClosedEvent($poll->id, $poll->subject, $actor, CloseReason::Due));
                    $this->effects->audit('poll.close', $actor, $poll->subject, $poll->id, ['reason' => CloseReason::Due->value]);
                }
            }
        } while ($progress && count($ids) === $limit);

        return $closed;
    }

    /**
     * A manager state change under the poll lock: version check, `$change` returns the next poll or null (nothing to
     * do), then after commit the tally eviction, the event and the audit entry.
     *
     * @param callable(Poll, DateTimeImmutable): ?Poll $change
     * @param callable(Poll): object $event
     *
     * @throws PollNotFoundException
     * @throws AccessDeniedException
     * @throws StaleVersionException
     */
    private function transition(PollId $id, ActorRef $actor, ?int $version, string $action, callable $change, callable $event): Poll
    {
        $this->authorize($id, PollAction::Manage, $actor);
        // @igor-ignore - WriteRunnerInterface::write() runs the closure in one write unit and returns; it is never kept.
        [$poll, $changed] = $this->writer->write(function () use ($id, $version, $change): array {
            $poll = $this->locked($id, true);
            if ($version !== null && $version !== $poll->version) {
                throw new StaleVersionException();
            }
            $next = $change($poll, $this->now());
            if (!$next instanceof Poll) {
                return [$poll, false];
            }
            $this->store->update($next);

            return [$next, true];
        });
        if ($changed) {
            $this->effects->forgetTally($poll->id);
            $this->effects->dispatch($event($poll));
            $this->effects->audit($action, $actor, $poll->subject, $poll->id, ['version' => $poll->version]);
        }

        return $poll;
    }

    /**
     * The actor recorded in a ballot audit entry (owner decision 2026-12-14): the voter on a public-voters poll, the
     * system actor of the same channel on a hidden-voters poll (its audit never names who voted).
     */
    private function ballotActor(Poll $poll, ActorRef $actor): ActorRef
    {
        return $poll->voterVisibility === VoterVisibility::Hidden ? ActorRef::system($actor->channel) : $actor;
    }

    /**
     * The poll for an action: unknown ⇒ not found; the subject re-resolved and the action checked with the poll view.
     *
     * @throws PollNotFoundException
     * @throws AccessDeniedException
     */
    private function authorize(PollId $id, PollAction $action, ActorRef $actor): Poll
    {
        $poll = $this->store->find($id) ?? throw new PollNotFoundException();
        $this->access->require($actor, $action, $poll->subject, $poll->view($this->now()));

        return $poll;
    }

    /**
     * The poll under a row lock (inside a unit), or not found (deleted meanwhile).
     *
     * @throws PollNotFoundException
     */
    private function locked(PollId $id, bool $exclusive): Poll
    {
        return $this->store->lock($id, $exclusive) ?? throw new PollNotFoundException();
    }

    /**
     * A new option id.
     */
    private function optionIds(): OptionId
    {
        return new OptionId($this->ids->next());
    }

    /**
     * Now (UTC instant from the injected clock).
     */
    private function now(): DateTimeImmutable
    {
        return $this->clock->now();
    }
}
