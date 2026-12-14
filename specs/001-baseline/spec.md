# Feature Specification: PollKitBundle baseline

**Feature Branch**: `001-baseline`
**Created**: 2026-12-13
**Status**: Baseline of release 0.1.0 (unreleased): polls, ballots, operations and queries, access pattern, Twig
component, opt-in pages, console, AuditKit and RelativeTime bridges
**Input**: Accepted design contract [`docs/CONTRACT.md`](../../docs/CONTRACT.md) (owner answers Q-PK-1 … 14, all as
recommended; 0.1.0 deviations in its header) and the 0.1.0 source tree.

Related: [`docs/SPEC-DRIVEN-DEVELOPMENT.md`](../../docs/SPEC-DRIVEN-DEVELOPMENT.md),
[`docs/CONFIGURATION.md`](../../docs/CONFIGURATION.md), [`docs/USAGE.md`](../../docs/USAGE.md),
[`docs/CONCURRENCY.md`](../../docs/CONCURRENCY.md), [`docs/SECURITY.md`](../../docs/SECURITY.md),
[`plan.md`](plan.md), [`tasks.md`](tasks.md), [`code-inventory.md`](code-inventory.md).

## Summary

PollKitBundle adds small decision polls to any host object. A poll hangs off a subject (`SubjectRef(kind, id)`), has a
question, 2 or more options of one kind (text, date, date-time) and a single or multiple choice rule; each voter has
one ballot per poll, enforced by the database, which they may change or withdraw until the poll closes. Tallies are
computed from the ballots in one statement. Access is deny by default and decided by the host: checker →
`nowo_poll_kit.access_check` event → `POLL_*` voter. The configuration root is `nowo_poll_kit` (strict). Main surfaces
in 0.1.0: `PollOperations` and `PollQueries` (public services), the ports in `Domain\Port`, the four tables
`<prefix>poll`, `<prefix>poll_option`, `<prefix>poll_ballot`, `<prefix>poll_choice` (DBAL writes, read-only mapping),
the Twig functions `nowo_poll_kit_poll()`, `nowo_poll_kit_subject_polls()`, `nowo_poll_kit_permission()` and the
components `NowoPollKit:Poll` / `NowoPollKit:SubjectPolls`, the opt-in pages (`ui.enabled`) and the commands
`nowo:poll-kit:{close-due,purge-subject,voter:forget}`.

## User scenarios

### US-01 — Vote on a poll attached to a subject (Priority: P1)

- **Given** an open poll and a member with `Vote`, **when** they vote, **then** one ballot with revision 1 is stored,
  `BallotCastEvent` is dispatched and the card shows their choice.
- **Given** an existing ballot, **when** the member votes again with other choices, **then** the same ballot holds the
  new choices with revision 2; with the same choices nothing is written (`changed: false`).
- **Given** the same voter voting from two tabs at once, **when** both commit, **then** exactly one ballot exists.
- **Given** a poll past `closesAt`, **when** anyone votes, **then** `POLL_002`, whether or not close-due ran.
- **Given** an open poll, **when** the member withdraws, **then** the ballot is deleted.

### US-02 — Create and manage a poll (Priority: P1)

- **Given** a user with `Create` on a subject, **when** they create a text, date or date-time poll, **then** it is
  stored open (or draft) with validated, unique, chronologically sorted options.
- **Given** invalid input (empty question, one option, duplicates, `max` above the option count, past close date,
  date-time without zone, a local time in a DST gap), **then** `POLL_001` lists every field path at once.
- **Given** a poll with ballots, **when** a manager edits it, **then** question, description and close date change,
  results visibility only opens up, options can only be added; anything else is `POLL_005`.
- **Given** two managers saving the same version, **then** the second gets `POLL_004`.
- **Given** a manager, **when** they close, reopen, reset or delete, **then** the state changes under the poll lock,
  the version is bumped and the action is audited.

### US-03 — See results as the policy allows (Priority: P1)

- **Given** `after_vote`, **then** a member sees counts only after voting or once the poll is closed; managers always.
- **Given** `voters: hidden`, **then** nobody, managers included, gets voter names; `votersFor()` is denied.
- **Given** `voters: public` and results visible, **then** viewers with `ViewVoters` see names from the host directory.

### US-04 — Deny by default, 404 before 403 (Priority: P1)

- **Given** no access checker, **when** a web user asks anything, **then** it is denied; `ui.enabled` without a
  checker fails the build.
- **Given** a subject outside `allowed_subject_kinds`, unknown to the resolver, or not visible, **then** 404.
- **Given** a visible poll and a denied action, **then** 403.
- **Given** a listener that denies, **then** no checker or other listener can grant it back.

### US-05 — DDD host (Priority: P1)

