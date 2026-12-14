<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Enum;

/**
 * Where an actor acts from. `console` and `host` are trusted channels: host code (a DDD host's own services) and the
 * console may run the subject-wide operations (copy, purge, forget, withdraw a departed member); an access-check
 * listener can still deny them.
 */
enum Channel: string
{
    case Web       = 'web';
    case Api       = 'api';
    case Console   = 'console';
    case Messenger = 'messenger';
    case Host      = 'host';

    /**
     * Whether the channel is host code or an operator's shell.
     */
    public function isTrusted(): bool
    {
        return $this === self::Console || $this === self::Host;
    }
}
