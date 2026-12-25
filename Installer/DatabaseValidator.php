<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Installer;

use MageOS\Installer\Model\Validator\DatabaseValidator as MysqlValidator;

/**
 * Checks the answers about the database in the step-by-step installer, and creates the database when it is missing.
 */
class DatabaseValidator extends MysqlValidator
{
    /**
     * Every server of PostgreSQL has this database, and a connection needs one
     */
    private const ALWAYS_THERE = 'postgres';

    /**
     * @param DatabaseServer $server
     */
    public function __construct(private readonly DatabaseServer $server)
    {
    }

    /**
     * @inheritdoc
     */
    public function validate(string $host, string $name, string $user, string $password): array
    {
        try {
            $this->server->connect($host, $name, $user, $password);
            return ['success' => true, 'error' => null];
        } catch (\PDOException $e) {
            return ['success' => false, 'error' => 'Database connection failed: ' . $e->getMessage()];
        }
    }

    /**
     * @inheritdoc
     */
    public function createDatabaseIfNotExists(string $host, string $name, string $user, string $password): array
    {
        try {
            $connection = $this->server->connect($host, self::ALWAYS_THERE, $user, $password);
            $found = $connection->prepare('SELECT 1 FROM pg_database WHERE datname = :name');
            $found->execute(['name' => $name]);
            if ($found->fetchColumn()) {
                return ['created' => false, 'existed' => true, 'error' => null];
            }
            $connection->exec(sprintf(
                'CREATE DATABASE "%s" ENCODING \'UTF8\' TEMPLATE template0',
                str_replace('"', '""', $name)
            ));
            return ['created' => true, 'existed' => false, 'error' => null];
        } catch (\PDOException $e) {
            $error = 'Database operation failed: ' . $e->getMessage();
            return ['created' => false, 'existed' => false, 'error' => $error];
        }
    }
}
