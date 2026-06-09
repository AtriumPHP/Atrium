# Plugin System Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let a third-party Symfony bundle extend an Atrium panel with standalone pages, custom field/entry types, and widgets — discovered the Symfony-native way — plus a thin introspection contract, proven end-to-end by an example package.

**Architecture:** A plugin *is* a Symfony bundle; resources/widgets/dashboards it ships already auto-discover. This plan adds the missing seams: a `PanelPage` descriptor (its own route + nav, rendering either an Atrium `Schema` or its own Twig template into the shell), a `PluginInterface`/`PluginRegistry` for introspection, and confirmation that field/entry types are externally extensible through the uniform `Component::getTemplate()` seam.

**Tech Stack:** PHP 8.4, Symfony 8.1 (FrameworkBundle, TwigBundle), Symfony UX Live/Twig Components, AssetMapper + StimulusBundle, PHPUnit, PHPStan (max), PHP-CS-Fixer (Symfony ruleset).

**Conventions for every task:**
- `declare(strict_types=1);` in every PHP file. `final` classes unless meant to be extended (`PanelPage` is `abstract`). `@internal` on non-public-API methods.
- Gates after each task: `composer test && composer phpstan && composer cs`. If `composer cs` flags formatting, run `composer cs:fix` and re-check.
- Commit messages reference the requirement ID (e.g. `PLG-02`). **No `Co-Authored-By` / "Generated with" trailer.**
- The Atrium repo is at `/Users/marcinjagielnicki/Projects/atrium`; the playground at `/Users/marcinjagielnicki/Projects/atrium-playground` (separate repo, no remote, runs on SQLite, dev server on `:8000`, vendor/atriumphp/atrium symlinked to `../../../atrium`).

**Public-API note:** `PanelPage`, `PluginInterface`, `PanelPageRegistry`, `PluginRegistry` are new public API — flag them in `CHANGELOG.md` (Task 18). `PanelPage`/`PluginInterface` signatures must be treated as a BC contract thereafter.

---

## File Structure

**Core — atrium repo (`src/`):**
- `src/Page/PanelPage.php` — abstract standalone-page descriptor (identity, nav, auth, body via `content()`/`template()`).
- `src/Page/PanelPageRegistry.php` — slug-indexed registry, mirrors `DashboardRegistry`.
- `src/Plugin/PluginInterface.php` — introspection contract (name/version/description).
- `src/Plugin/PluginRegistry.php` — tagged-iterator registry of plugins.
- `src/Command/ListPluginsCommand.php` — `atrium:plugins` console listing.
- `src/AtriumBundle.php` — add `registerForAutoconfiguration` for `PanelPage` (`atrium.page`) and `PluginInterface` (`atrium.plugin`).
- `config/services.php` — register the two registries + the command; inject `PanelPageRegistry` into `AdminController`.
- `src/Controller/AdminController.php` — extend `page()` dispatch, `assertNoSlugCollisions()`, `panel()` nav, add `renderPage()`.
- `templates/admin/page.html.twig` — shell wrapper rendering a `PanelPage` body.
- `templates/admin/layout.html.twig` — add a `Pages` nav group.

**Core — atrium tests (`tests/`):**
- `tests/Page/PanelPageTest.php`, `tests/Page/PanelPageRegistryTest.php`, `tests/Plugin/PluginRegistryTest.php` — unit.
- `tests/Functional/Fixtures/Page/{ReportPanelPage,TwigPanelPage,ForbiddenPanelPage,CollidingPanelPage}.php`, `tests/Functional/Fixtures/Plugin/SamplePlugin.php`, `tests/Functional/Fixtures/Field/StarsField.php` + template — fixtures.
- `tests/Functional/PanelPageTest.php`, `tests/Functional/PluginRegistryTest.php`, `tests/Functional/ListPluginsCommandTest.php`, `tests/Functional/ForeignFieldTemplateTest.php` — functional.
- `tests/Functional/AtriumTestKernel.php` — register the new fixtures.

**Example plugin — playground repo (`packages/acme-reports/`):** see Tasks 10–12.

---

## PLG-M1 — PanelPage core

### Task 1: `PanelPage` abstract descriptor

**Files:**
- Create: `src/Page/PanelPage.php`
- Test: `tests/Page/PanelPageTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace Atrium\Tests\Page;

use Atrium\Form\Schema;
use Atrium\Page\PanelPage;
use PHPUnit\Framework\TestCase;

final class PanelPageTest extends TestCase
{
    public function testSlugIsKebabClassShortNameMinusPageSuffix(): void
    {
        self::assertSame('monthly-report', (new MonthlyReportPage())->getSlug());
    }

    public function testTitleDefaultsFromSlug(): void
    {
        self::assertSame('Monthly report', (new MonthlyReportPage())->getTitle());
    }

    public function testNavigationDefaults(): void
    {
        $page = new MonthlyReportPage();
        self::assertTrue($page->shouldRegisterNavigation());
        self::assertSame('Monthly report', $page->getNavigationLabel());
        self::assertNull($page->getNavigationIcon());
        self::assertNull($page->getNavigationGroup());
        self::assertNull($page->getNavigationSort());
        self::assertNull($page->getNavigationBadge());
        self::assertSame('primary', $page->getNavigationBadgeColor());
    }

    public function testAccessDefaultsOpen(): void
    {
        self::assertTrue((new MonthlyReportPage())->canAccess());
    }

    public function testComponentModeByDefault(): void
    {
        $page = new MonthlyReportPage();
        self::assertNull($page->template());
        self::assertSame([], $page->templateContext());
        self::assertInstanceOf(Schema::class, $page->content(new Schema()));
    }
}

final class MonthlyReportPage extends PanelPage
{
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `vendor/bin/phpunit tests/Page/PanelPageTest.php`
Expected: FAIL — `Atrium\Page\PanelPage` not found.

- [ ] **Step 3: Implement `PanelPage`**

```php
<?php

declare(strict_types=1);

namespace Atrium\Page;

use Atrium\Form\Schema;

/**
 * Base class for a standalone panel page (PLG-02) — a routable screen that is
 * not tied to a resource: a report, a settings screen, a plugin's landing page.
 *
 * Like a {@see \Atrium\Dashboard\Dashboard}, a panel page is a
 * controller/descriptor class, NOT a Live Component (CLAUDE.md rule #5): any
 * reactive widgets it lays out are the Live Components. Subclasses are
 * autoconfigured via the `atrium.page` tag and resolved by slug through
 * {@see PanelPageRegistry}; the page is served at `/admin/{slug}`, sharing the
 * single-segment slug namespace with dashboards and resources.
 *
 * A page produces its body in one of two modes:
 *  - component mode (default): return an Atrium {@see Schema} from {@see content()};
 *  - twig mode: return a template name from {@see template()} (and optionally a
 *    {@see templateContext()}). The template is rendered INTO the panel shell.
 *
 * If {@see template()} is non-null the page is in twig mode and {@see content()}
 * is ignored.
 *
 * This signature is part of the public API contract — treat changes as
 * BC-relevant.
 */
abstract class PanelPage
{
    /**
     * URL-friendly identifier, used for routing (`/admin/{slug}`) and registry
     * lookups. Defaults to a kebab-case form of the class short name with a
     * trailing "Page" dropped (e.g. `MonthlyReportPage` → `monthly-report`).
     */
    public function getSlug(): string
    {
        $short = (new \ReflectionClass($this))->getShortName();
        $short = preg_replace('/Page$/', '', $short);
        $short = null === $short || '' === $short ? 'page' : $short;
        $kebab = preg_replace('/(?<!^)[A-Z]/', '-$0', $short) ?? $short;

        return strtolower($kebab);
    }

    /**
     * Page heading and default navigation label.
     */
    public function getTitle(): string
    {
        return ucfirst(str_replace('-', ' ', $this->getSlug()));
    }

