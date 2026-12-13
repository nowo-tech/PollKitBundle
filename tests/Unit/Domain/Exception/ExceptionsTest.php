<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Unit\Domain\Exception;

use Nowo\PollKitBundle\Domain\Exception\AccessDeniedException;
use Nowo\PollKitBundle\Domain\Exception\EditLockedException;
use Nowo\PollKitBundle\Domain\Exception\InvalidChoiceException;
use Nowo\PollKitBundle\Domain\Exception\InvalidPollException;
use Nowo\PollKitBundle\Domain\Exception\InvalidValueException;
use Nowo\PollKitBundle\Domain\Exception\LimitReachedException;
use Nowo\PollKitBundle\Domain\Exception\PollKitException;
use Nowo\PollKitBundle\Domain\Exception\PollNotFoundException;
use Nowo\PollKitBundle\Domain\Exception\PollNotOpenException;
use Nowo\PollKitBundle\Domain\Exception\StaleVersionException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ExceptionsTest extends TestCase
{
    /**
     * @return iterable<string, array{PollKitException, string, string}>
     */
    public static function exceptions(): iterable
    {
        yield 'denied' => [new AccessDeniedException(), 'ACCESS_DENIED', 'Access denied.'];
        yield 'locked' => [new EditLockedException(), 'POLL_005', 'This change is not allowed once the poll has ballots.'];
        yield 'choice' => [new InvalidChoiceException('too_few'), 'POLL_003', 'The choice is not valid for this poll.'];
        yield 'invalid' => [new InvalidPollException(['q' => 'k']), 'POLL_001', 'The poll definition is invalid.'];
        yield 'limit' => [new LimitReachedException(), 'POLL_006', 'A poll limit was reached.'];
        yield 'not found' => [new PollNotFoundException(), 'NOT_FOUND', 'Not found.'];
        yield 'not open' => [new PollNotOpenException(), 'POLL_002', 'The poll is not open.'];
        yield 'stale' => [new StaleVersionException(), 'POLL_004', 'The poll changed since it was read.'];
    }

    #[DataProvider('exceptions')]
    public function testCodeKeyAndMessage(PollKitException $e, string $code, string $message): void
    {
        self::assertSame($code, $e->errorCode());
        self::assertSame('poll_kit.error.' . $code, $e->messageKey());
        self::assertSame($code . ': ' . $message, $e->getMessage());
        self::assertNull($e->getPrevious());
    }

    public function testPayloads(): void
    {
        self::assertSame('too_many', (new InvalidChoiceException('too_many'))->reason);
        self::assertSame(['a' => 'b'], (new InvalidPollException(['a' => 'b']))->errors);
    }

    public function testInvalidValue(): void
    {
        $e = new InvalidValueException('thing');

        self::assertSame('thing', $e->what);
        self::assertSame('Invalid thing.', $e->getMessage());
    }
}
