<?php

declare(strict_types=1);

namespace Headway\Tests\Unit;

use Headway\Runtime\ExecutionInProgress;
use Headway\Runtime\ExecutionOriginCause;
use PHPUnit\Framework\TestCase;

final class ExecutionOriginCauseTest extends TestCase
{
    public function testAnExecutionBelongsToItsJob(): void
    {
        $execution = new ExecutionInProgress();
        $cause = new ExecutionOriginCause($execution);
        self::assertNull($cause->currentOrigin());

        $execution->start('01JDZ3V8', 'app.shipments');
        self::assertSame('headway:execution:01JDZ3V8', (string) $cause->currentCause());
        self::assertSame('headway:job:app.shipments', (string) $cause->currentOrigin());

        $execution->end();
        self::assertNull($cause->currentOrigin());

        $execution->start('01JDZ3V9');
        self::assertNull($cause->currentOrigin(), 'An execution started without its job has no origin: it is resolved later.');
    }
}
