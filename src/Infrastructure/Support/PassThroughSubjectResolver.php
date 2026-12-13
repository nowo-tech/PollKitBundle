<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Support;

use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\ResolvedSubject;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Port\PollSubjectResolverInterface;

/**
 * The default subject resolver: every well-formed subject exists, labelled `kind:id`. Access stays with the checker
 * (deny by default); hosts whose subjects are real records (a plan, a page, a task) set `subject_resolver` so unknown
 * ids answer 404 and pages show the subject's name and link.
 */
final readonly class PassThroughSubjectResolver implements PollSubjectResolverInterface
{
    /**
     * {@inheritDoc}
     */
    public function resolve(ActorRef $actor, SubjectRef $subject): ResolvedSubject
    {
        return new ResolvedSubject($subject, $subject->key());
    }
}
