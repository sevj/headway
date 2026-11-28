<?php

declare(strict_types=1);

namespace Headway\Attribute;

/**
 * Marks a console command as safe to schedule from the screens: it becomes a target that suite admins can
 * put on a schedule, with only the options listed here. An operator never types a command line.
 *
 * Each option is the option's name, or its name mapped to its description:
 * ['source' => ['label' => 'Source', 'choices' => ['erp', 'pim'], 'required' => true], 'dry-run' => ['type' => 'boolean']].
 * Types: string (default), integer, boolean, date, choice (given by choices).
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsSchedulableCommand
{
    /**
     * @param array<int|string, string|array{label?: string, type?: string, required?: bool, default?: string|int|bool|null, choices?: list<string>}> $options
     */
    public function __construct(
        public ?string $label = null,
        public array $options = [],
        public ?string $description = null,
    ) {
    }
}
