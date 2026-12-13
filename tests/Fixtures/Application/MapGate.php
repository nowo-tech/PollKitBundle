<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Fixtures\Application;

use Nowo\PollKitBundle\Domain\Enum\PollAction;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\PollView;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Port\PollAccessGateInterface;

use function in_array;

/**
 * A gate from a map actor id => granted action values (`*` = all; key `''` = actors without id). Trusted calls on a
 * trusted channel are granted unless `$trustedAllowed` is false (tests only).
 */
final class MapGate implements PollAccessGateInterface
{
    /**
     * @param array<string, list<string>> $grants
     */
    public function __construct(public array $grants = [], public bool $trustedAllowed = true)
    {
    }

    /** @var list<string> subject keys a listener denies on trusted calls */
    public array $deniedSubjects = [];

    public function allows(ActorRef $actor, PollAction $action, SubjectRef $subject, ?PollView $poll = null, bool $trusted = false): bool
    {
        if ($trusted && $actor->channel->isTrusted()) {
            return $this->trustedAllowed && !in_array($subject->key(), $this->deniedSubjects, true);
        }
        $granted = $this->grants[$actor->id ?? ''] ?? [];

        return in_array('*', $granted, true) || in_array($action->value, $granted, true);
    }
}
