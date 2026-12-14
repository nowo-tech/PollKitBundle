<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Integration\Database;

use DateTimeImmutable;
use Nowo\PollKitBundle\Application\Command\CreatePoll;
use Nowo\PollKitBundle\Application\Command\EditPoll;
use Nowo\PollKitBundle\Application\PollKitSettings;
use Nowo\PollKitBundle\Application\Read\BallotReceipt;
use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Enum\OptionKind;
use Nowo\PollKitBundle\Domain\Enum\PollStatus;
use Nowo\PollKitBundle\Domain\Enum\ResultsVisibility;
use Nowo\PollKitBundle\Domain\Enum\VoterVisibility;
use Nowo\PollKitBundle\Domain\Event\PollClosedEvent;
use Nowo\PollKitBundle\Domain\Exception\AccessDeniedException;
use Nowo\PollKitBundle\Domain\Exception\EditLockedException;
use Nowo\PollKitBundle\Domain\Exception\InvalidChoiceException;
use Nowo\PollKitBundle\Domain\Exception\InvalidPollException;
use Nowo\PollKitBundle\Domain\Exception\LimitReachedException;
use Nowo\PollKitBundle\Domain\Exception\PollNotFoundException;
use Nowo\PollKitBundle\Domain\Exception\PollNotOpenException;
use Nowo\PollKitBundle\Domain\Exception\StaleVersionException;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\ChoiceRule;
use Nowo\PollKitBundle\Domain\Model\OptionInput;
use Nowo\PollKitBundle\Domain\Model\Poll;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\PollLimits;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Model\VoterRef;
use Nowo\PollKitBundle\Infrastructure\Support\Psr6TallyCache;
use Nowo\PollKitBundle\Tests\Fixtures\Application\Harness;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

use function array_filter;
use function array_values;
use function str_starts_with;

/**
 * Every operation and query on a real database: lifecycle, edits, versions, access, results policy, GDPR, retention.
 */
final class LifecycleTest extends DatabaseTestCase
{
    public function testDraftOpenCloseReopenDelete(): void
    {
        $id    = $this->textPoll(draft: true);
        $owner = self::actor('owner');
        self::assertSame(PollStatus::Draft, $this->h->queries->show($id, $owner)->view->status);
        try {
            $this->h->queries->show($id, self::actor('alice'));
            self::fail('A member saw a draft.');
        } catch (PollNotFoundException) {
        }
        $this->expectNotOpen(fn (): Poll => $this->h->operations->close($id, $owner));
        $this->expectNotOpen(fn (): Poll => $this->h->operations->reopen($id, $owner));

        $poll = $this->h->operations->open($id, $owner, 1);
        self::assertSame(PollStatus::Open, $poll->status);
        self::assertSame(2, $poll->version);
        self::assertSame(2, $this->h->operations->open($id, $owner)->version, 'opening an open poll changes nothing');

        $closed = $this->h->operations->close($id, $owner);
        self::assertSame(PollStatus::Closed, $closed->status);
        self::assertNotNull($closed->closedAt);
        self::assertSame($closed->version, $this->h->operations->close($id, $owner)->version);
        $this->expectNotOpen(fn (): Poll => $this->h->operations->open($id, $owner));

        try {
            $this->h->operations->reopen($id, $owner, new DateTimeImmutable('2026-12-01'));
            self::fail('past close date');
        } catch (InvalidPollException $e) {
            self::assertArrayHasKey('closes_at', $e->errors);
        }
        $reopened = $this->h->operations->reopen($id, $owner, new DateTimeImmutable('2026-12-20 10:00 UTC'));
        self::assertSame(PollStatus::Open, $reopened->status);
        self::assertNull($reopened->closedAt);

        try {
            $this->h->operations->delete($id, $owner, 1);
            self::fail('stale');
        } catch (StaleVersionException) {
        }
        $this->h->operations->delete($id, $owner);
        $this->expectException(PollNotFoundException::class);
        $this->h->queries->show($id, $owner);
    }

