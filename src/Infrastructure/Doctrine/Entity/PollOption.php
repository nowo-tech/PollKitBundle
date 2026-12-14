<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Doctrine\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * Read-only mapping of `<prefix>poll_option` (Q-PK-2): unique `(poll_id, id)` (target of the choices' composite
 * foreign key) and `(poll_id, position)`. Written through DBAL only; XML twin in `Resources/config/doctrine`.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'poll_option')]
#[ORM\UniqueConstraint(name: 'uniq_poll_option_poll_id', columns: ['poll_id', 'id'])]
#[ORM\UniqueConstraint(name: 'uniq_poll_option_position', columns: ['poll_id', 'position'])]
class PollOption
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
        #[ORM\Column(name: 'position', type: 'integer')]
        public readonly int $position,
        #[ORM\Column(name: 'label', type: 'string', length: 200, nullable: true)]
        public readonly ?string $label,
        #[ORM\Column(name: 'day', type: 'string', length: 10, nullable: true)]
        public readonly ?string $day,
        #[ORM\Column(name: 'starts_at', type: 'datetime_immutable', nullable: true)]
        public readonly ?DateTimeImmutable $startsAt,
        #[ORM\Column(name: 'ends_at', type: 'datetime_immutable', nullable: true)]
        public readonly ?DateTimeImmutable $endsAt,
    ) {
    }
}
