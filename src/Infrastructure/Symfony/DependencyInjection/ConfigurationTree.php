<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\DependencyInjection;

use Psr\Log\LogLevel;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\NodeBuilder;

use function is_string;
use function preg_match;
use function str_starts_with;

/**
 * The strict configuration tree of `nowo_poll_kit` (contract section 14, REQ-SF-006). Unknown keys are refused; ranges
 * and cross-field rules fail the container build. The JSON API, the notifications and the ChatKit / Scheduler bridges
 * are 0.2 (docs/ROADMAP.md) and have no keys yet. Package checks run in {@see ServiceDefinitions}.
 */
final class ConfigurationTree
{
    /** Pattern of a subject kind (same as `SubjectRef`). */
    public const KIND_PATTERN = '/\A[a-z][a-z0-9_.]{0,63}\z/D';

    /**
     * Defines the tree under the root node.
     */
    public static function define(ArrayNodeDefinition $root): void
    {
        $children = $root->children();
        self::storage($children);
        self::limits($children);
        self::ports($children);
        self::security($children);
        self::ui($children);
        self::features($children);
        $children->end();
    }

    /**
     * `connection`, `table_prefix`, `doctrine.*`.
     */
    private static function storage(NodeBuilder $children): void
    {
        $children
            ->scalarNode('connection')
                ->info('DBAL connection name holding the bundle tables (null: the default connection).')
                ->defaultNull()
                ->validate()
                    ->ifTrue(static fn (mixed $name): bool => $name !== null && (!is_string($name) || preg_match('/\A[A-Za-z0-9_]{1,64}\z/D', $name) !== 1))
                    ->thenInvalid('nowo_poll_kit.connection must be a connection name; got %s.')
                ->end()
            ->end()
            ->scalarNode('table_prefix')
                ->info('Prefix of the four tables (poll, poll_option, poll_ballot, poll_choice).')
                ->defaultValue('nowo_')
                ->validate()
                    ->ifTrue(static fn (mixed $prefix): bool => !is_string($prefix) || preg_match('/\A([a-z][a-z0-9_]{0,15})?\z/D', $prefix) !== 1)
                    ->thenInvalid('nowo_poll_kit.table_prefix must match ^[a-z][a-z0-9_]{0,15}$ or be empty; got %s.')
                ->end()
            ->end()
            ->arrayNode('doctrine')
                ->info('Read-only ORM mapping of the tables, so doctrine:migrations:diff creates them (Q-PK-2).')
                ->addDefaultsIfNotSet()
                ->children()
                    ->booleanNode('register_mapping')->defaultTrue()->end()
                    ->scalarNode('entity_manager')
                        ->info('Entity manager that receives the mapping (null: the default one). Use the manager of `connection`.')
                        ->defaultNull()
                    ->end()
                    ->enumNode('mapping')->values(['xml', 'attribute'])->defaultValue('xml')->end()
                ->end()
            ->end()
            ->arrayNode('transaction')
                ->addDefaultsIfNotSet()
                ->children()
                    ->integerNode('max_attempts')->info('Attempts of a write unit (the first one plus replays after a deadlock / lock timeout).')->min(1)->max(10)->defaultValue(3)->end()
                ->end()
            ->end();
    }

    /**
     * `limits.*`, `defaults.*`, `allowed_subject_kinds`, `list.*`.
     */
    private static function limits(NodeBuilder $children): void
    {
        $children
            ->arrayNode('limits')
                ->addDefaultsIfNotSet()
                ->children()
                    ->integerNode('max_options')->min(2)->max(50)->defaultValue(20)->end()
                    ->integerNode('max_polls_per_subject')->min(1)->max(10000)->defaultValue(100)->end()
                    ->integerNode('question_max')->min(10)->max(300)->defaultValue(300)->info('At most the question column (300 characters).')->end()
                    ->integerNode('label_max')->min(10)->max(200)->defaultValue(200)->info('At most the label column (200 characters).')->end()
                    ->integerNode('description_max')->min(0)->max(10000)->defaultValue(2000)->end()
                ->end()
            ->end()
            ->arrayNode('defaults')
                ->addDefaultsIfNotSet()
                ->children()
                    ->enumNode('results_visibility')->values(['always', 'after_vote', 'after_close', 'managers_only'])->defaultValue('after_vote')->end()
                    ->enumNode('voter_visibility')->values(['public', 'hidden'])->defaultValue('public')->end()
                ->end()
            ->end()
            ->arrayNode('allowed_subject_kinds')
                ->info('Empty: any kind the resolver accepts; else an allow-list.')
                ->scalarPrototype()
                    ->validate()
                        ->ifTrue(static fn (mixed $kind): bool => !is_string($kind) || preg_match(self::KIND_PATTERN, $kind) !== 1)
                        ->thenInvalid('nowo_poll_kit.allowed_subject_kinds: each kind must match [a-z][a-z0-9_.]{0,63}; got %s.')
                    ->end()
                ->end()
            ->end()
            ->integerNode('page_size')->info('Polls per page of a subject list.')->min(1)->max(100)->defaultValue(20)->end()
            ->integerNode('batch_size')->info('Polls / ballots per write unit of purge, erasure and close-due.')->min(10)->max(1000)->defaultValue(200)->end();
    }

