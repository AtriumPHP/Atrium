<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional;

use Atrium\DataProvider\ArrayDataWriter;
use Atrium\Tests\Fixtures\Page\ViewTagPage;
use Atrium\Tests\Fixtures\Resource\ViewTagResource;
use Atrium\Twig\Components\RecordActions;
use Atrium\Twig\Components\RecordView;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

/**
 * The View screen's header actions are hosted by the RecordActions Live Component:
 * the Edit link renders as an anchor and Delete runs through the shared
 * server-driven confirm → delete flow — even though the View screen is static.
 */
final class RecordActionsTest extends KernelTestCase
{
    use InteractsWithLiveComponents;

    protected function tearDown(): void
    {
        parent::tearDown();
        restore_exception_handler();
        ViewTagResource::reset();
        ViewTagPage::$recordVersion = 'v1';
        ViewTagPage::$approvals = 0;
    }

    public function testRendersTheEditLinkAndDeleteServerButton(): void
    {
        $html = $this->actions()->render()->toString();

        // Edit is a plain link to the edit screen (resolved from the record context).
        self::assertStringContainsString('href="/admin/view-tag/3/edit"', $html);
        // Delete is a server action (a requestAction trigger), not a link.
        self::assertStringContainsString('data-live-action-param="requestAction"', $html);
        self::assertStringContainsString('data-live-name-param="delete"', $html);
    }

    public function testAVisibilityClosureIsAskedAboutTheRecord(): void
    {
        $html = $this->actions()->render()->toString();

        self::assertStringContainsString('data-live-name-param="forThisRecord"', $html);
        self::assertStringNotContainsString('forAnotherRecord', $html);
    }

    public function testTheEntriesShowTheChangeAfterAnAction(): void
    {
        $view = $this->createLiveComponent('Atrium:RecordView', ['resource' => 'view-tag', 'entityId' => '3']);
        self::assertStringContainsString('Tag 03', $view->render()->toString());

        $actions = $this->actions()->call('requestAction', ['name' => 'forThisRecord']);
        self::assertStringContainsString(RecordView::RECORD_CHANGED, $actions->render()->toString());

        self::assertStringContainsString(RecordView::RECORD_CHANGED, $view->render()->toString(), 'The entries listen for it.');
    }

    public function testTheEntriesAreHiddenOnceViewingIsDenied(): void
    {
        $view = $this->createLiveComponent('Atrium:RecordView', ['resource' => 'view-tag', 'entityId' => '3']);
        $view->render();
        ViewTagResource::$allowView = false;

        self::assertStringNotContainsString('Tag 03', $view->call('refresh')->render()->toString());
    }

    public function testAVersionedActionRunsWhenTheRecordIsAsShown(): void
    {
        $this->actions()->call('requestAction', ['name' => 'approve'])->call('confirmAction');

        self::assertSame(1, ViewTagPage::$approvals);
    }

    public function testAVersionedActionIsRefusedWhenTheRecordChangedSinceItWasShown(): void
    {
        $component = $this->actions();
        $component->call('requestAction', ['name' => 'approve']);
        ViewTagPage::$recordVersion = 'v2';

        $html = $component->call('confirmAction')->render()->toString();

        self::assertSame(0, ViewTagPage::$approvals);
        self::assertStringContainsString('This record has changed', $html);
        self::assertStringContainsString(RecordView::RECORD_CHANGED, $html);

        // Now the user has seen the new details, so a second try goes through.
        $component->call('requestAction', ['name' => 'approve'])->call('confirmAction');
        self::assertSame(1, ViewTagPage::$approvals);
    }

    public function testARefusalIsShownInsteadOfFailing(): void
    {
        self::assertStringContainsString('Not today', $this->actions()->call('requestAction', ['name' => 'refuse'])->render()->toString());
    }

    public function testDeleteAsksForConfirmationThenDeletes(): void
    {
        $component = $this->actions();

        // The standalone Delete button carries no id; the host runs it against its
        // own entityId. Requesting it opens the prompt without deleting.
        $component->call('requestAction', ['name' => 'delete']);
        self::assertSame('delete', $this->component($component)->confirmingAction);
        self::assertStringContainsString('Are you sure', $component->render()->toString());
        self::assertSame([], $this->writer()->deleted);

        // Confirming runs the delete through the writer and clears the prompt.
        $component->call('confirmAction');
        self::assertNull($this->component($component)->confirmingAction);
        self::assertCount(1, $this->writer()->deleted);
    }

    private function actions(): TestLiveComponent
    {
        return $this->createLiveComponent('Atrium:RecordActions', [
            'resource' => 'view-tag',
            'entityId' => '3',
            'pathPrefix' => '/admin',
        ]);
    }

    private function writer(): ArrayDataWriter
    {
        $writer = self::getContainer()->get(ArrayDataWriter::class);
        self::assertInstanceOf(ArrayDataWriter::class, $writer);

        return $writer;
    }

    private function component(TestLiveComponent $component): RecordActions
    {
        $instance = $component->component();
        self::assertInstanceOf(RecordActions::class, $instance);

        return $instance;
    }
}
