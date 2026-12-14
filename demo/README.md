# Poll Kit Bundle demos

| Demo | Symfony | PHP | URL |
|---|---|---|---|
| `symfony8` | 8.2 | 8.5 | http://localhost:8281 |

```bash
make up-symfony8      # prints "Demo started at: http://localhost:8281"
make setup-symfony8   # composer install + migrations + demo polls
make down-symfony8
```

- FrankenPHP **worker mode** by default (`FRANKENPHP_MODE=worker`: kernel kept alive, not reset between requests);
  `classic` in `.env` + recreate.
- Pages use **UiKit**'s demo platform layout and default theme (REQ-DEMO-014: no CSS framework, no CDN); the login and
  the bundle's poll forms are **FormKit** forms (REQ-DEMO-015).
- Two plans (`demo.plan:weekend-trip`, `demo.plan:team-dinner`), each with a host page embedding
  `<twig:NowoPollKit:SubjectPolls>`; the bundle pages live under `/polls`. Users `organiser` (ROLE_ADMIN), `member` and
  `member2` (ROLE_USER), password `demo`.
- The port is bound to 127.0.0.1. MySQL 9.7 runs on the private Compose network (no published port, demo credentials).
- `make demo-smoke` from the repository root boots each demo in turn and expects HTTP 200 (REQ-TEST-011).

See [DEMO-FRANKENPHP.md](../docs/DEMO-FRANKENPHP.md).