    public function testCloseAtPastCloseDateUsesTheCloseDate(): void
    {
        $id = $this->textPoll(closesAt: new DateTimeImmutable('2026-12-14 10:00 UTC'));
        $this->h->clock->modify('+2 days');
        $closed = $this->h->operations->close($id, self::actor('owner'));
        self::assertSame('2026-12-14 10:00', $closed->closedAt?->format('Y-m-d H:i'));
    }

    public function testStaleTransition(): void
    {
        $id = $this->textPoll();
        $this->expectException(StaleVersionException::class);
        $this->h->operations->close($id, self::actor('owner'), 7);
    }

    public function testEditBeforeAndAfterBallots(): void
    {
        $id    = $this->textPoll();
        $owner = self::actor('owner');
        $poll  = $this->h->operations->edit(new EditPoll($id, 'Dinner?', 'Friday', null, ResultsVisibility::AfterVote, VoterVisibility::Hidden, ChoiceRule::multiple(1, 2), [OptionInput::text('Pizza'), OptionInput::text('Ramen')], [], 1), $owner);
        self::assertSame('Dinner?', $poll->question);
        self::assertCount(2, $poll->options);
        self::assertSame(2, $poll->version);

        try {
            $this->h->operations->edit(new EditPoll($id, 'x?', '', null, ResultsVisibility::Always, VoterVisibility::Public, version: 1), $owner);
            self::fail('stale');
        } catch (StaleVersionException) {
        }

        $this->h->operations->vote($id, [$poll->options[0]->id], self::actor('alice'));
        $poll = $this->h->operations->edit(new EditPoll($id, 'Dinner?', 'Friday', null, ResultsVisibility::AfterVote, VoterVisibility::Hidden, null, null, [OptionInput::text('Tacos')]), $owner);
        self::assertCount(3, $poll->options);
        self::assertSame(1, $this->h->store->countBallots($id), 'adding options keeps ballots');

        $this->expectException(EditLockedException::class);
        $this->h->operations->edit(new EditPoll($id, 'Dinner?', 'Friday', null, ResultsVisibility::AfterVote, VoterVisibility::Hidden, null, [OptionInput::text('Only')]), $owner);
    }

    public function testReplacingOptionsDropsTheirChoices(): void
    {
        $id      = $this->textPoll();
        $options = $this->h->queries->show($id, self::actor('owner'))->poll->options;
        $edited  = $this->h->operations->edit(new EditPoll($id, 'Where do we eat?', '', null, ResultsVisibility::Always, VoterVisibility::Public, ChoiceRule::single(), [OptionInput::text('Tapas'), OptionInput::text('Pizza')]), self::actor('owner'));
        self::assertSame(['Tapas', 'Pizza'], [$edited->options[0]->label, $edited->options[1]->label]);
        self::assertNotSame($options[0]->id->value, $edited->options[1]->id->value);
    }

    public function testVoteRules(): void
    {
        $id      = $this->textPoll(closesAt: new DateTimeImmutable('2026-12-14 10:00 UTC'));
        $options = $this->h->queries->show($id, self::actor('alice'))->poll->options;

        try {
            $this->h->operations->vote($id, [$options[0]->id, $options[1]->id], self::actor('alice'));
            self::fail('single choice');
        } catch (InvalidChoiceException) {
        }
        try {
            $this->h->operations->vote($id, ['00000000-0000-7000-8000-000000000000'], self::actor('alice'));
            self::fail('unknown option');
        } catch (InvalidChoiceException) {
        }
        try {
            $this->h->operations->vote($id, [$options[0]->id], self::actor('carol'));
            self::fail('carol may only view');
        } catch (AccessDeniedException) {
        }
        try {
            $this->h->operations->vote($id, [$options[0]->id], ActorRef::system(Channel::Web));
            self::fail('no actor');
        } catch (AccessDeniedException) {
        }
        try {
            $this->h->operations->withdraw($id, ActorRef::system(Channel::Web));
            self::fail('no actor');
        } catch (AccessDeniedException) {
        }
        self::assertFalse($this->h->operations->withdraw($id, self::actor('alice')), 'nothing to withdraw');

        $this->h->operations->vote($id, [$options[0]->id], self::actor('alice'));
        $this->h->clock->modify('+2 days');
        $this->expectNotOpen(fn (): BallotReceipt => $this->h->operations->vote($id, [$options[1]->id], self::actor('alice')));
        $this->expectNotOpen(fn (): bool => $this->h->operations->withdraw($id, self::actor('alice')));
        self::assertFalse($this->h->operations->withdrawFor($id, new VoterRef('alice'), self::actor('owner')), 'closed polls keep their ballots');
    }

