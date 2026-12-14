<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Integration\Database;

use Nowo\PollKitBundle\Domain\Model\ChoiceRule;
use Nowo\PollKitBundle\Domain\Model\VoterRef;

/**
 * The main flows on a real database (first consumer app scenario): create, vote, change, withdraw, close, reopen, results.
 */
final class OperationsTest extends DatabaseTestCase
{
    public function testTwoVotersVoteOneChangesEachKeepsOneBallot(): void
    {
        $id      = $this->textPoll();
        $details = $this->h->queries->show($id, self::actor('alice'));
        $pizza   = $details->poll->options[0]->id;
        $sushi   = $details->poll->options[1]->id;

        self::assertTrue($this->h->operations->vote($id, [$pizza], self::actor('alice'))->changed);
        self::assertTrue($this->h->operations->vote($id, [$pizza->value], self::actor('bob'))->changed);
        self::assertFalse($this->h->operations->vote($id, [$pizza], self::actor('bob'))->changed);
        self::assertTrue($this->h->operations->vote($id, [$sushi], self::actor('bob'))->changed);

        $results = $this->h->queries->results($id, self::actor('alice'));
        self::assertSame(2, $results->tally->ballots);
        self::assertSame(1, $results->tally->votes($pizza));
        self::assertSame(1, $results->tally->votes($sushi));
        self::assertSame(2, $this->h->store->countBallots($id));

        self::assertTrue($this->h->operations->withdraw($id, self::actor('bob')));
        self::assertNull($this->h->queries->myBallot($id, self::actor('bob')));
        $this->h->operations->close($id, self::actor('owner'));
        $this->h->operations->reopen($id, self::actor('owner'));
        self::assertTrue($this->h->operations->withdrawFor($id, new VoterRef('alice'), self::actor('owner')));
        self::assertSame(0, $this->h->store->countBallots($id));
        self::assertSame(['poll.create', 'poll.close', 'poll.reopen', 'ballot.withdraw_for'], $this->h->audit->actions());
    }

    public function testMultipleChoice(): void
    {
        $id      = $this->textPoll(['A', 'B', 'C'], ChoiceRule::multiple(1, 2));
        $options = $this->h->queries->show($id, self::actor('alice'))->poll->options;
        $receipt = $this->h->operations->vote($id, [$options[0]->id, $options[2]->id], self::actor('alice'));
        self::assertCount(2, $receipt->ballot->choices);
        $mine = $this->h->queries->myBallot($id, self::actor('alice'));
        self::assertNotNull($mine);
        self::assertCount(2, $mine->choices);
    }
}
