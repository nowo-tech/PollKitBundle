# Architecture

## Table of contents

- [Goals](#goals)
- [Layers](#layers)
- [Public API](#public-api)
- [Ports](#ports)
- [Write path](#write-path)
- [Read path](#read-path)
- [Access decisions](#access-decisions)
- [Storage](#storage)
- [Edges: pages, Twig, console](#edges-pages-twig-console)
- [Bridges](#bridges)
- [Composition root](#composition-root)
- [FrankenPHP worker mode](#frankenphp-worker-mode)
- [Layer checks](#layer-checks)

## Goals

- **Standard Symfony by default, DDD / hexagonal opt-in** (REQ-ARCH-001): a standard host gets working pages and a
  Twig component; a DDD host calls two application services and plugs its own ports, without Symfony, Doctrine or HTTP
  types in the API it touches.
- **The database is the source of truth.** One ballot per voter is a unique key, tallies are computed from the
  ballots, closing at a date is checked against the clock inside the vote transaction. No counter column can drift and
  no scheduler is needed for correctness.
- **Never touch the host's unit of work.** The bundle writes through DBAL in transaction-doctrine write units; its
  Doctrine mapping is read-only and exists for schema tools only.

## Layers

| Layer | Namespace | Depends on |
| --- | --- | --- |
| Domain | `Domain\{Model,Enum,Event,Exception,Port,Rules,Audit}` | PSR interfaces only |
| Application | `Application\{PollOperations,PollQueries,PollAccess,PollEffects,PollKitSettings,Command,Read}` | Domain, PSR, `nowo-tech/transaction-contract` |
| Infrastructure | `Infrastructure\{Dbal,Doctrine,Support}` | Domain, Application, DBAL / ORM, transaction-doctrine, Symfony contracts |
| UI | `Infrastructure\Symfony\{Command,Controller,Form,Routing,Security,Event,Twig,Ui}` | Domain, Application, Infrastructure, Symfony, UiKit, FormKit, Twig |
| Bridge | `Bridge\{AuditKit,RelativeTime}` | Domain, Application, the bridged package |
| Composition root | `NowoPollKitBundle`, `Infrastructure\Symfony\DependencyInjection` | everything |

The Domain is plain PHP: value objects (`SubjectRef`, `VoterRef`, `ActorRef`, ids), the `Poll` model with its
effective status, `PollOption`, `Ballot`, `Tally`, `PollRules` (every validation and edit-lock rule), enums, events,
exceptions with stable codes, and the ports.

## Public API

Hosts depend on:

- `Application\PollOperations` and `Application\PollQueries` (public services);
- commands `CreatePoll`, `EditPoll`; read models `PollDetails`, `PollPage`, `PollSummary`, `PollResults`,
  `ResultRow`, `VoterPage`, `BallotReceipt`, `PurgeResult`, `ForgetResult`;
- the Domain models, enums, events and exceptions;
- the ports they implement (below);
- `Infrastructure\Symfony\Event\PollAccessCheckEvent` / `PollKitEvents::ACCESS_CHECK` and the `POLL_*` voter
  attributes (Symfony edge).

Everything else is `@internal`.

## Ports

| Port | Implemented by | Default |
| --- | --- | --- |
| `PollAccessCheckerInterface` | the host | `DenyAllPollAccessChecker`; opt-in `ConfigurablePollAccessChecker` |
| `PollSubjectResolverInterface` | the host | `PassThroughSubjectResolver` |
| `PollActorResolverInterface` | the host | `SecurityActorResolver` (user identifier, `web`) |
| `PollVoterDirectoryInterface` | the host | `IdentifierVoterDirectory` |
| `PollAuditSinkInterface` | the host or a bridge | AuditKit bridge, else `PsrLogAuditSink` |
| `PollAccessGateInterface` | the bundle | `PollKitGuard` (checker + `access_check` event) |
| `PollStoreInterface` | the bundle | `DbalPollStore` |
| `WriteRunnerInterface` | the bundle | `DbalWriteRunner` (transaction-doctrine) |
| `TallyCacheInterface` | the bundle | `Psr6TallyCache` when `results.cache_pool`, else none |
| `IdGeneratorInterface` | the bundle | `UuidV7IdGenerator` |
| `RelativeTimeInterface` | a bridge | `RelativeTimeBridge`, else `NullRelativeTime` |

## Write path

```text
PollOperations::vote(pollId, choices, actor)
  └─ PollAccess: resolve subject (404) → gate Vote (403)
  └─ WriteRunner::write(unit)                        transaction-doctrine, replay on deadlock / lock timeout
       ├─ store.lock(id, exclusive: false)           FOR SHARE (manager changes: FOR UPDATE)
       ├─ poll.acceptsBallots(now)                   open, opensAt <= now < closesAt (POLL_002)
       ├─ PollRules::choices(poll, choices)          POLL_003
       ├─ store.claimBallot(poll, voter, id, now)    upsert + FOR UPDATE on the ballot row
       └─ store.saveChoices(ballot) / revision + 1   unchanged choices: nothing written
  └─ PollEffects: evict tally cache, dispatch events, write audit   after the unit returned
```

Every operation follows the same shape: access first (outside the unit), then one write unit that re-reads and locks
what it changes, then the effects. The unit only returns what changed; `PollEffects` evicts the cache, dispatches the events and
writes the audit record after `write()` returned, so a replayed attempt never dispatches twice and a rolled-back
attempt dispatches nothing. Inside a host transaction the unit is a savepoint, so "returned" means "released to the
host transaction", not "committed" ([CONCURRENCY.md](CONCURRENCY.md#host-transactions)). Subject-wide operations (`purgeSubject`, `copySubject`, `forgetVoter`, `closeDue`) run one unit
per chunk of `batch_size`. Details: [CONCURRENCY.md](CONCURRENCY.md).

## Read path

`PollQueries` reads through the same store without transactions or locks. Results are computed by one statement that
counts choices per option and ballots per poll at one snapshot; `Tally` derives leaders (ties kept) and percentages per
ballot. With a tally cache, the counts are read from the pool when its stored version equals the poll's version; the
`final` flag is always recomputed from the clock. The results policy (`ResultsVisibility`, `VoterVisibility`) is
applied in `PollQueries`, so the pages, the component and a host API get the same answer.

## Access decisions

```text
PollAccess (Application)
  ├─ subject kind allowed? resolver returns the same subject?     no → PollNotFoundException (404)
  ├─ gate View on the subject / the poll                          no → 404
  └─ gate <action>                                                no → AccessDeniedException (403)

PollKitGuard (PollAccessGateInterface)
  ├─ trusted channel + host operation       → default granted
  ├─ system actor                           → View / ViewResults only, with allow_unauthenticated
  ├─ actor == session user                  → checker.can(user, …)
  ├─ any other actor                        → checker.canForActor(actor, …)
  └─ dispatch nowo_poll_kit.access_check    → listeners grant() / deny(); a deny sticks

PollKitVoter (POLL_*)                       → the same guard for is_granted()
```

## Storage

Four tables (`<prefix>poll`, `_option`, `_ballot`, `_choice`), described in [INSTALLATION.md](INSTALLATION.md).
`DbalPollStore` writes every statement with the configured prefix; `DbalSql` holds the platform branches (upsert
syntax, share lock syntax, no locks on SQLite). `SchemaListener` adapts the generated schema: prefix on tables,
indexes and constraints, binary collations on MySQL / MariaDB identifier columns, and the four foreign keys including
the composite `choice (poll_id, option_id) → option (poll_id, id)`. The entities in `Infrastructure\Doctrine\Entity`
are marked read-only and never persisted; `ConnectionOnlyRegistry` hands transaction-doctrine a connection without an
entity manager.

## Edges: pages, Twig, console

- `PollKitController` (registered only with `ui.enabled`) renders UiKit list / form / show scaffolds and FormKit forms
  (`PollType`, `BallotType`, `PollActionType`), maps exceptions to 404 / 403 / 409 / 422 and redirects with 303.
- The routes are `#[Route]` attributes on `PollKitController` (REQ-SF-004), imported by the host through
  `@NowoPollKitBundle/Resources/config/routes.php`; the path starts with the `ui.route_prefix` container parameter and
  the `kind` requirement is a parameter that matches nothing while the pages are off (404). The controller is never
  autoconfigured, so the host's `routing.controllers` import never picks the routes up.
- `PollKitExtension` provides `nowo_poll_kit_poll()`, `nowo_poll_kit_subject_polls()`, `nowo_poll_kit_permission()`;
  `PollComponent` / `SubjectPollsComponent` are thin UX Twig components over the same rendering. `PollViewBuilder`,
  `DateLabels` and `OptionLines` prepare view data (zone labels, weekday names, option lines).
- Commands `CloseDueCommand`, `PurgeSubjectCommand`, `VoterForgetCommand` act as the system actor on the `console`
  channel.

## Bridges

`BridgesPass` wires optional packages only when their service exists: the AuditKit sink (unless `audit.sink` is set),
the RelativeTime formatter, and the UX Twig components (`NowoPollKit:Poll`, `NowoPollKit:SubjectPolls`).
`CsrfProtectionPass` fails the build when the pages are on without form CSRF.

## Composition root

`NowoPollKitBundle` (an `AbstractBundle`) loads `ConfigurationTree`, prepends the Doctrine mapping (name
`NowoPollKitBundle`), the Twig path (`@NowoPollKitBundle`), the FormKit profile `poll_kit` and the translation
domain, and delegates service registration to `ServiceDefinitions`, which validates the cross-field rules (pages need a
checker, the UI packages and SecurityBundle) and registers the logger channel `poll_kit`.

## FrankenPHP worker mode

Every service is stateless between requests: settings are readonly, the store keeps no identity map, the guard and the
queries memoise nothing, the tally cache lives in a PSR-6 pool (never in process memory), and no service needs a reset
(the bundle registers no `kernel.reset` tag). See [FRANKENPHP-WORKER-AUDIT.md](FRANKENPHP-WORKER-AUDIT.md).

## Layer checks

`deptrac.yaml` (REQ-ARCH-002) encodes the table in [Layers](#layers); run `make deptrac` / `composer deptrac`.
