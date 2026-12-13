# FrankenPHP worker audit (`resetKernel = false`)

## Table of contents

- [Scope](#scope)
- [Findings](#findings)
- [No memo](#no-memo)
- [Worker test](#worker-test)
- [Static analysis](#static-analysis)
- [Host rules](#host-rules)

Audited revision: 0.1.0 (pre-release, `[Unreleased]`).

## Scope

FrankenPHP worker mode with the kernel booted once, kept alive and **not reset** between requests (kernel reset false:
the `services_resetter` is not relied on). Every bundle service must give the same answer to the next request, the next
user and the next subject. The precondition is the kernel kept alive; `FRANKENPHP_RESET_KERNEL=false` (or an
equivalent runtime option) is only how a host gets there.

## Findings

| Area | Finding | Status |
| --- | --- | --- |
| Services | `final readonly` services hold configuration only (settings, limits, table names, role lists, the ports) | ✅ |
| Per-call state | Polls, ballots, tallies, read models and form data are created per call and live in local variables | ✅ |
| Actor and user | Read from the token storage on every call (`SecurityActorResolver`, `PollKitGuard`, `PollKitVoter`) | ✅ |
| Subjects | Resolved through the host resolver on every call; never cached on a service | ✅ |
| Access events | `PollAccessCheckEvent` holds its grant / deny flags on the per-decision event object | ✅ |
| Tally cache | Optional, in a PSR-6 pool (shared by all workers, keyed by poll and checked against the poll version); never in process memory | ✅ |
| Twig components | `PollComponent` and `SubjectPollsComponent` are registered non-shared (a new instance per render) | ✅ |
| Locale | Taken from the request / translator on every render; date labels are built per call | ✅ |
| Entity managers | Never persisted, flushed, cleared or reset by the bundle (DBAL only; the write unit's registry holds no entity manager) | ✅ |
| Transactions | Opened and closed inside each write unit; a failed rollback closes the connection and rethrows | ✅ |
| Clock | Injected PSR-20 clock, read per call | ✅ |
| `exit` / `die` | None in `src/` | ✅ |

## No memo

The bundle keeps no per-process cache: no static properties, no lazily filled arrays on services, no
`kernel.reset` services. Correctness never depends on a reset.

## Worker test

Planned for 0.1.0 (contract §15, not in the repository yet): `tests/Integration/Worker/WorkerModeTest` boots one
kernel and serves 300 requests that mix two actors, two subjects and both voter visibility policies (show, vote,
results, voter lists), asserting that no actor ever sees the other's ballot, hidden voters never appear, counts match
the votes cast and `memory_get_usage()` growth after the warm-up stays flat. It will run in `make test` and in CI.

## Static analysis

- PHPStan level max with the `nowo-tech/phpstan-frankenphp` classic and worker rulesets (`make phpstan`, CI job
  "PHPStan").
- Igor (`composer igor`, `make igor`): four writes carry an `@igor-ignore` with their reason: the three grant / deny
  flags of the per-decision `PollAccessCheckEvent` (not a shared service) and the closure handed to the write unit in
  `DbalWriteRunner` (run once per attempt, keeps nothing).

## Host rules

- Your access checker, subject resolver, actor resolver and voter directory are services of your application: keep
  them stateless, or key any memo by request and clear it yourself.
- If your application bypasses the services resetter, clearing your own entity managers between requests stays your
  job; PollKit never touches them.
- Run `nowo:poll-kit:purge-subject` and `nowo:poll-kit:voter:forget` for large subjects or voters on the console, not
  in a worker request.
