<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Enum;

use function str_starts_with;
use function strtolower;
use function substr;

/**
 * What an actor wants to do (contract section 5.4); the voter attributes are `POLL_<ACTION>`.
 */
enum PollAction: string
{
    case Create      = 'create';
    case View        = 'view';
    case Vote        = 'vote';
    case ViewResults = 'view_results';
    case ViewVoters  = 'view_voters';
    case Manage      = 'manage';

    /**
     * The security attribute (`POLL_CREATE`, `POLL_VIEW`, …).
     */
    public function attribute(): string
    {
        return 'POLL_' . match ($this) {
            self::Create      => 'CREATE',
            self::View        => 'VIEW',
            self::Vote        => 'VOTE',
            self::ViewResults => 'VIEW_RESULTS',
            self::ViewVoters  => 'VIEW_VOTERS',
            self::Manage      => 'MANAGE',
        };
    }

    /**
     * The action of a security attribute, or null.
     */
    public static function fromAttribute(string $attribute): ?self
    {
        if (!str_starts_with($attribute, 'POLL_')) {
            return null;
        }
        $action = self::tryFrom(strtolower(substr($attribute, 5)));

        return $action instanceof self && $action->attribute() === $attribute ? $action : null;
    }
}
