<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Support;

use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\VoterDisplay;
use Nowo\PollKitBundle\Domain\Port\PollVoterDirectoryInterface;

/**
 * The default voter directory: the voter id is the display name. Fine when ids are user names; hosts whose ids are
 * e-mail addresses or UUIDs set `voter_directory` to show real names (and to avoid showing addresses to other voters).
 */
final readonly class IdentifierVoterDirectory implements PollVoterDirectoryInterface
{
    /**
     * {@inheritDoc}
     */
    public function describe(array $voters, ActorRef $viewer): array
    {
        $names = [];
        foreach ($voters as $voter) {
            $names[$voter->id] = new VoterDisplay($voter->id);
        }

        return $names;
    }
}
