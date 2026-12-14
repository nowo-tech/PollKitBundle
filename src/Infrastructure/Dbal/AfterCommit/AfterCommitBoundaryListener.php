<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Dbal\AfterCommit;

use Symfony\Component\HttpKernel\Event\FinishRequestEvent;

/**
 * At the end of a unit of work (the end of the main request, `kernel.finish_request`, before the response is sent;
 * `kernel.terminate`, `console.terminate` and the Messenger worker events) runs the committed work of
 * {@see AfterCommitQueue} (the host's transaction is over) and drops what cannot run. Needed in FrankenPHP worker mode,
 * where `kernel.reset` does not run between requests.
 */
final readonly class AfterCommitBoundaryListener
{
    /**
     * Holds the queue.
     */
    public function __construct(private AfterCommitQueue $queue)
    {
    }

    /**
     * `kernel.finish_request`: main request only (a sub-request may finish inside the main request's transaction).
     */
    public function onFinishRequest(FinishRequestEvent $event): void
    {
        if ($event->isMainRequest()) {
            $this->onBoundary();
        }
    }

    /**
     * `kernel.terminate`, `console.terminate` and the Messenger worker events.
     */
    public function onBoundary(): void
    {
        $this->queue->drain();
        $this->queue->reset();
    }
}
