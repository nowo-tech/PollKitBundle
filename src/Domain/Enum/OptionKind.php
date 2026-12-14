<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Enum;

/**
 * Kind of the options of a poll (Q-PK-6), one kind per poll: `text` (a label), `date` (a calendar day, no zone),
 * `datetime` (a UTC instant with an optional end, shown in the poll's IANA zone).
 */
enum OptionKind: string
{
    case Text     = 'text';
    case Date     = 'date';
    case DateTime = 'datetime';
}
