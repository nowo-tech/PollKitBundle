# PollKitBundle Constitution

## Core Principles

### I. Documented integrator contract
Product behaviour lives in `docs/CONTRACT.md` (the accepted contract: owner answers Q-PK-1 … 14 of 2026-12-13, all as
recommended, with the 0.1.0 deviations in its header), `specs/001-baseline/spec.md`, `docs/SPEC-DRIVEN-DEVELOPMENT.md`
and the integrator docs (`USAGE.md`, `CONFIGURATION.md`, `INSTALLATION.md`, `CONCURRENCY.md`, `SECURITY.md`,
`PRIVACY.md`). The code is the reference for 0.1.0; demos are illustrative unless promoted in the spec.

### II. Spec-first, test-proven
PHPUnit, PHPStan (level max, FrankenPHP rulesets) and Deptrac are the mechanical proof. Behavioural changes require
tests; the coverage of `src/` reaches 100 % before the first tag and stays there.

### III. 100% code inventory traceability
Every production file under `src/` appears in `specs/001-baseline/code-inventory.md` with a semantic requirement id.
New, moved or removed files update the inventory in the same pull request.

### IV. Cursor + Spec Kit
GitHub Spec Kit is initialized with **Cursor Agent** (`cursor-agent`, scripts `sh`). Skills live in
`.cursor/skills/speckit-*`.

### V. Symfony compatibility
Follow the PHP (`>=8.2 <8.7`) and Symfony (`^7.4 || ^8.0`) ranges of `composer.json` and the README badges.

### VI. Standard by default, DDD opt-in
Works out of the box in a standard Symfony project (Twig component, opt-in pages, role checker, default resolvers);
usable from a strict DDD / hexagonal host (`PollOperations` / `PollQueries` from its own adapters, own checker,
subject resolver and actor ids, DDL copied into its migrations). Public contracts are interfaces and value objects
without Symfony, Doctrine or HTTP types; layers are checked by Deptrac. Both host kinds are tested.

### VII. The database decides, exact and fail closed
One ballot per voter is a unique key with an upsert and a row lock; tallies are computed from the ballots; closing at
a date is checked against the clock inside the vote transaction. The bundle writes through DBAL write units and never
persists, flushes, clears or resets an entity manager. Identifiers compare byte for byte; access is denied by default
(host checker → `nowo_poll_kit.access_check` → `POLL_*` voter, 404 before 403); the results and voter policies are
enforced in `PollQueries`; messages and logs never carry questions, labels, choices or voter ids.

### VIII. Worker-safe
FrankenPHP worker mode with the kernel kept alive and not reset: no request, user, subject or locale state in services;
no memo in process memory (the optional tally cache lives in a PSR-6 pool); a worker test proves flat memory and no
leak between two actors.

## Governance
Amendments update this file, the baseline spec when principles affect behavior, and `docs/CHANGELOG.md` when
consumer-visible.

**Version**: 1.0.0 | **Ratified**: 2026-12-13 | **Last Amended**: 2026-12-13
