<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional\Fixtures\Page;

use Atrium\Page\PanelPage;

final class CollidingPanelPage extends PanelPage
{
    public function getSlug(): string
    {
        return 'tag';
    }
}
