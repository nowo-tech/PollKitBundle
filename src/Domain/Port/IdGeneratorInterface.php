<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Port;

/**
 * New ids (UUID v7, canonical lower case).
 */
interface IdGeneratorInterface
{
    /**
     * A new id.
     */
    public function next(): string;
}
