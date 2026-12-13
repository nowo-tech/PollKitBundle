<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Model;

/**
 * A display name of a voter from the host's directory, read at render time (the bundle stores no names).
 */
final readonly class VoterDisplay
{
    /**
     * Builds the display.
     */
    public function __construct(public string $name)
    {
    }
}