- **Given** a DDD host, **when** it calls `PollOperations` / `PollQueries` with its own `ActorRef(accountId, api)`
  and its own checker, **then** decisions go to `canForActor()` and errors carry stable codes it can map.
- **Given** `doctrine.register_mapping: false`, **then** no mapping is prepended and the reference DDL works.

### US-06 — GDPR and retention (Priority: P2)

- **Given** a voter with ballots in open and closed polls, **when** `forgetVoter()` runs on a trusted channel, **then**
  open-poll ballots are deleted and closed-poll ballots are tombstoned (results unchanged).
- **Given** a subject, **when** `purgeSubject()` runs, **then** every poll with its options and ballots is deleted in
  chunks, idempotently.
- **Given** a web actor, **when** it calls a host-channel operation, **then** `ACCESS_DENIED`.

### US-07 — Worker mode and contention (Priority: P2)

- **Given** a kept-alive kernel, **when** two actors alternate requests, **then** no state leaks between them.
- **Given** a deadlock, **then** the unit replays up to `transaction.max_attempts`, then `ConcurrencyConflict`.

## Functional requirements

### Bundle and DI

- **FR-BUNDLE-001**: The bundle registers without configuration; services are explicit definitions; the read-only
  mapping (XML by default, attributes on request) is prepended to `doctrine.entity_manager`; the Twig namespace
  `@NowoPollKitBundle`, the FormKit profile `poll_kit` and the translation domain are prepended; bridges and UX
  components are wired only when their packages exist.
- **FR-BUNDLE-002**: The `nowo_poll_kit` tree is strict (ranges, enums, patterns); `ui.enabled` requires an access
  checker, Twig, Form, UiKit, FormKit, SecurityBundle (unless `allow_unauthenticated`) and form CSRF, else the build
  fails.

### Identifiers

- **FR-ID-001**: `SubjectRef`, `VoterRef`, `ActorRef`, `PollId`, `OptionId`, `BallotId` are value objects with exact
  rules (no trimming or folding, control characters refused, canonical UUIDs), compared byte for byte; `#forgotten:`
  voter ids are reserved.

### Polls and options

- **FR-POLL-001**: A poll has a question, description, 2 to `max_options` options of one kind, a choice rule, results
  and voter visibility, optional open / close dates, status and version; `PollRules` validates every field and returns
  all errors at once (`POLL_001`); limits answer `POLL_006`.
- **FR-POLL-002**: Lifecycle `draft → open → closed`, reopen with a future close date; effective status closed when
  `closesAt <= now`; ballots accepted only while open, after `opensAt`, before `closesAt`.
- **FR-POLL-003**: Edits after the first ballot are limited (question, description, close date, results visibility
  only more open, options only added); `version` checks (`POLL_004`); every manager change bumps the version.
- **FR-OPTION-001**: Text labels unique after NFC normalisation; dates `Y-m-d`; date-times stored in UTC with an
  optional end, entered in the poll's IANA zone, DST-gap local times refused; date options sorted.

### Ballots and tallies

- **FR-BALLOT-001**: One ballot per voter per poll (unique key, platform upsert, `FOR UPDATE`, `===` re-check of the
  voter id); choices validated (`POLL_003`: unknown, duplicate, too few, too many); identical re-votes write nothing.
- **FR-BALLOT-002**: Withdraw own ballot while open; `withdrawFor()` on a trusted channel or with `Manage`, open polls
  only; `resetBallots()` by a manager.
- **FR-TALLY-001**: Tallies from one statement (votes per option, ballot count), leaders with ties, percentages per
  ballot, `final` from the clock.
- **FR-TALLY-002**: Optional PSR-6 tally cache keyed by poll, valid for the stored version, evicted after changes,
  TTL `results.cache_ttl`.

### Queries and results

- **FR-QUERY-001**: `show`, `listForSubject` (keyset by id, `page_size`, max 100), `myBallot`, `results`, `votersFor`,
  `ballotsOf` (trusted channel).
- **FR-RESULTS-001**: Results visibility (`always`, `after_vote`, `after_close`, `managers_only`; managers always) and
  voter visibility (`public`, `hidden` for everyone) are enforced in `PollQueries`.

### Access

- **FR-ACCESS-001**: `PollAccessCheckerInterface` decides by default (`can()` for the session user, `canForActor()`
  for other actors); `DenyAllPollAccessChecker` is the default, `ConfigurablePollAccessChecker` opt-in (roles,
  `manage_own`).
- **FR-ACCESS-002**: `PollKitGuard` dispatches `nowo_poll_kit.access_check` for every decision (a deny sticks);
  `PollKitVoter` exposes `POLL_*` on `PollPermissionSubject`.
- **FR-ACCESS-003**: Not found before forbidden (unknown kind, unresolved or different subject, `View` denied → 404);
  host operations only on trusted channels (`console`, `host`).

### Storage and concurrency

