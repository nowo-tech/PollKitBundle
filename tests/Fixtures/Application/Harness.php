<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Fixtures\Application;

use Doctrine\DBAL\Connection;
use Nowo\PollKitBundle\Application\PollAccess;
use Nowo\PollKitBundle\Application\PollEffects;
use Nowo\PollKitBundle\Application\PollKitSettings;
use Nowo\PollKitBundle\Application\PollOperations;
use Nowo\PollKitBundle\Application\PollQueries;
use Nowo\PollKitBundle\Domain\Model\PollLimits;
use Nowo\PollKitBundle\Domain\Port\PollStoreInterface;
use Nowo\PollKitBundle\Domain\Port\TallyCacheInterface;
use Nowo\PollKitBundle\Domain\Port\WriteRunnerInterface;
use Nowo\PollKitBundle\Domain\Rules\PollRules;
use Nowo\PollKitBundle\Infrastructure\Dbal\AfterCommit\AfterCommitQueue;
use Nowo\PollKitBundle\Infrastructure\Dbal\ConnectionOnlyRegistry;
use Nowo\PollKitBundle\Infrastructure\Dbal\DbalPollStore;
use Nowo\PollKitBundle\Infrastructure\Dbal\DbalWriteRunner;
use Nowo\PollKitBundle\Infrastructure\Dbal\TableNames;
use Nowo\PollKitBundle\Infrastructure\Support\IdentifierVoterDirectory;
use Nowo\PollKitBundle\Infrastructure\Support\UuidV7IdGenerator;
use Nowo\TransactionDoctrine\DoctrineTransactionRunner;
use Nowo\TransactionDoctrine\WriteUnit\WriteUnit;
use Nowo\TransactionDoctrine\WriteUnit\WriteUnitPolicy;
use Symfony\Component\Clock\MockClock;

/**
 * The application services over a real DBAL connection (SQLite or the CI database), a {@see MapGate}, a
 * {@see MapSubjectResolver}, recording audit / events and a MockClock (2026-12-13 10:00 UTC).
 */
final class Harness
{
    public MockClock $clock;

    public MapGate $gate;

    public MapSubjectResolver $subjects;

    public RecordingAuditSink $audit;

    public RecordingDispatcher $events;

    public PollStoreInterface $store;

    public WriteRunnerInterface $writer;

    public RecordingLogger $logger;

    public PollKitSettings $settings;

    public PollOperations $operations;

    public PollQueries $queries;

    /**
     * @param array<string, list<string>> $grants
     */
    public function __construct(
        public Connection $connection,
        array $grants = ['owner' => ['*'], 'alice' => ['view', 'vote', 'view_results', 'view_voters'], 'bob' => ['view', 'vote', 'view_results', 'view_voters'], 'carol' => ['view']],
        ?PollKitSettings $settings = null,
        ?TallyCacheInterface $cache = null,
        ?WriteRunnerInterface $writer = null,
        ?PollStoreInterface $store = null,
        ?AfterCommitQueue $afterCommit = null,
    ) {
        $this->clock      = new MockClock('2026-12-13 10:00:00', 'UTC');
        $this->gate       = new MapGate($grants);
        $this->subjects   = new MapSubjectResolver();
        $this->audit      = new RecordingAuditSink();
        $this->events     = new RecordingDispatcher();
        $this->settings   = $settings ?? new PollKitSettings(new PollLimits(), chunk: 2);
        $this->store      = $store ?? new DbalPollStore($connection, new TableNames());
        $this->logger     = new RecordingLogger();
        $this->writer     = $writer ?? self::writer($connection, 3, $afterCommit);
        $access           = new PollAccess($this->gate, $this->subjects, $this->settings);
        $effects          = new PollEffects($this->audit, $this->clock, $this->writer, $this->events, $cache, $this->logger);
        $this->operations = new PollOperations($this->store, $this->writer, $access, new PollRules($this->settings->limits), new UuidV7IdGenerator(), $effects, $this->settings, $this->clock);
        $this->queries    = new PollQueries($this->store, $access, new IdentifierVoterDirectory(), $this->settings, $this->clock, $cache);
    }

    /**
     * The bundle's write runner on a connection.
     */
    public static function writer(Connection $connection, int $attempts = 3, ?AfterCommitQueue $afterCommit = null): DbalWriteRunner
    {
        return new DbalWriteRunner(
            new WriteUnit(new ConnectionOnlyRegistry($connection), new WriteUnitPolicy($attempts, 1, 1)),
            DoctrineTransactionRunner::forConnection($connection, 1),
            $connection,
            $afterCommit,
        );
    }
}
