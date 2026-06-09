# Plugins

> A plugin is an ordinary Symfony bundle that ships Atrium components — pages,
> widgets, resources, field and entry types — discovered the Symfony-native way,
> with no plugin manager and no registration calls.

## When to use

Reach for a plugin when you want to **package and redistribute** Atrium
functionality: a reusable reports screen, a custom field type for a domain value,
an entire feature module shared across several apps. If the code only lives in
one app, you don't need a plugin — just put your pages/fields/entries in the
app's `src/` and let autoconfiguration pick them up. A plugin is the same code,
moved into a Composer-installable bundle.

There is no Atrium-specific plugin runtime. A plugin is "just a bundle":

- **Discovery is Symfony autoconfiguration + DI tags.** Your `PanelPage`,
  `Dashboard`, `Widget` and `AdminResource` subclasses are tagged
  (`atrium.page`, `atrium.dashboard`, `atrium.widget`, `atrium.resource`) when
  autoconfigure is on, and the panel collects them. You write zero registration
  code.
- **Templates auto-namespace.** A bundle named `AcmeReportsBundle` exposes its
  `templates/` directory under `@AcmeReports` automatically — that is the
  namespace your pages, field widgets and entry templates reference.
- **Field and entry types are value objects, not services.** They are *never*
  registered; a `Field`/`Entry` subclass is referenced directly from PHP. Exclude
  their directories from service auto-registration (see the skeleton below).
- **Assets follow the bundle convention.** A plugin's Stimulus controller is
  shipped via the bundle's AssetMapper path + `assets/package.json`, exactly as
  Atrium ships its own notifications controller. See
  [Custom field types](custom-field-types.md).

The running example throughout these pages is the `atriumphp/acme-reports`
plugin, which ships a `ReportsPage` (component mode, embedding a `SignupsWidget`),
an `AboutPage` (twig mode), a `RatingField` (with a Stimulus controller) and a
matching `RatingEntry`.

## Build your first plugin

1. Create a Symfony bundle (`type: symfony-bundle` in `composer.json`).
2. Drop your components into conventional directories: `src/Page/`,
   `src/Widget/`, `src/Resource/`, `src/Field/`, `src/View/`.
3. Auto-register the *services* (pages, widgets, resources) and **exclude** the
   value-object directories (`Field/`, `View/`).
4. Optionally implement `PluginInterface` so `php bin/console atrium:plugins`
   lists it.

The four building blocks each have their own page:

- **[Panel pages](panel-pages.md)** — standalone `/admin/{slug}` screens
  (`PanelPage`), in component or twig mode.
- **[Custom field types](custom-field-types.md)** — new form widgets
  (`extends Field`), including the Live-Component binding gotcha.
- **[Custom entry types](custom-entry-types.md)** — new read-only view entries
  (`extends Entry`).
- Resources, dashboards and widgets are documented in their own modules
  ([resources](../resources/overview.md), [widgets](../widgets/overview.md)) —
  inside a plugin they are discovered identically.

## The bundle skeleton

A plugin uses an `AbstractBundle`. `getPath()` points at the bundle root so its
`templates/` are namespaced. `loadExtension()` auto-registers the services and
**excludes the value-object directories** — `Field/` and `View/` hold `Field`
and `Entry` subclasses, which are instantiated directly in PHP and must not be
wired as services.

```php
<?php

declare(strict_types=1);

namespace Acme\Reports;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class AcmeReportsBundle extends AbstractBundle
{
    public function getPath(): string
    {
        // The bundle root (one level up from src/) so templates/ namespaces as @AcmeReports.
        return \dirname(__DIR__);
    }

    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->services()
            ->load('Acme\\Reports\\', \dirname(__DIR__).'/src/')
            ->exclude([
                \dirname(__DIR__).'/src/AcmeReportsBundle.php',
                \dirname(__DIR__).'/src/Field/',   // Field subclasses are value objects, not services
                \dirname(__DIR__).'/src/View/',    // Entry subclasses are value objects, not services
            ])
            ->autoconfigure()   // applies the atrium.page / atrium.widget / atrium.resource tags
            ->autowire();
    }
}
```

`autoconfigure()` is what tags your `PanelPage`/`Widget`/`AdminResource`
subclasses so the panel discovers them. Without it, nothing is registered.

The `composer.json` declares the bundle type and the namespace:

```json
{
    "name": "atriumphp/acme-reports",
    "type": "symfony-bundle",
    "require": {
        "php": ">=8.4",
        "atriumphp/atrium": "@dev"
    },
    "autoload": {
        "psr-4": { "Acme\\Reports\\": "src/" }
    }
}
```

## `PluginInterface` (optional introspection)

Implementing `Atrium\Plugin\PluginInterface` is **optional** and adds **no
registration behaviour**. It exists purely so the panel can answer "what plugins
are installed?". Implement it on a small service in your bundle; it is collected
via the `atrium.plugin` tag (applied automatically by `autoconfigure()`).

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

### The `atrium:plugins` command

`Atrium\Plugin\PluginRegistry` collects every `PluginInterface` implementation,
and the console command lists them:

```console
$ php bin/console atrium:plugins

Installed Atrium plugins
========================

 ---------------- --------- ------------------------------------------------------------
  Name             Version   Description
 ---------------- --------- ------------------------------------------------------------
  Acme Reports     1.0.0     Adds a reports page, a rating field & entry, and a signups widget.
 ---------------- --------- ------------------------------------------------------------
```

When no plugin implements the interface, the command reports that none are
installed. A plugin that skips `PluginInterface` still works fully — it just
won't appear in this list.

## API reference

### `PluginInterface`

The optional introspection contract. Implement it on one service per plugin.

| Method | Description |
| --- | --- |
| `name(): string` | Human-readable plugin name, e.g. `"Acme Reports"`. |
| `version(): string` | Version string, e.g. `"1.0.0"`. |
| `description(): string` | One-line description of what the plugin adds. |

### `PluginRegistry`

The lookup point for installed plugins. Introspection only — it performs **no**
registration of resources/pages/widgets (those are discovered independently).

| Method | Description |
| --- | --- |
| `all(): list<PluginInterface>` | Every collected plugin, in registration order. |

## See also

- [Panel pages](panel-pages.md) — standalone `/admin/{slug}` screens.
- [Custom field types](custom-field-types.md) — new form widgets.
- [Custom entry types](custom-entry-types.md) — new read-only view entries.
- [Resources overview](../resources/overview.md) — discovered identically inside a plugin.
- [Widgets overview](../widgets/overview.md) — discovered identically inside a plugin.
