<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\Event;

/**
 * Event names of the bundle (the domain events of `Domain\Event` are dispatched by class name).
 */
final class PollKitEvents
{
    /** {@see PollAccessCheckEvent}: dispatched before every access decision. */
    public const ACCESS_CHECK = 'nowo_poll_kit.access_check';
}
