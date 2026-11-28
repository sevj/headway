<?php

declare(strict_types=1);

namespace Headway\Tests\Unit\Dashboard;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class TranslationsTest extends TestCase
{
    public function testEnglishAndFrenchHaveTheSameKeys(): void
    {
        $dir = \dirname(__DIR__, 3).'/src/Dashboard/Resources/translations';

        self::assertSame($this->keys(Yaml::parseFile($dir.'/headway.en.yaml')), $this->keys(Yaml::parseFile($dir.'/headway.fr.yaml')));
    }

    public function testEveryKeyATemplateUsesExists(): void
    {
        $root = \dirname(__DIR__, 3).'/src/Dashboard/Resources';
        $keys = $this->keys(Yaml::parseFile($root.'/translations/headway.en.yaml'));
        $missing = [];
        foreach (glob($root.'/views/*.twig') ?: [] as $template) {
            preg_match_all("/'([a-z_]+(?:\\.[a-z_0-9-]+)+)'\\|trans/", (string) file_get_contents($template), $matches);
            foreach ($matches[1] as $key) {
                if (!\in_array($key, $keys, true)) {
                    $missing[] = basename($template).': '.$key;
                }
            }
        }

        self::assertSame([], $missing);
    }

    /**
     * @return list<string>
     */
    private function keys(mixed $tree, string $prefix = ''): array
    {
        if (!\is_array($tree)) {
            return [rtrim($prefix, '.')];
        }
        $keys = [];
        foreach ($tree as $key => $value) {
            $keys = [...$keys, ...$this->keys($value, $prefix.$key.'.')];
        }
        sort($keys);

        return $keys;
    }
}
