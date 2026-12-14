<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Integration\Database;

use DateTimeImmutable;
use Nowo\PollKitBundle\Application\Command\CreatePoll;
use Nowo\PollKitBundle\Application\Command\EditPoll;
use Nowo\PollKitBundle\Application\PollKitSettings;
use Nowo\PollKitBundle\Application\Read\PollSummary;
use Nowo\PollKitBundle\Domain\Audit\PollAuditRecord;
use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Enum\OptionKind;
use Nowo\PollKitBundle\Domain\Enum\PollStatus;
use Nowo\PollKitBundle\Domain\Enum\ResultsVisibility;
use Nowo\PollKitBundle\Domain\Enum\VoterVisibility;
use Nowo\PollKitBundle\Domain\Exception\AccessDeniedException;
use Nowo\PollKitBundle\Domain\Exception\InvalidPollException;
use Nowo\PollKitBundle\Domain\Exception\PollNotFoundException;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\OptionInput;
use Nowo\PollKitBundle\Domain\Model\Poll;
use Nowo\PollKitBundle\Domain\Model\PollLimits;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Model\VoterRef;
use Nowo\PollKitBundle\Tests\Fixtures\Application\Harness;

use function array_map;
use function count;

/**
 * Owner decisions of 2026-12-14 and the QPA audit fixes on a real database: drafts for managers only, the ballot
 * audit actor of hidden-voters polls, `withdrawFor()` on hidden polls (QPA-6), close-date edits of closed polls and
 * draft copies (QPA-9), DST folds and whole minutes (QPA-10), creator erasure and export (QPA-4).
 */
final class AuditDecisionsTest extends DatabaseTestCase
{
    public function testDraftsAreForManagersOnly(): void
    {
        $open = $this->textPoll();
        foreach ([1, 2, 3] as $unused) {
            $this->textPoll(draft: true);
        }
        $draft = $this->textPoll(draft: true);

        $alice = self::actor('alice');
        $page  = $this->h->queries->listForSubject($this->subject, $alice, null, 1);
        self::assertSame([$open->value], array_map(static fn (PollSummary $item): string => $item->poll->id->value, $page->items), 'the scan goes on past hidden drafts');
        self::assertNull($page->next);
        self::assertCount(5, $this->h->queries->listForSubject($this->subject, self::actor('owner'), null, 10)->items);
        self::assertSame(PollStatus::Draft, $this->h->queries->show($draft, self::actor('owner'))->view->status);
        foreach ([
            fn (): mixed => $this->h->queries->show($draft, $alice),
            fn (): mixed => $this->h->queries->myBallot($draft, $alice),
            fn (): mixed => $this->h->queries->results($draft, $alice),
        ] as $read) {
            try {
                $read();
                self::fail('A member read a draft.');
            } catch (PollNotFoundException) {
            }
        }
    }

    public function testTheBallotAuditOfAHiddenPollNamesNoVoter(): void
    {
        $h      = new Harness($this->connection, settings: new PollKitSettings(new PollLimits(), auditBallots: true, chunk: 2));
        $public = $h->operations->create(new CreatePoll($this->subject, 'Q?', [OptionInput::text('A'), OptionInput::text('B')]), self::actor('owner'));
        $hidden = $h->operations->create(new CreatePoll($this->subject, 'Q?', [OptionInput::text('A'), OptionInput::text('B')], voterVisibility: VoterVisibility::Hidden), self::actor('owner'));
        foreach ([$public, $hidden] as $id) {
            $option = $h->queries->show($id, self::actor('alice'))->poll->options[0]->id;
            $h->operations->vote($id, [$option], self::actor('alice'));
            $h->operations->withdraw($id, self::actor('alice'));
        }

        $ballots = array_values(array_filter($h->audit->records, static fn (PollAuditRecord $r): bool => str_starts_with($r->action, 'ballot.')));
        self::assertSame(['alice', 'alice', null, null], array_map(static fn (PollAuditRecord $r): ?string => $r->actor->id, $ballots));
        self::assertSame(Channel::Web, $ballots[2]->actor->channel);
    }

    public function testOnlyATrustedChannelRemovesABallotFromAHiddenPoll(): void
    {
        $hidden = $this->textPoll(voters: VoterVisibility::Hidden);
        $public = $this->textPoll();
        foreach ([$hidden, $public] as $id) {
            $this->h->operations->vote($id, [$this->h->queries->show($id, self::actor('alice'))->poll->options[0]->id], self::actor('alice'));
        }

        try {
            $this->h->operations->withdrawFor($hidden, new VoterRef('alice'), self::actor('owner'));
            self::fail('A web manager probed a hidden poll.');
        } catch (AccessDeniedException) {
        }
        self::assertTrue($this->h->operations->withdrawFor($public, new VoterRef('alice'), self::actor('owner')));
        self::assertTrue($this->h->operations->withdrawFor($hidden, new VoterRef('alice'), ActorRef::system(Channel::Host)));
    }

