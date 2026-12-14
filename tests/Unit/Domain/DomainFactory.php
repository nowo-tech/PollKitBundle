<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Nowo\PollKitBundle\Domain\Enum\OptionKind;
use Nowo\PollKitBundle\Domain\Enum\PollStatus;
use Nowo\PollKitBundle\Domain\Enum\ResultsVisibility;
use Nowo\PollKitBundle\Domain\Enum\VoterVisibility;
use Nowo\PollKitBundle\Domain\Model\ChoiceRule;
use Nowo\PollKitBundle\Domain\Model\OptionId;
use Nowo\PollKitBundle\Domain\Model\Poll;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\PollOption;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Model\VoterRef;

use function sprintf;

/**
 * Builders shared by the Domain unit tests.
 */
final class DomainFactory
{
    public static function uuid(int $n): string
    {
        return sprintf('00000000-0000-4000-8000-%012x', $n);
    }

    public static function pollId(int $n = 1): PollId
    {
        return new PollId(self::uuid($n));
    }

    public static function optionId(int $n = 1): OptionId
    {
        return new OptionId(self::uuid(0x100 + $n));
    }

    public static function time(string $when = '2026-06-01 12:00:00'): DateTimeImmutable
    {
        return new DateTimeImmutable($when, new DateTimeZone('UTC'));
    }

    /**
     * @return callable(): OptionId
     */
    public static function ids(int $start = 1000): callable
    {
        $n = $start;

        return static function () use (&$n): OptionId {
            return new OptionId(self::uuid(0x100 + $n++));
        };
    }

    /**
     * @param list<PollOption>|null $options
     */
    public static function poll(
        PollStatus $status = PollStatus::Open,
        ?DateTimeImmutable $opensAt = null,
        ?DateTimeImmutable $closesAt = null,
        ?array $options = null,
        OptionKind $kind = OptionKind::Text,
        ?string $timezone = null,
        ?ChoiceRule $choice = null,
    ): Poll {
        $options ??= [
            new PollOption(self::optionId(1), 0, OptionKind::Text, label: 'A'),
            new PollOption(self::optionId(2), 1, OptionKind::Text, label: 'B'),
            new PollOption(self::optionId(3), 2, OptionKind::Text, label: 'C'),
        ];

        return new Poll(
            self::pollId(),
            new SubjectRef('event', '42'),
            'Question?',
            'Desc',
            $status,
            $choice ?? ChoiceRule::single(),
            $kind,
            $timezone,
            ResultsVisibility::AfterVote,
            VoterVisibility::Hidden,
            $opensAt,
            $closesAt,
            null,
            new VoterRef('alice'),
            self::time('2026-05-01 10:00:00'),
            self::time('2026-05-02 10:00:00'),
            3,
            $options,
        );
    }
}
