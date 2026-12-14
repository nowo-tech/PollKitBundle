# Accepted contract

Accepted contract; deviations in 0.1.0:

- **Table prefix**: `table_prefix` defaults to `nowo_` (tables `nowo_poll`, `nowo_poll_option`, `nowo_poll_ballot`,
  `nowo_poll_choice`), not `nowo_poll_`.
- **Subject index**: `idx_poll_subject (subject_kind, subject_id, id)` (keyset by UUID v7 id) instead of an index on
  the creation date.
- **Instants**: `DATETIME` / `TIMESTAMP(0)` in UTC with whole seconds, not `DATETIME(6)` / `timestamptz`.
- **Upsert and tally SQL**: MySQL / MariaDB use `ON DUPLICATE KEY UPDATE poll_id = poll_id`; the tally uses a scalar
  subquery for the ballot count instead of a CTE (same single snapshot).
- **Tally cache**: keyed by the poll id, valid while the stored poll `version` matches, evicted after every ballot and
  manager change, TTL `results.cache_ttl` (default 5 s), instead of a key built from the ballot count and the latest
  update.
- **Locales**: 10 (en, es, ca, eu, gl, fr, pt, it, de, nl) instead of 7; counts use Symfony's interval plural syntax,
  not ICU.
- **Component**: the vote form and manager actions of `<twig:NowoPollKit:Poll>` need the pages' routes
  (`ui.enabled`); without them the card is read-only. The zone label is shown on every date and date-time poll.
- **Twig namespace**: `@NowoPollKitBundle` (overrides in `templates/bundles/NowoPollKitBundle/`).
- **Date-time options**: local times inside a DST gap are refused (`POLL_001`), never moved.
- **Edits after the first ballot**: the choice rule (single / multiple, min / max) is frozen too.
- **Console access**: `forgetVoter()` and `closeDue()` dispatch `nowo_poll_kit.access_check` per poll; a denied
  poll is skipped (its ballot stays / it stays open; `ForgetResult::$skipped` counts erasure skips) instead of failing
  the whole sweep. Console messages are English only.
- **Conflicts on the pages**: 409 with `X-Conflict-Code` `CONFLICT_001` (with `Retry-After`), or `CONFLICT_002`
  (no `Retry-After`: reload) when the conflict reports `committed`; `Idempotency-Key` and `ETag` arrive with the 0.2.0 API.
- **`copySubject()`** keeps `created_by` of the source poll (a forgotten creator stays forgotten); copies are open
  (drafts stay drafts) with dates cleared and no ballots.
- **Create page**: multiple choice asks for the maximum only (minimum 1); the PHP API accepts any `min`.
- **Pages**: subject ids containing `/` cannot be addressed (route requirement `[^/]{1,191}`).
- **Role checker**: `ConfigurablePollAccessChecker::canForActor()` always denies (it needs a security user).
- **Voter list**: `voters()` filters by canonical poll and option ids without a PHP byte re-check; the unique key
  `(poll_id, voter_id)` keeps look-alike voters out of one poll, so a folding collation can only change the paging order.
