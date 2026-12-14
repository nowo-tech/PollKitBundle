<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\DependencyInjection;

use Nowo\FormKitBundle\Attribute\FormKitConfig;
use Nowo\PollKitBundle\Application\PollAccess;
use Nowo\PollKitBundle\Application\PollEffects;
use Nowo\PollKitBundle\Application\PollKitSettings;
use Nowo\PollKitBundle\Application\PollOperations;
use Nowo\PollKitBundle\Application\PollQueries;
use Nowo\PollKitBundle\Domain\Enum\ResultsVisibility;
use Nowo\PollKitBundle\Domain\Enum\VoterVisibility;
use Nowo\PollKitBundle\Domain\Model\PollLimits;
use Nowo\PollKitBundle\Domain\Port\IdGeneratorInterface;
use Nowo\PollKitBundle\Domain\Port\PollAccessCheckerInterface;
use Nowo\PollKitBundle\Domain\Port\PollAccessGateInterface;
use Nowo\PollKitBundle\Domain\Port\PollActorResolverInterface;
use Nowo\PollKitBundle\Domain\Port\PollAuditSinkInterface;
use Nowo\PollKitBundle\Domain\Port\PollStoreInterface;
use Nowo\PollKitBundle\Domain\Port\PollSubjectResolverInterface;
use Nowo\PollKitBundle\Domain\Port\PollVoterDirectoryInterface;
use Nowo\PollKitBundle\Domain\Port\RelativeTimeInterface;
use Nowo\PollKitBundle\Domain\Port\WriteRunnerInterface;
use Nowo\PollKitBundle\Domain\Rules\PollRules;
use Nowo\PollKitBundle\Infrastructure\Dbal\AfterCommit\AfterCommitBoundaryListener;
use Nowo\PollKitBundle\Infrastructure\Dbal\AfterCommit\AfterCommitMiddleware;
use Nowo\PollKitBundle\Infrastructure\Dbal\AfterCommit\AfterCommitQueue;
use Nowo\PollKitBundle\Infrastructure\Dbal\ConnectionOnlyRegistry;
use Nowo\PollKitBundle\Infrastructure\Dbal\DbalPollStore;
use Nowo\PollKitBundle\Infrastructure\Dbal\DbalWriteRunner;
use Nowo\PollKitBundle\Infrastructure\Dbal\TableNames;
use Nowo\PollKitBundle\Infrastructure\Doctrine\SchemaListener;
use Nowo\PollKitBundle\Infrastructure\Support\IdentifierVoterDirectory;
use Nowo\PollKitBundle\Infrastructure\Support\NullRelativeTime;
use Nowo\PollKitBundle\Infrastructure\Support\PassThroughSubjectResolver;
use Nowo\PollKitBundle\Infrastructure\Support\Psr6TallyCache;
use Nowo\PollKitBundle\Infrastructure\Support\PsrLogAuditSink;
use Nowo\PollKitBundle\Infrastructure\Support\UuidV7IdGenerator;
use Nowo\PollKitBundle\Infrastructure\Symfony\Command\CloseDueCommand;
use Nowo\PollKitBundle\Infrastructure\Symfony\Command\PurgeSubjectCommand;
use Nowo\PollKitBundle\Infrastructure\Symfony\Command\VoterForgetCommand;
use Nowo\PollKitBundle\Infrastructure\Symfony\Controller\PollKitController;
use Nowo\PollKitBundle\Infrastructure\Symfony\Controller\UiOptions;
use Nowo\PollKitBundle\Infrastructure\Symfony\DependencyInjection\Compiler\BridgesPass;
use Nowo\PollKitBundle\Infrastructure\Symfony\DependencyInjection\Compiler\CsrfProtectionPass;
use Nowo\PollKitBundle\Infrastructure\Symfony\Form\BallotType;
use Nowo\PollKitBundle\Infrastructure\Symfony\Form\PollActionType;
use Nowo\PollKitBundle\Infrastructure\Symfony\Form\PollType;
use Nowo\PollKitBundle\Infrastructure\Symfony\Security\ConfigurablePollAccessChecker;
use Nowo\PollKitBundle\Infrastructure\Symfony\Security\DenyAllPollAccessChecker;
use Nowo\PollKitBundle\Infrastructure\Symfony\Security\PollKitGuard;
use Nowo\PollKitBundle\Infrastructure\Symfony\Security\PollKitVoter;
use Nowo\PollKitBundle\Infrastructure\Symfony\Security\SecurityActorResolver;
use Nowo\PollKitBundle\Infrastructure\Symfony\Twig\PollKitExtension;
use Nowo\PollKitBundle\Infrastructure\Symfony\Ui\PollViewBuilder;
use Nowo\TransactionDoctrine\DoctrineTransactionRunner;
use Nowo\TransactionDoctrine\WriteUnit\WriteUnit;
use Nowo\TransactionDoctrine\WriteUnit\WriteUnitPolicy;
use Nowo\UiKitBundle\View\ListPage;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\Exception\AccessDeniedException as SecurityAccessDenied;
use Twig\Environment;

