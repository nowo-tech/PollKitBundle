<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Unit\Domain\Model;

use Nowo\PollKitBundle\Domain\Model\Ballot;
use Nowo\PollKitBundle\Domain\Model\BallotId;
use Nowo\PollKitBundle\Domain\Model\OptionId;
use Nowo\PollKitBundle\Domain\Model\Tally;
use Nowo\PollKitBundle\Domain\Model\VoterRef;
use Nowo\PollKitBundle\Tests\Unit\Domain\DomainFactory;
use PHPUnit\Framework\TestCase;

final class BallotTallyTest extends TestCase
{
    /**
     * @param list<OptionId> $choices
     */
    private function ballot(array $choices): Ballot
    {
        return new Ballot(
            new BallotId(DomainFactory::uuid(900)),
            DomainFactory::pollId(),
            new VoterRef('alice'),
            $choices,
            1,
            DomainFactory::time(),
            DomainFactory::time(),
        );
    }

    public function testHasChoicesIgnoresOrder(): void
    {
        $a      = DomainFactory::optionId(1);
        $b      = DomainFactory::optionId(2);
        $c      = DomainFactory::optionId(3);
        $ballot = $this->ballot([$b, $a]);

        self::assertTrue($ballot->hasChoices([$a, $b]));
        self::assertFalse($ballot->hasChoices([$a]));
        self::assertFalse($ballot->hasChoices([$a, $c]));
    }

    public function testHolds(): void
    {
        $ballot = $this->ballot([DomainFactory::optionId(1), DomainFactory::optionId(2)]);

        self::assertTrue($ballot->holds(DomainFactory::optionId(2)));
        self::assertFalse($ballot->holds(DomainFactory::optionId(3)));
    }

    public function testTallyLeadersTie(): void
    {
        $a     = DomainFactory::optionId(1);
        $b     = DomainFactory::optionId(2);
        $c     = DomainFactory::optionId(3);
        $tally = new Tally(DomainFactory::pollId(), 5, [$a->value => 3, $b->value => 3, $c->value => 1], false, DomainFactory::time());

        self::assertSame([$a->value, $b->value], $tally->leaders);
        self::assertTrue($tally->leads($a));
        self::assertTrue($tally->leads($b));
        self::assertFalse($tally->leads($c));
        self::assertSame(3, $tally->votes($a));
        self::assertSame(1, $tally->votes($c));
        self::assertSame(0, $tally->votes(DomainFactory::optionId(9)));
        self::assertSame(60.0, $tally->percent($a));
        self::assertSame(20.0, $tally->percent($c));
        self::assertFalse($tally->final);
    }

    public function testTallyZeroBallots(): void
    {
        $a     = DomainFactory::optionId(1);
        $tally = new Tally(DomainFactory::pollId(), 0, [$a->value => 0], true, DomainFactory::time());

        self::assertSame([], $tally->leaders);
        self::assertFalse($tally->leads($a));
        self::assertSame(0.0, $tally->percent($a));
        self::assertTrue($tally->final);
    }

    public function testTallyEmptyAndRounding(): void
    {
        $empty = new Tally(DomainFactory::pollId(), 0, [], false, DomainFactory::time());
        self::assertSame([], $empty->leaders);

        $a     = DomainFactory::optionId(1);
        $multi = new Tally(DomainFactory::pollId(), 3, [$a->value => 1], false, DomainFactory::time());
        self::assertSame(33.3, $multi->percent($a));
    }

    public function testTallyMultipleChoicePercentsMayExceedHundred(): void
    {
        $a     = DomainFactory::optionId(1);
        $b     = DomainFactory::optionId(2);
        $tally = new Tally(DomainFactory::pollId(), 2, [$a->value => 2, $b->value => 2], false, DomainFactory::time());

        self::assertSame(100.0, $tally->percent($a));
        self::assertSame(100.0, $tally->percent($b));
        self::assertCount(2, $tally->leaders);
    }
}
