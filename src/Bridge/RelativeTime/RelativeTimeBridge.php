<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Bridge\RelativeTime;

use DateTimeImmutable;
use Nowo\PollKitBundle\Domain\Port\RelativeTimeInterface;
use Nowo\RelativeTimeBundle\Contract\RelativeTimeFormatterInterface;

/**
 * Close dates as relative text ("closes in 2 days") through RelativeTimeBundle (`bridges.relative_time`, auto when
 * the formatter service exists). Without it the templates show the absolute date only.
 */
final readonly class RelativeTimeBridge implements RelativeTimeInterface
{
    /**
     * Builds the bridge.
     */
    public function __construct(private RelativeTimeFormatterInterface $formatter)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function format(DateTimeImmutable $at, ?string $locale = null): string
    {
        return $this->formatter->format($at, $locale);
    }
}
