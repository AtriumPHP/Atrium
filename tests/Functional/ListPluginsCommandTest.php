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

        // The Symfony ErrorHandler installs a global exception handler during kernel
        // boot; restore it so PHPUnit 13's strict handler-leak detection does not
        // mark this test as risky (failOnRisky=true in phpunit.xml.dist).
        restore_exception_handler();
    }
}
