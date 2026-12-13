# Demo with FrankenPHP (worker mode)

`demo/symfony8` is a Symfony 8.2 application (PHP 8.5, FrankenPHP worker mode, MySQL 9.7) that installs the bundle
from this repository through a Composer path repository (contract §18, REQ-DEMO-*).

## Table of contents

- [Run it in development](#run-it-in-development)
- [What the demo shows](#what-the-demo-shows)
- [Run it in production mode](#run-it-in-production-mode)
- [Services](#services)
- [PHP version policy](#php-version-policy)
- [Worker and classic mode](#worker-and-classic-mode)
- [Development tools](#development-tools)
- [Bundle configuration](#bundle-configuration)
- [Makefile targets](#makefile-targets)
- [Timeouts](#timeouts)
- [Troubleshooting](#troubleshooting)

## Run it in development

```bash
cd demo/symfony8
make up       # http://localhost:8281 (bound to 127.0.0.1); last line: "Demo started at: http://localhost:8281"
make setup    # composer install + Doctrine migrations + demo fixtures (one plan with a text poll and a date poll)
make down
```

From the repository root: `make -C demo up-symfony8`, `make demo-smoke` (boots the demo, expects HTTP 200 on `/`,
REQ-TEST-011), `make test-e2e` (Playwright, demo running) and `make demo-screenshots` (refreshes
`docs/images/demo/*.webp`).

## What the demo shows

- **Three users** (in-memory, password `demo`, FormKit login form): `organiser` (ROLE_ADMIN: creates, edits, closes,
  reopens, resets and deletes polls, and votes), `member` and `member2` (ROLE_USER: vote, change and withdraw a vote,
  see results per policy).
- **Plans** (`src/Poll/DemoPlans.php`): two host objects of kind `demo.plan` (`weekend-trip`, `team-dinner`). The
  overview (`/`) lists them; each plan page (`/plans/{id}`) embeds
  `<twig:NowoPollKit:SubjectPolls :subject="subject" :limit="5" />` with `subject` = `demo.plan:<id>` (vote form,
  results per policy, manager actions, "New poll" / "All polls" links).
- **The pages** (`ui.enabled: true`, prefix `/polls`, `ui.layout: base.html.twig`): list, create, show and edit on
  UiKit scaffolds with FormKit forms.
- **Fixtures** (`bin/console app:demo:fixtures`, run by the entrypoint, idempotent): on `demo.plan:weekend-trip` a
  **text** poll ("Where do we eat?", up to two answers, results after the vote) and a **date** poll ("Which day do we
  leave?", one answer, results after the close), created through `PollOperations` as the organiser.
- **Access**: the bundle's role checker (`security.access_checker: roles`): ROLE_ADMIN may `Create` / `Manage`,
  ROLE_USER may `View` / `Vote` / `ViewResults` / `ViewVoters`. `App\Poll\DemoPlanResolver` answers 404 for unknown
  plans (and `allowed_subject_kinds: [demo.plan]` for other kinds) and links each poll back to its plan page;
  `App\Poll\DemoVoterDirectory` shows display names.
- **Schema**: one Doctrine migration (`migrations/`) generated with `doctrine:migrations:diff` from the bundle's mapping
  on MySQL 9.7 (binary identifier columns, four foreign keys; see [INSTALLATION.md](INSTALLATION.md#create-the-tables)).
- **Console** (inside `make shell`): `bin/console nowo:poll-kit:close-due`,
  `nowo:poll-kit:voter:forget member2 --yes`, `nowo:poll-kit:purge-subject demo.plan team-dinner --yes`.

## Run it in production mode

The image is the same; the environment decides:

1. Copy `.env.example` to `.env` and set `APP_ENV=prod`, `APP_DEBUG=0`, `FRANKENPHP_MODE=worker` and a real
   `DATABASE_URL`.
2. Install without dev packages and warm the cache:

   ```bash
   docker compose run --rm --no-deps --entrypoint composer php install --no-dev --optimize-autoloader --no-interaction
   docker compose run --rm --no-deps --entrypoint php php bin/console cache:warmup --env=prod
   ```

   The entrypoint runs the migrations and the (idempotent) demo fixtures on every start.

3. Start it: `docker compose up -d`. The entrypoint keeps `docker/frankenphp/Caddyfile` (worker mode). Hot Reload, Twig
   Inspector, the Web Profiler and the Debug bundle are registered for `dev` / `test` only.
4. Put the server behind your TLS proxy, or set `SERVER_NAME` to your domain so Caddy obtains a certificate.

## Services

| Service | Image | Notes |
| --- | --- | --- |
| `php` | `dunglas/frankenphp:1-php8.5-alpine` | Symfony 8.2; the repository root mounted at `/var/poll-kit-bundle` and installed through a Composer path repository; host port `PORT` (default 8281) on 127.0.0.1 |
| `db` | `mysql:9.7` (no host port, REQ-DEMO-006) | Demo credentials on the private Compose network (nothing secret in the repository) |

## PHP version policy

Symfony 8 demos run on the **newest PHP minor published in the official FrankenPHP images** that the demo's
`require.php` (`>=8.4,<8.7`) allows: today PHP **8.5**. The demo pins Symfony `8.2.*` (`extra.symfony.require`,
REQ-DEMO-012). When FrankenPHP ships a newer PHP and the constraint allows it, the image moves in a follow-up change
(REQ-DEMO-010).

## Worker and classic mode

`FRANKENPHP_MODE` lives in `.env` (template `.env.example`, default `worker`) and Compose passes it to the container;
it is not baked into the image.

- `worker` (default): `docker/frankenphp/Caddyfile`, `php_server { hot_reload; worker { file /app/public/index.php;
  watch } }`. The kernel boots once and is kept alive between requests, **without a kernel reset**
  (`FRANKENPHP_RESET_KERNEL=false` in `docker-compose.yml`, REQ-RUNTIME-002): the setting the bundle is built and
  tested for ([FRANKENPHP-WORKER-AUDIT.md](FRANKENPHP-WORKER-AUDIT.md)).
- `classic`: the entrypoint uses `docker/frankenphp/Caddyfile.dev` (plain `php_server { hot_reload }`, one process per
  request).

Switch by editing `.env` and recreating the container (`docker compose up -d`); a plain `restart` does not reload the
environment and no rebuild is needed. `APP_SECRET` is generated into `.env` by the entrypoint on the first start.

## Development tools

| Tool | Package (`require-dev`) | Registered for |
| --- | --- | --- |
| Web Profiler (toolbar, `/_profiler`) | `symfony/web-profiler-bundle` | `dev`, `test` |
| Debug (`dump()` server) | `symfony/debug-bundle` | `dev` |
| Nowo Twig Inspector | `nowo-tech/twig-inspector-bundle` | `dev`, `test` |
| Nowo Hot Reload (`config/packages/dev/nowo_hot_reload.yaml`) | `nowo-tech/hot-reload-bundle` | `dev`, `test` |

`config/packages/dev/twig.yaml` turns the Twig cache off and `docker/php-dev.ini` sets `opcache.revalidate_freq=0`, so
changes show on refresh. `docker/php-dev.ini` also raises `memory_limit` to 512M: the dev error page of a 403 / 404
inside the pages dumps the traced event dispatcher and does not fit in 128M.

## Bundle configuration

```php
// demo/symfony8/config/bundles.php
Nowo\PollKitBundle\NowoPollKitBundle::class => ['all' => true],
```

```yaml
# demo/symfony8/config/packages/nowo_poll_kit.yaml
nowo_poll_kit:
    allowed_subject_kinds: [demo.plan]
    subject_resolver: App\Poll\DemoPlanResolver
    voter_directory: App\Poll\DemoVoterDirectory
    security:
        access_checker: roles
        roles: { create: [ROLE_ADMIN], manage: [ROLE_ADMIN], vote: [ROLE_USER], view: [ROLE_USER],
                 view_results: [ROLE_USER], view_voters: [ROLE_USER] }
    ui: { enabled: true, route_prefix: /polls, layout: base.html.twig }
```

The routes import is `config/routes/nowo_poll_kit.yaml`; `security.yaml` puts `^/plans` and `^/polls` behind the
form login (the bundle checks access on every action anyway). Optional packages installed: `symfony/ux-twig-component`
(the component) and `nowo-tech/relative-time-bundle` ("closes in 2 weeks").

The shell is UiKit's demo layout with its default theme (no CSS framework, no CDN; REQ-DEMO-014); the forms use the
FormKit `demo` profile (REQ-DEMO-015).

## Makefile targets

`make -C demo/symfony8 help` lists them: `up`, `down`, `restart`, `build`, `ensure-up`, `install`, `setup`,
`db-schema` (migrations), `fixtures`, `shell`, `logs`, `cache-clear`, `update-bundle`, `update-deps` (REQ-MAKE-008),
`test` (container and Twig lint, `doctrine:schema:validate`), `verify` (HTTP 200 on `/`), `release-check`
(`update-bundle`, `test`, `verify`), `test-e2e` (Playwright, `e2e/tests/demo.spec.ts`: both profiles on the plan
pages and the bundle pages), `demo-screenshots` (`e2e/tests/screenshots.spec.ts`).

## Timeouts

The bundle makes no outbound HTTP call and runs no subprocess; every page request is a few short indexed statements,
so the FrankenPHP and PHP defaults are kept. Purges and erasures of large subjects or voters belong on the console.

## Troubleshooting

- `Demo not ready (HTTP 000)` right after `make up`: the first `composer install` runs inside the container; wait and
  run `make up` again.
- Composer DNS errors on WSL: the Compose file pins public DNS servers for the `php` service.
- 404 on `/polls/...`: check the routes import (`config/routes/nowo_poll_kit.yaml`) and `ui.enabled`; a plan id
  outside `src/Poll/DemoPlans.php` is a 404 by design.
- No polls on `/plans/weekend-trip`: run `make fixtures` (the entrypoint runs it after the migrations).
- Two checkouts at once: run the second with another `COMPOSE_PROJECT_NAME` and `PORT` (no fixed container names).
- Changes not visible in worker mode: `watch` restarts the workers on file changes; if a change is still not picked
  up, switch to `FRANKENPHP_MODE=classic` and recreate the container.
- No toolbar: check `APP_ENV=dev` and `APP_DEBUG=1` in `.env`, then recreate the container.