    /**
     * Component-mode body (PLG-06): populate and return the given schema. The
     * default is an empty page. Ignored when {@see template()} is non-null.
     */
    public function content(Schema $schema): ?Schema
    {
        return $schema;
    }

    /**
     * Twig-mode body (PLG-06): the template name to render INTO the panel shell
     * content region, or null (default) to use {@see content()}.
     */
    public function template(): ?string
    {
        return null;
    }

    /**
     * Context passed to the {@see template()} when in twig mode.
     *
     * @return array<string, mixed>
     */
    public function templateContext(): array
    {
        return [];
    }

    /**
     * Whether the page is reachable. Gates both the navigation entry and the
     * page (the controller returns 403). Defaults to open; override to integrate
     * the host app's security (it may use the page's injected services).
     */
    public function canAccess(): bool
    {
        return true;
    }

    public function shouldRegisterNavigation(): bool
    {
        return true;
    }

    public function getNavigationLabel(): string
    {
        return $this->getTitle();
    }

    public function getNavigationIcon(): ?string
    {
        return null;
    }

    public function getNavigationGroup(): ?string
    {
        return null;
    }

    /**
     * Sort weight for the navigation entry — lower comes first. Null sorts after
     * weighted entries, in registration order (matching Dashboard/Resource).
     */
    public function getNavigationSort(): ?int
    {
        return null;
    }

    public function getNavigationBadge(): ?string
    {
        return null;
    }

    public function getNavigationBadgeColor(): string
    {
        return 'primary';
    }
}
```

- [ ] **Step 4: Run the test to verify it passes**

Run: `vendor/bin/phpunit tests/Page/PanelPageTest.php`
Expected: PASS (all assertions).

- [ ] **Step 5: Gates + commit**

```bash
composer phpstan && composer cs
git add src/Page/PanelPage.php tests/Page/PanelPageTest.php
git commit -m "PLG-02: add PanelPage standalone-page descriptor"
```

---

### Task 2: `PanelPageRegistry`

**Files:**
- Create: `src/Page/PanelPageRegistry.php`
- Test: `tests/Page/PanelPageRegistryTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace Atrium\Tests\Page;

use Atrium\Page\PanelPage;
use Atrium\Page\PanelPageRegistry;
use PHPUnit\Framework\TestCase;

final class PanelPageRegistryTest extends TestCase
{
    public function testCollectsAndLooksUpBySlug(): void
    {
        $page = new RegistryReportPage();
        $registry = new PanelPageRegistry([$page]);

        self::assertTrue($registry->hasSlug('registry-report'));
        self::assertSame($page, $registry->getBySlug('registry-report'));
        self::assertSame([$page], $registry->all());
    }

    public function testUnknownSlugThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new PanelPageRegistry())->getBySlug('nope');
    }

    public function testDuplicateSlugThrows(): void
    {
        $this->expectException(\LogicException::class);
        new PanelPageRegistry([new RegistryReportPage(), new RegistryReportPage()]);
    }
}

