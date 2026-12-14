<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Dbal;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use LogicException;
use Nowo\PollKitBundle\Domain\Enum\ChoiceMode;
use Nowo\PollKitBundle\Domain\Enum\OptionKind;
use Nowo\PollKitBundle\Domain\Enum\PollStatus;
use Nowo\PollKitBundle\Domain\Enum\ResultsVisibility;
use Nowo\PollKitBundle\Domain\Enum\VoterVisibility;
use Nowo\PollKitBundle\Domain\Model\Ballot;
use Nowo\PollKitBundle\Domain\Model\BallotId;
use Nowo\PollKitBundle\Domain\Model\ChoiceRule;
use Nowo\PollKitBundle\Domain\Model\OptionId;
use Nowo\PollKitBundle\Domain\Model\Poll;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\PollOption;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Model\VoterRef;
use Nowo\PollKitBundle\Domain\Port\PollStoreInterface;

use function array_key_exists;
use function array_map;
use function bin2hex;
use function count;
use function is_numeric;
use function is_scalar;
use function is_string;
use function random_bytes;
use function sprintf;
use function str_starts_with;

/**
 * Polls, options, ballots and choices through DBAL on the bundle's connection (contract sections 7 and 9): bound
 * parameters only, instants as UTC `Y-m-d H:i:s`, exact identifier columns (binary NO PAD on MySQL / MariaDB). The
 * ballot is claimed with the platform upsert then locked `FOR UPDATE` and its voter re-checked byte for byte; tallies
 * are one grouped statement over the choices (one snapshot, no counter columns). Lists are keyset-paged and bounded.
 */
