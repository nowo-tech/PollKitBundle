# Usage

## Table of contents

- [Concepts](#concepts)
- [Subjects, voters and actors](#subjects-voters-and-actors)
  - [Channels](#channels)
- [Access checker recipes](#access-checker-recipes)
  - [Single-tenant host: roles](#single-tenant-host-roles)
  - [Your own checker](#your-own-checker)
  - [The access_check event](#the-access_check-event)
  - [Voter attributes](#voter-attributes)
- [Subject resolver and voter directory](#subject-resolver-and-voter-directory)
- [Operations](#operations)
  - [Creating a poll](#creating-a-poll)
  - [Editing after the first ballot](#editing-after-the-first-ballot)
  - [Voting](#voting)
  - [Host-channel operations](#host-channel-operations)
- [Queries](#queries)
- [Results and voter visibility](#results-and-voter-visibility)
- [Date and date-time polls](#date-and-date-time-polls)
- [Errors](#errors)
- [Events](#events)
- [Twig functions and components](#twig-functions-and-components)
- [Pages](#pages)
- [Overriding templates](#overriding-templates)
- [Console](#console)
- [Standard Symfony host](#standard-symfony-host)
- [DDD / hexagonal host](#ddd--hexagonal-host)

## Concepts

| Concept | What it is |
| --- | --- |
| Subject | The host object a poll hangs off: `SubjectRef(kind, id)`, for example `SubjectRef('app.plan', $planUuid)`. The bundle never reads your object |
| Poll | Question, optional description, 2+ options of one kind, a choice rule, a results policy, a voter policy, optional open / close dates, a status and a `version` |
| Option | `text` (label), `date` (`Y-m-d`, no zone) or `datetime` (UTC start, optional end, shown in the poll's zone) |
| Ballot | One per voter per poll: the chosen options, a `revision` (1 on the first vote, +1 on each change) |
| Tally | Ballots and votes per option at one snapshot, leaders (ties kept), `final` when the poll is closed |
| Actor | Who acts and from where: `ActorRef(id, channel)`; `ActorRef::system()` for jobs |

The entry points are two public services: `Nowo\PollKitBundle\Application\PollOperations` (writes) and
`Nowo\PollKitBundle\Application\PollQueries` (reads). Both check access on every call.

## Subjects, voters and actors

- `SubjectRef(kind, id)`: `kind` matches `[a-z][a-z0-9_.]{0,63}` (`app.plan`, `chat.conversation`, `wiki.page`);
  `id` is 1–191 bytes of UTF-8 without control characters. As a string key it is `kind:id`
  (`SubjectRef::fromKey('app.plan:42')`).
- `VoterRef(id)`: your user identifier or account id, 1–191 bytes, compared byte for byte. Ids starting with
  `#forgotten:` are reserved for erased voters.
- `ActorRef(id, channel)`: the voter who acts (its id is a `VoterRef`), or `ActorRef::system(Channel::Console)` for
  the console and jobs. The system actor can neither create nor vote.

Nothing is trimmed, lower-cased or normalised: `Bob`, `bob`, `bob ` and `bob` with a no-break space are four voters.
Map your ids consistently before calling the bundle.

### Channels

| Channel | Use | Trusted |
| --- | --- | --- |
| `web` | Pages, component, voter (default actor resolver) | No |
| `api` | A host's own JSON API | No |
| `messenger` | A host's message handlers | No |
| `console` | The bundle's commands, your commands | Yes |
| `host` | Your own services (a DDD host's application layer) | Yes |

Trusted channels may run the subject-wide operations (`copySubject`, `purgeSubject`, `forgetVoter`, `closeDue`,
`withdrawFor`, `ballotsOf`); a `nowo_poll_kit.access_check` listener can still deny copy, purge and `withdrawFor`.

## Access checker recipes

Every decision goes through the guard: your checker gives the default, then every `nowo_poll_kit.access_check`
listener may change it (a deny sticks). The actions are `PollAction::Create`, `View`, `Vote`, `ViewResults`,
`ViewVoters` and `Manage`. `$poll` is a `PollView` (id, subject, effective status, `createdBy`, policies, `closesAt`,
`version`) for poll-level actions, null for `Create` and subject-level checks. The bundle never infers access from
`createdBy` itself: it is there so your checker can grant `Manage` to the creator.

Which method is called:

- an actor whose id equals the session user's identifier → `can($user, …)`;
- any other actor (your API with account ids, Messenger) → `canForActor($actor, …)`;
- no user and `allow_unauthenticated` → `can(null, …)` for `View` / `ViewResults` only.

### Single-tenant host: roles

```yaml
nowo_poll_kit:
    security:
        access_checker: roles
        roles:
            create: [ROLE_EDITOR]
            manage: [ROLE_ADMIN]       # plus the creator, with manage_own: true
            vote: [ROLE_USER]
```

Every user with the role reaches every subject. Use it only where any logged-in user may see every subject.

### Your own checker

```php
namespace App\Poll;

use App\Plan\PlanMembership;
use Nowo\PollKitBundle\Domain\Enum\PollAction;
use Nowo\PollKitBundle\Domain\Model\{ActorRef, PollView, SubjectRef};
use Nowo\PollKitBundle\Domain\Port\PollAccessCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final readonly class PlanPollAccessChecker implements PollAccessCheckerInterface
{
    public function __construct(private PlanMembership $members)
    {
    }

    public function can(?object $user, PollAction $action, SubjectRef $subject, ?PollView $poll = null): bool
    {
        return $user instanceof UserInterface
            && $this->decide($user->getUserIdentifier(), $action, $subject, $poll);
    }

    public function canForActor(ActorRef $actor, PollAction $action, SubjectRef $subject, ?PollView $poll = null): bool
    {
        return $actor->id !== null && $this->decide($actor->id, $action, $subject, $poll);
    }

    private function decide(string $account, PollAction $action, SubjectRef $subject, ?PollView $poll): bool
    {
        if ($subject->kind !== 'app.plan') {
            return false;                                   // deny anything not mapped
        }
        $role = $this->members->roleOf($subject->id, $account);   // null, 'member' or 'organizer'

        return match ($action) {
            PollAction::Create, PollAction::Manage => $role === 'organizer',
            PollAction::View, PollAction::Vote, PollAction::ViewResults, PollAction::ViewVoters => $role !== null,
        };
    }
}
```

```yaml
nowo_poll_kit:
    security: { access_checker: App\Poll\PlanPollAccessChecker }
```

Membership is asked on every call, never cached on a ballot: a member who leaves loses access at once, and their
ballot keeps counting until you call `withdrawFor()` (open polls only). On a poll with hidden voters only a trusted
channel (`host`, `console`) may call `withdrawFor()`: a web manager would learn who voted from its answer.

Drafts are visible to managers only: other actors get "not found" from `show()`, `myBallot()` and `results()`, and
`listForSubject()` leaves drafts out of their pages.

### The access_check event

```php
use Nowo\PollKitBundle\Infrastructure\Symfony\Event\{PollAccessCheckEvent, PollKitEvents};
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener(event: PollKitEvents::ACCESS_CHECK)]
final class FinishedPlanListener
{
    public function __invoke(PollAccessCheckEvent $event): void
    {
        if ($event->action->value === 'vote' && $this->plans->isFinished($event->subject->id)) {
            $event->deny();        // sticks: no other listener can grant it back
        }
    }
}
```

The event carries `action`, `subject`, `poll` (or null), `actor` (with its channel), `user` (or null) and
`defaultGranted`. It is dispatched before every decision, including the host-channel operations `copySubject`,
`purgeSubject` and `withdrawFor`.

### Voter attributes

`POLL_CREATE`, `POLL_VIEW`, `POLL_VOTE`, `POLL_VIEW_RESULTS`, `POLL_VIEW_VOTERS` and `POLL_MANAGE` on a
`PollPermissionSubject(subject, ?poll)`:

```twig
{% if is_granted('POLL_CREATE', nowo_poll_kit_permission('app.plan:' ~ plan.id)) %}
    <a href="{{ path('nowo_poll_kit_create', {kind: 'app.plan', id: plan.id}) }}">New poll</a>
{% endif %}
```

The voter decides for the user of the token being voted on, through the same guard (checker + listeners).

## Subject resolver and voter directory

```php
use Nowo\PollKitBundle\Domain\Model\{ActorRef, ResolvedSubject, SubjectRef};
use Nowo\PollKitBundle\Domain\Port\PollSubjectResolverInterface;

final readonly class PlanSubjectResolver implements PollSubjectResolverInterface
{
    public function resolve(ActorRef $actor, SubjectRef $subject): ?ResolvedSubject
    {
        $plan = $this->plans->find($subject->id);
        if ($plan === null) {
            return null;                                   // 404 everywhere, ids cannot be probed
        }

        return new ResolvedSubject($subject, $plan->title(), '/plans/' . $plan->id(), $plan->timezone());
    }
}
```

The returned `SubjectRef` must equal the asked one byte for byte, otherwise the subject is "not found". The optional
zone is the default zone of the create page. A `PollVoterDirectoryInterface::describe(list<VoterRef>, ActorRef)`
returns `array<string, VoterDisplay>` keyed by voter id, in one batch; it is asked only for `voters: public` polls
whose voters the viewer may see.

## Operations

| Operation | Access | Returns | Errors |
| --- | --- | --- | --- |
| `create(CreatePoll, actor)` | `Create` on the subject | `PollId` | `NOT_FOUND`, `ACCESS_DENIED`, `POLL_001`, `POLL_006` |
| `edit(EditPoll, actor)` | `Manage` | `Poll` | `NOT_FOUND`, `ACCESS_DENIED`, `POLL_004`, `POLL_005`, `POLL_001`, `POLL_006` |
| `open(id, actor, ?version)` | `Manage` | `Poll` | `POLL_002` on a closed poll (use reopen), `POLL_004` |
| `close(id, actor, ?version)` | `Manage` | `Poll` | `POLL_002` on a draft, `POLL_004`; closing a closed poll changes nothing |
| `reopen(id, actor, ?closesAt, ?version)` | `Manage` | `Poll` | `POLL_001` when `closesAt` is not in the future, `POLL_002` on a draft, `POLL_004` |
| `delete(id, actor, ?version)` | `Manage` | — | `POLL_004` |
| `resetBallots(id, actor, ?version)` | `Manage` | ballots deleted | `POLL_004` |
| `vote(id, list<OptionId\|string>, actor)` | `Vote` | `BallotReceipt(ballot, changed)` | `POLL_002`, `POLL_003` |
| `withdraw(id, actor)` | `Vote` | `bool` (a ballot was deleted) | `POLL_002` |
| `withdrawFor(id, VoterRef, actor)` | trusted channel, or `Manage` | `bool` | — (a closed poll keeps the ballot: `false`) |
| `copySubject(from, to, actor)` | trusted channel (`Manage` on `from`, `Create` on `to` through listeners) | `list<PollId>` | `POLL_001` when both subjects are the same |
| `purgeSubject(subject, actor)` | trusted channel (`Manage` through listeners) | `PurgeResult(polls, ballots)` | — |
| `forgetVoter(VoterRef, actor)` | trusted channel | `ForgetResult(deleted, tombstoned)` | — |
| `closeDue(actor)` | trusted channel | polls closed | — |

Every operation can also throw `Nowo\TransactionContract\ConcurrencyConflict` when the database stayed contended
after `transaction.max_attempts` ([CONCURRENCY.md](CONCURRENCY.md#conflicts)).

### Creating a poll

```php
use Nowo\PollKitBundle\Application\Command\CreatePoll;
use Nowo\PollKitBundle\Domain\Enum\{OptionKind, ResultsVisibility, VoterVisibility};
use Nowo\PollKitBundle\Domain\Model\{ChoiceRule, OptionInput};

$id = $operations->create(new CreatePoll(
    subject: $subject,
    question: 'Where do we eat?',
    options: [OptionInput::text('Pizza'), OptionInput::text('Sushi'), OptionInput::text('Tapas')],
    kind: OptionKind::Text,
    choice: ChoiceRule::multiple(1, 2),
    description: '',
    timezone: null,                                   // required for OptionKind::DateTime
    resultsVisibility: ResultsVisibility::AfterVote,  // null: defaults.results_visibility
    voterVisibility: VoterVisibility::Public,         // null: defaults.voter_visibility
    opensAt: null,
    closesAt: new \DateTimeImmutable('+3 days'),
    draft: false,                                     // true: a draft, opened later with open()
), $actor);
```

Rules: question 1–`question_max` characters on one line; description up to `description_max` (line breaks allowed);
2 to `max_options` options, unique (labels after NFC normalisation, stored as typed); `choice.max` at most the option
count; `closesAt` in the future; `opensAt` before `closesAt`. Errors come together in one `InvalidPollException`
whose `$errors` property maps field paths (`question`, `options[2]`, `closes_at`, …) to translation keys, never to submitted
values.

### Editing after the first ballot

`EditPoll(pollId, question, description, closesAt, resultsVisibility, voterVisibility, ?choice, ?options, addOptions,
?version)` replaces the editable fields (pass the current values for those you keep). Before the first ballot
everything may change, and `options` (when not null) replaces the option list. After it:

- question, description and close date stay editable;
- the results visibility may only become more open (`managers_only` → `after_close` → `after_vote` → `always`);
- the choice rule and the voter visibility are frozen;
- options can only be added (`addOptions`), never edited or removed (`POLL_005` otherwise).

`version` makes the edit conditional: a different stored version answers `POLL_004` (use it as your If-Match). Every
manager change bumps the version.

### Voting

```php
$receipt = $operations->vote($pollId, [$optionA, $optionB], $actor);
$receipt->changed;            // false when the same choices were already stored (no event, no revision bump)
$receipt->ballot->revision;   // 1 after the first vote
```

A vote is accepted while the poll is open, after `opensAt` and before `closesAt`, checked with the clock inside the
transaction. Choices must be options of that poll, without duplicates, between `min` and `max`. Two parallel votes of
the same voter end with one ballot; the last writer wins.

### Host-channel operations

```php
use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Model\ActorRef;

$host = ActorRef::system(Channel::Host);

$operations->withdrawFor($pollId, new VoterRef($leavingMember), $host);     // QQ-PK-3: open polls only
$operations->copySubject($oldPlan, $newPlan, $host);                        // polls without ballots, open, dates cleared
$operations->purgeSubject($plan, $host);                                    // chunks of batch_size, idempotent
$operations->forgetVoter(new VoterRef($account), $host);                    // GDPR erasure
```

## Queries

| Query | Access | Returns |
| --- | --- | --- |
| `show(id, actor)` | `View` | `PollDetails`: poll, view, resolved subject, own ballot, results (or null per policy), `acceptsBallots`, `canVote`, `canManage`, `canViewVoters`, `hasBallots` |
| `listForSubject(subject, actor, ?cursor, ?limit)` | `View` on the subject | `PollPage`: resolved subject, `PollSummary` items (poll, effective status, voted), `next` cursor, `canCreate` |
| `myBallot(id, actor)` | `View` | `?Ballot` |
| `results(id, actor)` | `View` + results policy | `PollResults` (tally + `ResultRow` per option: votes, percent, leader); `ACCESS_DENIED` when hidden for this viewer |
| `votersFor(id, option, actor, ?after, ?limit)` | results visible + `voters: public` + `ViewVoters` | `VoterPage` (voter refs, display names, `next`) |
| `ballotsOf(VoterRef, actor, ?after, ?limit)` | trusted channel | `list<array{ballot, poll}>` for access requests |

Lists are newest first, keyset-paged by id (pass `next` back as the cursor). An unknown poll, a subject the resolver
does not return, a kind outside `allowed_subject_kinds` or `View` denied all answer `NOT_FOUND`.

## Results and voter visibility

| `results_visibility` | Who sees the counts (managers always do) |
| --- | --- |
| `always` | Everyone with `ViewResults` |
| `after_vote` (default) | Voters who have a ballot, and everyone with `ViewResults` once the poll is closed |
| `after_close` | Everyone with `ViewResults` once the poll is closed |
| `managers_only` | Managers only |

`voter_visibility: public` lets viewers with `ViewVoters` see who chose each option (names from your directory) when
they may see the results. `hidden` never lists voters, to anyone, managers included; the card says so. Hidden is not a
secret ballot: the server keeps each ballot keyed by voter id so one vote per voter and vote changes work
([PRIVACY.md](PRIVACY.md#hidden-voters)).

## Date and date-time polls

- `OptionInput::date('2026-12-24')`: a calendar day with no zone, shown with the weekday in the viewer's locale.
- `OptionInput::dateTime('2026-12-24 18:00', '2026-12-24 20:00')`: local times in the poll's `timezone` (formats
  `Y-m-d H:i`, `Y-m-d\TH:i`, with optional seconds) or `DateTimeImmutable` instants; stored in UTC; an end must be
  after its start. A local time that does not exist (inside a DST gap) is refused, never moved silently.
- Options are sorted chronologically; their zone is shown next to the poll's date and time labels.
- On the pages, options are typed one per line: `2026-12-24` or `2026-12-24 18:00 - 20:00`
  (`- 2026-12-25 01:00` for an end on another day).

## Errors

All bundle failures extend `Nowo\PollKitBundle\Domain\Exception\PollKitException` with a stable `errorCode()` and a
translation key (`messageKey()`); messages are static.

| Exception | Code | Meaning | Suggested HTTP |
| --- | --- | --- | --- |
| `InvalidPollException` | `POLL_001` | Invalid definition; `$errors` maps field paths to keys | 422 |
| `PollNotOpenException` | `POLL_002` | Draft, closed, before `opensAt` or past `closesAt` | 409 |
| `InvalidChoiceException` | `POLL_003` | Unknown option, duplicate, too few, too many (`$reason`) | 422 |
| `StaleVersionException` | `POLL_004` | The poll changed since it was read | 412 |
| `EditLockedException` | `POLL_005` | Change not allowed once the poll has ballots | 409 |
| `LimitReachedException` | `POLL_006` | Options per poll or polls per subject | 422 |
| `PollNotFoundException` | `NOT_FOUND` | Unknown, invisible, outside the allowed kinds | 404 |
| `AccessDeniedException` | `ACCESS_DENIED` | Visible but the action is denied | 403 |
| `ConcurrencyConflict` (transaction-contract) | `CONFLICT_001` (`CONFLICT_002` when `committed`) | Contention survived the replays | 409 (+ `Retry-After` for `CONFLICT_001` only) |

Malformed ids (`new PollId('x')`, a bad subject kind) throw `InvalidValueException` (an `InvalidArgumentException`);
the pages answer 404.

## Events

Dispatched after the transaction, by class name, carrying ids only (`Nowo\PollKitBundle\Domain\Event`):

| Event | Fields |
| --- | --- |
| `PollCreatedEvent` | pollId, subject, actor (also once per copied poll) |
| `PollUpdatedEvent` | pollId, subject, actor, version |
| `PollOpenedEvent`, `PollReopenedEvent`, `PollDeletedEvent` | pollId, subject, actor |
| `PollClosedEvent` | pollId, subject, actor, reason (`manual` or `due`) |
| `BallotCastEvent` | pollId, subject, actor, voter, revision, changed (a change of an earlier ballot) |
| `BallotWithdrawnEvent` | pollId, subject, actor, voter |
| `BallotsResetEvent` | pollId, subject, actor, ballots |
| `SubjectPurgedEvent` | subject, actor, polls, ballots |

`BallotCastEvent` and `BallotWithdrawnEvent` carry the voter even for `voters: hidden` polls (server-side listeners
need it): never publish them to other users. A poll that passes its close date dispatches `PollClosedEvent` (reason
`due`) only when `nowo:poll-kit:close-due` runs.

## Twig functions and components

Available when Twig, `symfony/form`, UiKit and FormKit are installed:

| Function | Component | Renders |
| --- | --- | --- |
| `nowo_poll_kit_poll(subject, pollId)` | `<twig:NowoPollKit:Poll subject="kind:id" poll="uuid" />` | The poll card: question, options, own ballot, results per policy, close date, actions |
| `nowo_poll_kit_subject_polls(subject, limit = 5)` | `<twig:NowoPollKit:SubjectPolls subject="kind:id" :limit="5" />` | The newest polls of a subject as cards (1–20), with "all polls" / "new poll" links when the pages are on |
| `nowo_poll_kit_permission(subject, poll = null)` | — | The subject of `is_granted('POLL_*', …)` |

The components need `symfony/ux-twig-component` and render the same markup as the functions. An unknown, invisible or
malformed poll or subject renders nothing (no error inside a host page, nothing to probe); a poll id under another
subject renders nothing. Without a user (and without `allow_unauthenticated`) nothing is rendered.

**The vote form and the manager actions need the pages' routes** (`ui.enabled: true`): without them the card is
read-only. Each POST carries `return_to` = the current page, so the voter comes back to your page after voting.

## Pages

With `ui.enabled`, under `ui.route_prefix`:

- **List** `{prefix}/{kind}/{id}`: the subject's polls, newest first (UiKit list scaffold, "older" link), status, close
  date, whether you voted, "New poll" when `Create` is granted.
- **Create** `/new` and **edit** `/{poll}/edit`: FormKit forms (question, description, option kind, zone, options one
  per line, single or multiple with a maximum, results and voter visibility, close date, draft). After the first
  ballot the edit page locks the option list, the rule and the voter visibility and offers "add options".
- **Show** `/{poll}`: the card with the vote form and the actions.
- **Vote** `POST /{poll}/vote`; **actions** `/{poll}/{withdraw|open|close|reopen|reset|delete}`: a confirmation page
  on GET (the no-JavaScript path of UiKit's confirm dialog), the action on POST.

No user → the firewall's entry point; unknown or invisible subject or poll, or a poll under another subject → 404;
action denied → 403; contention → 409 with `X-Conflict-Code` (`Retry-After` only for `CONFLICT_001`:
`CONFLICT_002` means part of the change was saved, so reload instead of retrying); a manager action or edit posted
without a valid `version` → stale (`POLL_004`), never applied to the current version; invalid form → 422; after a POST a
303 redirect to `return_to` (same-origin paths only) or to the poll. Every answer is `Cache-Control: no-store, private`.

## Overriding templates

Copy the file to `templates/bundles/NowoPollKitBundle/<path>`; your copy wins. Prefer `ui.layout` and the UiKit
blocks over a full copy, so bundle upgrades keep shipping UI fixes. [TEMPLATES.md](TEMPLATES.md) lists every page,
its scaffold, view model and blocks, and the page contract.

| Path | Used by |
| --- | --- |
| `_card.html.twig` | The poll card (pages and component) |
| `list.html.twig`, `show.html.twig`, `form.html.twig` | The list, poll and create / edit pages (UiKit scaffolds) |
| `component/poll.html.twig`, `component/subject_polls.html.twig` | `nowo_poll_kit_poll()`, `nowo_poll_kit_subject_polls()` |
| `components/Poll.html.twig`, `components/SubjectPolls.html.twig` | The UX Twig components (wrap the functions) |

## Console

| Command | What it does | Exit |
| --- | --- | --- |
| `nowo:poll-kit:close-due` | Closes the open polls whose close date passed (`closedAt` = the close date), dispatches `PollClosedEvent` (reason `due`), audits | 0, 1 on a bundle failure |
| `nowo:poll-kit:purge-subject <kind> <id> [--yes]` | Deletes every poll of the subject with its ballots, in chunks | 0; 2 invalid subject; 1 not confirmed or denied |
| `nowo:poll-kit:voter:forget <voterId> [--yes]` | GDPR erasure: deletes ballots in open polls, tombstones them in closed polls, forgets the voter as creator | 0; 2 invalid id; 1 not confirmed; 3 incomplete (a listener denied some polls) |

Without `--yes` the destructive commands ask for confirmation (and refuse in non-interactive mode). They act as the
system actor on the `console` channel; an `access_check` listener can deny the purge.

Run `close-due` every minute from cron or a Scheduler task of your own; correctness never depends on it.

## Standard Symfony host

1. `access_checker: roles` (single tenant) or your checker; optional `subject_resolver`.
2. `ui.enabled: true`, the routes import, your layout in `ui.layout`.
3. In a host page: `{{ nowo_poll_kit_subject_polls('app.event:' ~ event.id) }}` or the components.
4. Listen to `PollClosedEvent` to tell people the outcome.

## DDD / hexagonal host

The host keeps its own HTTP contract and calls the operations from an infrastructure adapter. Example of a
A plan-style host (subject `app.plan`, voter = account UUID):

```php
namespace App\Coordination\Infrastructure\Poll;

use Nowo\PollKitBundle\Application\{PollOperations, PollQueries};
use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Exception\{PollKitException, StaleVersionException};
use Nowo\PollKitBundle\Domain\Model\{ActorRef, PollId, SubjectRef};

final readonly class PollKitAdapter
{
    public function __construct(private PollOperations $operations, private PollQueries $queries)
    {
    }

    /** PUT /api/v1/plans/{planId}/polls/{pollId}/vote with optionIds[] */
    public function vote(string $planId, string $pollId, array $optionIds, string $accountId): void
    {
        $actor   = new ActorRef($accountId, Channel::Api);
        $details = $this->queries->show(new PollId($pollId), $actor);
        if (!$details->poll->subject->equals(new SubjectRef('app.plan', $planId))) {
            throw new PollNotInPlan();                            // your 404
        }
        $this->operations->vote($details->poll->id, $optionIds, $actor);
    }
}
```

```yaml
nowo_poll_kit:
    connection: default
    doctrine: { register_mapping: false }            # the DDL is copied into the host's migrations
    allowed_subject_kinds: [app.plan]
    security: { access_checker: App\Coordination\Infrastructure\Poll\PlanAccessChecker }
    subject_resolver: App\Coordination\Infrastructure\Poll\PlanSubjectResolver
```

- The checker asks the Planning context: organiser → `Create` / `Manage`, member → `View` / `Vote` / `ViewResults` /
  `ViewVoters`; a finished plan denies `Vote`.
- Map `PollKitException::errorCode()` and `ConcurrencyConflict` to your problem responses ([Errors](#errors)); use
  `PollView::$version` / `Poll::$version` as your ETag and pass it to `close()`, `edit()`, … for If-Match.
- Departed member: `withdrawFor()` with `ActorRef::system(Channel::Host)`; plan duplicated: `copySubject()`; plan
  purged: `purgeSubject()`; account erased: `forgetVoter()`.
- Listen to the domain events and map them to your own bus; they are dispatched after the bundle's transaction.
