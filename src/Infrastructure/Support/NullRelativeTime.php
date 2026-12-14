<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Support;

use DateTimeImmutable;
use Nowo\PollKitBundle\Domain\Port\RelativeTimeInterface;

/**
 * No relative time (RelativeTimeBundle absent or `bridges.relative_time: false`): an empty string, so templates show
 * the absolute date only.
 */
final readonly class NullRelativeTime implements RelativeTimeInterface
{
    /**
     * {@inheritDoc}
     */
    public function format(DateTimeImmutable $at, ?string $locale = null): string
    {
        return '';
    }
}