    /**
     * `subject_resolver`, `actor_resolver`, `voter_directory`.
     */
    private static function ports(NodeBuilder $children): void
    {
        $children
            ->scalarNode('subject_resolver')
                ->info('Service id of a PollSubjectResolverInterface (default: every well-formed subject exists).')
                ->defaultNull()
            ->end()
            ->scalarNode('actor_resolver')
                ->info('Service id of a PollActorResolverInterface (default: the security user identifier).')
                ->defaultNull()
            ->end()
            ->scalarNode('voter_directory')
                ->info('Service id of a PollVoterDirectoryInterface (default: the voter id is the name).')
                ->defaultNull()
            ->end();
    }

    /**
     * `security.*` (contract section 11.1).
     */
    private static function security(NodeBuilder $children): void
    {
        $roles = $children
            ->arrayNode('security')
                ->addDefaultsIfNotSet()
                ->children()
                    ->scalarNode('access_checker')
                        ->info('null (deny by default; required with the UI), "roles" (ConfigurablePollAccessChecker: every user with the role reaches every subject) or a service id.')
                        ->defaultNull()
                    ->end()
                    ->booleanNode('allow_unauthenticated')
                        ->info('Let visitors without a user read polls and results the checker allows (demos). Never allows voting.')
                        ->defaultFalse()
                    ->end()
                    ->booleanNode('manage_own')->info('"roles" checker: a poll\'s creator may manage it.')->defaultTrue()->end()
                    ->arrayNode('roles')
                        ->info('"roles" checker only: roles per action.')
                        ->addDefaultsIfNotSet()
                        ->children();
        foreach (['create' => ['ROLE_ADMIN'], 'manage' => ['ROLE_ADMIN'], 'vote' => ['ROLE_USER'], 'view' => ['ROLE_USER'], 'view_results' => ['ROLE_USER'], 'view_voters' => ['ROLE_USER']] as $action => $default) {
            $roles->arrayNode($action)
                ->scalarPrototype()
                    ->validate()
                        ->ifTrue(static fn (mixed $role): bool => !is_string($role) || !str_starts_with($role, 'ROLE_'))
                        ->thenInvalid('nowo_poll_kit.security.roles: each role must start with ROLE_; got %s.')
                    ->end()
                ->end()
                ->defaultValue($default)
            ->end();
        }
        $roles->end()->end()->end()->end();
    }

    /**
     * `ui.*` (contract section 12.2).
     */
    private static function ui(NodeBuilder $children): void
    {
        $children
            ->arrayNode('ui')
                ->addDefaultsIfNotSet()
                ->children()
                    ->booleanNode('enabled')->info('The opt-in pages (list, create, show, edit) under route_prefix.')->defaultFalse()->end()
                    ->scalarNode('route_prefix')
                        ->defaultValue('/polls')
                        ->validate()
                            ->ifTrue(static fn (mixed $prefix): bool => !is_string($prefix) || preg_match('#\A(/[a-z0-9][a-z0-9_-]*)+\z#D', $prefix) !== 1)
                            ->thenInvalid('nowo_poll_kit.ui.route_prefix must be a path like /polls; got %s.')
                        ->end()
                    ->end()
                    ->scalarNode('layout')->info('Twig layout the pages extend (null: the UiKit layout).')->defaultNull()->end()
                ->end()
            ->end();
    }

    /**
     * `results.*`, `rate_limit.*`, `audit.*`, `bridges.*`.
     */
    private static function features(NodeBuilder $children): void
    {
        $children
            ->arrayNode('results')
                ->addDefaultsIfNotSet()
                ->children()
                    ->scalarNode('cache_pool')->info('PSR-6 pool service id for a short tally cache (null: computed on every read).')->defaultNull()->end()
                    ->integerNode('cache_ttl')->min(1)->max(300)->defaultValue(5)->end()
                ->end()
            ->end()
            ->arrayNode('rate_limit')
                ->addDefaultsIfNotSet()
                ->children()
                    ->scalarNode('vote')->info('Rate limiter factory service id applied per actor to page votes (null: none).')->defaultNull()->end()
                ->end()
            ->end()
            ->arrayNode('audit')
                ->addDefaultsIfNotSet()
                ->children()
                    ->booleanNode('auditkit')->info('Record in AuditKit when installed.')->defaultTrue()->end()
                    ->booleanNode('ballots')->info('Also audit every cast / withdrawn ballot (Q-PK-10: off; the ballot table is the record).')->defaultFalse()->end()
                    ->scalarNode('sink')->info('Service id of a PollAuditSinkInterface (wins over AuditKit).')->defaultNull()->end()
                    ->enumNode('log_level')->values([LogLevel::DEBUG, LogLevel::INFO, LogLevel::NOTICE, LogLevel::WARNING])->defaultValue(LogLevel::NOTICE)->end()
                ->end()
            ->end()
            ->arrayNode('bridges')
                ->addDefaultsIfNotSet()
                ->children()
                    ->booleanNode('relative_time')->info('Relative close dates through RelativeTimeBundle when installed.')->defaultTrue()->end()
                ->end()
            ->end();
    }
}
