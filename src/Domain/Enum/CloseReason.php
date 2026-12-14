<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Enum;

/**
 * Why a poll closed: a manager closed it, or its close date passed (`nowo:poll-kit:close-due`).
 */
enum CloseReason: string
{
    case Manual = 'manual';
    case Due    = 'due';
}