    public function testAuditedBallotsWhenEnabled(): void
    {
        $h       = new Harness($this->connection, settings: new PollKitSettings(new PollLimits(), auditBallots: true));
        $id      = $h->operations->create(new CreatePoll($this->subject, 'Q?', [OptionInput::text('A'), OptionInput::text('B')]), self::actor('owner'));
        $options = $h->queries->show($id, self::actor('alice'))->poll->options;
        $h->operations->vote($id, [$options[0]->id], self::actor('alice'));
        $h->operations->vote($id, [$options[1]->id], self::actor('alice'));
        $h->operations->withdraw($id, self::actor('alice'));
        self::assertSame(['poll.create', 'ballot.cast', 'ballot.cast', 'ballot.withdraw'], $h->audit->actions());
        self::assertSame(['PollCreatedEvent', 'BallotCastEvent', 'BallotCastEvent', 'BallotWithdrawnEvent'], $h->events->names());
    }

    public function testCreateRefusals(): void
    {
        try {
            $this->h->operations->create(new CreatePoll($this->subject, 'Q?', [OptionInput::text('A'), OptionInput::text('B')]), self::actor('alice'));
            self::fail('alice may not create');
        } catch (AccessDeniedException) {
        }
        try {
            $this->h->operations->create(new CreatePoll($this->subject, 'Q?', [OptionInput::text('A'), OptionInput::text('B')]), ActorRef::system(Channel::Console));
            self::fail('no creator');
        } catch (AccessDeniedException) {
        }
        $this->h->subjects->unknown = ['app.plan:gone'];
        try {
            $this->h->operations->create(new CreatePoll(new SubjectRef('app.plan', 'gone'), 'Q?', [OptionInput::text('A'), OptionInput::text('B')]), self::actor('owner'));
            self::fail('unknown subject');
        } catch (PollNotFoundException) {
        }

        $h = new Harness($this->connection, settings: new PollKitSettings(new PollLimits(maxPollsPerSubject: 1)));
        $h->operations->create(new CreatePoll($this->subject, 'Q?', [OptionInput::text('A'), OptionInput::text('B')]), self::actor('owner'));
        $this->expectException(LimitReachedException::class);
        $h->operations->create(new CreatePoll($this->subject, 'Q2?', [OptionInput::text('A'), OptionInput::text('B')]), self::actor('owner'));
    }

    public function testAllowedSubjectKinds(): void
    {
        $h = new Harness($this->connection, settings: new PollKitSettings(new PollLimits(), allowedSubjectKinds: ['wiki.page']));
        $this->expectException(PollNotFoundException::class);
        $h->operations->create(new CreatePoll($this->subject, 'Q?', [OptionInput::text('A'), OptionInput::text('B')]), self::actor('owner'));
    }

    public function testDatePollInTheSubjectZone(): void
    {
        $id   = $this->h->operations->create(new CreatePoll($this->subject, 'When?', [OptionInput::dateTime('2026-12-24 18:00', '2026-12-24 20:00'), OptionInput::dateTime('2026-12-25 13:00')], OptionKind::DateTime, timezone: 'Europe/Madrid'), self::actor('owner'));
        $poll = $this->h->queries->show($id, self::actor('owner'))->poll;
        self::assertSame('2026-12-24 17:00', $poll->options[0]->startsAt?->format('Y-m-d H:i'));
        self::assertSame('2026-12-24 19:00', $poll->options[0]->endsAt?->format('Y-m-d H:i'));
        self::assertNull($poll->options[1]->endsAt);

        $days = $this->h->operations->create(new CreatePoll($this->subject, 'Which day?', [OptionInput::date('2026-12-24'), OptionInput::date('2026-12-23')], OptionKind::Date, timezone: 'Europe/Madrid'), self::actor('owner'));
        self::assertSame('2026-12-23', $this->h->queries->show($days, self::actor('owner'))->poll->options[0]->day);
    }

