<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Exception;

/**
 * Unknown poll, unresolvable subject, or `View` denied (HTTP 404, so ids cannot be probed).
 */
final class PollNotFoundException extends PollKitException
{
    /** Static English message. */
    public const MESSAGE = 'Not found.';

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'NOT_FOUND';
    }
}