final class RegistryReportPage extends PanelPage
{
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `vendor/bin/phpunit tests/Page/PanelPageRegistryTest.php`
Expected: FAIL — `Atrium\Page\PanelPageRegistry` not found.

- [ ] **Step 3: Implement `PanelPageRegistry`** (mirrors `DashboardRegistry`)

```php
<?php

declare(strict_types=1);

namespace Atrium\Page;

/**
 * The single lookup point for registered standalone {@see PanelPage}s.
 *
 * Pages are collected via the `atrium.page` tag (autoconfigured from
 * {@see PanelPage}) and indexed by slug. Slug uniqueness *across pages,
 * dashboards and resources* is enforced where the panel navigation is built,
 * since all three share the `/admin/{slug}` namespace.
 */
final class PanelPageRegistry
{
    /** @var array<string, PanelPage> indexed by slug */
    private array $bySlug = [];

    /**
     * @param iterable<PanelPage> $pages
     */
    public function __construct(iterable $pages = [])
    {
        foreach ($pages as $page) {
            $this->add($page);
        }
    }

    public function add(PanelPage $page): void
    {
        $slug = $page->getSlug();

        if (isset($this->bySlug[$slug])) {
            throw new \LogicException(\sprintf('Duplicate panel page slug "%s" for %s; it is already used by %s.', $slug, $page::class, $this->bySlug[$slug]::class));
        }

        $this->bySlug[$slug] = $page;
    }

    public function getBySlug(string $slug): PanelPage
    {
        return $this->bySlug[$slug]
            ?? throw new \InvalidArgumentException(\sprintf('No panel page registered for slug "%s".', $slug));
    }

    public function hasSlug(string $slug): bool
    {
        return isset($this->bySlug[$slug]);
    }

    /**
     * @return list<PanelPage>
     */
    public function all(): array
    {
        return array_values($this->bySlug);
    }
}
```

- [ ] **Step 4: Run the test to verify it passes**

Run: `vendor/bin/phpunit tests/Page/PanelPageRegistryTest.php`
Expected: PASS.

- [ ] **Step 5: Gates + commit**

```bash
composer phpstan && composer cs
git add src/Page/PanelPageRegistry.php tests/Page/PanelPageRegistryTest.php
git commit -m "PLG-03: add PanelPageRegistry"
```

---

### Task 3: Autoconfiguration + service wiring

**Files:**
- Modify: `src/AtriumBundle.php` (the `loadExtension` autoconfiguration block, after the `Dashboard` registration ~line 108)
- Modify: `config/services.php` (register `PanelPageRegistry`; add it to the `AdminController` argument list)

- [ ] **Step 1: Add autoconfiguration in `AtriumBundle::loadExtension()`**

After the existing `registerForAutoconfiguration(Dashboard::class)->addTag('atrium.dashboard')` block, add:

```php
        $builder->registerForAutoconfiguration(PanelPage::class)
            ->addTag('atrium.page')
        ;
```

Add the import at the top of the file:

```php
use Atrium\Page\PanelPage;
```

- [ ] **Step 2: Register the registry in `config/services.php`**

After the `DashboardRegistry` registration, add:

```php
    $services->set(PanelPageRegistry::class)
        ->args([tagged_iterator('atrium.page')])
        ->public();
```

Add the import near the other `use Atrium\...` lines:

```php
use Atrium\Page\PanelPageRegistry;
```

- [ ] **Step 3: Inject `PanelPageRegistry` into `AdminController`**

In `config/services.php`, in the `AdminController` `->args([...])` list, add `service(PanelPageRegistry::class)` immediately after `service(DashboardRegistry::class)`:

```php
    $services->set(AdminController::class)
        ->args([
            service('twig'),
            service(ResourceRegistry::class),
            service(DashboardRegistry::class),
            service(PanelPageRegistry::class),
            param('atrium.brand'),
            param('atrium.path_prefix'),
            service(ParentRelationResolver::class),
            service('property_accessor'),
            service(DataProviderInterface::class)->ignoreOnInvalid(),
        ])
        ->tag('controller.service_arguments');
```

- [ ] **Step 4: Verify the container still compiles**

Run: `vendor/bin/phpunit tests/Functional/KernelBootTest.php`
Expected: FAIL on `AdminController::__construct()` argument count — that's the cue Task 4 must update the constructor. (If KernelBootTest does not exercise the controller constructor, expect PASS; either way proceed to Task 4 before committing.)

- [ ] **Step 5: Do NOT commit yet** — Task 4 changes the constructor; commit them together at the end of Task 4.

---

### Task 4: Controller dispatch, collision check, nav, render

**Files:**
- Modify: `src/Controller/AdminController.php`

- [ ] **Step 1: Write the failing functional test** (fixtures created here; kernel registration in Task 6)

Create `tests/Functional/Fixtures/Page/ReportPanelPage.php`:

```php
<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional\Fixtures\Page;

use Atrium\Content\Text;
use Atrium\Form\Schema;
use Atrium\Page\PanelPage;

final class ReportPanelPage extends PanelPage
{
    public function getNavigationIcon(): ?string
    {
        return 'chart-bar';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Text::make('Monthly report body marker MR-OK.'),
        ]);
    }
}
```

Create `tests/Functional/Fixtures/Page/TwigPanelPage.php`:

```php
<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional\Fixtures\Page;

use Atrium\Page\PanelPage;

final class TwigPanelPage extends PanelPage
{
    public function getSlug(): string
    {
        return 'twig-report';
    }

    public function template(): ?string
    {
        return '@AtriumTest/panel_page.html.twig';
    }

    public function templateContext(): array
    {
        return ['marker' => 'TWIG-OK'];
    }
}
```

Create `tests/Functional/Fixtures/Page/ForbiddenPanelPage.php`:

```php
<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional\Fixtures\Page;

use Atrium\Page\PanelPage;

final class ForbiddenPanelPage extends PanelPage
{
    public function getSlug(): string
    {
        return 'forbidden-report';
    }

    public function canAccess(): bool
    {
        return false;
    }
}
```

Create the twig fixture template `tests/Fixtures/Twig/templates/panel_page.html.twig`:

```twig
<p data-test="twig-page">{{ marker }}</p>
```

Create `tests/Functional/PanelPageTest.php`:

```php
<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class PanelPageTest extends KernelTestCase
{
    public function testComponentModePageRendersInShell(): void
    {
        $kernel = self::bootKernel();
        $response = $kernel->handle(Request::create('/admin/report-panel'), HttpKernelInterface::MAIN_REQUEST, false);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('MR-OK', (string) $response->getContent());
        // The shell is present: the brand appears in the layout.
        self::assertStringContainsString('Atrium', (string) $response->getContent());
    }

    public function testTwigModePageRendersTemplateIntoShell(): void
    {
        $kernel = self::bootKernel();
        $response = $kernel->handle(Request::create('/admin/twig-report'), HttpKernelInterface::MAIN_REQUEST, false);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('TWIG-OK', (string) $response->getContent());
        self::assertStringContainsString('data-test="twig-page"', (string) $response->getContent());
    }

    public function testNavEntryPresentForAccessiblePage(): void
    {
        $kernel = self::bootKernel();
        $response = $kernel->handle(Request::create('/admin/report-panel'), HttpKernelInterface::MAIN_REQUEST, false);

        // The accessible page's label appears in the sidebar nav.
        self::assertStringContainsString('Report panel', (string) $response->getContent());
    }

    public function testForbiddenPageReturns403(): void
    {
        $kernel = self::bootKernel();
        $response = $kernel->handle(Request::create('/admin/forbidden-report'), HttpKernelInterface::MAIN_REQUEST, false);

        self::assertSame(403, $response->getStatusCode());
    }
}
```

Note: `ReportPanelPage`'s slug derives to `report-panel` (short name `ReportPanelPage` → drop `Page` → `ReportPanel` → `report-panel`). The nav label defaults to `Report panel`.

- [ ] **Step 2: Run the test to verify it fails**

Run: `vendor/bin/phpunit tests/Functional/PanelPageTest.php`
Expected: FAIL — pages not dispatched (404), because `page()` only knows dashboards/resources and the kernel hasn't registered them yet (Task 6). Confirm the failure is a 404/registration error, not a fatal.

- [ ] **Step 3: Update the `AdminController` constructor**

Add `private PanelPageRegistry $pages` to the promoted constructor, immediately after `private DashboardRegistry $dashboards,`:

```php
    public function __construct(
        private Environment $twig,
        private ResourceRegistry $registry,
        private DashboardRegistry $dashboards,
        private PanelPageRegistry $pages,
        private string $brand,
        private string $pathPrefix,
        private ParentRelationResolver $parentResolver,
        private PropertyAccessorInterface $accessor,
        private ?DataProviderInterface $dataProvider = null,
    ) {
    }
```

Add the import:

```php
use Atrium\Page\PanelPage;
use Atrium\Page\PanelPageRegistry;
```

- [ ] **Step 4: Extend `page()` dispatch order (dashboards → pages → resources)**

Replace the body of `page()`:

```php
    public function page(string $slug): Response
    {
        if ($this->dashboards->hasSlug($slug)) {
            $dashboard = $this->dashboards->getBySlug($slug);
            $this->denyUnless($dashboard->canAccess());

            return $this->renderDashboard($dashboard, $slug);
        }

        if ($this->pages->hasSlug($slug)) {
            $page = $this->pages->getBySlug($slug);
            $this->denyUnless($page->canAccess());

            return $this->renderPage($page);
        }

        return $this->resourceList($slug);
    }
```

- [ ] **Step 5: Add `renderPage()`** (place it next to `renderDashboard()`)

```php
    private function renderPage(PanelPage $page): Response
    {
        $template = $page->template();

        return $this->render('@Atrium/admin/page.html.twig', [
            'panel' => $this->panel($page->getSlug()),
            'page' => $page,
            'bodyTemplate' => $template,
            'bodyContext' => null === $template ? [] : $page->templateContext(),
            'components' => null === $template
                ? ($page->content(new Schema()) ?? new Schema())->getComponents()
                : [],
        ]);
    }
```

Add the import:

```php
use Atrium\Form\Schema;
```

- [ ] **Step 6: Add a `pages` nav group in `panel()`**

In `panel()`, after the `$dashboards` loop/`usort` block and before the `return`, add:

```php
        $pages = [];
        foreach ($this->pages->all() as $panelPage) {
            if (!$panelPage->canAccess() || !$panelPage->shouldRegisterNavigation()) {
                continue;
            }
            $pages[] = $this->panelPageNavItem($panelPage, $activeSlug);
        }
        usort($pages, static fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);
```

Add `'pages' => $pages,` to the returned array (after `'dashboards' => $dashboards,`). Update the `panel()` return-type docblock to include the `pages` key with the same item shape as `dashboards`.

- [ ] **Step 7: Add `panelPageNavItem()`** (mirrors `dashboardNavItem()`, but pages are never the root slug)

```php
    /**
     * @return array{slug: string, label: string, group: string|null, icon: string|null, url: string, active: bool, badge: string|null, badgeColor: string, sort: int}
     */
    private function panelPageNavItem(PanelPage $page, ?string $activeSlug): array
    {
        $slug = $page->getSlug();

        return [
            'slug' => $slug,
            'label' => $page->getNavigationLabel(),
            'group' => $page->getNavigationGroup(),
            'icon' => $page->getNavigationIcon(),
            'url' => rtrim($this->pathPrefix, '/').'/'.$slug,
            'active' => $slug === $activeSlug,
            'badge' => $page->getNavigationBadge(),
            'badgeColor' => $page->getNavigationBadgeColor(),
            'sort' => $page->getNavigationSort() ?? \PHP_INT_MAX,
        ];
    }
```

- [ ] **Step 8: Extend `assertNoSlugCollisions()` to cover pages**

Replace the method body so it checks every page slug against dashboards and resources, and every dashboard slug against pages (the existing dashboard-vs-resource check stays):

```php
    private function assertNoSlugCollisions(): void
    {
        foreach ($this->dashboards->all() as $dashboard) {
            $slug = $dashboard->getSlug();
            if ($this->registry->hasSlug($slug)) {
                throw new \LogicException(\sprintf('Slug "%s" is used by both dashboard %s and a resource; slugs must be unique across dashboards, pages and resources.', $slug, $dashboard::class));
            }
            if ($this->pages->hasSlug($slug)) {
                throw new \LogicException(\sprintf('Slug "%s" is used by both dashboard %s and panel page %s; slugs must be unique across dashboards, pages and resources.', $slug, $dashboard::class, $this->pages->getBySlug($slug)::class));
            }
        }

        foreach ($this->pages->all() as $page) {
            $slug = $page->getSlug();
            if ($this->registry->hasSlug($slug)) {
                throw new \LogicException(\sprintf('Slug "%s" is used by both panel page %s and a resource; slugs must be unique across dashboards, pages and resources.', $slug, $page::class));
            }
        }
    }
```

- [ ] **Step 9: Create the page shell template** — see Task 5, then return here.

- [ ] **Step 10: Run the test** (after Task 5 + Task 6 kernel registration)

The full PanelPageTest passes only once Task 5 (template) and Task 6 (kernel registration) are done. Implement Task 5 and Task 6 next, then:

Run: `vendor/bin/phpunit tests/Functional/PanelPageTest.php`
Expected: PASS (4 tests).

- [ ] **Step 11: Gates + commit (after Tasks 5 & 6)**

```bash
composer test && composer phpstan && composer cs
git add src/Controller/AdminController.php config/services.php src/AtriumBundle.php
git commit -m "PLG-04: dispatch /admin/{slug} to PanelPages with nav + collision guard"
```

---

### Task 5: Page shell template

**Files:**
- Create: `templates/admin/page.html.twig`
- Modify: `templates/admin/layout.html.twig` (add the `Pages` nav group)

- [ ] **Step 1: Create `templates/admin/page.html.twig`**

It mirrors `dashboard.html.twig`: extends the shell, renders the title/heading from the page, and renders the body — either the included Twig template (twig mode) or the component schema (component mode) via the existing layout renderer.

```twig
{% extends '@Atrium/admin/layout.html.twig' %}

{% block title %}{{ page.getTitle() }} · {{ panel.brand }}{% endblock %}
{% block heading %}{{ page.getTitle() }}{% endblock %}

{% block body %}
    {% if bodyTemplate is not null %}
        {# Twig mode (PLG-06): the plugin's template is rendered INTO the shell
           content region — it does not extend the layout, so it never depends on
           the shell's block names. #}
        {{ include(bodyTemplate, bodyContext) }}
    {% elseif components is not empty %}
        {# Component mode: render the layout tree exactly like a dashboard/form. #}
        {{ include('@Atrium/components/layout/components.html.twig', {
            components: components,
            gridClass: 'grid-cols-1',
        }) }}
    {% else %}
        <div class="rounded-2xl border border-dashed border-gray-300 bg-white/50 p-12 text-center dark:border-gray-700 dark:bg-gray-900/40">
            <p class="font-medium text-gray-900 dark:text-gray-100">Empty page</p>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">This page returned no content. Implement <code class="rounded bg-gray-100 px-1.5 py-0.5 font-mono text-xs dark:bg-gray-800">content()</code> or <code class="rounded bg-gray-100 px-1.5 py-0.5 font-mono text-xs dark:bg-gray-800">template()</code>.</p>
        </div>
    {% endif %}
{% endblock %}
```

- [ ] **Step 2: Add the `Pages` nav group in `templates/admin/layout.html.twig`**

Replace the `navGroups` set (around line 37) with:

```twig
            {% set navGroups = [
                { label: null, items: panel.dashboards },
                { label: 'Pages', items: panel.pages },
                { label: 'Resources', items: panel.resources },
            ]|filter(group => group.items is not empty) %}
```

(`panel.pages` is always defined now that `panel()` returns it; the `filter` drops the group when empty so apps with no pages are visually unchanged.)

- [ ] **Step 3: Defer running** — covered by Task 4 Step 10 once Task 6 registers the fixtures.

- [ ] **Step 4: Commit with Task 4** (template files are part of the PLG-04 commit; `git add templates/admin/page.html.twig templates/admin/layout.html.twig` before committing Task 4).

---

### Task 6: Register fixtures in the test kernel + collision test

**Files:**
- Modify: `tests/Functional/AtriumTestKernel.php`
- Create: `tests/Functional/Fixtures/Page/CollidingPanelPage.php`
- Create: `tests/Functional/PanelPageCollisionTest.php`

- [ ] **Step 1: Register the three page fixtures in the kernel**

In `AtriumTestKernel::configureContainer()`, alongside the other `$services->set(...)->autoconfigure()->autowire();` lines, add:

```php
        $services->set(\Atrium\Tests\Functional\Fixtures\Page\ReportPanelPage::class)
            ->autoconfigure()
            ->autowire();

        $services->set(\Atrium\Tests\Functional\Fixtures\Page\TwigPanelPage::class)
            ->autoconfigure()
            ->autowire();

        $services->set(\Atrium\Tests\Functional\Fixtures\Page\ForbiddenPanelPage::class)
            ->autoconfigure()
            ->autowire();
```

(Do NOT register `CollidingPanelPage` in the shared kernel — it would break every other functional test. The collision test builds its own registries directly; see Step 3.)

- [ ] **Step 2: Run the PanelPage functional test**

Run: `vendor/bin/phpunit tests/Functional/PanelPageTest.php`
Expected: PASS (4 tests) — this closes Task 4 Step 10.

- [ ] **Step 3: Write the collision test against the real guard**

`assertNoSlugCollisions()` is private and runs whenever `panel()` builds the nav.
To exercise the actual throw without breaking the shared kernel, subclass it and
append one page whose slug collides with the kernel's `TagResource` ("tag"), boot
that subclass directly, request a panel route, and assert the `LogicException`
surfaces (the kernel handles with `catch: false`, so the exception propagates).

Create `tests/Functional/Fixtures/Page/CollidingPanelPage.php`:

```php
<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional\Fixtures\Page;

use Atrium\Page\PanelPage;

final class CollidingPanelPage extends PanelPage
{
    public function getSlug(): string
    {
        // Collides with the kernel's TagResource slug ("tag").
        return 'tag';
    }
}
```

Create `tests/Functional/PanelPageCollisionTest.php`:

```php
<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional;

use Atrium\Tests\Functional\Fixtures\Page\CollidingPanelPage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * A kernel that adds one page colliding with an existing resource slug, to prove
 * the slug-collision guard (PLG-05) throws when the nav is built.
 */
final class CollisionKernel extends AtriumTestKernel
{
    protected function configureContainer(ContainerConfigurator $container): void
    {
        parent::configureContainer($container);

        $container->services()
            ->set(CollidingPanelPage::class)
            ->autoconfigure()
            ->autowire();
    }

    // Distinct cache dir so it never reuses AtriumTestKernel's compiled container.
    public function getCacheDir(): string
    {
        return parent::getCacheDir().'/collision';
    }
}

final class PanelPageCollisionTest extends TestCase
{
    public function testCollidingPageAndResourceSlugThrows(): void
    {
        $kernel = new CollisionKernel('test', false);
        $kernel->boot();

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('"tag"');

        // Building the panel nav runs assertNoSlugCollisions(); catch:false rethrows.
        $kernel->handle(Request::create('/admin/tag'), HttpKernelInterface::MAIN_REQUEST, false);
    }
}
```

Confirm `AtriumTestKernel` is not `final` (it is `class AtriumTestKernel extends Kernel`, so subclassable) and that its constructor signature is the default `(string $environment, bool $debug)`. The end-to-end throw is additionally covered by the example plugin in the playground.

- [ ] **Step 4: Run the collision test**

Run: `vendor/bin/phpunit tests/Functional/PanelPageCollisionTest.php`
Expected: PASS.

- [ ] **Step 5: Full gates + commit**

```bash
composer test && composer phpstan && composer cs
git add tests/Functional/AtriumTestKernel.php tests/Functional/Fixtures/Page tests/Functional/PanelPageTest.php tests/Functional/PanelPageCollisionTest.php tests/Fixtures/Twig/templates/panel_page.html.twig
git commit -m "PLG-04/05: functional coverage for PanelPage dispatch, nav, 403 and slug collisions"
```

---

## PLG-M2 — PluginInterface, registry, command

### Task 7: `PluginInterface` + `PluginRegistry`

**Files:**
- Create: `src/Plugin/PluginInterface.php`
- Create: `src/Plugin/PluginRegistry.php`
- Modify: `src/AtriumBundle.php` (autoconfiguration)
- Modify: `config/services.php` (register registry)
- Test: `tests/Plugin/PluginRegistryTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace Atrium\Tests\Plugin;

use Atrium\Plugin\PluginInterface;
use Atrium\Plugin\PluginRegistry;
use PHPUnit\Framework\TestCase;

final class PluginRegistryTest extends TestCase
{
    public function testCollectsAndListsPlugins(): void
    {
        $plugin = new class implements PluginInterface {
            public function name(): string
            {
                return 'Acme Reports';
            }

            public function version(): string
            {
                return '1.2.3';
            }

            public function description(): string
            {
                return 'Adds reporting screens.';
            }
        };

        $registry = new PluginRegistry([$plugin]);

        self::assertCount(1, $registry->all());
        self::assertSame('Acme Reports', $registry->all()[0]->name());
    }

    public function testEmptyByDefault(): void
    {
        self::assertSame([], (new PluginRegistry())->all());
    }
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `vendor/bin/phpunit tests/Plugin/PluginRegistryTest.php`
Expected: FAIL — `Atrium\Plugin\PluginInterface` not found.

- [ ] **Step 3: Implement the interface**

`src/Plugin/PluginInterface.php`:

```php
<?php

declare(strict_types=1);

namespace Atrium\Plugin;

/**
 * Optional introspection contract for an Atrium plugin (PLG-10).
 *
 * A plugin is a Symfony bundle; its resources, widgets, dashboards, pages,
 * field and entry types are discovered the Symfony-native way (autoconfiguration
 * + tagged services + bundle template/asset conventions). Implementing this
 * interface is OPTIONAL and adds no registration behaviour — it exists purely so
 * the panel can answer "what plugins are installed?" (see {@see PluginRegistry}
 * and the `atrium:plugins` command).
 *
 * Implement it on a small service in your bundle and it is collected via the
 * `atrium.plugin` tag.
 *
 * This signature is part of the public API contract — treat changes as
 * BC-relevant.
 */
interface PluginInterface
{
    /**
     * Human-readable plugin name, e.g. "Acme Reports".
     */
    public function name(): string;

