<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Installer;

use Laminas\ServiceManager\ServiceLocatorInterface;
use Magento\Setup\Model\ObjectManagerProvider;
use Magento\Setup\Module\ConnectionFactory as SetupConnectionFactory;
use Morozov\PgCompat\DB\RequirePostgres;

/**
 * Refuses other databases during setup too. The check of the running shop is in \Morozov\PgCompat\DB\ConnectionFactory.
 */
class ConnectionFactory extends SetupConnectionFactory
{
    /**
     * @param ServiceLocatorInterface $services
     */
    public function __construct(private readonly ServiceLocatorInterface $services)
    {
        parent::__construct($services);
    }

    /**
     * @inheritdoc
     */
    public function create(array $connectionConfig)
    {
        // Created by Magento's object manager, because the switch is in app/etc/postgento/di.xml
        $objects = $this->services->get(ObjectManagerProvider::class)->get();
        $objects->get(RequirePostgres::class)->check($connectionConfig);
        return parent::create($connectionConfig);
    }
}
