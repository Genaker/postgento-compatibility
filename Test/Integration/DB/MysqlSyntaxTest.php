<?php
declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Integration\DB;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Ddl\Table;
use Magento\Framework\DB\Select;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Queries that MySQL accepts and Postgres does not, or answers in another way. Each one gives the same result on both.
 *
 * @magentoDbIsolation disabled
 * @magentoAppIsolation disabled
 */
class MysqlSyntaxTest extends TestCase
{
    private const TABLE = 'pgcompat_syntax';
    private const OTHER = 'pgcompat_syntax_other';

    /**
     * @var AdapterInterface
     */
    private AdapterInterface $connection;

    protected function setUp(): void
    {
        $this->connection = Bootstrap::getObjectManager()->get(ResourceConnection::class)->getConnection();
        $this->tearDown();
        $unique = ['type' => AdapterInterface::INDEX_TYPE_UNIQUE];
        $this->connection->createTable(
            $this->connection->newTable(self::TABLE)
                ->addColumn('id', Table::TYPE_INTEGER, null, ['identity' => true, 'nullable' => false, 'primary' => true])
                ->addColumn('code', Table::TYPE_TEXT, 20, ['nullable' => true])
                ->addColumn('sku', Table::TYPE_TEXT, 20, ['nullable' => true])
                ->addColumn('qty', Table::TYPE_INTEGER, null, ['nullable' => false, 'default' => 0])
                ->addColumn('options', Table::TYPE_TEXT, 50, ['nullable' => true])
                ->addColumn('body', Table::TYPE_BLOB, 1000, ['nullable' => true])
                ->addColumn('at', Table::TYPE_DATETIME, null, ['nullable' => true])
                ->addColumn('created_at', Table::TYPE_TIMESTAMP, null, ['nullable' => false, 'default' => Table::TIMESTAMP_INIT])
                ->addColumn('updated_at', Table::TYPE_TIMESTAMP, null, ['nullable' => false, 'default' => Table::TIMESTAMP_INIT_UPDATE])
                ->addIndex('PGCOMPAT_SYNTAX_CODE', ['code'], $unique)
                ->addIndex('PGCOMPAT_SYNTAX_SKU', ['sku'], $unique)
                ->setComment('Syntax')
        );
        $this->connection->createTable(
            $this->connection->newTable(self::OTHER)
                ->addColumn('id', Table::TYPE_INTEGER, null, ['identity' => true, 'nullable' => false, 'primary' => true])
                ->addColumn('code', Table::TYPE_TEXT, 20, ['nullable' => true])
                ->setComment('Second table')
        );
        $this->connection->insertMultiple(self::TABLE, [
            ['id' => 1, 'code' => 'a', 'sku' => 's1', 'qty' => 1, 'options' => '1,12', 'at' => '2026-01-01 00:00:00'],
            ['id' => 2, 'code' => 'b', 'sku' => 's2', 'qty' => 1, 'options' => '2', 'at' => '2026-01-10 00:00:00'],
            ['id' => 3, 'code' => 'c', 'sku' => 's3', 'qty' => 0, 'options' => '', 'at' => null],
        ]);
        $this->connection->insertMultiple(self::OTHER, [['id' => 1, 'code' => 'x'], ['id' => 2, 'code' => 'y']]);
    }

    protected function tearDown(): void
    {
        $this->connection->dropTable(self::TABLE);
        $this->connection->dropTable(self::OTHER);
    }

    /**
     * @param string $condition Condition written the way extensions and core write it
     * @param int[] $ids Rows it finds
     */
    #[DataProvider('conditions')]
    public function testConditionFindsRows(string $condition, array $ids): void
    {
        $sql = "SELECT id FROM pgcompat_syntax AS t WHERE $condition ORDER BY id";
        $this->assertEquals($ids, $this->connection->fetchCol($sql));
    }

