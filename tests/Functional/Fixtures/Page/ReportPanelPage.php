<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional\Fixtures\Page;

use Atrium\Content\Text;
use Atrium\Form\Schema;
use Atrium\Page\PanelPage;

final class ReportPanelPage extends PanelPage
{
    public function getNavigationIcon(): string
    {
        return 'chart-bar';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Text::make('Monthly report body marker MR-OK.'),
        ]);
    }
}
