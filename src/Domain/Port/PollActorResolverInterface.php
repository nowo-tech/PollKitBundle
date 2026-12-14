<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Port;

use Nowo\PollKitBundle\Domain\Model\ActorRef;

/**
 * The current actor of a web request (default: the security user identifier on the `web` channel), or null.
 */
interface PollActorResolverInterface
{
    /**
     * The current actor, or null without a user.
     */
    public function current(): ?ActorRef;
}
