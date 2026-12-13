<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Doctrine\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * Read-only mapping of `<prefix>poll_ballot` (Q-PK-2): **unique `(poll_id, voter_id)`** (one ballot per voter and
 * poll, contract F1) and an index on `voter_id` (erasure). Written through DBAL only; XML twin in
 * `Resources/config/doctrine`.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'poll_ballot')]
#[ORM\UniqueConstraint(name: 'uniq_poll_ballot_voter', columns: ['poll_id', 'voter_id'])]
#[ORM\Index(name: 'idx_poll_ballot_voter', columns: ['voter_id'])]
class PollBallot
{
    /**
     * Mapping only; rows come from DBAL.
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', type: 'string', length: 36)]
        public readonly string $id,
        #[ORM\Column(name: 'poll_id', type: 'string', length: 36)]
        public readonly string $pollId,
        #[ORM\Column(name: 'voter_id', type: 'string', length: 191)]
        public readonly string $voterId,
        #[ORM\Column(name: 'revision', type: 'integer')]
        public readonly int $revision,
        #[ORM\Column(name: 'cast_at', type: 'datetime_immutable')]
        public readonly DateTimeImmutable $castAt,
        #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
        public readonly DateTimeImmutable $updatedAt,
    ) {
    }
}