    public static function conditions(): array
    {
        return [
            'value in a list' => ["FIND_IN_SET('12', options)", [1]],
            'names in backticks' => ['`t`.`code` = \'a\'', [1]],
            'empty text in double quotes' => ['options != ""', [1, 2]],
            'date in double quotes' => ['at < "2026-01-05"', [1]],
            'text in double quotes' => ['code = "b"', [2]],
            'interval' => ["at + INTERVAL 5 DAY < '2026-01-10'", [1]],
            'date_add' => ["DATE_ADD(at, INTERVAL 1 MONTH) > '2026-02-05'", [2]],
            'pattern' => ["code REGEXP '^[ab]$'", [1, 2]],
            'like on a date' => ["at LIKE '2026-01-1%'", [2]],
            'number as a condition' => ['(qty)', [1, 2]],
            'number beside another condition' => ['CASE WHEN qty AND id > 1 THEN 1 ELSE 0 END = 1', [2]],
            'total beside another condition' => [
                '1 = (SELECT IF(MAX(o.id) > 1 AND COUNT(*), 1, 0) FROM pgcompat_syntax_other AS o WHERE o.id >= t.id)',
                [1, 2],
            ],
            'path in double quotes' => ['code != "/media/a.jpg" AND id = 1', [1]],
            'case matters with BINARY' => ["BINARY code = 'a' OR BINARY code = 'B'", [1]],
            'column of a table named like a word of the language' => [
                "id IN (SELECT is.id FROM pgcompat_syntax_other AS `is` WHERE is.code = 'x')",
                [1],
            ],
            'case matters in a cast to binary' => ["CAST(code AS BINARY) = 'a' OR CAST(code AS BINARY) = 'B'", [1]],
            'number as text' => ["CAST(id AS CHAR) = '2'", [2]],
            'value in JSON' => ["JSON_UNQUOTE(JSON_EXTRACT('{\"a\":{\"b\":\"c\"}}', '$.a.b')) = code", [3]],
            'IF' => ['IF(qty = 1, id, 0) > 1', [2]],
            'IFNULL' => ["IFNULL(at, '2030-01-01') > '2029-01-01'", [3]],
            'distinct count of two columns leaves out empty values' => [
                'id = 2 AND 2 = (SELECT COUNT(DISTINCT s.qty, s.at) FROM pgcompat_syntax AS s)',
                [2],
            ],
            'division by zero' => ['1 / NULLIF(qty, 0) IS NULL', [3]],
        ];
    }

    /**
     * @param \Closure $change Gets the select from the table under the alias "t"
     */
    #[DataProvider('selects')]
    public function testSelectGivesRows(\Closure $change, array $expected): void
    {
        $select = $this->connection->select()->from(['t' => self::TABLE], []);
        $this->assertEquals($expected, $this->connection->fetchAll($change($select, $this->connection) ?? $select));
    }

