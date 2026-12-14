# Implementation Plan: PollKitBundle baseline

**Branch**: `001-baseline` | **Date**: 2026-12-13 | **Spec**: [`spec.md`](spec.md)
**Input**: [`docs/CONTRACT.md`](../../docs/CONTRACT.md) (accepted, Q-PK-1 … 14 as recommended)

## Summary

Slice A of the contract (0.1.0): a framework-free domain and application layer for polls and ballots, a DBAL store on
transaction-doctrine write units, the house access pattern, a Twig component, opt-in UiKit / FormKit pages, console
commands and the AuditKit / RelativeTime bridges, in a Symfony bundle that works in a standard host and a DDD host.

## Technical context

| Item | Value |
| --- | --- |
| Language | PHP >= 8.2, < 8.7 (CI 8.2 – 8.5; 8.6 in forward-compat) |
| Framework | Symfony 7.4 / 8.0 / 8.1 / 8.2 (`AbstractBundle`) |
| Storage | Doctrine DBAL 3.8.2+ / 4, ORM 3.7+ (read-only mapping only), `nowo-tech/transaction-doctrine` ^1.10.1 |
| Databases | MySQL 8.4 / 9.x, MariaDB 11.4, PostgreSQL 16+, SQLite |
| UI | Twig, Symfony UX Twig components, `nowo-tech/ui-kit-bundle` ^2.74.1, `nowo-tech/form-kit-bundle` ^2.25.1 (opt-in) |
| Testing | PHPUnit, database suite on real servers, PHPStan max + `phpstan-frankenphp`, Igor, Deptrac, Rector, PER-CS |
| Runtime | FrankenPHP worker mode, kernel not reset |
| Constraints | One ballot per voter in the database; deny by default; no entity manager writes; exact identifiers |

## Constitution check

| Principle | Status |
| --- | --- |
| I. Documented integrator contract | Pass: CONTRACT.md with deviations, docs set |
| II. Spec-first, test-proven | **Open**: coverage about 42 %, concurrency / worker / security-matrix suites missing |
| III. 100 % code inventory | Pass: 144 / 144 |
| IV. Cursor + Spec Kit | Pass |
| V. Symfony compatibility | Pass (CI 7.4 / 8.1, forward-compat 8.2) |
| VI. Standard by default, DDD opt-in | Pass in code; both host kinds boot (`BootTest`); functional suite per host kind open |
| VII. The database decides | Pass in code; two-connection proof open |
| VIII. Worker-safe | Pass by audit; worker test open |

## Structure

```text
src/
├── Domain/{Model,Enum,Event,Exception,Port,Rules,Audit}     plain PHP
├── Application/{PollOperations,PollQueries,PollAccess,PollEffects,PollKitSettings,Command,Read}
├── Infrastructure/
│   ├── Dbal/            store, platform SQL, write runner, connection-only registry
│   ├── Doctrine/        read-only entities, schema listener
│   ├── Support/         default adapters (ids, audit log, tally cache, resolvers)
│   └── Symfony/         Command, Controller, Form, Routing, Security, Event, Twig, Ui, DependencyInjection
├── Bridge/{AuditKit,RelativeTime}
├── Resources/{config/doctrine,translations,views}
└── NowoPollKitBundle.php
```

## Phases

| Phase | Content | State |
| --- | --- | --- |
| S0 | Scaffold, CI, tooling, strict configuration | Done |
| A1 | Domain model, rules, exceptions, events, ports | Done |
| A2 | DBAL store, mapping, schema listener, write runner | Done |
| A3 | Operations, queries, access guard, checkers, voter | Done |
| A4 | Twig functions, components, pages, forms, routes | Done |
| A5 | Console, bridges, translations | Done |
| A6 | Tests to 100 %, two-connection, worker, security matrix, architecture tests | Open |
| A7 | Demo `demo/symfony8`, MySQL 9.x in CI | Open |
| A8 | Immediate security audit, release 0.1.0 | Open |

## Complexity tracking

| Choice | Why |
| --- | --- |
| DBAL writes beside a read-only ORM mapping | Never touch the host's unit of work; still let schema tools see the tables |
| Platform SQL branches (`DbalSql`) | Portable upsert and share locks across four platforms |
| Composite foreign key choice → option | Makes cross-poll choices impossible at the database |
