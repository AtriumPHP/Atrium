<?php

declare(strict_types=1);

namespace Atrium\Twig\Components;

use Atrium\Action\Action;
use Atrium\Action\ActionContext;
use Atrium\Action\Concern\InteractsWithActions;
use Atrium\DataProvider\DataProviderInterface;
use Atrium\DataProvider\DataWriterInterface;
use Atrium\DataProvider\RecordIdentifier;
use Atrium\Exception\OperationRefused;
use Atrium\Form\Field\Field;
use Atrium\Form\Field\RepeatableField;
use Atrium\Form\Field\SelectField;
use Atrium\Form\Get;
use Atrium\Form\Schema;
use Atrium\Form\Set;
use Atrium\Layout\Component;
use Atrium\Layout\LayoutComponent;
use Atrium\Layout\Tab;
use Atrium\Layout\Tabs;
use Atrium\Notification\Notification;
use Atrium\Notification\Notifier;
use Atrium\Page\PageContext;
use Atrium\Relation\Relation;
use Atrium\Resource\AdminResource;
use Atrium\Resource\ResourceRegistry;
use Atrium\Twig\Components\Concern\InteractsWithNotifications;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PreReRender;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * The reactive create/edit form (FRM-03..06).
 *
 * Field values live in a single writable `formData` LiveProp; live() fields
 * re-render the component so dependents (e.g. a dependent select) update.
 * Saving normalises + validates each field, persists through the writer, and
 * either redirects (when a page supplies a URL) or shows a success notice.
 *
 * Extensible: subclass it (with its own `AsLiveComponent` name + template) to add
 * interaction on top of the same hydrate/validate/save core — see `WizardForm`.
 * Reusable internals (`collectErrors()`, `fieldsIn()`, `schema()`) and the
 * `focusContainer()` hook are `protected` for that purpose. A resource picks its
 * form component via `AdminResource::getFormComponentName()`.
 */
#[AsLiveComponent(name: 'Atrium:Form', template: '@Atrium/components/form.html.twig')]
class Form
{
    use ComponentToolsTrait;
    use DefaultActionTrait;
    use InteractsWithActions;
    use InteractsWithNotifications;

    #[LiveProp]
    public string $resource = '';

    /**
     * Embedded mode: the form is hosted inside another component's modal (e.g. a
     * relation manager). It renders without page chrome, never navigates, and on a
     * successful save emits {@see $notifyEvent} so the host can close + refresh.
     */
    #[LiveProp]
    public bool $embedded = false;

    /**
     * Values force-applied to the entity on save, after the form fields are
     * written — e.g. a relation's parent foreign key, so a created child is linked
     * to its parent in the same transaction.
     *
     * @var array<string, scalar|null>
     */
    #[LiveProp]
    public array $presetValues = [];

    /** Event emitted to the host after a successful embedded save. */
    #[LiveProp]
    public ?string $notifyEvent = null;

    /**
     * When hosted by a relation manager: the parent resource slug + the relation
     * name, so the form can layer that relation's form override (a using() config
     * class, else an inline Relation::form() closure) over the target form (REL-19).
     */
    #[LiveProp]
    public string $relationResource = '';

    #[LiveProp]
    public string $relationName = '';

    #[LiveProp]
    public ?string $entityId = null;

    #[LiveProp]
    public ?string $redirectAfterSave = null;

    /** Panel path prefix, kept in state so header-action URLs survive re-renders. */
    #[LiveProp]
    public string $pathPrefix = '';

    /** @var array<string, mixed> */
    #[LiveProp(writable: true)]
    public array $formData = [];

    /**
     * Snapshot of formData from the previous render, used to detect which field
     * changed and run its afterStateUpdated() callback (FRM-10). A sub-path
     * model write (`formData[name]`) can't be caught by an `onUpdated` hook with
     * dynamic field names, so we diff in a PreReRender pass instead.
     *
     * @var array<string, mixed>
     */
    #[LiveProp]
    public array $previousFormData = [];

    /** @var array<string, string> */
    #[LiveProp]
    public array $errors = [];

    /**
     * Active tab per {@see Tabs} container, keyed by the container id (SCH-10).
     * Server-held so switching a tab — and keeping it across unrelated
     * re-renders — needs no client JavaScript.
     *
     * @var array<string, string>
     */
    #[LiveProp]
    public array $activeTabs = [];

    #[LiveProp]
    public bool $saved = false;

    private ?Schema $schemaCache = null;

