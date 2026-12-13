<?php

declare(strict_types=1);

namespace App\Poll;

use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\ResolvedSubject;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Port\PollSubjectResolverInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * PollKit subject resolver of the demo: an unknown plan is "not found" (404 on every page, nothing to probe); a known
 * plan gets its title, the URL of its host page and its zone (the default zone of the create page).
 */
final readonly class DemoPlanResolver implements PollSubjectResolverInterface
{
    /**
     * Builds the resolver.
     */
    public function __construct(private DemoPlans $plans, private UrlGeneratorInterface $urls)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function resolve(ActorRef $actor, SubjectRef $subject): ?ResolvedSubject
    {
        if ($subject->kind !== DemoPlans::KIND) {
            return null;
        }
        $plan = $this->plans->find($subject->id);
        if ($plan === null) {
            return null;
        }

        return new ResolvedSubject($subject, $plan['title'], $this->urls->generate('demo_plan', ['id' => $subject->id]), $plan['timezone']);
    }
}
