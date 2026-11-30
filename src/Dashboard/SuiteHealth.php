<?php

declare(strict_types=1);

namespace Headway\Dashboard;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Where Headway's health is: its block of the Switchyard suite's general page.
 *
 * @internal
 */
final class SuiteHealth
{
    public const string FRAGMENT = 'headway';

    /**
     * "/switchyard#headway", from the suite's route when it is loaded.
     */
    public static function url(UrlGeneratorInterface $urls): string
    {
        try {
            return $urls->generate('switchyard_home', ['_fragment' => self::FRAGMENT]);
        } catch (\Throwable) {
            return '/switchyard#'.self::FRAGMENT;
        }
    }
}
