<?php
declare(strict_types=1);

namespace Morozov\PgCompat\Test\Integration\DB;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ResourceConnection\ConnectionFactory;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\TableNotFoundException;
use Magento\Framework\DB\Profiler;
use Magento\Framework\Model\ResourceModel\Db\Profiler as ResourceProfiler;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Magento's profiler records the queries of the adapter. The test of Magento for it opens a connection of MySQL itself.
 *
 * @magentoDbIsolation disabled
 */
class ProfilerTest extends TestCase
{
    /**
     * @var AdapterInterface
     */
    private AdapterInterface $connection;

    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $config = $objectManager->get(DeploymentConfig::class)->get('db/connection/default');
        $config['profiler'] = ['class' => ResourceProfiler::class, 'enabled' => true];
        $this->connection = $objectManager->get(ConnectionFactory::class)->create($config);
    }

    protected function tearDown(): void
    {
        $this->connection->closeConnection();
    }

    #[DataProvider('statements')]
    public function testAStatementIsRecordedWithItsType(string $sql, int $type): void
    {
        $this->connection->query($sql);
        $profiles = $this->connection->getProfiler()->getQueryProfiles($type);
        $this->assertCount(1, $profiles);
        $this->assertSame($sql, end($profiles)->getQuery());
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function statements(): array
    {
        return [
            'select' => ['SELECT * FROM setup_module', Profiler::SELECT],
            'insert' => ["INSERT INTO flag (flag_code, state) SELECT 'none', 0 WHERE FALSE", Profiler::INSERT],
            'update' => ["UPDATE setup_module SET schema_version = '1' WHERE module = 'none'", Profiler::UPDATE],
            'delete' => ["DELETE FROM setup_module WHERE module = 'none'", Profiler::DELETE],
        ];
    }

    public function testAFailedStatementIsRecordedToo(): void
    {
        try {
            $this->connection->fetchAll('SELECT * FROM unknown_table');
            $this->fail('The table does not exist');
        } catch (TableNotFoundException) {
            $this->connection->fetchAll('SELECT * FROM setup_module');
        }
        $this->assertCount(2, $this->connection->getProfiler()->getQueryProfiles(Profiler::SELECT));
    }
}