    public function testResultsPolicyPerViewer(): void
    {
        $after   = $this->textPoll(results: ResultsVisibility::AfterVote);
        $options = $this->h->queries->show($after, self::actor('alice'))->poll->options;
        self::assertNull($this->h->queries->show($after, self::actor('alice'))->results);
        self::assertNotNull($this->h->queries->show($after, self::actor('owner'))->results, 'managers always see results');
        $this->h->operations->vote($after, [$options[0]->id], self::actor('alice'));
        $details = $this->h->queries->show($after, self::actor('alice'));
        self::assertNotNull($details->results);
        self::assertTrue($details->canViewVoters);
        self::assertFalse($details->hasBallots, 'only managers learn whether ballots exist');
        self::assertTrue($this->h->queries->show($after, self::actor('owner'))->hasBallots);
        try {
            $this->h->queries->results($after, self::actor('bob'));
            self::fail('bob has not voted');
        } catch (AccessDeniedException) {
        }

        $close = $this->textPoll(results: ResultsVisibility::AfterClose, closesAt: new DateTimeImmutable('2026-12-14 10:00 UTC'));
        $this->h->operations->vote($close, [$this->h->queries->show($close, self::actor('alice'))->poll->options[0]->id], self::actor('alice'));
        self::assertNull($this->h->queries->show($close, self::actor('alice'))->results);
        $this->h->clock->modify('+2 days');
        $results = $this->h->queries->results($close, self::actor('alice'));
        self::assertTrue($results->tally->final);
        self::assertSame(1, $results->tally->ballots);

        $managers = $this->textPoll(results: ResultsVisibility::ManagersOnly);
        self::assertNull($this->h->queries->show($managers, self::actor('alice'))->results);
        self::assertSame(0, $this->h->queries->results($managers, self::actor('owner'))->tally->ballots);

        $this->expectException(PollNotFoundException::class);
        $this->h->queries->show($after, self::actor('stranger'));
    }

    public function testVotersPublicAndHidden(): void
    {
        $public  = $this->textPoll();
        $options = $this->h->queries->show($public, self::actor('alice'))->poll->options;
        $this->h->operations->vote($public, [$options[0]->id], self::actor('bob'));
        $this->h->operations->vote($public, [$options[0]->id], self::actor('alice'));
        $page = $this->h->queries->votersFor($public, $options[0]->id->value, self::actor('alice'), null, 1);
        self::assertSame('alice', $page->voters[0]->id);
        self::assertSame('alice', $page->names['alice']->name);
        self::assertSame('alice', $page->next);
        $page = $this->h->queries->votersFor($public, $options[0]->id, self::actor('alice'), 'alice');
        self::assertSame(['bob'], [$page->voters[0]->id]);
        self::assertNull($page->next);
        self::assertSame([], $this->h->queries->votersFor($public, $options[1]->id, self::actor('alice'))->voters);

        foreach (['not-a-uuid', '00000000-0000-7000-8000-000000000000'] as $unknown) {
            try {
                $this->h->queries->votersFor($public, $unknown, self::actor('alice'));
                self::fail('unknown option');
            } catch (PollNotFoundException) {
            }
        }
        try {
            $this->h->queries->votersFor($public, $options[0]->id, self::actor('carol'));
            self::fail('carol may not see voters');
        } catch (AccessDeniedException) {
        }

        $hidden = $this->textPoll(voters: VoterVisibility::Hidden);
        $option = $this->h->queries->show($hidden, self::actor('owner'))->poll->options[0]->id;
        $this->h->operations->vote($hidden, [$option], self::actor('alice'));
        self::assertFalse($this->h->queries->show($hidden, self::actor('owner'))->canViewVoters);
        $this->expectException(AccessDeniedException::class);
        $this->h->queries->votersFor($hidden, $option, self::actor('owner'));
    }

