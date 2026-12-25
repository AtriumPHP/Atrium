<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional;

use Atrium\DataProvider\ArrayDataWriter;
use Atrium\Exception\OperationRefused;
use Atrium\Tests\Fixtures\Entity\Tag;
use Atrium\Tests\Fixtures\Resource\HookedTagResource;
use Atrium\Twig\Components\Form;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * The form save path runs the resource's record-lifecycle hooks (mutate +
 * before/after save) and re-checks authorization server-side.
 */
final class FormHooksTest extends KernelTestCase
{
    use InteractsWithLiveComponents;

    protected function setUp(): void
    {
        HookedTagResource::reset();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        HookedTagResource::reset();
        restore_exception_handler();
    }

    public function testCreateRunsMutateAndBeforeAfterSave(): void
    {
        $component = $this->createLiveComponent('Atrium:Form', ['resource' => 'hooked-tag']);
        $component->set('formData', ['name' => 'Hello World', 'slug' => '']);
        $component->call('save');

        // mutateFormDataBeforeSave derived the slug; the hooks saw the entity.
        self::assertSame(['create:Hello World'], HookedTagResource::$beforeSaved);
        self::assertSame(['create:hello-world'], HookedTagResource::$afterSaved);

        $created = $this->writer()->records[Tag::class] ?? [];
        self::assertCount(1, $created);
        self::assertInstanceOf(Tag::class, $created[0]);
        self::assertSame('hello-world', $created[0]->slug);
    }

    public function testCreateGoesThroughTheResourcePersistenceHook(): void
    {
        $component = $this->createLiveComponent('Atrium:Form', ['resource' => 'hooked-tag']);
        $component->set('formData', ['name' => 'Hello World', 'slug' => '']);
        $component->call('save');

        // The resource's handleRecordCreation hook ran (an app can route the
        // write through its own service), and the record was still persisted.
        self::assertSame(['hello-world'], HookedTagResource::$created);
        self::assertCount(1, $this->writer()->records[Tag::class] ?? []);
    }

    public function testBeforeValidateNormalisesInputAndAfterValidateRuns(): void
    {
        $component = $this->createLiveComponent('Atrium:Form', ['resource' => 'hooked-tag']);
        $component->set('formData', ['name' => '  Spaced  ', 'slug' => '']);
        $component->call('save');

        // mutateFormDataBeforeValidate trimmed the name *before* validation, so
        // the trimmed value is what was validated and persisted.
        self::assertSame(['create:Spaced'], HookedTagResource::$validated);

        $created = $this->writer()->records[Tag::class] ?? [];
        self::assertCount(1, $created);
        self::assertInstanceOf(Tag::class, $created[0]);
        self::assertSame('Spaced', $created[0]->name);
        self::assertSame('spaced', $created[0]->slug);
    }

    public function testAfterValidateIsSkippedOnAnInvalidSubmit(): void
    {
        $component = $this->createLiveComponent('Atrium:Form', ['resource' => 'hooked-tag']);
        // name is required — an empty value fails validation.
        $component->set('formData', ['name' => '', 'slug' => '']);
        $component->call('save');

        self::assertSame([], HookedTagResource::$validated, 'afterValidate runs only on a valid submit.');
        self::assertSame([], $this->writer()->records[Tag::class] ?? []);
    }

    public function testFillSeedsDefaultsOnCreate(): void
    {
        $component = $this->createLiveComponent('Atrium:Form', ['resource' => 'hooked-tag']);

        // mutateFormDataBeforeFill now runs on create, so it can seed defaults.
        $instance = $component->component();
        self::assertInstanceOf(Form::class, $instance);
        self::assertSame('Seeded', $instance->formData['name'] ?? null);
    }

    public function testSaveIsRefusedWhenCreationIsNotAuthorized(): void
    {
        HookedTagResource::$allowCreate = false;

        $component = $this->createLiveComponent('Atrium:Form', ['resource' => 'hooked-tag']);
        $component->set('formData', ['name' => 'Nope', 'slug' => '']);
        $component->call('save');

        self::assertSame([], HookedTagResource::$beforeSaved);
        self::assertSame([], $this->writer()->records[Tag::class] ?? []);
    }

