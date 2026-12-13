<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Exception;

/**
 * `POLL_005`: the edit is not allowed after the first ballot (Q-PK-5: options can be added, not edited or removed; the choice rule and the voter visibility are frozen; results visibility only becomes more open). HTTP 409.
 */
final class EditLockedException extends PollKitException
{
    /** Static English message. */
    public const MESSAGE = 'This change is not allowed once the poll has ballots.';

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'POLL_005';
    }
}
