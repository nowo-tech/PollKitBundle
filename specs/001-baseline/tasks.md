# Tasks: PollKitBundle baseline (0.1.0)

**Input**: [`spec.md`](spec.md), [`plan.md`](plan.md)
**Legend**: `[x]` done in the source tree, `[ ]` open before the 0.1.0 tag. `[P]` can run in parallel.

## Phase S0 — Scaffold

- [x] T001 Composer package, Makefile, Docker (MySQL 8.4 / 9.7, MariaDB 11.4, PostgreSQL 17), CI, PHPStan, Rector,
  PER-CS, Igor, Deptrac, Spec Kit
- [x] T002 Strict configuration tree `nowo_poll_kit` (FR-BUNDLE-002)

## Phase A1 — Domain

- [x] T010 [P] Identifiers with exact rules (FR-ID-001)
- [x] T011 [P] Poll, options, choice rule, limits, effective status (FR-POLL-001, FR-POLL-002, FR-OPTION-001)
- [x] T012 `PollRules`: validation, NFC duplicates, DST gaps, edit lock (FR-POLL-001, FR-POLL-003, FR-OPTION-001)
- [x] T013 [P] Ballot, tally, enums, events, exceptions with codes (FR-BALLOT-001, FR-TALLY-001, FR-EVENT-001, FR-ERR-001)
- [x] T014 [P] Ports (store, write runner, access checker / gate, resolvers, directory, audit sink, tally cache, clock-free ids)

## Phase A2 — Storage

- [x] T020 `DbalPollStore` + `DbalSql` (upsert, locks, tally statement) (FR-STORAGE-001)
- [x] T021 Read-only mapping XML / attributes, `SchemaListener` (prefix, collations, foreign keys) (FR-STORAGE-002)
- [x] T022 `DbalWriteRunner` on transaction-doctrine, `ConnectionOnlyRegistry` (FR-CONC-001)

## Phase A3 — Application and access

- [x] T030 `PollOperations` (14 operations) and `PollEffects` (FR-POLL-*, FR-BALLOT-*, FR-GDPR-001)
- [x] T031 `PollQueries` with the results and voter policies (FR-QUERY-001, FR-RESULTS-001)
- [x] T032 `PollAccess`, `PollKitGuard`, deny-all and role checkers, access event, voter (FR-ACCESS-*)
- [x] T033 [P] Optional PSR-6 tally cache (FR-TALLY-002)

## Phase A4 — Twig and pages

- [x] T040 Twig functions, UX components, card template (FR-TWIG-001)
- [x] T041 Route loader, controller, FormKit forms, list / show / form templates (FR-UI-001, FR-UI-002)

## Phase A5 — Console, bridges, translations

- [x] T050 [P] Commands close-due, purge-subject, voter:forget (FR-CONSOLE-001)
- [x] T051 [P] AuditKit and RelativeTime bridges, PSR-3 audit sink (FR-BRIDGE-001, FR-AUDIT-001)
- [x] T052 [P] 10 locales with key parity (FR-I18N-001)

## Phase A6 — Proof

- [x] T060 `src/` line coverage at 100 % (SC-006)
- [x] T061 Two-connection concurrency suite on MySQL 8.4 / 9.7, MariaDB, PostgreSQL (`TwoConnectionsTest`): vote vs
  close locks both ways, parallel first ballots of one voter, look-alike voter ids; injected deadlock → replay then
  conflict (`DbalWriteRunnerTest`); purge / erasure races through a decorated store (`StoreEdgeCasesTest`)
- [x] T062 Security matrix over HTTP (`PagesTest`): routes × profiles → 401 / 403 / 404 / 405 / 200, look-alike ids,
  CSRF, stale versions, rate limit, hidden voter ids absent from the HTML (SC-004, SC-005)
- [x] T063 Worker test (`WorkerTest`): one kernel, 300 requests of three users, both voter policies, flat memory (SC-007)
- [x] T064 Functional suites on the standard and DDD host kernels (`WiringTest`, `TwigAndConsoleTest`), first consumer app scenario
  scenario (`OperationsTest`)
- [x] T065 Layer rules enforced by `composer deptrac` with `--fail-on-uncovered` (no separate `tests/Architecture`)
- [x] T066 MySQL 9.7 job in the CI database matrix

## Phase A7 — Demo

- [x] T070 `demo/symfony8`: FrankenPHP worker, MySQL 9.7, UiKit / FormKit, organiser and member profiles, text and
  date polls ([`docs/DEMO-FRANKENPHP.md`](../../docs/DEMO-FRANKENPHP.md)); `make demo-smoke` green

## Phase A8 — Release (open)

- [ ] T080 Immediate security audit (REQ-SEC-004) with every blocking finding fixed
- [ ] T081 Release checklist ([`docs/RELEASE.md`](../../docs/RELEASE.md)); owner registers the package on Packagist
