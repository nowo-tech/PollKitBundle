# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Changed

- Demo e2e: @playwright/test 1.66.0 and the `PLAYWRIGHT_IMAGE` pin in `demo/symfony8/Makefile` (`v1.66.0-jammy`).


## [0.1.0] - 2026-12-14

First release: polls for any subject with results and voter visibility policies, race-safe voting, drafts for managers and after-commit events. See [UPGRADING](https://github.com/nowo-tech/PollKitBundle/blob/v0.1.0/docs/UPGRADING.md#to-010).

First release, planned as 0.1.0 (slice A of [CONTRACT.md](CONTRACT.md)).

### Added

- **Polls on host subjects**: `SubjectRef(kind, id)` with exact identifiers (REQ-SEC-006), optional
  `allowed_subject_kinds`, `PollSubjectResolverInterface` (404 for unknown subjects, labels, links, default zone).
- **Poll model**: question, description, 2 to `limits.max_options` options of one kind (`text`, `date`, `datetime`
  with an IANA zone), single or multiple choice (`min` / `max`), results visibility (`always`, `after_vote`,
  `after_close`, `managers_only`), voter visibility (`public`, `hidden`), optional open and close dates, drafts,
  optimistic `version`.
- **Rules**: duplicate options refused (labels compared after NFC normalisation), date and date-time options sorted,
  local times inside a DST gap refused, edits after the first ballot limited (question, description, close date,
  results visibility only more open, options only added; `POLL_005` otherwise).
- **Ballots**: one per voter per poll (unique key + platform upsert + row lock), change and withdraw until close,
  identical re-votes write nothing, `revision` counter.
- **`PollOperations`**: `create`, `edit`, `open`, `close`, `reopen`, `delete`, `resetBallots`, `vote`, `withdraw`,
  `withdrawFor`, `copySubject`, `purgeSubject`, `forgetVoter`, `closeDue`.
- **`PollQueries`**: `show`, `listForSubject` (keyset pages), `myBallot`, `results`, `votersFor`, `ballotsOf`.
- **Tallies** from the ballots in one statement (ties kept as leaders, percentages per ballot), optional PSR-6 tally
  cache (`results.cache_pool`, `results.cache_ttl`).
- **Access** (REQ-UI-002): deny-all default checker, opt-in `ConfigurablePollAccessChecker` (`access_checker: roles`,
  `manage_own`), `nowo_poll_kit.access_check` event, `POLL_*` voter attributes, trusted `console` / `host` channels for
  subject-wide operations.
- **Error codes** `POLL_001` to `POLL_006`, `NOT_FOUND`, `ACCESS_DENIED`; `ConcurrencyConflict` after
  `transaction.max_attempts`.
- **Domain events** after the write unit, ids only: `PollCreated`, `PollUpdated`, `PollOpened`, `PollClosed` (reason
  `manual` / `due`), `PollReopened`, `PollDeleted`, `BallotCast`, `BallotWithdrawn`, `BallotsReset`, `SubjectPurged`.
- **Storage**: four tables through DBAL and transaction-doctrine write units, read-only Doctrine mapping (XML or
  attributes) for schema tools, `table_prefix` (default `nowo_`), binary collations on MySQL / MariaDB, foreign keys
  including the composite `choice (poll_id, option_id) → option (poll_id, id)`; MySQL, MariaDB, PostgreSQL, SQLite.
- **Twig**: `nowo_poll_kit_poll()`, `nowo_poll_kit_subject_polls()`, `nowo_poll_kit_permission()`, UX components
  `NowoPollKit:Poll` and `NowoPollKit:SubjectPolls`; the poll card with zone labels, relative close dates
  (RelativeTimeBundle bridge) and voter names for public polls.
- **Pages** (opt-in `ui.enabled`): list, create, show, edit on UiKit scaffolds with FormKit forms, vote form, POST
  actions with no-JavaScript confirmation pages (each posts the poll version it showed: a stale page gets `POLL_004`),
  CSRF, rate limiter (`rate_limit.vote`), 404 / 403 / 409 / 422 answers (`X-Conflict-Code` `CONFLICT_001` or
  `CONFLICT_002` when an attempt had committed; `Retry-After` on `CONFLICT_001` only), same-origin `return_to`. A
  manager action or edit posted without a valid `version` is refused as stale (`POLL_004`) instead of running against
  the current version. Drafts are shown to managers only.
- **Routes** (REQ-SF-004): `#[Route]` attributes on `PollKitController`, imported with
  `resource: '@NowoPollKitBundle/Resources/config/routes.php'` (recipe and demo updated; same names, paths, methods
  and requirements under `ui.route_prefix`); the controller is never autoconfigured, and without `ui.enabled` every
  page path answers 404. Replaces the pre-release `type: nowo_poll_kit` route loader.
- **Templates** (REQ-UI-003): [TEMPLATES.md](TEMPLATES.md) (pages, scaffolds, blocks, overrides under
  `templates/bundles/NowoPollKitBundle/`) and a page contract test on UiKit's `PageContractTestCase` for every page;
  the poll card renders the theme slot attributes (`nowo_ui_attrs()`).
- **Console**: `nowo:poll-kit:close-due`, `nowo:poll-kit:purge-subject`, `nowo:poll-kit:voter:forget`; the sweeps
  dispatch `access_check` per poll and skip what a listener denies (`ForgetResult::$skipped`).
- **Requirements**: PHP 8.2–8.5, Symfony 7.4 / 8.x (CI on 7.4, 8.1 and 8.2), `ext-intl` (localized date labels), `twig/extra-bundle` + `twig/string-extra` (REQ-TWIG-004).
- **Audit**: PSR-3 sink (`audit.log_level`), AuditKit bridge, own sink (`audit.sink`); ballots audited only with
  `audit.ballots`.
- **GDPR**: erasure deletes ballots in open polls and tombstones them in closed polls; `ballotsOf()` for access
  requests; `purgeSubject()` for retention.
- Translations in 10 locales (en, es, ca, eu, gl, fr, pt, it, de, nl).
- FrankenPHP worker mode support (stateless services, no reset needed).
- Symfony Flex recipe.

- **Effects after the commit** (REQ-ARCH-001 rule 7): a DBAL middleware and an after-commit queue (the DrawKitBundle
  pattern) hold events, audit and cache evictions until the host's outermost commit, drop them on a rollback or a
  rolled-back savepoint, and run them at the next bundle write or at the request / command / message boundary; a
  failing effect is logged. On DBAL 3 the bundle refuses to join a host transaction without `use_savepoints`.
- **Erasure of creators**: `forgetVoter()` tombstones `created_by`; `PollQueries::pollsCreatedBy()` for access
  requests; index `idx_poll_creator`; `voter:forget` exits 3 when a listener kept part of the data.
- CI job on DBAL 3 (SQLite, MySQL 8.4, PostgreSQL).

### Security

- Deny by default; the container build fails when the pages are on without an access checker or without form CSRF.
- Every lookup by subject, voter or creator re-checks the stored value byte for byte (REQ-SEC-006), so a host table
  with a folding collation never mixes look-alike identifiers.
- A re-vote reads the stored choices with a locking read, so a second tab never answers "unchanged" from a stale
  REPEATABLE READ snapshot.
- Drafts are visible to managers only; ballot audit records of hidden-voters polls never name the voter; on such
  polls `withdrawFor()` is for trusted channels only.
- Date-time options are whole minutes and never an ambiguous DST-fold local time; a closed poll changes its close
  date only through `reopen()`.
