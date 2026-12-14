<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Application\Read;

use Nowo\PollKitBundle\Domain\Model\ResolvedSubject;

/**
 * A page of a subject's polls, newest first (keyset: `next` is the cursor of the following page, or null).
 */
final readonly class PollPage
{
    /**
     * @param list<PollSummary> $items
     */
    public function __construct(public ResolvedSubject $subject, public array $items, public ?string $next, public bool $canCreate)
    {
    }
}
