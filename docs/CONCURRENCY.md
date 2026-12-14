# Concurrency

REQ-RUNTIME-003: what happens when two requests, workers or commands touch the same poll at the same time.

## Table of contents

- [Write units](#write-units)
- [Locks per operation](#locks-per-operation)
- [One ballot per voter](#one-ballot-per-voter)
- [Closing at a date](#closing-at-a-date)
- [Optimistic versions](#optimistic-versions)
- [Limits under contention](#limits-under-contention)
- [Tally reads](#tally-reads)
- [Tally cache](#tally-cache)
- [Chunked operations](#chunked-operations)
- [Host transactions](#host-transactions)
- [Conflicts](#conflicts)
- [Platform notes](#platform-notes)
- [Scenarios](#scenarios)

## Write units

Every write runs in one `nowo-tech/transaction-doctrine` write unit (`DbalWriteRunner`) around one DBAL transaction on
the bundle's connection (`DoctrineTransactionRunner::forConnection()`):

- a deadlock, lock-wait timeout or serialization failure rolls the attempt back and replays the whole unit with
  jittered backoff, up to `transaction.max_attempts` (default 3);
- the unit re-reads and locks everything it decides on, so a replay sees the state that won;
- after the last attempt the operation throws `Nowo\TransactionContract\ConcurrencyConflict`;
- no entity manager is used (`ConnectionOnlyRegistry`), so a failure never closes the host's manager and the bundle
  never flushes or clears it.

Events, audit records and cache evictions run after the write is durable: at once when the unit committed on its
own, after the host's outermost commit when it joined a host transaction ([Host transactions](#host-transactions)).
A failing listener, audit sink or cache is logged and never thrown: the write is already committed.

## Locks per operation

| Operation | Lock on the poll row | Other locks |
| --- | --- | --- |
| `vote`, `withdraw`, `withdrawFor` | shared (`FOR SHARE` / `LOCK IN SHARE MODE`) | the voter's ballot row `FOR UPDATE` (vote) |
| `edit`, `open`, `close`, `reopen`, `resetBallots`, `delete` | exclusive (`FOR UPDATE`) | — |
| `create` | none (new row) | counts the subject's polls inside the unit |
| `closeDue` | exclusive, per due poll | — |
| `copySubject` | none (reads the source polls, inserts new rows) | — |
| `purgeSubject` | none (deletes the chunk's rows; the delete takes row locks) | — |
| `forgetVoter` | none (updates or deletes the voter's ballot rows) | — |

Votes on one poll share the poll lock and run in parallel; a manager change waits for running votes and blocks new
ones for its own short transaction. A vote therefore never interleaves with a close, a reset or an option edit: it
either sees the poll before the change or after it.

## One ballot per voter

The unique key `(poll_id, voter_id)` is the guarantee. `claimBallot()` inserts an empty ballot with the platform's
"insert or ignore" (`ON DUPLICATE KEY UPDATE poll_id = poll_id` on MySQL / MariaDB, `ON CONFLICT (poll_id, voter_id)
DO NOTHING` on PostgreSQL and SQLite), then reads the voter's row `FOR UPDATE`. Two parallel first votes of the same
voter both end on the same row; the second waits for the first and then replaces its choices. Result: one ballot, the
last writer's choices, `revision` 2.

The read checks that the stored `voter_id` equals the requested id byte for byte; a table with a case- or
pad-folding collation fails with a `LogicException` instead of merging two voters (REQ-SEC-006).

A re-vote with the same choices returns `changed: false` and writes nothing (no revision bump, no event), so a double
click is harmless. The stored choices are read with a locking read (`FOR UPDATE`) after the ballot lock: under MySQL /
MariaDB REPEATABLE READ a plain read would see the snapshot taken before the unit waited for the lock, so a second tab
could answer "unchanged" while the first tab's different choice is stored.

Every lookup by subject, voter or creator re-checks the row byte for byte after reading it (subject lists, counts and
keyset scans, ballot deletion, the polls of a creator), so a host table with a folding collation never mixes
`PLAN-1` with `plan-1` (REQ-SEC-006; the reference DDL uses binary collations anyway).

## Closing at a date

`acceptsBallots(now)` is checked inside the vote unit, after the poll lock, with the injected PSR-20 clock. A vote that
reaches the lock after `closesAt` is refused with `POLL_002`, whether or not `nowo:poll-kit:close-due` has run. The
command only records the close (`status = closed`, `closed_at = closes_at`) and dispatches `PollClosedEvent`; running
it twice in parallel closes each poll once (the second run sees `closed` under the exclusive lock).

## Optimistic versions

`version` is bumped by every manager change. `edit`, `open`, `close`, `reopen`, `delete` and `resetBallots` accept an
expected version; a different stored version (read under the exclusive lock) throws `StaleVersionException`
(`POLL_004`). Two managers editing the same poll: the second save fails instead of silently undoing the first. The
edit page sends the version it rendered; a host API maps it to `If-Match` / `ETag`. Votes do not bump the version.

## Limits under contention

`limits.max_polls_per_subject` is counted inside the create unit without locking the subject (there is no subject row),
so two parallel creates on a subject at the limit may both pass: the cap can be exceeded by the number of concurrent
creates. It is a soft guard against runaway clients, not a quota. `limits.max_options` is checked under the exclusive
poll lock and is exact.

## Tally reads

The tally is one statement: options left-joined to their choices, grouped by option, with the poll's ballot count as a
scalar subquery. One statement sees one snapshot (READ COMMITTED or REPEATABLE READ), so counts and ballot totals
always agree; there is no counter column to update or repair.

## Tally cache

With `results.cache_pool`, the counts are stored with the poll's version and evicted after every committed ballot change
and manager change. The residual race: a reader that computed the tally just before a vote committed may store it just
after the eviction; that stale entry is served for at most `results.cache_ttl` seconds (default 5). Manager changes
bump the version, so a cached tally is never served across a reset, an option change or a delete. `final` is always
recomputed from the clock. The cache never decides whether someone may vote.

## Chunked operations

`purgeSubject`, `copySubject`, `forgetVoter` and `closeDue` process `batch_size` polls or ballots per unit. A failure
leaves the finished chunks committed; purge, erasure and close-due are idempotent, so running them again finishes the
work (running `copySubject` again copies again). These operations do not take the poll lock: a vote on a poll being
purged either commits before the delete reaches its rows (and is deleted with them) or waits for the delete and then
fails with "not found". `forgetVoter` handles one ballot per unit: it takes the poll's shared lock and reads whether
the poll is closed inside the unit, so a poll closing meanwhile tombstones the ballot (it keeps counting) instead of
deleting it. The tally cache is evicted after the units commit.

## Host transactions

When the host already has a transaction open on the bundle's connection, the unit runs once as a nested level
(savepoint) and does not replay: the host owns the retry. A host rollback discards the bundle's rows with the host's.

Effects (events, audit, cache eviction) wait for the host (REQ-ARCH-001 rule 7), through a DBAL middleware the bundle
registers (`AfterCommitMiddleware`, tag `doctrine.middleware`) and its `AfterCommitQueue` (the DrawKitBundle pattern):

- the driver `COMMIT` of the outermost transaction only marks the held work as committed; it runs once DBAL is back at
  nesting level 0 with no transaction open: at the bundle's next write, or at the end of the main request
  (`kernel.finish_request`), console command or Messenger message. A host may call `AfterCommitQueue::drain()` itself
  right after its commit. Work never runs inside the driver commit, so a listener may write on the same connection;
- a rollback drops the held work; `ROLLBACK TO SAVEPOINT` of DBAL's own savepoints drops what was held at that level
  or deeper, `RELEASE SAVEPOINT` moves it to the enclosing level;
- at each boundary, and on `kernel.reset`, whatever could not run (never committed, or a transaction still open) is
  dropped with a warning, never carried into the next request (FrankenPHP worker mode);
- the cache is also evicted at once, so a reader never keeps the old tally after the commit.

On DBAL 3 the connection must nest with savepoints (`use_savepoints: true`) when the bundle joins a host transaction:
the write runner throws a `LogicException` otherwise (a refused call would mark the host's whole transaction
rollback-only). DBAL 4 always uses savepoints.

## Conflicts

`ConcurrencyConflict` (transaction-contract) means the database stayed contended after the last attempt.
`$conflict->committed` is true when an attempt had committed before a later failure (the change may be stored).

- The pages answer **409** with `X-Conflict-Code` and a flash message: `CONFLICT_001` with `Retry-After` when nothing
  was committed (the voter retries), `CONFLICT_002` without `Retry-After` when anything of the request already
  committed (reload, do not repeat). "Anything" is request-level (REQ-RUNTIME-003 rule 6): `ConflictCodeResolver::
  forRequest()` reads transaction-doctrine's `CommitLedger` watermark taken at `kernel.request`, so a commit made
  earlier in the same request by the host or another bundle counts too. The watermark needs `commit_detection` on in
  the host's `nowo_transaction_doctrine` configuration; without it only `$conflict->committed` is used.
- A host API should answer the same codes (`ConflictCodeResolver::forRequest()` or `forFailure()`).
- Console commands exit 1 and can be re-run.

## Platform notes

| Platform | Share lock | Upsert | Notes |
| --- | --- | --- | --- |
| MySQL 8.4 / 9.x | `FOR SHARE` | `ON DUPLICATE KEY UPDATE poll_id = poll_id` | InnoDB gap locks on the unique key may deadlock two first votes; the replay resolves it |
| MariaDB 11.4 | `LOCK IN SHARE MODE` | same as MySQL | |
| PostgreSQL | `FOR SHARE` | `ON CONFLICT (poll_id, voter_id) DO NOTHING` | Serialization failures replay |
| SQLite | none | `ON CONFLICT … DO NOTHING` | The database is locked by each write transaction; fine for tests and small hosts |

## Scenarios

| Scenario | Outcome |
| --- | --- |
| Same voter, two tabs vote A and B at once | One ballot holding the last commit's choice, revision 2 |
| Same voter double-clicks the same choice | One ballot, revision 1, one `BallotCastEvent` |
| Vote while a manager closes the poll | The vote commits before the close, or is refused with `POLL_002` |
| Vote one second after `closesAt`, close-due not run | Refused with `POLL_002` |
| Two managers edit the same poll | First wins, second gets `POLL_004` |
| Manager resets ballots during votes | Votes before the reset are deleted, votes after it count |
| Two `close-due` runs in parallel | Each poll closed once, one `PollClosedEvent` each |
| Purge while votes arrive | Votes committed before the delete are deleted with the poll, later votes get "not found" |
| Erasure while the voter votes | The vote commits first and is erased, or is erased before (the next vote creates a new ballot) |
