<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional\Fixtures\Page;

use Atrium\Page\PanelPage;

final class EmptyPanelPage extends PanelPage
{
    public function getSlug(): string
    {
        return 'empty-report';
    }
}
