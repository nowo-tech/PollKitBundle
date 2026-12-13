<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Model;

use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Exception\InvalidValueException;

/**
 * Who acts and from where (contract section 5.1): a host id (the same id space as {@see VoterRef}) or nobody for the
 * system (console jobs, the close-due sweep), and the channel. A system actor can neither create nor vote.
 */
final readonly class ActorRef
{
    /**
     * @param string|null $id the host id, null for the system
     *
     * @throws InvalidValueException
     */
    public function __construct(public ?string $id, public Channel $channel)
    {
        if ($id !== null) {
            new VoterRef($id);
        }
    }

    /**
     * The system actor of a channel.
     */
    public static function system(Channel $channel = Channel::Console): self
    {
        return new self(null, $channel);
    }

    /**
     * Whether this is the system actor.
     */
    public function isSystem(): bool
    {
        return $this->id === null;
    }

    /**
     * The actor as a voter, or null for the system.
     */
    public function voter(): ?VoterRef
    {
        return $this->id === null ? null : new VoterRef($this->id);
    }
}