- **FR-STORAGE-001**: `DbalPollStore` writes the four tables with the configured prefix and connection; platform SQL
  for upsert and locks (`DbalSql`); UTC instants.
- **FR-STORAGE-002**: Read-only mapping (XML or attributes); `SchemaListener` applies the prefix, binary collations on
  MySQL / MariaDB and the four foreign keys including the composite choice → option key.
- **FR-CONC-001**: Every write is one transaction-doctrine write unit (replay, `ConcurrencyConflict`), votes take the
  poll share lock, manager changes the exclusive lock; no entity manager is used.

### Events, audit, errors

- **FR-EVENT-001**: Domain events carry ids and refs and are dispatched after the unit.
- **FR-AUDIT-001**: Lifecycle and manager actions are audited (PSR-3 sink, AuditKit bridge or own sink); ballots only
  with `audit.ballots`; no question, label or choice in records.
- **FR-ERR-001**: Exceptions extend `PollKitException` with stable codes `POLL_001` … `POLL_006`, `NOT_FOUND`,
  `ACCESS_DENIED` and translation keys; messages are static.

### GDPR

- **FR-GDPR-001**: `forgetVoter()` deletes open-poll ballots and tombstones closed-poll ballots; `ballotsOf()` lists a
  voter's ballots; `purgeSubject()` deletes a subject's polls in chunks; `copySubject()` copies polls without ballots.

### Twig, pages, console

- **FR-TWIG-001**: Twig functions and UX components render the poll card and a subject's polls per viewer; nothing for
  unknown or invisible polls or without a viewer.
- **FR-UI-001**: Opt-in pages (list, create, show, edit, vote, actions with confirmation) under `ui.route_prefix` on
  UiKit scaffolds with FormKit forms.
- **FR-UI-002**: CSRF on every POST, optional vote rate limiter, same-origin `return_to`, 404 / 403 / 409 / 422,
  `Cache-Control: no-store, private`.
- **FR-CONSOLE-001**: `nowo:poll-kit:close-due`, `nowo:poll-kit:purge-subject`, `nowo:poll-kit:voter:forget` act as
  the system actor on the console channel; destructive commands confirm.

### Bridges and translations

- **FR-BRIDGE-001**: AuditKit sink and RelativeTime formatter when installed and enabled; null adapters otherwise.
- **FR-I18N-001**: Translation domain `NowoPollKitBundle` in 10 locales with key parity.

## Key entities

| Entity | Description |
| --- | --- |
| Subject | `SubjectRef(kind, id)`: the host object; never read by the bundle |
| Poll | Question, options, rule, policies, dates, status, version, creator |
| Option | Text label, day or UTC date-time range, position |
| Ballot | Voter, choices, revision, cast / updated times; one per voter per poll |
| Tally | Votes per option, ballot count, leaders, final |
| Actor | Voter id (or none for the system) and channel |

## Success criteria

- **SC-001**: Every file under `src/` appears in [`code-inventory.md`](code-inventory.md): **144 / 144** at 0.1.0
  (`find src -type f | wc -l`).
- **SC-002**: Two parallel votes of one voter leave one ballot on MySQL, MariaDB and PostgreSQL (two-connection test).
- **SC-003**: A vote after `closesAt` is refused without close-due (database test with a mock clock).
- **SC-004**: The access matrix (no checker, roles, own checker, event deny, voter, trusted channels, system actor)
  and the page matrix (guest, non-member, member, manager × policies) answer as documented.
- **SC-005**: Hidden voter ids never appear in rendered HTML or read models (tests per policy).
- **SC-006**: PHPUnit (Unit, Integration, Database on SQLite; MySQL 8.4 / 9.x, MariaDB 11.4 and PostgreSQL in CI)
  passes with 100 % coverage of `src/`; PHPStan max, Deptrac, Igor, PHP-CS-Fixer and Rector are green.
- **SC-007**: One kernel serves 300 mixed requests of two actors without leaks and with flat memory.

## Non-goals

- Anonymous or secret ballots, weighted or ranked voting, quorum rules, free-text answers.
- Realtime transport; storing voter names or profile data.
- In 0.1: the JSON API, the Stimulus widget, the NotifyKit, ChatKit and Scheduler bridges (0.2.0); templates, CSV
  export, availability grid (0.3.0).

## Assumptions

- The host's checker and resolver know who belongs to a subject; the bundle never infers membership.
- The tables live on the configured connection with the reference collations.

## Validation commands

```bash
make test-coverage-100   # PHPUnit + 100 % of src/
make test-with-db        # database suite on MySQL 8.4, MySQL 9.7, MariaDB 11.4, PostgreSQL 17
make phpstan igor        # static analysis and worker-state audit
composer deptrac         # layer rules
composer qa              # cs-check + test
make release-check       # the whole pre-release chain
```
