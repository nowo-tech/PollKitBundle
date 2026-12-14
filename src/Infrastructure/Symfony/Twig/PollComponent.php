<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\Twig;

/**
 * `<twig:NowoPollKit:Poll subject="kind:id" poll="uuid" />` (symfony/ux-twig-component, registered only when it is
 * installed): renders {@see PollKitExtension::poll()}. Props only, no state between renders.
 */
final class PollComponent
{
    /** Subject key `kind:id`. */
    public string $subject = '';

    /** Poll id. */
    public string $poll = '';
}
