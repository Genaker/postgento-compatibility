<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Installer;

use MageOS\Installer\Model\Config\DatabaseConfig as MysqlConfig;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\note;
use function Laravel\Prompts\password;
use function Laravel\Prompts\spin;
use function Laravel\Prompts\text;
use function Laravel\Prompts\warning;

/**
 * Asks for the PostgreSQL database in the step-by-step installer.
 */
class DatabaseConfig extends MysqlConfig
{
    /**
     * @param DatabaseDetector $detector
     * @param DatabaseValidator $validator
     */
    public function __construct(
        private readonly DatabaseDetector $detector,
        private readonly DatabaseValidator $validator
    ) {
        parent::__construct($detector, $validator);
    }

    /**
     * @inheritdoc
     */
    public function collect(): array
    {
        do {
            note('Database Configuration');
            $answers = $this->ask();
            if ($this->canBeUsed($answers)) {
                return $answers;
            }
        } while (confirm(label: 'Database connection failed. Do you want to reconfigure?', default: true));

        throw new \RuntimeException('Database connection test failed. Installation aborted.');
    }

    /**
     * Ask where the database is and who opens it
     *
     * @return array{host: string, name: string, user: string, password: string, prefix: string}
     */
    private function ask(): array
    {
        return [
            'host' => text(
                label: 'Database host',
                default: $this->findHost(),
                placeholder: 'localhost',
                hint: 'PostgreSQL host name or IP, with :port if it is not ' . DatabaseServer::DEFAULT_PORT
            ),
            'name' => text(
                label: 'Database name',
                default: 'magento',
                placeholder: 'magento',
                validate: fn (string $value) => $this->validator->validateDatabaseName($value)['error'],
                hint: 'Database must exist or the user must be allowed to create it'
            ),
            'user' => text(
                label: 'Database user',
                default: 'magento',
                placeholder: 'magento',
                hint: 'User must own the database, or be allowed to create one'
            ),
            'password' => password(label: 'Database password', hint: 'Password for database user'),
            'prefix' => text(
                label: 'Table prefix (optional)',
                placeholder: 'leave empty for no prefix',
                hint: 'Useful for multiple Magento installs in one database'
            ),
        ];
    }

    /**
     * Find a server on this computer to suggest it
     *
     * @return string
     */
    private function findHost(): string
    {
        $found = spin(callback: fn () => $this->detector->detect(), message: 'Detecting PostgreSQL...');
        if (!$found) {
            warning('No database detected on common ports');
            return 'localhost';
        }
        info(sprintf('✓ Detected database on %s:%d', $found['host'], $found['port']));
        return $found['host'] . ($found['port'] === DatabaseServer::DEFAULT_PORT ? '' : ':' . $found['port']);
    }

    /**
     * Check the connection, and create the database when it is missing
     *
     * @param array $answers
     * @return bool
     */
    private function canBeUsed(array $answers): bool
    {
        $access = [$answers['host'], $answers['name'], $answers['user'], $answers['password']];
        $check = spin(
            callback: fn () => $this->validator->validate(...$access),
            message: 'Testing database connection...'
        );
        if ($check['success']) {
            info('✓ Database connection successful!');
            return true;
        }

        warning('Database connection failed - attempting to create database...');
        $creation = spin(
            callback: fn () => $this->validator->createDatabaseIfNotExists(...$access),
            message: 'Creating database...'
        );
        if ($creation['created']) {
            info(sprintf("✓ Database '%s' created successfully!", $answers['name']));
            return true;
        }

        error($creation['existed']
            ? 'Database exists but connection failed - check credentials'
            : 'Could not create database. ' . $creation['error']);
        error('Original error: ' . $check['error']);
        return false;
    }
}
