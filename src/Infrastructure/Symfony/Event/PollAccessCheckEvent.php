<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\Event;

use Nowo\PollKitBundle\Domain\Enum\PollAction;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\PollView;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * `nowo_poll_kit.access_check` (contract section 11.1): dispatched before every access decision with the action, the
 * subject, the poll view (null for subject-level actions), the actor (its channel included), the security user (null
 * outside a request) and the default decision of the checker. `grant()` / `deny()` override it; a deny sticks, so one
 * listener can never re-open what another closed.
 */
final class PollAccessCheckEvent extends Event
{
    private bool $granted = false;

    private bool $denied = false;

    /**
     * Builds the event.
     */
    public function __construct(
        public readonly PollAction $action,
        public readonly SubjectRef $subject,
        public readonly ?PollView $poll,
        public readonly ActorRef $actor,
        public readonly ?object $user,
        public readonly bool $defaultGranted,
    ) {
    }

    /**
     * Grants (ignored after a deny).
     */
    public function grant(): void
    {
        if (!$this->denied) {
            // @igor-ignore - per-call event object, not a shared worker service.
            $this->granted = true;
        }
    }

    /**
     * Denies (sticks).
     */
    public function deny(): void
    {
        // @igor-ignore - per-call event object, not a shared worker service.
        $this->denied = true;
        // @igor-ignore - per-call event object, not a shared worker service.
        $this->granted = false;
    }

    /**
     * Whether a listener denied.
     */
    public function isDenied(): bool
    {
        return $this->denied;
    }

    /**
     * The final decision: denied ⇒ false, granted ⇒ true, else the default.
     */
    public function isGranted(): bool
    {
        return !$this->denied && ($this->granted || $this->defaultGranted);
    }
}
