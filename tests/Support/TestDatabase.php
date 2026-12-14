<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Support;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\Configuration as DbalConfiguration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Mapping\Driver\SimplifiedXmlDriver;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\ORM\Tools\ToolEvents;
use Nowo\PollKitBundle\Infrastructure\Dbal\AfterCommit\AfterCommitMiddleware;
use Nowo\PollKitBundle\Infrastructure\Dbal\AfterCommit\AfterCommitQueue;
use Nowo\PollKitBundle\Infrastructure\Dbal\TableNames;
use Nowo\PollKitBundle\Infrastructure\Doctrine\SchemaListener;

use function dirname;
use function getenv;
use function interface_exists;
use function is_array;
use function is_dir;
use function is_numeric;
use function is_string;
use function mkdir;
use function preg_replace;
use function sprintf;
use function sys_get_temp_dir;

use const PHP_VERSION_ID;

/**
 * The test database: `NOWO_TEST_DATABASE_URL` (CI matrix: MySQL 8.4 / 9.7, MariaDB 11.4, PostgreSQL 17) or a SQLite file.
 * Builds connections (optionally with the statement log), an entity manager with the bundle's mapping (XML or
 * attributes) and the schema listener, .
 */
final class TestDatabase
{
    /** Entity namespace. */
    public const ENTITIES = 'Nowo\PollKitBundle\Infrastructure\Doctrine\Entity';

    /**
     * The database URL.
     */
    public static function url(): string
    {
        $url = getenv('NOWO_TEST_DATABASE_URL');
        if (is_string($url) && $url !== '') {
            return $url;
        }
        $dir = sys_get_temp_dir() . '/nowo-poll-kit-tests';
        if (!is_dir($dir)) {
            mkdir($dir, 0o777, true);
        }

        return 'sqlite:///' . $dir . '/test.sqlite';
    }

    /**
     * Whether the database is a real server (not SQLite).
     */
    public static function isServer(): bool
    {
        $url = getenv('NOWO_TEST_DATABASE_URL');

        return is_string($url) && $url !== '';
    }

    /**
     * A new connection, optionally logging its statements and going through the bundle's after-commit middleware (as
     * DoctrineBundle wires it).
     */
    public static function connection(?QueryLog $log = null, ?AfterCommitQueue $afterCommit = null): Connection
    {
        $params      = (new DsnParser(['mysql' => 'pdo_mysql', 'pgsql' => 'pdo_pgsql', 'sqlite' => 'pdo_sqlite']))->parse(self::url());
        $config      = new DbalConfiguration();
        $middlewares = [];
        if ($log instanceof QueryLog) {
            $middlewares[] = new QueryLogMiddleware($log);
        }
        if ($afterCommit instanceof AfterCommitQueue) {
            $middlewares[] = new AfterCommitMiddleware($afterCommit);
        }
        $config->setMiddlewares($middlewares);
        $connection = DriverManager::getConnection($params, $config);
        // DBAL 3 (the "DBAL 3" CI job): nested levels as savepoints, as the bundle requires inside a host transaction.
        // DBAL 4 always nests with savepoints (its switch is deprecated there).
        if (interface_exists('Doctrine\\DBAL\\VersionAwarePlatformDriver')) {
            $connection->setNestTransactionsWithSavepoints(true);
        }

        return $connection;
    }

    /**
     * An entity manager on the connection with the bundle's mapping.
     */
    public static function entityManager(Connection $connection, string $mapping = 'xml', string $prefix = 'nowo_'): EntityManager
    {
        $config = new Configuration();
        $config->setMetadataDriverImpl($mapping === 'xml'
            ? new SimplifiedXmlDriver([dirname(__DIR__, 2) . '/src/Resources/config/doctrine' => self::ENTITIES])
            : new AttributeDriver([dirname(__DIR__, 2) . '/src/Infrastructure/Doctrine/Entity']));
        $config->setProxyDir(sys_get_temp_dir() . '/nowo-poll-kit-proxies');
        $config->setProxyNamespace('NowoPollKitProxies');
        $config->setAutoGenerateProxyClasses(true);
        if (PHP_VERSION_ID >= 80400) {
            $config->enableNativeLazyObjects(true);
        }
        $events = new EventManager();
        $events->addEventListener([Events::loadClassMetadata, ToolEvents::postGenerateSchema], new SchemaListener(new TableNames($prefix)));

        return new EntityManager($connection, $config, $events);
    }

