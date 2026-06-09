<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional\Fixtures\Page;

use Atrium\Content\Text;
use Atrium\Form\Schema;
use Atrium\Page\PanelPage;

final class HiddenPanelPage extends PanelPage
{
    public function getSlug(): string
    {
        return 'hidden-report';
    }

    public function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Text::make('Hidden report body marker HIDDEN-OK.'),
        ]);
    }
}
