<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Integration\Dbal;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQL84Platform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Doctrine\Persistence\Mapping\RuntimeReflectionService;
use Doctrine\Persistence\ObjectManager;
use InvalidArgumentException;
use Nowo\PollKitBundle\Infrastructure\Dbal\ConnectionOnlyRegistry;
use Nowo\PollKitBundle\Infrastructure\Dbal\DbalSql;
use Nowo\PollKitBundle\Infrastructure\Dbal\TableNames;
use Nowo\PollKitBundle\Infrastructure\Doctrine\Entity\Poll;
use Nowo\PollKitBundle\Infrastructure\Doctrine\Entity\PollBallot;
use Nowo\PollKitBundle\Infrastructure\Doctrine\Entity\PollChoice;
use Nowo\PollKitBundle\Infrastructure\Doctrine\Entity\PollOption;
use Nowo\PollKitBundle\Infrastructure\Doctrine\SchemaListener;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

use function array_keys;
use function dirname;

/**
 * Platform branches checked without a server (the real behaviour is in the Database suite): insert-or-ignore and
 * lock SQL, the schema listener, the connection-only registry, the read-only entities.
 */
final class PlatformBranchesTest extends TestCase
{
    /**
     * A connection whose platform is the given one and whose statements are recorded.
     *
     * @param list<array{string, list<mixed>, list<mixed>}> $statements
     */
    private function connection(AbstractPlatform $platform, array &$statements = []): Connection
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn($platform);
        $connection->method('executeStatement')->willReturnCallback(static function (string $sql, array $params = [], array $types = []) use (&$statements): int {
            $statements[] = [$sql, $params, $types];

            return 1;
        });

