<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Exception;

/**
 * `POLL_006`: `limits.max_polls_per_subject` or `limits.max_options` reached (HTTP 422).
 */
final class LimitReachedException extends PollKitException
{
    /** Static English message. */
    public const MESSAGE = 'A poll limit was reached.';

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'POLL_006';
    }
}
