<?php

declare(strict_types=1);

namespace Atrium\Security;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Reads the currently authenticated user for the panel shell, decoupled from any
 * concrete User class. Wraps Symfony's Security helper, which is injected as null
 * when the Security component is not installed — so the panel boots open in dev.
 *
 * @internal not part of the public API; the public contract is {@see AtriumUser}
 */
final readonly class CurrentUser
{
    public function __construct(private ?Security $security = null)
    {
    }

    public function isAuthenticated(): bool
    {
        return null !== $this->getUser();
    }

    public function getUser(): ?UserInterface
    {
        return $this->security?->getUser();
    }

    public function getDisplayName(): ?string
    {
        $user = $this->getUser();

        if (null === $user) {
            return null;
        }

        return $user instanceof AtriumUser ? $user->getDisplayName() : $user->getUserIdentifier();
    }

    public function getAvatarUrl(): ?string
    {
        $user = $this->getUser();

        return $user instanceof AtriumUser ? $user->getAvatarUrl() : null;
    }
}