- **Configuration** (§14):
  - `connection` defaults to null (the default connection); `ui.layout` defaults to null (UiKit's admin layout).
  - No `defaults.mode`.
  - Added `security.roles.view_results`, `security.manage_own`, `security.access_checker: roles`.
  - `rate_limit.vote` is a rate limiter factory service id, not `30/min`.
  - `audit.auditkit` is a boolean (used when AuditKit's recorder exists), not `auto`; added `audit.sink` and
    `audit.log_level`.
  - Added `results.cache_pool`, `results.cache_ttl`, `page_size`, `batch_size`, `doctrine.*`,
    `transaction.max_attempts`, `limits.description_max`.
  - No `api`, `notify`, `bridges.chat_kit` or `bridges.scheduler` keys (0.2.0).
- **Drafts** (owner, 2026-12-14): visible to managers only; other actors get `NOT_FOUND` and lists and counts leave
  drafts out. `copySubject()` keeps drafts as drafts.
- **Ballot audit** (owner, 2026-12-14): with `audit.ballots`, the actor id is recorded for polls with public voters
  only; for hidden voters the record names the channel, never the voter.
- **`withdrawFor()`** on a poll with hidden voters: trusted channels only.
- **Erasure**: `forgetVoter()` also tombstones `created_by` (`PollView::$createdBy` is nullable);
  `PollQueries::pollsCreatedBy()` for access requests; `nowo:poll-kit:voter:forget` exits 3 when incomplete.
- **Effects** (events, audit, cache) run after the host's outermost commit and are dropped on its rollback
  (DBAL middleware and after-commit queue); a failing effect is logged, never thrown.
- **Date-time options**: whole minutes only; local times in a DST fold (ambiguous) are refused like gap times.
- **Closed polls**: changing or clearing the close date goes through `reopen()` (`POLL_001`
  `closed_use_reopen`).

---

# Original: Poll kit bundle (PollKitBundle). Contract v0.1

Status 2026-12-13: **v0.1, design only, awaiting the owner (Q-PK, `QUESTIONS.md`) and the first consumer app (QQ-PK, same file).**
The owner approved creating the bundle on 2026-12-13. No repository, no code, no PR, no tag, no Packagist yet. After the
answers: repo `nowo-tech/PollKitBundle` (public, MIT), S0 scaffold; the owner registers `nowo-tech/poll-kit-bundle` on
Packagist before the first tag.

## Table of contents

- [Summary (10 lines)](#summary-10-lines)
- [Sources read for this contract](#sources-read-for-this-contract)
- [0. Findings that shaped the contract](#0-findings-that-shaped-the-contract)
- [1. Purpose and non-goals](#1-purpose-and-non-goals)
- [2. Package](#2-package)
- [3. Shape](#3-shape)
- [4. Layout and architecture rules (REQ-ARCH-001 / 002)](#4-layout-and-architecture-rules-req-arch-001--002)
- [5. Domain model (`final readonly`, validated in the constructor)](#5-domain-model-final-readonly-validated-in-the-constructor)
  - [5.1 Identifiers (REQ-SEC-006: exact, no trimming, no folding)](#51-identifiers-req-sec-006-exact-no-trimming-no-folding)
  - [5.2 Poll](#52-poll)
  - [5.3 Ballot and tally](#53-ballot-and-tally)
  - [5.4 Enums](#54-enums)
  - [5.5 Exceptions (`Domain\Exception`, base `PollKitException`) and codes](#55-exceptions-domainexception-base-pollkitexception-and-codes)
- [6. Ports (SPI)](#6-ports-spi)
- [7. Storage (DBAL, configured connection, `table_prefix` default `nowo_poll_`)](#7-storage-dbal-configured-connection-table_prefix-default-nowo_poll_)
- [8. Application operations](#8-application-operations)
- [9. Concurrency (REQ-RUNTIME-003)](#9-concurrency-req-runtime-003)
  - [9.1 Write units](#91-write-units)
  - [9.2 Vote](#92-vote)
  - [9.3 Close and edits](#93-close-and-edits)
  - [9.4 Conflicts, retries, replays](#94-conflicts-retries-replays)
- [10. Results and date polls](#10-results-and-date-polls)
- [11. Access, events, audit](#11-access-events-audit)
  - [11.1 House access pattern (REQ-UI-002)](#111-house-access-pattern-req-ui-002)
  - [11.2 Events (`Domain\Event`, after commit, ids only)](#112-events-domainevent-after-commit-ids-only)
  - [11.3 Audit](#113-audit)
- [12. UI and API](#12-ui-and-api)
  - [12.1 Twig component (0.1)](#121-twig-component-01)
  - [12.2 Pages (0.1, opt-in `ui.enabled`)](#122-pages-01-opt-in-uienabled)
  - [12.3 JSON API (0.2, opt-in, Q-PK-11)](#123-json-api-02-opt-in-q-pk-11)
  - [12.4 Stimulus widget (0.2)](#124-stimulus-widget-02)
  - [12.5 Console](#125-console)
  - [12.6 NotifyKit bridge (0.2, opt-in, Q-PK-12)](#126-notifykit-bridge-02-opt-in-q-pk-12)
- [13. Security and privacy](#13-security-and-privacy)
- [14. Configuration tree (strict, REQ-SF-006)](#14-configuration-tree-strict-req-sf-006)
- [15. Worker mode (REQ-RUNTIME-002)](#15-worker-mode-req-runtime-002)
- [16. Standard vs DDD host (REQ-ARCH-001)](#16-standard-vs-ddd-host-req-arch-001)
- [17. Adoption by other bundles (bridges, not dependencies)](#17-adoption-by-other-bundles-bridges-not-dependencies)
- [18. Phases](#18-phases)
- [19. Test strategy (PHPUnit, 100 % PHP + TS coverage, PHPStan max, real databases)](#19-test-strategy-phpunit-100--php--ts-coverage-phpstan-max-real-databases)
- [20. Docs set](#20-docs-set)
- [21. REQ mapping](#21-req-mapping)
- [22. Answers](#22-answers)

## Summary (10 lines)

1. A **poll** is attached to an opaque host **subject** (`kind` + `id`: a plan of the first consumer app, a chat conversation, a wiki
   page, a task…); it has a question, 2..N **options** (text, date or date-time) and a choice rule (single, or multiple
   with `min` / `max` selections).
2. **One ballot per voter per poll**, enforced by a unique constraint `(poll_id, voter_id)`; a ballot holds 1..max
   choices; the voter may **change** or **withdraw** it until the poll closes.
3. Lifecycle `draft → open → closed` (+ reopen); closing is manual or at `closes_at`, evaluated with the injected
   clock inside the vote transaction, so no scheduler is needed for correctness.
4. **Tallies are computed from ballots** in one statement (one snapshot), never from drifting counters (Q-PK-3).
5. **Results policy** per poll: who sees counts (`always`, `after_vote`, `after_close`, `managers_only`) and whether
   voter names are shown (`public`) or hidden (`hidden`, Q-PK-4: hidden from users, not a secret ballot).
6. The **host decides access** through `PollAccessCheckerInterface` (`can()` for the current user, `canForActor()` for
   console / Messenger / host code), with the house pattern (`security.*`, `POLL_ACCESS_CHECK` event, voter, guard);
   unknown or invisible subject ⇒ 404; deny by default for anything not mapped (Q-PK-8).
7. Subjects and voters are **opaque host ids**, matched byte for byte (REQ-SEC-006); the bundle stores no names, mails
   or profile data; a `PollVoterDirectoryInterface` port returns display names at render time.
8. Write paths follow REQ-RUNTIME-003: one transaction per operation, poll row `FOR SHARE` on vote / `FOR UPDATE` on
   close, ballot upsert without check-then-insert, `version` for manager edits, 409 + `CONFLICT_001` on contention.
9. Delivery: Application operations (what a DDD host like the first consumer app calls from its own controllers), a Twig component
   + UiKit pages + FormKit forms, an optional JSON API `<prefix>/poll/v1`, an optional Stimulus widget; bridges for
   AuditKit, NotifyKit (on close), RelativeTime, ChatKit cards.
10. House bars from the first PR: REQ-ARCH-001 / 002, REQ-RUNTIME-002 / 003, REQ-SEC-005 / 006, REQ-UI-002 / 003,
    FormKit, 7 locales, PHPStan max, 100 % coverage, MySQL + MariaDB + PostgreSQL; **0.1.0 = core + Twig/UI**, **0.2.0 =
    JSON API + widget + bridges** (Q-PK-1).

## Sources read for this contract

| Source | Version read | What was read |
| --- | --- | --- |
| First consumer app product kit | its product, architecture and test docs and roadmap | Q-04 (organizer creates polls, one vote per poll, vote can change), Q-08 purge, Q-09 duplicate; Coordination context (Poll, Vote; one vote per poll and member); access table; ETag / revision; P-03; slice 004 |
| First consumer app API | its OpenAPI document | `POST /api/v1/plans/{planId}/polls` (`question`, `options[]` 2+ unique strings → `{id}`); `PUT /api/v1/plans/{planId}/polls/{pollId}/vote` (`optionId`) → 204; problem responses 400/401/403/404/409/410/412/422/429 |
| ChatKitBundle | v1.32.0, v2.8.0 and its spec 259 contract | No poll / vote feature; emoji reactions only; spec 259 typed cards (`ChatCardProviderInterface`, tag `nowo_chat_kit.card_provider`), composer action slots, message menu slots |
| WikiBundle | v1.8.1, v2.4.0 | No poll / vote feature; no embed / block provider port in the editor |
| TaskBoardBundle | v2.20.0, v3.18.0 | No poll / vote feature ("poll" hits are HTTP polling of sync progress); template blocks on the task page / panel, no panel-section port |
| House rules | the nowo-tech bundle requirements (REQ catalogue) and fix rules | REQ-ARCH-001 / 002, REQ-RUNTIME-002 / 003 (rules 1–9), REQ-RUNTIME-004, REQ-SEC-001…006, REQ-UI-001…003, REQ-I18N-001…003, REQ-DEMO-*, REQ-MSG-001, REQ-PERF-001, REQ-OBS-001, public API path rule |
| Format template | an earlier house contract (`CONTRACT.md` + `QUESTIONS.md`) | Section style |
| Reused bundles | AuditKit v1.16.0 (`ActionLogRecorderInterface`), NotifyKit v0.2.0 (`NotifierInterface::notify(NotificationRequest)`, `TypeProviderInterface`), RelativeTime v1.2.0 (`relative_time` filter), UiKit v2.74.1, FormKit v2.17.0 (latest minors at build time) | Integration points |

## 0. Findings that shaped the contract

| # | Finding | Effect |
|---|---|---|
| F1 | "Can change the vote" + "one vote per poll and member" + a double-tap or two tabs ⇒ check-then-insert creates two ballots | Unique `(poll_id, voter_id)` + platform upsert (`ON CONFLICT DO NOTHING` / `ON DUPLICATE KEY UPDATE id = id`), then `SELECT … FOR UPDATE` of that ballot and replace its choices (§9.2) |
| F2 | A vote racing a close may commit after the close and change "final" results | Vote holds the poll row `FOR SHARE` and re-checks status + `closes_at` under it; close takes `FOR UPDATE` and waits for in-flight votes (§9.3) |
| F3 | Counter columns (`votes = votes + 1`) drift on vote change / withdraw / voter erase and need compensation logic | Tallies are a `GROUP BY` over choice rows in one statement; an index `(poll_id, option_id)`; optional short cache keyed by ballot count + latest `updated_at` (Q-PK-3) |
| F4 | "Anonymous" with "change your vote" requires the server to know who voted what | `voters: hidden` = names never returned to other users, APIs or exports; ballots still keyed by voter id; documented as **not a secret ballot**; policy frozen after the first ballot (Q-PK-4) |
| F5 | The first consumer app is MySQL 9.7, PHP 8.5, Symfony 8.2 (FrankenPHP classic + worker; D-001 in that app's decision log), DDD with its own `/api/v1/plans/{planId}/polls` paths and ETag / 412 | Application operations are the primary API (no HTTP needed); `PollVersion` for If-Match; MySQL 9.x in the CI matrix from S0; bundle JSON API optional and under its own prefix |
| F6 | The first consumer app's API has create + vote only, single `optionId`; no read of polls / results, no close, no withdraw, no multiple choice | QQ-PK-1: the first consumer app adds `GET …/polls`, `GET …/polls/{pollId}`, `DELETE …/vote`, `POST …/close`; vote body becomes `optionIds[]` if multiple choice is wanted |
| F7 | first consumer app purges a plan and all its data; Q-09 duplicates a plan "with agenda and questions" | `PollOperations::purgeSubject()` (chunked, idempotent) and `copySubject()` (polls without ballots) (§8) |
| F8 | "Which day" polls: a date-time option shown in each viewer's zone would move across midnight | Option kinds `date` (calendar day, no zone) and `datetime` (UTC instant + the poll's IANA zone for display); one kind per poll (Q-PK-6) |
| F9 | No consumer bundle has polls; ChatKit ≥ 2.6 has typed cards, Wiki and TaskBoard have no embed port | Bridges, not dependencies: ChatKit card provider inside PollKit (`Bridge/ChatKit`); Wiki / TaskBoard via the Twig component in host templates until they grow a slot (§17) |
| F10 | Who may vote depends on host membership (plan member, channel participant) that changes over time | Access is asked on every operation (`canForActor` with the subject), never cached on the ballot; a removed member's ballot stays and counts unless the host calls `withdrawFor()` (QQ-PK-3) |

## 1. Purpose and non-goals

**Purpose.** Any Symfony host can attach small decision polls to its own objects, with correct one-per-voter
semantics under concurrency, a results policy, and an access port that keeps membership in the host. First host:
The first consumer app (slice 004, Coordination context: Poll, Vote).

**Non-goals (0.x):** surveys / forms with several questions, ranked choice, weighted votes, "yes / if need be / no"
availability grids (Q-PK-7), free-text answers, quorum rules, cryptographic secret ballots, public (logged-out)
voting, write-in options by voters (Q-PK-5 covers manager-added options), realtime push (§12.4). Docs describe what the
bundle does and never compare it with other products.

## 2. Package

| Item | Proposal |
|---|---|
| Name | `PollKitBundle`, Composer `nowo-tech/poll-kit-bundle`, GitHub `nowo-tech/PollKitBundle` (public, MIT) |
| Namespace / class | `Nowo\PollKitBundle` / `NowoPollKitBundle`; config root `nowo_poll_kit`; Twig `@NowoPollKit`; translation domain `NowoPollKitBundle` (en, es, ca, eu, gl, fr, pt); routes `nowo_poll_kit_*` |
| PHP / Symfony | `>=8.2 <8.6`; `^7.4 \|\| ^8.0`; demos 7.4 + 8.1 on FrankenPHP worker, MySQL |
| Runtime deps | `symfony/{framework-bundle,config,dependency-injection,http-kernel,clock,uid,event-dispatcher,translation}`, `doctrine/dbal ^3.8.2 \|\| ^4.0`, `doctrine/doctrine-bundle`, `doctrine/orm` (read-only mapping of the bundle tables for schema tools), `nowo-tech/transaction-contract ^1.0`, `nowo-tech/transaction-doctrine ^1.7`, `psr/log`, `psr/clock` |
| Suggest | `symfony/security-bundle` (UI / API), `symfony/twig-bundle`, `nowo-tech/ui-kit-bundle`, `nowo-tech/form-kit-bundle`, `nowo-tech/audit-kit-bundle`, `nowo-tech/notify-kit-bundle`, `nowo-tech/relative-time-bundle`, `nowo-tech/chat-kit-bundle` (card bridge), `symfony/scheduler` (close events), `symfony/rate-limiter` |
| Front end | 0.2: one Stimulus controller in TypeScript, Vite build in `src/Resources` (REQ-ASSETS-001…005); pages work without JS |
| First tag | 0.1.0 after S1 + immediate security audit; 1.0.0 after `bundle-req-audit` 100 % and SEC-004 |

## 3. Shape

```
                                   Host (first consumer app, Beacon, any Symfony app)
  ports ─────────────────────────────────────────────────────────────────────────────────────────
  PollAccessCheckerInterface · PollSubjectResolverInterface · PollActorResolverInterface
  PollVoterDirectoryInterface · PollAudienceResolverInterface (NotifyKit) · PollAuditSinkInterface
  ───────────────────────────────────────────────────────────────────────────────────────────────
  UI (opt-in)  Twig component <twig:NowoPollKit:Poll> · pages (list / create / show / edit) · Stimulus widget (0.2)
  API (opt-in, 0.2)  <prefix>/poll/v1/…           Bridges: AuditKit · NotifyKit · RelativeTime · ChatKit · Scheduler
  Console      nowo:poll-kit:{close-due,purge-subject,voter:forget}
  ───────────────────────────────────────────────────────────────────────────────────────────────
  Application  PollOperations (create, edit, open, close, reopen, delete, vote, withdraw, copy, purge)
               PollQueries (list by subject, show, results, my ballot) — access re-checked per call
  Domain       Poll, PollOption, Ballot, Tally VOs · enums · ports · events · exceptions (plain PHP)
  Infra        DBAL stores per platform · read-only Doctrine mapping · reference DDL
```

## 4. Layout and architecture rules (REQ-ARCH-001 / 002)

```
src/Domain/              VOs, enums, PollRules (pure validation), ports (SPI), events, exceptions
src/Application/         PollOperations, PollQueries, commands / results DTOs (ports only)
src/Infrastructure/Dbal/ DbalPollStore, DbalBallotStore, DbalTallyReader, platform SQL, reference DDL
src/Infrastructure/Doctrine/   read-only entities + XML mapping + attribute twins (schema diff only)
src/Infrastructure/Symfony/    DI, config tree, voter, guard, controllers, forms, Twig component, commands
src/Bridge/{AuditKit,NotifyKit,RelativeTime,ChatKit,Scheduler}/
src/Resources/{config,views,translations,assets}/
```

- Deptrac (house template): Domain, Application, Infrastructure, Bridge, UI, DependencyInjection;
  strict, `--fail-on-uncovered`; only the REQ-ARCH-002 rule 8 skip (Application catching `ConcurrencyConflict`).
- `tests/Architecture`: no `persist(`, `flush(`, `clear(` on any EntityManager; no Symfony / Doctrine / HTTP types in
  Domain signatures (controllers map `Request` to command DTOs).
- Public surface = interfaces + VOs + events + enums + `PollOperations` / `PollQueries`; services `final`.

## 5. Domain model (`final readonly`, validated in the constructor)

### 5.1 Identifiers (REQ-SEC-006: exact, no trimming, no folding)

| VO | Rule |
|---|---|
| `PollId`, `OptionId`, `BallotId` | UUID v7 generated by the bundle; parsed strictly (lower-case canonical form only) |
| `SubjectRef(kind, id)` | `kind` `^[a-z][a-z0-9_.]{0,63}$` (e.g. `app.plan`, `chat.conversation`); `id` 1–191 bytes, UTF-8, no control chars; compared byte for byte |
| `VoterRef(id)` | 1–191 bytes, opaque host id (the host's account UUID); stored in a binary / `C` collation column |
| `ActorRef(id, channel)` | who acts (voter, manager, `system`); `channel` = `web`, `api`, `console`, `messenger`, `host` |

### 5.2 Poll

`Poll { id, subject, question (1–300 chars), description (0–2000, plain text), status, choice: ChoiceRule, optionKind,
timezone (IANA, required for datetime), resultsVisibility, voterVisibility, opensAt?, closesAt?, closedAt?, createdBy:
VoterRef, createdAt, updatedAt, version: int, options: list<PollOption> (2–max_options, default max
20, config ≤ 50) }`

- `PollOption { id, position, kind, label (1–200 chars, text kind), date (Y-m-d), startsAt (UTC instant),
  endsAt? (UTC, > startsAt) }`; labels unique per poll after NFC normalisation for the **uniqueness check only**
  (stored as typed); dates / instants unique per poll.
- `ChoiceRule { mode: single|multiple, min: 1..n, max: min..n }` (single ⇒ 1 / 1).
- Text is plain text: escaped on output, no Markdown / HTML in 0.x.

### 5.3 Ballot and tally

- `Ballot { id, pollId, voter, choices: non-empty list<OptionId>, revision, castAt, updatedAt }`.
- `Tally { pollId, ballots: int, perOption: map<OptionId, int>, leaders: list<OptionId>, final: bool, asOf }`; with
  `voters: public` and permission, `PollQueries::votersFor(optionId)` pages voter refs (names via the directory port).

### 5.4 Enums

`PollStatus` (`Draft`, `Open`, `Closed`; effective status derives `Closed` when `closesAt <= now`), `ResultsVisibility`
(`Always`, `AfterVote`, `AfterClose`, `ManagersOnly`), `VoterVisibility` (`Public`, `Hidden`), `OptionKind` (`Text`,
`Date`, `DateTime`), `PollAction` (`Create`, `View`, `Vote`, `ViewResults`, `ViewVoters`, `Manage`).

### 5.5 Exceptions (`Domain\Exception`, base `PollKitException`) and codes

| Code | Meaning | HTTP (bundle API / pages) |
|---|---|---|
| `POLL_001` | Invalid poll definition (question, options, rule, zone, dates) with field paths | 422 |
| `POLL_002` | Poll not open (draft, closed, or past `closesAt`) | 409 (domain conflict, no `X-Conflict-Code`) |
| `POLL_003` | Invalid choice (unknown option, count outside `min..max`) | 422 |
| `POLL_004` | Stale version on a manager edit (If-Match) | 412 |
| `POLL_005` | Edit not allowed after the first ballot (Q-PK-5) | 409 |
| `POLL_006` | Limit reached (polls per subject, options) | 422 |
| not found / not visible | Unknown poll, subject not resolvable, `View` denied | 404 |
| access | Visible but action denied | 403 |
| `CONFLICT_001` / `CONFLICT_002` | Transient DB contention (REQ-RUNTIME-003 rule 6) | 409 + `X-Conflict-Code` (`Retry-After` on `CONFLICT_001` only) |

Hosts map codes to their own problem shape (the first consumer app: 410 when the plan is closed for good is the host's decision,
taken before calling the bundle).

## 6. Ports (SPI)

```php
interface PollAccessCheckerInterface {
    public function can(?object $user, PollAction $action, SubjectRef $subject, ?PollView $poll = null): bool;
    public function canForActor(ActorRef $actor, PollAction $action, SubjectRef $subject, ?PollView $poll = null): bool;
}
interface PollSubjectResolverInterface {      // null = unknown or not visible to the actor ⇒ 404
    public function resolve(ActorRef $actor, SubjectRef $subject): ?ResolvedSubject; // label, url, timezone?, tenant key
}
interface PollActorResolverInterface { public function current(): ?ActorRef; }   // default: security user identifier
interface PollVoterDirectoryInterface {         // display names only, batch
    /** @param list<VoterRef> $voters @return array<string, VoterDisplay> */
    public function describe(array $voters, ActorRef $viewer): array;
}
interface PollAudienceResolverInterface {       // NotifyKit bridge: who hears about a close
    /** @return iterable<VoterRef> */ public function onClose(PollView $poll): iterable;
}
interface PollAuditSinkInterface { public function record(PollAuditRecord $record): void; }
```

`PollView` is a read-only snapshot (id, subject, status, createdBy, policies) so the host can grant `Manage` to the
creator only or to the subject's organizer. The bundle never infers access from `createdBy` itself.

## 7. Storage (DBAL, configured connection, `table_prefix` default `nowo_poll_`)

| Table | Columns (main) | Keys / indexes |
|---|---|---|
| `poll` | id, subject_kind, subject_id, question, description, status, mode, min_choices, max_choices, option_kind, timezone, results_visibility, voter_visibility, opens_at, closes_at, closed_at, created_by, created_at, updated_at, version | PK id; idx `(subject_kind, subject_id, created_at)`; idx `(status, closes_at)` |
| `poll_option` | poll_id, id, position, label, day, starts_at, ends_at | PK id; unique `(poll_id, id)`; unique `(poll_id, position)` |
| `poll_ballot` | id, poll_id, voter_id, revision, cast_at, updated_at | PK id; **unique `(poll_id, voter_id)`**; idx `(voter_id)` (erasure) |
| `poll_choice` | ballot_id, poll_id, option_id | PK `(ballot_id, option_id)`; FK `(poll_id, option_id)` → `poll_option(poll_id, id)` ON DELETE CASCADE; FK ballot ON DELETE CASCADE; idx `(poll_id, option_id)` |

- Id / ref columns binary or `C` / `utf8mb4_bin` collation; timestamps UTC (`DATETIME(6)` / `timestamptz`).
- Reference DDL per platform in `docs/INSTALLATION.md`; read-only Doctrine mapping so `doctrine:migrations:diff` in the
  host produces the tables (standard host) or the host copies the DDL (DDD host).
- The FK `(poll_id, option_id)` makes a choice for another poll's option impossible even through a bug.

## 8. Application operations

| Operation | Access (`canForActor`) | Notes |
|---|---|---|
| `create(CreatePoll)` | `Create` on subject | status `Open` (or `Draft` when `draft: true`); limit `max_polls_per_subject` (default 100) counted inside the unit (soft cap: two parallel creates may pass it by one, documented) |
| `edit(EditPoll, version)` | `Manage` | question / description / closesAt / policies; options only before the first ballot; after it: add options only if Q-PK-5 a) |
| `open`, `close`, `reopen(closesAt?)` | `Manage` | close sets `closedAt`; reopen keeps ballots, clears `closedAt`, needs `closesAt` null or in the future |
| `delete` | `Manage` | hard delete, cascades; audited |
| `vote(pollId, list<OptionId>)` | `Vote` | create or replace the actor's ballot; idempotent (same choices ⇒ no revision bump, no event) |
| `withdraw(pollId)` | `Vote` | delete own ballot; idempotent |
| `withdrawFor(pollId, VoterRef)` | `Manage` or host channel | host removes a departed member's ballot (QQ-PK-3) |
| `resetBallots(pollId)` | `Manage` | delete all ballots, audited, bumps `version` (Q-PK-5) |
| `copySubject(from, to)` | host channel | copies polls (question, options, rules, policies) without ballots, as `Open` with dates cleared (first consumer app) |
| `purgeSubject(SubjectRef)` | host channel | deletes polls in chunks of 200 per transaction; idempotent; returns counts (first consumer app) |
| `forgetVoter(VoterRef)` | host / console | GDPR erasure (§13) |
| Queries: `listForSubject` (keyset, 20/page), `show`, `myBallot`, `results` | `View`; `ViewResults` + results policy; `ViewVoters` + `voters: public` | results policy applied in the query, never in Twig only |

`ViewResults` is granted only when the checker grants it **and** the policy allows it: `Always`; `AfterVote` (viewer has a
ballot or the poll is closed); `AfterClose`; `ManagersOnly` (needs `Manage`). Managers always see counts.

## 9. Concurrency (REQ-RUNTIME-003)

### 9.1 Write units

Every operation is one unit on the bundle connection through `TransactionRunnerInterface` (savepoint inside a host
transaction); events and audit dispatched after the outermost commit; the bundle never touches an EntityManager.

### 9.2 Vote

1. `SELECT … FROM poll WHERE id = ? FOR SHARE` (MySQL 8 / MariaDB `LOCK IN SHARE MODE`); missing ⇒ 404.
2. Check effective status with the injected clock (`opensAt <= now < closesAt`, status `Open`); check choices against
   the rule and the poll's options.
3. Upsert ballot: PostgreSQL `INSERT … ON CONFLICT (poll_id, voter_id) DO NOTHING`; MySQL / MariaDB `INSERT … ON
   DUPLICATE KEY UPDATE id = id` (never `INSERT IGNORE`).
4. `SELECT id, revision FROM poll_ballot WHERE poll_id = ? AND voter_id = ? FOR UPDATE`; byte-exact re-check of
   `voter_id`; compare choices; if different: delete choices, insert new ones, `revision + 1`, `updated_at`.
5. No counter on the poll row is touched (it would serialise all voters); the optional tally cache key is ballot count
   + `max(poll_ballot.updated_at)` (Q-PK-3).

Two tabs of the same voter: both share-lock the poll, one inserts, the other's upsert waits and no-ops, then both
serialise on the ballot `FOR UPDATE`; last writer wins; exactly one ballot.

### 9.3 Close and edits

`close` / `edit` / `reopen` / `resetBallots` / `delete`: `SELECT … FOR UPDATE` on the poll (waits for in-flight
votes), compare `version` when given (`POLL_004`), write, `version + 1`. A vote after the close commit sees
`Closed` (`POLL_002`). A vote whose clock read is before `closesAt` and commits just after it is accepted (boundary
documented; at most the lock wait).

### 9.4 Conflicts, retries, replays

Deadlock / lock wait / serialization ⇒ unit replays (transaction-doctrine), then `CONFLICT_001` + `Retry-After`;
`CONFLICT_002` when the request committed earlier (CommitLedger). `vote` and `withdraw` are naturally idempotent;
`create` over the bundle API accepts `Idempotency-Key` (stored 24 h, per actor, replayed answer). Purge chunks are
idempotent; a Messenger redelivery repeats nothing harmful.

## 10. Results and date polls

- Tally: one `SELECT option_id, COUNT(*) FROM poll_choice WHERE poll_id = ? GROUP BY option_id` + ballot count in the
  same statement (CTE) ⇒ one MVCC snapshot; `leaders` = max count (ties kept); `final` = effective status `Closed`.
- Percentages: per option over ballots (multiple choice can exceed 100 % in sum, labelled so).
- Order: options by `position` (manager order); date / datetime polls sorted chronologically at create.
- Display: `date` as a calendar day in the viewer locale (Intl, no zone); `datetime` in the poll's zone with the zone
  shown when it differs from the viewer's; RelativeTime bridge for `closes in 2 days` and "updated 3 min ago"; absolute
  date always available (the first consumer app rule: absolute date for deadlines).

## 11. Access, events, audit

### 11.1 House access pattern (REQ-UI-002)

```yaml
nowo_poll_kit:
    security:
        access_checker: null           # service id implementing PollAccessCheckerInterface (required for UI / API, Q-PK-8)
        allow_unauthenticated: false   # never allows voting without an actor; demos only show read pages
        roles:                         # used only by ConfigurablePollAccessChecker (single-tenant hosts)
            create: [ROLE_ADMIN]
            manage: [ROLE_ADMIN]
            vote: [ROLE_USER]
            view: [ROLE_USER]
            view_voters: [ROLE_USER]
```

- Checker → `PollKitEvents::ACCESS_CHECK` (`PollAccessCheckEvent`: action, subject, poll view, actor, channel;
  `grant()` / `deny()`) → result. `PollKitVoter` exposes `POLL_CREATE`, `POLL_VIEW`, `POLL_VOTE`, `POLL_VIEW_RESULTS`,
  `POLL_VIEW_VOTERS`, `POLL_MANAGE` on `PollPermissionSubject(subject, ?poll)`.
- Default when no checker is configured and UI / API are enabled: container build error with a hint (deny by default);
  `ConfigurablePollAccessChecker` is opt-in and documented as "every user with the role reaches every subject".
- `PollKitGuard` first in every action: no user ⇒ 302 / 401; subject unresolved or `View` denied ⇒ 404; action denied ⇒
  403. Operations re-check with `canForActor` (DDD hosts call operations directly).
- CSRF `nowo_poll_kit` on every session POST (REQ-SEC-005); bundle API with session auth checks the token header.

### 11.2 Events (`Domain\Event`, after commit, ids only)

`PollCreatedEvent`, `PollUpdatedEvent`, `PollOpenedEvent`, `PollClosedEvent` (reason `manual|due`),
`PollReopenedEvent`, `PollDeletedEvent`, `BallotCastEvent` (poll, voter, revision, `changed: bool`),
`BallotWithdrawnEvent`, `BallotsResetEvent`, `SubjectPurgedEvent`. With `voters: hidden`, `BallotCastEvent` still
carries the voter (server-side listeners) and docs warn hosts not to publish it.

### 11.3 Audit

`PollAuditSinkInterface`; default PSR-3 channel `poll_kit` at `notice`; AuditKit bridge (auto, `audit.auditkit:
true`) records after commit: create, edit, open, close, reopen, delete, reset, withdrawFor, purge, forgetVoter. Ballots
are **not** audited by default (`audit.ballots: false`, Q-PK-10): the ballot table is the record. No question text or
labels in audit context, only ids and counts.

## 12. UI and API

### 12.1 Twig component (0.1)

`<twig:NowoPollKit:Poll :subject="subjectRef" :poll="pollId" />` and `<twig:NowoPollKit:SubjectPolls :subject="…" />`:
renders question, options as radio / checkbox (FormKit form), own ballot, results per policy (bars with text counts,
`<meter>`-free accessible markup, tabular figures), close date, manager menu (edit, close, reopen, reset, delete with
UiKit confirm). Works without JS (POST + redirect back to `return_to`, same-origin path only).

### 12.2 Pages (0.1, opt-in `ui.enabled`)

UiKit ListPage / ShowPage / form pages under a host-chosen prefix with `{subjectKind}/{subjectId}`: list, create, show,
edit. Mobile-first, keyboard, visible focus, states in text (REQ-UI-001 / 003, first consumer app). Templates overridable.

### 12.3 JSON API (0.2, opt-in, Q-PK-11)

`<prefix>/poll/v1`: `GET subjects/{kind}/{id}/polls`, `POST subjects/{kind}/{id}/polls`, `GET polls/{id}`, `PATCH
polls/{id}` (If-Match), `POST polls/{id}/{close|reopen}`, `DELETE polls/{id}`, `PUT polls/{id}/ballot`
(`optionIds[]`), `DELETE polls/{id}/ballot`, `GET polls/{id}/results`. Problem JSON with `code`; ETag = `version`.

### 12.4 Stimulus widget (0.2)

Progressive enhancement of the component: vote without reload, refresh results on focus and after voting, optional
interval (default off, minimum 15 s, `ETag` / 304). REQ-ASSETS-005 console line. No realtime transport in 0.x; listeners of the
§11.2 events can feed a host's Mercure / ChatKit realtime.

### 12.5 Console

`nowo:poll-kit:close-due` (emits `PollClosedEvent` reason `due` for polls whose `closesAt` passed, sets `closedAt`;
Scheduler bridge runs it every minute; correctness does not depend on it), `nowo:poll-kit:purge-subject <kind> <id>`,
`nowo:poll-kit:voter:forget <voterId>`. Access: console channel, `ACCESS_CHECK` dispatched so a listener can deny.

### 12.6 NotifyKit bridge (0.2, opt-in, Q-PK-12)

On `PollClosedEvent`: one notification type `poll_kit.closed` to `PollAudienceResolverInterface::onClose()` (default:
voters + creator), deduplicated per poll close, after commit; recipients re-checked with `canForActor(View)`.

## 13. Security and privacy

| Threat | Control |
|---|---|
| Double vote (race, replay, two tabs) | Unique key + upsert + `FOR UPDATE` (§9.2); tests with two connections |
| Vote after close | Poll share lock + clock check in the unit (§9.3) |
| Cross-subject / cross-tenant access (IDOR) | Every query filters by poll id **and** re-resolves its subject through the resolver + checker; 404 on look-alike ids |
| Choice for another poll's option | Composite FK + domain check |
| Leaking hidden voters / early results | Policy enforced in `PollQueries`; API and component share the same DTOs; no voter ids in HTML for hidden polls; tests per policy × role |
| Enumeration of results by option ids in URLs | Results only through `results()` with `ViewResults` |
| XSS through question / labels | Plain text, Twig autoescape, length caps, control chars refused |
| Ballot stuffing by bulk accounts | Out of scope (host identity); optional RateLimiter on vote (`rate_limit.vote: 30/min per actor`) |
| CSRF | §11.1 |

**GDPR.** Ballots are personal data (opinion linked to a person). Stored: voter id, choices, timestamps; no names.
`forgetVoter()`: open polls ⇒ ballot deleted; closed polls ⇒ `voter_id` replaced by a random tombstone so final
counts stay (Q-PK-9); export for access requests via `PollQueries::ballotsOf(VoterRef)` (host builds the file).
`purgeSubject()` for retention. Logs never contain labels, question text or voter ids at levels above `debug`.

## 14. Configuration tree (strict, REQ-SF-006)

```yaml
nowo_poll_kit:
    connection: default
    table_prefix: nowo_poll_
    limits: { max_options: 20, max_polls_per_subject: 100, question_max: 300, label_max: 200 }
    defaults: { results_visibility: after_vote, voter_visibility: public, mode: single }
    allowed_subject_kinds: []          # empty = any kind the resolver accepts; else allow-list
    security: { … }                    # §11.1
    ui: { enabled: false, route_prefix: /polls, layout: '@NowoUiKit/layout.html.twig' }
    api: { enabled: false, prefix: /api }            # served at <prefix>/poll/v1 (0.2)
    rate_limit: { vote: null }
    audit: { auditkit: auto, ballots: false }
    notify: { enabled: false }                        # 0.2
    bridges: { chat_kit: auto, relative_time: auto, scheduler: auto }
```

Runtime settings (REQ-RUNTIME-004): none in 0.x; limits are deploy config.

## 15. Worker mode (REQ-RUNTIME-002)

Stateless services; no poll, user, subject or locale in properties or statics; optional tally cache in a PSR-6 pool
(not in memory); clock injected. Test: 300 requests in one kernel mixing two actors, two subjects and both visibility
policies, no leak, flat memory; Igor + `phpstan-frankenphp` clean.

## 16. Standard vs DDD host (REQ-ARCH-001)

| Topic | Standard host | DDD host (the first consumer app) |
|---|---|---|
| Entry point | Pages + Twig component; voter attributes in own templates | Own controllers / API call `PollOperations` / `PollQueries` from an infrastructure adapter of the Coordination context |
| Access | `ConfigurablePollAccessChecker` or `ACCESS_CHECK` listener | `PollAccessCheckerInterface` adapter asking the Planning context (organizer ⇒ Create / Manage; member ⇒ Vote / View) |
| Storage | Default connection, migrations diff from the read-only mapping | Same MySQL 9.7 connection, DDL copied into the host's migrations |
| Ids | User identifier | Account UUID as `VoterRef`, plan UUID as `SubjectRef('app.plan', …)` |

Both run the same functional suite (fixtures `StandardKernel` and `DddKernel`).

## 17. Adoption by other bundles (bridges, not dependencies)

| Bundle | Today | How it adopts PollKit |
|---|---|---|
| ChatKit (≥ 2.6) | No polls; emoji reactions; typed cards via `ChatCardProviderInterface` (tag `nowo_chat_kit.card_provider`), composer action slots, message menu slots | `PollKit\Bridge\ChatKit\PollCardProvider` (auto when the interface exists): card type `poll`, id = poll UUID, subject `chat.conversation:<publicId>`; `canShare` = `Create` on that subject; `render` per viewer = question + leader + counts per policy, state Locked when `View` denied; actions `Vote` / `Results` (kind `host`, dialog = PollKit component page). A composer slot `/poll` opens the create dialog. ChatKit keeps no PollKit code |
| WikiBundle (2.4) | No polls; no editor embed port | 0.x: host template places `<twig:NowoPollKit:SubjectPolls subject="wiki.page:<uuid>">` under the page; later, if Wiki adds an embed-provider port (Milkdown node `poll:<uuid>`), a bridge in PollKit renders it. Wiki trash / purge ⇒ host listener calls `purgeSubject` |
| TaskBoardBundle (3.18) | No polls ("poll" only means HTTP polling of sync progress); task page / panel template blocks | Host overrides the task block to include the component with `task_board.task:<publicId>`; access via a checker that asks TaskBoard's task access; a panel-section slot in TaskBoard would remove the override (suggestion, not required) |

## 18. Phases

| Slice | Version | Content | Audit |
|---|---|---|---|
| S0 | `main` | Composer, Docker (MySQL 8.4 + 9.x, MariaDB 11.4, PostgreSQL 17), Makefile, CI SF 7.4 / 8.1 / 8.2 × DBs × DBAL 3 / 4, PHPStan max, Igor, Rector, PER-CS, Deptrac, 100 % coverage, Spec Kit baseline, docs skeleton, strict config | — |
| **A** | **0.1.0** | §5–§11, §12.1, §12.2, §12.5, §13–§16; AuditKit + RelativeTime bridges; demo (UiKit, FormKit, two profiles, text and date polls), Playwright e2e + WebP screenshots (moved from B) | **Immediate** (voting integrity, access) |
| **B** | **0.2.0** | JSON API, Stimulus widget, NotifyKit + ChatKit + Scheduler bridges | **Immediate** (new API) |
| C | 0.3.0 | Poll templates, CSV export of results for managers, availability grid if Q-PK-7 b | Batched |
| 1.0.0 | after the first consumer app slice 004 | `bundle-req-audit` 100 %, SEC-004 | Immediate |

## 19. Test strategy (PHPUnit, 100 % PHP + TS coverage, PHPStan max, real databases)

- **Unit:** VOs (exact ids: `Bob` / `bob` / `bob ` / NBSP / ZWSP / NFC vs NFD), choice rules, option uniqueness, date
  kinds across DST and zones, results policy matrix, tally math (ties, multiple choice).
- **Concurrency (two DBAL connections, all three platforms):** same voter twice in parallel ⇒ one ballot; vote vs close
  ⇒ vote either before (counted) or `POLL_002`; two managers edit ⇒ one `POLL_004`; injected deadlock ⇒ replay then
  `CONFLICT_001`; purge during vote ⇒ no orphan choice; connection usable afterwards.
- **Security:** route × profile × policy matrix (guest, non-member, member, manager, hidden voters, after_close) ⇒ 302 /
  401 / 403 / 404 / 200; look-alike subject and voter ids ⇒ 404 / no match; CSRF; hidden voter ids absent from HTML /
  JSON bytes.
- **first consumer app scenario scenario** as a functional test: two voters vote, one changes, each keeps one ballot, tally updates.
- **Worker** (§15), **both host kinds** (§16), **architecture** (Deptrac, §4 rules), **demo e2e** (0.2).

## 20. Docs set

README (worker banner, both host paths), INSTALLATION (DDL), CONFIGURATION, USAGE (subjects, access checker recipes,
Twig component, operations for DDD hosts, plan-style host example), CONCURRENCY, SECURITY, PRIVACY, FRANKENPHP-WORKER-AUDIT,
ARCHITECTURE (Deptrac), API (0.2), UPGRADING, CHANGELOG, Spec Kit baseline.

## 21. REQ mapping

| REQ | Where |
|---|---|
| ARCH-001 (rules 1–8) | §4, §6, §7 (DBAL, no EM flush), §11.2 (events after commit, ids), §14, §16 |
| ARCH-002 Deptrac | §4 |
| RUNTIME-001 | No outbound HTTP; lock timeouts; bounded queries |
| RUNTIME-002 | §15 |
| RUNTIME-003 | §9 (rules 1, 3, 4, 6, 7, 9), §19 concurrency |
| RUNTIME-004 | §14: none in 0.x |
| PHP-001 | final readonly VOs, enums, typed ports |
| SEC-001 / 003 / 004 | docs/SECURITY.md, `.github/SECURITY.md`, immediate audits (§18) |
| SEC-005 CSRF | §11.1 |
| SEC-006 exact ids | §5.1, §7 collations, §9.2 re-check, §19 |
| UI-001 / 002 / 003 | §11.1, §12.1, §12.2 |
| DEMO-001 … 015 | demo on UiKit + FormKit, FrankenPHP, MySQL, Playwright (0.2) |
| I18N-001 … 003 | 7 locales, domain `NowoPollKitBundle`, ICU plurals for counts |
| ASSETS-001 … 005 | §12.4 (0.2) |
| MSG-001 | none in 0.1; NotifyKit bridge after commit (0.2) |
| PERF-001 | keyset list pages, one-statement tally, query budget per page asserted |
| OBS-001 | channel `poll_kit`, no labels / voter ids in logs |
| API path rule | `<prefix>/poll/v1` (§12.3) |
| CS-*, TEST-*, CI-*, DOCS-*, SPECKIT-*, MAKE-*, PKG-*, GIT-* | S0 house template; 100 % before every tag |

## 22. Answers

_Empty until the owner answers Q-PK and the first consumer app answers QQ-PK (`QUESTIONS.md`). Recorded here with the date; the
contract moves to v1.0 when every question has an answer._
