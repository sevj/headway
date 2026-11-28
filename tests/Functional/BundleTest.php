<?php

declare(strict_types=1);

namespace Headway\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class BundleTest extends KernelTestCase
{
    public function testTheBundleBootsWithItsDefaults(): void
    {
        $container = self::bootKernel()->getContainer();

        self::assertSame('headway_jobs', $container->getParameter('headway.transport'));
        self::assertSame('UTC', $container->getParameter('headway.timezone'));
    }
}
