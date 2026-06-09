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
        $list = [];
        foreach ($plugins as $plugin) {
            $list[] = $plugin;
        }
        $this->plugins = $list;
    }

    /**
     * @return list<PluginInterface>
     */
    public function all(): array
    {
        return $this->plugins;
    }
}
