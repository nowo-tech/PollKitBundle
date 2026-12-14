<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Exception;

/**
 * `POLL_002`: the poll is a draft, closed, or past its close date (HTTP 409, a domain conflict without `X-Conflict-Code`).
 */
final class PollNotOpenException extends PollKitException
{
    /** Static English message. */
    public const MESSAGE = 'The poll is not open.';

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'POLL_002';
    }
}
