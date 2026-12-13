<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Model;

use Nowo\PollKitBundle\Domain\Enum\ChoiceMode;
use Nowo\PollKitBundle\Domain\Exception\InvalidPollException;
use Nowo\PollKitBundle\Domain\Rules\PollRules;

/**
 * How many options a ballot holds (contract section 5.2): single (exactly one) or multiple with `1 <= min <= max`.
 * The upper bound against the option count is checked by {@see PollRules}.
 */
final readonly class ChoiceRule
{
    /**
     * @throws InvalidPollException
     */
    public function __construct(public ChoiceMode $mode, public int $min = 1, public int $max = 1)
    {
        if ($mode === ChoiceMode::Single && ($min !== 1 || $max !== 1)) {
            throw new InvalidPollException(['choice' => 'poll_kit.validation.choice_single']);
        }
        if ($min < 1 || $max < $min) {
            throw new InvalidPollException(['choice' => 'poll_kit.validation.choice_range']);
        }
    }

    /**
     * Exactly one option.
     */
    public static function single(): self
    {
        return new self(ChoiceMode::Single);
    }

    /**
     * Between `$min` and `$max` options.
     *
     * @throws InvalidPollException
     */
    public static function multiple(int $min, int $max): self
    {
        return new self(ChoiceMode::Multiple, $min, $max);
    }

    /**
     * Whether `$count` selected options satisfy the rule.
     */
    public function accepts(int $count): bool
    {
        return $count >= $this->min && $count <= $this->max;
    }

    /**
     * Structural equality.
     */
    public function equals(self $other): bool
    {
        return $this->mode === $other->mode && $this->min === $other->min && $this->max === $other->max;
    }
}
