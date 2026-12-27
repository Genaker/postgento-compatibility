<?php
declare(strict_types=1);

namespace Morozov\PgCompat\ViewModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Gives the name and the version of the database for the footer of the admin
 *
 * The connection knows both already, so no query is sent.
 */
class DatabaseVersion implements ArgumentInterface
{
    /**
     * @param ResourceConnection $resourceConnection
     */
    public function __construct(private readonly ResourceConnection $resourceConnection)
    {
    }

    /**
     * Get the name and the version of the database
     *
     * @return string[] Empty if another module has to show it
     */
    public function get(): array
    {
        $pdo = $this->resourceConnection->getConnection()->getConnection();
        if (!$pdo instanceof \PDO) {
            return [];
        }
        $version = (string) $pdo->getAttribute(\PDO::ATTR_SERVER_VERSION);
        // MariaDB can write a version of MySQL before its own: 5.5.5-10.11.6-MariaDB
        $number = preg_match('/^(?:5\.5\.5-)?(\d[\d.]*)/', $version, $match) ? $match[1] : $version;
        return match ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'pgsql' => ['PostgreSQL', $number],
            'mysql' => [stripos($version, 'mariadb') === false ? 'MySQL' : 'MariaDB', $number],
            default => [],
        };
    }
}
