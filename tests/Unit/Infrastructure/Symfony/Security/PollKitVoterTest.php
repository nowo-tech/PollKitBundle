<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Unit\Infrastructure\Symfony\Security;

use Nowo\PollKitBundle\Domain\Enum\PollAction;
use Nowo\PollKitBundle\Domain\Enum\PollStatus;
use Nowo\PollKitBundle\Domain\Enum\ResultsVisibility;
use Nowo\PollKitBundle\Domain\Enum\VoterVisibility;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\PollView;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Model\VoterRef;
use Nowo\PollKitBundle\Domain\Port\PollAccessCheckerInterface;
use Nowo\PollKitBundle\Infrastructure\Symfony\Security\PollKitGuard;
use Nowo\PollKitBundle\Infrastructure\Symfony\Security\PollKitVoter;
use Nowo\PollKitBundle\Infrastructure\Symfony\Security\PollPermissionSubject;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use stdClass;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class PollKitVoterTest extends TestCase
{
    private function voter(bool $can, bool $forActor, bool $allowUnauthenticated = false): PollKitVoter
    {
        $checker = $this->createStub(PollAccessCheckerInterface::class);
        $checker->method('can')->willReturn($can);
        $checker->method('canForActor')->willReturn($forActor);

        return new PollKitVoter(new PollKitGuard($checker, new EventDispatcher(), $allowUnauthenticated));
    }

    private static function subject(?PollView $poll = null): PollPermissionSubject
    {
        return new PollPermissionSubject(new SubjectRef('event', '1'), $poll);
    }

    public function testPermissionSubjectKeepsItsValues(): void
    {
        $poll    = new PollView(new PollId('00000000-0000-4000-8000-000000000001'), new SubjectRef('event', '1'), PollStatus::Open, new VoterRef('a'), ResultsVisibility::Always, VoterVisibility::Public, null, 1);
        $subject = self::subject($poll);

        self::assertSame($poll, $subject->poll);
        self::assertSame('event:1', $subject->subject->key());
        self::assertNull(self::subject()->poll);
    }

    public function testAbstainsOnForeignAttributesAndSubjects(): void
    {
        $voter = $this->voter(true, true);
        $token = new UsernamePasswordToken(new InMemoryUser('alice', null), 'main');

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, self::subject(), ['ROLE_X']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, self::subject(), ['POLL_NOPE']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, new stdClass(), ['POLL_VIEW']));
    }

    public function testGrantsAndDeniesForTheTokenUser(): void
    {
        $token = new UsernamePasswordToken(new InMemoryUser('alice', null), 'main');

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->voter(true, false)->vote($token, self::subject(), [PollAction::Vote->attribute()]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter(false, true)->vote($token, self::subject(), ['POLL_MANAGE']));
    }

    public function testAnonymousTokenIsTheSystemActor(): void
    {
        $voter = $this->voter(true, false, true);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote(new NullToken(), self::subject(), ['POLL_VIEW']));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote(new NullToken(), self::subject(), ['POLL_VOTE']));
    }

    public function testInvalidIdentifierIsDenied(): void
    {
        $token = new UsernamePasswordToken(new InMemoryUser("bad\nid", null), 'main');

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter(true, true)->vote($token, self::subject(), ['POLL_VIEW']));
    }

    public function testVoteOnAttributeRefusesWhatSupportsWouldReject(): void
    {
        $method = new ReflectionMethod(PollKitVoter::class, 'voteOnAttribute');
        $voter  = $this->voter(true, true);

        self::assertFalse($method->invoke($voter, 'ROLE_ADMIN', self::subject(), new NullToken()));
        self::assertFalse($method->invoke($voter, 'POLL_VIEW', new stdClass(), new NullToken()));
    }
}