    public function __construct(
        private readonly ResourceRegistry $registry,
        private readonly DataProviderInterface $dataProvider,
        private readonly DataWriterInterface $writer,
        private readonly ValidatorInterface $validator,
        private readonly PropertyAccessorInterface $accessor,
        private readonly Notifier $notifier,
    ) {
    }

    /**
     * @param array<string, scalar|null> $presetValues
     */
    public function mount(string $resource, ?string $entityId = null, ?string $redirectAfterSave = null, string $pathPrefix = '', bool $embedded = false, array $presetValues = [], ?string $notifyEvent = null, string $relationResource = '', string $relationName = ''): void
    {
        $this->resource = $resource;
        $this->entityId = $entityId;
        $this->redirectAfterSave = $redirectAfterSave;
        $this->pathPrefix = $pathPrefix;
        $this->embedded = $embedded;
        $this->presetValues = $presetValues;
        $this->notifyEvent = $notifyEvent;
        $this->relationResource = $relationResource;
        $this->relationName = $relationName;
        $this->formData = $this->initialFormData();
        $this->previousFormData = $this->formData;
    }

    #[LiveAction]
    public function save(): ?Response
    {
        $this->saved = false;
        $resource = $this->resourceObject();
        $operation = $this->operation();

        // Authorize server-side FIRST: the page guard can be bypassed by posting
        // straight to this Live action, so re-check the ability here — before any
        // developer hook (mutateFormDataBeforeValidate / afterValidate, which may
        // log or have side effects) runs for an unauthorized request.
        if ('create' === $operation) {
            if (!$resource->canCreate()) {
                return null;
            }
            $entity = null; // built after validation
        } else {
            $entity = $this->loadEntity();
            if (null === $entity || !$resource->canEdit($entity)) {
                return null; // record gone, or the caller may not edit it
            }
        }

        // Let the resource normalise the raw input before validation sees it.
        // This writes back to formData (validation reads field values from it),
        // so the normalised value is also what the form shows after submit.
        $this->formData = $resource->mutateFormDataBeforeValidate($this->formData, $operation);
        $get = new Get($this->formData);

        [$normalized, $this->errors] = $this->collectErrors($this->getFields(), $get, $operation);

        if ([] !== $this->errors) {
            $this->focusErrors($this->schema()->getComponents());

            return null; // invalid: keep the last values, surface errors
        }

        // Validation passed — let the resource react to the validated data.
        $resource->afterValidate($normalized, $operation);

        if (null === $entity) {
            $entity = $this->newEntity();
        }

        // Let the resource reshape the submitted data before it is written.
        $normalized = $resource->mutateFormDataBeforeSave($normalized, $operation);

        $data = [];
        foreach ($this->getFields() as $field) {
            if ($field->isDisabled() || !$field->isDehydrated() || !$field->isVisible($get, $operation)) {
                continue; // disabled / dehydrated(false) / hidden fields are not persisted
            }
            $data[$field->getName()] = $normalized[$field->getName()] ?? null;
        }

        try {
            $this->persist($resource, $entity, $data, $operation);
        } catch (OperationRefused $refused) {
            if (null !== $refused->field) {
                $this->errors = [$refused->field => $refused->getMessage()];
                $this->focusErrors($this->schema()->getComponents());
            } else {
                $this->notifyDanger($refused->getMessage());
            }

            return null;
        }

        $this->saved = true;

        if ($this->embedded) {
            // Hosted in a modal: never navigate; tell the host to close + refresh.
            if (null !== $this->notifyEvent) {
                $this->emitUp($this->notifyEvent, ['id' => $this->entityId]);
            }

            return null;
        }

        $message = \sprintf('%s saved', $resource->getSingularLabel());

        if (null !== $this->redirectAfterSave) {
            // Redirecting away: queue the toast on the flash channel so it surfaces
            // on the destination page (a live emit would be lost on navigation).
            $this->notifier->send(Notification::make()->title($message)->success());

            return new RedirectResponse($this->redirectAfterSave);
        }

        // Staying on the form: raise it on the live channel, no reload.
        $this->notify(Notification::make()->title($message)->success());

        return null;
    }

    /**
     * On edit a preset says which parent the record belonged to when the form was
     * opened. If it has moved since, saving must not pull it back.
     */
    private function assertStillMatchesPresets(object $entity): void
    {
        foreach ($this->presetValues as $name => $value) {
            if (null !== $value && $this->accessor->isReadable($entity, $name)
                && RecordIdentifier::read($entity, $name, $this->accessor) !== (string) $value) {
                throw new OperationRefused('This record has been moved since you opened it.');
            }
        }
    }

