<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Support;

use Nowo\PollKitBundle\Domain\Port\IdGeneratorInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Ids as UUID v7 (time-ordered, so lists page by id), canonical lower case.
 */
final readonly class UuidV7IdGenerator implements IdGeneratorInterface
{
    /**
     * {@inheritDoc}
     */
    public function next(): string
    {
        return Uuid::v7()->toRfc4122();
    }
}