    /**
     * Version string, e.g. "1.2.3".
     */
    public function version(): string;

    /**
     * One-line description of what the plugin adds.
     */
    public function description(): string;
}
```

`src/Plugin/PluginRegistry.php`:

```php
<?php

declare(strict_types=1);

namespace Atrium\Plugin;

/**
 * The lookup point for installed {@see PluginInterface} implementations,
 * collected via the `atrium.plugin` tag. Introspection only — it performs no
 * registration of resources/pages/widgets (those are discovered independently).
 */
final class PluginRegistry
{
    /** @var list<PluginInterface> */
    private array $plugins;

    /**
     * @param iterable<PluginInterface> $plugins
     */
    public function __construct(iterable $plugins = [])
    {
        $this->plugins = array_values(iterator_to_array($plugins, false));
    }

    /**
     * @return list<PluginInterface>
     */
    public function all(): array
    {
        return $this->plugins;
    }
}
```

Note: `iterator_to_array` accepts an array too only via `is_array` short-circuit — to be safe with both arrays and Traversables, use this constructor variant instead:

```php
    public function __construct(iterable $plugins = [])
    {
        $list = [];
        foreach ($plugins as $plugin) {
            $list[] = $plugin;
        }
        $this->plugins = $list;
    }
```

Use the `foreach` variant (handles both arrays and `Traversable` from `tagged_iterator`).

- [ ] **Step 4: Autoconfigure + register**

In `src/AtriumBundle.php`, add after the `PanelPage` autoconfiguration:

```php
        $builder->registerForAutoconfiguration(PluginInterface::class)
            ->addTag('atrium.plugin')
        ;
```

Add the import: `use Atrium\Plugin\PluginInterface;`

In `config/services.php`, after the `PanelPageRegistry` registration:

```php
    $services->set(PluginRegistry::class)
        ->args([tagged_iterator('atrium.plugin')])
        ->public();
```

Add the import: `use Atrium\Plugin\PluginRegistry;`

- [ ] **Step 5: Run the test + gates**

Run: `vendor/bin/phpunit tests/Plugin/PluginRegistryTest.php`
Expected: PASS.

```bash
composer test && composer phpstan && composer cs
git add src/Plugin tests/Plugin/PluginRegistryTest.php src/AtriumBundle.php config/services.php
git commit -m "PLG-10: add PluginInterface + PluginRegistry"
```

---

### Task 8: `atrium:plugins` console command

**Files:**
- Create: `src/Command/ListPluginsCommand.php`
- Modify: `config/services.php` (register the command)
- Create: `tests/Functional/Fixtures/Plugin/SamplePlugin.php`
- Modify: `tests/Functional/AtriumTestKernel.php` (register the plugin fixture)
- Test: `tests/Functional/ListPluginsCommandTest.php`

- [ ] **Step 1: Write the failing test**

Create `tests/Functional/Fixtures/Plugin/SamplePlugin.php`:

```php
<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional\Fixtures\Plugin;

use Atrium\Plugin\PluginInterface;

final class SamplePlugin implements PluginInterface
{
    public function name(): string
    {
        return 'Sample Plugin';
    }

