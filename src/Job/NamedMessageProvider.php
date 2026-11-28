<?php

declare(strict_types=1);

namespace Headway\Job;

use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\Trigger\MessageProviderInterface;

/**
 * A schedule entry Headway declares itself, with the job id and label it should carry.
 *
 * @internal
 */
final readonly class NamedMessageProvider implements MessageProviderInterface
{
    public function __construct(
        private string $id,
        public string $label,
        public object $message,
        public JobSource $source,
    ) {
    }

    public function getMessages(MessageContext $context): iterable
    {
        yield $this->message;
    }

    public function getId(): string
    {
        return $this->id;
    }
}
