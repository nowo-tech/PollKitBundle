<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Integration\Kernel;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Nowo\AuditKitBundle\ActionLog\ActionLogRecorderInterface;
use Nowo\FormKitBundle\NowoFormKitBundle;
use Nowo\PollKitBundle\Infrastructure\Symfony\Event\PollKitEvents;
use Nowo\PollKitBundle\NowoPollKitBundle;
use Nowo\PollKitBundle\Tests\Fixtures\Application\MapSubjectResolver;
use Nowo\PollKitBundle\Tests\Fixtures\Application\RecordingAuditSink;
use Nowo\PollKitBundle\Tests\Fixtures\Host\AccessListener;
use Nowo\PollKitBundle\Tests\Fixtures\Host\PlanAccessChecker;
use Nowo\PollKitBundle\Tests\Fixtures\Kernel\RecordPagesPass;
use Nowo\PollKitBundle\Tests\Fixtures\Kernel\TwigFormPass;
use Nowo\PollKitBundle\Tests\Support\TestDatabase;
use Nowo\RelativeTimeBundle\NowoRelativeTimeBundle;
use Nowo\UiKitBundle\NowoUiKitBundle;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\UX\TwigComponent\TwigComponentBundle;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;

use function array_replace_recursive;
use function dirname;
use function md5;
use function serialize;
use function sys_get_temp_dir;

