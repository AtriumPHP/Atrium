# PRD — Plugin system (Phase 6, part 2)

> **Status:** design approved 2026-06-08. Scope: a Symfony-native plugin model
> (`PLG-*`) that lets a third-party package extend a panel with standalone pages,
> field types, infolist entry types, and widgets, plus a thin introspection
> contract. The other half of PRD §10 Phase 6 (Notifications, `NTF-01/02`) shipped
> in its own cycle; persisted notifications (`NTF-03`) remain deferred.

## 1. Summary

A **plugin** in Atrium is a **Symfony bundle**. The framework leans on Symfony's
existing discovery machinery — bundle autoconfiguration, tagged services, and the
bundle template/asset conventions — so that a package which ships `AdminResource`,
`Widget`, and `Dashboard` subclasses is discovered with **zero extra wiring** the
moment it is `composer require`d and its bundle is registered.

On top of that, this cycle adds the **missing extension seams** a real plugin
needs:

- **`PanelPage`** — a standalone admin page (its own route + nav entry) that
  renders either a component `Schema` or its own Twig template, inside the panel
  shell. This is the one genuine gap in the current architecture.
- **`PluginInterface` + `PluginRegistry`** — a thin **introspection** contract
  (name / version / description) so installed plugins can be listed. It does
  **not** perform registration; bundles + tags do that.
- **Field & entry extensibility** — confirm and harden that a plugin can ship a
  new form `Field` type and a new infolist `Entry` type (with its own Twig
  template namespace and, optionally, its own Stimulus controller) without any
  core registry.

Everything is proven end-to-end by a real example package, `atriumphp/acme-reports`,
installed into the playground through a Composer **path repository** — exercising
the true `composer require` + autoconfiguration install path the PRD §10 Phase 6
acceptance calls for.

## 2. Goals / non-goals

**Goals**

- A plugin = a Symfony bundle; resources / widgets / dashboards it ships are
  auto-discovered with no Atrium-specific registration step.
- A plugin can serve a **standalone page** at `/admin/{slug}` that appears in the
  navigation, is access-gated, and renders inside the panel shell — using either
  Atrium layout components or its own Twig template.
- A plugin can ship a **custom form field type** (with its own widget template and
  optional Stimulus controller) usable in any resource `form()`.
- A plugin can ship a **custom infolist entry type** usable in any resource
  `view()`.
- A plugin can ship a **widget** usable on dashboards, view-screen bands, and
  inside a `PanelPage`.
- Installed plugins are **introspectable** (a registry + a console command).
- An example plugin demonstrates **all** of the above, installed the real way
  (Composer require + autoconfiguration), and is browser-verified in the
  playground.

**Non-goals**

- An imperative `register(Panel $panel)` registration API (Filament-style).
  Registration is Symfony-native (bundles + tags); `PluginInterface` is
  introspection only.
- Plugin enable/disable toggling, settings UIs, a plugin marketplace, dependency
  resolution between plugins, or remote install. Out of scope.
- `NTF-03` persisted notifications. Deferred, separate cycle.
- The `make:atrium:resource` / `make:atrium:plugin` makers. Still deferred.
- Multi-panel support (more than one independent admin panel per app). The
  current single-panel model is unchanged.

## 3. Architecture

### 3.1 The hybrid model

Discovery is **Symfony-native** and already in place:

- `AdminResource`, `Widget`, `Dashboard` subclasses are auto-tagged via
  `registerForAutoconfiguration()` in `AtriumBundle::loadExtension()` and
  collected through tagged iterators into their registries.
- A bundle's `templates/` directory is auto-registered by Symfony under the
  `@BundleName` Twig namespace (e.g. `@AcmeReports`).
- A bundle registers its own AssetMapper paths and Stimulus controllers in its
  **own** `prependExtension()` — exactly the mechanism Atrium itself uses for the
  notifications Stimulus controller.

Therefore a plugin that ships a bundle gets resources, widgets, dashboards,
templates and assets **for free**. This cycle only adds what is genuinely
missing.

### 3.2 `PanelPage` (new — the core deliverable)

