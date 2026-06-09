# Panel pages

> A standalone admin screen at `/admin/{slug}` that is not tied to a resource —
> a report, a settings page, a plugin's landing page — described by a `PanelPage`
> subclass.

## When to use

Reach for a `PanelPage` when you need a routable screen that isn't a resource's
List/Create/Edit/View. It owns a slug, a title, navigation metadata and an
access check, and it produces a body in one of two modes:

- **Component mode** — return an Atrium `Schema` of layout components, widgets and
  text from `content()`. Use this for a page assembled from Atrium building
  blocks (the same components you use in forms and dashboards).
- **Twig mode** — return a template name from `template()`. The template is
  rendered **into** the panel shell's content region (it does **not** `extends`
  the layout). Use this when you want full markup control.

Like a dashboard, a panel page is a **descriptor class, not a Live Component**:
any reactive widgets it lays out are themselves the Live Components.

A page is auto-discovered via the `atrium.page` tag — in an autoconfigured
bundle or app, just extend `PanelPage`. It is served at `/admin/{slug}`, sharing
the single-segment slug namespace with dashboards and resources; **a slug
collision fails fast** at container build, so you find the clash immediately
rather than at request time.

## Example — component mode

Populate and return the given `Schema`. This page lays out a section with some
text and an embedded widget (here, the plugin's own `SignupsWidget` via a
`WidgetSlot`).

```php
<?php

declare(strict_types=1);

namespace Acme\Reports\Page;

use Acme\Reports\Widget\SignupsWidget;
use Atrium\Content\Text;
use Atrium\Form\Schema;
use Atrium\Layout\Section;
use Atrium\Page\PanelPage;
use Atrium\Widget\WidgetSlot;

final class ReportsPage extends PanelPage
{
    public function getNavigationIcon(): ?string
    {
        return 'chart-bar';
    }

    public function getNavigationGroup(): ?string
    {
        return 'Reports';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Overview')->schema([
                Text::make('Signups across the platform, served by the Acme Reports plugin.'),
                WidgetSlot::make(SignupsWidget::class),
            ]),
        ]);
    }
}
```

Without overriding `getSlug()`, this page is served at `/admin/reports` (the
kebab-case class short name with a trailing `Page` dropped), titled `Reports`.

## Example — twig mode

Return a template name from `template()`; pass variables through
`templateContext()`. The template renders **into** the shell content region — it
does **not** `{% extends %}` an Atrium layout. `template()` returning non-null
wins: when it is set, `content()` is ignored.

```php
<?php

declare(strict_types=1);

namespace Acme\Reports\Page;

use Atrium\Page\PanelPage;

final class AboutPage extends PanelPage
{
    public function getSlug(): string
    {
        return 'acme-about';
    }

    public function getTitle(): string
    {
        return 'About Acme Reports';
    }

    public function getNavigationGroup(): ?string
    {
        return 'Reports';
    }

    public function template(): ?string
    {
        return '@AcmeReports/about.html.twig';
    }

    public function templateContext(): array
    {
        return ['version' => '1.0.0'];
    }
}
```

```twig
{# templates/about.html.twig — rendered into the shell, NOT extending a layout #}
<div class="rounded-2xl border border-gray-200/80 bg-white p-8 shadow-sm dark:border-gray-800/80 dark:bg-gray-900">
    <h2 class="text-xl font-semibold tracking-tight">About Acme Reports</h2>
    <p class="mt-2 max-w-prose text-sm text-gray-500 dark:text-gray-400">
        Full markup control, still inside the Atrium shell. Version {{ version }}.
    </p>
</div>
```

## Access control

`canAccess()` gates **both** the navigation entry and the page itself (the
controller returns `403` when it denies). Override it to integrate the host app's
security — the page is a service, so it may depend on injected services and use
them here:

```php
public function __construct(private readonly Security $security) {}

public function canAccess(): bool
{
    return $this->security->isGranted('ROLE_ADMIN');
}
```

## Navigation metadata

A page registers a navigation entry by default. Override the metadata accessors
to place and label it; return `false` from `shouldRegisterNavigation()` for a
page that is reachable by URL but absent from the sidebar (e.g. a deep-linked
detail screen). `getNavigationGroup()` groups the entry under a heading shared
with dashboards and resources.

## API reference

### `PanelPage` (abstract)

Extend it and override what you need; every method has a sensible default.

| Method | Description |
| --- | --- |
| `getSlug(): string` | URL identifier for `/admin/{slug}` and registry lookup. Defaults to the kebab-case class short name with a trailing `Page` dropped (`MonthlyReportPage` → `monthly-report`). |
| `getTitle(): string` | Page heading and default navigation label. Defaults to the humanised slug. |
| `content(Schema $schema): ?Schema` | **Component-mode body.** Populate and return the schema. Returning `null` (or not overriding) yields an empty page. Ignored when `template()` is non-null. |
| `template(): ?string` | **Twig-mode body.** The template name to render into the shell content region, or `null` (default) to use `content()`. Non-null wins over `content()`. |
| `templateContext(): array` | Context passed to `template()`. Defaults to `[]`. |
| `canAccess(): bool` | Whether the page is reachable. Gates the nav entry and the page (403 when denied). Defaults to `true`. |
| `shouldRegisterNavigation(): bool` | Whether to add a sidebar entry. Defaults to `true`. |
| `getNavigationLabel(): string` | Sidebar label. Defaults to `getTitle()`. |
| `getNavigationIcon(): ?string` | Sidebar icon (Lucide glyph name). Defaults to `null`. |
| `getNavigationGroup(): ?string` | Sidebar group heading (shared with dashboards/resources). Defaults to `null` (ungrouped). |
| `getNavigationSort(): ?int` | Sort weight — lower comes first. `null` sorts after weighted entries, in registration order. |
| `getNavigationBadge(): ?string` | Optional badge text on the nav entry. Defaults to `null`. |
| `getNavigationBadgeColor(): string` | Badge colour. Defaults to `'primary'`. |

> **Slug namespace.** Slugs are shared across panel pages, dashboards and
> resources. A duplicate slug is a fail-fast error at container build, not a
> runtime surprise — rename one of the clashing pages.

## See also

- [Plugins overview](overview.md) — the bundle skeleton and discovery model.
- [Widgets overview](../widgets/overview.md) — `WidgetSlot` and the widgets you
  embed in a component-mode page.
- [Pages overview](../pages/overview.md) — the resource-bound List/Create/Edit
  pages (a different `Page` base).
- [Panel customisation](../panel/customization.md) — the shell a page renders into.
