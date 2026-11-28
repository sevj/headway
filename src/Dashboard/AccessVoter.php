<?php

declare(strict_types=1);

namespace Headway\Dashboard;

use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Grants Headway's permissions from the suite roles. Registered only with the Security component.
 *
 * @internal
 *
 * @extends Voter<string, mixed>
 */
final class AccessVoter extends Voter
{
    private const array ROLES = [
        Access::VIEW => ['ROLE_HEADWAY_VIEWER', 'ROLE_HEADWAY_OPERATOR', 'ROLE_SWITCHYARD_ADMIN'],
        Access::OPERATE => ['ROLE_HEADWAY_OPERATOR', 'ROLE_SWITCHYARD_ADMIN'],
        Access::ADMIN => ['ROLE_SWITCHYARD_ADMIN'],
    ];

    public function __construct(private readonly AccessDecisionManagerInterface $decisions)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return isset(self::ROLES[$attribute]);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        foreach (self::ROLES[$attribute] as $role) {
            if ($this->decisions->decide($token, [$role])) {
                return true;
            }
        }

        return false;
    }
}