final readonly class DbalPollStore implements PollStoreInterface
{
    /** Poll columns read back. */
    private const POLL_COLUMNS = 'id, subject_kind, subject_id, question, description, status, mode, min_choices, max_choices, option_kind, timezone, results_visibility, voter_visibility, opens_at, closes_at, closed_at, created_by, created_at, updated_at, version';

    /** Offset that moves positions out of the way before they are rewritten (unique `(poll_id, position)`). */
    private const POSITION_SHIFT = 100000;

    /**
     * Builds the store.
     */
    public function __construct(private Connection $connection, private TableNames $tables = new TableNames())
    {
    }

    /**
     * {@inheritDoc}
     */
    public function find(PollId $id): ?Poll
    {
        $row = $this->connection->fetchAssociative(sprintf('SELECT %s FROM %s WHERE id = ?', self::POLL_COLUMNS, $this->tables->poll()), [$id->value]);

        return $row === false ? null : $this->poll($row, $this->options([$id->value])[$id->value] ?? []);
    }

    /**
     * {@inheritDoc}
     */
    public function lock(PollId $id, bool $exclusive): ?Poll
    {
        $row = $this->connection->fetchAssociative(sprintf('SELECT %s FROM %s WHERE id = ?', self::POLL_COLUMNS, $this->tables->poll()) . DbalSql::lock($this->connection, $exclusive), [$id->value]);

        return $row === false ? null : $this->poll($row, $this->options([$id->value])[$id->value] ?? []);
    }

    /**
     * {@inheritDoc}
     */
    public function insert(Poll $poll): void
    {
        $this->connection->insert($this->tables->poll(), [
            'id'           => $poll->id->value,
            'subject_kind' => $poll->subject->kind,
            'subject_id'   => $poll->subject->id,
            'created_by'   => $poll->createdBy->id ?? self::tombstone(),
            'created_at'   => $this->format($poll->createdAt),
        ] + $this->pollRow($poll), $this->pollTypes());
        foreach ($poll->options as $option) {
            $this->insertOption($poll->id, $option);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function update(Poll $poll): void
    {
        $this->connection->update($this->tables->poll(), $this->pollRow($poll), ['id' => $poll->id->value], $this->pollTypes());
        $stored = [];
        foreach ($this->connection->fetchFirstColumn(sprintf('SELECT id FROM %s WHERE poll_id = ?', $this->tables->option()), [$poll->id->value]) as $id) {
            $stored[self::str($id)] = true;
        }
        $kept = [];
        foreach ($poll->options as $option) {
            $kept[$option->id->value] = true;
        }
        foreach ($stored as $id => $unused) {
            if (!array_key_exists($id, $kept)) {
                $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE poll_id = ? AND option_id = ?', $this->tables->choice()), [$poll->id->value, $id]);
                $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE poll_id = ? AND id = ?', $this->tables->option()), [$poll->id->value, $id]);
            }
        }
        $this->connection->executeStatement(sprintf('UPDATE %s SET position = position + ? WHERE poll_id = ?', $this->tables->option()), [self::POSITION_SHIFT, $poll->id->value], [ParameterType::INTEGER, ParameterType::STRING]);
        foreach ($poll->options as $option) {
            if (array_key_exists($option->id->value, $stored)) {
                $this->connection->executeStatement(sprintf('UPDATE %s SET position = ? WHERE poll_id = ? AND id = ?', $this->tables->option()), [$option->position, $poll->id->value, $option->id->value], [ParameterType::INTEGER, ParameterType::STRING, ParameterType::STRING]);
            } else {
                $this->insertOption($poll->id, $option);
            }
        }
    }

    /**
     * {@inheritDoc}
     */
    public function delete(array $ids): int
    {
        if ($ids === []) {
            return 0;
        }
        $values = array_map(static fn (PollId $id): string => $id->value, $ids);
        $types  = [ArrayParameterType::STRING];
        $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE poll_id IN (?)', $this->tables->choice()), [$values], $types);
        $ballots = (int) $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE poll_id IN (?)', $this->tables->ballot()), [$values], $types);
        $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE poll_id IN (?)', $this->tables->option()), [$values], $types);
        $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE id IN (?)', $this->tables->poll()), [$values], $types);

        return $ballots;
    }

    /**
     * {@inheritDoc}
     */
    public function countForSubject(SubjectRef $subject): int
    {
        // REQ-SEC-006: a folding collation would count a look-alike subject; each row is re-checked byte for byte.
        $count = 0;
        foreach ($this->connection->fetchAllAssociative(sprintf('SELECT subject_kind, subject_id FROM %s WHERE subject_kind = ? AND subject_id = ?', $this->tables->poll()), [$subject->kind, $subject->id]) as $row) {
            if (self::sameSubject($row, $subject)) {
                ++$count;
            }
        }

        return $count;
    }

    /**
     * {@inheritDoc}
     */
    public function listForSubject(SubjectRef $subject, ?PollId $before, int $limit): array
    {
        // Keyset scan; rows of a look-alike subject (folding collation) are skipped and the scan goes on (REQ-SEC-006).
        $rows = [];
        do {
            $sql    = sprintf('SELECT %s FROM %s WHERE subject_kind = ? AND subject_id = ?', self::POLL_COLUMNS, $this->tables->poll());
            $params = [$subject->kind, $subject->id];
            if ($before instanceof PollId) {
                $sql .= ' AND id < ?';
                $params[] = $before->value;
            }
            $batch = $this->connection->fetchAllAssociative($this->connection->getDatabasePlatform()->modifyLimitQuery($sql . ' ORDER BY id DESC', $limit), $params);
            foreach ($batch as $row) {
                $before = new PollId(self::str($row['id']));
                if (self::sameSubject($row, $subject) && count($rows) < $limit) {
                    $rows[] = $row;
                }
            }
        } while (count($batch) === $limit && count($rows) < $limit);
        if ($rows === []) {
            return [];
        }
        $options = $this->options(array_map(static fn (array $row): string => self::str($row['id']), $rows));
        $polls   = [];
        foreach ($rows as $row) {
            $polls[] = $this->poll($row, $options[self::str($row['id'])] ?? []);
        }

        return $polls;
    }

    /**
     * {@inheritDoc}
     */
    public function idsForSubject(SubjectRef $subject, int $limit, ?PollId $after = null): array
    {
        // Keyset scan; rows of a look-alike subject (folding collation) are skipped and the scan goes on (REQ-SEC-006).
        $ids = [];
        do {
            $sql    = sprintf('SELECT id, subject_kind, subject_id FROM %s WHERE subject_kind = ? AND subject_id = ?', $this->tables->poll());
            $params = [$subject->kind, $subject->id];
            if ($after instanceof PollId) {
                $sql .= ' AND id > ?';
                $params[] = $after->value;
            }
            $batch = $this->connection->fetchAllAssociative($this->connection->getDatabasePlatform()->modifyLimitQuery($sql . ' ORDER BY id', $limit), $params);
            foreach ($batch as $row) {
                $after = new PollId(self::str($row['id']));
                if (self::sameSubject($row, $subject) && count($ids) < $limit) {
                    $ids[] = $after;
                }
            }
        } while (count($batch) === $limit && count($ids) < $limit);

        return $ids;
    }

    /**
     * {@inheritDoc}
     */
    public function dueForClose(DateTimeImmutable $now, int $limit): array
    {
        $sql = sprintf('SELECT id FROM %s WHERE status = ? AND closes_at IS NOT NULL AND closes_at <= ? ORDER BY closes_at, id', $this->tables->poll());

        return array_map(
            static fn (mixed $id): PollId => new PollId(self::str($id)),
            $this->connection->fetchFirstColumn($this->connection->getDatabasePlatform()->modifyLimitQuery($sql, $limit), [PollStatus::Open->value, $this->format($now)]),
        );
    }

    /**
     * {@inheritDoc}
     */
    public function claimBallot(PollId $poll, VoterRef $voter, BallotId $id, DateTimeImmutable $now): Ballot
    {
        $at = $this->format($now);
        DbalSql::insertIgnore($this->connection, $this->tables->ballot(), [
            'id'         => $id->value,
            'poll_id'    => $poll->value,
            'voter_id'   => $voter->id,
            'revision'   => 0,
            'cast_at'    => $at,
            'updated_at' => $at,
        ], ['poll_id', 'voter_id']);
        $row = $this->connection->fetchAssociative(
            sprintf('SELECT id, voter_id, revision, cast_at, updated_at FROM %s WHERE poll_id = ? AND voter_id = ?', $this->tables->ballot()) . DbalSql::lock($this->connection, true),
            [$poll->value, $voter->id],
        );
        // REQ-SEC-006: the row must hold exactly this voter (a folding collation would return a look-alike).
        if ($row === false || $row['voter_id'] !== $voter->id) {
            throw new LogicException('The ballot table does not compare voter ids exactly; use the reference DDL (binary collation).');
        }

        // The choices with a locking read: under MySQL / MariaDB REPEATABLE READ a plain read would see the snapshot
        // taken before this unit waited for the ballot lock, not the choices another tab just committed (QPA-2).
        return $this->ballot($row, $poll, $voter, true);
    }

    /**
     * {@inheritDoc}
     */
    public function saveChoices(Ballot $ballot): void
    {
        $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE ballot_id = ?', $this->tables->choice()), [$ballot->id->value]);
        foreach ($ballot->choices as $choice) {
            $this->connection->insert($this->tables->choice(), ['ballot_id' => $ballot->id->value, 'poll_id' => $ballot->pollId->value, 'option_id' => $choice->value]);
        }
        $this->connection->executeStatement(
            sprintf('UPDATE %s SET revision = ?, updated_at = ? WHERE id = ?', $this->tables->ballot()),
            [$ballot->revision, $this->format($ballot->updatedAt), $ballot->id->value],
            [ParameterType::INTEGER, ParameterType::STRING, ParameterType::STRING],
        );
    }

    /**
     * {@inheritDoc}
     */
    public function findBallot(PollId $poll, VoterRef $voter): ?Ballot
    {
        $row = $this->connection->fetchAssociative(sprintf('SELECT id, voter_id, revision, cast_at, updated_at FROM %s WHERE poll_id = ? AND voter_id = ?', $this->tables->ballot()), [$poll->value, $voter->id]);

        return $row === false || $row['voter_id'] !== $voter->id ? null : $this->ballot($row, $poll, $voter);
    }

    /**
     * {@inheritDoc}
     */
    public function deleteBallot(PollId $poll, VoterRef $voter): bool
    {
        $row = $this->connection->fetchAssociative(sprintf('SELECT id, voter_id FROM %s WHERE poll_id = ? AND voter_id = ?', $this->tables->ballot()) . DbalSql::lock($this->connection, true), [$poll->value, $voter->id]);
        // REQ-SEC-006: a look-alike voter's ballot (folding collation) is never deleted.
        if ($row === false || $row['voter_id'] !== $voter->id) {
            return false;
        }
        $id = self::str($row['id']);
        $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE ballot_id = ?', $this->tables->choice()), [$id]);

        return $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE id = ?', $this->tables->ballot()), [$id]) > 0;
    }

    /**
     * {@inheritDoc}
     */
    public function deleteBallots(PollId $poll): int
    {
        $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE poll_id = ?', $this->tables->choice()), [$poll->value]);

        return (int) $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE poll_id = ?', $this->tables->ballot()), [$poll->value]);
    }

    /**
     * {@inheritDoc}
     */
    public function countBallots(PollId $poll): int
    {
        return $this->int($this->connection->fetchOne(sprintf('SELECT COUNT(*) FROM %s WHERE poll_id = ?', $this->tables->ballot()), [$poll->value]));
    }

    /**
     * {@inheritDoc}
     */
    public function tally(PollId $poll): array
    {
        $rows = $this->connection->fetchAllAssociative(sprintf(
            'SELECT o.id AS option_id, COUNT(c.option_id) AS votes, (SELECT COUNT(*) FROM %s b WHERE b.poll_id = ?) AS ballots FROM %s o LEFT JOIN %s c ON c.poll_id = o.poll_id AND c.option_id = o.id WHERE o.poll_id = ? GROUP BY o.id',
            $this->tables->ballot(),
            $this->tables->option(),
            $this->tables->choice(),
        ), [$poll->value, $poll->value]);
        $votes   = [];
        $ballots = 0;
        foreach ($rows as $row) {
            $votes[self::str($row['option_id'])] = $this->int($row['votes']);
            $ballots                             = $this->int($row['ballots']);
        }

        return ['ballots' => $ballots, 'votes' => $votes];
    }

    /**
     * {@inheritDoc}
     */
    public function voters(PollId $poll, OptionId $option, ?string $after, int $limit): array
    {
        // No byte re-check needed: poll and option ids are canonical lower-case UUIDs, and the unique key
        // (poll_id, voter_id) keeps look-alike voters out of one poll even under a folding collation.
        $sql = sprintf(
            'SELECT b.voter_id FROM %s b INNER JOIN %s c ON c.ballot_id = b.id WHERE c.poll_id = ? AND c.option_id = ? AND b.voter_id NOT LIKE ?',
            $this->tables->ballot(),
            $this->tables->choice(),
        );
        $params = [$poll->value, $option->value, VoterRef::TOMBSTONE_PREFIX . '%'];
        if ($after !== null && $after !== '') {
            $sql .= ' AND b.voter_id > ?';
            $params[] = $after;
        }

        return array_map(
            static fn (mixed $id): VoterRef => new VoterRef(self::str($id)),
            $this->connection->fetchFirstColumn($this->connection->getDatabasePlatform()->modifyLimitQuery($sql . ' ORDER BY b.voter_id', $limit), $params),
        );
    }

    /**
     * {@inheritDoc}
     */
    public function ballotsOf(VoterRef $voter, int $limit, ?BallotId $after = null): array
    {
        $sql    = sprintf('SELECT id, poll_id, voter_id, revision, cast_at, updated_at FROM %s WHERE voter_id = ?', $this->tables->ballot());
        $params = [$voter->id];
        if ($after instanceof BallotId) {
            $sql .= ' AND id > ?';
            $params[] = $after->value;
        }
        $out   = [];
        $polls = [];
        foreach ($this->connection->fetchAllAssociative($this->connection->getDatabasePlatform()->modifyLimitQuery($sql . ' ORDER BY id', $limit), $params) as $row) {
            if ($row['voter_id'] !== $voter->id) {
                continue;
            }
            $pollId = new PollId(self::str($row['poll_id']));
            $poll   = $polls[$pollId->value] ??= $this->find($pollId);
            if (!$poll instanceof Poll) {
                continue;
            }
            $out[] = ['ballot' => $this->ballot($row, $pollId, $voter), 'poll' => $poll];
        }

        return $out;
    }

    /**
     * {@inheritDoc}
     */
    public function forgetBallot(BallotId $ballot, ?string $tombstone): void
    {
        if ($tombstone !== null) {
            $this->connection->executeStatement(sprintf('UPDATE %s SET voter_id = ? WHERE id = ?', $this->tables->ballot()), [$tombstone, $ballot->value]);

            return;
        }
        $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE ballot_id = ?', $this->tables->choice()), [$ballot->value]);
        $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE id = ?', $this->tables->ballot()), [$ballot->value]);
    }

    /**
     * {@inheritDoc}
     */
    public function pollsCreatedBy(VoterRef $voter, int $limit, ?PollId $after = null): array
    {
        $polls = [];
        do {
            $sql    = sprintf('SELECT id, created_by FROM %s WHERE created_by = ?', $this->tables->poll());
            $params = [$voter->id];
            if ($after instanceof PollId) {
                $sql .= ' AND id > ?';
                $params[] = $after->value;
            }
            $batch = $this->connection->fetchAllAssociative($this->connection->getDatabasePlatform()->modifyLimitQuery($sql . ' ORDER BY id', $limit), $params);
            foreach ($batch as $row) {
                $after = new PollId(self::str($row['id']));
                // REQ-SEC-006: a look-alike creator (folding collation) is skipped.
                $poll = $row['created_by'] === $voter->id && count($polls) < $limit ? $this->find($after) : null;
                if ($poll instanceof Poll) {
                    $polls[] = $poll;
                }
            }
        } while (count($batch) === $limit && count($polls) < $limit);

        return $polls;
    }

    /**
     * {@inheritDoc}
     */
    public function forgetCreator(PollId $poll, VoterRef $voter): bool
    {
        // Only while the row still holds exactly this creator, compared byte for byte (REQ-SEC-006: a folding
        // collation would match a look-alike in SQL); the row is locked by the caller's unit.
        $creator = $this->connection->fetchOne(sprintf('SELECT created_by FROM %s WHERE id = ?', $this->tables->poll()) . DbalSql::lock($this->connection, true), [$poll->value]);
        if ($creator !== $voter->id) {
            return false;
        }

        return $this->connection->executeStatement(sprintf('UPDATE %s SET created_by = ? WHERE id = ?', $this->tables->poll()), [self::tombstone(), $poll->value]) > 0;
    }

    /**
     * Whether a row's subject is byte for byte the given one.
     *
     * @param array<string, mixed> $row
     */
    private static function sameSubject(array $row, SubjectRef $subject): bool
    {
        return $row['subject_kind'] === $subject->kind && $row['subject_id'] === $subject->id;
    }

    /**
     * A random tombstone for a forgotten creator (matches no voter, links no polls).
     */
    private static function tombstone(): string
    {
        return VoterRef::TOMBSTONE_PREFIX . bin2hex(random_bytes(16));
    }

    /**
     * The creator of a stored poll; null once forgotten (a tombstone).
     */
    private static function creator(string $id): ?VoterRef
    {
        return str_starts_with($id, VoterRef::TOMBSTONE_PREFIX) ? null : new VoterRef($id);
    }

    /**
     * The writable columns of a poll row.
     *
     * @return array<string, int|string|null>
     */
    private function pollRow(Poll $poll): array
    {
        return [
            'question'           => $poll->question,
            'description'        => $poll->description,
            'status'             => $poll->status->value,
            'mode'               => $poll->choice->mode->value,
            'min_choices'        => $poll->choice->min,
            'max_choices'        => $poll->choice->max,
            'option_kind'        => $poll->optionKind->value,
            'timezone'           => $poll->timezone,
            'results_visibility' => $poll->resultsVisibility->value,
            'voter_visibility'   => $poll->voterVisibility->value,
            'opens_at'           => $this->formatOrNull($poll->opensAt),
            'closes_at'          => $this->formatOrNull($poll->closesAt),
            'closed_at'          => $this->formatOrNull($poll->closedAt),
            'updated_at'         => $this->format($poll->updatedAt),
            'version'            => $poll->version,
        ];
    }

    /**
     * Integer column types of the poll row.
     *
     * @return array<string, ParameterType>
     */
    private function pollTypes(): array
    {
        return ['min_choices' => ParameterType::INTEGER, 'max_choices' => ParameterType::INTEGER, 'version' => ParameterType::INTEGER];
    }

    /**
     * Inserts one option.
     */
    private function insertOption(PollId $poll, PollOption $option): void
    {
        $this->connection->insert($this->tables->option(), [
            'id'        => $option->id->value,
            'poll_id'   => $poll->value,
            'position'  => $option->position,
            'label'     => $option->label,
            'day'       => $option->day,
            'starts_at' => $this->formatOrNull($option->startsAt),
            'ends_at'   => $this->formatOrNull($option->endsAt),
        ], ['position' => ParameterType::INTEGER]);
    }

    /**
     * The options of polls, keyed by poll id, in position order.
     *
     * @param list<string> $polls
     *
     * @return array<string, list<PollOption>>
     */
    private function options(array $polls): array
    {
        $rows = $this->connection->fetchAllAssociative(
            sprintf('SELECT o.id, o.poll_id, o.position, o.label, o.day, o.starts_at, o.ends_at, p.option_kind FROM %s o INNER JOIN %s p ON p.id = o.poll_id WHERE o.poll_id IN (?) ORDER BY o.poll_id, o.position', $this->tables->option(), $this->tables->poll()),
            [$polls],
            [ArrayParameterType::STRING],
        );
        $out = [];
        foreach ($rows as $row) {
            $out[self::str($row['poll_id'])][] = new PollOption(
                new OptionId(self::str($row['id'])),
                $this->int($row['position']),
                OptionKind::from(self::str($row['option_kind'])),
                $this->stringOrNull($row['label']),
                $this->stringOrNull($row['day']),
                $this->date($row['starts_at']),
                $this->date($row['ends_at']),
            );
        }

        return $out;
    }

    /**
     * A poll from its row and options.
     *
     * @param array<string, mixed> $row
     * @param list<PollOption> $options
     */
    private function poll(array $row, array $options): Poll
    {
        return new Poll(
            new PollId(self::str($row['id'])),
            new SubjectRef(self::str($row['subject_kind']), self::str($row['subject_id'])),
            self::str($row['question']),
            self::str($row['description']),
            PollStatus::from(self::str($row['status'])),
            new ChoiceRule(ChoiceMode::from(self::str($row['mode'])), $this->int($row['min_choices']), $this->int($row['max_choices'])),
            OptionKind::from(self::str($row['option_kind'])),
            $this->stringOrNull($row['timezone']),
            ResultsVisibility::from(self::str($row['results_visibility'])),
            VoterVisibility::from(self::str($row['voter_visibility'])),
            $this->date($row['opens_at']),
            $this->date($row['closes_at']),
            $this->date($row['closed_at']),
            self::creator(self::str($row['created_by'])),
            $this->date($row['created_at']) ?? new DateTimeImmutable('@0'),
            $this->date($row['updated_at']) ?? new DateTimeImmutable('@0'),
            $this->int($row['version']),
            $options,
        );
    }

    /**
     * A ballot from its row (choices read in a second statement).
     *
     * @param array<string, mixed> $row
     */
    private function ballot(array $row, PollId $poll, VoterRef $voter, bool $lock = false): Ballot
    {
        $id      = self::str($row['id']);
        $choices = array_map(
            static fn (mixed $option): OptionId => new OptionId(self::str($option)),
            $this->connection->fetchFirstColumn(sprintf('SELECT option_id FROM %s WHERE ballot_id = ? ORDER BY option_id', $this->tables->choice()) . ($lock ? DbalSql::lock($this->connection, true) : ''), [$id]),
        );

        return new Ballot(
            new BallotId($id),
            $poll,
            $voter,
            $choices,
            $this->int($row['revision']),
            $this->date($row['cast_at']) ?? new DateTimeImmutable('@0'),
            $this->date($row['updated_at']) ?? new DateTimeImmutable('@0'),
        );
    }

    /**
     * A UTC instant string.
     */
    private function format(DateTimeImmutable $at): string
    {
        return $at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /**
     * A UTC instant string or null.
     */
    private function formatOrNull(?DateTimeImmutable $at): ?string
    {
        return $at instanceof DateTimeImmutable ? $this->format($at) : null;
    }

    /**
     * A stored UTC instant, or null.
     */
    private function date(mixed $value): ?DateTimeImmutable
    {
        return is_string($value) && $value !== '' ? new DateTimeImmutable($value, new DateTimeZone('UTC')) : null;
    }

    /**
     * A nullable string column.
     */
    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /**
     * A scalar column as a string.
     */
    private static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * A numeric column as an integer.
     */
    private function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
