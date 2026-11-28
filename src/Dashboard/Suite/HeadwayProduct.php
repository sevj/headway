<?php

declare(strict_types=1);

namespace Headway\Dashboard\Suite;

use Composer\InstalledVersions;
use Switchyard\Kit\Product\ProductInterface;

/**
 * Headway as a product of the Switchyard back office.
 *
 * @internal
 */
final readonly class HeadwayProduct implements ProductInterface
{
    private const string MARK = '<svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="18" height="18" style="fill: none; stroke: var(--sy-text); stroke-width: 2"></rect><path d="M12 7v5h5" style="fill: none; stroke: var(--sy-accent); stroke-width: 2.4"></path></svg>';

    public function id(): string
    {
        return 'headway';
    }

    public function name(): string
    {
        return 'Headway';
    }

    public function version(): string
    {
        return InstalledVersions::isInstalled('sevj/headway') ? (InstalledVersions::getPrettyVersion('sevj/headway') ?? 'dev') : 'dev';
    }

    public function homeRoute(): string
    {
        return 'headway_jobs';
    }

    public function mark(): string
    {
        return self::MARK;
    }

    public function tagline(): ?string
    {
        return null;
    }
}
