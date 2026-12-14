<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Doctrine\Entity;

use Doctrine\ORM\Mapping as ORM;
use Nowo\PollKitBundle\Infrastructure\Doctrine\SchemaListener;

/**
 * Read-only mapping of `<prefix>poll_choice` (Q-PK-2): primary key `(ballot_id, option_id)`, index
 * `(poll_id, option_id)` for the tally. The foreign keys (ballot, and the composite `(poll_id, option_id)` to the
 * option of the same poll, so a choice for another poll's option is impossible) are added by
 * {@see SchemaListener}. XML twin in `Resources/config/doctrine`.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'poll_choice')]
#[ORM\Index(name: 'idx_poll_choice_option', columns: ['poll_id', 'option_id'])]
class PollChoice
{
    /**
     * Mapping only; rows come from DBAL.
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'ballot_id', type: 'string', length: 36)]
        public readonly string $ballotId,
        #[ORM\Id]
        #[ORM\Column(name: 'option_id', type: 'string', length: 36)]
        public readonly string $optionId,
        #[ORM\Column(name: 'poll_id', type: 'string', length: 36)]
        public readonly string $pollId,
    ) {
    }
}
