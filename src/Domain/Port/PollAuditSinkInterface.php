<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Port;

use Nowo\PollKitBundle\Domain\Audit\PollAuditRecord;

/**
 * Where audit entries go (contract section 11.3): the PSR-3 channel `poll_kit` by default, AuditKit's action log
 * through the bridge, or a host sink. Called after the commit, outside any write unit.
 */
interface PollAuditSinkInterface
{
    /**
     * Records the entry.
     */
    public function record(PollAuditRecord $record): void;
}
