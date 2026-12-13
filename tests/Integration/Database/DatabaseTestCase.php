<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Integration\Database;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManager;
use Nowo\PollKitBundle\Application\Command\CreatePoll;
use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Enum\ResultsVisibility;
use Nowo\PollKitBundle\Domain\Enum\VoterVisibility;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\ChoiceRule;
use Nowo\PollKitBundle\Domain\Model\OptionInput;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Tests\Fixtures\Application\Harness;
use Nowo\PollKitBundle\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

/**
 * A fresh database per test (SQLite, or the CI matrix through `NOWO_TEST_DATABASE_URL`) with the bundle's tables
 * created from the read-only mapping (XML, prefix `nowo_`) and the application services of {@see Harness}.
 */
abstract class DatabaseTestCase extends TestCase
{
    protected Connection $connection;

    protected EntityManager $entityManager;

    protected Harness $h;

    protected SubjectRef $subject;

    protected function setUp(): void
    {
        [$this->connection, $this->entityManager] = TestDatabase::fresh();
        $this->h                                  = new Harness($this->connection);
        $this->subject                            = new SubjectRef('quedamos.plan', 'plan-1');
    }

    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            $this->connection->close();
        }
    }

    protected static function actor(string $id): ActorRef
    {
        return new ActorRef($id, Channel::Web);
    }

    /**
     * A text poll created by `owner`.
     *
     * @param list<string> $labels
     */
    protected function textPoll(array $labels = ['Pizza', 'Sushi', 'Tapas'], ?ChoiceRule $choice = null, ?SubjectRef $subject = null, ?ResultsVisibility $results = ResultsVisibility::Always, ?VoterVisibility $voters = null, ?DateTimeImmutable $closesAt = null, bool $draft = false): PollId
    {
        $options = [];
        foreach ($labels as $label) {
            $options[] = OptionInput::text($label);
        }

        return $this->h->operations->create(new CreatePoll($subject ?? $this->subject, 'Where do we eat?', $options, choice: $choice, resultsVisibility: $results, voterVisibility: $voters, closesAt: $closesAt, draft: $draft), self::actor('owner'));
    }
}
