<?php

declare(strict_types=1);

namespace App\Poll;

use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\VoterDisplay;
use Nowo\PollKitBundle\Domain\Port\PollVoterDirectoryInterface;

/**
 * PollKit voter directory of the demo: display names of the three demo users, in one batch. Unknown ids keep the id.
 */
final readonly class DemoVoterDirectory implements PollVoterDirectoryInterface
{
    /** Display names of the demo users (config/packages/security.yaml). */
    public const NAMES = [
        'organiser' => 'Olivia (organiser)',
        'member'    => 'Marco',
        'member2'   => 'Mia',
    ];

    /**
     * {@inheritDoc}
     */
    public function describe(array $voters, ActorRef $viewer): array
    {
        $names = [];
        foreach ($voters as $voter) {
            $names[$voter->id] = new VoterDisplay(self::NAMES[$voter->id] ?? $voter->id);
        }

        return $names;
    }
}
