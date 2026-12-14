# Privacy (GDPR)

## Table of contents

- [Role of the bundle](#role-of-the-bundle)
- [What PollKit stores](#what-pollkit-stores)
- [Hidden voters](#hidden-voters)
- [Access requests](#access-requests)
- [Erasure](#erasure)
- [Retention](#retention)
- [Errors, logs and audit](#errors-logs-and-audit)
- [Events](#events)
- [Host checklist](#host-checklist)

## Role of the bundle

PollKit stores ballots for the host application, which is the controller of that data. A ballot is personal data: it
links a person (the voter id) to an opinion (the options chosen). The bundle stores the minimum needed for one ballot
per voter and vote changes, and gives the host the operations to answer access and erasure requests and to apply
retention. The lawful basis, the privacy notice and the retention periods are the host's decision.

## What PollKit stores

| Table | Personal data | Notes |
| --- | --- | --- |
| `<prefix>poll` | `created_by` (voter id of the creator); the question and description as written by the creator | Free text may contain anything a user types: tell your users |
| `<prefix>poll_option` | Labels as written by the creator | Same |
| `<prefix>poll_ballot` | `voter_id`, `cast_at`, `updated_at`, `revision` | One row per voter per poll |
| `<prefix>poll_choice` | The options chosen by a ballot | Linked to the ballot, hence to the voter |

No names, e-mail addresses, IP addresses, user agents or profile data are stored. Display names come from the host's
`PollVoterDirectoryInterface` at render time and are never stored. No cookies are set by the bundle (the pages use the
host's session for CSRF and flash messages).

## Hidden voters

`voter_visibility: hidden` means **voter names are never shown**, to anyone, managers included: `votersFor()` refuses
the poll, the card shows counts only and says that voters are hidden, no voter ids appear in the HTML. It is **not a
secret ballot**: the server keeps each ballot keyed by voter id so that one vote per voter and vote changes work, and
anyone with database access, a backup, an access-request export or a listener of `BallotCastEvent` can link a ballot to
a voter. Do not present hidden polls as anonymous; anonymous ballots are a non-goal of the bundle.

## Access requests

`PollQueries::ballotsOf(VoterRef, ActorRef::system(Channel::Host), ?after, ?limit)` lists a voter's ballots with their
polls (question, options, choices, dates), keyset-paged. The host builds the export file in its own format, together
with the polls the person created (`created_by`), which the host can find through its own subjects.

## Erasure

`PollOperations::forgetVoter(VoterRef, actor)` (trusted channel; console `nowo:poll-kit:voter:forget <voterId>`):

- ballots in polls that still accept or may again accept votes (draft or open, not past the close date) are
  **deleted** with their choices;
- ballots in closed polls keep counting: their `voter_id` is replaced by a random tombstone (`#forgotten:<uuid>`), so
  final results do not change and the ballot can no longer be linked to the person (Q-PK-9). Tombstones are never
  listed as voters;
- an `access_check` listener may deny a poll: that ballot is left untouched and counted as skipped (handle it in
  the host, or run the erasure again once allowed);
- polls the person created get a random tombstone in `created_by` (`PollView::$createdBy` becomes null, `manage_own`
  no longer applies, `copySubject()` copies the null creator); a denied poll keeps it and is counted as skipped;
- the result reports how many ballots were deleted, tombstoned and skipped and how many creators were forgotten; the
  audit entry carries the counts only, never the voter id. The console command exits with code 3 when anything was
  skipped.

For access requests, `PollQueries::ballotsOf()` lists the person's ballots and `PollQueries::pollsCreatedBy()` the
polls they created (trusted channel; index `idx_poll_creator`).

`forgetVoter()` does not touch texts the person typed into questions and labels: delete those polls through your own
flow (`delete()`, `purgeSubject()`) when they must go. When a member leaves a subject
without erasure, `withdrawFor()` removes their ballot from open polls.

## Retention

`purgeSubject(SubjectRef, actor)` (trusted channel; console `nowo:poll-kit:purge-subject <kind> <id>`) deletes every
poll of a subject with its options and ballots, in chunks; call it when the host object is deleted or reaches its
retention date. The bundle has no automatic retention.

## Errors, logs and audit

- Exceptions carry static messages, codes and field paths; never submitted values.
- The PSR-3 audit sink logs actions with poll and subject ids and counts, without the actor id.
- The AuditKit bridge stores the actor id (the manager; the voter for `ballot.*` entries when `audit.ballots: true`)
  in AuditKit's action log: apply AuditKit's own retention and erasure to it.
- `audit.ballots` is off by default (Q-PK-10). Keep it off for hosts that use hidden polls.

## Events

`BallotCastEvent` and `BallotWithdrawnEvent` carry the voter's `VoterRef`, also for hidden polls. Listeners are host
code: do not forward these events to other users, chats or notifications in a way that reveals who voted on a hidden
poll.

## Host checklist

- [ ] Privacy notice mentions polls: what is stored, who can see names (public polls) and that hidden polls hide names
      but are not anonymous.
- [ ] Access-request export includes `ballotsOf()` and the polls the person created.
- [ ] Erasure calls `forgetVoter()` (and handles created polls).
- [ ] Deleting a host object calls `purgeSubject()`.
- [ ] `audit.ballots` decision recorded; AuditKit retention covers `poll_kit.*` entries.
- [ ] Listeners of ballot events do not leak hidden voters.
- [ ] Backups follow the same retention.
