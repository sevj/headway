<?php

declare(strict_types=1);

use Headway\Dashboard\DashboardController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The back office, under the suite's prefix. Import it from the application:
 *
 *     # config/routes/headway.yaml
 *     headway:
 *         resource: '@HeadwayBundle/config/routes.php'
 */
return static function (RoutingConfigurator $routes): void {
    $routes->import(DashboardController::class, 'attribute')->prefix('/switchyard/headway');
    $routes->import('.', 'switchyard_ui')->prefix('/switchyard/headway');
};