/**
 * Kernel of the integration tests: FrameworkBundle, DoctrineBundle and the bundle; with `ui` also SecurityBundle
 * (http_basic, in-memory users), TwigBundle, UiKit, FormKit, UX Twig Component and RelativeTime, and the pages' routes.
 * The clock is a MockClock (2026-12-13 10:00 UTC) aliased as `clock`.
 *
 * Host kinds (REQ-ARCH-001): `standard` = default connection, attribute mapping, role checker; `ddd` = a second
 * connection `polls` with its entity manager, XML mapping, the host's plan checker and subject resolver.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    /** Users of the `ui` firewall (password `x`). */
    public const USERS = [
        'owner' => ['ROLE_ADMIN'],
        'alice' => ['ROLE_USER'],
        'bob'   => ['ROLE_USER'],
        'carol' => ['ROLE_VIEWER'],
    ];

    /**
     * @param array<string, mixed> $bundleConfig `nowo_poll_kit` configuration (merged over the host defaults)
     * @param array<string, bool> $features ui, security (SecurityBundle only), record_pages (page contract), routing_controllers (REQ-SF-004 rule 7), no_csrf, auditkit (synthetic recorder), no_relative_time, no_component, rate_limit, no_debug (worker memory test)
     * @param 'ddd'|'standard' $host
     */
    public function __construct(
        private readonly array $bundleConfig = [],
        private readonly array $features = [],
        private readonly string $host = 'standard',
    ) {
        parent::__construct('test', !($features['no_debug'] ?? false));
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();
        if ($this->feature('security') || $this->feature('ui')) {
            yield new SecurityBundle();
        }
        if ($this->feature('ui') || $this->feature('twig')) {
            yield new TwigBundle();
            yield new TwigExtraBundle();
            yield new NowoUiKitBundle();
            yield new NowoFormKitBundle();
            if (!$this->feature('no_component')) {
                yield new TwigComponentBundle();
            }
            if (!$this->feature('no_relative_time')) {
                yield new NowoRelativeTimeBundle();
            }
        }
        yield new NowoPollKitBundle();
    }

    public function getProjectDir(): string
    {
        return dirname(__DIR__, 3);
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir() . '/nowo-poll-kit-kernel/' . $this->id() . '/cache';
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir() . '/nowo-poll-kit-kernel/' . $this->id() . '/log';
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        if ($this->feature('routing_controllers')) {
            // REQ-SF-004 rule 7: a host whose routing is only the autoconfigured controllers gets no bundle route.
            $routes->import('routing.controllers', 'routing.controllers');

            return;
        }
        $routes->import('@NowoPollKitBundle/Resources/config/routes.php');
        if ($this->feature('ui') || $this->feature('twig')) {
            $routes->add('host_page', '/host/{kind}/{id}')->controller(HostPageController::class);
        }
    }

    protected function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new TwigFormPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 100);
        if ($this->feature('record_pages')) {
            $container->addCompilerPass(new RecordPagesPass());
        }
        $container->register('clock', MockClock::class)->setArguments(['2026-12-13 10:00:00', 'UTC'])->setPublic(true);
        $container->register('logger', NullLogger::class)->setPublic(true);
        $container->register('test.audit', RecordingAuditSink::class)->setPublic(true);
        $container->register('test.access_listener', AccessListener::class)->setPublic(true)
            ->addTag('kernel.event_listener', ['event' => PollKitEvents::ACCESS_CHECK, 'method' => 'onAccessCheck']);
        $container->register('test.plan_checker', PlanAccessChecker::class);
        $container->register('test.subject_resolver', MapSubjectResolver::class)->setArguments([['app.plan:gone']])->setPublic(true);
        if ($this->feature('auditkit')) {
            $container->register(ActionLogRecorderInterface::class)->setSynthetic(true)->setPublic(true);
        }
        if ($this->feature('ui') || $this->feature('twig')) {
            $container->register(HostPageController::class, HostPageController::class)->setAutowired(true)->setPublic(true)->addTag('controller.service_arguments');
        }
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'test'                  => true,
            'secret'                => 'poll-kit-test',
            'http_method_override'  => false,
            'handle_all_throwables' => true,
            'php_errors'            => ['log' => true],
            'translator'            => ['fallbacks' => ['en']],
            'cache'                 => ['app' => 'cache.adapter.array'],
        ]);
        $url = TestDatabase::url();
        $container->extension('doctrine', $this->host === 'ddd'
            ? [
                'dbal' => ['default_connection' => 'default', 'connections' => ['default' => ['url' => $url], 'polls' => ['url' => $url]]],
                'orm'  => ['default_entity_manager' => 'default', 'entity_managers' => [
                    'default' => ['connection' => 'default'],
                    'polls'   => ['connection' => 'polls'],
                ]],
            ]
            : ['dbal' => ['url' => $url], 'orm' => ['entity_managers' => ['default' => ['connection' => 'default']]]]);
        $ui = $this->feature('ui') || $this->feature('twig');
        if ($ui) {
            $container->extension('framework', [
                'router'          => ['utf8' => true],
                'session'         => ['storage_factory_id' => 'session.storage.factory.mock_file'],
                'csrf_protection' => true,
                'form'            => $this->feature('no_csrf') ? ['csrf_protection' => false] : true,
                'validation'      => true,
                'property_access' => true,
                'rate_limiter'    => $this->feature('rate_limit') ? ['poll_vote' => ['policy' => 'fixed_window', 'limit' => 1, 'interval' => '1 minute', 'cache_pool' => 'cache.poll_limiter']] : false,
                'cache'           => ['pools' => ['cache.poll_limiter' => ['adapter' => 'cache.adapter.filesystem']]],
            ]);
            $container->extension('twig', ['strict_variables' => true]);
            if (!$this->feature('no_component')) {
                // ux-twig-component 2.x/3.x requires `defaults` (the Flex recipe writes it in a host).
                $container->extension('twig_component', ['anonymous_template_directory' => 'components/', 'defaults' => ['App\\Twig\\Components\\' => 'components/']]);
            }
        }
        if ($ui || $this->feature('security')) {
            $users = [];
            foreach (self::USERS as $name => $roles) {
                $users[$name] = ['password' => 'x', 'roles' => $roles];
            }
            $container->extension('security', [
                'password_hashers' => [InMemoryUser::class => 'plaintext'],
                'providers'        => ['memory' => ['memory' => ['users' => $users]]],
                'role_hierarchy'   => ['ROLE_ADMIN' => ['ROLE_USER']],
                'firewalls'        => ['main' => ['lazy' => true, 'provider' => 'memory', 'http_basic' => true]],
            ]);
        }
        $defaults = ['audit' => ['auditkit' => $this->feature('auditkit')]];
        if ($this->feature('ui')) {
            $defaults['ui'] = ['enabled' => true];
        }
        if ($this->feature('rate_limit')) {
            $defaults['rate_limit'] = ['vote' => 'limiter.poll_vote'];
        }
        $defaults += $this->host === 'ddd'
            ? [
                'connection'       => 'polls',
                'subject_resolver' => 'test.subject_resolver',
                'doctrine'         => ['entity_manager' => 'polls', 'mapping' => 'xml'],
                'security'         => ['access_checker' => 'test.plan_checker'],
            ]
            : ['doctrine' => ['mapping' => 'attribute'], 'security' => ['access_checker' => 'roles']];
        $container->extension('nowo_poll_kit', array_replace_recursive($defaults, $this->bundleConfig));
    }

    private function feature(string $name): bool
    {
        return $this->features[$name] ?? false;
    }

    private function id(): string
    {
        return md5(serialize([$this->bundleConfig, $this->features, $this->host, TestDatabase::url()]));
    }
}
