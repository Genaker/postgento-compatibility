<?php

declare(strict_types=1);

namespace Morozov\PgCompat\DB;

use Magento\Framework\App\ResourceConnection\ConnectionFactory as MagentoConnectionFactory;
use Magento\Framework\DB\Adapter\DdlCache;

/**
 * Opens Postgres connections. Other databases are refused, or left to Magento when RequirePostgres allows them.
 *
 * The preference for ConnectionAdapterInterface is deliberately not taken over: on MySQL it may already
 * point to another module's adapter (or to the one of the integration test framework).
 */
class ConnectionFactory extends MagentoConnectionFactory
{
    /**
     * @inheritdoc
     */
    public function create(array $connectionConfig)
    {
        $this->objectManager->get(RequirePostgres::class)->check($connectionConfig);
        if (!DbEngine::isPostgres($connectionConfig)) {
            return parent::create(DbEngine::mysqlAdapterConfig($connectionConfig));
        }
        $connection = $this->objectManager->create(Postgres::class, ['config' => $connectionConfig])->getConnection();
        $connection->setCacheAdapter($this->objectManager->get(DdlCache::class));
        return $connection;
    }
}
