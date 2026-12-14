<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Model;

/**
 * What the host's subject resolver tells about a visible subject: a display label, an optional link back to the
 * host page, an optional IANA zone (default zone of date-time polls) and an optional tenant key (for host listeners).
 */
final readonly class ResolvedSubject
{
    /**
     * Builds the resolved subject.
     */
    public function __construct(
        public SubjectRef $subject,
        public string $label,
        public ?string $url = null,
        public ?string $timezone = null,
        public ?string $tenantKey = null,
    ) {
    }
}
