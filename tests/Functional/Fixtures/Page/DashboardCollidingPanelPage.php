<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional\Fixtures\Page;

use Atrium\Page\PanelPage;

final class DashboardCollidingPanelPage extends PanelPage
{
    public function getSlug(): string
    {
        // Collides with InsightsDashboard (registered in AtriumTestKernel), whose
        // derived slug is "insights".
        return 'insights';
    }
}
