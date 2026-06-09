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