    public function testListForSubjectPagesAndCursor(): void
    {
        $ids = [];
        for ($i = 0; $i < 3; ++$i) {
            $ids[] = $this->textPoll();
        }
        $first = $this->h->queries->listForSubject($this->subject, self::actor('alice'), null, 2);
        self::assertCount(2, $first->items);
        self::assertSame($ids[2]->value, $first->items[0]->poll->id->value);
        self::assertNotNull($first->next);
        self::assertFalse($first->canCreate);
        $second = $this->h->queries->listForSubject($this->subject, self::actor('alice'), $first->next, 2);
        self::assertCount(1, $second->items);
        self::assertNull($second->next);
        self::assertCount(3, $this->h->queries->listForSubject($this->subject, self::actor('owner'), 'garbage')->items);
        self::assertTrue($this->h->queries->listForSubject($this->subject, self::actor('owner'))->canCreate);

        $this->h->operations->vote($ids[0], [$this->h->queries->show($ids[0], self::actor('alice'))->poll->options[0]->id], self::actor('alice'));
        $page = $this->h->queries->listForSubject($this->subject, self::actor('alice'));
        self::assertTrue($page->items[2]->voted);
        self::assertFalse($page->items[0]->voted);
        self::assertNull($this->h->queries->myBallot($ids[1], self::actor('alice')));
        $this->h->gate->grants[''] = ['view'];
        self::assertNull($this->h->queries->myBallot($ids[1], ActorRef::system(Channel::Web)));
    }

    public function testCopyAndPurgeSubject(): void
    {
        $this->textPoll();
        $this->textPoll();
        $this->textPoll();
        $to     = new SubjectRef('app.plan', 'plan-2');
        $copied = $this->h->operations->copySubject($this->subject, $to, ActorRef::system(Channel::Host));
        self::assertCount(3, $copied);
        self::assertCount(3, $this->h->queries->listForSubject($to, self::actor('owner'))->items);

        try {
            $this->h->operations->copySubject($to, $to, ActorRef::system(Channel::Host));
            self::fail('same subject');
        } catch (InvalidPollException) {
        }
        try {
            $this->h->operations->copySubject($this->subject, $to, self::actor('alice'));
            self::fail('web actor');
        } catch (AccessDeniedException) {
        }

        $first = $this->h->queries->listForSubject($this->subject, self::actor('alice'))->items[0]->poll;
        $this->h->operations->vote($first->id, [$first->options[0]->id], self::actor('alice'));
        try {
            $this->h->operations->purgeSubject($this->subject, self::actor('owner'));
            self::fail('purge is a host / console operation');
        } catch (AccessDeniedException) {
        }
        $result = $this->h->operations->purgeSubject($this->subject, ActorRef::system(Channel::Host));
        self::assertSame(3, $result->polls);
        self::assertSame(1, $result->ballots);
        self::assertSame([], $this->h->queries->listForSubject($this->subject, self::actor('owner'))->items);
        self::assertContains('subject.purge', $this->h->audit->actions());
    }

