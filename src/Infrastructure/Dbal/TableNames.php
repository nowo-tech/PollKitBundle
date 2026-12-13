<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Dbal;

/**
 * The bundle's table names with the configured prefix (`table_prefix`, default `nowo_`, REQ-ORM-002): `nowo_poll`,
 * `nowo_poll_option`, `nowo_poll_ballot`, `nowo_poll_choice`. The DBAL store and the Doctrine mapping listener both
 * use it, so the prefix is never dead configuration.
 */
final readonly class TableNames
{
    /** Base name of the polls. */
    public const POLL = 'poll';

    /** Base name of the options. */
    public const OPTION = 'poll_option';

    /** Base name of the ballots. */
    public const BALLOT = 'poll_ballot';

    /** Base name of the choices. */
    public const CHOICE = 'poll_choice';

    /**
     * @param string $prefix `^[a-z][a-z0-9_]{0,15}$` or empty (checked by the configuration)
     */
    public function __construct(public string $prefix = 'nowo_')
    {
    }

    /**
     * The prefixed poll table.
     */
    public function poll(): string
    {
        return $this->prefix . self::POLL;
    }

    /**
     * The prefixed option table.
     */
    public function option(): string
    {
        return $this->prefix . self::OPTION;
    }

    /**
     * The prefixed ballot table.
     */
    public function ballot(): string
    {
        return $this->prefix . self::BALLOT;
    }

    /**
     * The prefixed choice table.
     */
    public function choice(): string
    {
        return $this->prefix . self::CHOICE;
    }
}
