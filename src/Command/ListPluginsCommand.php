<?php

declare(strict_types=1);

namespace Atrium\Command;

use Atrium\Plugin\PluginInterface;
use Atrium\Plugin\PluginRegistry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Lists the installed Atrium plugins (PLG-11) — every service implementing
 * {@see PluginInterface}. Introspection only.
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
                static fn (PluginInterface $plugin): array => [$plugin->name(), $plugin->version(), $plugin->description()],
                $plugins,
            ),
        );

        return Command::SUCCESS;
    }
}
