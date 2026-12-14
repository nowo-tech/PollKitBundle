<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Exception;

/**
 * `POLL_004`: a manager edit carried a version that is no longer current (If-Match; HTTP 412).
 */
final class StaleVersionException extends PollKitException
{
    /** Static English message. */
    public const MESSAGE = 'The poll changed since it was read.';

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'POLL_004';
    }
}
