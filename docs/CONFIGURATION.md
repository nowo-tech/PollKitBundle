# Configuration

## Table of contents

- [Full reference](#full-reference)
- [Storage](#storage)
- [Limits and defaults](#limits-and-defaults)
- [Host ports](#host-ports)
- [Security](#security)
- [Pages](#pages)
- [Results cache](#results-cache)
- [Rate limit](#rate-limit)
- [Audit](#audit)
- [Bridges](#bridges)
- [Rules checked at build time](#rules-checked-at-build-time)
- [Translations](#translations)
- [Templates](#templates)
- [Not configurable in 0.1](#not-configurable-in-01)

The root key is `nowo_poll_kit`. The tree is strict: an unknown key, a value out of range or a broken cross-field rule
fails the container build. Every key is optional.

## Full reference

```yaml
nowo_poll_kit:
    # Storage
    connection: ~                     # DBAL connection name of the four tables (null: the default connection)
    table_prefix: nowo_               # ^[a-z][a-z0-9_]{0,15}$ or ''; tables nowo_poll, nowo_poll_option, …
    doctrine:
        register_mapping: true        # prepend the read-only mapping (false: you copy the DDL yourself)
        entity_manager: ~             # manager that receives the mapping (null: the default one)
        mapping: xml                  # xml | attribute
    transaction:
        max_attempts: 3               # 1..10: first attempt + replays after a deadlock / lock-wait timeout

    # Limits and defaults
    limits:
        max_options: 20               # 2..50 options per poll
        max_polls_per_subject: 100    # 1..10000 (soft cap)
        question_max: 300             # 10..300 characters (the question column)
        label_max: 200                # 10..200 characters of a text option (the label column)
        description_max: 2000         # 0..10000 characters
    defaults:
        results_visibility: after_vote   # always | after_vote | after_close | managers_only
        voter_visibility: public         # public | hidden
    allowed_subject_kinds: []         # empty: any kind; else an allow-list of kinds ([a-z][a-z0-9_.]{0,63})
    page_size: 20                     # 1..100 polls per list page (and voters per page)
    batch_size: 200                   # 10..1000 polls / ballots per write unit of purge, copy, erasure, close-due

    # Host ports (service ids)
    subject_resolver: ~               # PollSubjectResolverInterface (default: every well-formed subject exists)
    actor_resolver: ~                 # PollActorResolverInterface (default: the security user identifier, web channel)
    voter_directory: ~                # PollVoterDirectoryInterface (default: the voter id is the name)

    # Security (house access pattern)
    security:
        access_checker: ~             # null (deny all), "roles" (ConfigurablePollAccessChecker) or a service id
        allow_unauthenticated: false  # visitors without a user may read polls and results the checker allows (demos)
        manage_own: true              # "roles" checker: a poll's creator may manage it
        roles:                        # "roles" checker only
            create: [ROLE_ADMIN]
            manage: [ROLE_ADMIN]
            vote: [ROLE_USER]
            view: [ROLE_USER]
            view_results: [ROLE_USER]
            view_voters: [ROLE_USER]

    # Pages
    ui:
        enabled: false                # list, create, show, edit pages + vote form + POST actions
        route_prefix: /polls          # a path like /polls or /app/polls
        layout: ~                     # Twig layout the pages extend (null: UiKit's admin layout)

    # Features
    results:
        cache_pool: ~                 # PSR-6 pool service id for a short tally cache (null: computed on every read)
        cache_ttl: 5                  # 1..300 seconds
    rate_limit:
        vote: ~                       # rate limiter factory service id, applied per actor to page votes
    audit:
        auditkit: true                # record in AuditKit when its recorder service exists
        ballots: false                # also audit every cast / withdrawn ballot (Q-PK-10: off)
        sink: ~                       # service id of a PollAuditSinkInterface (wins over AuditKit)
        log_level: notice             # debug | info | notice | warning (PSR-3 sink)
    bridges:
        relative_time: true           # relative close dates through RelativeTimeBundle when installed
```

## Storage

- `connection`: the DBAL connection that holds the tables and runs every write unit. Writes on that connection inside
  a host transaction run as a savepoint ([CONCURRENCY.md](CONCURRENCY.md#host-transactions)).
- `table_prefix`: applied to tables, indexes, unique constraints and foreign keys, and to every statement of the DBAL
  store ([INSTALLATION.md](INSTALLATION.md#table-prefix)).
- `doctrine.register_mapping` / `entity_manager` / `mapping`: the read-only mapping exists for schema tools and
  migrations only; the bundle never persists or flushes it. Use the manager of `connection`.
- `transaction.max_attempts`: attempts of a write unit; after the last one the operation throws
  `Nowo\TransactionContract\ConcurrencyConflict` (the pages answer 409, [CONCURRENCY.md](CONCURRENCY.md)).

## Limits and defaults

- `limits.*` are enforced by the domain rules: too many options or polls → `POLL_006`; lengths → `POLL_001` with the
  field path. `max_polls_per_subject` is counted inside the create unit; two parallel creates may pass it by one.
- **Column sizes**: the mapping declares `question` as `VARCHAR(300)` and `label` as `VARCHAR(200)`, so the tree caps
  `question_max` at 300 and `label_max` at 200.
- `defaults.*` apply when a `CreatePoll` command leaves the policy null and pre-fill the create page.
- `allowed_subject_kinds`: a subject of another kind is "not found" (404) everywhere, before the resolver is asked.
- `page_size`: polls per page of `listForSubject()` and of the list page (capped at 100), voters per page of
  `votersFor()`.
- `batch_size`: the chunk of `purgeSubject()`, `copySubject()`, `forgetVoter()`, `closeDue()` and the default page of
  `ballotsOf()`; each chunk is one write unit.

## Host ports

| Key | Interface | Default | When to set it |
| --- | --- | --- | --- |
| `subject_resolver` | `PollSubjectResolverInterface` | `PassThroughSubjectResolver`: every well-formed subject exists, labelled `kind:id` | Your subjects are records (plans, pages, tasks): return null for unknown or invisible ones (404), give a label, a URL back and an optional IANA zone |
| `actor_resolver` | `PollActorResolverInterface` | `SecurityActorResolver`: the user identifier on the `web` channel | Your voter ids are account UUIDs, not user identifiers |
| `voter_directory` | `PollVoterDirectoryInterface` | `IdentifierVoterDirectory`: the voter id is shown as the name | Your ids are e-mail addresses or UUIDs: show display names instead |

## Security

- `access_checker: null` (default): `DenyAllPollAccessChecker`. Every web, API and Messenger decision is denied unless
  a `nowo_poll_kit.access_check` listener grants it. Host-channel operations (console, host code) are granted by the
  guard and may still be denied by a listener.
- `access_checker: roles`: `ConfigurablePollAccessChecker`. A user needs one of the roles of the action
  (`security.roles.<action>`, role hierarchy applied); with `manage_own` the poll's creator may manage it. **Every user
  with the role reaches every subject**: use it on single-tenant hosts and demos only. It grants nothing to an actor
  without a security user (`canForActor()` is false): hosts that call the operations from an API write their own
  checker.
- `access_checker: <service id>`: your `PollAccessCheckerInterface` ([USAGE.md](USAGE.md#access-checker-recipes)).
- `allow_unauthenticated`: a visitor without a user becomes an anonymous reader (`View` / `ViewResults` only, and only
  when the checker's `can(null, …)` says yes). It never allows voting, creating or managing.

## Pages

- `ui.enabled`: turns on the routes imported from `@NowoPollKitBundle/Resources/config/routes.php`
  ([INSTALLATION.md](INSTALLATION.md#routes-of-the-pages); without it they match nothing: 404), registers the
  controller and the vote form of the component. Requires Twig, `symfony/form`, UiKit, FormKit, SecurityBundle
  (unless `allow_unauthenticated`), form CSRF protection and `security.access_checker`.
- `ui.route_prefix`: the pages live at `{prefix}/{kind}/{id}` (the attribute routes read it from the container
  parameter `nowo_poll_kit.ui.route_prefix`; a `prefix:` on the routes import goes in front of it).
- `ui.layout`: the base layout of every page (your admin or app layout).

## Results cache

`results.cache_pool` enables `Psr6TallyCache` on the pool you name (Redis, APCu, filesystem…). One item per poll holds
the counts and the poll version; it lives `cache_ttl` seconds and is deleted after every committed ballot change and
manager change, so a reader sees a stale tally for at most the TTL in the rare race described in
[CONCURRENCY.md](CONCURRENCY.md#tally-cache). Nothing is cached in process memory.

## Rate limit

`rate_limit.vote` names a rate limiter factory (for example `limiter.poll_vote` from
`framework.rate_limiter.poll_vote`), consumed once per page vote with the key `poll_kit_vote.<actor id>`. Over the
limit, the page redirects back with a flash message and nothing is written. The operations themselves are not limited:
a DDD host applies its own limiter on its API.

```yaml
framework:
    rate_limiter:
        poll_vote: { policy: sliding_window, limit: 30, interval: '1 minute' }
nowo_poll_kit:
    rate_limit: { vote: limiter.poll_vote }
```

## Audit

The audit sink is, in order of precedence: `audit.sink` (your service), the AuditKit bridge (`audit.auditkit` and
AuditKit's `ActionLogRecorderInterface` service exists), else `PsrLogAuditSink` on the `poll_kit` channel at
`audit.log_level`. `audit.ballots: true` adds `ballot.cast` and `ballot.withdraw`, which copies who voted into the
audit trail: keep it off for `voters: hidden` polls ([PRIVACY.md](PRIVACY.md)).

## Bridges

`bridges.relative_time`: when RelativeTimeBundle's `RelativeTimeFormatterInterface` service exists, the card shows
"closes in 2 days" next to the absolute close date. The absolute date is always shown.

## Rules checked at build time

| Rule | Message (abridged) |
| --- | --- |
| `ui.enabled` without `security.access_checker` | needs `nowo_poll_kit.security.access_checker` (deny by default, Q-PK-8) |
| `ui.enabled` without `twig/twig`, `symfony/form`, UiKit or FormKit | needs the missing package |
| `ui.enabled` without SecurityBundle and `allow_unauthenticated: false` | needs `symfony/security-bundle` |
| `ui.enabled` with form CSRF off or no CSRF token manager | the pages require CSRF protection (`CsrfProtectionPass`) |
| `connection` not a connection name, `table_prefix` / `route_prefix` / subject kinds / roles malformed | invalid value |
| Integers out of range, unknown enum values, unknown keys | Symfony's configuration errors |

## Translations

Domain `NowoPollKitBundle`, 10 locales: en, es, ca, eu, gl, fr, pt, it, de, nl. Counts use Symfony's interval plural
syntax (`{0}No votes yet|{1}One person voted|]1,Inf[%count% people voted`). Override any key in your own
`translations/NowoPollKitBundle.<locale>.yaml`. The console commands print English text.

## Templates

Twig namespace `@NowoPollKitBundle` (the bundle's views are also reachable as `@NowoPollKit`). Override a template by
copying it to `templates/bundles/NowoPollKitBundle/<path>` ([USAGE.md](USAGE.md#overriding-templates)).

## Not configurable in 0.1

- The JSON API (`<prefix>/poll/v1`), the Stimulus widget, NotifyKit notifications and the ChatKit / Scheduler bridges
  arrive in 0.2.0 with their own keys ([ROADMAP.md](ROADMAP.md)).
- Runtime settings (REQ-RUNTIME-004): none; limits are deploy configuration.
