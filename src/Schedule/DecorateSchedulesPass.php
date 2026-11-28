<?php

declare(strict_types=1);

namespace Headway\Schedule;

use Headway\Job\JobCatalog;
use Headway\Job\JobDescriber;
use Headway\Job\PolicyResolver;
use Symfony\Component\DependencyInjection\Argument\ServiceLocatorArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Runs after Symfony's AddScheduleMessengerPass, which builds the schedules declared with attributes.
 *
 * @internal
 */
final class DecorateSchedulesPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(JobCatalog::class)) {
            return;
        }

        /** @var 'all'|list<string> $wanted */
        $wanted = $container->getParameter('headway.host_schedules');
        $product = $container->getParameter('headway.product_schedule');

        $providers = [];
        foreach ($container->findTaggedServiceIds('scheduler.schedule_provider') as $id => $tags) {
            $name = \is_array($tags[0] ?? null) ? ($tags[0]['name'] ?? null) : null;
            if (!\is_string($name) || ($name !== $product && 'all' !== $wanted && !\in_array($name, $wanted, true))) {
                continue;
            }

            $decorator = 'headway.schedule.'.$name;
            $container->setDefinition($decorator, (new Definition(HostScheduleDecorator::class, [
                new Reference($decorator.'.inner'),
                $name,
                new Reference(Planner::class),
                new Reference(JobDescriber::class),
                new Reference('headway.state_pool'),
                new Reference('headway.lock_factory', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                new Reference(PolicyResolver::class),
                '%kernel.environment%',
            ]))->setDecoratedService($id)->addTag('headway.refreshable_schedule'));
            $providers[$name] = new Reference($decorator.'.inner');
        }

        $container->getDefinition(JobCatalog::class)
            ->setArgument(0, new ServiceLocatorArgument($providers))
            ->setArgument(1, array_keys($providers));
        if ($container->hasDefinition(HeartbeatListener::class)) {
            $container->getDefinition(HeartbeatListener::class)->setArgument(2, array_keys($providers));
        }
    }
}
