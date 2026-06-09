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
