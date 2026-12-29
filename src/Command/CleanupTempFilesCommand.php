<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:cleanup-temp',
    description: 'Elimina archivos temporales de procesamiento PDF con más de N segundos de antigüedad.',
)]
final class CleanupTempFilesCommand extends Command
{
    protected function configure(): void
    {
        $this->addOption('ttl', null, InputOption::VALUE_REQUIRED, 'Antigüedad máxima en segundos', '7200');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $ttl = max(60, (int) $input->getOption('ttl'));
        $cutoff = time() - $ttl;
        $tmpDir = sys_get_temp_dir();
        $deleted = 0;

        foreach (glob($tmpDir.'/firmador_*') ?: [] as $file) {
            if (is_file($file) && filemtime($file) < $cutoff && @unlink($file)) {
                ++$deleted;
            }
        }

        $output->writeln(sprintf('Archivos temporales eliminados: %d', $deleted));

        return Command::SUCCESS;
    }
}
