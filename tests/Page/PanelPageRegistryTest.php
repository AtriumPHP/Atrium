<?php

declare(strict_types=1);

namespace Atrium\Tests\Page;

use Atrium\Page\PanelPage;
use Atrium\Page\PanelPageRegistry;
use PHPUnit\Framework\TestCase;

final class PanelPageRegistryTest extends TestCase
{
    public function testCollectsAndLooksUpBySlug(): void
    {
        $page = new RegistryReportPage();
        $registry = new PanelPageRegistry([$page]);

        self::assertTrue($registry->hasSlug('registry-report'));
        self::assertSame($page, $registry->getBySlug('registry-report'));
        self::assertSame([$page], $registry->all());
    }

    public function testUnknownSlugThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new PanelPageRegistry())->getBySlug('nope');
    }

    public function testDuplicateSlugThrows(): void
    {
        $this->expectException(\LogicException::class);
        new PanelPageRegistry([new RegistryReportPage(), new RegistryReportPage()]);
    }
}

final class RegistryReportPage extends PanelPage
{
}
