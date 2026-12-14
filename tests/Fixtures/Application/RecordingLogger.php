<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Fixtures\Application;

use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Keeps the log records.
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{level: mixed, message: string, context: array<mixed>}> */
    public array $records = [];

    /**
     * @param array<mixed> $context
     */
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
    }
}
