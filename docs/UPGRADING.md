# Upgrading

## Table of contents

- [To 0.1.0](#to-010)
  - [First release](#first-release)
  - [Tables](#tables)
  - [Configuration](#configuration)
  - [Access](#access)
  - [Breaking changes](#breaking-changes)
- [To 0.2.0 (planned)](#to-020-planned)

## To 0.1.0

### First release

Nothing to upgrade from. Follow [INSTALLATION.md](INSTALLATION.md).

### Tables

Create `nowo_poll`, `nowo_poll_option`, `nowo_poll_ballot` and `nowo_poll_choice` (or your `table_prefix`) with
`doctrine:migrations:diff` or the reference DDL. On MySQL / MariaDB check that the identifier columns are binary and the
four foreign keys exist.

### Configuration

Every key is optional. The recipe writes `config/packages/nowo_poll_kit.yaml` with the defaults commented and
`config/routes/nowo_poll_kit.yaml`, which imports `@NowoPollKitBundle/Resources/config/routes.php` (attribute routes;
pre-release snapshots used a `type: nowo_poll_kit` route loader that no longer exists: replace that import).

### Access

Nothing is granted until you set `security.access_checker` (or `roles`) or a `nowo_poll_kit.access_check` listener
grants decisions. `ui.enabled: true` without a checker fails the container build.

### Breaking changes

None (first release). In 0.x a minor version may break the public API; every break is listed here with the migration
path.

## To 0.2.0 (planned)

0.2.0 adds the JSON API, the Stimulus widget and the NotifyKit / ChatKit / Scheduler bridges, all opt-in. New keys
(`api`, `notify`, `bridges.chat_kit`, `bridges.scheduler`) will default to off or "when installed"; no table changes
are planned. This section will list the exact steps when 0.2.0 is released.