use function class_exists;
use function date_default_timezone_get;
use function interface_exists;
use function sprintf;

/**
 * Registers the bundle's services from the processed configuration (contract section 14). Optional collaborators
 * (logger, event dispatcher, token storage, translator, AuditKit, RelativeTime, Twig components) are wired only when
 * present; the deny-by-default rule (Q-PK-8) fails the build when the pages are on without a checker.
 */
final class ServiceDefinitions
{
    /** Service and parameter prefix. */
    public const P = 'nowo_poll_kit.';

    /** Logger channel. */
    public const CHANNEL = 'poll_kit';

    /**
     * Registers the services.
     *
     * @param array<string, mixed> $config the processed configuration
     *
     * @throws InvalidArgumentException when an option needs a missing package or service
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        /** @var array{connection: ?string, table_prefix: string, transaction: array{max_attempts: int}, limits: array{max_options: int, max_polls_per_subject: int, question_max: int, label_max: int, description_max: int}, defaults: array{results_visibility: string, voter_visibility: string}, allowed_subject_kinds: list<string>, page_size: int, batch_size: int, subject_resolver: ?string, actor_resolver: ?string, voter_directory: ?string, security: array{access_checker: ?string, allow_unauthenticated: bool, manage_own: bool, roles: array<string, list<string>>}, ui: array{enabled: bool, route_prefix: string, layout: ?string}, results: array{cache_pool: ?string, cache_ttl: int}, rate_limit: array{vote: ?string}, audit: array{auditkit: bool, ballots: bool, sink: ?string, log_level: string}, bridges: array{relative_time: bool}} $config */
        $logger = new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $events = new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $clock  = new Reference('clock');
        $limits = $config['limits'];
        $container->setDefinition(PollLimits::class, new Definition(PollLimits::class, [$limits['max_options'], $limits['max_polls_per_subject'], $limits['question_max'], $limits['label_max'], $limits['description_max']]));

        $container->setDefinition(PollKitSettings::class, new Definition(PollKitSettings::class, [
            new Reference(PollLimits::class),
            ResultsVisibility::from($config['defaults']['results_visibility']),
            VoterVisibility::from($config['defaults']['voter_visibility']),
            $config['allowed_subject_kinds'],
            $config['audit']['ballots'],
            $config['batch_size'],
            $config['page_size'],
        ]));

        self::storage($container, $config, $logger, $clock);
        self::ports($container, $config, $logger);

        $container->setDefinition(UuidV7IdGenerator::class, new Definition(UuidV7IdGenerator::class));
        $container->setAlias(IdGeneratorInterface::class, UuidV7IdGenerator::class);
        $container->setDefinition(PollRules::class, new Definition(PollRules::class, [new Reference(PollLimits::class)]));
        $container->setDefinition(PollAccess::class, new Definition(PollAccess::class, [new Reference(PollAccessGateInterface::class), new Reference(PollSubjectResolverInterface::class), new Reference(PollKitSettings::class)]));
        $cache = $config['results']['cache_pool'] !== null ? new Reference(self::P . 'tally_cache') : null;
        if ($cache instanceof Reference) {
            $container->setDefinition(self::P . 'tally_cache', new Definition(Psr6TallyCache::class, [new Reference((string) $config['results']['cache_pool']), $config['results']['cache_ttl']]));
        }
        $container->setDefinition(PollEffects::class, (new Definition(PollEffects::class, [new Reference(PollAuditSinkInterface::class), $clock, new Reference(WriteRunnerInterface::class), $events, $cache, $logger]))->addTag('monolog.logger', ['channel' => self::CHANNEL]));
        $container->setDefinition(PollOperations::class, (new Definition(PollOperations::class, [
            new Reference(PollStoreInterface::class),
            new Reference(WriteRunnerInterface::class),
            new Reference(PollAccess::class),
            new Reference(PollRules::class),
            new Reference(IdGeneratorInterface::class),
            new Reference(PollEffects::class),
            new Reference(PollKitSettings::class),
            $clock,
        ]))->setPublic(true));
        $container->setDefinition(PollQueries::class, (new Definition(PollQueries::class, [
            new Reference(PollStoreInterface::class),
            new Reference(PollAccess::class),
            new Reference(PollVoterDirectoryInterface::class),
            new Reference(PollKitSettings::class),
            $clock,
            $cache,
        ]))->setPublic(true));

