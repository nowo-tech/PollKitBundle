<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Exception;

/**
 * `POLL_003`: an unknown option, a duplicate, or a count outside the poll's `min..max` (HTTP 422).
 */
final class InvalidChoiceException extends PollKitException
{
    /** Static English message. */
    public const MESSAGE = 'The choice is not valid for this poll.';

    /**
     * @param string $reason `unknown_option`, `duplicate`, `too_few` or `too_many`
     */
    public function __construct(public readonly string $reason)
    {
        parent::__construct();
    }

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'POLL_003';
    }
}
