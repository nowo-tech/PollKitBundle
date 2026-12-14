<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Port;

use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\ResolvedSubject;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;

/**
 * Resolves a subject for an actor (contract section 6): null when the subject does not exist or the actor may not see
 * it, which every page and operation answers as "not found" (404), so ids cannot be probed.
 */
interface PollSubjectResolverInterface
{
    /**
     * The resolved subject, or null.
     */
    public function resolve(ActorRef $actor, SubjectRef $subject): ?ResolvedSubject;
}
