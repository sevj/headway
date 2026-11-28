<?php

declare(strict_types=1);

namespace Headway\Dashboard;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * @internal
 */
final class SuiteLinksExtension extends AbstractExtension
{
    public function __construct(private readonly SuiteLinks $links)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('headway_product_of', $this->links->productOfJobId(...)),
            new TwigFunction('headway_reference', $this->links->resolve(...)),
        ];
    }
}
