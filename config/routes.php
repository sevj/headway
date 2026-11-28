<?php

declare(strict_types=1);

use Headway\Dashboard\DashboardController;
use Switchyard\Ui\Asset\AssetController;
use Switchyard\Ui\Asset\AssetRoutes;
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

    $routes->add(AssetRoutes::NAME, '/switchyard/headway/assets/{package}/{file}')
        ->controller(AssetController::class)
        ->requirements(['package' => '[a-z0-9_-]+', 'file' => '[A-Za-z0-9_-]+(/[A-Za-z0-9_.-]+)*\.(css|js|woff2|svg|png)'])
        ->methods(['GET']);
};
