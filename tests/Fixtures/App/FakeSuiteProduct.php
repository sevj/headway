<?php

declare(strict_types=1);

namespace Headway\Tests\Fixtures\App;

use Switchyard\Kit\Product\ProductInterface;

/**
 * The fake product as the suite sees it: a name and a mark.
 */
final class FakeSuiteProduct implements ProductInterface
{
    public function id(): string
    {
        return 'fake';
    }

    public function name(): string
    {
        return 'Fake';
    }

    public function version(): string
    {
        return '1.0.0';
    }

    public function homeRoute(): string
    {
        return 'headway_health';
    }

    public function mark(): string
    {
        return '<svg class="fake-mark" viewBox="0 0 16 16"><rect width="16" height="16"></rect></svg>';
    }

    public function tagline(): ?string
    {
        return null;
    }
}
