<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Application;

use DateTimeImmutable;
use Nowo\PollKitBundle\Application\Read\PollDetails;
use Nowo\PollKitBundle\Application\Read\PollPage;
use Nowo\PollKitBundle\Application\Read\PollResults;
use Nowo\PollKitBundle\Application\Read\PollSummary;
use Nowo\PollKitBundle\Application\Read\VoterPage;
use Nowo\PollKitBundle\Domain\Enum\PollAction;
use Nowo\PollKitBundle\Domain\Enum\PollStatus;
use Nowo\PollKitBundle\Domain\Enum\VoterVisibility;
use Nowo\PollKitBundle\Domain\Exception\AccessDeniedException;
use Nowo\PollKitBundle\Domain\Exception\InvalidValueException;
use Nowo\PollKitBundle\Domain\Exception\PollNotFoundException;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\Ballot;
use Nowo\PollKitBundle\Domain\Model\BallotId;
use Nowo\PollKitBundle\Domain\Model\OptionId;
use Nowo\PollKitBundle\Domain\Model\Poll;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\PollOption;
use Nowo\PollKitBundle\Domain\Model\PollView;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Model\Tally;
use Nowo\PollKitBundle\Domain\Model\VoterRef;
use Nowo\PollKitBundle\Domain\Port\PollStoreInterface;
use Nowo\PollKitBundle\Domain\Port\PollVoterDirectoryInterface;
use Nowo\PollKitBundle\Domain\Port\TallyCacheInterface;
use Psr\Clock\ClockInterface;

use function array_slice;
use function count;
use function max;
use function min;

/**
 * The read side (contract section 8): a subject's polls, one poll with the viewer's ballot and the results the policy
 * lets this viewer see, the results alone, the voters of an option, a voter's ballots (GDPR access). Access is
 * re-checked on every call and the results policy is applied here, never in a template only (contract section 13).
 */
