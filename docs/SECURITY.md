# Security

## Table of contents

- [Scope](#scope)
- [Attack surface](#attack-surface)
- [Threat model](#threat-model)
- [Mitigations](#mitigations)
  - [Deny by default](#deny-by-default)
  - [House access pattern](#house-access-pattern)
  - [Not found before forbidden](#not-found-before-forbidden)
  - [Host channel](#host-channel)
  - [Exact identifiers](#exact-identifiers)
  - [Results and voter policy](#results-and-voter-policy)
  - [Output](#output)
- [Secrets and cryptography](#secrets-and-cryptography)
- [Logging](#logging)
- [Permissions and exposure](#permissions-and-exposure)
- [Limits, DoS and timeouts](#limits-dos-and-timeouts)
- [CSRF and pages](#csrf-and-pages)
- [Dependency and updates](#dependency-and-updates)
- [Residual risks](#residual-risks)
- [Release security checklist (12.4.1)](#release-security-checklist-1241)
- [Reporting](#reporting)

## Scope

This document covers PollKitBundle 0.1.x: the domain rules, `PollOperations` / `PollQueries`, the DBAL store and
mapping, the access guard, checkers and voter, the Twig functions and components, the opt-in pages, the console
commands and the AuditKit / RelativeTime bridges. The 0.2 JSON API and Stimulus widget get their own section and
audit. Privacy (GDPR) is in [PRIVACY.md](PRIVACY.md); the policy for reporting vulnerabilities is in
[`.github/SECURITY.md`](../.github/SECURITY.md).

## Attack surface

| Surface | Input | Notes |
| --- | --- | --- |
| Pages (`ui.enabled`) | Route parameters (`kind`, `id`, `poll`, `action`), form fields, `return_to` | Opt-in; CSRF, access on every action |
| Twig functions / components | Subject keys and poll ids from host templates | May carry values from the URL of the host page |
| PHP API | `PollOperations`, `PollQueries` arguments from a host's own API or handlers | Every call re-checks access |
| Console commands | Subject kind / id, voter id | Operator channel (shell access) |
| Database | Four tables written through DBAL with bound parameters | Prefix validated against `^[a-z][a-z0-9_]{0,15}$` |
| Configuration | `nowo_poll_kit` tree, Flex recipe | Strict tree; no secrets; no `.env` setting |
| Bridges | AuditKit (audit sink), RelativeTime (formatting) | Optional, switchable |

## Threat model

| Threat | Control |
| --- | --- |
| Double vote (race, replay, two tabs, double click) | Unique `(poll_id, voter_id)` + platform upsert + `FOR UPDATE` on the ballot ([CONCURRENCY.md](CONCURRENCY.md#one-ballot-per-voter)); identical re-votes write nothing |
| Vote after close | Poll share lock + clock check inside the vote unit; no dependency on the close-due command |
| Cross-subject / cross-tenant access (IDOR) | Every call loads the poll by id, re-resolves its subject through the resolver and asks the checker; pages and components also require the poll to belong to the subject in the URL / tag; 404, never 403, for what the actor may not see |
| Choice for another poll's option | Domain check (`unknown_option`) + composite foreign key `choice (poll_id, option_id) → option (poll_id, id)` |
| Leaking hidden voters or early results | The policy is enforced in `PollQueries` (one read model for pages, component and host APIs); `votersFor()` refuses `voters: hidden` polls to everyone; no voter ids in the HTML of hidden polls |
| Look-alike voters or subjects (`Bob` / `bob `, NBSP, zero-width) | [Exact identifiers](#exact-identifiers) |
| Privilege escalation through the role checker | Opt-in only; documented as single-tenant; it grants nothing to non-session actors |
| Forged host operations (purge, erasure, copy) | Trusted channels only (`console`, `host`), never reachable from the pages; `access_check` listeners can still deny copy, purge and `withdrawFor` |
| XSS through question, description or labels | Plain text only, Twig autoescape, length caps, control characters refused, line breaks only in the description |
| Open redirect through `return_to` | Same-origin absolute paths only (no scheme, no `//`, no backslash); else the poll page |
| CSRF | Token id `nowo_poll_kit` on every POST; build fails when the pages are on without form CSRF |
| Ballot stuffing by bulk accounts | Out of scope (host identity); optional per-actor rate limiter on page votes |
| Information leak through errors | Static messages and translation keys; field paths, never submitted values; 404 pages for malformed ids |
| Stale manager edits | Optimistic `version` checks (`POLL_004`), edit-lock rules after the first ballot |

## Mitigations

### Deny by default

Without `security.access_checker` every decision on a non-trusted channel is denied by `DenyAllPollAccessChecker`.
`ui.enabled: true` without a checker fails the container build. The recipe ships with the pages off and no checker.
`allow_unauthenticated` (off by default) only lets visitors read what the checker's `can(null, …)` allows; it never
allows voting, creating or managing.

### House access pattern

REQ-UI-002: `PollAccessCheckerInterface` (the host's default decision) → `nowo_poll_kit.access_check` event (listeners
`grant()` or `deny()`; a deny sticks) → `PollKitVoter` (`POLL_CREATE`, `POLL_VIEW`, `POLL_VOTE`, `POLL_VIEW_RESULTS`,
`POLL_VIEW_VOTERS`, `POLL_MANAGE`) for `is_granted()`. The operations and queries ask the same guard on every call;
the voter is a convenience for templates, not the enforcement point.

The guard chooses the checker method by actor: the session user's own actor → `can($user, …)`; any other actor (an
API account id, a Messenger handler) → `canForActor($actor, …)`; the system actor gets `View` / `ViewResults` only and
only with `allow_unauthenticated`. A web request can therefore not act as another voter by passing a different
`ActorRef`: that actor goes to `canForActor()`, which the role checker always denies.

### Not found before forbidden

A subject kind outside `allowed_subject_kinds`, a subject the resolver does not return (or returns as a different
subject), `View` denied on the subject or the poll, an unknown poll, or a poll under another subject: all answer
`PollNotFoundException` (404). Only a visible poll with the action denied answers `AccessDeniedException` (403). Ids
cannot be probed.

### Host channel

`copySubject`, `purgeSubject`, `forgetVoter`, `closeDue`, `withdrawFor` (without `Manage`) and `ballotsOf` require an
actor on the `console` or `host` channel. The pages and the components always use the `web` channel; the actor
resolver of the pages cannot return a trusted channel unless the host replaces it with one that does (do not).
Every one of them dispatches `access_check` (per poll for `forgetVoter` and `closeDue`, which skip a denied poll), so
a host listener can still deny.

### Exact identifiers

REQ-SEC-006: `SubjectRef`, `VoterRef`, `PollId`, `OptionId` and `BallotId` compare byte for byte; nothing is trimmed,
lower-cased or Unicode-normalised; control characters are refused; UUIDs must be canonical lower case. On MySQL /
MariaDB the identifier columns use binary NO PAD collations (`utf8mb4_0900_bin`, `utf8mb4_nopad_bin`), and
`claimBallot()` re-checks the stored voter id with `===` before writing, so a misconfigured collation fails closed. Ids
starting with `#forgotten:` are refused as voters (they mark erased ballots). Option labels are compared after NFC
normalisation for duplicates only.

### Results and voter policy

`PollQueries::show()` returns results only when the policy allows them for that viewer (managers always);
`results()` throws `ACCESS_DENIED` otherwise; `votersFor()` requires results visible + `voters: public` +
`ViewVoters`. Hidden voters are hidden from managers too. The component and the pages render from these read models.

### Output

Every text is rendered with Twig autoescape; the bundle has no `|raw` on user data. Responses of the pages carry
`Cache-Control: no-store, private`. Date-time labels show the poll's zone explicitly.

## Secrets and cryptography

The bundle handles no secrets and no cryptography. Ids are UUID v7 (`random_bytes`); tombstones of erased voters use a
fresh UUID so they match no voter and cannot be reversed.

## Logging

The PSR-3 audit sink logs the action, the channel, the subject key, the poll id, the time and counts at
`audit.log_level`; it drops the actor id and never logs voter ids, the question, labels or choices. The AuditKit bridge
records the action as `poll_kit.<action>` with the subject key as target and the same context **including the actor
id** (who managed the poll; with `audit.ballots`, who voted), so the action log is personal data under the host's
retention. `ballot.cast` / `ballot.withdraw` are audited only with
`audit.ballots: true`.

## Permissions and exposure

| Exposure | Default |
| --- | --- |
| Routes | None until `ui.enabled: true` and the routes import |
| Decisions | Denied (deny-all checker) |
| Console | Granted on the `console` channel (host operations); purge can be denied by a listener |
| Twig functions | Render nothing without a viewer, for unknown polls or when `View` is denied |
| Public services | `PollOperations`, `PollQueries`, `PollKitGuard` (for host code; the guard is not an HTTP surface) |

## Limits, DoS and timeouts

- Options per poll (`limits.max_options`, ≤ 50), polls per subject (soft cap), text lengths, `page_size` ≤ 100,
  `batch_size` ≤ 1000, component limit ≤ 20, voter names on a card ≤ 50.
- Every list is keyset-paged; tallies are one indexed statement per poll; the optional PSR-6 cache absorbs bursts of
  reads.
- `rate_limit.vote` limits page votes per actor. Hosts with an API apply their own limiter.
- Write units replay at most `transaction.max_attempts` times with backoff, then answer 409.

## CSRF and pages

All state changes are POST with a CSRF token (`nowo_poll_kit`); GET on an action route only renders a confirmation
page. `CsrfProtectionPass` fails the build when the pages are on and form CSRF is off. Redirects after a POST go only to
same-origin paths. The firewall's entry point handles visitors without a user.

## Dependency and updates

Runtime dependencies: Symfony components, Doctrine DBAL / ORM, `nowo-tech/transaction-contract`,
`nowo-tech/transaction-doctrine`; UI packages only when the pages are on. `composer audit` runs in CI and before every
tag; Dependabot / Renovate keep the lock of the dev tools current.

## Residual risks

- **Host checker**: the bundle cannot know who belongs to a subject. A checker that grants too much, or a host voter
  that grants `POLL_*` (Symfony's `affirmative` strategy), overrides the bundle's deny-by-default.
- **Role checker**: `access_checker: roles` gives every user with the role access to every subject. Single-tenant
  hosts only.
- **Hidden is not secret**: `voters: hidden` hides names in the UI and the read models; the database, backups, host
  listeners of `BallotCastEvent` and anyone with database access can still link ballots to voters.
- **Soft poll cap**: parallel creates may exceed `max_polls_per_subject` ([CONCURRENCY.md](CONCURRENCY.md#limits-under-contention)).
- **Tally cache**: a result may be up to `results.cache_ttl` seconds old.
- **Subject ids with `/`**: not addressable by the pages (404); use the component or the API.
- **Console**: any shell user can run `forgetVoter` and `closeDue`. An `access_check` listener may deny a poll; that
  poll is skipped, `ForgetResult::$skipped` counts it and `voter:forget` exits 3 (`EXIT_INCOMPLETE`).
- **Effects inside host transactions**: events, audit and cache evictions wait for the host's outermost commit and are
  dropped on its rollback ([CONCURRENCY.md](CONCURRENCY.md#host-transactions)).
- **Incomplete erasure**: when a listener denies some polls, `nowo:poll-kit:voter:forget` prints a warning and exits
  with code 3 (`VoterForgetCommand::EXIT_INCOMPLETE`), never 0; a scheduled erasure job must treat it as a failure and
  run again once allowed.

## Release security checklist (12.4.1)

Confirm before each 0.x tag and 1.0.0 in the release PR or tag note:

| # | Item | How |
| --- | --- | --- |
| 1 | SECURITY.md current | This file and [`.github/SECURITY.md`](../.github/SECURITY.md) (supported versions) |
| 2 | `.env` ignored | `.gitignore` covers `.env`; demos ship `.env.example` with placeholders only |
| 3 | No secrets in the repository | No credential in code, tests, fixtures, demos or docs (GitGuardian / `gitleaks`) |
| 4 | Safe configuration and recipe | Recipe and defaults: pages off, deny-all checker, no unauthenticated access, ballots not audited |
| 5 | Input / output | Exact identifiers, length caps, control characters refused, autoescape, same-origin `return_to` |
| 6 | Dependencies | `composer audit` clean (CI and before the tag) |
| 7 | No personal data in logs | Static messages; no voter ids, questions, labels or choices in logs; AuditKit context documented |
| 8 | Cryptography | None handled; ids from `random_bytes` |
| 9 | Permissions and exposure | Guard / checker / event / voter matrix tests green; pages 404 / 403 matrix green |
| 10 | Limits / DoS | Caps and paging unchanged or documented; rate limiter documented |
| 11 | AI security audit (REQ-SEC-004) | Immediate audit of the slice recorded with a passing grade in `BUNDLES_SECURITY_ANALYSIS.md`, every blocking finding fixed |

## Reporting

Report vulnerabilities privately by e-mail to **hectorfranco@nowo.tech** or through GitHub Security Advisories of
`nowo-tech/PollKitBundle`. Please do not open a public issue. See [`.github/SECURITY.md`](../.github/SECURITY.md).
