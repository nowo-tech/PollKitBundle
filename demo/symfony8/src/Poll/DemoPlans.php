<?php

declare(strict_types=1);

namespace App\Poll;

use Nowo\PollKitBundle\Domain\Model\SubjectRef;

/**
 * The demo's "plans": the host objects the polls hang off (subject kind `demo.plan`). A real host reads them from its
 * database; the demo keeps two fixed plans in code (immutable, nothing per request).
 */
final class DemoPlans
{
    /** Subject kind of the demo plans (nowo_poll_kit.allowed_subject_kinds). */
    public const KIND = 'demo.plan';

    /** Plan id of the fixtures (one text poll and one date poll). */
    public const FIXTURE_PLAN = 'weekend-trip';

    /** @var array<string, array{title: string, summary: string, timezone: string}> */
    private const PLANS = [
        'weekend-trip' => [
            'title'    => 'Weekend trip to the coast',
            'summary'  => 'Two days by the sea with the group: the organiser asks where to eat and which day to leave.',
            'timezone' => 'Europe/Madrid',
        ],
        'team-dinner' => [
            'title'    => 'Team dinner',
            'summary'  => 'A plan without polls yet: the organiser creates the first one from this page.',
            'timezone' => 'Europe/Madrid',
        ],
    ];

    /**
     * Every plan, keyed by id.
     *
     * @return array<string, array{title: string, summary: string, timezone: string}>
     */
    public function all(): array
    {
        return self::PLANS;
    }

    /**
     * One plan, or null when the id is unknown.
     *
     * @return array{title: string, summary: string, timezone: string}|null
     */
    public function find(string $id): ?array
    {
        return self::PLANS[$id] ?? null;
    }

    /**
     * The PollKit subject of a plan.
     */
    public function subject(string $id): SubjectRef
    {
        return new SubjectRef(self::KIND, $id);
    }
}
