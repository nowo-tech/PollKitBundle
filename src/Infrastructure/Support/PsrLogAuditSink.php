<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Support;

use Nowo\PollKitBundle\Domain\Audit\PollAuditRecord;
use Nowo\PollKitBundle\Domain\Port\PollAuditSinkInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

/**
 * The default audit sink (contract section 11.3): one record on the `poll_kit` channel at `audit.log_level` (default
 * `notice`) with the action, channel, subject, poll and counts. The actor id is left out of the log line (contract
 * section 13: no voter ids in logs above `debug`); the AuditKit bridge keeps it in the action log.
 */
final readonly class PsrLogAuditSink implements PollAuditSinkInterface
{
    /**
     * @param string $level a PSR-3 level
     */
    public function __construct(private ?LoggerInterface $logger, private string $level = LogLevel::NOTICE)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function record(PollAuditRecord $record): void
    {
        $context = $record->toArray();
        unset($context['actor']);
        $this->logger?->log($this->level, 'Poll kit {action} on {channel}.', $context);
    }
}
