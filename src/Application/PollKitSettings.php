<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Application;

use Nowo\PollKitBundle\Domain\Enum\ResultsVisibility;
use Nowo\PollKitBundle\Domain\Enum\VoterVisibility;
use Nowo\PollKitBundle\Domain\Model\PollLimits;

use function in_array;

/**
 * The processed configuration the application layer needs (contract section 14): limits, defaults of new polls, the
 * allow-list of subject kinds, whether ballots are audited, chunk and page sizes.
 */
final readonly class PollKitSettings
{
    /**
     * @param list<string> $allowedSubjectKinds empty = every kind the resolver accepts
     */
    public function __construct(
        public PollLimits $limits = new PollLimits(),
        public ResultsVisibility $defaultResults = ResultsVisibility::AfterVote,
        public VoterVisibility $defaultVoters = VoterVisibility::Public,
        public array $allowedSubjectKinds = [],
        public bool $auditBallots = false,
        public int $chunk = 200,
        public int $pageSize = 20,
    ) {
    }

    /**
     * Whether polls may hang off this subject kind.
     */
    public function allowsKind(string $kind): bool
    {
        return $this->allowedSubjectKinds === [] || in_array($kind, $this->allowedSubjectKinds, true);
    }
}
