<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Installer;

use MageOS\Installer\Model\Detector\DatabaseDetector as MysqlDetector;

/**
 * Looks for PostgreSQL on this computer.
 */
class DatabaseDetector extends MysqlDetector
{
    private const TIMEOUT_SECONDS = 2;

    /**
     * @param int[] $ports
     */
    public function __construct(private readonly array $ports = [DatabaseServer::DEFAULT_PORT, 5433])
    {
    }

    /**
     * @inheritdoc
     */
    public function detect(): ?array
    {
        foreach ($this->ports as $port) {
            // phpcs:ignore Magento2.Functions.DiscouragedFunction, Generic.PHP.NoSilencedErrors.Discouraged
            $connection = @fsockopen('127.0.0.1', $port, $errorCode, $errorText, self::TIMEOUT_SECONDS);
            if ($connection) {
                // phpcs:ignore Magento2.Functions.DiscouragedFunction
                fclose($connection);
                return ['host' => 'localhost', 'port' => $port];
            }
        }
        return null;
    }
}
