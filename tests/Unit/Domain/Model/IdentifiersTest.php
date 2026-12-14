<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Unit\Domain\Model;

use Nowo\PollKitBundle\Domain\Exception\InvalidValueException;
use Nowo\PollKitBundle\Domain\Model\BallotId;
use Nowo\PollKitBundle\Domain\Model\ExactText;
use Nowo\PollKitBundle\Domain\Model\OptionId;
use Nowo\PollKitBundle\Domain\Model\PollId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function str_repeat;
use function strtoupper;

final class IdentifiersTest extends TestCase
{
    private const UUID = '123e4567-e89b-42d3-a456-426614174000';

    /**
     * @return iterable<string, array{class-string<BallotId|OptionId|PollId>, string}>
     */
    public static function kinds(): iterable
    {
        yield 'poll' => [PollId::class, 'poll id'];
        yield 'option' => [OptionId::class, 'option id'];
        yield 'ballot' => [BallotId::class, 'ballot id'];
    }

    /**
     * @param class-string<BallotId|OptionId|PollId> $class
     */
    #[DataProvider('kinds')]
    public function testCanonicalValue(string $class, string $what): void
    {
        $id = new $class(self::UUID);

        self::assertSame(self::UUID, $id->value);
        self::assertSame(self::UUID, (string) $id);
        self::assertTrue($id->equals(new $class(self::UUID)));
        self::assertFalse($id->equals(new $class('123e4567-e89b-42d3-a456-426614174001')));
    }

    /**
     * @param class-string<BallotId|OptionId|PollId> $class
     */
    #[DataProvider('kinds')]
    public function testRefusesNonCanonical(string $class, string $what): void
    {
        foreach ([strtoupper(self::UUID), self::UUID . ' ', ' ' . self::UUID, self::UUID . "\n", '', 'abc', str_repeat('g', 36), '123e4567e89b42d3a456426614174000'] as $bad) {
            try {
                new $class($bad);
                self::fail('Accepted ' . $bad);
            } catch (InvalidValueException $e) {
                self::assertSame($what, $e->what);
                self::assertSame('Invalid ' . $what . '.', $e->getMessage());
            }
        }
    }

    public function testExactTextReference(): void
    {
        self::assertSame('Bob', ExactText::reference('Bob', 'x'));
        self::assertNotSame(ExactText::reference('bob', 'x'), ExactText::reference('Bob', 'x'));
        self::assertNotSame(ExactText::reference('bob ', 'x'), ExactText::reference('bob', 'x'));
        self::assertSame(' bob ', ExactText::reference(' bob ', 'x'));
        self::assertSame("a\u{00A0}b", ExactText::reference("a\u{00A0}b", 'x'));
        self::assertSame("a\u{200B}b", ExactText::reference("a\u{200B}b", 'x'));
        self::assertSame(str_repeat('a', 191), ExactText::reference(str_repeat('a', 191), 'x'));
        self::assertSame('abc', ExactText::reference('abc', 'x', 3));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function badReferences(): iterable
    {
        yield 'empty' => ['', 191];
        yield 'too long' => [str_repeat('a', 192), 191];
        yield 'multibyte over bytes' => ['ééé', 5];
        yield 'invalid utf8' => ["\xC3\x28", 191];
        yield 'nul' => ["a\0b", 191];
        yield 'newline' => ["a\nb", 191];
        yield 'tab' => ["a\tb", 191];
        yield 'del' => ["a\x7Fb", 191];
    }

    #[DataProvider('badReferences')]
    public function testExactTextRefuses(string $value, int $max): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('Invalid thing.');
        ExactText::reference($value, 'thing', $max);
    }

    public function testExactTextUuid(): void
    {
        self::assertSame(self::UUID, ExactText::uuid(self::UUID, 'x'));
        $this->expectException(InvalidValueException::class);
        ExactText::uuid('nope', 'x');
    }
}
