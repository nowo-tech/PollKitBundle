<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Fixtures\Application;

use Nowo\PollKitBundle\Domain\Audit\PollAuditRecord;
use Nowo\PollKitBundle\Domain\Port\PollAuditSinkInterface;

/**
 * Keeps the audit records (tests only).
 */
final class RecordingAuditSink implements PollAuditSinkInterface
{
    /** @var list<PollAuditRecord> */
    public array $records = [];

    public function record(PollAuditRecord $record): void
    {
        $this->records[] = $record;
    }

    /**
     * The recorded actions.
     *
     * @return list<string>
     */
    public function actions(): array
    {
        $actions = [];
        foreach ($this->records as $record) {
            $actions[] = $record->action;
        }

        return $actions;
    }
}
