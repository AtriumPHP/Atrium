<?php

declare(strict_types=1);

namespace Atrium\Tests\Page;

use Atrium\Form\Schema;
use Atrium\Page\PanelPage;
use PHPUnit\Framework\TestCase;

final class PanelPageTest extends TestCase
{
    public function testSlugIsKebabClassShortNameMinusPageSuffix(): void
    {
        self::assertSame('monthly-report', (new MonthlyReportPage())->getSlug());
    }

    public function testTitleDefaultsFromSlug(): void
    {
        self::assertSame('Monthly report', (new MonthlyReportPage())->getTitle());
    }

    public function testNavigationDefaults(): void
    {
        $page = new MonthlyReportPage();
        self::assertTrue($page->shouldRegisterNavigation());
        self::assertSame('Monthly report', $page->getNavigationLabel());
        self::assertNull($page->getNavigationIcon());
        self::assertNull($page->getNavigationGroup());
        self::assertNull($page->getNavigationSort());
        self::assertNull($page->getNavigationBadge());
        self::assertSame('primary', $page->getNavigationBadgeColor());
    }

    public function testAccessDefaultsOpen(): void
    {
        self::assertTrue((new MonthlyReportPage())->canAccess());
    }

    public function testComponentModeByDefault(): void
    {
        $page = new MonthlyReportPage();
        self::assertNull($page->template());
        self::assertSame([], $page->templateContext());
        $schema = new Schema();
        self::assertSame($schema, $page->content($schema));
    }

    public function testSingleWordSlug(): void
    {
        self::assertSame('settings', (new SettingsPage())->getSlug());
    }
}

final class MonthlyReportPage extends PanelPage
{
}

final class SettingsPage extends PanelPage
{
}