    public function testForgetVoterDeletesOpenAndTombstonesClosed(): void
    {
        $open   = $this->textPoll();
        $closed = $this->textPoll();
        $third  = $this->textPoll();
        foreach ([$open, $closed, $third] as $id) {
            $this->h->operations->vote($id, [$this->h->queries->show($id, self::actor('alice'))->poll->options[0]->id], self::actor('alice'));
        }
        $this->h->operations->vote($closed, [$this->h->queries->show($closed, self::actor('bob'))->poll->options[0]->id], self::actor('bob'));
        $this->h->operations->close($closed, self::actor('owner'));
        self::assertCount(2, $this->h->queries->ballotsOf(new VoterRef('alice'), ActorRef::system(Channel::Host), null, 2));

        try {
            $this->h->operations->forgetVoter(new VoterRef('alice'), self::actor('owner'));
            self::fail('web actor');
        } catch (AccessDeniedException) {
        }
        try {
            $this->h->queries->ballotsOf(new VoterRef('alice'), self::actor('owner'));
            self::fail('web actor');
        } catch (AccessDeniedException) {
        }

        $result = $this->h->operations->forgetVoter(new VoterRef('alice'), ActorRef::system(Channel::Console));
        self::assertSame(2, $result->deleted);
        self::assertSame(1, $result->tombstoned);
        self::assertSame([], $this->h->queries->ballotsOf(new VoterRef('alice'), ActorRef::system(Channel::Host)));
        $tally = $this->h->queries->results($closed, self::actor('owner'))->tally;
        self::assertSame(2, $tally->ballots, 'closed polls keep their counts');
        $option = $this->h->queries->show($closed, self::actor('owner'))->poll->options[0]->id;
        $voters = $this->h->queries->votersFor($closed, $option, self::actor('owner'))->voters;
        self::assertSame(['bob'], [$voters[0]->id], 'tombstones are never listed');
        foreach ($voters as $voter) {
            self::assertFalse(str_starts_with($voter->id, VoterRef::TOMBSTONE_PREFIX));
        }
    }

    public function testCloseDue(): void
    {
        $due   = $this->textPoll(closesAt: new DateTimeImmutable('2026-12-13 12:00 UTC'));
        $later = $this->textPoll(closesAt: new DateTimeImmutable('2026-12-20 12:00 UTC'));
        $this->textPoll(closesAt: new DateTimeImmutable('2026-12-13 11:00 UTC'));
        $this->textPoll(closesAt: new DateTimeImmutable('2026-12-13 11:30 UTC'));
        $this->h->clock->modify('+3 hours');

        try {
            $this->h->operations->closeDue(self::actor('owner'));
            self::fail('web actor');
        } catch (AccessDeniedException) {
        }
        self::assertSame(3, $this->h->operations->closeDue(ActorRef::system(Channel::Console)));
        self::assertSame(0, $this->h->operations->closeDue(ActorRef::system(Channel::Console)));
        $poll = $this->h->queries->show($due, self::actor('owner'))->poll;
        self::assertSame(PollStatus::Closed, $poll->status);
        self::assertSame('2026-12-13 12:00', $poll->closedAt?->format('Y-m-d H:i'));
        self::assertSame(PollStatus::Open, $this->h->queries->show($later, self::actor('owner'))->poll->status);
        $closed = 0;
        foreach ($this->h->events->events as $event) {
            $closed += $event instanceof PollClosedEvent ? 1 : 0;
        }
        self::assertSame(3, $closed);
    }

    public function testTallyCache(): void
    {
        $pool    = new ArrayAdapter();
        $h       = new Harness($this->connection, cache: new Psr6TallyCache($pool, 30));
        $id      = $h->operations->create(new CreatePoll($this->subject, 'Q?', [OptionInput::text('A'), OptionInput::text('B')], resultsVisibility: ResultsVisibility::Always, closesAt: new DateTimeImmutable('2026-12-14 10:00 UTC')), self::actor('owner'));
        $options = $h->queries->show($id, self::actor('alice'))->poll->options;
        $h->operations->vote($id, [$options[0]->id], self::actor('alice'));
        self::assertSame(1, $h->queries->results($id, self::actor('alice'))->tally->ballots);
        // Written behind the bundle's back: the cached tally is served until the next change evicts it.
        $this->connection->executeStatement('DELETE FROM nowo_poll_choice');
        $this->connection->executeStatement('DELETE FROM nowo_poll_ballot');
        self::assertSame(1, $h->queries->results($id, self::actor('alice'))->tally->ballots);
        $h->clock->modify('+2 days');
        self::assertTrue($h->queries->results($id, self::actor('alice'))->tally->final, 'final follows the clock');
        $h->operations->close($id, self::actor('owner'));
        self::assertSame(0, $h->queries->results($id, self::actor('alice'))->tally->ballots);
    }

