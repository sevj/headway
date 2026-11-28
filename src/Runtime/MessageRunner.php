<?php

declare(strict_types=1);

namespace Headway\Runtime;

use Headway\Execution\Outcome;
use Symfony\Component\Console\Exception\RunCommandFailedException;
use Symfony\Component\Console\Messenger\RunCommandContext;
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
        private int $outputLines = 50,
    ) {
    }

    public function run(string $schedule, RecurringMessage $message, \DateTimeImmutable $scheduledAt): Outcome
    {
        $context = new MessageContext($schedule, $message->getId(), $message->getTrigger(), $scheduledAt);
        $outputs = [];
        $exitCode = null;

        foreach ($message->getMessages($context) as $item) {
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
