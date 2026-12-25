<?php

declare(strict_types=1);

namespace Atrium\Tests\Fixtures\Page;

use Atrium\Action\Action;
use Atrium\Page\PageContext;
use Atrium\Page\ViewPage;
use Atrium\Tests\Fixtures\Entity\Tag;

/**
 * View page with header actions whose visibility depends on the record.
 */
final class ViewTagPage extends ViewPage
{
    public function getHeaderActions(PageContext $context): array
    {
        return [
            ...parent::getHeaderActions($context),
            Action::make('forThisRecord')
                ->visible(static fn (object $record): bool => $record instanceof Tag)
                ->action(static function (object $record): void {
                    \assert($record instanceof Tag);
                    $record->name = 'Renamed';
                }),
            Action::make('forAnotherRecord')
                ->visible(static fn (object $record): bool => !$record instanceof Tag)
                ->action(static function (): void {}),
        ];
    }
}
