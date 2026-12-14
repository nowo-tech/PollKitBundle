<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Application\Command;

use DateTimeImmutable;
use Nowo\PollKitBundle\Domain\Enum\ResultsVisibility;
use Nowo\PollKitBundle\Domain\Enum\VoterVisibility;
use Nowo\PollKitBundle\Domain\Model\ChoiceRule;
use Nowo\PollKitBundle\Domain\Model\OptionInput;
use Nowo\PollKitBundle\Domain\Model\PollId;

/**
 * A manager edit (contract section 8, Q-PK-5): the full editable state. `options` replaces the option list (before the
 * first ballot only), `addOptions` appends; a null `choice` keeps the rule. `version` is the If-Match token (null:
 * no check).
 */
final readonly class EditPoll
{
    /**
     * @param list<OptionInput>|null $options
     * @param list<OptionInput> $addOptions
     */
    public function __construct(
        public PollId $pollId,
        public string $question,
        public string $description,
        public ?DateTimeImmutable $closesAt,
        public ResultsVisibility $resultsVisibility,
        public VoterVisibility $voterVisibility,
        public ?ChoiceRule $choice = null,
        public ?array $options = null,
        public array $addOptions = [],
        public ?int $version = null,
    ) {
    }
}
