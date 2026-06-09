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
