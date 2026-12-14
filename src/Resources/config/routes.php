<?php

declare(strict_types=1);

use Nowo\PollKitBundle\Infrastructure\Symfony\Controller\PollKitController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The opt-in pages (REQ-SF-004): the attribute routes of PollKitController, under `ui.route_prefix` (default `/polls`).
 * Import it from the host (config/routes/nowo_poll_kit.yaml):
 *
 *     nowo_poll_kit:
 *         resource: '@NowoPollKitBundle/Resources/config/routes.php'
 *
 * While `ui.enabled` is false the routes exist but match nothing (every page path answers 404).
 */
return static function (RoutingConfigurator $routes): void {
    $routes->import(PollKitController::class, 'attribute');
};