A standalone page is modelled exactly like a `Dashboard`: an abstract descriptor
class (a controller/descriptor, **not** a Live Component — CLAUDE.md rule #5),
auto-discovered via a new `atrium.page` tag into a `PanelPageRegistry`, joining
the **same single-segment slug namespace** as dashboards and resources.

```php
abstract class PanelPage
{
    // identity + routing
    public function getSlug(): string;                 // default: kebab(short class name minus trailing "Page")
    public function getTitle(): string;                // page heading; default from slug

    // navigation metadata (same shape/semantics as Dashboard)
    public function shouldRegisterNavigation(): bool;  // default true
    public function getNavigationLabel(): string;      // default getTitle()
    public function getNavigationIcon(): ?string;      // default null
    public function getNavigationGroup(): ?string;     // default null
    public function getNavigationSort(): int;          // default 0

    // authorization (gates BOTH the nav entry and the page → 403)
    public function canAccess(): bool;                 // default true

    // body — a page returns ONE of the two modes:
    public function content(Schema $schema): ?Schema;  // component mode (default); null if using template()
    public function template(): ?string;               // twig mode; null (default) → use content()
    public function templateContext(): array;          // context for twig mode; default []
}
```

**Routing.** No new route is needed: the existing single-segment catch-all
`/admin/{slug}` → `AdminController::page()` is extended so its resolution order
becomes **dashboards → panel pages → resource list**. `assertNoSlugCollisions()`
is extended to include panel-page slugs, so any slug used by more than one of
{dashboard, page, resource} throws at build/boot — fail fast.

**Rendering.**
- *Component mode* (`content()` returns a `Schema`): rendered through the existing
  schema renderer, identical to how dashboards/views compose components — so a
  page can embed any layout component, `Text`, a widget slot, even a table.
- *Twig mode* (`template()` returns a name): Atrium renders the panel shell and
  drops the plugin's template **into the content region** (an `include`-style
  render, **not** `{% extends '@Atrium/admin/layout' %}`). The author writes only
  body markup and keeps the sidebar, nav highlighting, breadcrumbs, branding and
  auth automatically. The shell change of one block name can never break a plugin
  page.

A page that returns non-null from both `content()` and `template()` is a
programming error; the controller treats `template()` non-null as "twig mode" and
ignores `content()` (documented precedence), keeping the contract unambiguous.

### 3.3 Field & entry extensibility (no registry)

Form fields and infolist entries are **value objects**, not services — a resource
`new`s them up in `form()` / `view()` (`RatingField::make('score')`). Both
implement the uniform `Atrium\Layout\Component` contract, whose `getTemplate()`
the schema renderer simply `include`s for every node (a field also exposes
`getWidgetTemplate()` for its inner widget). Nothing in the renderer is
type-specific. A plugin field/entry type therefore needs **no registration at
all** — it returns its own template path:

```php
final class RatingField extends Field
{
    protected function getType(): string { return 'rating'; }
    public function getWidgetTemplate(): string { return '@AcmeReports/form/widget/rating.html.twig'; }
}
```

Work for this cycle:

1. **Audit** the `Field` and `Entry` base classes and the recursive schema
   renderer for any hardcoded `@Atrium`-namespace assumption that would prevent a
   foreign template from rendering. Fix anything found so a non-`@Atrium`
   template path renders cleanly.
2. Confirm the bases are genuinely extensible from outside the namespace
   (`abstract`, no `@internal` on the methods a plugin must override, no
   `final` blocking subclassing).
3. The example `RatingField` ships a **Stimulus controller** (interactive star
   picker) through the plugin bundle's own `assets/` + `controllers.json` +
   AssetMapper path in *its* `prependExtension()` — proving plugin-owned reactive
   assets work end-to-end, the same way Atrium ships its notifications controller.
4. Document both as first-class extension points in the integration guide.

### 3.4 Widgets (already free, validated)

`Widget` subclasses already auto-tag `atrium.widget` → `WidgetRegistry`. The
example plugin ships `SignupsWidget` and proves it can be: embedded in the
plugin's own `PanelPage` (component mode), and dropped onto the app's existing
dashboard. Expected core change: none — this is an end-to-end validation plus
documentation.

### 3.5 `PluginInterface` + `PluginRegistry` (thin introspection)

