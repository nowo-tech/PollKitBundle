<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Exception;

/**
 * The poll is visible but the action is denied (HTTP 403).
 */
final class AccessDeniedException extends PollKitException
{
    /** Static English message. */
    public const MESSAGE = 'Access denied.';

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'ACCESS_DENIED';
    }
}
