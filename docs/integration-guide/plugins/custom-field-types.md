# Custom field types (from a plugin)

> A new form widget — a star-rating picker, a country selector — shipped from a
> plugin bundle: a `Field` subclass plus a Twig widget template, with an optional
> Stimulus controller for client-side interactivity.

## When to use

Reach for a custom field type when the built-in fields don't cover a value you
edit in forms and you want to package it for reuse. A field is a value object: a
PHP class + a Twig template, with no registration. The form renderer never
switches on field type — each field declares the template that renders its
widget, and the wrapper `include`s it.

> Defining a field type **inside one app** is identical — see
> [forms/custom-fields](../forms/custom-fields.md). This page focuses on the
> *plugin* concerns: the template namespace, shipping a Stimulus controller from
> the bundle, and the Live-Component binding gotcha.

## The contract

Extend `Atrium\Form\Field\Field` (or a concrete built-in field, to reuse its
behaviour). You typically override two methods:

| Method | Purpose | Default |
| --- | --- | --- |
| `getType(): string` | Semantic id for the widget (used to derive the default template). | abstract — must implement |
| `getWidgetTemplate(): string` | The Twig template that renders the input widget. Point it at your bundle's namespace. | `@Atrium/components/form/widget/{type}.html.twig` |

In a plugin, override `getWidgetTemplate()` to a **foreign Twig namespace** — your
bundle's `@AcmeReports` — so the template ships with the plugin rather than the
app:

```php
<?php

declare(strict_types=1);

namespace Acme\Reports\Field;

use Atrium\Form\Field\Field;

final class RatingField extends Field
{
    public function getType(): string
    {
        return 'rating';
    }

    public function getWidgetTemplate(): string
    {
        return '@AcmeReports/form/widget/rating.html.twig';
    }
}
```

Remember to **exclude** `src/Field/` from service auto-registration in your
bundle — fields are value objects, not services (see
[plugins/overview](overview.md#the-bundle-skeleton)).

Use it in any resource form exactly like a built-in field:

```php
public function form(Schema $schema): Schema
{
    return $schema->fields([
        TextField::make('name')->required(),
        RatingField::make('rating')->label('Your rating'),
    ]);
}
```

## What the widget template receives

The field wrapper computes a shared context and passes it to your template:

| Variable | What it is |
| --- | --- |
| `field` | Your field instance — call its getters (`field.getLabel()`, `field.isDisabled()`, …). |
| `name` | The field name; the input id convention is `atrium_{{ name }}`. |
| `model` | The Live Component data-binding expression. Put it on the input as `data-model="{{ model }}"` — this makes the field reactive and persists its value across re-renders. |
| `inputClass` | The standard Tailwind input classes (border, focus ring, dark mode, error state). Reuse it for visual consistency. |

Inside the template, `this` is the `Atrium:Form` Live Component, so
`this.getValue(name)` reads the current value of this field.

## Example template

```twig
{# templates/form/widget/rating.html.twig — ships under @AcmeReports #}
{# The Stimulus controller sits on this widget's own wrapper div — NOT the form
   live root — so it binds correctly (see the gotcha below). #}
<div data-controller="acme-reports--rating" class="mt-1 flex items-center gap-1">
    <input type="hidden" id="atrium_{{ name }}"
           data-acme-reports--rating-target="input"
           data-model="{{ model }}"
           value="{{ this.getValue(name) }}">
    {% for i in 1..5 %}
        <button type="button"
                data-acme-reports--rating-target="star"
                data-action="acme-reports--rating#select"
                data-value="{{ i }}"
                class="text-2xl leading-none text-gray-300 transition-colors hover:text-amber-300">★</button>
    {% endfor %}
</div>
```

## Shipping a Stimulus controller from the bundle

An interactive widget needs a Stimulus controller, and a plugin ships its own —
the same pattern Atrium uses for its notifications controller. Three pieces:

**1. Expose the controllers directory via AssetMapper** in the bundle's
`prependExtension()`:

```php
public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
{
    if (!class_exists(\Symfony\Component\AssetMapper\AssetMapper::class)) {
        return;
    }

    $container->extension('framework', [
        'asset_mapper' => [
            'paths' => [
                \dirname(__DIR__).'/assets/controllers' => 'acme_reports_controllers',
            ],
        ],
    ]);
}
```

**2. Declare the controller in the bundle's `assets/package.json`.** Note the
`importmap` entry for `@symfony/ux-live-component` — it is **required** because
the controller imports `getComponent()` from it (see below):

```json
{
    "name": "acme-reports",
    "version": "1.0.0",
    "symfony": {
        "controllers": {
            "rating": {
                "main": "controllers/rating_controller.js",
                "name": "acme-reports--rating",
                "fetch": "eager",
                "enabled": true
            }
        },
        "importmap": {
            "@hotwired/stimulus": "^3.0.0",
            "@symfony/ux-live-component": "^2.0.0"
        }
    }
}
```

**3. Enable it in the host app's `assets/controllers.json`** (a Symfony Flex
recipe can automate this):

```json
{
    "controllers": {
        "acme-reports": {
            "rating": { "enabled": true, "fetch": "eager" }
        }
    }
}
```

## CRITICAL: pushing the value into the Live Component

This is the gotcha that bites plugin authors. When your controller updates the
form value, **a synthetic `input`/`change` event on a hidden `[data-model]`
input is NOT reliably picked up by Live Components.** Dispatching events does not
work. The robust, correct approach is the official component API: resolve the
host Form component and call `set()` on it directly.

```js
import { Controller } from '@hotwired/stimulus';
import { getComponent } from '@symfony/ux-live-component';

export default class extends Controller {
    static targets = ['input', 'star'];

    async select(event) {
        const value = Number(event.currentTarget.dataset.value);
        this.inputTarget.value = String(value);

        // Resolve the host component by its ROOT element. getComponent() keys on the
        // component's own element and only resolves once it is registered, so we do
        // this lazily at click time (not in connect/initialize) to avoid a
        // connect-order race.
        const root = this.element.closest('[data-controller~="live"]');
        if (!root) {
            return;
        }

        try {
            const component = await getComponent(root);
            // third arg false: update the model WITHOUT forcing a re-render.
            component.set(this._modelPath(), value, false);
        } catch (error) {
            // Not a Live Component (e.g. a static preview) — nothing to sync.
        }
    }

    _modelPath() {
        // Derive the model path from the field's data-model:
        // "norender|formData[rating]" -> "formData.rating"
        const raw = this.inputTarget.getAttribute('data-model') || '';

        return raw.replace(/^[^|]*\|/, '').replace(/\[([^\]]+)\]/g, '.$1');
    }
}
```

Two rules to internalise:

- **Do NOT put the interactive controller element on the Live Component root.**
  The form root already carries `data-controller="live"`; if you attach your
  controller there too you fight the morphing. Put it on the **widget's own
  wrapper div** (as the template above does) and walk up to the live root with
  `.closest('[data-controller~="live"]')`.
- **The model path is derived from `data-model`, not hard-coded.** Stripping the
  `norender|` prefix and converting `[key]` to `.key` keeps the controller
  generic across any field name.

## See also

- [forms/custom-fields](../forms/custom-fields.md) — defining a field type inside
  one app, plus `normalize()`/`toFormValue()` conversion and validation.
- [Custom entry types](custom-entry-types.md) — the read-only sibling for the
  view screen.
- [Plugins overview](overview.md) — the bundle skeleton (excluding `Field/`).
- [Reactive fields](../forms/reactivity.md) — `live()` and dependent fields.
