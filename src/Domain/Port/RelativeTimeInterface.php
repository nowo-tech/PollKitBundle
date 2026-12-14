<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Port;

use DateTimeImmutable;

/**
 * Relative wording of an instant ("closes in 2 days"), next to the absolute date that is always shown. Implemented by
 * the RelativeTime bridge (`bridges.relative_time`).
 */
interface RelativeTimeInterface
{
    /**
     * The relative wording of `$at` in the locale.
     */
    public function format(DateTimeImmutable $at, ?string $locale = null): string;
}
