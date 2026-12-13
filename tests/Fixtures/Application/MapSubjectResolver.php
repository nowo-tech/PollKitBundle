<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Fixtures\Application;

use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\ResolvedSubject;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Port\PollSubjectResolverInterface;

use function in_array;

/**
 * Resolves every subject except the listed unknown keys, labelled "Subject <id>" in Europe/Madrid (tests only).
 */
final class MapSubjectResolver implements PollSubjectResolverInterface
{
    /**
     * @param list<string> $unknown subject keys that do not exist
     */
    public function __construct(public array $unknown = [], public ?string $timezone = 'Europe/Madrid')
    {
    }

    public function resolve(ActorRef $actor, SubjectRef $subject): ?ResolvedSubject
    {
        if (in_array($subject->key(), $this->unknown, true)) {
            return null;
        }

        return new ResolvedSubject($subject, 'Subject ' . $subject->id, '/subjects/' . $subject->id, $this->timezone);
    }
}
