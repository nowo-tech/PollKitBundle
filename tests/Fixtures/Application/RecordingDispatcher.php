<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Fixtures\Application;

use Closure;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Keeps the dispatched events (tests only).
 */
final class RecordingDispatcher implements EventDispatcherInterface
{
    /** @var list<object> */
    public array $events = [];

    /** @var (Closure(object): void)|null called for each event (a host listener) */
    public ?Closure $listener = null;

    public function dispatch(object $event): object
    {
        $this->events[] = $event;
        if ($this->listener instanceof Closure) {
            ($this->listener)($event);
        }

        return $event;
    }

    /**
     * The short class names of the events.
     *
     * @return list<string>
     */
    public function names(): array
    {
        $names = [];
        foreach ($this->events as $event) {
            $parts   = explode('\\', $event::class);
            $names[] = end($parts);
        }

        return $names;
    }
}