    public static function selects(): array
    {
        $expr = static fn (string $sql) => new \Zend_Db_Expr($sql);
        $join = static fn (Select $select) => $select->join(['o' => self::OTHER], 'o.id = t.id', []);
        return [
            'total next to a column' => [
                static fn (Select $s) => $s->columns(['c' => $expr('COUNT(*)')])->columns(['small' => $expr('MIN(id)'), 'at'])
                    ->where('id = 1')->order('code'),
                [['c' => 1, 'small' => 1, 'at' => '2026-01-01 00:00:00']],
            ],
            'column next to a total in one expression' => [
                static fn (Select $s) => $s->columns(['qty', 'n' => $expr('SUM(t.id) * t.qty + 1')])->group('t.qty')
                    ->order('qty'),
                [['qty' => 0, 'n' => 1], ['qty' => 1, 'n' => 4]],
            ],
            'getCheckSql given as text to a grouped select' => [
                static fn (Select $s, AdapterInterface $c) => $s
                    ->columns(['qty', 'v' => (string) $c->getCheckSql("(t.qty = 1) AND SUM(t.id) OR (t.code IS NULL)", 1, 0)])
                    ->group('t.qty')->order('qty'),
                [['qty' => 0, 'v' => 0], ['qty' => 1, 'v' => 1]],
            ],
            'conditions are numbers' => [
                static fn (Select $s) => $s->columns([
                    'most' => $expr('MAX(id > 2)'), 'least' => $expr('MIN(id > 2)'), 'total' => $expr('SUM(id > 1)'),
                ]),
                [['most' => 1, 'least' => 0, 'total' => 2]],
            ],
            'condition of a subquery compared with a number' => [
                static fn (Select $s, AdapterInterface $c) => $c->select()
                    ->from(['s' => $s->columns(['id', 'big' => $expr('(id > 1 AND qty = 1)')])], ['id'])
                    ->where('big = 1 AND big <> 0'),
                [['id' => 2]],
            ],
            'GROUP_CONCAT' => [
                static fn (Select $s) => $s->columns([
                    'a' => $expr("GROUP_CONCAT(code ORDER BY id DESC SEPARATOR '; ')"),
                    'b' => $expr('GROUP_CONCAT(DISTINCT qty ORDER BY qty)'),
                ]),
                [['a' => 'c; b; a', 'b' => '0,1']],
            ],
            'HAVING without groups' => [
                static fn (Select $s) => $s->columns(['id', 'twice' => $expr('id * 2')])->having('twice > ?', 4),
                [['id' => 3, 'twice' => 6]],
            ],
            'HAVING with a column that is not grouped' => [
                static fn (Select $s) => $s->columns(['qty', 'code'])->group('t.qty')->having("t.code = 'c'"),
                [['qty' => 0, 'code' => 'c']],
            ],
            'alias inside an expression in the order' => [
                static fn (Select $s) => $s->columns(['id', 'n' => $expr('id * 2')])->order($expr('n % 4 DESC'))->order('id'),
                [['id' => 1, 'n' => 2], ['id' => 3, 'n' => 6], ['id' => 2, 'n' => 4]],
            ],
            'group by a column that two tables have' => [
                static fn (Select $s) => $join($s)->columns(['code' => 't.code'])->group('code'),
                [['code' => 'a'], ['code' => 'b']],
            ],
            'getCheckSql in the order' => [
                static fn (Select $s, AdapterInterface $c) => $s->columns(['id'])
                    ->order($c->getCheckSql('qty = 0', '0', '1'))->order('id'),
                [['id' => 3], ['id' => 1], ['id' => 2]],
            ],
            'a number as the condition of getCheckSql' => [
                static fn (Select $s, AdapterInterface $c) => $s
                    ->columns(['id', 'v' => $c->getCheckSql('qty', "'yes'", "'no'")])->where('id > 1')->order('id'),
                [['id' => 2, 'v' => 'yes'], ['id' => 3, 'v' => 'no']],
            ],
            'alias with capital letters' => [
                static fn (Select $s, AdapterInterface $c) => $c->select()
                    ->from(['mainTable' => self::TABLE], ['id'])->where($expr('mainTable.qty = 0')),
                [['id' => 3]],
            ],
            'empty id among others' => [
                static fn (Select $s) => $s->columns(['id'])->where('id IN (?)', ['', '2']),
                [['id' => 2]],
            ],
            'every id but an empty one' => [
                static fn (Select $s) => $s->columns(['c' => $expr('COUNT(*)')])->where('id != ?', ''),
                [['c' => 3]],
            ],
            'number compared with a text' => [
                static fn (Select $s) => $s->columns(['id'])->where('t.id = t.options AND t.id > 1'),
                [['id' => 2]],
            ],
        ];
    }

    public function testDistinctRowsAreSortedByAnotherColumn(): void
    {
        $select = $this->connection->select()->distinct()->from(self::TABLE, ['code'])->order('at DESC');
        $this->assertSame(['b', 'a', 'c'], $this->connection->fetchCol($select));
    }

