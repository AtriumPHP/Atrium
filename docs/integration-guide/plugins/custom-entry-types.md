# Custom entry types (from a plugin)

> The read-only sibling of a custom field type: a new entry for the view screen —
> a star display, a status pill — shipped from a plugin as an `Entry` subclass
> plus a Twig template.

## When to use

Reach for a custom entry type when you display a value on a resource's read-only
**view screen** and the built-in entries (`TextEntry`, `IconEntry`, `ImageEntry`,
`ColorEntry`, `CodeEntry`, `KeyValueEntry`, `RepeatableEntry`) don't render it the
way you want. Pair it with a [custom field type](custom-field-types.md): the
field edits the value, the entry displays it.

Like a field, an entry is a value object — a PHP class + a Twig template, with no
registration. Exclude `src/View/` from service auto-registration in your bundle
(see [plugins/overview](overview.md#the-bundle-skeleton)).

## The contract

Extend `Atrium\View\Entry`. The base carries the full shared surface — labelling,
layout, record-aware visibility, state resolution (by name, dot-notation aware),
annotation, links — so you only override what's type-specific:

| Method | Purpose | Default |
| --- | --- | --- |
| `getTemplate(): string` | The Twig template that renders this entry. Point it at your bundle's namespace. | abstract — must implement |
| `viewExtras(mixed $state, object $record): array` | Type-specific descriptor keys (the formatted value, badge/colour flags, …). `$state` is the resolved record value. | abstract — must implement (`protected`) |

```php
<?php

declare(strict_types=1);

namespace Acme\Reports\View;

use Atrium\View\Entry;

final class RatingEntry extends Entry
{
    public function getTemplate(): string
    {
        return '@AcmeReports/view/rating.html.twig';
    }

    protected function viewExtras(mixed $state, object $record): array
    {
        $value = is_numeric($state) ? (int) $state : 0;

        return ['stars' => max(0, min(5, $value))];
    }
}
```

Use it in a resource's view schema exactly like a built-in entry:

```php
public function view(Schema $schema): Schema
{
    return $schema->components([
        TextEntry::make('name'),
        RatingEntry::make('rating')->label('Rating'),
    ]);
}
```

## What the template receives

The layout renderer passes `component` (your entry instance) and `record` (the
loaded record) into the template. Resolve the render descriptor once with
`component.toView(record)`; it merges the shared keys with your `viewExtras()`:

| Key | Source | What it is |
| --- | --- | --- |
| `visible` | base | Whether this entry shows for the record (`visible()`/`hidden()`). |
| `label` | base | The resolved label. |
| `hiddenLabel` | base | Whether the label is suppressed (`hiddenLabel()`). |
| `inlineLabel`, `align`, `alignClass`, `tooltip`, `hint`, `helperText`, `placeholder`, `url`, … | base | The shared presentation bits — see [the View screen](../pages/view.md). |
| *(your keys)* | `viewExtras()` | Everything you returned — here, `stars`. |

A minimal self-rendered template guards on `visible` and draws the label itself:

```twig
{# templates/view/rating.html.twig — ships under @AcmeReports #}
{% set v = component.toView(record) %}
{% if v.visible %}
    <div>
        {% if not v.hiddenLabel %}
            <div class="text-sm font-medium text-gray-500 dark:text-gray-400">{{ v.label }}</div>
        {% endif %}
        <div class="mt-1 text-lg leading-none">
            {%- for i in 1..5 -%}
                <span class="{{ i <= v.stars ? 'text-amber-400' : 'text-gray-300' }}">★</span>
            {%- endfor -%}
        </div>
    </div>
{% endif %}
```

## Mirroring an Atrium entry's wrapper

The self-rendered template above works, but to inherit the full label/value
chrome — inline labels, hints, tooltips, helper text, the empty-state placeholder
— `embed` Atrium's shared entry shell and fill only the `value` block. The shell
resolves `v` for you (the `toView()` descriptor) and is available inside the
block:

```twig
{# templates/view/rating.html.twig — inheriting the shared chrome #}
{% embed '@Atrium/components/view/_field.html.twig' %}
    {% block value %}
        <span class="text-lg leading-none">
            {%- for i in 1..5 -%}
                <span class="{{ i <= v.stars ? 'text-amber-400' : 'text-gray-300' }}">★</span>
            {%- endfor -%}
        </span>
    {% endblock %}
{% endembed %}
```

This is how the built-in entries are written (`ColorEntry`, `CodeEntry`, …), so
your entry picks up the same chrome and stays consistent with the rest of the
view screen. Use the self-rendered form only when you deliberately want full
control of the label/value layout.

## API reference

### `Entry` (abstract)

The read-only sibling of `Field`. Construct with `make($name)` and chain the
shared setters; override the two abstract methods for type-specific behaviour.
Inherited setters include `label()`, `hiddenLabel()`, `inlineLabel()`, `align()`,
`state()`, `getStateUsing()`, `formatStateUsing()`, `default()`, `placeholder()`,
`visible()`, `hidden()`, `tooltip()`, `helperText()`, `hint()`, `icon()`,
`url()`, and the matching getters.

| Method | Description |
| --- | --- |
| `make(string $name): static` | Create the entry. `$name` is the record path (dot-notation aware: `author.name`). |
| `getTemplate(): string` | **Override.** The Twig template that renders this entry. |
| `viewExtras(mixed $state, object $record): array` | **Override (`protected`).** Type-specific descriptor keys merged into `toView()`. |
| `toView(object $record): array` | The render descriptor (shared keys + your `viewExtras()`). Called from the template as `component.toView(record)`; `final`. |

## See also

- [Custom field types](custom-field-types.md) — the editable sibling.
- [Plugins overview](overview.md) — the bundle skeleton (excluding `View/`).
- [The View screen](../pages/view.md) — the built-in entries and the read-only
  view schema your entry plugs into.
