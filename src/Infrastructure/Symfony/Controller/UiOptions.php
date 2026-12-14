<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\Controller;

/**
 * The processed `ui.*` settings the controller needs (immutable configuration only).
 */
final readonly class UiOptions
{
    /**
     * @param string|null $layout base layout of every page (`ui.layout`; null = UiKit's admin layout)
     * @param bool $allowUnauthenticated `security.allow_unauthenticated` (demos: read pages without a user)
     * @param string $defaultTimezone zone offered on the create form when the subject has none
     */
    public function __construct(
        public ?string $layout = null,
        public bool $allowUnauthenticated = false,
        public string $defaultTimezone = 'UTC',
    ) {
    }
}