```php
interface PluginInterface
{
    public function name(): string;        // 'Acme Reports'
    public function version(): string;     // '1.0.0'
    public function description(): string; // one line
}
```

Auto-tagged `atrium.plugin` → `PluginRegistry` (a tagged-iterator service that
mirrors `ResourceRegistry`). It performs **no registration** — it exists so the
panel can answer "what plugins are installed?". Surfaced via a
`php bin/console atrium:plugins` console command listing name / version /
description. The example plugin implements the interface; implementing it is
**optional** for a plugin (a bundle that only ships resources is still a valid
plugin), but recommended so it appears in the listing.

### 3.6 Dependency direction

`PanelPage`, `PluginInterface`, `PluginRegistry` live in core (no Doctrine, no
sideways builder deps). `PanelPage::content()` depends on `Schema` (already a core
contract). Nothing here introduces a circular or sideways package dependency; the
plugin model is purely additive to the existing downward-pointing graph.

## 4. Functional requirements

| ID | Requirement |
|---|---|
| `PLG-01` | A plugin is a Symfony bundle; its `AdminResource`/`Widget`/`Dashboard` subclasses are auto-discovered with no Atrium-specific registration. |
| `PLG-02` | `PanelPage` abstract descriptor: slug, title, nav metadata, `canAccess()`, and a body via `content(Schema)` **or** `template()`+`templateContext()`. |
| `PLG-03` | `PanelPage` subclasses are auto-discovered via the `atrium.page` tag into `PanelPageRegistry`. |
| `PLG-04` | `/admin/{slug}` resolves **dashboards → panel pages → resource list**; `PanelPage` is access-gated (403 when `canAccess()` is false) and contributes a navigation entry (label/icon/group/sort, gated + hideable). |
| `PLG-05` | Slug collisions across {dashboard, page, resource} throw at build/boot (`assertNoSlugCollisions()` extended). |
| `PLG-06` | Twig-mode page renders its template **into** the panel shell content region (not `extends`); component-mode page renders its `Schema` through the existing renderer. `template()` non-null takes precedence over `content()`. |
| `PLG-07` | A plugin can ship a custom `Field` subclass with its own widget template namespace and optional Stimulus controller, usable in any resource `form()` with no registration. |
| `PLG-08` | A plugin can ship a custom infolist `Entry` subclass with its own template namespace, usable in any resource `view()` with no registration. |
| `PLG-09` | The `Field`/`Entry` bases and the schema renderer render a foreign (`@AcmePlugin`) template namespace cleanly (no hardcoded `@Atrium` assumption). |
| `PLG-10` | `PluginInterface` (name/version/description) + `PluginRegistry` collected via the `atrium.plugin` tag; implementing it is optional. |
| `PLG-11` | `php bin/console atrium:plugins` lists installed plugins (name, version, description). |
| `PLG-12` | Example package `atriumphp/acme-reports` (own `composer.json` + bundle) installs into the playground via a Composer path repository and demonstrates every extension point. |
| `PLG-13` | Atrium's own functional suite contains a minimal fixture plugin bundle proving discovery/routing/collision/registry without the playground. |

## 5. Components & files

**Core (atrium repo):**

- `src/Page/PanelPage.php` — abstract descriptor (new).
- `src/Page/PanelPageRegistry.php` — tagged-iterator registry (new).
- `src/AtriumBundle.php` — `registerForAutoconfiguration(PanelPage)` → `atrium.page` (modify).
- `config/services.php` — register `PanelPageRegistry`, wire it into `AdminController`, register the `atrium:plugins` command, register `PluginRegistry` (modify).
- `src/Controller/AdminController.php` — extend `page()` dispatch order, `assertNoSlugCollisions()`, nav builder (panel-page nav items), and add the page render path (component + twig modes) (modify).
- `templates/admin/page.html.twig` — shell wrapper that renders a `PanelPage` body (component schema or included template) (new).
- `src/Plugin/PluginInterface.php` — introspection contract (new).
- `src/Plugin/PluginRegistry.php` — tagged-iterator registry (new).
- `src/Command/ListPluginsCommand.php` — `atrium:plugins` (new).
- `src/Form/Field/Field.php`, `src/View/Entry.php` (both implement `src/Layout/Component.php`) + the schema renderer — extensibility audit/harden (modify only if a hardcoded `@Atrium` assumption is found).

