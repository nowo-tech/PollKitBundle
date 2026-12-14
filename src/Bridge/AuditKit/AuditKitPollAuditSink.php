<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Bridge\AuditKit;

use Nowo\AuditKitBundle\ActionLog\ActionLogRecorderInterface;
use Nowo\PollKitBundle\Domain\Audit\PollAuditRecord;
use Nowo\PollKitBundle\Domain\Port\PollAuditSinkInterface;

/**
 * Records poll audit entries in AuditKit's action log (`audit.auditkit`, contract section 11.3): action
 * `poll_kit.<action>`, the subject key as AuditKit scope, ids and counts only (no question text, labels or choices).
 * Called after the write unit; AuditKit's recorder persists and flushes its own row.
 */
final readonly class AuditKitPollAuditSink implements PollAuditSinkInterface
{
    /**
     * Builds the sink.
     */
    public function __construct(private ActionLogRecorderInterface $recorder)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function record(PollAuditRecord $record): void
    {
        $this->recorder->recordAndFlush('poll_kit.' . $record->action, null, null, $record->toArray(), $record->subject?->key());
    }
}
