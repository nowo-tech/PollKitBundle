<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A malformed identifier or reference (an id that is not a canonical UUID, a subject kind outside the grammar, a
 * reference with control characters). The message names the kind of value only, never the value; pages answer 404.
 */
final class InvalidValueException extends InvalidArgumentException
{
    /**
     * @param string $what what was refused (`poll id`, `subject kind`, …)
     */
    public function __construct(public readonly string $what)
    {
        parent::__construct('Invalid ' . $what . '.');
    }
}
