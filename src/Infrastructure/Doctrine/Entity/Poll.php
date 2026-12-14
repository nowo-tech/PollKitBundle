<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Doctrine\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Nowo\PollKitBundle\Infrastructure\Dbal\DbalPollStore;

/**
 * Read-only mapping of `<prefix>poll` for schema tools and a host's `doctrine:migrations:diff` (Q-PK-2). Written
 * through DBAL only ({@see DbalPollStore}); XML twin in
 * `Resources/config/doctrine`. The prefix, binary collations and foreign keys are added by the schema listeners.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'poll')]
#[ORM\Index(name: 'idx_poll_subject', columns: ['subject_kind', 'subject_id', 'id'])]
#[ORM\Index(name: 'idx_poll_due', columns: ['status', 'closes_at'])]
#[ORM\Index(name: 'idx_poll_creator', columns: ['created_by', 'id'])]
class Poll
{
    /**
     * Mapping only; rows come from DBAL.
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', type: 'string', length: 36)]
        public readonly string $id,
        #[ORM\Column(name: 'subject_kind', type: 'string', length: 64)]
        public readonly string $subjectKind,
        #[ORM\Column(name: 'subject_id', type: 'string', length: 191)]
        public readonly string $subjectId,
        #[ORM\Column(name: 'question', type: 'string', length: 300)]
        public readonly string $question,
        #[ORM\Column(name: 'description', type: 'text')]
        public readonly string $description,
        #[ORM\Column(name: 'status', type: 'string', length: 16)]
        public readonly string $status,
        #[ORM\Column(name: 'mode', type: 'string', length: 16)]
        public readonly string $mode,
        #[ORM\Column(name: 'min_choices', type: 'integer')]
        public readonly int $minChoices,
        #[ORM\Column(name: 'max_choices', type: 'integer')]
        public readonly int $maxChoices,
        #[ORM\Column(name: 'option_kind', type: 'string', length: 16)]
        public readonly string $optionKind,
        #[ORM\Column(name: 'timezone', type: 'string', length: 64, nullable: true)]
        public readonly ?string $timezone,
        #[ORM\Column(name: 'results_visibility', type: 'string', length: 16)]
        public readonly string $resultsVisibility,
        #[ORM\Column(name: 'voter_visibility', type: 'string', length: 16)]
        public readonly string $voterVisibility,
        #[ORM\Column(name: 'opens_at', type: 'datetime_immutable', nullable: true)]
        public readonly ?DateTimeImmutable $opensAt,
        #[ORM\Column(name: 'closes_at', type: 'datetime_immutable', nullable: true)]
        public readonly ?DateTimeImmutable $closesAt,
        #[ORM\Column(name: 'closed_at', type: 'datetime_immutable', nullable: true)]
        public readonly ?DateTimeImmutable $closedAt,
        #[ORM\Column(name: 'created_by', type: 'string', length: 191)]
        public readonly string $createdBy,
        #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
        public readonly DateTimeImmutable $createdAt,
        #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
        public readonly DateTimeImmutable $updatedAt,
        #[ORM\Column(name: 'version', type: 'integer')]
        public readonly int $version,
    ) {
    }
}
