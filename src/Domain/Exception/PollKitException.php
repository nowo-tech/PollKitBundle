<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Exception;

use RuntimeException;
use Throwable;

use function is_string;

/**
 * Base of the bundle's domain failures (contract section 5.5): a stable code (`POLL_001` …, `NOT_FOUND`,
 * `ACCESS_DENIED`) and a translation key. Messages are static: never a question, a label or an id.
 */
abstract class PollKitException extends RuntimeException
{
    /**
     * Builds the exception with its static message.
     */
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct($this->errorCode() . ': ' . (is_string(static::MESSAGE) ? static::MESSAGE : ''), 0, $previous);
    }

    /** Static English message. */
    public const MESSAGE = 'Poll kit failure.';

    /**
     * The stable error code.
     */
    abstract public function errorCode(): string;

    /**
     * The translation key of the message (domain `NowoPollKitBundle`).
     */
    public function messageKey(): string
    {
        return 'poll_kit.error.' . $this->errorCode();
    }
}
