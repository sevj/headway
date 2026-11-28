<?php

declare(strict_types=1);

namespace Headway\Tests\Functional;

use Headway\Execution\Doctrine\DoctrineStorage;
use Headway\Tests\Fixtures\SecuredTestKernel;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * With the Security component, the screens grant their permissions from the suite roles.
 */
final class PermissionsTest extends WebTestCase
{
    protected static function getKernelClass(): string
    {
        return SecuredTestKernel::class;
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        @unlink(sys_get_temp_dir().'/headway-tests/headway.sqlite');
    }

    /**
     * @return iterable<string, array{string, int, int, int}>
     */
    public static function users(): iterable
    {
        yield 'suite admin' => ['admin@demo.test:admin', 200, 200, 302];
        yield 'operator' => ['ops@demo.test:ops', 200, 403, 302];
        yield 'viewer' => ['viewer@demo.test:viewer', 200, 403, 403];
        yield 'another product only' => ['other@demo.test:other', 403, 403, 403];
    }

    #[DataProvider('users')]
    public function testEachRoleSeesAndDoesWhatItMay(string $credentials, int $jobs, int $newJob, int $pause): void
    {
        [$user, $password] = explode(':', $credentials);
        $browser = $this->browser($user, $password);

        $browser->request('GET', '/switchyard/headway/jobs');
        self::assertResponseStatusCodeSame($jobs);

        $browser->request('GET', '/switchyard/headway/jobs/new');
        self::assertResponseStatusCodeSame($newJob);

        if (200 === $jobs) {
            $page = $browser->request('GET', '/switchyard/headway/jobs/command:app:import --source=erp');
            $buttons = $page->filter('button')->each(static fn ($button): string => trim($button->text()));
            if (302 === $pause) {
                $browser->submit($page->selectButton('Pause')->form());
            } else {
                self::assertNotContains('Pause', $buttons, 'a viewer gets no operator button');
                $browser->request('POST', '/switchyard/headway/jobs/command:app:import --source=erp/pause', ['_token' => 'any']);
            }
            self::assertResponseStatusCodeSame($pause);
        }
    }

    private function browser(string $user, string $password): KernelBrowser
    {
        $browser = self::createClient([], ['PHP_AUTH_USER' => $user, 'PHP_AUTH_PW' => $password]);
        $storage = self::getContainer()->get(DoctrineStorage::class);
        \assert($storage instanceof DoctrineStorage);
        $storage->setup();

        return $browser;
    }
}
