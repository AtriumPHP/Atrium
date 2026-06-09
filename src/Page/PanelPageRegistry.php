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
