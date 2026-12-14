<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Integration\Kernel;

use Nowo\PollKitBundle\Infrastructure\Symfony\Controller\PollKitController;
use Nowo\PollKitBundle\Infrastructure\Symfony\Ui\PollViewBuilder;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Loader\AttributeServicesLoader;
use Symfony\Component\Routing\RouterInterface;

use function class_exists;
use function implode;
use function str_starts_with;

/**
 * REQ-SF-004: the pages are attribute routes on PollKitController, imported by the host through
 * `@NowoPollKitBundle/Resources/config/routes.php`. The exact route list (name, path, methods, requirements), the
 * `ui.route_prefix` parameter, no match while `ui.enabled` is false, and no route through `routing.controllers` alone
 * (rule 7: the controller is never autoconfigured).
 */
final class RoutesTest extends KernelTestCase
{
    private const UUID = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';

    /**
     * @return array<string, array{path: string, methods: array<string>, controller: mixed, requirements: array<mixed>}>
     */
    private function routes(): array
    {
        $router = $this->container()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        $routes = [];
        foreach ($router->getRouteCollection()->all() as $name => $route) {
            if (str_starts_with($name, 'nowo_poll_kit')) {
                $routes[$name] = ['path' => $route->getPath(), 'methods' => $route->getMethods(), 'controller' => $route->getDefault('_controller'), 'requirements' => $route->getRequirements()];
            }
        }

        return $routes;
    }

    public function testExactRouteList(): void
    {
        $this->boot([], ['ui' => true], 'standard', false);
        $requirements = ['kind' => '[a-z][a-z0-9_.]{0,63}', 'id' => '[^/]{1,191}', 'poll' => self::UUID, 'action' => 'withdraw|open|close|reopen|reset|delete'];
        $expected     = [];
        foreach ([
            'nowo_poll_kit_list'   => ['/polls/{kind}/{id}', ['GET'], 'list'],
            'nowo_poll_kit_create' => ['/polls/{kind}/{id}/new', ['GET', 'POST'], 'create'],
            'nowo_poll_kit_show'   => ['/polls/{kind}/{id}/{poll}', ['GET'], 'show'],
            'nowo_poll_kit_edit'   => ['/polls/{kind}/{id}/{poll}/edit', ['GET', 'POST'], 'edit'],
            'nowo_poll_kit_vote'   => ['/polls/{kind}/{id}/{poll}/vote', ['POST'], 'vote'],
            'nowo_poll_kit_action' => ['/polls/{kind}/{id}/{poll}/{action}', ['GET', 'POST'], 'action'],
        ] as $name => [$path, $methods, $method]) {
            $expected[$name] = ['path' => $path, 'methods' => $methods, 'controller' => PollKitController::class . '::' . $method, 'requirements' => $requirements];
        }
        self::assertSame($expected, $this->routes());
        self::assertSame(PollKitController::ACTION_REQUIREMENT, implode('|', PollViewBuilder::ACTIONS));
    }

    public function testRoutePrefix(): void
    {
        $this->boot(['ui' => ['route_prefix' => '/app/votes']], ['ui' => true], 'standard', false);
        $router = $this->container()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        self::assertSame('/app/votes/app.plan/plan-1/new', $router->generate(PollViewBuilder::ROUTE_CREATE, ['kind' => 'app.plan', 'id' => 'plan-1']));
        self::assertSame(PollViewBuilder::ROUTE_LIST, $router->match('/app/votes/app.plan/plan-1')['_route'] ?? null);
    }

    public function testPagesOffMatchNothing(): void
    {
        $this->boot([], ['twig' => true, 'security' => true], 'standard', false);
        self::assertSame(PollKitController::KIND_DISABLED, $this->routes()['nowo_poll_kit_show']['requirements']['kind'] ?? null);
        self::assertFalse($this->container()->has(PollKitController::class), 'no controller without ui.enabled');
        $router = $this->container()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        foreach (['/polls/app.plan/plan-1', '/polls/app.plan/plan-1/new', '/polls/app.plan/plan-1/01a2c3d4-0000-7000-8000-000000000000'] as $path) {
            try {
                $router->match($path);
                self::fail($path . ' must not match');
            } catch (ResourceNotFoundException) {
            }
        }
    }

    public function testControllersOnlyRoutingHasNoBundleRoute(): void
    {
        if (!class_exists(AttributeServicesLoader::class)) {
            self::markTestSkipped('routing.controllers needs Symfony 7.3+.');
        }
        $this->boot([], ['ui' => true, 'routing_controllers' => true], 'standard', false);
        self::assertTrue($this->container()->has(PollKitController::class));
        self::assertSame([], $this->routes());
    }
}
