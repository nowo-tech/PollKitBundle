<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Integration\Kernel;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Nowo\PollKitBundle\Application\PollOperations;
use Nowo\PollKitBundle\Application\PollQueries;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Filesystem\Filesystem;

use function sys_get_temp_dir;

/**
 * Boots {@see TestKernel} with a configuration and creates the bundle's tables from the mapping. The compiled
 * containers of a previous run are removed once per class, so the extension and the passes really run (coverage).
 */
abstract class KernelTestCase extends TestCase
{
    protected ?TestKernel $kernel = null;

    public static function setUpBeforeClass(): void
    {
        (new Filesystem())->remove(sys_get_temp_dir() . '/nowo-poll-kit-kernel');
    }

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, bool> $features
     * @param 'ddd'|'standard' $host
     */
    protected function boot(array $config = [], array $features = [], string $host = 'standard', bool $schema = true): ContainerInterface
    {
        $this->kernel?->shutdown();
        $this->kernel = new TestKernel($config, $features, $host);
        $this->kernel->boot();
        if ($schema) {
            $manager = $this->container()->get($host === 'ddd' ? 'doctrine.orm.polls_entity_manager' : 'doctrine.orm.entity_manager');
            self::assertInstanceOf(EntityManagerInterface::class, $manager);
            $tool    = new SchemaTool($manager);
            $classes = $manager->getMetadataFactory()->getAllMetadata();
            $tool->dropSchema($classes);
            $tool->createSchema($classes);
        }

        return $this->container();
    }

    /**
     * The test container of the booted kernel.
     */
    protected function container(): ContainerInterface
    {
        self::assertNotNull($this->kernel);
        $container = $this->kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);

        return $container;
    }

    protected function connection(): Connection
    {
        $connection = $this->container()->get('nowo_poll_kit.connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    protected function operations(): PollOperations
    {
        $operations = $this->container()->get(PollOperations::class);
        self::assertInstanceOf(PollOperations::class, $operations);

        return $operations;
    }

    protected function queries(): PollQueries
    {
        $queries = $this->container()->get(PollQueries::class);
        self::assertInstanceOf(PollQueries::class, $queries);

        return $queries;
    }
}
