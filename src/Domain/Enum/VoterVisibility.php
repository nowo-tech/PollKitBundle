<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Enum;

/**
 * Whether voter names are shown (Q-PK-4). `hidden` hides them from every user, page and export; the ballots are still
 * keyed by voter id (one ballot per voter, change, withdraw): it is **not** a secret ballot.
 */
enum VoterVisibility: string
{
    case Public = 'public';
    case Hidden = 'hidden';
}
