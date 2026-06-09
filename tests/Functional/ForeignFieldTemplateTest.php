<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class ForeignFieldTemplateTest extends KernelTestCase
{
    protected function tearDown(): void
    {
        parent::tearDown();
        restore_exception_handler();
    }

    public function testForeignNamespaceFieldWidgetRenders(): void
    {
        $kernel = self::bootKernel();
        $response = $kernel->handle(Request::create('/admin/stars-tag/new'), HttpKernelInterface::MAIN_REQUEST, true);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('data-test="stars-widget"', (string) $response->getContent());
        self::assertStringContainsString('foreign widget rendered', (string) $response->getContent());
    }
}