    /**
     * Write validated data to a new or existing record.
     *
     * @param array<string, mixed> $data the fields that are persisted, by name
     */
    private function persist(AdminResource $resource, object $entity, array $data, string $operation): void
    {
        $isCreate = null === $this->entityId;

        // Persist atomically: beforeSave → handle* → afterSave run in one
        // transaction, so a failing afterSave rolls the write back rather than
        // leaving a half-saved record. The resource's handle* hooks own the
        // actual write, so an app can persist through its own service.
        $this->writer->transactional(function () use ($resource, $entity, $data, $operation, $isCreate): void {
            if (!$isCreate) {
                $this->assertStillMatchesPresets($entity);
            }

            // Presets win over submitted values here too: they carry a parent's key.
            if (!$isCreate && $resource->handleFormUpdate($entity, array_replace($data, $this->presetValues))) {
                return;
            }

            foreach ($data as $name => $value) {
                if ($this->accessor->isWritable($entity, $name)) {
                    $this->accessor->setValue($entity, $name, $value);
                }
            }
            // Force-apply preset values last (after the form fields), so a host-supplied
            // value such as a relation's parent FK cannot be overridden by the form and
            // is set before the create — linking the child in the same transaction.
            foreach ($this->presetValues as $name => $value) {
                // Already right: leave it, as a key object (a Uuid) must not be
                // replaced by its string form.
                if (null !== $value && RecordIdentifier::read($entity, $name, $this->accessor) === (string) $value) {
                    continue;
                }
                if ($this->accessor->isWritable($entity, $name)) {
                    $this->accessor->setValue($entity, $name, $value);
                }
            }

            $resource->beforeSave($entity, $operation);

            if ($isCreate) {
                $resource->handleRecordCreation($entity, $this->writer);
            } else {
                $resource->handleRecordUpdate($entity, $this->writer);
            }

            $resource->afterSave($entity, $operation);
        });

        // Only now is the record really there. Set earlier, a refused create would
        // turn the next submit into an edit of a record that was rolled back.
        if ($isCreate) {
            $this->entityId = $this->readId($entity);
        }
    }

    /**
     * Dismiss an embedded form: tell the host (e.g. a relation manager) to close
     * its modal. A no-op when not embedded.
     */
    #[LiveAction]
    public function cancelForm(): void
    {
        if ($this->embedded) {
            $this->emitUp('relation:cancel');
        }
    }

    /**
     * The schema tree for rendering, with fields hidden by `visible()`/
     * `hiddenOn()` filtered out (and containers left empty by them dropped).
     *
     * @return list<Component>
     */
    public function getComponents(): array
    {
        return $this->filterVisible(
            $this->schema()->getComponents(),
            new Get($this->formData),
            $this->operation(),
        );
    }

    /**
     * The current form operation: `create` (new record) or `edit` (FRM-09).
     */
    public function operation(): string
    {
        return null === $this->entityId ? 'create' : 'edit';
    }

    // -- Header actions (PAG-05): hosted via InteractsWithActions --------------

    public function hasHeaderActions(): bool
    {
        return [] !== $this->getHeaderActionViews();
    }

    /**
     * Render-ready descriptors for the screen's visible header actions.
     *
     * @return list<array<string, mixed>>
     */
    public function getHeaderActionViews(): array
    {
        $context = new ActionContext($this->pathPrefix, $this->resource, $this->entityId ?? '');

        // A `visible()` closure is asked about the record this screen shows.
        $record = $this->loadEntity();

        $views = [];
        foreach ($this->headerActions() as $action) {
            $visible = null === $record ? $action->isVisible() : $action->isVisibleFor($record);
            if ($visible && $this->standaloneAuthorized($action)) {
                $views[] = $action->toStandaloneView($context);
            }
        }

        return $views;
    }

    /**
     * The effective header actions for this screen (create or edit).
     *
     * @return list<Action>
     */
    private function headerActions(): array
    {
        return $this->resourceObject()->resolveHeaderActions($this->operation(), $this->pageContext());
    }

    private function pageContext(): PageContext
    {
        $resource = $this->resourceObject();

        return new PageContext(
            $this->resource,
            $this->pathPrefix,
            $this->entityId,
            $resource->getSingularLabel(),
            $resource->getLabel(),
        );
    }

