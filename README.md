# Poll Kit Bundle

[![CI](https://github.com/nowo-tech/PollKitBundle/actions/workflows/ci.yml/badge.svg)](https://github.com/nowo-tech/PollKitBundle/actions/workflows/ci.yml) [![Packagist Version](https://img.shields.io/packagist/v/nowo-tech/poll-kit-bundle.svg?style=flat)](https://packagist.org/packages/nowo-tech/poll-kit-bundle) [![Packagist Downloads](https://img.shields.io/packagist/dt/nowo-tech/poll-kit-bundle.svg)](https://packagist.org/packages/nowo-tech/poll-kit-bundle) [![License](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE) [![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php)](https://php.net) [![Symfony](https://img.shields.io/badge/Symfony-7.4%20%7C%208.0%20%7C%208.1%20%7C%208.2-000000?logo=symfony)](https://symfony.com) [![GitHub stars](https://img.shields.io/github/stars/nowo-tech/PollKitBundle.svg?style=social&label=Star)](https://github.com/nowo-tech/PollKitBundle) [![Coverage](https://img.shields.io/badge/Coverage-100%25-brightgreen)](#tests-and-coverage)

> ⭐ **Found this useful?** Install it from [Packagist](https://packagist.org/packages/nowo-tech/poll-kit-bundle) and give it a star on [GitHub](https://github.com/nowo-tech/PollKitBundle): it helps us maintain and improve the project.

**Small decision polls for Symfony, attached to your own objects.** A poll hangs off any host object (a plan, a chat
conversation, a wiki page, a task) through an opaque subject `kind` + `id`; it has a question, 2 or more text, date or
date-time options (20 at most by default) and a single or multiple choice rule. Each voter has **one ballot per poll, enforced by the
database**, and may change or withdraw it until the poll closes. Tallies are computed from the ballots in one
statement, so they never drift. Who may create, see, vote, see results, see voter names or manage is decided by
**your** access checker: nothing is granted by default.

**Standard Symfony by default, DDD / hexagonal opt-in:** a standard host drops the Twig component into its pages or
turns on the bundle's UiKit pages; a DDD host calls `PollOperations` / `PollQueries` from its own controllers and API
and plugs its own access checker, subject resolver and actor mapping. The public API is interfaces and value objects
with no Symfony, Doctrine or HTTP types; the four bundle tables are mapped read-only and written through DBAL, so the
bundle never flushes, clears or resets an entity manager.

> 📋 **Compatible with Symfony 7.4, 8.0, 8.1 and 8.2** · PHP 8.2+ (Symfony 8.x requires PHP 8.4+)

![FrankenPHP Friendly Worker Mode](docs/images/frankenphp-friendly.png)

This bundle is **FrankenPHP worker mode friendly**.

## Screenshots

<table>
  <tr>
    <td width="50%"><a href="docs/images/demo/plan-polls.webp"><img src="docs/images/demo/plan-polls.webp" alt="Plan page with a date poll and a text poll: the vote forms, the results after voting and the withdraw action" width="100%"></a></td>
    <td width="50%"><a href="docs/images/demo/create-poll.webp"><img src="docs/images/demo/create-poll.webp" alt="New poll page: question, kind of answers, time zone, answers one per line, results visibility and close date" width="100%"></a></td>
  </tr>
  <tr>
    <td><strong>Polls on a host page</strong>: <code>&lt;twig:NowoPollKit:SubjectPolls&gt;</code> with the vote form, the results after voting (with names) and the withdraw action; the date poll keeps its results hidden until the close.</td>
    <td><strong>New poll</strong>: the organiser writes a date poll (days read in the plan's time zone), one or several answers, results visibility, names and an optional close date.</td>
  </tr>
</table>

## Features

- **Subjects**: polls attach to `SubjectRef(kind, id)` (`app.plan`, `chat.conversation`, `wiki.page`, …); ids are
  opaque host ids compared byte for byte (`Bob` never matches `bob ` or a look-alike), an optional
  `allowed_subject_kinds` allow-list and a host **subject resolver** that answers 404 for unknown or invisible subjects.
- **Options**: `text`, `date` (a calendar day, no zone) or `datetime` (a UTC instant with an optional end, shown in
  the poll's IANA zone); one kind per poll; date and date-time options sorted chronologically; duplicates refused
  (labels compared after NFC normalisation, stored as typed); local times inside a DST gap refused.
- **Choice rule**: single choice, or multiple choice with `min` / `max` selections.
- **One ballot per voter**: unique `(poll_id, voter_id)`, a platform upsert and a row lock, so a double click or two
  tabs end with exactly one ballot; an identical re-vote changes nothing; change or withdraw until the poll closes.
- **Lifecycle**: `draft → open → closed` and reopen; closing is manual or at `closesAt`, checked with the injected
  clock inside the vote transaction (no scheduler needed); `nowo:poll-kit:close-due` records the close and dispatches
  the event.
- **Results policy** per poll: counts visible `always`, `after_vote`, `after_close` or `managers_only`; voter names
  `public` or `hidden` (hidden from everyone, managers included; **not a secret ballot**, see
  [PRIVACY.md](docs/PRIVACY.md)). The policy is applied in `PollQueries`, never only in a template.
- **Edits after the first ballot**: question, description and close date stay editable, the results policy may only
  become more open, options may be added but not edited or removed; a manager can reset all ballots (audited).
- **Tallies** from the ballots in one statement (one snapshot), ties kept as leaders, percentages per ballot (multiple
  choice may sum above 100 %), an optional short PSR-6 cache keyed by the poll version.
- **Access**: deny by default; `PollAccessCheckerInterface` → `nowo_poll_kit.access_check` event (a deny sticks) →
  voter attributes `POLL_CREATE`, `POLL_VIEW`, `POLL_VOTE`, `POLL_VIEW_RESULTS`, `POLL_VIEW_VOTERS`, `POLL_MANAGE`; an
  opt-in role checker for single-tenant hosts.
- **Concurrency** (REQ-RUNTIME-003): one transaction-doctrine write unit per operation, the poll row `FOR SHARE` on
  votes and `FOR UPDATE` on manager changes, `version` checks for If-Match style edits (`POLL_004`), replays on
  deadlock, `ConcurrencyConflict` after the last attempt ([CONCURRENCY.md](docs/CONCURRENCY.md)).
- **GDPR**: `forgetVoter()` deletes ballots in open polls and tombstones them in closed polls; `ballotsOf()` for
  access requests; `purgeSubject()` for retention; no names, mails or profile data stored.
- **Audit**: poll lifecycle and manager actions (never individual ballots unless `audit.ballots`) through a PSR-3 sink
  or the AuditKit bridge; ids and counts only.
- **UI** (opt-in): the `nowo_poll_kit_poll()` / `nowo_poll_kit_subject_polls()` Twig functions and the
  `<twig:NowoPollKit:Poll>` / `<twig:NowoPollKit:SubjectPolls>` components; list, create, show and edit pages on UiKit
  scaffolds with FormKit forms and CSRF; everything works without JavaScript.
- **Console**: `nowo:poll-kit:close-due`, `nowo:poll-kit:purge-subject`, `nowo:poll-kit:voter:forget`.
- FrankenPHP worker mode, kernel kept alive and **not reset**: stateless services, no memo in process memory
  ([FRANKENPHP-WORKER-AUDIT.md](docs/FRANKENPHP-WORKER-AUDIT.md)).
- 10 locales (en, es, ca, eu, gl, fr, pt, it, de, nl), translation domain `NowoPollKitBundle`.

## Installation

```bash
composer require nowo-tech/poll-kit-bundle
```

With Symfony Flex the recipe registers the bundle, writes `config/packages/nowo_poll_kit.yaml` and
`config/routes/nowo_poll_kit.yaml`. Create the four bundle tables with your migrations or the Doctrine schema tool
(or copy the reference DDL), then plug your access checker
([docs/INSTALLATION.md](docs/INSTALLATION.md)):

```bash
bin/console doctrine:migrations:diff     # nowo_poll, nowo_poll_option, nowo_poll_ballot, nowo_poll_choice
bin/console doctrine:migrations:migrate
```

## Requirements

- PHP >= 8.2, < 8.7 (CI: 8.2 to 8.5) with `ext-intl` (localised dates), `ext-json` and `ext-mbstring`
- Symfony 7.4, 8.0, 8.1 or 8.2; Doctrine DBAL 3.8.2+ / 4, ORM 3.7+, DoctrineBundle 2.8+ / 3
- `nowo-tech/transaction-contract` ^1.1, `nowo-tech/transaction-doctrine` ^1.10.1
- MySQL 8.4 / 9.x, MariaDB 11.4, PostgreSQL 16+ or SQLite
- Optional: `symfony/security-bundle` (voter, role checker, user identifier as actor), `symfony/twig-bundle` (Twig
  functions), `symfony/ux-twig-component` (components), `nowo-tech/ui-kit-bundle` ^2.74.1 +
  `nowo-tech/form-kit-bundle` ^2.25.1 + `symfony/form` (pages), `nowo-tech/audit-kit-bundle` (audit bridge),
  `nowo-tech/relative-time-bundle` (relative close dates), `symfony/cache` (tally cache), `symfony/rate-limiter`
  (vote limit)

## Configuration

Zero configuration boots: the operations and the console work, and every web decision is denied until you decide.
A host with members plugs a checker and a subject resolver:

```yaml
nowo_poll_kit:
    security:
        access_checker: App\Poll\PlanPollAccessChecker   # or "roles" for single-tenant hosts
    subject_resolver: App\Poll\PlanSubjectResolver
    voter_directory: App\Poll\MemberDirectory
    allowed_subject_kinds: [app.plan]
    ui:
        enabled: true            # fails the build without security.access_checker (deny by default)
        route_prefix: /polls
```

Every key, its default and its range: [docs/CONFIGURATION.md](docs/CONFIGURATION.md).

## Usage

**PHP API** (both host kinds; what a DDD host calls from its own controllers):

```php
use Nowo\PollKitBundle\Application\Command\CreatePoll;
use Nowo\PollKitBundle\Domain\Enum\{Channel, OptionKind};
use Nowo\PollKitBundle\Domain\Model\{ActorRef, ChoiceRule, OptionInput, SubjectRef};

$actor   = new ActorRef($accountId, Channel::Api);
$subject = new SubjectRef('app.plan', $planId);

$pollId = $operations->create(new CreatePoll(
    $subject,
    'Which day?',
    [OptionInput::date('2026-12-18'), OptionInput::date('2026-12-19')],
    OptionKind::Date,
    ChoiceRule::single(),
), $actor);

$operations->vote($pollId, [$optionId], $actor);   // cast or change; idempotent
$details = $queries->show($pollId, $actor);         // own ballot, results per policy, flags
$operations->close($pollId, $actor, $details->poll->version);
```

**Twig** (standard host, `subject` is a `SubjectRef` or a `kind:id` key):

```twig
{{ nowo_poll_kit_subject_polls('app.plan:' ~ plan.id, 5) }}
<twig:NowoPollKit:Poll subject="app.plan:{{ plan.id }}" poll="{{ pollId }}" />
{% if is_granted('POLL_CREATE', nowo_poll_kit_permission('app.plan:' ~ plan.id)) %}…{% endif %}
```

**Pages** (`ui.enabled`): `/polls/{kind}/{id}` (list), `/new`, `/{poll}`, `/{poll}/edit`, `/{poll}/vote` and the
POST actions `withdraw`, `open`, `close`, `reopen`, `reset`, `delete` (each with a no-JavaScript confirmation page).

**Console**: `nowo:poll-kit:close-due` (cron or Scheduler), `nowo:poll-kit:purge-subject <kind> <id> --yes`,
`nowo:poll-kit:voter:forget <voterId> --yes`.

Subjects, access checker recipes, the component, every operation and query with its errors, the pages, the events
and a full DDD host example: [docs/USAGE.md](docs/USAGE.md).

## Security model

- **Deny by default.** Without `security.access_checker`, `DenyAllPollAccessChecker` answers no to every web and API
  decision; enabling `ui.enabled` without a checker **fails the container build** with a hint. The role checker
  (`access_checker: roles`) is opt-in and means "every user with the role reaches every subject".
- **House access pattern** (REQ-UI-002): your `PollAccessCheckerInterface` (`can()` for the security user,
  `canForActor()` for API / Messenger / host calls) gives the default decision → every `nowo_poll_kit.access_check`
  listener may `grant()` or `deny()` it (a deny sticks) → the `POLL_*` voter exposes the same decision to
  `is_granted()`. Operations and queries re-check access on every call, so a DDD host gets the same rules without the
  pages.
- **Not found before forbidden**: an unknown subject, a subject your resolver does not return, `View` denied or a poll
  under another subject answers 404; a visible poll with the action denied answers 403; no user answers the firewall's
  entry point (302 / 401).
- **Host channel**: copy, purge, voter erasure and the close-due sweep run only on the trusted `console` / `host`
  channels.
- CSRF on every POST (token id `nowo_poll_kit`; the build fails with the pages on and form CSRF off), plain-text
  questions and labels with Twig autoescape, same-origin `return_to` only, `Cache-Control: no-store, private`.

Threat model, residual risks and the release checklist: [docs/SECURITY.md](docs/SECURITY.md).

## Demo

`demo/symfony8` (Symfony 8.2, PHP 8.5, FrankenPHP worker mode without kernel reset, MySQL 9.7, http://localhost:8281)
runs the UiKit layout, the pages under `/polls` and `<twig:NowoPollKit:SubjectPolls>` on a host page per plan, with a
text poll and a date poll from the fixtures and the role checker: `organiser` (ROLE_ADMIN) creates and manages,
`member` and `member2` (ROLE_USER) vote; password `demo`. `make -C demo up-symfony8`, then `make demo-smoke` and
`make test-e2e`; `make demo-screenshots` refreshes the [screenshots](#screenshots). See [docs/DEMO-FRANKENPHP.md](docs/DEMO-FRANKENPHP.md).

## Documentation

- [Installation](docs/INSTALLATION.md)
- [Configuration](docs/CONFIGURATION.md)
- [Usage](docs/USAGE.md)
- [Templates](docs/TEMPLATES.md)
- [Contributing](docs/CONTRIBUTING.md)
- [Code of Conduct](CODE_OF_CONDUCT.md)
- [Changelog](docs/CHANGELOG.md)
- [Upgrading](docs/UPGRADING.md)
- [Release](docs/RELEASE.md)
- [Security](docs/SECURITY.md)
- [Engram](docs/ENGRAM.md)
- [Spec-driven development](docs/SPEC-DRIVEN-DEVELOPMENT.md)
- [GitHub Spec Kit](docs/SPEC-KIT.md)
- [Roadmap](docs/ROADMAP.md)

### Additional documentation

- [Architecture](docs/ARCHITECTURE.md)
- [Concurrency](docs/CONCURRENCY.md)
- [FrankenPHP worker audit](docs/FRANKENPHP-WORKER-AUDIT.md)
- [Privacy](docs/PRIVACY.md)
- [Contract](docs/CONTRACT.md)
- [Demo with FrankenPHP](docs/DEMO-FRANKENPHP.md)
- [GitHub Actions CI](docs/GITHUB_CI.md)
- [PSR evaluation](docs/PSR.md)

## Tests and coverage

- Unit, integration and database suites (PHPUnit): value objects and exact identifiers, choice rules, option rules
  (duplicates, NFC, DST gaps, zones), the results policy per viewer, tally math (ties, multiple choice), the lifecycle
  and every operation and query, GDPR erasure (delete and tombstone), the tally cache, the platform SQL branches
  (upsert, locks, collations, foreign keys), the write unit (replay, conflict, savepoint inside a host transaction) and
  the container wiring of a standard and a DDD host, the pages over HTTP (status matrix per profile, CSRF, stale
  versions, rate limit, hidden voters absent from the HTML), the Twig functions and components, the console commands,
  a 300-request worker-mode run without kernel reset, and two-connection races on real servers (vote vs close locks,
  parallel first ballots, look-alike voter ids). The database suite runs on SQLite and, in CI, on MySQL 8.4 and 9.7,
  MariaDB 11.4 and PostgreSQL 17.
- The 100 % gate (`make test-coverage-100`) runs in CI.
- Coverage (last local run, pre-release):
  - PHP: 100%
  - TS/JS: N/A
  - Python: N/A

## License

MIT. See [LICENSE](LICENSE).

## Author

Created by [Héctor Franco Aceituno](https://github.com/HecFranco) at [Nowo.tech](https://nowo.tech).
