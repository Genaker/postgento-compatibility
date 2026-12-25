<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Installer;

/**
 * Connects to a server of PostgreSQL before the shop has its settings in app/etc/env.php.
 */
class DatabaseServer
{
    public const DEFAULT_PORT = 5432;

    private const TIMEOUT_SECONDS = 5;

    /**
     * Get the address of a database for PDO
     *
     * @param string $host Host name, with ":port" when it is not the usual one
     * @param string $database
     * @return string
     */
    public function getDsn(string $host, string $database): string
    {
        [$name, $port] = explode(':', $host, 2) + [1 => self::DEFAULT_PORT];
        return sprintf('pgsql:host=%s;port=%d;dbname=%s', $name, $port, $database);
    }

    /**
     * Open a connection
     *
     * @param string $host
     * @param string $database
     * @param string $user
     * @param string $password
     * @return \PDO
     * @throws \PDOException
     */
    public function connect(string $host, string $database, string $user, string $password): \PDO
    {
        return new \PDO($this->getDsn($host, $database), $user, $password, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_TIMEOUT => self::TIMEOUT_SECONDS,
        ]);
    }
}
