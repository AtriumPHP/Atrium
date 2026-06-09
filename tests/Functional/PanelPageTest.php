<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class PanelPageTest extends KernelTestCase
{
    protected function tearDown(): void
    {
        parent::tearDown();
        restore_exception_handler();
    }

    public function testComponentModePageRendersInShell(): void
    {
        $kernel = self::bootKernel();
        // catch=true so the kernel maps any HttpException to a Response (the
        // forbidden case below), rather than letting it propagate.
        $response = $kernel->handle(Request::create('/admin/report-panel'), HttpKernelInterface::MAIN_REQUEST, true);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('MR-OK', (string) $response->getContent());
        self::assertStringContainsString('Atrium', (string) $response->getContent());
    }

    public function testTwigModePageRendersTemplateIntoShell(): void
    {
        $kernel = self::bootKernel();
        $response = $kernel->handle(Request::create('/admin/twig-report'), HttpKernelInterface::MAIN_REQUEST, true);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('TWIG-OK', (string) $response->getContent());
        self::assertStringContainsString('data-test="twig-page"', (string) $response->getContent());
    }

    public function testNavEntryPresentForAccessiblePage(): void
    {
        $kernel = self::bootKernel();
        $response = $kernel->handle(Request::create('/admin/report-panel'), HttpKernelInterface::MAIN_REQUEST, true);

        self::assertStringContainsString('Report panel', (string) $response->getContent());
    }

    public function testForbiddenPageReturns403(): void
    {
        $kernel = self::bootKernel();
        $response = $kernel->handle(Request::create('/admin/forbidden-report'), HttpKernelInterface::MAIN_REQUEST, true);

        self::assertSame(403, $response->getStatusCode());
    }

    public function testEmptyPageRendersEmptyState(): void
    {
        $kernel = self::bootKernel();
        $response = $kernel->handle(Request::create('/admin/empty-report'), HttpKernelInterface::MAIN_REQUEST, true);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Empty page', (string) $response->getContent());
    }

    public function testHiddenPageIsReachableButNotInNav(): void
    {
        $kernel = self::bootKernel();
        $response = $kernel->handle(Request::create('/admin/hidden-report'), HttpKernelInterface::MAIN_REQUEST, true);
        $content = (string) $response->getContent();

        // Reachable: the page itself renders.
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('HIDDEN-OK', $content);

        // Hidden: no navigation LINK points at it (the title may appear as the
        // page heading, but there must be no sidebar <a href> to its route).
        self::assertStringNotContainsString('href="/admin/hidden-report"', $content);
    }
}
