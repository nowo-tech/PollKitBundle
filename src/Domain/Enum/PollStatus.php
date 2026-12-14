<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Enum;

use Nowo\PollKitBundle\Domain\Model\Poll;

/**
 * Stored lifecycle of a poll (contract section 5.4): `draft → open → closed` (+ reopen). The effective status also
 * derives `closed` when `closesAt <= now` ({@see Poll::effectiveStatus()}).
 */
enum PollStatus: string
{
    case Draft  = 'draft';
    case Open   = 'open';
    case Closed = 'closed';
}
