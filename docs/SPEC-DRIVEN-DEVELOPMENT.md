# Spec-driven development

This document is the single entry point for **what PollKitBundle guarantees**, **how it is proven** and **which
`REQ-*` anchors** the Makefile and CI carry. There is no separate executable spec language: **PHPUnit**, **PHPStan**
and **Deptrac** are the normative proof alongside the prose.

## Table of contents

- [Layers kept in sync](#layers-kept-in-sync)
- [User stories](#user-stories)
- [Bundle functional scope](#bundle-functional-scope)
- [Validating the functional spec](#validating-the-functional-spec)
- [Requirement identifiers](#requirement-identifiers)
- [Contributor workflow](#contributor-workflow)
- [Relationship to Engram](#relationship-to-engram)
- [GitHub Spec Kit](#github-spec-kit)
- [See also](#see-also)

## Layers kept in sync

| Layer | Role | Where |
| --- | --- | --- |
| Design contract | Domain model, ports, storage, operations, concurrency, results, access, events, audit, UI, security, configuration, worker design, tests, slices; 0.1.0 deviations in its header | [CONTRACT.md](CONTRACT.md) |
| GitHub Spec Kit baseline | Feature spec (user scenarios, `FR-*`, `SC-*`, non-goals) and the 100 % code inventory of `src/` | [`specs/001-baseline/spec.md`](../specs/001-baseline/spec.md), [`specs/001-baseline/code-inventory.md`](../specs/001-baseline/code-inventory.md), manual in [SPEC-KIT.md](SPEC-KIT.md) |
| Product behaviour | What integrating applications may rely on | [USAGE.md](USAGE.md), [TEMPLATES.md](TEMPLATES.md), [CONFIGURATION.md](CONFIGURATION.md), [INSTALLATION.md](INSTALLATION.md), [ARCHITECTURE.md](ARCHITECTURE.md), [CONCURRENCY.md](CONCURRENCY.md), [SECURITY.md](SECURITY.md), [PRIVACY.md](PRIVACY.md) |
| Traceability anchors | Stable `REQ-*` ids in the Makefile and CI, so PRs and issues can cite tooling behaviour | [Requirement identifiers](#requirement-identifiers) |
| Change management | Consumer-facing deltas | [CHANGELOG.md](CHANGELOG.md), [UPGRADING.md](UPGRADING.md), [RELEASE.md](RELEASE.md) |

Every change that adds, moves or removes a source file updates the baseline spec, the code inventory and the integrator
docs in the same pull request.

## User stories

| ID | Story | Scope | Integrator docs |
| --- | --- | --- | --- |
| US-01 | **As a** member of a group, **I want** to answer a small poll attached to the thing we are deciding on (a plan, a conversation, a page) and change my answer until it closes **so that** we decide without a long thread. | `vote`, `withdraw`, poll card | [USAGE.md](USAGE.md#voting) |
| US-02 | **As an** organiser, **I want** to create a text, date or date-time poll with a single or multiple choice rule, a close date and a results policy **so that** the poll fits the decision. | `create`, `edit`, rules, pages | [USAGE.md](USAGE.md#creating-a-poll) |
| US-03 | **As an** organiser, **I want** to close, reopen, reset, delete and edit a poll safely after people voted **so that** nobody's ballot is silently changed. | Lifecycle, edit lock, versions | [USAGE.md](USAGE.md#editing-after-the-first-ballot), [CONCURRENCY.md](CONCURRENCY.md) |
| US-04 | **As a** viewer, **I want** to see results and voter names only as the poll's policy allows **so that** early results do not steer the vote and hidden voters stay hidden. | Results and voter visibility, `PollQueries` | [USAGE.md](USAGE.md#results-and-voter-visibility), [PRIVACY.md](PRIVACY.md#hidden-voters) |
| US-05 | **As an** integrator, **I want** deny-by-default access decided by my own checker, an event and a voter, with 404 for what a user may not see **so that** polls follow my subjects' membership. | Guard, checkers, event, voter, resolver | [SECURITY.md](SECURITY.md), [USAGE.md](USAGE.md#access-checker-recipes) |
| US-06 | **As a** DDD host, **I want** to call operations and queries with my own ids and channels, map errors and events, and copy the DDL **so that** polls fit my architecture without Symfony types in my domain. | Public API, ports, DDL | [USAGE.md](USAGE.md#ddd--hexagonal-host), [INSTALLATION.md](INSTALLATION.md#reference-ddl) |
| US-07 | **As a** data protection officer, **I want** access exports, erasure and subject purge **so that** ballots follow GDPR. | `ballotsOf`, `forgetVoter`, `purgeSubject` | [PRIVACY.md](PRIVACY.md) |
| US-08 | **As a** platform maintainer, **I want** one ballot per voter under contention and worker-mode safety **so that** the bundle runs on a kept-alive kernel next to live traffic. | Write units, locks, stateless services | [CONCURRENCY.md](CONCURRENCY.md), [FRANKENPHP-WORKER-AUDIT.md](FRANKENPHP-WORKER-AUDIT.md) |

## Bundle functional scope

**Goal:** small decision polls attached to any host object, with exactly one ballot per voter enforced by the
database, tallies computed from the ballots, and access decided by the host.

**In scope (0.1.0):** subjects and exact identifiers, poll model and rules, ballots, operations and queries, tallies
and the optional tally cache, results and voter policies, access guard, checkers, event and voter, DBAL store with
read-only mapping and schema listener, domain events, audit sink with AuditKit bridge, RelativeTime bridge, Twig
functions and components, opt-in pages, console commands, GDPR operations, translations ([CONTRACT.md](CONTRACT.md)
slice A).

**Explicit non-goals:** anonymous or secret ballots, weighted or ranked voting, quorum rules, surveys with free-text
answers, realtime transport, storing voter names or profile data; the JSON API, the Stimulus widget and the NotifyKit,
ChatKit and Scheduler bridges in 0.1 (planned for 0.2.0, [ROADMAP.md](ROADMAP.md)).

**Not in the Packagist API:** `tests/`, `demo/`, `specs/`, `.specify/`, `.cursor/` (excluded from the archive) and the
`@internal` classes. The demo is illustrative only.

## Validating the functional spec

```bash
make test-coverage-100   # PHPUnit (Unit, Integration, Database on SQLite) + 100 % of src/ (target for 0.1.0)
make test-with-db        # Database suite on MySQL 8.4 (REQ-TEST-005); CI adds MariaDB 11.4 and PostgreSQL
make phpstan igor        # PHPStan level max + FrankenPHP worker rulesets, Igor worker-state audit
composer deptrac         # layer rules (REQ-ARCH-002)
composer qa              # cs-check + test
make qa                  # the same in the container
make release-check       # the whole pre-release chain
```

Coverage floor: **100 %** of `src/`. Any behaviour change ships with tests under `tests/`.

## Requirement identifiers

| `REQ-*` | Where | Meaning |
| --- | --- | --- |
| REQ-MAKE-001 / 002 | `Makefile` (`help`, `ensure-up`, `release-check`) | Standard targets, sequential release chain |
| REQ-MAKE-007 | `Makefile` `down-dev` | Stop without removing volumes |
| REQ-MAKE-008 | `Makefile` `update-deps` | Bundle then demo dependency updates (optional monorepo include) |
| REQ-MAKE-010 | `Makefile` `COMPOSE_BIN` | Docker Compose V2 first |
| REQ-MAKE-004 / REQ-I18N-002 | `Makefile` `validate-translations` | YAML syntax and key parity of the locales |
| REQ-TEST-003 / 006 | `Makefile` `test-coverage-100`, `coverage-check` | 100 % gate |
| REQ-TEST-005 | `Makefile` `test-with-db`, `test-coverage-with-db` | Database suite on a server |
| REQ-TEST-011 | `Makefile` `demo-smoke`; CI "Demo smoke" | Demo boots, HTTP 200 |
| REQ-DEMO-013 | `Makefile` `test-e2e`, `demo-screenshots`; `e2e.yml` | Playwright e2e and README screenshots |
| REQ-CS-001 | `Makefile` `validate-phpdoc` | PHPDoc on every class and public method |
| REQ-CS-008 | `Makefile` `igor` | Igor worker-state audit |
| REQ-ARCH-002 | `deptrac.yaml`, `composer deptrac` | Layer dependencies |
| REQ-TWIG-004 / 005 | `Makefile` `check-twig-extra`, `check-no-raw-html-form` | Twig Extra in Twig demos; no raw form tags |
| REQ-REL-003 | `Makefile` `check-open-prs` | No open PRs left at release |
| REQ-GIT-001 | `Makefile` `setup-hooks`, `check-no-cursor-coauthor`, `strip-cursor-coauthor-from-history`; CI job "Git history" | No agent co-author trailers |
| REQ-RUNTIME-003 | CI job "Databases" | Database suite on SQLite, MySQL 8.4, MariaDB 11.4, PostgreSQL 17 |

When scripted behaviour changes, update the matching anchor comment and this table in the same pull request.

## Contributor workflow

1. **Clarify** the behaviour against [CONTRACT.md](CONTRACT.md) and the baseline spec (add or adjust `US-*`, `FR-*`,
   `SC-*` first).
2. **Implement with tests**: a failing test first where practical; keep the 100 % gate, PHPStan, Deptrac, Igor and
   the worker test green.
3. **Anchor scripts**: tooling changes keep or add their `REQ-*` comment.
4. **Ship integrator docs**: USAGE / CONFIGURATION / INSTALLATION (DDL) / SECURITY / CHANGELOG / UPGRADING whenever behaviour or
   configuration changes; refresh `specs/001-baseline/code-inventory.md` when `src/` files change.

## Relationship to Engram

[ENGRAM.md](ENGRAM.md) covers the organisation-wide plane (Engram MCP memory, `.cursor/mcp.json`, checklist hygiene).
This document covers the product plane (behaviour and traceability). Neither replaces the other; Engram points here
for local `REQ-*` traceability.

## GitHub Spec Kit

The repository is initialised for GitHub Spec Kit (`specify init --here --force --integration cursor-agent --script
sh`; `.specify/`, Cursor Agent skills in `.cursor/skills/speckit-*`). The full manual (install, initialise, navigate
`.specify/` vs `specs/`, skills) is [SPEC-KIT.md](SPEC-KIT.md). The baseline lives in
[`specs/001-baseline/`](../specs/001-baseline/): `spec.md` (scenarios, requirements, success criteria) and
`code-inventory.md` (every file of `src/` mapped to `FR-*`). Keep the inventory aligned with `src/` in every pull
request that adds, moves or removes a source file.

## See also

- [GitHub Spec Kit](SPEC-KIT.md) · [Baseline spec](../specs/001-baseline/spec.md)
- [Usage](USAGE.md) · [Templates](TEMPLATES.md) · [Configuration](CONFIGURATION.md) · [Installation](INSTALLATION.md)
- [Contributing](CONTRIBUTING.md) · [Release](RELEASE.md)
- [Demo with FrankenPHP](DEMO-FRANKENPHP.md) · [FrankenPHP worker audit](FRANKENPHP-WORKER-AUDIT.md)