    /**
     * Drops and creates the bundle's tables of the entity manager.
     */
    public static function reset(EntityManager $entityManager): void
    {
        $tool    = new SchemaTool($entityManager);
        $classes = $entityManager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($classes);
        $tool->createSchema($classes);
    }

    /**
     * A fresh database: connection, entity manager, empty bundle tables.
     *
     * @return array{0: Connection, 1: EntityManager}
     */
    public static function fresh(string $mapping = 'xml', string $prefix = 'nowo_', ?QueryLog $log = null, ?AfterCommitQueue $afterCommit = null): array
    {
        $connection = self::connection($log, $afterCommit);
        $manager    = self::entityManager($connection, $mapping, $prefix);
        self::reset($manager);

        return [$connection, $manager];
    }

    /**
     * The platform family: `mysql`, `mariadb`, `postgresql` or `sqlite`.
     */
    public static function family(Connection $connection): string
    {
        $platform = $connection->getDatabasePlatform();

        return match (true) {
            $platform instanceof MariaDBPlatform       => 'mariadb',
            $platform instanceof AbstractMySQLPlatform => 'mysql',
            $platform instanceof PostgreSQLPlatform    => 'postgresql',
            default                                    => 'sqlite',
        };
    }

    /**
     * A numeric column value as an integer.
     */
    public static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : -1;
    }

    /**
     * Makes a connection give up a lock wait after about one second.
     */
    public static function shortLockWait(Connection $connection): void
    {
        $connection->executeStatement(self::family($connection) === 'postgresql' ? "SET lock_timeout = '1000ms'" : 'SET SESSION innodb_lock_wait_timeout = 1');
    }

    /**
     * Gives columns a case-insensitive (folding) collation, as a host DDL that ignored the reference DDL might:
     * `utf8mb4_general_ci` on MySQL / MariaDB (`ALTER … MODIFY`), `NOCASE` on SQLite (the table is rebuilt from its
     * own `CREATE` statement). PostgreSQL compares bytes whatever the DDL: returns false (nothing to fold).
     *
     * @param list<string> $columns
     */
    public static function fold(Connection $connection, string $table, array $columns): bool
    {
        $family = self::family($connection);
        if ($family === 'postgresql') {
            return false;
        }
        if ($family !== 'sqlite') {
            foreach ($columns as $column) {
                $row  = $connection->fetchAssociative('SELECT COLUMN_TYPE, IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]);
                $type = is_array($row) && is_string($row['COLUMN_TYPE']) ? $row['COLUMN_TYPE'] : 'varchar(191)';
                $connection->executeStatement(sprintf('ALTER TABLE %s MODIFY %s %s CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci %s', $table, $column, $type, is_array($row) && $row['IS_NULLABLE'] === 'YES' ? 'NULL' : 'NOT NULL'));
            }

            return true;
        }
        $create  = $connection->fetchOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?", [$table]);
        $indexes = $connection->fetchFirstColumn("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = ? AND sql IS NOT NULL", [$table]);
        $create  = is_string($create) ? $create : '';
        foreach ($columns as $column) {
            $create = (string) preg_replace('/("?' . $column . '"?\s+[A-Za-z]+(?:\(\d+\))?)/', '$1 COLLATE NOCASE', $create, 1);
        }
        $connection->executeStatement('PRAGMA foreign_keys = OFF');
        $connection->executeStatement('DROP TABLE ' . $table);
        $connection->executeStatement($create);
        foreach ($indexes as $index) {
            $connection->executeStatement(is_string($index) ? $index : '');
        }
        $connection->executeStatement('PRAGMA foreign_keys = ON');

        return true;
    }
}
