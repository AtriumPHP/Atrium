<?php

declare(strict_types=1);

namespace Atrium\Tests\Security;

use Atrium\Security\PanelAccessGuard;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class PanelAccessGuardTest extends TestCase
{
    private function event(string $route): RequestEvent
    {
        $request = new Request();
        $request->attributes->set('_route', $route);

        return new RequestEvent(
            $this->createStub(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
        );
    }

    public function testInertWhenSecurityAbsent(): void
    {
        (new PanelAccessGuard(null, true))->__invoke($this->event('atrium_dashboard'));
        $this->expectNotToPerformAssertions();
    }

    public function testInertWhenRequirementDisabled(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(null);

        (new PanelAccessGuard($security, false))->__invoke($this->event('atrium_dashboard'));
        $this->expectNotToPerformAssertions();
    }

    public function testIgnoresNonAtriumRoutes(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(null);

        (new PanelAccessGuard($security, true))->__invoke($this->event('app_home'));
        $this->expectNotToPerformAssertions();
    }

    public function testAllowsLoginRouteWhileAnonymous(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(null);

        (new PanelAccessGuard($security, true))->__invoke($this->event('atrium_login'));
        $this->expectNotToPerformAssertions();
    }

    public function testAllowsAuthenticatedUser(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(new InMemoryUser('a', null));

        (new PanelAccessGuard($security, true))->__invoke($this->event('atrium_dashboard'));
        $this->expectNotToPerformAssertions();
    }

    public function testDeniesAnonymousOnPanelRoute(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(null);

        $this->expectException(AccessDeniedException::class);
        (new PanelAccessGuard($security, true))->__invoke($this->event('atrium_dashboard'));
    }
}