    /**
     * The images of the products are read in this way, a page after a page
     */
    public function testEqualRowsStayOneRowWhenSortedByAnotherColumn(): void
    {
        $this->connection->update(self::TABLE, ['code' => null, 'sku' => null]);
        $select = $this->connection->select()->distinct()
            ->from(['t' => self::TABLE], ['code', 'text' => new \Zend_Db_Expr("'x'")])->order('t.id ASC')->limit(10);
        $this->assertSame([['code' => null, 'text' => 'x']], $this->connection->fetchAll($select));
        $count = $this->connection->select()->from(['s' => $select], [new \Zend_Db_Expr('COUNT(*)')]);
        $this->assertEquals(1, $this->connection->fetchOne($count));

        // The same with groups, which get an order of their own when they have none
        $select = $this->connection->select()->distinct()->from(['t' => self::TABLE], ['code'])->group('t.id');
        $this->assertSame([['code' => null]], $this->connection->fetchAll($select));
        $select->order('t.id DESC')->limit(10);
        $this->assertSame([['code' => null]], $this->connection->fetchAll($select));
    }

    public function testRowsKeepTheirPlaceAfterAnUpdate(): void
    {
        $this->connection->update(self::TABLE, ['qty' => 5], 'id = 1');
        $this->assertEquals([1, 2, 3], $this->connection->fetchCol($this->connection->select()->from(self::TABLE, ['id'])));
    }

    public function testInsertUpdatesTheRowWithAnyOfTheUniqueKeys(): void
    {
        $this->connection->insertOnDuplicate(self::TABLE, ['code' => 'a', 'sku' => 's1', 'qty' => 7], ['qty']);
        $this->connection->insertOnDuplicate(self::TABLE, ['code' => 'new', 'sku' => 's2', 'qty' => 8], ['qty']);
        $this->connection->insertOnDuplicate(self::TABLE, ['code' => 'c', 'sku' => 'new', 'qty' => 9], ['qty']);
        $this->assertEquals([1 => 7, 2 => 8, 3 => 9], $this->pairs('qty'));
    }

    public function testUpdateAndDeleteWrittenForMysqlRun(): void
    {
        $this->connection->query(
            'UPDATE pgcompat_syntax AS t INNER JOIN pgcompat_syntax_other AS o ON o.id = t.id SET t.code = o.code'
        );
        $this->assertSame([1 => 'x', 2 => 'y', 3 => 'c'], $this->pairs('code'));
        $this->connection->query('DELETE FROM pgcompat_syntax ORDER BY id LIMIT 2');
        $this->assertSame([3 => 'c'], $this->pairs('code'));
    }

    public function testNextIdFollowsCopiedRows(): void
    {
        $this->connection->delete(self::OTHER);
        $this->connection->query('INSERT INTO pgcompat_syntax_other (id, code) SELECT id, code FROM pgcompat_syntax');
        $this->connection->insert(self::OTHER, ['code' => 'next']);
        $this->assertGreaterThan(3, (int) $this->connection->fetchOne("SELECT id FROM pgcompat_syntax_other WHERE code = 'next'"));
    }

    public function testUpdateTimeIsSetByTheDatabase(): void
    {
        $old = '2020-01-01 00:00:00';
        $this->connection->update(self::TABLE, ['updated_at' => $old]);
        $this->assertSame([$old, $old, $old], array_values($this->pairs('updated_at')), 'A given time is kept');
        $this->connection->update(self::TABLE, ['qty' => 1], 'id = 1');
        $this->assertSame($old, $this->pairs('updated_at')[1], 'Nothing has changed');
        $this->connection->update(self::TABLE, ['qty' => 2], 'id = 1');
        $times = $this->pairs('updated_at');
        $this->assertGreaterThan($old, $times[1]);
        $this->assertSame($old, $times[2]);
    }

