<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\Security;

use Nowo\PollKitBundle\Domain\Model\PollView;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;

/**
 * The subject of the `POLL_*` voter attributes: a subject and, for poll-level actions, the poll view.
 * `is_granted('POLL_VOTE', nowo_poll_kit_permission(subject, poll))` in a host template.
 */
final readonly class PollPermissionSubject
{
    /**
     * Builds the subject.
     */
    public function __construct(public SubjectRef $subject, public ?PollView $poll = null)
    {
    }
}
