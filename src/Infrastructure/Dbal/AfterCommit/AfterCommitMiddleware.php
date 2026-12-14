<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Dbal\AfterCommit;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use SensitiveParameter;

/**
 * DBAL middleware (tag `doctrine.middleware` on the bundle's connection): wraps its driver connections in
 * {@see AfterCommitConnection} so the {@see AfterCommitQueue} learns when a host transaction commits or rolls back.
 */
final readonly class AfterCommitMiddleware implements Middleware
{
    /**
     * Holds the queue.
     */
    public function __construct(private AfterCommitQueue $queue)
    {
    }

    /**
     * Wraps the driver.
     */
    public function wrap(Driver $driver): Driver
    {
        return new class($driver, $this->queue) extends AbstractDriverMiddleware {
            /**
             * Keeps the queue.
             */
            public function __construct(Driver $driver, private readonly AfterCommitQueue $queue)
            {
                parent::__construct($driver);
            }

            /**
             * Connects and wraps the connection.
             */
            public function connect(#[SensitiveParameter] array $params): Driver\Connection
            {
                return new AfterCommitConnection(parent::connect($params), $this->queue);
            }
        };
    }
}
