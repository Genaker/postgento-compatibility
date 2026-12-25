<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\Installer;

use Laminas\ServiceManager\ServiceLocatorInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Setup\Model\ObjectManagerProvider;
use Morozov\PgCompat\DB\RequirePostgres;
use Morozov\PgCompat\Installer\ConnectionFactory;
use PHPUnit\Framework\TestCase;

class ConnectionFactoryTest extends TestCase
{
    public function testSetupRefusesMysql(): void
    {
        $this->expectExceptionMessage('Only PostgreSQL is available.');
        $this->create(false);
    }

    public function testSetupGoesOnWithMysqlWhenItIsAllowed(): void
    {
        $this->expectExceptionMessage("MySQL adapter: Missing required configuration option 'host'");
        $this->create(true);
    }

    private function create(bool $allowMysql): void
    {
        $objects = $this->createStub(ObjectManagerInterface::class);
        $objects->method('get')->willReturnCallback(fn (string $class) => $class === RequirePostgres::class
            ? new RequirePostgres($allowMysql)
            : $this->createStub($class));
        $provider = $this->createStub(ObjectManagerProvider::class);
        $provider->method('get')->willReturn($objects);
        $services = $this->createStub(ServiceLocatorInterface::class);
        $services->method('get')->willReturn($provider);
        (new ConnectionFactory($services))->create(['engine' => 'innodb']);
    }
}
