<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Fixtures\Host;

use Nowo\PollKitBundle\Infrastructure\Symfony\Event\PollAccessCheckEvent;
use Throwable;

use function in_array;

/**
 * A host `access_check` listener (tests only): grants / denies the listed actor ids, denies an action from its n-th
 * check on (a decision that changes between the page and the operation), or throws (a lock conflict inside the
 * request); records the events.
 */
final class AccessListener
{
    /** @var list<string> */
    public array $deny = [];

    /** @var list<string> */
    public array $grant = [];

    /** @var array<string, int> action value => deny from this check on (1-based) */
    public array $denyFrom = [];

    public ?Throwable $throw = null;

    /** @var list<PollAccessCheckEvent> */
    public array $events = [];

    /** @var array<string, int> */
    private array $seen = [];

    public function onAccessCheck(PollAccessCheckEvent $event): void
    {
        $this->events[] = $event;
        if ($this->throw instanceof Throwable) {
            throw $this->throw;
        }
        $id     = $event->actor->id ?? 'system';
        $action = $event->action->value;
        $count  = $this->seen[$action] = ($this->seen[$action] ?? 0) + 1;
        if (in_array($id, $this->grant, true)) {
            $event->grant();
        }
        if (in_array($id, $this->deny, true) || (isset($this->denyFrom[$action]) && $count >= $this->denyFrom[$action])) {
            $event->deny();
        }
    }

    /**
     * Forgets the counts of `denyFrom`.
     */
    public function reset(): void
    {
        $this->seen = [];
    }
}
