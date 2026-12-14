# Installation

## Table of contents

- [Require the package](#require-the-package)
- [Twig Extra](#twig-extra)
- [Register the bundle](#register-the-bundle)
- [Flex recipe](#flex-recipe)
- [Supported databases](#supported-databases)
- [Create the tables](#create-the-tables)
  - [Table prefix](#table-prefix)
  - [Columns](#columns)
  - [Foreign keys](#foreign-keys)
- [Reference DDL](#reference-ddl)
  - [MySQL 8.4 / 9.x](#mysql-84--9x)
  - [MariaDB 11.4](#mariadb-114)
  - [PostgreSQL](#postgresql)
  - [SQLite](#sqlite)
- [Optional packages](#optional-packages)
- [Routes of the pages](#routes-of-the-pages)
- [First poll](#first-poll)

## Require the package

```bash
composer require nowo-tech/poll-kit-bundle   # also installs twig/extra-bundle and twig/string-extra (the cards' Twig)
# optional
composer require symfony/security-bundle                 # POLL_* voter, role checker, user identifier as actor
composer require symfony/ux-twig-component               # <twig:NowoPollKit:Poll> / <twig:NowoPollKit:SubjectPolls>
composer require nowo-tech/ui-kit-bundle nowo-tech/form-kit-bundle symfony/form symfony/validator symfony/security-csrf
                                                         # the pages and the vote form (ui.enabled)
composer require nowo-tech/audit-kit-bundle              # audit bridge
composer require nowo-tech/relative-time-bundle          # "closes in 2 days" next to the absolute date
```

## Twig Extra

The bundle ships Twig templates (the poll cards, the components and the opt-in pages), so it requires
`twig/extra-bundle` and `twig/string-extra` (REQ-TWIG-004). A host that renders `@NowoPollKitBundle/...` templates
needs the same stack and `Twig\Extra\TwigExtraBundle\TwigExtraBundle` in `config/bundles.php` (Flex does both).
`make check-twig-extra`, part of `make release-check`, checks the package and every Twig demo.

## Register the bundle

Flex does it for you. Without Flex, add the bundle to `config/bundles.php`:

```php
return [
    // ...
    Doctrine\Bundle\DoctrineBundle\DoctrineBundle::class => ['all' => true],
    Nowo\PollKitBundle\NowoPollKitBundle::class          => ['all' => true],
];
```

When DoctrineBundle is registered, the bundle prepends a read-only mapping of its four tables (mapping name
`NowoPollKitBundle`, XML by default, `doctrine.mapping: attribute` for the attribute twins) to the entity manager named
in `doctrine.entity_manager` (the default one when unset), so your schema tool and your migrations see the tables. A
DDD host that copies the DDL below into its own migrations sets `doctrine.register_mapping: false`.

## Flex recipe

The recipe (`.symfony/recipe/nowo-tech/poll-kit-bundle/0.1/`) registers `Nowo\PollKitBundle\NowoPollKitBundle` for
all environments, copies `config/packages/nowo_poll_kit.yaml` (the defaults, commented) and
`config/routes/nowo_poll_kit.yaml` (imports the pages' attribute routes; every page path answers 404 while `ui.enabled` is false) and prints
the next steps: create the tables, write an access checker, turn the pages on. Without Flex, create the files
yourself; every key is optional ([CONFIGURATION.md](CONFIGURATION.md)).

## Supported databases

| Database | Notes |
| --- | --- |
| MySQL 8.4 / 9.x | Identifier columns get `utf8mb4_0900_bin` (binary, NO PAD) through the mapping listener; votes take `FOR SHARE` |
| MariaDB 11.4 | Identifier columns get `utf8mb4_nopad_bin`; votes take `LOCK IN SHARE MODE` |
| PostgreSQL 16+ | Text compares exactly with the default deterministic collation; keep identifier columns off non-deterministic ICU collations |
| SQLite | Development and tests; no row locks (a write transaction locks the database); `ON CONFLICT` needs SQLite 3.24+ |

The tables live on the DBAL connection named in `connection` (the default connection when unset). Give
`doctrine.entity_manager` the manager of that connection so `doctrine:migrations:diff` sees the tables where the bundle
writes them.

## Create the tables

The bundle ships no migrations. The tables are mapped (read-only entities `Poll`, `PollOption`, `PollBallot`,
`PollChoice` in `Nowo\PollKitBundle\Infrastructure\Doctrine\Entity`), so the usual tools create them:

```bash
# Doctrine Migrations
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate

# or, in development
bin/console doctrine:schema:update --dump-sql
bin/console doctrine:schema:update --force
```

With several entity managers, pass `--em=<name>` (the one in `doctrine.entity_manager`). Check the generated SQL
before running it: on MySQL / MariaDB the identifier columns must carry the binary collation and the four foreign keys
must be there. The bundle refuses to vote on a ballot table that folds case or trailing spaces (a `LogicException`
naming the reference DDL), because such a table would let `bob` and `Bob ` share one ballot.

### Table prefix

`table_prefix` (default `nowo_`, `^[a-z][a-z0-9_]{0,15}$` or empty) is applied to the mapping (tables, indexes,
unique constraints and foreign keys) **and** to every DBAL statement of the bundle, so both always agree:

| Prefix | Polls | Options | Ballots | Choices |
| --- | --- | --- | --- | --- |
| `nowo_` (default) | `nowo_poll` | `nowo_poll_option` | `nowo_poll_ballot` | `nowo_poll_choice` |
| `app_` | `app_poll` | `app_poll_option` | `app_poll_ballot` | `app_poll_choice` |
| `''` | `poll` | `poll_option` | `poll_ballot` | `poll_choice` |

Index and constraint names get the same prefix (`nowo_idx_poll_subject`, `nowo_fk_choice_option`, …). Changing the
prefix of an installed application means renaming the tables in a migration.

### Columns

All instants are stored in UTC as `Y-m-d H:i:s` (whole seconds, no zone in the column). Identifier columns are binary
on MySQL / MariaDB.

`<prefix>poll`:

| Column | Type | Notes |
| --- | --- | --- |
| `id` | string(36), PK | UUID v7 (canonical lower case) |
| `subject_kind`, `subject_id` | string(64), string(191) | The host subject; binary |
| `question` | string(300) | Plain text |
| `description` | text | Plain text, `''` when empty |
| `status` | string(16) | `draft`, `open`, `closed` (stored status; an open poll past `closes_at` is effectively closed) |
| `mode`, `min_choices`, `max_choices` | string(16), integer, integer | `single` (1 / 1) or `multiple` |
| `option_kind` | string(16) | `text`, `date`, `datetime` |
| `timezone` | string(64), nullable | IANA zone; required for `datetime` polls |
| `results_visibility`, `voter_visibility` | string(16) | `always` / `after_vote` / `after_close` / `managers_only`; `public` / `hidden` |
| `opens_at`, `closes_at`, `closed_at` | datetime, nullable | UTC |
| `created_by` | string(191) | Voter id of the creator; binary |
| `created_at`, `updated_at` | datetime | UTC |
| `version` | integer | Bumped by every manager change (If-Match token) |

Indexes: `idx_poll_subject (subject_kind, subject_id, id)` (keyset lists; UUID v7 ids grow with time),
`idx_poll_due (status, closes_at)` (close-due sweep), `idx_poll_creator (created_by, id)` (erasure and access
requests of a creator).

`<prefix>poll_option`: `id` string(36) PK, `poll_id` string(36), `position` integer, `label` string(200) nullable
(text polls), `day` string(10) nullable (`Y-m-d`, date polls), `starts_at` / `ends_at` datetime nullable (date-time
polls). Unique `uniq_poll_option_poll_id (poll_id, id)` (target of the composite foreign key) and
`uniq_poll_option_position (poll_id, position)`.

`<prefix>poll_ballot`: `id` string(36) PK, `poll_id` string(36), `voter_id` string(191) (binary), `revision` integer,
`cast_at` / `updated_at` datetime. Unique `uniq_poll_ballot_voter (poll_id, voter_id)` (one ballot per voter per
poll), index `idx_poll_ballot_voter (voter_id)` (erasure and access requests).

`<prefix>poll_choice`: primary key `(ballot_id, option_id)`, `poll_id` string(36), index
`idx_poll_choice_option (poll_id, option_id)` (tally and voter lists).

### Foreign keys

Added by the schema listener when the four tables are in the generated schema, all `ON DELETE CASCADE`:

| Name | From | To |
| --- | --- | --- |
| `fk_option_poll` | `poll_option (poll_id)` | `poll (id)` |
| `fk_ballot_poll` | `poll_ballot (poll_id)` | `poll (id)` |
| `fk_choice_ballot` | `poll_choice (ballot_id)` | `poll_ballot (id)` |
| `fk_choice_option` | `poll_choice (poll_id, option_id)` | `poll_option (poll_id, id)` |

The composite `fk_choice_option` makes a choice for another poll's option impossible, even through a bug. The bundle
deletes children explicitly before their parents, so it does not depend on the cascades (SQLite enforces foreign
keys only with `PRAGMA foreign_keys = ON`).

## Reference DDL

What the schema tool generates with the default prefix (DBAL 4; DBAL 3 adds `(DC2Type:datetime_immutable)` column
comments, which change nothing). A DDD host copies the block of its platform into its migrations.

### MySQL 8.4 / 9.x

```sql
CREATE TABLE nowo_poll (
    id VARCHAR(36) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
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
    INDEX nowo_idx_poll_subject (subject_kind, subject_id, id),
    INDEX nowo_idx_poll_due (status, closes_at),
    INDEX nowo_idx_poll_creator (created_by, id),
    PRIMARY KEY (id)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;

CREATE TABLE nowo_poll_option (
    id VARCHAR(36) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
    poll_id VARCHAR(36) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
    position INT NOT NULL,
    label VARCHAR(200) DEFAULT NULL,
    day VARCHAR(10) CHARACTER SET utf8mb4 DEFAULT NULL COLLATE `utf8mb4_0900_bin`,
    starts_at DATETIME DEFAULT NULL,
    ends_at DATETIME DEFAULT NULL,
    UNIQUE INDEX nowo_uniq_poll_option_poll_id (poll_id, id),
    UNIQUE INDEX nowo_uniq_poll_option_position (poll_id, position),
    PRIMARY KEY (id)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;

CREATE TABLE nowo_poll_ballot (
    id VARCHAR(36) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
    poll_id VARCHAR(36) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
    voter_id VARCHAR(191) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
    revision INT NOT NULL,
    cast_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX nowo_idx_poll_ballot_voter (voter_id),
    UNIQUE INDEX nowo_uniq_poll_ballot_voter (poll_id, voter_id),
    PRIMARY KEY (id)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;

CREATE TABLE nowo_poll_choice (
    ballot_id VARCHAR(36) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
    option_id VARCHAR(36) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
    poll_id VARCHAR(36) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_bin`,
    INDEX nowo_idx_poll_choice_option (poll_id, option_id),
    PRIMARY KEY (ballot_id, option_id)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;

ALTER TABLE nowo_poll_option ADD CONSTRAINT nowo_fk_option_poll
    FOREIGN KEY (poll_id) REFERENCES nowo_poll (id) ON DELETE CASCADE;
ALTER TABLE nowo_poll_ballot ADD CONSTRAINT nowo_fk_ballot_poll
    FOREIGN KEY (poll_id) REFERENCES nowo_poll (id) ON DELETE CASCADE;
ALTER TABLE nowo_poll_choice ADD CONSTRAINT nowo_fk_choice_ballot
    FOREIGN KEY (ballot_id) REFERENCES nowo_poll_ballot (id) ON DELETE CASCADE;
ALTER TABLE nowo_poll_choice ADD CONSTRAINT nowo_fk_choice_option
    FOREIGN KEY (poll_id, option_id) REFERENCES nowo_poll_option (poll_id, id) ON DELETE CASCADE;
```

The table default charset and collation come from your connection's `default_table_options`; only the identifier
columns must be binary.

### MariaDB 11.4

The MySQL block with `utf8mb4_nopad_bin` instead of `utf8mb4_0900_bin` on every identifier column (the same columns:
`id`, `subject_kind`, `subject_id`, `status`, `mode`, `option_kind`, `timezone`, `results_visibility`,
`voter_visibility`, `created_by`, `poll_id`, `day`, `voter_id`, `ballot_id`, `option_id`) and a table default
collation such as `utf8mb4_unicode_ci`.

### PostgreSQL

```sql
CREATE TABLE nowo_poll (
    id VARCHAR(36) NOT NULL,
    subject_kind VARCHAR(64) NOT NULL,
    subject_id VARCHAR(191) NOT NULL,
    question VARCHAR(300) NOT NULL,
    description TEXT NOT NULL,
    status VARCHAR(16) NOT NULL,
    mode VARCHAR(16) NOT NULL,
    min_choices INT NOT NULL,
    max_choices INT NOT NULL,
    option_kind VARCHAR(16) NOT NULL,
    timezone VARCHAR(64) DEFAULT NULL,
    results_visibility VARCHAR(16) NOT NULL,
    voter_visibility VARCHAR(16) NOT NULL,
    opens_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
    closes_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
    closed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
    created_by VARCHAR(191) NOT NULL,
    created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
    updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
    version INT NOT NULL,
    PRIMARY KEY (id)
);
CREATE INDEX nowo_idx_poll_subject ON nowo_poll (subject_kind, subject_id, id);
CREATE INDEX nowo_idx_poll_due ON nowo_poll (status, closes_at);
CREATE INDEX nowo_idx_poll_creator ON nowo_poll (created_by, id);

CREATE TABLE nowo_poll_option (
    id VARCHAR(36) NOT NULL,
    poll_id VARCHAR(36) NOT NULL,
    position INT NOT NULL,
    label VARCHAR(200) DEFAULT NULL,
    day VARCHAR(10) DEFAULT NULL,
    starts_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
    ends_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
    PRIMARY KEY (id)
);
CREATE UNIQUE INDEX nowo_uniq_poll_option_poll_id ON nowo_poll_option (poll_id, id);
CREATE UNIQUE INDEX nowo_uniq_poll_option_position ON nowo_poll_option (poll_id, position);

CREATE TABLE nowo_poll_ballot (
    id VARCHAR(36) NOT NULL,
    poll_id VARCHAR(36) NOT NULL,
    voter_id VARCHAR(191) NOT NULL,
    revision INT NOT NULL,
    cast_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
    updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
    PRIMARY KEY (id)
);
CREATE INDEX nowo_idx_poll_ballot_voter ON nowo_poll_ballot (voter_id);
CREATE UNIQUE INDEX nowo_uniq_poll_ballot_voter ON nowo_poll_ballot (poll_id, voter_id);

CREATE TABLE nowo_poll_choice (
    ballot_id VARCHAR(36) NOT NULL,
    option_id VARCHAR(36) NOT NULL,
    poll_id VARCHAR(36) NOT NULL,
    PRIMARY KEY (ballot_id, option_id)
);
CREATE INDEX nowo_idx_poll_choice_option ON nowo_poll_choice (poll_id, option_id);

ALTER TABLE nowo_poll_option ADD CONSTRAINT nowo_fk_option_poll
    FOREIGN KEY (poll_id) REFERENCES nowo_poll (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE;
ALTER TABLE nowo_poll_ballot ADD CONSTRAINT nowo_fk_ballot_poll
    FOREIGN KEY (poll_id) REFERENCES nowo_poll (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE;
ALTER TABLE nowo_poll_choice ADD CONSTRAINT nowo_fk_choice_ballot
    FOREIGN KEY (ballot_id) REFERENCES nowo_poll_ballot (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE;
ALTER TABLE nowo_poll_choice ADD CONSTRAINT nowo_fk_choice_option
    FOREIGN KEY (poll_id, option_id) REFERENCES nowo_poll_option (poll_id, id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE;
```

The ballot upsert (`ON CONFLICT (poll_id, voter_id) DO NOTHING`) relies on `nowo_uniq_poll_ballot_voter`.

### SQLite

```sql
CREATE TABLE nowo_poll (
    id VARCHAR(36) NOT NULL, subject_kind VARCHAR(64) NOT NULL, subject_id VARCHAR(191) NOT NULL,
    question VARCHAR(300) NOT NULL, description CLOB NOT NULL, status VARCHAR(16) NOT NULL, mode VARCHAR(16) NOT NULL,
    min_choices INTEGER NOT NULL, max_choices INTEGER NOT NULL, option_kind VARCHAR(16) NOT NULL,
    timezone VARCHAR(64) DEFAULT NULL, results_visibility VARCHAR(16) NOT NULL, voter_visibility VARCHAR(16) NOT NULL,
    opens_at DATETIME DEFAULT NULL, closes_at DATETIME DEFAULT NULL, closed_at DATETIME DEFAULT NULL,
    created_by VARCHAR(191) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
    version INTEGER NOT NULL, PRIMARY KEY (id)
);
CREATE INDEX nowo_idx_poll_subject ON nowo_poll (subject_kind, subject_id, id);
CREATE INDEX nowo_idx_poll_due ON nowo_poll (status, closes_at);
CREATE INDEX nowo_idx_poll_creator ON nowo_poll (created_by, id);

CREATE TABLE nowo_poll_option (
    id VARCHAR(36) NOT NULL, poll_id VARCHAR(36) NOT NULL, position INTEGER NOT NULL, label VARCHAR(200) DEFAULT NULL,
    day VARCHAR(10) DEFAULT NULL, starts_at DATETIME DEFAULT NULL, ends_at DATETIME DEFAULT NULL, PRIMARY KEY (id),
    CONSTRAINT nowo_fk_option_poll FOREIGN KEY (poll_id) REFERENCES nowo_poll (id)
        ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
);
CREATE UNIQUE INDEX nowo_uniq_poll_option_poll_id ON nowo_poll_option (poll_id, id);
CREATE UNIQUE INDEX nowo_uniq_poll_option_position ON nowo_poll_option (poll_id, position);

CREATE TABLE nowo_poll_ballot (
    id VARCHAR(36) NOT NULL, poll_id VARCHAR(36) NOT NULL, voter_id VARCHAR(191) NOT NULL, revision INTEGER NOT NULL,
    cast_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, PRIMARY KEY (id),
    CONSTRAINT nowo_fk_ballot_poll FOREIGN KEY (poll_id) REFERENCES nowo_poll (id)
        ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
);
CREATE INDEX nowo_idx_poll_ballot_voter ON nowo_poll_ballot (voter_id);
CREATE UNIQUE INDEX nowo_uniq_poll_ballot_voter ON nowo_poll_ballot (poll_id, voter_id);

CREATE TABLE nowo_poll_choice (
    ballot_id VARCHAR(36) NOT NULL, option_id VARCHAR(36) NOT NULL, poll_id VARCHAR(36) NOT NULL,
    PRIMARY KEY (ballot_id, option_id),
    CONSTRAINT nowo_fk_choice_ballot FOREIGN KEY (ballot_id) REFERENCES nowo_poll_ballot (id)
        ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE,
    CONSTRAINT nowo_fk_choice_option FOREIGN KEY (poll_id, option_id) REFERENCES nowo_poll_option (poll_id, id)
        ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
);
CREATE INDEX nowo_idx_poll_choice_option ON nowo_poll_choice (poll_id, option_id);
```

## Optional packages

| Package | What it adds | Switch |
| --- | --- | --- |
| `symfony/security-bundle` | `PollKitVoter` (`POLL_*`), `ConfigurablePollAccessChecker` with the role hierarchy, the user identifier as actor | always on when installed; required by `ui.enabled` unless `security.allow_unauthenticated` |
| `symfony/twig-bundle`, `symfony/form`, `nowo-tech/ui-kit-bundle` ^2.74.1, `nowo-tech/form-kit-bundle` ^2.25.1 | `nowo_poll_kit_poll()`, `nowo_poll_kit_subject_polls()`, `nowo_poll_kit_permission()` | registered when all four are installed |
| the same + `symfony/validator`, `symfony/security-csrf` | List, create, show and edit pages, the vote form and the POST actions | `ui.enabled: true` + the routes below |
| `symfony/ux-twig-component` | `<twig:NowoPollKit:Poll>`, `<twig:NowoPollKit:SubjectPolls>` (the same markup as the functions) | always on when installed with the Twig side |
| `nowo-tech/audit-kit-bundle` | Audit entries in the action log | `audit.auditkit: true` (default), used only when its recorder service exists and `audit.sink` is unset |
| `nowo-tech/relative-time-bundle` | "closes in 2 days" next to the absolute date | `bridges.relative_time: true` (default), used only when its formatter service exists |
| `symfony/cache` (any PSR-6 pool) | Short tally cache | `results.cache_pool` |
| `symfony/rate-limiter` | Per-actor limit on page votes | `rate_limit.vote` |
| `symfony/translation` | Translated pages and component (10 locales) | always on when installed |

## Routes of the pages

```yaml
# config/routes/nowo_poll_kit.yaml
nowo_poll_kit:
    resource: '@NowoPollKitBundle/Resources/config/routes.php'
```

The file only imports the `#[Route]` attributes of `PollKitController` (REQ-SF-004). The routes are opt-in: the bundle
never autoconfigures its controller, so the host's `routing.controllers` import does not pick them up; without this
import there are no pages. The paths start with `ui.route_prefix` (default `/polls`, read from a container parameter
when the router is built); you may also add `prefix:` to the import (it goes in front of `ui.route_prefix`).

| Route | Path | Methods |
| --- | --- | --- |
| `nowo_poll_kit_list` | `/polls/{kind}/{id}` | GET |
| `nowo_poll_kit_create` | `/polls/{kind}/{id}/new` | GET, POST |
| `nowo_poll_kit_show` | `/polls/{kind}/{id}/{poll}` | GET |
| `nowo_poll_kit_edit` | `/polls/{kind}/{id}/{poll}/edit` | GET, POST |
| `nowo_poll_kit_vote` | `/polls/{kind}/{id}/{poll}/vote` | POST |
| `nowo_poll_kit_action` | `/polls/{kind}/{id}/{poll}/{action}` (`withdraw`, `open`, `close`, `reopen`, `reset`, `delete`) | GET (confirmation), POST |

`{id}` matches `[^/]{1,191}`: subject ids that contain a `/` cannot be addressed by the pages (the operations and
the component accept them). Put the prefix behind your firewall, for example
`- { path: '^/polls', roles: IS_AUTHENTICATED_FULLY }`; the bundle checks access on every action anyway.

**`ui.enabled: false`**: the import stays valid and the routes are still listed by `debug:router`, but their `kind`
requirement is the never-matching `(?!)` (container parameter `nowo_poll_kit.ui.kind_requirement`) and the controller
service is not registered, so every page path answers 404. `tests/Integration/Kernel/RoutesTest.php` asserts the
exact list above, the prefix, the 404 while the pages are off and that `routing.controllers` alone adds no route.

## First poll

1. Create the tables (above).
2. Write an access checker for your subjects ([USAGE.md](USAGE.md#access-checker-recipes)) and set
   `security.access_checker`, or use `access_checker: roles` on a single-tenant host.
3. Optionally set `subject_resolver` (404 for unknown subjects, labels and links) and `voter_directory` (display
   names).
4. Show the polls of a subject in a host template, or turn the pages on:

```twig
{{ nowo_poll_kit_subject_polls('app.plan:' ~ plan.id) }}
```

5. Schedule `bin/console nowo:poll-kit:close-due` (every minute) if your listeners need `PollClosedEvent` for polls
   that close at their date; votes are refused after `closesAt` without it.