        return $connection;
    }

    #[Test]
    public function insertIgnoreUsesThePlatformSyntax(): void
    {
        $statements = [];
        DbalSql::insertIgnore($this->connection(new MySQL84Platform(), $statements), 'nowo_poll_ballot', ['id' => 'a', 'poll_id' => 'b', 'revision' => 0], ['poll_id', 'voter_id']);
        DbalSql::insertIgnore($this->connection(new MariaDBPlatform(), $statements), 'nowo_poll_ballot', ['id' => 'a'], ['poll_id', 'voter_id']);
        DbalSql::insertIgnore($this->connection(new PostgreSQLPlatform(), $statements), 'nowo_poll_ballot', ['id' => 'a'], ['poll_id', 'voter_id']);
        DbalSql::insertIgnore($this->connection(new SQLitePlatform(), $statements), 'nowo_poll_ballot', ['id' => 'a'], ['poll_id', 'voter_id']);

        self::assertSame([
            ['INSERT INTO nowo_poll_ballot (id, poll_id, revision) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE poll_id = poll_id', ['a', 'b', 0], [ParameterType::STRING, ParameterType::STRING, ParameterType::INTEGER]],
            ['INSERT INTO nowo_poll_ballot (id) VALUES (?) ON DUPLICATE KEY UPDATE poll_id = poll_id', ['a'], [ParameterType::STRING]],
            ['INSERT INTO nowo_poll_ballot (id) VALUES (?) ON CONFLICT (poll_id, voter_id) DO NOTHING', ['a'], [ParameterType::STRING]],
            ['INSERT INTO nowo_poll_ballot (id) VALUES (?) ON CONFLICT (poll_id, voter_id) DO NOTHING', ['a'], [ParameterType::STRING]],
        ], $statements);
    }

    #[Test]
    public function lockClausesFollowThePlatform(): void
    {
        self::assertSame('', DbalSql::lock($this->connection(new SQLitePlatform()), true));
        self::assertSame('', DbalSql::lock($this->connection(new SQLitePlatform()), false));
        self::assertSame(' FOR UPDATE', DbalSql::lock($this->connection(new MySQL84Platform()), true));
        self::assertSame(' FOR UPDATE', DbalSql::lock($this->connection(new MariaDBPlatform()), true));
        self::assertSame(' LOCK IN SHARE MODE', DbalSql::lock($this->connection(new MariaDBPlatform()), false));
        self::assertSame(' FOR SHARE', DbalSql::lock($this->connection(new MySQL84Platform()), false));
        self::assertSame(' FOR SHARE', DbalSql::lock($this->connection(new PostgreSQLPlatform()), false));
        self::assertSame(' FOR UPDATE', DbalSql::lock($this->connection(new PostgreSQLPlatform()), true));
    }

    /**
     * The attribute metadata of an entity, before any listener.
     *
     * @param class-string $class
     *
     * @return ClassMetadata<object>
     */
    private function metadata(string $class): ClassMetadata
    {
        $metadata = new ClassMetadata($class);
        $metadata->initializeReflection(new RuntimeReflectionService());
        (new AttributeDriver([dirname(__DIR__, 3) . '/src/Infrastructure/Doctrine/Entity']))->loadMetadataForClass($class, $metadata);

        return $metadata;
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    private function load(ClassMetadata $metadata, AbstractPlatform $platform, string $prefix = 'nowo_'): void
    {
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($this->connection($platform));
        (new SchemaListener(new TableNames($prefix)))->loadClassMetadata(new LoadClassMetadataEventArgs($metadata, $manager));
    }

    #[Test]
    public function mariadbAndMysqlGetBinaryNoPadIdentifiers(): void
    {
        $ballot = $this->metadata(PollBallot::class);
        $this->load($ballot, new MariaDBPlatform(), 'acme_');
        self::assertSame('acme_poll_ballot', $ballot->getTableName());
        self::assertSame(['acme_idx_poll_ballot_voter'], array_keys($ballot->table['indexes'] ?? []));
        self::assertSame(['acme_uniq_poll_ballot_voter'], array_keys($ballot->table['uniqueConstraints'] ?? []));
        self::assertSame(['charset' => 'utf8mb4', 'collation' => 'utf8mb4_nopad_bin'], $ballot->fieldMappings['voterId']->options);
        self::assertNull($ballot->fieldMappings['revision']->options, 'not an identifier');

        $poll = $this->metadata(Poll::class);
        $this->load($poll, new MySQL84Platform());
        self::assertSame('nowo_poll', $poll->getTableName());
        self::assertSame(['charset' => 'utf8mb4', 'collation' => 'utf8mb4_0900_bin'], $poll->fieldMappings['subjectId']->options);
        self::assertSame(['charset' => 'utf8mb4', 'collation' => 'utf8mb4_0900_bin'], $poll->fieldMappings['createdBy']->options);
        self::assertNull($poll->fieldMappings['question']->options);
    }

    #[Test]
    public function postgresqlStaysUntouchedAndOtherEntitiesAreLeftAlone(): void
    {
        $ballot = $this->metadata(PollBallot::class);
        $this->load($ballot, new PostgreSQLPlatform(), '');
        self::assertSame('poll_ballot', $ballot->getTableName());
        self::assertNull($ballot->fieldMappings['voterId']->options);

        $other = new ClassMetadata(stdClass::class);
        $other->setPrimaryTable(['name' => 'host_table']);
        $this->load($other, new MariaDBPlatform());
        self::assertSame('host_table', $other->getTableName());
    }

    private function schema(bool $withChoice = true): Schema
    {
        $schema = new Schema();
        $tables = ['nowo_poll' => ['id'], 'nowo_poll_option' => ['id', 'poll_id'], 'nowo_poll_ballot' => ['id', 'poll_id'], 'nowo_poll_choice' => ['ballot_id', 'option_id', 'poll_id']];
        foreach ($tables as $name => $columns) {
            if ($name === 'nowo_poll_choice' && !$withChoice) {
                continue;
            }
            $table = $schema->createTable($name);
            foreach ($columns as $column) {
                $table->addColumn($column, 'string', ['length' => 36]);
            }
            $table->setPrimaryKey($name === 'nowo_poll_choice' ? ['ballot_id', 'option_id'] : ['id']);
        }
        $schema->getTable('nowo_poll_option')->addUniqueIndex(['poll_id', 'id']);

        return $schema;
    }

    #[Test]
    public function postGenerateSchemaAddsTheFourCascadingForeignKeys(): void
    {
        $schema = $this->schema();
        (new SchemaListener())->postGenerateSchema(new GenerateSchemaEventArgs($this->createStub(EntityManagerInterface::class), $schema));

        $found = [];
        foreach (['nowo_poll_option', 'nowo_poll_ballot', 'nowo_poll_choice'] as $table) {
            foreach ($schema->getTable($table)->getForeignKeys() as $fk) {
                $found[$fk->getName()] = [$table, $fk->getForeignTableName(), $fk->getLocalColumns(), $fk->getForeignColumns(), $fk->getOption('onDelete')];
            }
        }
        self::assertEqualsCanonicalizing([
            'nowo_fk_option_poll'   => ['nowo_poll_option', 'nowo_poll', ['poll_id'], ['id'], 'CASCADE'],
            'nowo_fk_ballot_poll'   => ['nowo_poll_ballot', 'nowo_poll', ['poll_id'], ['id'], 'CASCADE'],
            'nowo_fk_choice_ballot' => ['nowo_poll_choice', 'nowo_poll_ballot', ['ballot_id'], ['id'], 'CASCADE'],
            'nowo_fk_choice_option' => ['nowo_poll_choice', 'nowo_poll_option', ['poll_id', 'option_id'], ['poll_id', 'id'], 'CASCADE'],
        ], $found);
    }

    #[Test]
    public function postGenerateSchemaReturnsEarlyWhenATableIsMissing(): void
    {
        $schema = $this->schema(false);
        (new SchemaListener())->postGenerateSchema(new GenerateSchemaEventArgs($this->createStub(EntityManagerInterface::class), $schema));

        self::assertCount(0, $schema->getTable('nowo_poll_option')->getForeignKeys());
    }

    #[Test]
    public function theWriteUnitRegistryHoldsOnlyTheConnection(): void
    {
        $connection = $this->createStub(Connection::class);
        $registry   = new ConnectionOnlyRegistry($connection);

        self::assertSame('nowo_poll_kit', $registry->getDefaultConnectionName());
        self::assertSame($connection, $registry->getConnection());
        self::assertSame($connection, $registry->getConnection('other'));
        self::assertSame(['nowo_poll_kit' => $connection], $registry->getConnections());
        self::assertSame(['nowo_poll_kit' => 'nowo_poll_kit'], $registry->getConnectionNames());
        self::assertSame('nowo_poll_kit', $registry->getDefaultManagerName());
        self::assertSame([], $registry->getManagers());
        self::assertSame([], $registry->getManagerNames());
        self::assertNull($registry->getManagerForClass(Poll::class));
        foreach ([
            static fn (): ObjectManager => $registry->getManager(),
            static fn (): ObjectManager => $registry->resetManager(),
            static fn (): object => $registry->getRepository(Poll::class),
        ] as $call) {
            try {
                $call();
                self::fail('a manager was returned');
            } catch (InvalidArgumentException $e) {
                self::assertSame('The poll kit write unit has no entity manager.', $e->getMessage());
            }
        }
    }

    #[Test]
    public function theEntitiesAreReadOnlyMappingsOfTheRows(): void
    {
        $at     = new DateTimeImmutable('2026-12-13 10:00:00');
        $poll   = new Poll('p', 'quedamos.plan', 'plan-1', 'Q?', '', 'open', 'single', 1, 1, 'text', null, 'always', 'hidden', null, $at, null, 'owner', $at, $at, 3);
        $option = new PollOption('o', 'p', 0, 'Pizza', null, null, null);
        $ballot = new PollBallot('b', 'p', 'alice', 1, $at, $at);
        $choice = new PollChoice('b', 'o', 'p');

        self::assertSame(['p', 'Q?', 3, $at], [$poll->id, $poll->question, $poll->version, $poll->closesAt]);
        self::assertSame(['o', 'Pizza', 0], [$option->id, $option->label, $option->position]);
        self::assertSame(['b', 'alice', 1], [$ballot->id, $ballot->voterId, $ballot->revision]);
        self::assertSame(['b', 'o', 'p'], [$choice->ballotId, $choice->optionId, $choice->pollId]);
    }
}
