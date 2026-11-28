<?php

declare(strict_types=1);

namespace Headway\Runtime;

use Headway\Execution\Outcome;
use Headway\Job\HostCommandTargets;
use Headway\Job\StartTarget;
use Headway\Job\TargetRegistry;
use Switchyard\Contracts\Reference\ObjectReference;
use Symfony\Component\Console\Exception\RunCommandFailedException;
use Symfony\Component\Console\Messenger\RunCommandContext;
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Message\RedispatchMessage;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\RecurringMessage;

/**
 * Runs the messages of a schedule entry in the current process and turns what happens into an outcome.
 *
 * @internal
 */
final readonly class MessageRunner
{
    public function __construct(
        private MessageBusInterface $bus,
        private TargetRegistry $targets = new TargetRegistry(),
        private int $outputLines = 50,
        private HostCommandTargets $commands = new HostCommandTargets(),
    ) {
    }

    /**
     * @param array<string, mixed> $parameters set at "run now"; a target job's own parameters fill the gaps
     */
    public function run(string $executionId, string $schedule, RecurringMessage $message, \DateTimeImmutable $scheduledAt, array $parameters = []): Outcome
    {
        $context = new MessageContext($schedule, $message->getId(), $message->getTrigger(), $scheduledAt);
        $outputs = [];
        $exitCode = null;

        foreach ($message->getMessages($context) as $item) {
            if ($item instanceof StartTarget) {
                try {
                    $input = $this->commands->input($item->targetId, [...$item->parameters, ...$parameters]);
                } catch (\InvalidArgumentException $error) {
                    return Outcome::failure($error);
                }
                if (null === $input) {
                    return $this->start($executionId, $item, $parameters);
                }
                $item = new RunCommandMessage($input);
            }

            $envelope = $item instanceof RedispatchMessage ? Envelope::wrap($item->envelope) : Envelope::wrap($item);
            try {
                $result = $this->bus->dispatch($envelope->with(new ReceivedStamp('headway')))->last(HandledStamp::class)?->getResult();
            } catch (HandlerFailedException $failure) {
                $error = $failure->getWrappedExceptions()[array_key_first($failure->getWrappedExceptions())] ?? $failure;

                return $this->failure($error, $outputs);
            } catch (\Throwable $error) {
                return $this->failure($error, $outputs);
            }

            if ($result instanceof RunCommandContext) {
                $exitCode = $result->exitCode;
                $outputs[] = $result->output;
            } elseif (\is_string($result) || $result instanceof \Stringable) {
                $outputs[] = (string) $result;
            }
        }

        return new Outcome(true, $exitCode, $this->tail($outputs));
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function start(string $executionId, StartTarget $target, array $parameters): Outcome
    {
        $merged = $target->parameters;
        foreach ($parameters as $name => $value) {
            if (null === $value || \is_string($value) || \is_int($value) || \is_bool($value)) {
                $merged[$name] = $value;
            }
        }

        try {
            $started = $this->targets->start($target->targetId, $merged, new ObjectReference('headway', 'execution', $executionId));
        } catch (\Throwable $error) {
            return Outcome::failure($error);
        }

        return null === $started ? new Outcome(true) : Outcome::started((string) $started);
    }

    /**
     * @param list<string> $outputs
     */
    private function failure(\Throwable $error, array $outputs): Outcome
    {
        if ($error instanceof RunCommandFailedException) {
            $outputs[] = $error->context->output;

            return Outcome::failure($error->getPrevious() ?? $error, $error->context->exitCode, $this->tail($outputs));
        }

        return Outcome::failure($error, null, $this->tail($outputs));
    }

    /**
     * @param list<string> $outputs
     */
    private function tail(array $outputs): ?string
    {
        $text = trim(implode("\n", $outputs));
        if ('' === $text) {
            return null;
        }

        $lines = preg_split('/\R/', $text) ?: [];

        return implode("\n", \array_slice($lines, -$this->outputLines));
    }
}
