# Poll Kit Bundle demo (Symfony 8.2, FrankenPHP worker, MySQL 9.7)

```bash
make up        # http://localhost:8281 (127.0.0.1 only); the entrypoint runs the migrations and the demo polls
make setup     # composer install + migrations + demo polls (idempotent)
make down
```

- **Users** (password `demo`): `organiser` (ROLE_ADMIN: creates and manages polls), `member` and `member2` (ROLE_USER:
  vote, change or withdraw the vote). Access is the bundle's role checker (`security.access_checker: roles`).
- **Plans** (`src/Poll/DemoPlans.php`, subject kind `demo.plan`): `/plans/weekend-trip` holds the fixtures (a text poll
  and a date poll, `bin/console app:demo:fixtures`), `/plans/team-dinner` starts empty. Each plan page embeds
  `<twig:NowoPollKit:SubjectPolls>`; `App\Poll\DemoPlanResolver` (404 for unknown plans, link back to the plan) and
  `App\Poll\DemoVoterDirectory` (display names) are the host ports.
- **Bundle pages**: `/polls/demo.plan/<plan>` (list), `/new`, `/<poll>`, `/<poll>/edit` and the POST actions.
- **Schema**: `migrations/` (generated with `doctrine:migrations:diff` from the bundle's mapping).

FrankenPHP **worker mode** is the default (`FRANKENPHP_MODE=worker` in `.env`, kernel not reset between requests;
`classic` + `docker compose up -d` to switch). Dev stack: WebProfiler, DebugBundle, Twig Inspector, Hot Reload (dev/test
only). See [docs/DEMO-FRANKENPHP.md](../../docs/DEMO-FRANKENPHP.md).

```bash
make test             # lint:container, lint:twig, doctrine:schema:validate
make verify           # HTTP 200 on /
make test-e2e         # Playwright (official image), after make up: both profiles on the plan and poll pages
make demo-screenshots # refresh ../../docs/images/demo/*.webp
```
