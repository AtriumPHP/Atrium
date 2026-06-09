<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional\Fixtures\Page;

use Atrium\Page\PanelPage;

final class ForbiddenPanelPage extends PanelPage
{
    public function getSlug(): string
    {
        return 'forbidden-report';
    }

    public function canAccess(): bool
    {
        return false;
    }
}