    public function version(): string
    {
        return '0.1.0';
    }

    public function description(): string
    {
        return 'A functional-test fixture plugin.';
    }
}
```

Create `tests/Functional/ListPluginsCommandTest.php`:

```php
<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class ListPluginsCommandTest extends KernelTestCase
{
    public function testListsInstalledPlugins(): void
    {
        $kernel = self::bootKernel();
        $application = new Application($kernel);
        $command = $application->find('atrium:plugins');
        $tester = new CommandTester($command);
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        $output = $tester->getDisplay();
        self::assertStringContainsString('Sample Plugin', $output);
        self::assertStringContainsString('0.1.0', $output);
        self::assertStringContainsString('A functional-test fixture plugin.', $output);
    }
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `vendor/bin/phpunit tests/Functional/ListPluginsCommandTest.php`
Expected: FAIL — command `atrium:plugins` not defined.

- [ ] **Step 3: Implement the command**

```php
<?php

declare(strict_types=1);

namespace Atrium\Command;

use Atrium\Plugin\PluginRegistry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Lists the installed Atrium plugins (PLG-11) — every service implementing
 * {@see \Atrium\Plugin\PluginInterface}. Introspection only.
 */
#[AsCommand(name: 'atrium:plugins', description: 'List installed Atrium plugins')]
final class ListPluginsCommand extends Command
{
    public function __construct(private readonly PluginRegistry $plugins)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $plugins = $this->plugins->all();

        if ([] === $plugins) {
            $io->info('No Atrium plugins are installed.');

            return Command::SUCCESS;
        }

        $io->title('Installed Atrium plugins');
        $io->table(
            ['Name', 'Version', 'Description'],
            array_map(
                static fn ($plugin): array => [$plugin->name(), $plugin->version(), $plugin->description()],
                $plugins,
            ),
        );

        return Command::SUCCESS;
    }
}
```

- [ ] **Step 4: Register the command + fixture**

In `config/services.php`, after the `PluginRegistry` registration:

```php
    $services->set(ListPluginsCommand::class)
        ->args([service(PluginRegistry::class)])
        ->tag('console.command');
```

Add the import: `use Atrium\Command\ListPluginsCommand;`

In `tests/Functional/AtriumTestKernel.php`, register the fixture plugin:

```php
        $services->set(\Atrium\Tests\Functional\Fixtures\Plugin\SamplePlugin::class)
            ->autoconfigure()
            ->autowire();
```

- [ ] **Step 5: Run the test + gates**

Run: `vendor/bin/phpunit tests/Functional/ListPluginsCommandTest.php`
Expected: PASS.

```bash
composer test && composer phpstan && composer cs
git add src/Command config/services.php tests/Functional/Fixtures/Plugin tests/Functional/ListPluginsCommandTest.php tests/Functional/AtriumTestKernel.php
git commit -m "PLG-11: add atrium:plugins console command"
```

---

## PLG-M3 — Field & entry extensibility (audit + harden + prove)

### Task 9: Prove a foreign-namespace field type renders

**Files:**
- Create: `tests/Functional/Fixtures/Field/StarsField.php`
- Create: `tests/Fixtures/Twig/templates/widget/stars.html.twig`
- Create: `tests/Functional/Fixtures/Resource/StarsTagResource.php`
- Modify: `tests/Functional/AtriumTestKernel.php`
- Test: `tests/Functional/ForeignFieldTemplateTest.php`
- Audit/possibly modify: `src/Form/Field/Field.php`, `templates/components/form/field.html.twig`, `src/View/Entry.php`

- [ ] **Step 1: Audit for hardcoded `@Atrium` assumptions**

Read `templates/components/form/field.html.twig` and confirm the widget is included via `field.getWidgetTemplate()` (it is, at line ~27). Read `src/Form/Field/Field.php` `getWidgetTemplate()` — it already returns an overridable path and its docblock names it the third-party extension point. Read `src/View/Entry.php` and confirm `getTemplate()` is abstract/overridable (each entry defines its own `@Atrium/...` path; nothing forces the namespace). **Expected finding: no hardcoded assumption blocks a foreign namespace** — the renderer includes `component.getTemplate()` uniformly. If any hardcoded `@Atrium` lookup is found that ignores the component's own getter, fix it to use the getter. Record the audit conclusion in the commit message.

- [ ] **Step 2: Write the failing test** (a field type whose widget lives in a non-`@Atrium` namespace)

Create the widget template `tests/Fixtures/Twig/templates/widget/stars.html.twig`:

```twig
{# A deliberately minimal foreign-namespace widget proving a plugin field type
   renders through the uniform component renderer. `field` and the live form
   context are provided by @Atrium/components/form/field.html.twig. #}
<div data-test="stars-widget" data-field="{{ field.getName() }}">★ foreign widget rendered ★</div>
```

Create `tests/Functional/Fixtures/Field/StarsField.php`:

```php
<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional\Fixtures\Field;

use Atrium\Form\Field\Field;

/**
 * A field type whose widget template lives OUTSIDE the @Atrium namespace,
 * proving third-party field types render with no core registration (PLG-07/09).
 */
final class StarsField extends Field
{
    public function getType(): string
    {
        return 'stars';
    }

    public function getWidgetTemplate(): string
    {
        return '@AtriumTest/widget/stars.html.twig';
    }
}
```

Create a resource fixture that uses it, `tests/Functional/Fixtures/Resource/StarsTagResource.php` (model on the existing `TagResource`, but in the `form()` add a `StarsField`). Minimal version:

```php
<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional\Fixtures\Resource;

use Atrium\Form\Field\TextField;
use Atrium\Form\Schema;
use Atrium\Resource\AdminResource;
use Atrium\Table\Column;
use Atrium\Table\TableConfiguration;
use Atrium\Tests\Fixtures\Entity\Tag;
use Atrium\Tests\Functional\Fixtures\Field\StarsField;

final class StarsTagResource extends AdminResource
{
    public function getSlug(): string
    {
        return 'stars-tag';
    }

    public function getEntityClass(): string
    {
        return Tag::class;
    }

    public function table(TableConfiguration $table): TableConfiguration
    {
        return $table->columns([Column::make('name')]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->fields([
            TextField::make('name')->required(),
            StarsField::make('rating'),
        ]);
    }
}
```

Confirm the real `Tag` fixture entity FQCN and `AdminResource` API against an existing fixture (e.g. `tests/Fixtures/Resource/TagResource.php`) and adjust imports/methods to match exactly before running.

Create `tests/Functional/ForeignFieldTemplateTest.php`:

```php
<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class ForeignFieldTemplateTest extends KernelTestCase
{
    public function testForeignNamespaceFieldWidgetRenders(): void
    {
        $kernel = self::bootKernel();
        $response = $kernel->handle(Request::create('/admin/stars-tag/new'), HttpKernelInterface::MAIN_REQUEST, false);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('data-test="stars-widget"', (string) $response->getContent());
        self::assertStringContainsString('foreign widget rendered', (string) $response->getContent());
    }
}
```

- [ ] **Step 3: Run the test to verify it fails**

Run: `vendor/bin/phpunit tests/Functional/ForeignFieldTemplateTest.php`
Expected: FAIL — `StarsTagResource` not registered (404). (Proves the test exercises the path before wiring.)

- [ ] **Step 4: Register the resource fixture in the kernel**

In `AtriumTestKernel::configureContainer()`:

```php
        $services->set(\Atrium\Tests\Functional\Fixtures\Resource\StarsTagResource::class)
            ->autoconfigure()
            ->autowire();
```

- [ ] **Step 5: Run the test to verify it passes**

Run: `vendor/bin/phpunit tests/Functional/ForeignFieldTemplateTest.php`
Expected: PASS — the foreign-namespace widget renders, proving PLG-07/09 with zero core changes (or with the small renderer fix from Step 1, if any was needed).

- [ ] **Step 6: Full gates + commit**

```bash
composer test && composer phpstan && composer cs
git add tests/Functional/Fixtures/Field tests/Functional/Fixtures/Resource/StarsTagResource.php tests/Fixtures/Twig/templates/widget/stars.html.twig tests/Functional/ForeignFieldTemplateTest.php tests/Functional/AtriumTestKernel.php
# include src/ + templates/ only if the audit required a fix
git commit -m "PLG-07/09: prove third-party field types render via foreign template namespace"
```

---

## PLG-M4 — Example plugin in the playground

> These tasks run in `/Users/marcinjagielnicki/Projects/atrium-playground` (separate repo, SQLite, dev server `:8000`). There is no PHPUnit/PHPStan there, so verification is **browser-based** (Playwright MCP) plus `php bin/console` checks. Commit in the playground repo (no remote; commits stay local). Atrium's own gates already cover the contracts.

### Task 10: Scaffold the `acme-reports` package + path-repo wiring

**Files (playground):**
- Create: `packages/acme-reports/composer.json`
- Create: `packages/acme-reports/src/AcmeReportsBundle.php`
- Create: `packages/acme-reports/src/AcmeReportsPlugin.php`
- Modify: `composer.json` (root) — add a path repository + require the package
- Modify: `config/bundles.php` — register the bundle

- [ ] **Step 1: Create `packages/acme-reports/composer.json`**

```json
{
    "name": "atriumphp/acme-reports",
    "description": "Example Atrium plugin: reports page, rating field/entry, signups widget.",
    "type": "symfony-bundle",
    "license": "MIT",
    "require": {
        "php": ">=8.4",
        "atriumphp/atrium": "*"
    },
    "autoload": {
        "psr-4": {
            "Acme\\Reports\\": "src/"
        }
    }
}
```

- [ ] **Step 2: Create the bundle** `packages/acme-reports/src/AcmeReportsBundle.php`

```php
<?php

declare(strict_types=1);

namespace Acme\Reports;

use Symfony\Component\AssetMapper\AssetMapper;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Example Atrium plugin bundle. Demonstrates the Symfony-native plugin model:
 * the bundle's PanelPage/Field/Entry/Widget subclasses autoconfigure into the
 * panel; its templates/ are auto-namespaced @AcmeReports; and it registers its
 * own Stimulus controller asset path here, exactly as Atrium does for its own.
 */
final class AcmeReportsBundle extends AbstractBundle
{
    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!class_exists(AssetMapper::class)) {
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

    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        // Autoconfigure the bundle's own services (PanelPage/Widget/Plugin
        // subclasses get Atrium's tags via the registerForAutoconfiguration rules
        // declared in AtriumBundle).
        $container->services()
            ->load('Acme\\Reports\\', \dirname(__DIR__).'/src/')
            ->exclude([\dirname(__DIR__).'/src/AcmeReportsBundle.php'])
            ->autoconfigure()
            ->autowire();
    }
}
```

- [ ] **Step 3: Create the plugin descriptor** `packages/acme-reports/src/AcmeReportsPlugin.php`

```php
<?php

declare(strict_types=1);

namespace Acme\Reports;

use Atrium\Plugin\PluginInterface;

final class AcmeReportsPlugin implements PluginInterface
{
    public function name(): string
    {
        return 'Acme Reports';
    }

    public function version(): string
    {
        return '1.0.0';
    }

    public function description(): string
    {
        return 'Adds a reports page, a rating field & entry, and a signups widget.';
    }
}
```

- [ ] **Step 4: Wire the path repository in the root `composer.json`**

Add (merge into existing keys):

```json
{
    "repositories": [
        { "type": "path", "url": "packages/*" }
    ],
    "require": {
        "atriumphp/acme-reports": "*"
    }
}
```

- [ ] **Step 5: Register the bundle in `config/bundles.php`**

```php
    Acme\Reports\AcmeReportsBundle::class => ['all' => true],
```

- [ ] **Step 6: Install + verify discovery**

```bash
cd /Users/marcinjagielnicki/Projects/atrium-playground
composer require atriumphp/acme-reports:* --no-interaction
php bin/console cache:clear
php bin/console atrium:plugins
```

Expected: the `atrium:plugins` table lists **Acme Reports / 1.0.0 / Adds a reports page…**. This already proves PLG-01/10/11 through the real install path.

- [ ] **Step 7: Commit (playground)**

```bash
git add packages/acme-reports composer.json composer.lock config/bundles.php
git commit -m "Add acme-reports example plugin: bundle + plugin descriptor + path repo"
```

---

### Task 11: Reports page (component mode) + Signups widget + About page (twig mode)

**Files (playground):**
- Create: `packages/acme-reports/src/Widget/SignupsWidget.php`
- Create: `packages/acme-reports/src/Page/ReportsPage.php`
- Create: `packages/acme-reports/src/Page/AboutPage.php`
- Create: `packages/acme-reports/templates/about.html.twig`

- [ ] **Step 1: Create `SignupsWidget`** — extend the existing `StatsWidget` family

The contract (verified against `src/Widget/StatsWidget.php` and the playground's
`App\Widget\ContentStatsWidget`): a `StatsWidget` implements `getStats(): array`
returning a `list<Stat>`; `Stat::make(string $label, string|int|float $value)`
then chains `->description(string)`, `->descriptionIcon(string)`, `->color(string)`.
There is **no** `getHeading()`/`icon()` on `StatsWidget`/`Stat`.

```php
<?php

declare(strict_types=1);

namespace Acme\Reports\Widget;

use App\Entity\Signup;
use Atrium\DataProvider\DataProviderInterface;
use Atrium\DataProvider\DataQuery;
use Atrium\Widget\Stat;
use Atrium\Widget\StatsWidget;

final class SignupsWidget extends StatsWidget
{
    public function __construct(private readonly DataProviderInterface $dataProvider)
    {
    }

    /**
     * @return list<Stat>
     */
    public function getStats(): array
    {
        $total = $this->dataProvider->count(Signup::class, new DataQuery());
        $pro = $this->dataProvider->count(Signup::class, new DataQuery(filters: ['plan' => 'pro']));

        return [
            Stat::make('Total signups', $total)
                ->description($pro.' on the Pro plan')
                ->descriptionIcon('users')
                ->color('primary'),
        ];
    }
}
```

Confirm the `Signup` entity FQCN and that `plan` is a real filterable column in the
playground; if not, drop the `$pro` stat and keep the total only.

- [ ] **Step 2: Create `ReportsPage`** (component mode, embeds the widget)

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

Confirm `WidgetSlot::make()` signature against `src/Widget/WidgetSlot.php` (it may take a class-string or instance). Adjust.

- [ ] **Step 3: Create `AboutPage`** (twig mode)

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

- [ ] **Step 4: Create `packages/acme-reports/templates/about.html.twig`** (escape-hatch markup, rendered INTO the shell)

```twig
<div class="rounded-2xl border border-gray-200/80 bg-white p-8 shadow-sm dark:border-gray-800/80 dark:bg-gray-900">
    <h2 class="text-xl font-semibold tracking-tight">About Acme Reports</h2>
    <p class="mt-2 max-w-prose text-sm text-gray-500 dark:text-gray-400">
        This page is rendered from the plugin's own Twig template (escape-hatch
        mode) — full markup control, still inside the Atrium shell. Version {{ version }}.
    </p>
</div>
```

- [ ] **Step 5: Verify in the browser**

```bash
cd /Users/marcinjagielnicki/Projects/atrium-playground
php bin/console cache:clear
# ensure the dev server is running on :8000
```

Browser-verify (Playwright MCP):
- Navigate to `http://localhost:8000/admin/reports` → the page renders inside the shell, the `Reports` nav group shows `Reports` + `About Acme Reports`, the Signups widget shows a count, **zero console errors**.
- Navigate to `http://localhost:8000/admin/acme-about` → the Twig page renders inside the shell with the version text.

- [ ] **Step 6: Commit (playground)**

```bash
git add packages/acme-reports
git commit -m "acme-reports: reports page (component) + signups widget + about page (twig)"
```

---

### Task 12: Rating field (with Stimulus controller) + Rating entry

**Files (playground):**
- Create: `packages/acme-reports/src/Field/RatingField.php`
- Create: `packages/acme-reports/templates/form/widget/rating.html.twig`
- Create: `packages/acme-reports/assets/controllers/rating_controller.js`
- Create: `packages/acme-reports/assets/package.json`
- Create: `packages/acme-reports/assets/controllers.json` content merged into the app's
- Create: `packages/acme-reports/src/View/RatingEntry.php`
- Create: `packages/acme-reports/templates/view/rating.html.twig`
- Modify (playground app): `assets/controllers.json` — reference the plugin's Stimulus package
- Modify a playground resource (e.g. `SignupResource`) to use `RatingField` in `form()` and `RatingEntry` in `view()`

- [ ] **Step 1: Create `RatingField`**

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

- [ ] **Step 2: Create the widget template with the Stimulus controller binding**

`packages/acme-reports/templates/form/widget/rating.html.twig` — model the live-binding on an existing widget (e.g. `templates/components/form/widget/text.html.twig` in atrium) to get the correct `data-model`/value wiring for Live Components. Skeleton:

```twig
{# Star-rating widget. The hidden input carries the value bound to the Live
   Component form model; the Stimulus controller paints stars and writes the
   input on click. Mirror the data-model attribute the other widgets use. #}
<div data-controller="acme-reports--rating" class="flex items-center gap-1" data-test="rating-widget">
    <input type="hidden"
           data-acme-reports--rating-target="input"
           {{ attributes.defaults({ 'data-model': 'norender|' ~ field.getName() }) }}
           value="{{ value|default('') }}">
    {% for i in 1..5 %}
        <button type="button" data-acme-reports--rating-target="star" data-value="{{ i }}"
                class="text-2xl leading-none text-gray-300">★</button>
    {% endfor %}
</div>
```

Confirm against atrium's actual widget templates how `field`/`value`/`attributes` reach the widget and how `data-model` is set (it differs by version); copy that exact wiring. The key is that clicking a star updates the value the form persists.

- [ ] **Step 3: Create the Stimulus controller** `packages/acme-reports/assets/controllers/rating_controller.js`

```js
import { Controller } from '@hotwired/stimulus';

/* Star-rating picker: paints stars up to the current value and writes the
   hidden input (dispatching input/change so Live Components pick it up). */
export default class extends Controller {
    static targets = ['input', 'star'];

    connect() {
        this._paint(Number(this.inputTarget.value) || 0);
    }

    select(event) {
        const value = Number(event.currentTarget.dataset.value);
        this.inputTarget.value = String(value);
        this.inputTarget.dispatchEvent(new Event('input', { bubbles: true }));
        this.inputTarget.dispatchEvent(new Event('change', { bubbles: true }));
        this._paint(value);
    }

    _paint(value) {
        this.starTargets.forEach((star) => {
            const on = Number(star.dataset.value) <= value;
            star.classList.toggle('text-amber-400', on);
            star.classList.toggle('text-gray-300', !on);
        });
    }
}
```

Add `data-action="acme-reports--rating#select"` to each star button in the template (Step 2).

- [ ] **Step 4: Create `packages/acme-reports/assets/package.json`** (StimulusBundle discovery)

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
            "@hotwired/stimulus": "^3.0.0"
        }
    }
}
```

- [ ] **Step 5: Reference the plugin's controllers in the app**

In the playground `assets/controllers.json`, add an entry pointing at `@atriumphp/acme-reports` (mirror how the existing `@atriumphp/atrium` notifications entry was added):

```json
{
    "controllers": {
        "@atriumphp/acme-reports": {
            "rating": { "enabled": true, "fetch": "eager" }
        }
    }
}
```

Confirm the exact package-key form by matching the existing `@atriumphp/atrium` entry already in this file.

- [ ] **Step 6: Create `RatingEntry`** `packages/acme-reports/src/View/RatingEntry.php`

Read `src/View/TextEntry.php` for the exact `Entry` extension surface (`viewExtras()`, `getTemplate()`); mirror it:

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

Confirm `Entry::viewExtras()` signature/return contract against `src/View/Entry.php` and an existing entry; adjust.

- [ ] **Step 7: Create the entry template** `packages/acme-reports/templates/view/rating.html.twig`

Mirror `templates/components/view/text.html.twig`'s wrapper (`component.toView(record)` → `v`), rendering `v.stars`:

```twig
{% set v = component.toView(record) %}
{% if v.visible %}
    <div data-test="rating-entry">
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