final readonly class PollQueries
{
    /** Largest page of a list. */
    private const MAX_PAGE = 100;

    /**
     * Builds the queries.
     */
    public function __construct(
        private PollStoreInterface $store,
        private PollAccess $access,
        private PollVoterDirectoryInterface $directory,
        private PollKitSettings $settings,
        private ClockInterface $clock,
        private ?TallyCacheInterface $cache = null,
    ) {
    }

    /**
     * One poll for the viewer (`View`; unknown or invisible ⇒ not found): own ballot, results per policy, flags.
     *
     * @throws PollNotFoundException
     */
    public function show(PollId $id, ActorRef $actor): PollDetails
    {
        $poll    = $this->store->find($id) ?? throw new PollNotFoundException();
        $now     = $this->now();
        $view    = $poll->view($now);
        $subject = $this->access->subject($actor, $poll->subject, $view);
        $this->refuseHiddenDraft($poll, $view, $actor);
        $voter    = $actor->voter();
        $mine     = $voter instanceof VoterRef ? $this->store->findBallot($poll->id, $voter) : null;
        $manager  = $this->access->allows($actor, PollAction::Manage, $poll->subject, $view);
        $accepts  = $poll->acceptsBallots($now);
        $results  = $this->resultsVisible($poll, $actor, $mine instanceof Ballot, $manager, $now) ? new PollResults($poll, $this->tally($poll, $now)) : null;
        $canVote  = $voter instanceof VoterRef && $accepts && $this->access->allows($actor, PollAction::Vote, $poll->subject, $view);
        $canNames = $results instanceof PollResults && $this->votersVisible($poll, $actor, $view);

        return new PollDetails(
            $poll,
            $view,
            $subject,
            $mine,
            $results,
            $accepts,
            $canVote,
            $manager,
            $canNames,
            $manager && $this->store->countBallots($poll->id) > 0,
        );
    }

    /**
     * The polls of a subject, newest first (`View` on the subject; keyset pages of `$limit`, default 20).
     *
     * @throws PollNotFoundException
     */
    public function listForSubject(SubjectRef $subject, ActorRef $actor, ?string $cursor = null, ?int $limit = null): PollPage
    {
        $resolved = $this->access->subject($actor, $subject);
        $limit    = max(1, min(self::MAX_PAGE, $limit ?? $this->settings->pageSize));
        try {
            $before = $cursor !== null && $cursor !== '' ? new PollId($cursor) : null;
        } catch (InvalidValueException) {
            $before = null;
        }
        $now   = $this->now();
        $voter = $actor->voter();
        // Drafts are listed for managers only (owner decision 2026-12-14): the scan goes on past hidden drafts.
        $shown = [];
        do {
            $polls = $this->store->listForSubject($subject, $before, $limit + 1);
            foreach ($polls as $poll) {
                $before = $poll->id;
                if (!$this->hiddenDraft($poll, $poll->view($now), $actor)) {
                    $shown[] = $poll;
                }
            }
        } while (count($polls) === $limit + 1 && count($shown) <= $limit);
        $more  = count($shown) > $limit;
        $items = [];
        foreach (array_slice($shown, 0, $limit) as $poll) {
            $items[] = new PollSummary($poll, $poll->effectiveStatus($now), $voter instanceof VoterRef && $this->store->findBallot($poll->id, $voter) instanceof Ballot);
        }
        $next = $more && $items !== [] ? $items[count($items) - 1]->poll->id->value : null;

        return new PollPage($resolved, $items, $next, $voter instanceof VoterRef && $this->access->allows($actor, PollAction::Create, $subject));
    }

    /**
     * The actor's own ballot in the poll (`View`), or null.
     *
     * @throws PollNotFoundException
     */
    public function myBallot(PollId $id, ActorRef $actor): ?Ballot
    {
        $poll  = $this->visible($id, $actor);
        $voter = $actor->voter();

        return $voter instanceof VoterRef ? $this->store->findBallot($poll->id, $voter) : null;
    }

    /**
     * The results, when the checker grants `ViewResults` and the policy allows them for this viewer (managers always).
     *
     * @throws PollNotFoundException
     * @throws AccessDeniedException
     */
    public function results(PollId $id, ActorRef $actor): PollResults
    {
        $poll    = $this->visible($id, $actor);
        $now     = $this->now();
        $voter   = $actor->voter();
        $mine    = $voter instanceof VoterRef && $this->store->findBallot($poll->id, $voter) instanceof Ballot;
        $manager = $this->access->allows($actor, PollAction::Manage, $poll->subject, $poll->view($now));
        if (!$this->resultsVisible($poll, $actor, $mine, $manager, $now)) {
            throw new AccessDeniedException();
        }

        return new PollResults($poll, $this->tally($poll, $now));
    }

    /**
     * The voters of one option with their display names (`voters: public`, results visible, `ViewVoters`); keyset
     * pages by voter id. Hidden polls never list voters, not even to managers (Q-PK-4).
     *
     * @throws PollNotFoundException
     * @throws AccessDeniedException
     */
    public function votersFor(PollId $id, OptionId|string $option, ActorRef $actor, ?string $after = null, ?int $limit = null): VoterPage
    {
        $poll = $this->visible($id, $actor);
        try {
            $optionId = $option instanceof OptionId ? $option : new OptionId($option);
        } catch (InvalidValueException) {
            throw new PollNotFoundException();
        }
        if (!$poll->option($optionId) instanceof PollOption) {
            throw new PollNotFoundException();
        }
        $now     = $this->now();
        $view    = $poll->view($now);
        $voter   = $actor->voter();
        $mine    = $voter instanceof VoterRef && $this->store->findBallot($poll->id, $voter) instanceof Ballot;
        $manager = $this->access->allows($actor, PollAction::Manage, $poll->subject, $view);
        if (!$this->resultsVisible($poll, $actor, $mine, $manager, $now) || !$this->votersVisible($poll, $actor, $view)) {
            throw new AccessDeniedException();
        }
        $limit  = max(1, min(self::MAX_PAGE, $limit ?? $this->settings->pageSize));
        $voters = $this->store->voters($poll->id, $optionId, $after, $limit + 1);
        $more   = count($voters) > $limit;
        $voters = $more ? array_slice($voters, 0, $limit) : $voters;
        $names  = $voters === [] ? [] : $this->directory->describe($voters, $actor);

        return new VoterPage($voters, $names, $more ? $voters[count($voters) - 1]->id : null);
    }

    /**
     * A voter's ballots with their polls, for a GDPR access request (host channel only; the host builds the file).
     *
     * @throws AccessDeniedException
     *
     * @return list<array{ballot: Ballot, poll: Poll}>
     */
    public function ballotsOf(VoterRef $voter, ActorRef $actor, ?BallotId $after = null, ?int $limit = null): array
    {
        if (!$actor->channel->isTrusted()) {
            throw new AccessDeniedException();
        }

        return $this->store->ballotsOf($voter, max(1, min(1000, $limit ?? $this->settings->chunk)), $after);
    }

    /**
     * The polls a voter created, for a GDPR access request (host channel only; keyset by poll id).
     *
     * @throws AccessDeniedException
     *
     * @return list<Poll>
     */
    public function pollsCreatedBy(VoterRef $voter, ActorRef $actor, ?PollId $after = null, ?int $limit = null): array
    {
        if (!$actor->channel->isTrusted()) {
            throw new AccessDeniedException();
        }

        return $this->store->pollsCreatedBy($voter, max(1, min(1000, $limit ?? $this->settings->chunk)), $after);
    }

    /**
     * The poll when the actor may see it.
     *
     * @throws PollNotFoundException
     */
    private function visible(PollId $id, ActorRef $actor): Poll
    {
        $poll = $this->store->find($id) ?? throw new PollNotFoundException();
        $view = $poll->view($this->now());
        $this->access->subject($actor, $poll->subject, $view);
        $this->refuseHiddenDraft($poll, $view, $actor);

        return $poll;
    }

    /**
     * Whether the poll is a draft the actor may not manage (owner decision 2026-12-14: drafts are for managers only).
     */
    private function hiddenDraft(Poll $poll, PollView $view, ActorRef $actor): bool
    {
        return $view->status === PollStatus::Draft && !$this->access->allows($actor, PollAction::Manage, $poll->subject, $view);
    }

    /**
     * A draft the actor may not manage reads as unknown.
     *
     * @throws PollNotFoundException
     */
    private function refuseHiddenDraft(Poll $poll, PollView $view, ActorRef $actor): void
    {
        if ($this->hiddenDraft($poll, $view, $actor)) {
            throw new PollNotFoundException();
        }
    }

    /**
     * The results policy (contract section 8): managers always; else the checker's `ViewResults` and the poll's
     * results visibility for this viewer.
     */
    private function resultsVisible(Poll $poll, ActorRef $actor, bool $hasBallot, bool $manager, DateTimeImmutable $now): bool
    {
        if ($manager) {
            return true;
        }

        return $poll->resultsVisibility->allows($hasBallot, $poll->isClosed($now), false)
            && $this->access->allows($actor, PollAction::ViewResults, $poll->subject, $poll->view($now));
    }

    /**
     * Voter names: public polls with `ViewVoters` granted.
     */
    private function votersVisible(Poll $poll, ActorRef $actor, PollView $view): bool
    {
        return $poll->voterVisibility === VoterVisibility::Public && $this->access->allows($actor, PollAction::ViewVoters, $poll->subject, $view);
    }

    /**
     * The tally from the optional cache, else one statement on the store (every option present, in poll order).
     */
    private function tally(Poll $poll, DateTimeImmutable $now): Tally
    {
        $cached = $this->cache?->get($poll->id, $poll->version);
        if ($cached instanceof Tally) {
            // The cache key is the poll version; "final" follows the clock (a close date passing bumps no version).
            return new Tally($cached->pollId, $cached->ballots, $cached->perOption, $poll->isClosed($now), $cached->asOf);
        }
        $counts    = $this->store->tally($poll->id);
        $perOption = [];
        foreach ($poll->options as $option) {
            $perOption[$option->id->value] = $counts['votes'][$option->id->value] ?? 0;
        }
        $tally = new Tally($poll->id, $counts['ballots'], $perOption, $poll->isClosed($now), $now);
        $this->cache?->put($tally, $poll->version);

        return $tally;
    }

    /**
     * Now from the injected clock.
     */
    private function now(): DateTimeImmutable
    {
        return $this->clock->now();
    }
}
