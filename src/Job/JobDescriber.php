<?php

declare(strict_types=1);

namespace Headway\Job;

use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Message\RedispatchMessage;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\Messenger\ServiceCallMessage;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Trigger\StaticMessageProvider;

/**
 * Gives a recurring message a job id that survives schedule changes: Symfony's own id hashes the trigger.
 *
 * @internal
 */
final readonly class JobDescriber
{
    /**
     * Headway's own tasks, named like the products' ones ("Prune old runs") instead of by their command.
     * Their job id stays "command:…", so their history does not move.
     */
    private const array OWN_TASKS = [
        'headway:detect' => 'Follow the runs',
        'headway:prune' => 'Prune the history',
    ];

    /**
     * @param array<string, string> $aliases job ids the application pins, keyed by the id Headway would give
     */
    public function __construct(
        private string $productSchedule = 'headway',
        private array $aliases = [],
    ) {
    }

    public function describe(string $schedule, RecurringMessage $message): Job
    {
        $provider = $message->getProvider();
        $source = $schedule === $this->productSchedule ? JobSource::Product : JobSource::Code;

        if ($provider instanceof NamedMessageProvider) {
            $named = $provider->message;

            return new Job(
                $provider->getId(),
                $schedule,
                $provider->source,
                $provider->label,
                $message->getTrigger(),
                command: $named instanceof RunCommandMessage ? $named->input : null,
                targetId: $named instanceof StartTarget ? $named->targetId : null,
                parameters: $named instanceof StartTarget ? $named->parameters : [],
            );
        }

        if (!$provider instanceof StaticMessageProvider) {
            $id = 'provider:'.$provider::class.':'.$provider->getId();

            return new Job($id, $schedule, $source, $provider::class, $message->getTrigger());
        }

        $context = new MessageContext($schedule, $message->getId(), $message->getTrigger(), new \DateTimeImmutable());
        $first = null;
        foreach ($provider->getMessages($context) as $first) {
            break;
        }

        $transports = [];
        if ($first instanceof RedispatchMessage) {
            $transports = array_values((array) $first->transportNames);
            $first = $first->envelope;
        }
        if ($first instanceof Envelope) {
            $first = $first->getMessage();
        }

        [$id, $label] = match (true) {
            $first instanceof RunCommandMessage => ['command:'.$first->input, self::OWN_TASKS[$first->input] ?? $first->input],
            $first instanceof ServiceCallMessage => ['service:'.$first->getServiceId().'::'.$first->getMethod(), $first->getServiceId().'::'.$first->getMethod()],
            default => ['message:'.get_debug_type($first).':'.$provider->getId(), get_debug_type($first)],
        };

        $inline = JobSource::Product === $source && $first instanceof RunCommandMessage && str_starts_with($first->input, 'headway:');

        return new Job($this->aliases[$id] ?? $id, $schedule, $source, $label, $message->getTrigger(), $transports, $inline, $first instanceof RunCommandMessage ? $first->input : null);
    }
}