Confirm the exact keys `toView()` exposes (`visible`, `label`, `hiddenLabel`) against `TextEntry`/`Entry::toView()` and add the `stars` key via `viewExtras()`.

- [ ] **Step 8: Use the field + entry in a playground resource**

In e.g. `src/Admin/SignupResource.php`, add `RatingField::make('rating')` to `form()` and `RatingEntry::make('rating')` to `view()`. If the `Signup` entity has no `rating` property, add a nullable `?int $rating = null` column + migration (or pick a resource/entity that already has a suitable numeric field). Keep it minimal.

- [ ] **Step 9: Browser-verify**

```bash
php bin/console cache:clear
# dev server on :8000
```
- Navigate to the resource's `new`/`edit` form → the star widget renders, clicking a star highlights up to it, saving persists the value (re-open edit → stars reflect the saved value), **zero console errors**, and the `acme-reports--rating` controller is bound (`browser_evaluate` for the controller presence as done for notifications).
- Navigate to the resource's view screen → the `RatingEntry` shows the saved stars.

- [ ] **Step 10: Commit (playground)**

```bash
git add packages/acme-reports assets/controllers.json src/Admin src/Entity migrations 2>/dev/null
git commit -m "acme-reports: rating field (Stimulus) + rating entry, used in a resource"
```

