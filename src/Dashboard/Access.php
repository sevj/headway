<?php

declare(strict_types=1);

namespace Headway\Dashboard;

use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The three permissions of the screens (suite.md 5.4). Without the Security component, the host firewall
 * alone protects /switchyard and every permission is granted.
 *
 * @internal
 */
final readonly class Access
{
    public const string VIEW = 'HEADWAY_VIEW';
    public const string OPERATE = 'HEADWAY_OPERATE';
    public const string ADMIN = 'HEADWAY_ADMIN';

    public function __construct(
        private ?AuthorizationCheckerInterface $checker = null,
        private ?TokenStorageInterface $tokens = null,
    ) {
    }

    public function can(string $permission): bool
    {
        return null === $this->checker || $this->checker->isGranted($permission);
    }

    public function require(string $permission): void
    {
        if (!$this->can($permission)) {
            throw new AccessDeniedHttpException(\sprintf('Missing the %s permission.', $permission));
        }
    }

    public function operator(): string
    {
        return $this->tokens?->getToken()?->getUserIdentifier() ?: 'web';
    }
}
