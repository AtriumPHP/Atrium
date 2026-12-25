<?php

declare(strict_types=1);

namespace Atrium\Tests\Fixtures\Page;

use Atrium\Action\Action;
use Atrium\Exception\OperationRefused;
use Atrium\Page\PageContext;
use Atrium\Page\ViewPage;
use Atrium\Tests\Fixtures\Entity\Tag;

/**
 * View page with header actions whose visibility depends on the record.
 */
final class ViewTagPage extends ViewPage
{
    // Static because the Live Component test harness reboots the kernel between calls.
    public static string $recordVersion = 'v1';

    public static int $approvals = 0;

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
            Action::make('approve')
                ->versionedBy(static fn (): string => self::$recordVersion)
                ->requiresConfirmation()
                ->action(static function (): void {
                    ++self::$approvals;
                }),
            Action::make('refuse')
                ->action(static fn () => throw new OperationRefused('Not today')),
            Action::make('forAnotherRecord')
                ->visible(static fn (object $record): bool => !$record instanceof Tag)
                ->action(static function (): void {}),
        ];
    }
}
