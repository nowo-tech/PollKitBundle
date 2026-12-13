<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Model;

use Nowo\PollKitBundle\Domain\Exception\InvalidValueException;

use function explode;
use function preg_match;
use function str_contains;

/**
 * The host object a poll hangs off (contract section 5.1): a `kind` in the grammar `[a-z][a-z0-9_.]{0,63}` (for
 * example `quedamos.plan`, `chat.conversation`) and an opaque `id` (1–191 bytes, UTF-8, no control characters),
 * compared byte for byte (REQ-SEC-006).
 */
final readonly class SubjectRef
{
    /**
     * @throws InvalidValueException
     */
    public function __construct(public string $kind, public string $id)
    {
        if (preg_match('/\A[a-z][a-z0-9_.]{0,63}\z/D', $kind) !== 1) {
            throw new InvalidValueException('subject kind');
        }
        ExactText::reference($id, 'subject id');
    }

    /**
     * `<kind>:<id>` (the kind never holds a colon, so the key splits back unambiguously).
     */
    public function key(): string
    {
        return $this->kind . ':' . $this->id;
    }

    /**
     * Parses a `<kind>:<id>` key.
     *
     * @throws InvalidValueException
     */
    public static function fromKey(string $key): self
    {
        if (!str_contains($key, ':')) {
            throw new InvalidValueException('subject key');
        }
        [$kind, $id] = explode(':', $key, 2);

        return new self($kind, $id);
    }

    /**
     * Byte-exact equality.
     */
    public function equals(self $other): bool
    {
        return $this->kind === $other->kind && $this->id === $other->id;
    }
}
