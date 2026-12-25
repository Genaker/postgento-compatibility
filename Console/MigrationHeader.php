<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Console;

use Symfony\Component\Console\Output\OutputInterface;

/**
 * Shows from where to where the data goes
 */
class MigrationHeader
{
    /**
     * @param OutputInterface $output
     */
    public function __construct(private readonly OutputInterface $output)
    {
    }

    /**
     * Show which database is copied to which
     *
     * @param string $source
     * @param string $target
     * @return void
     */
    public function show(string $source, string $target): void
    {
        $source = '<fg=' . MigrationProgress::MYSQL . ">$source</>";
        $target = '<fg=' . MigrationProgress::POSTGRES . ">$target</>";
        (new ElephantLogo($this->output))->show([$source, '<fg=gray>↓</>', $target], "$source  →  $target");
    }
}
