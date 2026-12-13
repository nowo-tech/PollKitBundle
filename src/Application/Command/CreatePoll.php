<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Application\Command;

use DateTimeImmutable;
use Nowo\PollKitBundle\Domain\Enum\OptionKind;
use Nowo\PollKitBundle\Domain\Enum\ResultsVisibility;
use Nowo\PollKitBundle\Domain\Enum\VoterVisibility;
use Nowo\PollKitBundle\Domain\Model\ChoiceRule;
use Nowo\PollKitBundle\Domain\Model\OptionInput;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;

/**
 * A new poll (contract section 8). Null policies take the configured defaults; a null choice rule is single choice;
 * `draft` creates it unopened.
 */
final readonly class CreatePoll
{
    /**
     * @param list<OptionInput> $options
     */
    public function __construct(
        public SubjectRef $subject,
        public string $question,
        public array $options,
        public OptionKind $kind = OptionKind::Text,
        public ?ChoiceRule $choice = null,
        public string $description = '',
        public ?string $timezone = null,
        public ?ResultsVisibility $resultsVisibility = null,
        public ?VoterVisibility $voterVisibility = null,
        public ?DateTimeImmutable $opensAt = null,
        public ?DateTimeImmutable $closesAt = null,
        public bool $draft = false,
    ) {
    }
}
