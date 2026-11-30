<?php

declare(strict_types=1);

namespace Headway\Schedule;

use Headway\Attribute\AsSchedulableCommand;
use Headway\Job\HostCommandTargets;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Reads #[AsSchedulableCommand] on the application's commands, at compile time only.
 *
 * @internal
 */
final class SchedulableCommandsPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(HostCommandTargets::class)) {
            return;
        }

        $commands = [];
        foreach ($container->findTaggedServiceIds('console.command') as $id => $tags) {
            $class = $container->getDefinition($id)->getClass();
            if (null === $class || null === $reflection = $container->getReflectionClass($class, false)) {
                continue;
            }
            $schedulable = ($reflection->getAttributes(AsSchedulableCommand::class)[0] ?? null)?->newInstance();
            if (null === $schedulable) {
                continue;
            }

            $tag = \is_array($tags[0] ?? null) ? $tags[0] : [];
            $name = \is_string($tag['command'] ?? null) ? $tag['command'] : (($reflection->getAttributes(AsCommand::class)[0] ?? null)?->newInstance()->name ?? null);
            $name = \is_string($name) ? explode('|', $name)[0] : null;
            if (null === $name || '' === $name) {
                continue;
            }

            $options = [];
            foreach ($schedulable->options as $key => $option) {
                if (\is_int($key)) {
                    if (!\is_string($option)) {
                        continue;
                    }
                    $optionName = $option;
                    $spec = [];
                } else {
                    $optionName = $key;
                    $spec = \is_array($option) ? $option : [];
                }
                $choices = $spec['choices'] ?? [];
                $options[$optionName] = [
                    'label' => $spec['label'] ?? $optionName,
                    'type' => $spec['type'] ?? ([] === $choices ? 'string' : 'choice'),
                    'required' => $spec['required'] ?? false,
                    'default' => $spec['default'] ?? null,
                    'choices' => $choices,
                ];
            }

            $commands[] = ['class' => $reflection->getName(), 'name' => $name, 'label' => $schedulable->label ?? $name, 'description' => $schedulable->description, 'options' => $options];
        }

        $container->getDefinition(HostCommandTargets::class)->setArgument(0, $commands);
    }
}
