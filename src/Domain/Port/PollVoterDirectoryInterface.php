<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Port;

use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\VoterDisplay;
use Nowo\PollKitBundle\Domain\Model\VoterRef;

/**
 * Display names of voters, read at render time in one batch (the bundle stores no names, mails or profile data).
 * Only asked for `voters: public` polls the viewer may see the voters of.
 */
interface PollVoterDirectoryInterface
{
    /**
     * Display names keyed by voter id; a voter missing from the result is shown without a name.
     *
     * @param list<VoterRef> $voters
     *
     * @return array<string, VoterDisplay>
     */
    public function describe(array $voters, ActorRef $viewer): array;
}
