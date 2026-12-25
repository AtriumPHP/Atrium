<?php

declare(strict_types=1);

namespace Atrium\Twig\Components;

use Atrium\DataProvider\DataProviderInterface;
use Atrium\Layout\Component;
use Atrium\Resource\AdminResource;
use Atrium\Resource\ResourceRegistry;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * The entries of the read-only View screen. It is a Live Component only so that
 * it can render again after a header action changed the record; it offers no
 * interaction of its own.
 *
 * @internal
 */
#[AsLiveComponent(name: 'Atrium:RecordView', template: '@Atrium/components/record_view.html.twig')]
final class RecordView
{
    use DefaultActionTrait;

    /** Emitted by {@see RecordActions} after an action ran and the record still exists. */
    public const string RECORD_CHANGED = 'atrium:record-changed';

    #[LiveProp]
    public string $resource = '';

    #[LiveProp]
    public string $entityId = '';

    private ?object $record = null;

    public function __construct(
        private readonly ResourceRegistry $registry,
        private readonly DataProviderInterface $dataProvider,
    ) {
    }

    /** Re-renders with fresh data; the render itself does the work. */
    #[LiveListener(self::RECORD_CHANGED)]
    public function refresh(): void
    {
    }

    /**
     * The record, or null when it is gone, out of scope or no longer viewable.
     * Checked on every render because this endpoint is reachable without going
     * through the page's controller.
     */
    public function getRecord(): ?object
    {
        if (null !== $this->record) {
            return $this->record;
        }

        $resource = $this->resourceObject();
        if (!$resource->canAccess()) {
            return null;
        }

        $record = $this->dataProvider->find(
            $resource->getEntityClass(),
            $this->entityId,
            $resource->scopeFilters(),
            $resource->getIdentifierField(),
        );

        return $this->record = null !== $record && $resource->canView($record) ? $record : null;
    }

    /**
     * @return list<Component>
     */
    public function getComponents(): array
    {
        return $this->resourceObject()->resolveViewSchema()->getComponents();
    }

    private function resourceObject(): AdminResource
    {
        return $this->registry->getBySlug($this->resource);
    }
}
