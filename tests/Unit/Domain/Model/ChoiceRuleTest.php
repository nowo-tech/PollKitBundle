<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Unit\Domain\Model;

use Nowo\PollKitBundle\Domain\Enum\ChoiceMode;
use Nowo\PollKitBundle\Domain\Exception\InvalidPollException;
use Nowo\PollKitBundle\Domain\Model\ChoiceRule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ChoiceRuleTest extends TestCase
{
    public function testSingle(): void
    {
        $rule = ChoiceRule::single();

        self::assertSame(ChoiceMode::Single, $rule->mode);
        self::assertFalse($rule->accepts(0));
        self::assertTrue($rule->accepts(1));
        self::assertFalse($rule->accepts(2));
    }

    public function testMultiple(): void
    {
        $rule = ChoiceRule::multiple(2, 3);

        self::assertFalse($rule->accepts(1));
        self::assertTrue($rule->accepts(2));
        self::assertTrue($rule->accepts(3));
        self::assertFalse($rule->accepts(4));
        self::assertTrue(ChoiceRule::multiple(1, 1)->accepts(1));
    }

    public function testEquals(): void
    {
        self::assertTrue(ChoiceRule::single()->equals(ChoiceRule::single()));
        self::assertTrue(ChoiceRule::multiple(1, 2)->equals(ChoiceRule::multiple(1, 2)));
        self::assertFalse(ChoiceRule::multiple(1, 2)->equals(ChoiceRule::multiple(1, 3)));
        self::assertFalse(ChoiceRule::multiple(1, 2)->equals(ChoiceRule::multiple(2, 2)));
        self::assertFalse(ChoiceRule::multiple(1, 1)->equals(ChoiceRule::single()));
    }

    /**
     * @return iterable<string, array{ChoiceMode, int, int, string}>
     */
    public static function invalid(): iterable
    {
        yield 'single min 2' => [ChoiceMode::Single, 2, 1, 'poll_kit.validation.choice_single'];
        yield 'single max 2' => [ChoiceMode::Single, 1, 2, 'poll_kit.validation.choice_single'];
        yield 'min zero' => [ChoiceMode::Multiple, 0, 2, 'poll_kit.validation.choice_range'];
        yield 'max below min' => [ChoiceMode::Multiple, 3, 2, 'poll_kit.validation.choice_range'];
        yield 'negative' => [ChoiceMode::Multiple, -1, 2, 'poll_kit.validation.choice_range'];
    }

    #[DataProvider('invalid')]
    public function testInvalid(ChoiceMode $mode, int $min, int $max, string $key): void
    {
        try {
            new ChoiceRule($mode, $min, $max);
            self::fail('Expected exception');
        } catch (InvalidPollException $e) {
            self::assertSame(['choice' => $key], $e->errors);
        }
    }
}
