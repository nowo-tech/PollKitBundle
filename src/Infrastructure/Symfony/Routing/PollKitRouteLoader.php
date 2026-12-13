<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\Routing;

use Nowo\PollKitBundle\Infrastructure\Symfony\Controller\PollKitController;
use Nowo\PollKitBundle\Infrastructure\Symfony\Ui\PollViewBuilder;
use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

use function implode;
use function rtrim;

/**
 * The routes of the opt-in pages (contract section 12.2) under `ui.route_prefix` (default `/polls`):
 * `{prefix}/{kind}/{id}` (list), `/new`, `/{poll}` (show), `/{poll}/edit`, `/{poll}/vote` and `/{poll}/{action}`
 * (withdraw, open, close, reopen, reset, delete: GET confirmation page, POST). The poll is always addressed under its
 * subject, so a poll id under another subject is not found. Import with `resource: . type: nowo_poll_kit`; without
 * `ui.enabled` the loader returns no route.
 */
final class PollKitRouteLoader extends Loader
{
    /** Loader type. */
    public const TYPE = 'nowo_poll_kit';

    /** Pages: name => [path suffix, controller method, methods]. */
    private const PAGES = [
        PollViewBuilder::ROUTE_LIST   => ['', 'list', ['GET']],
        PollViewBuilder::ROUTE_CREATE => ['/new', 'create', ['GET', 'POST']],
        PollViewBuilder::ROUTE_SHOW   => ['/{poll}', 'show', ['GET']],
        PollViewBuilder::ROUTE_EDIT   => ['/{poll}/edit', 'edit', ['GET', 'POST']],
        PollViewBuilder::ROUTE_VOTE   => ['/{poll}/vote', 'vote', ['POST']],
        PollViewBuilder::ROUTE_ACTION => ['/{poll}/{action}', 'action', ['GET', 'POST']],
    ];

    /**
     * @param string|null $prefix the route prefix, null when the UI is off
     */
    public function __construct(private readonly ?string $prefix = null, ?string $env = null)
    {
        parent::__construct($env);
    }

    /**
     * {@inheritDoc}
     */
    public function load(mixed $resource, ?string $type = null): RouteCollection
    {
        $routes = new RouteCollection();
        if ($this->prefix === null) {
            return $routes;
        }
        $base         = rtrim($this->prefix, '/') . '/{kind}/{id}';
        $requirements = [
            'kind'   => '[a-z][a-z0-9_.]{0,63}',
            'id'     => '[^/]{1,191}',
            'poll'   => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}',
            'action' => implode('|', PollViewBuilder::ACTIONS),
        ];
        foreach (self::PAGES as $name => [$suffix, $method, $methods]) {
            $routes->add($name, new Route($base . $suffix, ['_controller' => PollKitController::class . '::' . $method], $requirements, [], '', [], $methods));
        }

        return $routes;
    }

    /**
     * {@inheritDoc}
     */
    public function supports(mixed $resource, ?string $type = null): bool
    {
        return $type === self::TYPE;
    }
}
