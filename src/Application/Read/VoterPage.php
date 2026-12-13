<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Application\Read;

use Nowo\PollKitBundle\Domain\Model\VoterDisplay;
use Nowo\PollKitBundle\Domain\Model\VoterRef;

/**
 * A page of the voters of one option (`voters: public` polls only), with their display names from the host's
 * directory; `next` is the keyset cursor of the following page, or null.
 */
final readonly class VoterPage
{
    /**
     * @param list<VoterRef> $voters
     * @param array<string, VoterDisplay> $names voter id => display
     */
    public function __construct(public array $voters, public array $names, public ?string $next)
    {
    }
}
