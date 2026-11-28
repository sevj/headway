<?php

declare(strict_types=1);

namespace Headway\Tests\Fixtures;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Headway\HeadwayBundle;
use Headway\Tests\Fixtures\App\Cleanup;
use Headway\Tests\Fixtures\App\FakeProduct;
use Headway\Tests\Fixtures\App\FakeSuiteProduct;
use Headway\Tests\Fixtures\App\ImportCommand;
use Headway\Tests\Fixtures\App\ReindexCommand;
use Switchyard\Kit\SwitchyardKitBundle;
use Switchyard\Ui\SwitchyardUiBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

class TestKernel extends Kernel
{
    use MicroKernelTrait;

    private mixed $exceptionHandlerBeforeBoot = null;

    private bool $restoresExceptionHandler = false;

    public function boot(): void
    {
        if (!$this->booted) {
            $this->exceptionHandlerBeforeBoot = self::currentExceptionHandler();
            $this->restoresExceptionHandler = true;
        }

        parent::boot();
    }

    public function shutdown(): void
    {
        parent::shutdown();

        if (!$this->restoresExceptionHandler) {
            return;
        }

        $this->restoresExceptionHandler = false;
        for ($i = 0; $i < 5 && self::currentExceptionHandler() !== $this->exceptionHandlerBeforeBoot; ++$i) {
            restore_exception_handler();
        }
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new SwitchyardUiBundle();
        yield new SwitchyardKitBundle();
        yield new HeadwayBundle();
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/headway-tests/cache/'.$this->environment;
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/headway-tests/log';
    }

    private static function currentExceptionHandler(): mixed
    {
        $handler = set_exception_handler(null);
        restore_exception_handler();

        return $handler;
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(\dirname(__DIR__, 2).'/config/routes.php');
        $routes->import('.', 'switchyard');
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'test' => true,
            'secret' => 'test',
            'http_method_override' => false,
            'lock' => 'flock://'.sys_get_temp_dir().'/headway-tests/locks',
            'messenger' => ['transports' => ['headway_jobs' => 'in-memory://', 'cleanup' => 'in-memory://']],
            'router' => ['utf8' => true],
            'default_locale' => 'en',
            'translator' => ['fallbacks' => ['en']],
        ]);
        $container->extension('twig', ['strict_variables' => true]);
        $container->extension('headway', [
            'connection' => 'headway.test_connection',
            'jobs' => ['command:app:import --source=erp' => ['max_duration' => 600]],
        ]);

        $services = $container->services()->defaults()->autowire()->autoconfigure();
        $services->set('headway.test_connection', Connection::class)
            ->factory([DriverManager::class, 'getConnection'])
            ->args([['driver' => 'pdo_sqlite', 'path' => sys_get_temp_dir().'/headway-tests/headway.sqlite']])
            ->public();
        $services->set(ImportCommand::class);
        $services->set(Cleanup::class);
        $services->set(FakeProduct::class);
        $services->set(FakeSuiteProduct::class);
        $services->set(ReindexCommand::class);
    }
}
