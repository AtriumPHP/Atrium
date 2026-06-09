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
     *
     * Returning null is equivalent to an empty page: the controller coalesces a
     * null result to an empty schema (`($page->content(new Schema()) ?? new Schema())`).
     * The nullable return is intentional — a page in twig mode, or one that wants
     * no component body, may return null.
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
