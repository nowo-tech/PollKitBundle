<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Unit\Domain\Enum;

use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Enum\ChoiceMode;
use Nowo\PollKitBundle\Domain\Enum\CloseReason;
use Nowo\PollKitBundle\Domain\Enum\OptionKind;
use Nowo\PollKitBundle\Domain\Enum\PollAction;
use Nowo\PollKitBundle\Domain\Enum\PollStatus;
use Nowo\PollKitBundle\Domain\Enum\ResultsVisibility;
use Nowo\PollKitBundle\Domain\Enum\VoterVisibility;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function sprintf;

final class EnumsTest extends TestCase
{
    public function testBackedValues(): void
    {
        self::assertSame(['single', 'multiple'], [ChoiceMode::Single->value, ChoiceMode::Multiple->value]);
        self::assertSame(['manual', 'due'], [CloseReason::Manual->value, CloseReason::Due->value]);
        self::assertSame(['text', 'date', 'datetime'], [OptionKind::Text->value, OptionKind::Date->value, OptionKind::DateTime->value]);
        self::assertSame(['draft', 'open', 'closed'], [PollStatus::Draft->value, PollStatus::Open->value, PollStatus::Closed->value]);
        self::assertSame(['public', 'hidden'], [VoterVisibility::Public->value, VoterVisibility::Hidden->value]);
    }

    /**
     * @return iterable<string, array{Channel, bool}>
     */
    public static function channels(): iterable
    {
        yield 'web' => [Channel::Web, false];
        yield 'api' => [Channel::Api, false];
        yield 'messenger' => [Channel::Messenger, false];
        yield 'console' => [Channel::Console, true];
        yield 'host' => [Channel::Host, true];
    }

    #[DataProvider('channels')]
    public function testChannelTrust(Channel $channel, bool $trusted): void
    {
        self::assertSame($trusted, $channel->isTrusted());
    }

    /**
     * @return iterable<string, array{PollAction, string}>
     */
    public static function actions(): iterable
    {
        yield 'create' => [PollAction::Create, 'POLL_CREATE'];
        yield 'view' => [PollAction::View, 'POLL_VIEW'];
        yield 'vote' => [PollAction::Vote, 'POLL_VOTE'];
        yield 'results' => [PollAction::ViewResults, 'POLL_VIEW_RESULTS'];
        yield 'voters' => [PollAction::ViewVoters, 'POLL_VIEW_VOTERS'];
        yield 'manage' => [PollAction::Manage, 'POLL_MANAGE'];
    }

    #[DataProvider('actions')]
    public function testActionAttributeRoundTrip(PollAction $action, string $attribute): void
    {
        self::assertSame($attribute, $action->attribute());
        self::assertSame($action, PollAction::fromAttribute($attribute));
    }

    #[DataProvider('badAttributes')]
    public function testFromAttributeRefuses(string $attribute): void
    {
        self::assertNull(PollAction::fromAttribute($attribute));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badAttributes(): iterable
    {
        yield 'no prefix' => ['VOTE'];
        yield 'lower prefix' => ['poll_VOTE'];
        yield 'unknown' => ['POLL_NOPE'];
        yield 'lower case action' => ['POLL_vote'];
        yield 'empty' => [''];
        yield 'only prefix' => ['POLL_'];
    }

    /**
     * @return iterable<string, array{ResultsVisibility, int}>
     */
    public static function openness(): iterable
    {
        yield 'managers' => [ResultsVisibility::ManagersOnly, 0];
        yield 'close' => [ResultsVisibility::AfterClose, 1];
        yield 'vote' => [ResultsVisibility::AfterVote, 2];
        yield 'always' => [ResultsVisibility::Always, 3];
    }

    #[DataProvider('openness')]
    public function testOpenness(ResultsVisibility $visibility, int $expected): void
    {
        self::assertSame($expected, $visibility->openness());
    }

    public function testAllowsMatrix(): void
    {
        foreach (ResultsVisibility::cases() as $visibility) {
            foreach ([false, true] as $hasBallot) {
                foreach ([false, true] as $closed) {
                    self::assertTrue($visibility->allows($hasBallot, $closed, true), $visibility->value . ' manager');
                    $expected = match ($visibility) {
                        ResultsVisibility::Always       => true,
                        ResultsVisibility::AfterVote    => $hasBallot || $closed,
                        ResultsVisibility::AfterClose   => $closed,
                        ResultsVisibility::ManagersOnly => false,
                    };
                    self::assertSame($expected, $visibility->allows($hasBallot, $closed, false), sprintf('%s ballot=%d closed=%d', $visibility->value, $hasBallot, $closed));
                }
            }
        }
    }
}