    public function testAClosedPollChangesItsCloseDateThroughReopenOnly(): void
    {
        $due = $this->textPoll(closesAt: new DateTimeImmutable('2026-12-13 11:00:00'));
        $this->h->clock->modify('+2 hours');
        $poll = $this->h->queries->show($due, self::actor('owner'))->poll;
        $edit = static fn (?DateTimeImmutable $closesAt): EditPoll => new EditPoll($due, 'Q?', '', $closesAt, ResultsVisibility::Always, VoterVisibility::Public);

        try {
            $this->h->operations->edit($edit(new DateTimeImmutable('2026-12-20 10:00:00')), self::actor('owner'));
            self::fail('A closed poll moved its close date without reopen.');
        } catch (InvalidPollException $e) {
            self::assertSame(['closes_at' => 'poll_kit.validation.closed_use_reopen'], $e->errors);
        }
        try {
            $this->h->operations->edit($edit(null), self::actor('owner'));
            self::fail('A closed poll dropped its close date without reopen.');
        } catch (InvalidPollException $e) {
            self::assertSame(['closes_at' => 'poll_kit.validation.closed_use_reopen'], $e->errors);
        }
        self::assertSame(2, $this->h->operations->edit($edit($poll->closesAt), self::actor('owner'))->version, 'the same close date is fine');
        $this->h->operations->reopen($due, self::actor('owner'), new DateTimeImmutable('2026-12-20 10:00:00'));
        self::assertContains('PollReopenedEvent', $this->h->events->names());
    }

    public function testCopiesKeepDraftsAndForgottenCreators(): void
    {
        $draft = $this->textPoll(draft: true);
        $this->textPoll();
        $this->h->operations->forgetVoter(new VoterRef('owner'), ActorRef::system());
        $to     = new SubjectRef('app.plan', 'plan-2');
        $copies = $this->h->operations->copySubject($this->subject, $to, ActorRef::system(Channel::Host));

        $statuses = [];
        foreach ($copies as $id) {
            $copy = $this->h->store->find($id);
            self::assertNotNull($copy);
            self::assertNull($copy->createdBy, 'a forgotten creator stays forgotten');
            $statuses[] = $copy->status;
        }
        self::assertSame([PollStatus::Draft, PollStatus::Open], $statuses);
        self::assertNotNull($this->h->store->find($draft));
    }

    public function testErasureForgetsTheCreatorAndTheExportListsCreatedPolls(): void
    {
        $mine  = $this->textPoll();
        $other = $this->textPoll(subject: new SubjectRef('app.plan', 'kept'));
        $host  = ActorRef::system(Channel::Host);
        self::assertSame([$mine->value, $other->value], array_map(static fn (Poll $p): string => $p->id->value, $this->h->queries->pollsCreatedBy(new VoterRef('owner'), $host)));
        try {
            $this->h->queries->pollsCreatedBy(new VoterRef('owner'), self::actor('owner'));
            self::fail('A web actor exported creators.');
        } catch (AccessDeniedException) {
        }

        $this->h->gate->deniedSubjects = ['app.plan:kept'];
        $result                        = $this->h->operations->forgetVoter(new VoterRef('owner'), $host);

        self::assertSame([1, 1], [$result->creatorForgotten, $result->skipped]);
        self::assertNull($this->h->store->find($mine)?->createdBy);
        self::assertSame('owner', $this->h->store->find($other)?->createdBy?->id);
        self::assertSame([$other->value], array_map(static fn (Poll $p): string => $p->id->value, $this->h->queries->pollsCreatedBy(new VoterRef('owner'), $host)));
        self::assertSame(['deleted' => 0, 'tombstoned' => 0, 'skipped' => 1, 'creator' => 1], $this->h->audit->records[count($this->h->audit->records) - 1]->context);
    }

    public function testDstFoldsAndSecondsAreRefused(): void
    {
        $create = fn (OptionInput ...$options): mixed => $this->h->operations->create(new CreatePoll($this->subject, 'When?', array_values($options), OptionKind::DateTime, timezone: 'Europe/Madrid'), self::actor('owner'));
        foreach ([
            [OptionInput::dateTime('2026-10-25 02:30'), OptionInput::dateTime('2026-10-26 10:00')],
            [OptionInput::dateTime(new DateTimeImmutable('2026-12-20 10:00:30 UTC')), OptionInput::dateTime('2026-12-21 10:00')],
        ] as $options) {
            try {
                $create(...$options);
                self::fail('An ambiguous or sub-minute option was accepted.');
            } catch (InvalidPollException $e) {
                self::assertSame(['options[0]' => 'poll_kit.validation.option_datetime'], $e->errors);
            }
        }
        $create(OptionInput::dateTime('2026-10-25 03:30'), OptionInput::dateTime('2026-10-25 01:30'), OptionInput::dateTime(new DateTimeImmutable('2026-10-25 01:30 UTC')));
        self::assertSame(1, $this->h->store->countForSubject($this->subject));
    }
}