    protected function findAction(string $name): ?Action
    {
        foreach ($this->headerActions() as $action) {
            if ($action->getName() === $name) {
                return $action;
            }
        }

        return null;
    }

    protected function canExecuteAction(Action $action, string $subjectId): bool
    {
        $record = $this->loadEntity();

        return null !== $record && $action->isVisibleFor($record) && $this->actionAuthorized($action, $record);
    }

    protected function executeAction(Action $action, string $subjectId): ?Response
    {
        $handler = $action->getHandler();
        $record = $this->loadEntity();
        if (null === $handler || null === $record
            || !$action->isVisibleFor($record) || !$this->actionAuthorized($action, $record)) {
            return null;
        }

        if ($action->isVersioned()) {
            throw new \LogicException(\sprintf('Action "%s" uses versionedBy(), which is only supported in the header of the View screen.', $action->getName()));
        }

        $resource = $this->resourceObject();
        $deletes = 'delete' === $action->getAbility();
        $name = $action->getName();
        // Run atomically: the lifecycle hooks and the handler commit together.
        try {
            $this->writer->transactional(function () use ($resource, $handler, $record, $deletes, $name): void {
                $resource->beforeAction($name, $record);
                if ($deletes) {
                    $resource->beforeDelete($record);
                }
                $handler($record, $this->writer);
                if ($deletes) {
                    $resource->afterDelete($record);
                }
                $resource->afterAction($name, $record);
            });
        } catch (OperationRefused $refused) {
            $this->notifyDanger($refused->getMessage());

            return null;
        }

        // Generic post-action redirect: if the record is gone (e.g. deleted),
        // there is nothing left to edit — return to the list. No per-action
        // special-casing; a non-destructive action leaves the record and re-renders.
        // Route the success toast to match the outcome: flash on redirect (so it
        // survives the navigation), live when we stay and re-render.
        if (null === $this->loadEntity()) {
            $this->flashActionSuccess($action, $this->notifier);

            return new RedirectResponse($this->pageContext()->indexUrl());
        }

        $this->notifyActionSuccess($action);

        return null;
    }

    /**
     * Authorize a header action for rendering: on the edit screen gate a
     * record-bound ability against the loaded record; elsewhere only panel-level
     * abilities are judged (record-less).
     */
    private function standaloneAuthorized(Action $action): bool
    {
        $ability = $action->getAbility();
        if (null === $ability) {
            return true;
        }

        return $this->resourceObject()->can($ability, null === $this->entityId ? null : $this->loadEntity());
    }

    private function actionAuthorized(Action $action, ?object $record): bool
    {
        $ability = $action->getAbility();

        return null === $ability || $this->resourceObject()->can($ability, $record);
    }

    /**
     * Before each re-render, run the `afterStateUpdated()` callback (FRM-10) of
     * every field whose value changed since the last render, handing it the new
     * value, a {@see Get} and a {@see Set} that writes back to `formData`.
     */
    #[PreReRender]
    public function runReactiveCallbacks(): void
    {
        $get = new Get($this->formData);
        $set = new Set(function (string $key, mixed $value): void {
            $this->formData[$key] = $value;
        });

        foreach ($this->getFields() as $field) {
            if (!$field->hasAfterStateUpdated()) {
                continue;
            }

            $name = $field->getName();
            $before = $this->previousFormData[$name] ?? null;
            $after = $this->formData[$name] ?? null;
            if ($before === $after) {
                continue;
            }

            $field->runAfterStateUpdated($after, $get, $set);
        }

        $this->previousFormData = $this->formData;
    }