    public function testResetBallots(): void
    {
        $id      = $this->textPoll();
        $options = $this->h->queries->show($id, self::actor('alice'))->poll->options;
        $this->h->operations->vote($id, [$options[0]->id], self::actor('alice'));
        $this->h->operations->vote($id, [$options[1]->id], self::actor('bob'));
        try {
            $this->h->operations->resetBallots($id, self::actor('owner'), 9);
            self::fail('stale');
        } catch (StaleVersionException) {
        }
        self::assertSame(2, $this->h->operations->resetBallots($id, self::actor('owner')));
        self::assertSame(0, $this->h->store->countBallots($id));
        self::assertSame(2, $this->h->queries->show($id, self::actor('owner'))->poll->version);
        try {
            $this->h->operations->resetBallots($id, self::actor('alice'));
            self::fail('alice is no manager');
        } catch (AccessDeniedException) {
        }
        $this->expectException(PollNotFoundException::class);
        $this->h->operations->resetBallots(new PollId('00000000-0000-7000-8000-000000000001'), self::actor('owner'));
    }

    public function testWithdrawForUnknownPoll(): void
    {
        $this->expectException(PollNotFoundException::class);
        $this->h->operations->withdrawFor(new PollId('00000000-0000-7000-8000-000000000001'), new VoterRef('alice'), ActorRef::system(Channel::Host));
    }

    public function testTrustedChannelMayWithdrawForWithoutManager(): void
    {
        $id = $this->textPoll();
        $this->h->operations->vote($id, [$this->h->queries->show($id, self::actor('alice'))->poll->options[0]->id], self::actor('alice'));
        self::assertTrue($this->h->operations->withdrawFor($id, new VoterRef('alice'), ActorRef::system(Channel::Host)));
        $this->h->gate->trustedAllowed = false;
        $this->expectException(AccessDeniedException::class);
        $this->h->operations->withdrawFor($id, new VoterRef('bob'), ActorRef::system(Channel::Host));
    }

    public function testSweepsSkipWhatAListenerDenies(): void
    {
        $other  = new SubjectRef('app.plan', 'plan-2');
        $kept   = $this->textPoll(closesAt: new DateTimeImmutable('2026-12-13 11:00 UTC'));
        $denied = $this->textPoll(subject: $other, closesAt: new DateTimeImmutable('2026-12-13 11:00 UTC'));
        foreach ([$kept, $denied] as $id) {
            $this->h->operations->vote($id, [$this->h->queries->show($id, self::actor('alice'))->poll->options[0]->id], self::actor('alice'));
        }
        $this->h->gate->deniedSubjects = [$other->key()];
        $result                        = $this->h->operations->forgetVoter(new VoterRef('alice'), ActorRef::system(Channel::Console));
        self::assertSame([1, 0, 1], [$result->deleted, $result->tombstoned, $result->skipped]);
        self::assertSame(1, $this->h->store->countBallots($denied));

        $this->h->clock->modify('+2 hours');
        self::assertSame(1, $this->h->operations->closeDue(ActorRef::system(Channel::Console)));
        self::assertSame(PollStatus::Open, $this->h->queries->show($denied, self::actor('owner'))->poll->status);
        self::assertSame(PollStatus::Closed, $this->h->queries->show($kept, self::actor('owner'))->poll->status);
    }

    public function testForgetVoterInManyChunks(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $id = $this->textPoll();
            $this->h->operations->vote($id, [$this->h->queries->show($id, self::actor('alice'))->poll->options[0]->id], self::actor('alice'));
        }
        $result = $this->h->operations->forgetVoter(new VoterRef('alice'), ActorRef::system(Channel::Console));
        self::assertSame(5, $result->deleted);
        self::assertSame(['voter.forget'], array_values(array_filter($this->h->audit->actions(), static fn (string $a): bool => $a === 'voter.forget')));
    }

    private function expectNotOpen(callable $call): void
    {
        try {
            $call();
            self::fail('PollNotOpenException expected');
        } catch (PollNotOpenException $e) {
            self::assertSame('POLL_002', $e->errorCode());
        }
    }
}
