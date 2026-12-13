<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Nowo\PollKitBundle\Infrastructure\Dbal\TableNames;

use function str_starts_with;

/**
 * Completes the read-only mapping of the bundle tables (contract section 7, Q-PK-2), so schema tools and a host's
 * `doctrine:migrations:diff` produce exactly the tables the DBAL store expects:
 *
 * - `loadClassMetadata`: the table, index and unique-constraint names get the configured prefix (REQ-ORM-002); on
 *   MySQL / MariaDB the identifier columns (ids, subject kind and id, voter and creator) are binary NO PAD
 *   (`utf8mb4_0900_bin` / `utf8mb4_nopad_bin`), so `Bob` never matches `bob ` (REQ-SEC-006). PostgreSQL and SQLite
 *   compare exactly by default.
 * - `postGenerateSchema`: the foreign keys, all `ON DELETE CASCADE`: option → poll, ballot → poll, choice → ballot and
 *   the composite choice `(poll_id, option_id)` → option `(poll_id, id)`, which makes a choice for another poll's
 *   option impossible even through a bug. Added with the table API Doctrine ORM itself uses for foreign keys
 *   (works on DBAL 3 and 4).
 */
final readonly class SchemaListener
{
    /** Namespace of the bundle's entities. */
    private const ENTITY_NAMESPACE = 'Nowo\\PollKitBundle\\Infrastructure\\Doctrine\\Entity\\';

    /** Exact-key columns (by field name). */
    private const EXACT_FIELDS = ['id', 'subjectKind', 'subjectId', 'createdBy', 'pollId', 'voterId', 'ballotId', 'optionId', 'status', 'mode', 'optionKind', 'resultsVisibility', 'voterVisibility', 'day', 'timezone'];

    /**
     * Builds the listener.
     */
    public function __construct(private TableNames $tables = new TableNames())
    {
    }

    /**
     * Applies the prefix and the collations to the bundle's entities.
     */
    public function loadClassMetadata(LoadClassMetadataEventArgs $args): void
    {
        $metadata = $args->getClassMetadata();
        if (!str_starts_with($metadata->getName(), self::ENTITY_NAMESPACE)) {
            return;
        }
        $this->prefix($metadata);

        $platform = $args->getObjectManager()->getConnection()->getDatabasePlatform();
        if (!$platform instanceof AbstractMySQLPlatform) {
            return;
        }
        $collation = $platform instanceof MariaDBPlatform ? 'utf8mb4_nopad_bin' : 'utf8mb4_0900_bin';
        foreach (self::EXACT_FIELDS as $field) {
            if (isset($metadata->fieldMappings[$field])) {
                $metadata->fieldMappings[$field]->options = ['charset' => 'utf8mb4', 'collation' => $collation] + ($metadata->fieldMappings[$field]->options ?? []);
            }
        }
    }

    /**
     * Adds the foreign keys once the four tables are in the generated schema.
     */
    public function postGenerateSchema(GenerateSchemaEventArgs $args): void
    {
        $schema = $args->getSchema();
        foreach ([$this->tables->poll(), $this->tables->option(), $this->tables->ballot(), $this->tables->choice()] as $table) {
            if (!$schema->hasTable($table)) {
                return;
            }
        }
        $cascade = ['onDelete' => 'CASCADE'];
        $this->foreignKey($schema, $this->tables->option(), $this->tables->poll(), ['poll_id'], ['id'], $cascade, 'fk_option_poll');
        $this->foreignKey($schema, $this->tables->ballot(), $this->tables->poll(), ['poll_id'], ['id'], $cascade, 'fk_ballot_poll');
        $this->foreignKey($schema, $this->tables->choice(), $this->tables->ballot(), ['ballot_id'], ['id'], $cascade, 'fk_choice_ballot');
        $this->foreignKey($schema, $this->tables->choice(), $this->tables->option(), ['poll_id', 'option_id'], ['poll_id', 'id'], $cascade, 'fk_choice_option');
    }

    /**
     * Adds one foreign key, named with the prefix.
     *
     * @param non-empty-list<string> $local
     * @param non-empty-list<string> $foreign
     * @param array<string, string> $options
     */
    private function foreignKey(Schema $schema, string $table, string $target, array $local, array $foreign, array $options, string $name): void
    {
        $definition = $schema->getTable($table);
        // The same call Doctrine ORM's SchemaTool makes for association foreign keys (deprecated in DBAL 4.5 in favour
        // of the editor API, which DBAL 3 and 4.0–4.4 lack).
        $definition->addForeignKeyConstraint($target, $local, $foreign, $options, $this->tables->prefix . $name);
    }

    /**
     * Prefixes the table, index and unique-constraint names.
     *
     * @param ClassMetadata<object> $metadata
     */
    private function prefix(ClassMetadata $metadata): void
    {
        $table         = $metadata->table;
        $table['name'] = $this->tables->prefix . $metadata->getTableName();
        foreach (['indexes', 'uniqueConstraints'] as $kind) {
            $renamed = [];
            foreach ($table[$kind] ?? [] as $name => $definition) {
                $renamed[$this->tables->prefix . $name] = $definition;
            }
            if ($renamed !== []) {
                $table[$kind] = $renamed;
            }
        }
        $metadata->table = $table;
    }
}
