<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Exception;

/**
 * `POLL_001`: an invalid poll definition (question, description, options, choice rule, zone, dates). `$errors` maps
 * a field path (`question`, `options[2]`, `choice.max`, …) to a translation key; never a submitted value. HTTP 422.
 */
final class InvalidPollException extends PollKitException
{
    /** Static English message. */
    public const MESSAGE = 'The poll definition is invalid.';

    /**
     * @param array<string, string> $errors field path => translation key
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct();
    }

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'POLL_001';
    }
}
