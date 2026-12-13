# PSR compliance

Package: `nowo-tech/poll-kit-bundle` (`symfony-bundle`)

| PSR | Status | Notes |
| --- | --- | --- |
| PSR-1 / PER Coding Style (PSR-12 successor) | **Adopted** | PHP-CS-Fixer (`@PER-CS` + `@PER-CS:risky`, `@Symfony`), `make cs-check` in CI |
| PSR-4 Autoloading | **Adopted** | `Nowo\PollKitBundle\` maps to `src/`, `Nowo\PollKitBundle\Tests\` to `tests/` |
| PSR-3 Logger | **Adopted** | Channel `poll_kit`; static messages with structured context (action, channel, subject key, poll id, counts); never a question, label, choice or voter id; default audit sink |
| PSR-14 Event dispatcher | **Adopted** | Domain events are plain classes dispatched after the commit (value objects and ids only); the access check is a named Symfony event |
| PSR-20 Clock | **Adopted** | Poll and ballot timestamps, open / close checks inside the vote unit and the close-due sweep read an injected clock (`MockClock` in tests) |
| PSR-11 Container | **N/A** | No service locator; every dependency is injected explicitly |
| PSR-6 Cache | **Adopted** | Optional tally cache on a host pool (`results.cache_pool`, `Psr6TallyCache`); nothing cached in process memory |
| PSR-16 Simple cache | **N/A** | PSR-6 is used |
| PSR-7 / PSR-15 / PSR-17 / PSR-18 | **N/A** | The opt-in pages use Symfony HttpFoundation; no outbound HTTP call |