---

## PLG-M5 — Docs, CHANGELOG, PRD pointer

### Task 13: Integration guide

**Files (atrium repo):**
- Create: `docs/integration-guide/plugins/overview.md`
- Create: `docs/integration-guide/plugins/panel-pages.md`
- Create: `docs/integration-guide/plugins/custom-field-types.md`
- Create: `docs/integration-guide/plugins/custom-entry-types.md`
- Modify: `docs/integration-guide/README.md` (index entry)

- [ ] **Step 1: Write `overview.md`** — what a plugin is (a Symfony bundle), the Symfony-native discovery model, `PluginInterface`, the `atrium:plugins` command, and a "build a plugin" walkthrough linking the other pages. Follow the canonical page template in `docs/integration-guide/README.md` (one-line summary, "When to use", a copy-pasteable PHP example, an API reference table). Use `atriumphp/acme-reports` as the running example.

- [ ] **Step 2: Write `panel-pages.md`** — the `PanelPage` contract: slug/title/nav metadata, `canAccess()`, component mode (`content(Schema)`) vs twig mode (`template()`+`templateContext()`, rendered into the shell), the shared `/admin/{slug}` namespace + collision rule. API reference table of every public method with signature + one-line description.

- [ ] **Step 3: Write `custom-field-types.md`** — extend `Field`, override `getType()` + `getWidgetTemplate()` to a bundle namespace, ship a Stimulus controller (link the existing assets/controller docs), no registration needed. Use `RatingField` as the example.

