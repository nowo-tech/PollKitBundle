<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Model;

use DateTimeImmutable;
use Nowo\PollKitBundle\Domain\Enum\PollStatus;
use Nowo\PollKitBundle\Domain\Enum\ResultsVisibility;
use Nowo\PollKitBundle\Domain\Enum\VoterVisibility;

/**
 * A read-only snapshot of a poll for the host's access checker (contract section 6): enough to grant `Manage` to the
 * creator only or to the subject's organiser. `status` is the effective status. The bundle never infers access from
 * `createdBy` itself. `createdBy` is null once the creator was forgotten (GDPR erasure).
 */
final readonly class PollView
{
    /**
     * Builds the view.
     */
    public function __construct(
        public PollId $id,
        public SubjectRef $subject,
        public PollStatus $status,
        public ?VoterRef $createdBy,
        public ResultsVisibility $resultsVisibility,
        public VoterVisibility $voterVisibility,
        public ?DateTimeImmutable $closesAt,
        public int $version,
    ) {
    }
}
