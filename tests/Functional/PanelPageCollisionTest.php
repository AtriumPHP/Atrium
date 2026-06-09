<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional;

use Atrium\Tests\Functional\Fixtures\Page\CollidingPanelPage;
use Atrium\Tests\Functional\Fixtures\Page\DashboardCollidingPanelPage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class CollisionKernel extends AtriumTestKernel
{
    protected function configureContainer(ContainerConfigurator $container): void
    {
        parent::configureContainer($container);

        $container->services()
            ->set(CollidingPanelPage::class)
            ->autoconfigure()
            ->autowire();
    }

    public function getCacheDir(): string
    {
        return parent::getCacheDir().'/collision';
    }
}

final class DashboardCollisionKernel extends AtriumTestKernel
{
    protected function configureContainer(ContainerConfigurator $container): void
    {
        parent::configureContainer($container);

        $container->services()
            ->set(DashboardCollidingPanelPage::class)
            ->autoconfigure()
            ->autowire();
    }

    public function getCacheDir(): string
    {
        return parent::getCacheDir().'/collision-dash';
    }
}

final class PanelPageCollisionTest extends TestCase
{
    protected function tearDown(): void
    {
        parent::tearDown();
        restore_exception_handler();
    }

    public function testCollidingPageAndResourceSlugThrows(): void
    {
        $kernel = new CollisionKernel('test', false);
        $kernel->boot();

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('"tag"');

        // The collision guard runs while the panel nav is built during rendering:
        // requesting the colliding /admin/tag dispatches to the page (pages are
        // checked before resources), whose renderPage() builds the panel and calls
        // assertNoSlugCollisions(), which throws. catch=false lets the raw
        // LogicException propagate to the test (with catch=true the kernel would
        // wrap it in a 500 response instead of re-throwing).
        $kernel->handle(Request::create('/admin/tag'), HttpKernelInterface::MAIN_REQUEST, false);
    }

    public function testCollidingPageAndDashboardSlugThrows(): void
    {
        $kernel = new DashboardCollisionKernel('test', false);
        $kernel->boot();

        // The dashboard wins dispatch for /admin/insights and renders the shell,
        // whose panel() build calls assertNoSlugCollisions(); the dashboard-vs-page
        // branch throws. catch=false propagates the raw LogicException. Assert on
        // the message manually (not expectExceptionMessage, which checks one
        // substring) so all three required fragments are verified.
        try {
            $kernel->handle(Request::create('/admin/insights'), HttpKernelInterface::MAIN_REQUEST, false);
            self::fail('Expected a LogicException for the dashboard/page slug collision.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('"insights"', $e->getMessage());
            self::assertStringContainsString('dashboard', $e->getMessage());
            self::assertStringContainsString('panel page', $e->getMessage());
        }
    }
}
