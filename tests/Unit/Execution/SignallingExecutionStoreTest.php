<?php

declare(strict_types=1);

namespace Headway\Tests\Unit\Execution;

use Headway\Execution\Outcome;
use Headway\Execution\SignallingExecutionStore;
use Headway\Execution\Trigger;
use Headway\Job\JobCatalog;
use Headway\Job\JobDescriber;
use Headway\Tests\Unit\StorageTestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Switchyard\Contracts\Signal\SignalEvent;
use Symfony\Component\DependencyInjection\ServiceLocator;

final class SignallingExecutionStoreTest extends StorageTestCase
{
    /**
     * @var list<SignalEvent>
     */
    private array $signals = [];

    private SignallingExecutionStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signals = [];
        $events = new class(function (SignalEvent $signal): void {
            $this->signals[] = $signal;
        }) implements EventDispatcherInterface {
            /**
             * @param \Closure(SignalEvent): void $heard
             */
            public function __construct(private readonly \Closure $heard)
            {
            }

            public function dispatch(object $event): object
            {
                if ($event instanceof SignalEvent) {
                    ($this->heard)($event);
                }

                return $event;
            }
        };
        $this->store = new SignallingExecutionStore($this->storage, $events, new JobCatalog(new ServiceLocator([]), [], new JobDescriber()));
    }

    public function testAFailedRunIsASignalOnItsJob(): void
    {
        $id = $this->store->enqueue('command:app:import', 'default', Trigger::Schedule, $this->at('-1 minute'));
        $this->store->start($id, 'web-1:1');
        $this->store->finish($id, Outcome::failure(new \RuntimeException("The ERP did not answer\nstack…")));

        self::assertCount(1, $this->signals);
        self::assertSame('headway.job.failed', $this->signals[0]->type);
        self::assertSame('headway:job:command:app:import', (string) $this->signals[0]->subject);
        self::assertSame(['job' => 'command:app:import', 'execution' => $id], $this->signals[0]->attributes);
        self::assertSame('Run of command:app:import failed: The ERP did not answer', $this->signals[0]->message);
    }

    public function testASuccessSaysNothing(): void
    {
        $id = $this->store->enqueue('command:app:import', 'default', Trigger::Schedule, $this->at('-1 minute'));
        $this->store->start($id, 'web-1:1');
        $this->store->finish($id, new Outcome(true));

        self::assertSame([], $this->signals);
    }

    public function testAMissedRunIsASignal(): void
    {
        $this->store->recordMissed('command:app:import', 'default', $this->at('-5 minutes'), null, 'worker_down');

        self::assertCount(1, $this->signals);
        self::assertSame('headway.job.missed', $this->signals[0]->type);
        self::assertSame(['job' => 'command:app:import'], $this->signals[0]->attributes);
    }
}