**Example plugin (playground repo): `atrium-playground/packages/acme-reports/`**

- `composer.json` — `atriumphp/acme-reports`, PSR-4, requires `atriumphp/atrium`.
- `src/AcmeReportsBundle.php` — bundle + `prependExtension()` (AssetMapper path for its Stimulus controller).
- `src/AcmeReportsPlugin.php` — `PluginInterface`.
- `src/Page/ReportsPage.php` — component mode, embeds `SignupsWidget`.
- `src/Page/AboutPage.php` — twig mode (escape-hatch demo).
- `src/Field/RatingField.php` + `templates/form/widget/rating.html.twig` + `assets/controllers/rating_controller.js` + `assets/package.json` + `controllers.json` entry.
- `src/View/RatingEntry.php` + `templates/view/rating.html.twig`.
- `src/Widget/SignupsWidget.php` (+ template if a new widget family; otherwise extends `StatsWidget`/`ChartWidget`).
- `atrium-playground/composer.json` — path repository → `packages/*`; `config/bundles.php` — register `AcmeReportsBundle`; `assets/controllers.json` — reference the plugin's Stimulus package.

**Atrium functional fixture:** `tests/Functional/Fixtures/Plugin/` — a minimal
bundle with one `PanelPage`, one `PluginInterface` impl; registered in the test
kernel.

## 6. Testing

- **Unit:** `PanelPage` defaults (slug derivation, nav defaults, mode precedence);
  `PluginRegistry`/`PanelPageRegistry` add + lookup + duplicate handling.
- **Functional (test kernel):** `atrium.page` autoconfiguration discovers the
  fixture page; `/admin/{slug}` renders it (component mode) inside the shell; a
  twig-mode page renders its template into the shell; `canAccess()=false` → 403
  and no nav entry; slug collision across dashboard/page/resource throws;
  `PluginRegistry` lists the fixture plugin; `atrium:plugins` command output.
- **Field/entry extensibility:** a test field type defined in the test namespace
  returning a non-`@Atrium` template renders through the schema renderer.
- **Playground browser-verify (Playwright MCP):** `ReportsPage` renders in shell +
  nav with the widget; the Twig `AboutPage` renders; `RatingField` star picker is
  interactive in a form and persists; `RatingEntry` renders on a view screen; the
  plugin widget appears on the dashboard; `atrium:plugins` lists `acme-reports`.

## 7. Milestones

- **PLG-M1** — `PanelPage` + `PanelPageRegistry` + `atrium.page` tag + `page()`
  dispatch/collision/nav wiring + render (both modes) + `page.html.twig` +
  unit/functional tests.
- **PLG-M2** — `PluginInterface` + `PluginRegistry` + `atrium.plugin` tag +
  `atrium:plugins` command + tests.
- **PLG-M3** — field/entry extensibility audit + harden + tests + docs.
- **PLG-M4** — example `atriumphp/acme-reports` package + path-repo wiring in the
  playground + playground browser-verify of every extension point.
- **PLG-M5** — integration-guide `plugins/` section (PanelPage, custom field type,
  custom entry type, PluginInterface, "build a plugin" walkthrough), `CHANGELOG`
  (flag `PanelPage`/`PluginInterface` as new public API), PRD §10 Phase 6 update.

Each milestone ends green on `composer test && composer phpstan && composer cs`.

## 8. Risks & decisions

- **Twig-mode shell coupling.** Mitigated by rendering the template *into* the
  content region rather than `extends`, so plugin pages don't depend on shell
  block names.
- **Slug namespace crowding.** Dashboards, pages and resources now share one
  single-segment namespace; the existing fail-fast collision check is extended to
  all three so a clash is a boot error, never a silent shadow.
- **Field/entry renderer assumptions.** The one core risk is a hardcoded
  `@Atrium` path in the renderer/bases; PLG-M3 audits and fixes this explicitly
  before the example plugin depends on it.
- **PluginInterface scope creep.** Held to introspection only this cycle;
  enable/disable, settings and dependencies are explicit non-goals.
