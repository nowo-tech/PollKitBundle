<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Model;

use Nowo\PollKitBundle\Domain\Exception\InvalidValueException;

use function mb_check_encoding;
use function preg_match;
use function strlen;

/**
 * Checks of exact identifiers (REQ-SEC-006): taken as given (no trimming, no case or Unicode folding), compared byte
 * for byte. Stored in binary / `C` / `utf8mb4_bin` columns.
 */
final class ExactText
{
    /** Canonical lower-case UUID (any version; the bundle generates v7). */
    private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/D';

    /**
     * An opaque host reference: 1..`$maxBytes` bytes of valid UTF-8 without control characters (C0, DEL, C1).
     *
     * @throws InvalidValueException
     */
    public static function reference(string $value, string $what, int $maxBytes = 191): string
    {
        if ($value === '' || strlen($value) > $maxBytes || !mb_check_encoding($value, 'UTF-8') || preg_match('/\p{Cc}/u', $value) === 1) {
            throw new InvalidValueException($what);
        }

        return $value;
    }

    /**
     * A canonical lower-case UUID.
     *
     * @throws InvalidValueException
     */
    public static function uuid(string $value, string $what): string
    {
        if (preg_match(self::UUID, $value) !== 1) {
            throw new InvalidValueException($what);
        }

        return $value;
    }
}