    public function testTimesHaveWholeSeconds(): void
    {
        $this->connection->update(self::TABLE, ['at' => new \Zend_Db_Expr('CURRENT_TIMESTAMP')], 'id = 1');
        foreach (['at', 'created_at', 'updated_at'] as $column) {
            $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $this->pairs($column)[1], $column);
        }
    }

    public function testDateMayDependOnACondition(): void
    {
        $date = $this->connection->getCaseSql('id', [1 => "'2026-05-01 00:00:00'", 2 => "'2026-06-01 00:00:00'"], 'at');
        $this->connection->update(self::TABLE, ['at' => $date], 'id < 3');
        $this->assertSame([1 => '2026-05-01 00:00:00', 2 => '2026-06-01 00:00:00', 3 => null], $this->pairs('at'));
    }

    public function testBinaryValueIsReadAsItWasWritten(): void
    {
        $value = "\x00\xff'\\binary";
        $this->connection->insert(self::TABLE, ['code' => 'bin', 'body' => $value]);
        $select = $this->connection->select()->from(self::TABLE, ['body'])->where('code = ?', 'bin');
        $this->assertSame($value, $this->connection->fetchOne($select));
        $this->assertSame(['body' => $value], $this->connection->fetchRow($select));
    }

    public function testIndexKeepsTheNameItWasGiven(): void
    {
        $indexes = $this->connection->getIndexList(self::TABLE);
        $this->assertArrayHasKey('PGCOMPAT_SYNTAX_CODE', $indexes);
        $this->connection->dropIndex(self::TABLE, 'PGCOMPAT_SYNTAX_CODE');
        $this->connection->resetDdlCache(self::TABLE);
        $this->assertArrayNotHasKey('PGCOMPAT_SYNTAX_CODE', $this->connection->getIndexList(self::TABLE));
    }

    public function testViewWithTheRightsOfItsReaderIsCreated(): void
    {
        $this->connection->query('CREATE SQL SECURITY INVOKER VIEW `pgcompat_view` AS SELECT id, code FROM pgcompat_syntax');
        try {
            $this->assertSame('b', $this->connection->fetchOne("SELECT code FROM pgcompat_view WHERE id = 2"));
        } finally {
            $this->connection->query('DROP VIEW pgcompat_view');
        }
    }

    public function testZeroDateThatPhpHasReadIsStored(): void
    {
        $date = $this->connection->formatDate('0000-00-00 00:00:00');
        $this->connection->update(self::TABLE, ['at' => $date], 'id = 1');
        $this->assertStringStartsWith('1970-01-01', $this->pairs('at')[1]);
    }

    public function testTextTakesAnyCharacter(): void
    {
        $support = Bootstrap::getObjectManager()->create(\Magento\Ui\Model\ResourceModel\Utf8mb4Support::class);
        $this->assertTrue($support->isColumnSupported('sales_order_status_history', 'comment'));
        $this->assertFalse($support->isColumnSupported('sales_order_status_history', 'entity_id'));
    }

    public function testCustomerGroupIsFoundInAnyCase(): void
    {
        $select = $this->connection->select()->from('customer_group', 'customer_group_id')
            ->where('customer_group_code = ?', 'general');
        $this->assertEquals(1, $this->connection->fetchOne($select));
    }

    public function testServiceStatementsRun(): void
    {
        foreach (['OPTIMIZE TABLE pgcompat_syntax', 'ANALYZE TABLE pgcompat_syntax', 'SHOW TRIGGERS'] as $sql) {
            $this->assertInstanceOf(\Zend_Db_Statement_Interface::class, $this->connection->query($sql), $sql);
        }
        $plan = $this->connection->fetchAll('EXPLAIN SELECT * FROM pgcompat_syntax');
        $this->assertArrayHasKey('rows', $plan[0]);
    }

    private function pairs(string $column): array
    {
        return $this->connection->fetchPairs("SELECT id, $column FROM pgcompat_syntax ORDER BY id");
    }
}
