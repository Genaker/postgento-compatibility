<?php

declare(strict_types=1);

namespace Morozov\PgCompat\DB;

use Magento\Framework\Exception\ConfigurationMismatchException;
use Magento\Framework\Phrase;

/**
 * Refuses to run the shop on another database than Postgres.
 *
 * The switch is the argument "allowMysql" in app/etc/postgento/di.xml. MySQL is not supported, it only is not refused then.
 */
class RequirePostgres
{
    /**
     * @param bool $allowMysql
     */
    public function __construct(private readonly bool $allowMysql = false)
    {
    }

    /**
     * Check the settings of a connection before it is opened
     *
     * @param array $connectionConfig
     * @return void
     * @throws ConfigurationMismatchException
     */
    public function check(array $connectionConfig): void
    {
        if ($this->allowMysql || DbEngine::isPostgres($connectionConfig)) {
            return;
        }
        throw new ConfigurationMismatchException(new Phrase(
            'Only PostgreSQL is available. This connection has the engine "%1". Use --db-engine=postgresql, or'
            . " 'engine' => 'postgresql' in app/etc/env.php. The setting allowMysql in app/etc/postgento/di.xml"
            . ' switches this check off.',
            [$connectionConfig['engine'] ?? 'mysql']
        ));
    }
}
