<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Installer;

use MageOS\Installer\Model\Command\ProcessRunner;
use MageOS\Installer\Model\Command\ThemeConfigurer as MysqlThemeConfigurer;
use MageOS\Installer\Model\Theme\ThemeRegistry;
use MageOS\Installer\Model\VO\DatabaseConfiguration;
use MageOS\Installer\Model\VO\ThemeConfiguration;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Switches the shop to the theme chosen in the step-by-step installer. The original asks MySQL for the id of the theme.
 */
class ThemeConfigurer extends MysqlThemeConfigurer
{
    private const TIMEOUT_SECONDS = 30;

    /**
     * @param ProcessRunner $commands
     * @param ThemeRegistry $themes
     * @param DatabaseServer $server
     */
    public function __construct(
        private readonly ProcessRunner $commands,
        private readonly ThemeRegistry $themes,
        private readonly DatabaseServer $server
    ) {
        parent::__construct($commands, $themes);
    }

    /**
     * @inheritdoc
     */
    public function apply(
        ThemeConfiguration $themeConfig,
        DatabaseConfiguration $dbConfig,
        string $baseDir,
        OutputInterface $output
    ): bool {
        $theme = $themeConfig->theme;
        if (!$themeConfig->install || empty($theme)) {
            return true;
        }

        $output->writeln('');
        $output->write('<comment>🎨 Applying theme...</comment>');
        $themeId = $this->findThemeId($this->themes->getThemePath($theme) ?? $theme, $dbConfig);
        if ($themeId === null) {
            return $this->reportFailure("Could not find theme '{$theme}' in the database.", $output);
        }

        $isSet = $this->commands->runMagentoCommand(
            ['config:set', 'design/theme/theme_id', (string)$themeId, '--scope=default', '--scope-code=0'],
            $baseDir,
            timeout: self::TIMEOUT_SECONDS
        )->isSuccess();
        if (!$isSet) {
            return $this->reportFailure('Theme application failed.', $output);
        }

        $output->writeln(" <info>✓ Theme '{$theme}' applied successfully!</info>");
        $this->commands->runMagentoCommand(
            ['cache:clean', 'config', 'layout', 'full_page'],
            $baseDir,
            timeout: self::TIMEOUT_SECONDS
        );
        return true;
    }

    /**
     * Read the id of a storefront theme
     *
     * @param string $path
     * @param DatabaseConfiguration $database
     * @return int|null
     */
    private function findThemeId(string $path, DatabaseConfiguration $database): ?int
    {
        try {
            $query = $this->server->connect($database->host, $database->name, $database->user, $database->password)
                ->prepare(sprintf(
                    'SELECT theme_id FROM "%s" WHERE area = \'frontend\' AND theme_path = :path LIMIT 1',
                    str_replace('"', '""', $database->prefix . 'theme')
                ));
            $query->execute(['path' => $path]);
            return (int)$query->fetchColumn() ?: null;
        } catch (\PDOException $e) {
            return null;
        }
    }

    /**
     * Tell that the theme has to be chosen by hand
     *
     * @param string $reason
     * @param OutputInterface $output
     * @return bool
     */
    private function reportFailure(string $reason, OutputInterface $output): bool
    {
        $output->writeln(' <comment>⚠️  ' . $reason . '</comment>');
        $output->writeln('<comment>   You can apply it from Admin > Content > Design > Configuration</comment>');
        return false;
    }
}
