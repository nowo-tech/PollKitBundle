<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Integration\Kernel;

use Nowo\PollKitBundle\Application\PollOperations;
use Nowo\PollKitBundle\Application\PollQueries;

/**
 * Both host kinds boot and expose the public application services (REQ-ARCH-001).
 */
final class BootTest extends KernelTestCase
{
    public function testBootsStandardWithThePages(): void
    {
        $this->boot([], ['ui' => true]);
        self::assertSame($this->operations(), $this->container()->get(PollOperations::class));
        self::assertSame($this->queries(), $this->container()->get(PollQueries::class));
    }

    public function testBootsDdd(): void
    {
        $this->boot([], [], 'ddd');
        self::assertSame($this->operations(), $this->container()->get(PollOperations::class));
    }
}
