<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional\Fixtures\Security;

use Atrium\Security\AtriumUser;
use Symfony\Component\Security\Core\User\UserInterface;

final class DisplayNameUser implements UserInterface, AtriumUser
{
    /**
     * @param non-empty-string $displayName
     */
    public function __construct(
        private readonly string $displayName,
        private readonly ?string $avatarUrl = null,
    ) {
    }

    public function getDisplayName(): string
    {
        return $this->displayName;
    }

    public function getAvatarUrl(): ?string
    {
        return $this->avatarUrl;
    }

    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }

    public function eraseCredentials(): void
    {
    }

    /** @return non-empty-string */
    public function getUserIdentifier(): string
    {
        return $this->displayName;
    }
}