    /**
     * Append an empty row to a repeatable field (Tags / Key-value); the field
     * supplies the row shape so the action stays generic (FLD-06/07).
     */
    #[LiveAction]
    public function addRow(#[LiveArg] string $field): void
    {
        $target = $this->repeatable($field);
        if (null === $target) {
            return;
        }

        $rows = $target->rows($this->formData[$field] ?? null);
        $rows[] = $target->newRow();
        $this->formData[$field] = $rows;
        $this->previousFormData[$field] = $rows;
    }

    /**
     * Remove the row at $index from a repeatable field and re-index.
     */
    #[LiveAction]
    public function removeRow(#[LiveArg] string $field, #[LiveArg] int $index): void
    {
        $target = $this->repeatable($field);
        if (null === $target) {
            return;
        }

        $rows = $target->rows($this->formData[$field] ?? null);
        unset($rows[$index]);
        $rows = array_values($rows);
        $this->formData[$field] = $rows;
        $this->previousFormData[$field] = $rows;
    }

    /**
     * Switch the active panel of a {@see Tabs} container (SCH-10).
     */
    #[LiveAction]
    public function selectTab(#[LiveArg] string $tabs, #[LiveArg] string $tab): void
    {
        $this->activeTabs[$tabs] = $tab;
    }

    /**
     * The active tab id of a container — the stored selection, or its first tab.
     */
    public function activeTab(Tabs $tabs): string
    {
        $ids = array_map(static fn (Tab $tab): string => $tab->getId(), $tabs->getTabs());
        $active = $this->activeTabs[$tabs->getId()] ?? null;

        if (null !== $active && \in_array($active, $ids, true)) {
            return $active;
        }

        return $ids[0] ?? '';
    }

    /**
     * @return list<Field>
     */
    public function getFields(): array
    {
        return $this->schema()->getFields();
    }

    public function getValue(string $name): mixed
    {
        return $this->formData[$name] ?? '';
    }

    public function getError(string $name): ?string
    {
        return $this->errors[$name] ?? null;
    }

    /**
     * @return array<string, string>
     */
    public function optionsFor(SelectField $field): array
    {
        return $field->getOptions($this->formData);
    }

    public function isEdit(): bool
    {
        return null !== $this->entityId;
    }

    public function getResourceLabel(): string
    {
        return $this->resourceObject()->getLabel();
    }

    /**
     * @return array<string, mixed>
     */
    private function initialFormData(): array
    {
        $entity = $this->loadEntity();

        // Do not expose a record's data to someone who may not edit it — the Form
        // can be mounted directly via its Live endpoint, bypassing the page guard.
        if (null !== $entity && !$this->resourceObject()->canEdit($entity)) {
            return [];
        }

        $data = [];

        foreach ($this->getFields() as $field) {
            if (null !== $entity && $this->accessor->isReadable($entity, $field->getName())) {
                $data[$field->getName()] = $field->toFormValue($this->accessor->getValue($entity, $field->getName()));
            } else {
                $data[$field->getName()] = $field->toFormValue($field->getDefault());
            }
        }

        // Let the resource reshape the data that fills the form — the record's
        // values on edit, the fields' defaults on create.
        $operation = null === $entity ? 'create' : 'edit';

        return $this->resourceObject()->mutateFormDataBeforeFill($data, $operation);
    }

    /**
     * Recursively drop hidden fields and any container they leave empty. Layout
     * containers are cloned so the cached schema is never mutated.
     *
     * @param list<Component> $components
     *
     * @return list<Component>
     */
    private function filterVisible(array $components, Get $get, string $operation): array
    {
        $visible = [];

        foreach ($components as $component) {
            if ($component instanceof Field) {
                if ($component->rendersInLayout() && $component->isVisible($get, $operation)) {
                    $visible[] = $component;
                }

                continue;
            }

            if ($component instanceof LayoutComponent) {
                if (!$component->isVisible($get, $operation)) {
                    continue;
                }

                $children = $this->filterVisible($component->getChildComponents(), $get, $operation);
                if ([] === $children) {
                    continue;
                }

                $clone = clone $component;
                $clone->schema($children);
                $visible[] = $clone;

                continue;
            }

            $visible[] = $component; // content nodes are always visible (M2)
        }

        return $visible;
    }

    /**
     * Normalise and validate a set of fields: per-field Symfony constraints plus
     * cross-field comparison rules (`same()`/`different()`, FRM-12) — the latter
     * read sibling values a standalone constraint can't see. Hidden fields are
     * skipped. Returns the normalised values and the per-field error messages.
     *
     * @param list<Field> $fields
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    protected function collectErrors(array $fields, Get $get, string $operation): array
    {
        $normalized = [];
        $errors = [];

        foreach ($fields as $field) {
            if (!$field->isVisible($get, $operation)) {
                continue; // hidden fields are not validated (FRM-08)
            }

            $value = $field->normalize($this->formData[$field->getName()] ?? null);
            $normalized[$field->getName()] = $value;

            $violations = $this->validator->validate($value, $field->getConstraints());
            if (\count($violations) > 0) {
                $errors[$field->getName()] = (string) $violations->get(0)->getMessage();
            }
        }

        $labels = [];
        foreach ($this->getFields() as $field) {
            $labels[$field->getName()] = $field->getLabel();
        }

        foreach ($fields as $field) {
            $name = $field->getName();
            if (isset($errors[$name]) || !$field->isVisible($get, $operation)) {
                continue;
            }

            foreach ($field->getComparisons() as $rule) {
                $other = $normalized[$rule['field']] ?? $this->formData[$rule['field']] ?? null;
                $equal = ($normalized[$name] ?? null) === $other;
                if (('same' === $rule['type']) === $equal) {
                    continue;
                }

                $otherLabel = $labels[$rule['field']] ?? $rule['field'];
                $errors[$name] = $rule['message'] ?? ('same' === $rule['type']
                    ? \sprintf('This value must match %s.', $otherLabel)
                    : \sprintf('This value must be different from %s.', $otherLabel));
                break;
            }
        }

        return [$normalized, $errors];
    }

    /**
     * After a failed save, reveal whichever container is hiding an errored field
     * (SCH-10), walking the whole tree. The per-container logic is the
     * {@see focusContainer()} hook so subclasses ({@see WizardForm}) can teach it
     * about their own containers.
     *
     * @param list<Component> $components
     */
    protected function focusErrors(array $components): void
    {
        foreach ($components as $component) {
            $this->focusContainer($component, array_keys($this->errors));
            $this->focusErrors($component->getChildComponents());
        }
    }

    /**
     * Reveal one container if it holds an errored field. The base handles
     * {@see Tabs} (switch to the first errored tab); override to add containers.
     *
     * @param list<string> $erroredFields
     */
    protected function focusContainer(Component $component, array $erroredFields): void
    {
        if ($component instanceof Tabs) {
            foreach ($component->getTabs() as $tab) {
                if ([] !== array_intersect($this->fieldNamesIn($tab), $erroredFields)) {
                    $this->activeTabs[$component->getId()] = $tab->getId();
                    break;
                }
            }
        }
    }

    /**
     * Field names anywhere under a layout node.
     *
     * @return list<string>
     */
    protected function fieldNamesIn(Component $node): array
    {
        $names = [];
        foreach ($this->fieldsIn($node) as $field) {
            $names[] = $field->getName();
        }

        return $names;
    }

    /**
     * Fields anywhere under a layout node.
     *
     * @return list<Field>
     */
    protected function fieldsIn(Component $node): array
    {
        $fields = [];
        foreach ($node->getChildComponents() as $child) {
            if ($child instanceof Field) {
                $fields[] = $child;

                continue;
            }
            foreach ($this->fieldsIn($child) as $nested) {
                $fields[] = $nested;
            }
        }

        return $fields;
    }

    private function repeatable(string $name): ?RepeatableField
    {
        foreach ($this->getFields() as $field) {
            if ($field->getName() === $name && $field instanceof RepeatableField) {
                return $field;
            }
        }

        return null;
    }

    protected function schema(): Schema
    {
        if (null !== $this->schemaCache) {
            return $this->schemaCache;
        }

        $schema = $this->resourceObject()->form(new Schema());

        // When hosted by a relation manager, layer the relation's form override
        // (a dedicated using() config, else the inline Relation::form() closure)
        // over the target resource's form (REL-19).
        $relation = $this->hostRelation();
        if (null !== $relation) {
            $configuration = $relation->resolveConfiguration();
            $schema = null !== $configuration ? $configuration->form($schema) : $relation->applyForm($schema);
        }

        return $this->schemaCache = $schema;
    }

    private function hostRelation(): ?Relation
    {
        if ('' === $this->relationResource || '' === $this->relationName) {
            return null;
        }

        foreach ($this->registry->getBySlug($this->relationResource)->relations() as $relation) {
            if ($relation->getName() === $this->relationName) {
                return $relation;
            }
        }

        return null;
    }

    private function resourceObject(): AdminResource
    {
        return $this->registry->getBySlug($this->resource);
    }

    /**
     * @return class-string
     */
    private function entityClass(): string
    {
        return $this->resourceObject()->getEntityClass();
    }

    private function loadEntity(): ?object
    {
        if (null === $this->entityId) {
            return null;
        }

        // Resolve within the resource's scope: an id outside scopeQuery() is not
        // editable through this form even when posted straight to its endpoint.
        return $this->dataProvider->find(
            $this->entityClass(),
            $this->entityId,
            $this->resourceObject()->scopeFilters(),
            $this->resourceObject()->getIdentifierField(),
        );
    }

    private function newEntity(): object
    {
        $class = $this->entityClass();

        return new $class();
    }

    private function readId(object $entity): ?string
    {
        return RecordIdentifier::read($entity, $this->resourceObject()->getIdentifierField(), $this->accessor);
    }
}
