<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional\Fixtures\Resource;

use Atrium\Form\Field\TextField;
use Atrium\Form\Schema;
use Atrium\Resource\AdminResource;
use Atrium\Table\Column;
use Atrium\Table\TableConfiguration;
use Atrium\Tests\Fixtures\Entity\Tag;
use Atrium\Tests\Functional\Fixtures\Field\StarsField;

/**
 * A resource whose create form includes a {@see StarsField} — a field type
 * whose widget lives outside the @Atrium namespace. Proves third-party field
 * types render through the uniform component renderer with no core
 * registration (PLG-07/09).
 */
final class StarsTagResource extends AdminResource
{
    public function getSlug(): string
    {
        return 'stars-tag';
    }

    public function getEntityClass(): string
    {
        return Tag::class;
    }

    public function table(TableConfiguration $table): TableConfiguration
    {
        return $table->columns([Column::make('name')]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->fields([
            TextField::make('name')->required(),
            StarsField::make('rating'),
        ]);
    }
}