    public function testEditingAVanishedRecordWritesNothing(): void
    {
        // entityId that no longer resolves must not create a blank entity.
        $component = $this->createLiveComponent('Atrium:Form', [
            'resource' => 'hooked-tag',
            'entityId' => '999999',
        ]);
        $component->set('formData', ['name' => 'Ghost', 'slug' => '']);
        $component->call('save');

        self::assertSame([], HookedTagResource::$beforeSaved);
        self::assertSame([], $this->writer()->records[Tag::class] ?? []);
    }

    public function testEditFormDoesNotExposeAnUneditableRecord(): void
    {
        HookedTagResource::$allowEdit = false;

        $component = $this->createLiveComponent('Atrium:Form', [
            'resource' => 'hooked-tag',
            'entityId' => '3',
        ]);

        // The record's data must not be hydrated into the form.
        $instance = $component->component();
        self::assertInstanceOf(Form::class, $instance);
        self::assertSame([], $instance->formData);
    }

    public function testAResourceCanSaveTheEditFormItself(): void
    {
        HookedTagResource::$takeOver = true;

        $this->saveTagThree(['name' => 'By command', 'slug' => 'by-command']);

        self::assertSame(['name' => 'By command', 'slug' => 'by-command'], HookedTagResource::$takenOver);
        self::assertSame([], HookedTagResource::$beforeSaved);
        self::assertSame([], HookedTagResource::$updated);
    }

    public function testAParentsKeyOverridesASubmittedOneWhenTheResourceSavesItself(): void
    {
        HookedTagResource::$takeOver = true;

        $component = $this->createLiveComponent('Atrium:Form', ['resource' => 'hooked-tag', 'entityId' => '3', 'presetValues' => ['slug' => 'tag-03']]);
        $component->set('formData', ['name' => 'Name', 'slug' => 'another-parent'])->call('save');

        self::assertSame(['name' => 'Name', 'slug' => 'tag-03'], HookedTagResource::$takenOver);
    }

    public function testARecordMovedToAnotherParentIsNotPulledBack(): void
    {
        // The form was opened when the record still belonged to another parent.
        $component = $this->createLiveComponent('Atrium:Form', ['resource' => 'hooked-tag', 'entityId' => '3', 'presetValues' => ['slug' => 'previous-parent']]);
        $component->set('formData', ['name' => 'Name', 'slug' => 'tag-03'])->call('save');

        $form = $component->component();
        self::assertInstanceOf(Form::class, $form);
        self::assertFalse($form->saved);
        self::assertSame([], HookedTagResource::$updated);
    }

    public function testARefusedCreateStaysACreate(): void
    {
        HookedTagResource::$refuseAfterSave = true;
        $component = $this->createLiveComponent('Atrium:Form', ['resource' => 'hooked-tag']);
        $component->set('formData', ['name' => 'Name', 'slug' => 'slug'])->call('save');

        $form = $component->component();
        self::assertInstanceOf(Form::class, $form);
        self::assertNull($form->entityId);
        self::assertSame('create', $form->operation());
    }

    public function testARefusalNamingAFieldBecomesItsError(): void
    {
        HookedTagResource::$refusal = new OperationRefused('Already taken', 'slug');

        $form = $this->saveTagThree(['name' => 'Name', 'slug' => 'taken']);

        self::assertSame(['slug' => 'Already taken'], $form->errors);
        self::assertFalse($form->saved);
        self::assertSame([], HookedTagResource::$updated);
    }

    public function testARefusalWithoutAFieldLeavesTheFormUnsaved(): void
    {
        HookedTagResource::$refusal = new OperationRefused('Changed by someone else');

        $form = $this->saveTagThree(['name' => 'Name', 'slug' => 'slug']);

        self::assertSame([], $form->errors);
        self::assertFalse($form->saved);
    }

    /**
     * @param array<string, string> $data
     */
    private function saveTagThree(array $data): Form
    {
        $component = $this->createLiveComponent('Atrium:Form', ['resource' => 'hooked-tag', 'entityId' => '3']);
        $component->set('formData', $data)->call('save');
        $form = $component->component();
        self::assertInstanceOf(Form::class, $form);

        return $form;
    }

    private function writer(): ArrayDataWriter
    {
        $writer = self::getContainer()->get(ArrayDataWriter::class);
        self::assertInstanceOf(ArrayDataWriter::class, $writer);

        return $writer;
    }
}
