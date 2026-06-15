<?php

declare(strict_types=1);

namespace Atrium\Tests\Security;

use Atrium\Security\CurrentUser;
use Atrium\Tests\Functional\Fixtures\Security\DisplayNameUser;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class CurrentUserTest extends TestCase
{
    public function testUnauthenticatedWhenNoSecurity(): void
    {
        $current = new CurrentUser(null);

        self::assertFalse($current->isAuthenticated());
        self::assertNull($current->getUser());
        self::assertNull($current->getDisplayName());
        self::assertNull($current->getAvatarUrl());
    }

    public function testUnauthenticatedWhenSecurityHasNoUser(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(null);

        self::assertFalse((new CurrentUser($security))->isAuthenticated());
    }

    public function testFallsBackToUserIdentifier(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(new InMemoryUser('alice', null));

        $current = new CurrentUser($security);

        self::assertTrue($current->isAuthenticated());
        self::assertSame('alice', $current->getDisplayName());
        self::assertNull($current->getAvatarUrl());
    }

    public function testUsesAtriumUserContractWhenImplemented(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(new DisplayNameUser('Alice Doe', 'https://x/a.png'));

        $current = new CurrentUser($security);

        self::assertSame('Alice Doe', $current->getDisplayName());
        self::assertSame('https://x/a.png', $current->getAvatarUrl());
    }
}
