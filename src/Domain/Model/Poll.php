<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Model;

use DateTimeImmutable;
use Nowo\PollKitBundle\Domain\Enum\OptionKind;
use Nowo\PollKitBundle\Domain\Enum\PollStatus;
use Nowo\PollKitBundle\Domain\Enum\ResultsVisibility;
use Nowo\PollKitBundle\Domain\Enum\VoterVisibility;

/**
 * A poll as stored (contract section 5.2): an immutable snapshot. The operations build the next state with the
 * `with…()` methods (each bumps `version`, the optimistic-lock token of manager edits) and write it under a row lock.
 */
final readonly class Poll
{
    /**
     * @param list<PollOption> $options in position order
     */
    public function __construct(
        public PollId $id,
        public SubjectRef $subject,
        public string $question,
        public string $description,
        public PollStatus $status,
        public ChoiceRule $choice,
        public OptionKind $optionKind,
        public ?string $timezone,
        public ResultsVisibility $resultsVisibility,
        public VoterVisibility $voterVisibility,
        public ?DateTimeImmutable $opensAt,
        public ?DateTimeImmutable $closesAt,
        public ?DateTimeImmutable $closedAt,
        public ?VoterRef $createdBy,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public int $version,
        public array $options,
    ) {
    }

    /**
     * The status at `$now`: an open poll past its close date is closed (no scheduler needed for correctness).
     */
    public function effectiveStatus(DateTimeImmutable $now): PollStatus
    {
        if ($this->status === PollStatus::Open && $this->closesAt instanceof DateTimeImmutable && $this->closesAt <= $now) {
            return PollStatus::Closed;
        }

        return $this->status;
    }

    /**
     * Whether ballots may be cast, changed or withdrawn at `$now`: open, past `opensAt`, before `closesAt`.
     */
    public function acceptsBallots(DateTimeImmutable $now): bool
    {
        return $this->effectiveStatus($now) === PollStatus::Open && (!$this->opensAt instanceof DateTimeImmutable || $this->opensAt <= $now);
    }

    /**
     * Whether the poll is effectively closed at `$now`.
     */
    public function isClosed(DateTimeImmutable $now): bool
    {
        return $this->effectiveStatus($now) === PollStatus::Closed;
    }

    /**
     * The option with this id, or null.
     */
    public function option(OptionId $id): ?PollOption
    {
        foreach ($this->options as $option) {
            if ($option->id->equals($id)) {
                return $option;
            }
        }

        return null;
    }

    /**
     * The read-only snapshot given to the host's access checker.
     */
    public function view(DateTimeImmutable $now): PollView
    {
        return new PollView($this->id, $this->subject, $this->effectiveStatus($now), $this->createdBy, $this->resultsVisibility, $this->voterVisibility, $this->closesAt, $this->version);
    }

    /**
     * The next lifecycle state (open, close, reopen), version + 1.
     */
    public function withState(PollStatus $status, ?DateTimeImmutable $closesAt, ?DateTimeImmutable $closedAt, DateTimeImmutable $now): self
    {
        return new self(
            $this->id,
            $this->subject,
            $this->question,
            $this->description,
            $status,
            $this->choice,
            $this->optionKind,
            $this->timezone,
            $this->resultsVisibility,
            $this->voterVisibility,
            $this->opensAt,
            $closesAt,
            $closedAt,
            $this->createdBy,
            $this->createdAt,
            $now,
            $this->version + 1,
            $this->options,
        );
    }

    /**
     * The next definition (a manager edit), version + 1.
     *
     * @param list<PollOption> $options
     */
    public function withDefinition(
        string $question,
        string $description,
        ?DateTimeImmutable $closesAt,
        ResultsVisibility $resultsVisibility,
        VoterVisibility $voterVisibility,
        ChoiceRule $choice,
        array $options,
        DateTimeImmutable $now,
    ): self {
        return new self(
            $this->id,
            $this->subject,
            $question,
            $description,
            $this->status,
            $choice,
            $this->optionKind,
            $this->timezone,
            $resultsVisibility,
            $voterVisibility,
            $this->opensAt,
            $closesAt,
            $this->closedAt,
            $this->createdBy,
            $this->createdAt,
            $now,
            $this->version + 1,
            $options,
        );
    }

    /**
     * The same version with a new version number only (ballots reset), version + 1.
     */
    public function bumped(DateTimeImmutable $now): self
    {
        return $this->withState($this->status, $this->closesAt, $this->closedAt, $now);
    }

    /**
     * A copy for another subject (first consumer app): new ids, a draft stays a draft and anything else is open, dates
     * cleared, version 1; a forgotten creator (null) stays forgotten.
     *
     * @param list<PollOption> $options the copied options with new ids
     */
    public function copyTo(PollId $id, SubjectRef $subject, array $options, DateTimeImmutable $now): self
    {
        return new self(
            $id,
            $subject,
            $this->question,
            $this->description,
            $this->status === PollStatus::Draft ? PollStatus::Draft : PollStatus::Open,
            $this->choice,
            $this->optionKind,
            $this->timezone,
            $this->resultsVisibility,
            $this->voterVisibility,
            null,
            null,
            null,
            $this->createdBy,
            $now,
            $now,
            1,
            $options,
        );
    }
}
