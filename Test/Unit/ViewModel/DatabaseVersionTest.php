<?php
declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\ViewModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Morozov\PgCompat\ViewModel\DatabaseVersion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DatabaseVersionTest extends TestCase
{
    #[DataProvider('versions')]
    public function testTheDatabaseIsNamed(string $driver, string $version, array $expected): void
    {
        $pdo = $this->createStub(\PDO::class);
        $pdo->method('getAttribute')->willReturnMap([
            [\PDO::ATTR_DRIVER_NAME, $driver],
            [\PDO::ATTR_SERVER_VERSION, $version],
        ]);
        $adapter = $this->createStub(Mysql::class);
        $adapter->method('getConnection')->willReturn($pdo);
        $resourceConnection = $this->createStub(ResourceConnection::class);
        $resourceConnection->method('getConnection')->willReturn($adapter);

        $this->assertSame($expected, (new DatabaseVersion($resourceConnection))->get());
    }

    public static function versions(): array
    {
        return [
            ['pgsql', '18.6 (Homebrew)', ['PostgreSQL', '18.6']],
            ['pgsql', '17.2 (Debian 17.2-1.pgdg120+1)', ['PostgreSQL', '17.2']],
            ['mysql', '8.4.11', ['MySQL', '8.4.11']],
            ['mysql', '5.5.5-10.11.6-MariaDB-1:10.11.6', ['MariaDB', '10.11.6']],
            ['mysql', '11.4.13-MariaDB', ['MariaDB', '11.4.13']],
            ['oci', '23.0.0.0.0', []],
        ];
    }
}
