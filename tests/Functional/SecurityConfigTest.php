<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional;

use Atrium\Security\CurrentUser;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class SecurityConfigTest extends KernelTestCase
{
    protected static function getKernelClass(): string
    {
        return AtriumTestKernel::class;
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        // Symfony's ErrorHandler registers an exception handler on boot and does
        // not remove it on kernel shutdown; restore it so PHPUnit does not flag
        // the test as risky for leaking a handler.
        restore_exception_handler();
    }

    public function testSecurityParamsHaveSecureDefaults(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        self::assertTrue($container->getParameter('atrium.security.require_authentication'));
        self::assertTrue($container->getParameter('atrium.security.login_route_enabled'));
        self::assertNull($container->getParameter('atrium.security.login_template'));
    }

    public function testCurrentUserIsRegisteredAndInertWithoutSecurity(): void
    {
        self::bootKernel();
        // AtriumTestKernel has no SecurityBundle: the Security helper is absent,
        // so CurrentUser reports no authenticated user but is still wired.
        $current = self::getContainer()->get(CurrentUser::class);

        self::assertInstanceOf(CurrentUser::class, $current);
        self::assertFalse($current->isAuthenticated());
    }
}