        $container->setDefinition(NullRelativeTime::class, new Definition(NullRelativeTime::class));
        $container->setAlias(RelativeTimeInterface::class, NullRelativeTime::class);
        $container->setParameter(BridgesPass::RELATIVE_TIME, $config['bridges']['relative_time']);
        $container->setParameter(BridgesPass::AUDITKIT, $config['audit']['auditkit'] && $config['audit']['sink'] === null);

        self::ui($container, $config);
        self::commands($container);
    }

    /**
     * Connection, tables, store, write unit, schema listener.
     *
     * @param array{connection: ?string, table_prefix: string, transaction: array{max_attempts: int}} $config
     */
    private static function storage(ContainerBuilder $container, array $config, Reference $logger, Reference $clock): void
    {
        $p          = self::P;
        $connection = $config['connection'];
        $container->setAlias($p . 'connection', $connection !== null ? sprintf('doctrine.dbal.%s_connection', $connection) : 'database_connection');
        $container->setDefinition(TableNames::class, new Definition(TableNames::class, [$config['table_prefix']]));
        $container->setDefinition(DbalPollStore::class, new Definition(DbalPollStore::class, [new Reference($p . 'connection'), new Reference(TableNames::class)]));
        $container->setAlias(PollStoreInterface::class, DbalPollStore::class);
        $container->setDefinition($p . 'write_unit', (new Definition(WriteUnit::class, [
            new Definition(ConnectionOnlyRegistry::class, [new Reference($p . 'connection')]),
            new Definition(WriteUnitPolicy::class, [$config['transaction']['max_attempts']]),
            null,
            $clock,
            $logger,
            null,
            new Reference('nowo_transaction_doctrine.commit_ledger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]))->addTag('monolog.logger', ['channel' => self::CHANNEL]));
        // Events, audit and cache eviction after the host's outermost commit when a unit joins a host transaction
        // (REQ-ARCH-001 rule 7). The middleware wraps the host's connections; it only reports commits, rollbacks and
        // DBAL savepoint rollbacks / releases, and holds work only for the bundle's write runner.
        $container->setDefinition(AfterCommitQueue::class, (new Definition(AfterCommitQueue::class, [$logger]))
            ->addTag('kernel.reset', ['method' => 'reset'])
            ->addTag('monolog.logger', ['channel' => self::CHANNEL]));
        $boundary = (new Definition(AfterCommitBoundaryListener::class, [new Reference(AfterCommitQueue::class)]))
            ->addTag('kernel.event_listener', ['event' => 'kernel.finish_request', 'method' => 'onFinishRequest', 'priority' => -1024])
            ->addTag('kernel.event_listener', ['event' => 'kernel.terminate', 'method' => 'onBoundary', 'priority' => -1024])
            ->addTag('kernel.event_listener', ['event' => 'console.terminate', 'method' => 'onBoundary', 'priority' => -1024]);
        foreach (['Symfony\Component\Messenger\Event\WorkerMessageHandledEvent', 'Symfony\Component\Messenger\Event\WorkerMessageFailedEvent'] as $event) {
            $boundary->addTag('kernel.event_listener', ['event' => $event, 'method' => 'onBoundary', 'priority' => -1024]);
        }
        $container->setDefinition(AfterCommitBoundaryListener::class, $boundary);
        $container->setDefinition(AfterCommitMiddleware::class, (new Definition(AfterCommitMiddleware::class, [new Reference(AfterCommitQueue::class)]))
            ->addTag('doctrine.middleware'));
        $container->setDefinition(DbalWriteRunner::class, new Definition(DbalWriteRunner::class, [
            new Reference($p . 'write_unit'),
            (new Definition(DoctrineTransactionRunner::class))->setFactory([DoctrineTransactionRunner::class, 'forConnection'])->setArguments([new Reference($p . 'connection'), 1, $logger]),
            new Reference($p . 'connection'),
            new Reference(AfterCommitQueue::class),
        ]));
        $container->setAlias(WriteRunnerInterface::class, DbalWriteRunner::class);
        $container->setDefinition(SchemaListener::class, (new Definition(SchemaListener::class, [new Reference(TableNames::class)]))
            ->addTag('doctrine.event_listener', ['event' => 'loadClassMetadata'])
            ->addTag('doctrine.event_listener', ['event' => 'postGenerateSchema']));
    }

    /**
     * Subject / actor resolvers, voter directory, access checker, guard, voter, audit sink.
     *
     * @param array{subject_resolver: ?string, actor_resolver: ?string, voter_directory: ?string, security: array{access_checker: ?string, allow_unauthenticated: bool, manage_own: bool, roles: array<string, list<string>>}, ui: array{enabled: bool}, audit: array{sink: ?string, log_level: string}} $config
     *
     * @throws InvalidArgumentException
     */
    private static function ports(ContainerBuilder $container, array $config, Reference $logger): void
    {
        $tokens = new Reference('security.token_storage', ContainerInterface::NULL_ON_INVALID_REFERENCE);

        $container->setDefinition(PassThroughSubjectResolver::class, new Definition(PassThroughSubjectResolver::class));
        $container->setAlias(PollSubjectResolverInterface::class, $config['subject_resolver'] ?? PassThroughSubjectResolver::class);
        $container->setDefinition(SecurityActorResolver::class, new Definition(SecurityActorResolver::class, [$tokens]));
        $container->setAlias(PollActorResolverInterface::class, $config['actor_resolver'] ?? SecurityActorResolver::class);
        $container->setDefinition(IdentifierVoterDirectory::class, new Definition(IdentifierVoterDirectory::class));
        $container->setAlias(PollVoterDirectoryInterface::class, $config['voter_directory'] ?? IdentifierVoterDirectory::class);

        $security = $config['security'];
        Requirement::check(
            $security['access_checker'] !== null || !$config['ui']['enabled'],
            'nowo_poll_kit.ui.enabled needs nowo_poll_kit.security.access_checker (deny by default, Q-PK-8): a service id implementing PollAccessCheckerInterface, or "roles" for ConfigurablePollAccessChecker (every user with the role reaches every subject).',
        );
        $container->setDefinition(DenyAllPollAccessChecker::class, new Definition(DenyAllPollAccessChecker::class));
        $container->setDefinition(ConfigurablePollAccessChecker::class, new Definition(ConfigurablePollAccessChecker::class, [
            $security['roles'],
            $security['manage_own'],
            new Reference('security.role_hierarchy', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]));
        $checker = match ($security['access_checker']) {
            null    => DenyAllPollAccessChecker::class,
            'roles' => ConfigurablePollAccessChecker::class,
            default => $security['access_checker'],
        };
        $container->setAlias(PollAccessCheckerInterface::class, $checker);
        $container->setDefinition(PollKitGuard::class, (new Definition(PollKitGuard::class, [
            new Reference(PollAccessCheckerInterface::class),
            new Reference('event_dispatcher'),
            $security['allow_unauthenticated'],
            $tokens,
        ]))->setPublic(true));
        $container->setAlias(PollAccessGateInterface::class, PollKitGuard::class);
        if (class_exists(Voter::class)) {
            $container->setDefinition(PollKitVoter::class, (new Definition(PollKitVoter::class, [new Reference(PollKitGuard::class)]))->addTag('security.voter'));
        }

        $container->setDefinition(PsrLogAuditSink::class, (new Definition(PsrLogAuditSink::class, [$logger, $config['audit']['log_level']]))->addTag('monolog.logger', ['channel' => self::CHANNEL]));
        $container->setAlias(PollAuditSinkInterface::class, $config['audit']['sink'] ?? PsrLogAuditSink::class);
    }

    /**
     * The opt-in pages (contract section 12.2), the view builder and the Twig functions.
     *
     * @param array{security: array{allow_unauthenticated: bool}, ui: array{enabled: bool, route_prefix: string, layout: ?string}, rate_limit: array{vote: ?string}} $config
     *
     * @throws InvalidArgumentException when a package is missing
     */
    private static function ui(ContainerBuilder $container, array $config): void
    {
        $ui = $config['ui'];
        $container->setParameter(CsrfProtectionPass::UI_PARAMETER, $ui['enabled']);
        // Read by the controller's attribute routes (REQ-SF-004), always set so the routes import stays valid while the
        // pages are off: then the kind requirement matches nothing and every page path answers 404.
        $container->setParameter(PollKitController::ROUTE_PREFIX_PARAMETER, $ui['route_prefix']);
        $container->setParameter(PollKitController::KIND_REQUIREMENT_PARAMETER, $ui['enabled'] ? PollKitController::KIND_REQUIREMENT : PollKitController::KIND_DISABLED);
        $twig = class_exists(Environment::class) && interface_exists(FormFactoryInterface::class) && class_exists(ListPage::class) && class_exists(FormKitConfig::class);
        if ($ui['enabled']) {
            Requirement::check(class_exists(Environment::class), 'nowo_poll_kit.ui.enabled needs twig/twig (symfony/twig-bundle).');
            Requirement::check(interface_exists(FormFactoryInterface::class), 'nowo_poll_kit.ui.enabled needs symfony/form.');
            Requirement::check(class_exists(ListPage::class), 'nowo_poll_kit.ui.enabled needs nowo-tech/ui-kit-bundle.');
            Requirement::check(class_exists(FormKitConfig::class), 'nowo_poll_kit.ui.enabled needs nowo-tech/form-kit-bundle.');
            Requirement::check($config['security']['allow_unauthenticated'] || class_exists(SecurityAccessDenied::class), 'nowo_poll_kit.ui.enabled needs symfony/security-bundle.');
        }
        if ($twig) {
            self::twig($container, $config);
        }
        if (!$ui['enabled'] || !$twig) {
            return;
        }
        $container->setDefinition(UiOptions::class, new Definition(UiOptions::class, [$ui['layout'], $config['security']['allow_unauthenticated'], date_default_timezone_get()]));
        $container->setDefinition(PollKitController::class, (new Definition(PollKitController::class, [
            new Reference(PollOperations::class),
            new Reference(PollQueries::class),
            new Reference(PollAccess::class),
            new Reference(PollActorResolverInterface::class),
            new Reference(PollViewBuilder::class),
            new Reference(PollKitSettings::class),
            new Reference('twig'),
            new Reference('form.factory'),
            new Reference(UiOptions::class),
            new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            $config['rate_limit']['vote'] !== null ? new Reference($config['rate_limit']['vote']) : null,
        ]))->setPublic(true)->setAutoconfigured(false)->addTag('controller.service_arguments'));
    }

    /**
     * The console commands.
     */
    private static function commands(ContainerBuilder $container): void
    {
        foreach ([CloseDueCommand::class => 'nowo:poll-kit:close-due', PurgeSubjectCommand::class => 'nowo:poll-kit:purge-subject', VoterForgetCommand::class => 'nowo:poll-kit:voter:forget'] as $class => $name) {
            $container->setDefinition($class, (new Definition($class, [new Reference(PollOperations::class)]))->addTag('console.command', ['command' => $name]));
        }
    }

    /**
     * The view builder, the forms and the Twig functions (Twig, symfony/form, UiKit and FormKit installed).
     *
     * @param array{security: array{allow_unauthenticated: bool}, ui: array{enabled: bool, route_prefix: string, layout: ?string}, rate_limit: array{vote: ?string}} $config
     */
    private static function twig(ContainerBuilder $container, array $config): void
    {
        $ui = $config['ui'];
        $container->setParameter(BridgesPass::TWIG, true);
        foreach ([PollType::class, BallotType::class, PollActionType::class] as $type) {
            $container->setDefinition($type, (new Definition($type))->addTag('form.type'));
        }
        $container->setDefinition(PollViewBuilder::class, new Definition(PollViewBuilder::class, [
            new Reference(PollQueries::class),
            new Reference('form.factory'),
            new Reference('router'),
            new Reference(RelativeTimeInterface::class),
            $ui['enabled'],
        ]));
        $container->setDefinition(PollKitExtension::class, (new Definition(PollKitExtension::class, [
            new Reference(PollQueries::class),
            new Reference(PollViewBuilder::class),
            new Reference(PollActorResolverInterface::class),
            new Reference('request_stack'),
            $config['security']['allow_unauthenticated'],
        ]))->addTag('twig.attribute_extension')->addTag('twig.runtime'));
    }
}