- [ ] **Step 4: Write `custom-entry-types.md`** — extend `Entry`, override `getTemplate()` + `viewExtras()`, mirror an Atrium entry's wrapper. Use `RatingEntry`.

- [ ] **Step 5: Add an index entry** in `docs/integration-guide/README.md` under a `plugins` module heading.

- [ ] **Step 6: Commit**

```bash
git add docs/integration-guide/plugins docs/integration-guide/README.md
git commit -m "PLG: integration guide for the plugin system (pages, field/entry types)"
```

---

### Task 14: CHANGELOG + PRD pointer + final review

**Files (atrium repo):**
- Modify: `CHANGELOG.md` (`[Unreleased]`)
- Modify: `docs/PRDs/PRD.md` (§10 Phase 6 — mark the plugin system delivered)

- [ ] **Step 1: Update `CHANGELOG.md`**

Under `[Unreleased]` → `### Added`, add entries flagging the new public API:

```markdown
### Added
- **Plugin system (`PLG-*`).** A plugin is a Symfony bundle; resources, widgets and
  dashboards it ships auto-discover. New public API:
  - `Atrium\Page\PanelPage` — standalone admin pages with their own route and nav
    entry, rendering an Atrium component `Schema` (`content()`) or their own Twig
    template into the panel shell (`template()`). Served at `/admin/{slug}`,
    sharing the slug namespace with dashboards and resources (collisions fail fast).
  - `Atrium\Plugin\PluginInterface` + the `atrium:plugins` console command for
    listing installed plugins (introspection only).
  - Third-party form **field types** (`Field`) and infolist **entry types**
    (`Entry`) render from any bundle's template namespace with no registration.
```

- [ ] **Step 2: Update `docs/PRDs/PRD.md` §10 Phase 6**

Amend the Phase 6 paragraph: the `PluginInterface` + example plugin are now delivered (PanelPages, plugin field/entry types, `PluginRegistry`, `atrium:plugins`); note `NTF-03` persisted notifications remain the only outstanding Phase 6 item.

- [ ] **Step 3: Commit**

```bash
git add CHANGELOG.md docs/PRDs/PRD.md
git commit -m "PLG: CHANGELOG + PRD Phase 6 update for the plugin system"
```

- [ ] **Step 4: Final whole-feature review**

Dispatch a final code-review subagent over the full plugin-system diff (all PLG commits) against `docs/PRDs/PRD-plugins.md`. Confirm: no Doctrine in core; no sideways deps; `PanelPage`/`PluginInterface` are clean public API; all gates green (`composer test && composer phpstan && composer cs`). Address any blockers before considering the phase done.

---

## Out of scope (deferred, noted not silently dropped)

- **`NTF-03` persisted notifications** — separate cycle (PRD Phase 6 remainder).
- **`make:atrium:plugin` / `make:atrium:resource` makers** — still deferred (task #11 in the backlog).
- **Plugin enable/disable, settings UI, dependency resolution, marketplace** — explicit non-goals in `PRD-plugins.md` §2.
- **Multi-panel support** — unchanged single-panel model.

## Verification (whole feature)

- `composer test` — all suites green, including the new `tests/Page/*`,
  `tests/Plugin/*`, and `tests/Functional/{PanelPageTest,PanelPageCollisionTest,ListPluginsCommandTest,ForeignFieldTemplateTest}`.
- `composer phpstan` — no errors at max.
- `composer cs` — clean.
- Playground: `php bin/console atrium:plugins` lists Acme Reports; `/admin/reports`
  (component), `/admin/acme-about` (twig), the rating field (interactive, persists)
  and rating entry all render with zero console errors (Playwright MCP).
```
