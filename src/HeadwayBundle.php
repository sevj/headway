<?php

declare(strict_types=1);

namespace Headway;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class HeadwayBundle extends AbstractBundle
{
    protected string $extensionAlias = 'headway';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('transport')
                    ->info('Messenger transport the scheduler worker sends RunJob messages to.')
                    ->defaultValue('headway_jobs')
                    ->cannotBeEmpty()
                ->end()
                ->scalarNode('timezone')
                    ->info('Default timezone of the jobs that declare none; the host default when null.')
                    ->defaultNull()
                ->end()
            ->end();
    }

    /**
     * @param array{transport: string, timezone: ?string} $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->parameters()
            ->set('headway.transport', $config['transport'])
            ->set('headway.timezone', $config['timezone'] ?? date_default_timezone_get());
    }
}
