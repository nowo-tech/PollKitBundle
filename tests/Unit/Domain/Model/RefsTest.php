<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Unit\Domain\Model;

use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Exception\InvalidValueException;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Model\VoterRef;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function str_repeat;

final class RefsTest extends TestCase
{
    public function testVoterRefIsExact(): void
    {
        $bob = new VoterRef('Bob');

        self::assertTrue($bob->equals(new VoterRef('Bob')));
        self::assertFalse($bob->equals(new VoterRef('bob')));
        self::assertFalse((new VoterRef('bob'))->equals(new VoterRef('bob ')));
        self::assertFalse((new VoterRef('bob'))->equals(new VoterRef("bob\u{00A0}")));
        self::assertFalse((new VoterRef('bob'))->equals(new VoterRef("bob\u{200B}")));
        self::assertSame(' bob', (new VoterRef(' bob'))->id);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badVoters(): iterable
    {
        yield 'empty' => [''];
        yield 'control' => ["a\x01"];
        yield 'tombstone' => ['#forgotten:abc'];
        yield 'tombstone alone' => ['#forgotten:'];
        yield 'too long' => [str_repeat('x', 192)];
    }

    #[DataProvider('badVoters')]
    public function testVoterRefRefuses(string $id): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('Invalid voter id.');
        new VoterRef($id);
    }

    public function testNearTombstoneIsAllowed(): void
    {
        self::assertSame('#Forgotten:x', (new VoterRef('#Forgotten:x'))->id);
        self::assertSame(' #forgotten:x', (new VoterRef(' #forgotten:x'))->id);
    }

    public function testSubjectRef(): void
    {
        $s = new SubjectRef('event.item_1', 'Bob 1');

        self::assertSame('event.item_1:Bob 1', $s->key());
        self::assertTrue($s->equals(new SubjectRef('event.item_1', 'Bob 1')));
        self::assertFalse($s->equals(new SubjectRef('event.item_1', 'bob 1')));
        self::assertFalse($s->equals(new SubjectRef('event.item_2', 'Bob 1')));
        self::assertFalse((new SubjectRef('a', 'x'))->equals(new SubjectRef('a', 'x ')));
    }

    public function testFromKeyKeepsFurtherColons(): void
    {
        $s = SubjectRef::fromKey('doc:a:b:c');

        self::assertSame('doc', $s->kind);
        self::assertSame('a:b:c', $s->id);
        self::assertSame('doc:a:b:c', $s->key());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badKinds(): iterable
    {
        yield 'upper' => ['Event'];
        yield 'digit first' => ['1event'];
        yield 'empty' => [''];
        yield 'space' => ['ev ent'];
        yield 'trailing newline' => ["event\n"];
        yield 'too long' => ['a' . str_repeat('b', 64)];
        yield 'colon' => ['a:b'];
    }

    #[DataProvider('badKinds')]
    public function testSubjectKindRefused(string $kind): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('Invalid subject kind.');
        new SubjectRef($kind, '1');
    }

    public function testSubjectIdRefused(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('Invalid subject id.');
        new SubjectRef('event', '');
    }

    public function testFromKeyWithoutColonRefused(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('Invalid subject key.');
        SubjectRef::fromKey('nocolon');
    }

    public function testActorRef(): void
    {
        $actor = new ActorRef('alice', Channel::Web);

        self::assertFalse($actor->isSystem());
        self::assertSame('alice', $actor->voter()?->id);
        self::assertSame(Channel::Web, $actor->channel);
    }

    public function testSystemActor(): void
    {
        $system = ActorRef::system();

        self::assertTrue($system->isSystem());
        self::assertNull($system->voter());
        self::assertSame(Channel::Console, $system->channel);
        self::assertSame(Channel::Host, ActorRef::system(Channel::Host)->channel);
    }

    public function testActorRefRefusesBadId(): void
    {
        $this->expectException(InvalidValueException::class);
        new ActorRef('#forgotten:1', Channel::Api);
    }
}
