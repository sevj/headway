<?php

declare(strict_types=1);

namespace Headway\Job;

use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Schedule\ParameterType;
use Switchyard\Contracts\Schedule\SchedulableTarget;
use Switchyard\Contracts\Schedule\SchedulableTargetProviderInterface;
use Switchyard\Contracts\Schedule\TargetParameter;
use Switchyard\Contracts\Schedule\TargetStatus;

/**
 * The application's commands marked #[AsSchedulableCommand], as targets. Headway runs them itself, in
 * the job worker, so their output and exit code are recorded like a command from the code.
 *
 * @internal
 *
 * @phpstan-type Command array{class?: string, name: string, label: string, description: ?string, options: array<string, array{label: string, type: string, required: bool, default: string|int|bool|null, choices: list<string>}>}
 */
final readonly class HostCommandTargets implements SchedulableTargetProviderInterface
{
    public const string PREFIX = 'app.command.';

    /**
     * @param list<Command> $commands
     */
    public function __construct(
        private array $commands = [],
    ) {
    }

    public function targets(): array
    {
        $targets = [];
        foreach ($this->commands as $command) {
            $parameters = [];
            foreach ($command['options'] as $name => $option) {
                $parameters[] = new TargetParameter($name, $option['label'], ParameterType::tryFrom($option['type']) ?? ParameterType::String, $option['required'], $option['default'], $option['choices']);
            }
            $targets[] = new SchedulableTarget(self::PREFIX.$command['name'], $command['label'], $parameters, null, $command['description']);
        }

        return $targets;
    }

    /**
     * The targets that run the command of $class: what a #[Link] on that class starts from.
     *
     * @return list<string>
     */
    public function targetsOf(string $class): array
    {
        $targets = [];
        foreach ($this->commands as $command) {
            if ($class === ($command['class'] ?? null)) {
                $targets[] = self::PREFIX.$command['name'];
            }
        }

        return $targets;
    }

    /**
     * The command line that runs a target with its parameters, or null when the target is not one of
     * the application's commands.
     *
     * @param array<string, mixed> $parameters
     */
    public function input(string $targetId, array $parameters): ?string
    {
        foreach ($this->commands as $command) {
            if (self::PREFIX.$command['name'] !== $targetId) {
                continue;
            }

            $input = $command['name'];
            foreach ($command['options'] as $name => $option) {
                $value = $parameters[$name] ?? $option['default'];
                if (null === $value || '' === $value) {
                    if ($option['required']) {
                        throw new \InvalidArgumentException(\sprintf('The "%s" option of %s is required.', $name, $command['name']));
                    }
                    continue;
                }
                $part = $this->option($command['name'], $name, $option, $value);
                if ('' !== $part) {
                    $input .= ' '.$part;
                }
            }

            return $input;
        }

        return null;
    }

    public function start(string $targetId, array $parameters, ObjectReference $cause): ?ObjectReference
    {
        throw new \LogicException('Headway runs the application\'s commands itself.');
    }

    public function status(ObjectReference $started): ?TargetStatus
    {
        return null;
    }

    /**
     * @param array{label: string, type: string, required: bool, default: string|int|bool|null, choices: list<string>} $option
     */
    private function option(string $command, string $name, array $option, mixed $value): string
    {
        if ('boolean' === $option['type']) {
            return \in_array($value, [true, 1, '1', 'true', 'yes', 'on'], true) ? '--'.$name : '';
        }
        if (!\is_scalar($value)) {
            throw new \InvalidArgumentException(\sprintf('The "%s" option of %s takes a single value.', $name, $command));
        }
        $value = (string) $value;
        if ([] !== $option['choices'] && !\in_array($value, $option['choices'], true)) {
            throw new \InvalidArgumentException(\sprintf('The "%s" option of %s takes one of %s.', $name, $command, implode(', ', $option['choices'])));
        }
        if ('integer' === $option['type'] && 1 !== preg_match('/^-?\d+$/', $value)) {
            throw new \InvalidArgumentException(\sprintf('The "%s" option of %s takes a whole number.', $name, $command));
        }
        if ('date' === $option['type'] && false === \DateTimeImmutable::createFromFormat('!Y-m-d', $value)) {
            throw new \InvalidArgumentException(\sprintf('The "%s" option of %s takes a date (YYYY-MM-DD).', $name, $command));
        }

        return '--'.$name.'="'.addcslashes($value, '"\\').'"';
    }
}
