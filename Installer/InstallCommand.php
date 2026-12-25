<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Installer;

use MageOS\Installer\Console\Command\InstallCommand as MageOsInstallCommand;
use Morozov\PgCompat\Console\ElephantLogo;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Shows the elephant before the questions of the step-by-step installer.
 */
class InstallCommand extends MageOsInstallCommand
{
    /**
     * @inheritdoc
     */
    protected function configure(): void
    {
        parent::configure();
        $this->setDescription('Install PostGento step by step');
    }

    /**
     * @inheritdoc
     */
    protected function initialize(InputInterface $input, OutputInterface $output): void
    {
        parent::initialize($input, $output);
        if ($input->isInteractive()) {
            (new ElephantLogo($output))->show(
                ['Magento for the smart,', 'with Postgres at its heart', '', '<fg=gray>A fork of Mage-OS</>'],
                'Magento for the smart, with Postgres at its heart'
            );
        }
    }
}
