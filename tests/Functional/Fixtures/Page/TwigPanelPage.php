<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional\Fixtures\Page;

use Atrium\Page\PanelPage;

final class TwigPanelPage extends PanelPage
{
    public function getSlug(): string
    {
        return 'twig-report';
    }

    public function template(): string
    {
        return '@AtriumTest/panel_page.html.twig';
    }

    public function templateContext(): array
    {
        return ['marker' => 'TWIG-OK'];
    }
}
