# Roadmap

## Table of contents

- [Slices](#slices)
- [0.1.0: polls, ballots, component and pages](#010-polls-ballots-component-and-pages)
- [0.2.0: JSON API, Stimulus widget and bridges](#020-json-api-stimulus-widget-and-bridges)
- [0.3.0: templates, export and availability grid](#030-templates-export-and-availability-grid)
- [Road to 1.0.0](#road-to-100)
- [Non-goals](#non-goals)

## Slices

| Slice | Version | Content | Security audit |
| --- | --- | --- | --- |
| S0 | `main` | Scaffold: Composer, Docker databases, Makefile, CI, PHPStan, Rector, PER-CS, Deptrac, Spec Kit, strict configuration | — |
| A | 0.1.0 | Domain, operations, queries, DBAL store, access pattern, Twig component, opt-in pages, console, AuditKit and RelativeTime bridges, demo | Immediate (voting integrity, access) |
| B | 0.2.0 | JSON API, Stimulus widget, NotifyKit, ChatKit and Scheduler bridges, Playwright e2e | Immediate (new API) |
| C | 0.3.0 | Poll templates, CSV export of results, availability grid | Batched |
| — | 1.0.0 | Stable API after the first host (the first consumer app) ships | Immediate |

## 0.1.0: polls, ballots, component and pages

See [CHANGELOG.md](CHANGELOG.md#unreleased). Still open before the tag:

- 100 % PHP coverage; the two-connection concurrency suite on MySQL, MariaDB and PostgreSQL; the route × profile ×
  policy security matrix; the worker test (300 requests in one kernel); Deptrac architecture rules in `tests/`.
- MySQL 9.x in the CI database matrix.
- `demo/symfony8` (FrankenPHP worker, MySQL, UiKit / FormKit, a manager and a member, text and date polls).
- Immediate security audit (REQ-SEC-004).

## 0.2.0: JSON API, Stimulus widget and bridges

- **JSON API** (opt-in `api.enabled`, served at `<prefix>/poll/v1`): list and create polls of a subject, show, edit
  (`If-Match` = `version`), close, reopen, delete, put and delete the own ballot, results; problem JSON with the error
  `code`; `ETag` = `version`; `CONFLICT_001` / `CONFLICT_002` from `ConcurrencyConflict::$committed`.
- **Stimulus widget**: progressive enhancement of the component (vote without reload, refresh results on focus and
  after voting, optional interval of at least 15 s with `ETag` / 304), REQ-ASSETS-005 console line. No realtime
  transport; listeners of the domain events can feed a host's Mercure or ChatKit realtime.
- **NotifyKit bridge** (opt-in): one notification type `poll_kit.closed` on `PollClosedEvent` to a
  `PollAudienceResolverInterface` (default: voters and creator), deduplicated per close, recipients re-checked with
  `canForActor(View)`.
- **ChatKit bridge**: a `poll` card provider (subject `chat.conversation:<publicId>`, per-viewer rendering, vote and
  results actions) and a `/poll` composer action, enabled when ChatKit's card provider interface exists.
- **Scheduler bridge**: a schedule that runs the close-due sweep every minute.

## 0.3.0: templates, export and availability grid

- Poll templates (a host-defined question with options, for example "Which day?" with the next seven days).
- CSV export of results for managers (counts per option; voter names only for public polls).
- Availability grid (yes / if need be / no per date-time option).

## Road to 1.0.0

- First host in production (the first consumer app), API stable for two minors.
- `bundle-req-audit` at 100 %, REQ-SEC-004 audit of the 1.0 surface.
- Remove deprecations collected during 0.x; document every change in [UPGRADING.md](UPGRADING.md).

## Non-goals

- Anonymous or secret ballots (cryptographic voting), weighted votes, ranked choice and quorum rules.
- Surveys and forms with free-text answers (use FormKit / a form builder).
- Realtime transport inside the bundle.
- Storing names, e-mail addresses or profile data of voters.
