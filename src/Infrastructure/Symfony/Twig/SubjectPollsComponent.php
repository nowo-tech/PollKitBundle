<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\Twig;

/**
 * `<twig:NowoPollKit:SubjectPolls subject="kind:id" :limit="5" />` (symfony/ux-twig-component, registered only when it
 * is installed): renders {@see PollKitExtension::subjectPolls()}. Props only, no state between renders.
 */
final class SubjectPollsComponent
{
    /** Subject key `kind:id`. */
    public string $subject = '';

    /** Polls shown. */
    public int $limit = 5;
}
