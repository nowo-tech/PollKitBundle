<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The four PollKit tables (nowo_poll, nowo_poll_option, nowo_poll_ballot, nowo_poll_choice), generated with
 * doctrine:migrations:diff from the bundle's mapping on MySQL 9.7: binary identifier columns (utf8mb4_0900_bin) and the
 * four ON DELETE CASCADE foreign keys of docs/INSTALLATION.md.
 */
final class Version20261213230857 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'PollKit tables (polls, options, ballots, choices)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE nowo_poll (
                subject_kind VARCHAR(64) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
                subject_id VARCHAR(191) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
                question VARCHAR(300) NOT NULL,
                description LONGTEXT NOT NULL,
                status VARCHAR(16) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
                mode VARCHAR(16) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
                min_choices INT NOT NULL,
                max_choices INT NOT NULL,
                option_kind VARCHAR(16) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
                timezone VARCHAR(64) CHARACTER SET utf8mb4 DEFAULT NULL COLLATE `utf8mb4_0900_bin`,
                results_visibility VARCHAR(16) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
                voter_visibility VARCHAR(16) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
                opens_at DATETIME DEFAULT NULL,
                closes_at DATETIME DEFAULT NULL,
                closed_at DATETIME DEFAULT NULL,
                created_by VARCHAR(191) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                version INT NOT NULL,
                id VARCHAR(36) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
                INDEX nowo_idx_poll_subject (subject_kind, subject_id, id),
                INDEX nowo_idx_poll_due (status, closes_at),
                INDEX nowo_idx_poll_creator (created_by, id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE nowo_poll_ballot (
                poll_id VARCHAR(36) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
                voter_id VARCHAR(191) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
                revision INT NOT NULL,
                cast_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                id VARCHAR(36) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
                INDEX nowo_idx_poll_ballot_voter (voter_id),
                UNIQUE INDEX nowo_uniq_poll_ballot_voter (poll_id, voter_id),
                INDEX IDX_591E7E9E3C947C0F (poll_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE nowo_poll_choice (
                poll_id VARCHAR(36) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
                ballot_id VARCHAR(36) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
                option_id VARCHAR(36) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
                INDEX nowo_idx_poll_choice_option (poll_id, option_id),
                INDEX IDX_4D29CDB1DDC23F6C (ballot_id),
                PRIMARY KEY (ballot_id, option_id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE nowo_poll_option (
                poll_id VARCHAR(36) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
                position INT NOT NULL,
                label VARCHAR(200) DEFAULT NULL,
                day VARCHAR(10) CHARACTER SET utf8mb4 DEFAULT NULL COLLATE `utf8mb4_0900_bin`,
                starts_at DATETIME DEFAULT NULL,
                ends_at DATETIME DEFAULT NULL,
                id VARCHAR(36) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
                UNIQUE INDEX nowo_uniq_poll_option_poll_id (poll_id, id),
                UNIQUE INDEX nowo_uniq_poll_option_position (poll_id, position),
                INDEX IDX_D60497933C947C0F (poll_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                nowo_poll_ballot
            ADD
                CONSTRAINT nowo_fk_ballot_poll FOREIGN KEY (poll_id) REFERENCES nowo_poll (id) ON DELETE CASCADE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                nowo_poll_choice
            ADD
                CONSTRAINT nowo_fk_choice_ballot FOREIGN KEY (ballot_id) REFERENCES nowo_poll_ballot (id) ON DELETE CASCADE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                nowo_poll_choice
            ADD
                CONSTRAINT nowo_fk_choice_option FOREIGN KEY (poll_id, option_id) REFERENCES nowo_poll_option (poll_id, id) ON DELETE CASCADE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                nowo_poll_option
            ADD
                CONSTRAINT nowo_fk_option_poll FOREIGN KEY (poll_id) REFERENCES nowo_poll (id) ON DELETE CASCADE
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE nowo_poll_ballot DROP FOREIGN KEY nowo_fk_ballot_poll');
        $this->addSql('ALTER TABLE nowo_poll_choice DROP FOREIGN KEY nowo_fk_choice_ballot');
        $this->addSql('ALTER TABLE nowo_poll_choice DROP FOREIGN KEY nowo_fk_choice_option');
        $this->addSql('ALTER TABLE nowo_poll_option DROP FOREIGN KEY nowo_fk_option_poll');
        $this->addSql('DROP TABLE nowo_poll');
        $this->addSql('DROP TABLE nowo_poll_ballot');
        $this->addSql('DROP TABLE nowo_poll_choice');
        $this->addSql('DROP TABLE nowo_poll_option');
    }
}
