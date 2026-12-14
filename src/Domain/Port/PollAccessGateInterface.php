<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Port;

use Nowo\PollKitBundle\Domain\Enum\PollAction;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\PollView;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;

/**
 * The decision the application layer asks before every operation and query: the host checker, then the
 * `nowo_poll_kit.access_check` listeners (house pattern, REQ-UI-002). `$trusted` marks host-channel operations
 * (copy, purge, forget, withdraw a departed member, the close-due sweep): granted by default on a trusted channel,
 * a listener can still deny.
 */
interface PollAccessGateInterface
{
    /**
     * Whether the actor may run the action on the subject (and poll).
     */
    public function allows(ActorRef $actor, PollAction $action, SubjectRef $subject, ?PollView $poll = null, bool $trusted = false): bool;
}
