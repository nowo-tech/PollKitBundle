<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Model;

use Nowo\PollKitBundle\Domain\Exception\InvalidValueException;

use function str_starts_with;

/**
 * A voter: an opaque host id (an account UUID, a user identifier), 1–191 bytes, compared byte for byte
 * (REQ-SEC-006). Ids starting with {@see TOMBSTONE_PREFIX} are reserved for the ballots of forgotten voters in closed
 * polls (Q-PK-9) and refused here, so a tombstone never matches a real voter.
 */
final readonly class VoterRef
{
    /** Reserved prefix of the tombstones written by `forgetVoter()`. */
    public const TOMBSTONE_PREFIX = '#forgotten:';

    /**
     * @throws InvalidValueException
     */
    public function __construct(public string $id)
    {
        ExactText::reference($id, 'voter id');
        if (str_starts_with($id, self::TOMBSTONE_PREFIX)) {
            throw new InvalidValueException('voter id');
        }
    }

    /**
     * Byte-exact equality.
     */
    public function equals(self $other): bool
    {
        return $this->id === $other->id;
    }
}
