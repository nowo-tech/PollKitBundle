<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;

use function array_fill;
use function array_keys;
use function array_values;
use function count;
use function implode;
use function is_int;
use function sprintf;

/**
 * Platform-specific SQL the query builder does not cover (contract section 9.2): the insert-or-ignore of a ballot
 * and the row-lock clauses.
 */
final class DbalSql
{
    /**
     * Inserts a row unless the unique key already holds one: `ON DUPLICATE KEY UPDATE <col> = <col>` (MySQL /
     * MariaDB; never `INSERT IGNORE`, which would also swallow other errors), `ON CONFLICT (…) DO NOTHING`
     * (PostgreSQL, SQLite). No error is raised, so a PostgreSQL transaction is never aborted.
     *
     * @param array<string, int|string> $row
     * @param list<string> $conflict the unique key's columns
     */
    public static function insertIgnore(Connection $connection, string $table, array $row, array $conflict): void
    {
        $columns = implode(', ', array_keys($row));
        $holders = implode(', ', array_fill(0, count($row), '?'));
        $suffix  = $connection->getDatabasePlatform() instanceof AbstractMySQLPlatform ? sprintf('ON DUPLICATE KEY UPDATE %1$s = %1$s', $conflict[0]) : sprintf('ON CONFLICT (%s) DO NOTHING', implode(', ', $conflict));
        $types   = [];
        foreach ($row as $value) {
            $types[] = is_int($value) ? ParameterType::INTEGER : ParameterType::STRING;
        }
        $connection->executeStatement(sprintf('INSERT INTO %s (%s) VALUES (%s) %s', $table, $columns, $holders, $suffix), array_values($row), $types);
    }

    /**
     * The row-lock suffix of a `SELECT`: `FOR UPDATE`, or a shared lock (`FOR SHARE`; `LOCK IN SHARE MODE` on
     * MariaDB); nothing on SQLite (its write transaction locks the whole database).
     */
    public static function lock(Connection $connection, bool $exclusive): string
    {
        $platform = $connection->getDatabasePlatform();

        return match (true) {
            $platform instanceof SQLitePlatform  => '',
            $exclusive                           => ' FOR UPDATE',
            $platform instanceof MariaDBPlatform => ' LOCK IN SHARE MODE',
            default                              => ' FOR SHARE',
        };
    }
}
