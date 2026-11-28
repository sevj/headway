<?php

declare(strict_types=1);

namespace Headway\Tests\Fixtures;

use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * The test application with the Security component: a firewall on /switchyard and in-memory users
 * holding the suite roles, as a host protects the back office.
 */
final class SecuredTestKernel extends TestKernel
{
    public function registerBundles(): iterable
    {
        yield from parent::registerBundles();
        yield new SecurityBundle();
    }

    public function getCacheDir(): string
    {
        return parent::getCacheDir().'-secured';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        parent::configureContainer($container);
        $container->extension('security', [
            'password_hashers' => ['Symfony\Component\Security\Core\User\InMemoryUser' => 'plaintext'],
            'providers' => ['users' => ['memory' => ['users' => [
                'admin@demo.test' => ['password' => 'admin', 'roles' => ['ROLE_SWITCHYARD_ADMIN']],
                'ops@demo.test' => ['password' => 'ops', 'roles' => ['ROLE_HEADWAY_OPERATOR']],
                'viewer@demo.test' => ['password' => 'viewer', 'roles' => ['ROLE_HEADWAY_VIEWER']],
                'other@demo.test' => ['password' => 'other', 'roles' => ['ROLE_FLUXX_VIEWER']],
            ]]]],
            'firewalls' => ['main' => ['pattern' => '^/switchyard', 'http_basic' => null, 'provider' => 'users']],
            'access_control' => [['path' => '^/switchyard', 'roles' => 'IS_AUTHENTICATED_FULLY']],
        ]);
    }
}
