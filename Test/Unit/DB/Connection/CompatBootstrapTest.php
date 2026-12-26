<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\DB\Connection;

use Morozov\PgCompat\DB\Connection\CompatBootstrap;
use PHPUnit\Framework\TestCase;

class CompatBootstrapTest extends TestCase
{
    /**
     * @var string[]
     */
    private array $executed = [];

    public function testCreatesFunctionsOnceAndThenRemembersTheVersion(): void
    {
        $bootstrap = new CompatBootstrap();
        $bootstrap->ensure($this->connection('', []), static fn () => null);

        $this->assertTrue($bootstrap->isReady());
        $sql = implode("\n", $this->executed);
        $this->assertStringContainsString('CREATE EXTENSION IF NOT EXISTS citext', $sql);
        $this->assertStringContainsString('find_in_set(text, text)', $sql);
        $this->assertStringContainsString('get_lock(name text, timeout integer)', $sql);
        $this->assertSame(1, preg_match("/COMMENT ON FUNCTION utc_timestamp\(\) IS '(\w+)'/", $sql, $version));

        $this->executed = [];
        (new CompatBootstrap())->ensure($this->connection($version[1], []), static fn () => null);
        $this->assertSame([], $this->executed, 'An up-to-date database is only read');
    }

    public function testConvertsColumnsThatMysqlComparesWithoutCase(): void
    {
        $changed = [];
        (new CompatBootstrap())->ensure(
            $this->connection(
                '',
                [['customer_entity', 'email', 'character varying(255)']],
                [['DROP VIEW v', 'CREATE VIEW v AS SELECT email FROM customer_entity']]
            ),
            static function (string $table) use (&$changed) {
                $changed[] = $table;
            }
        );

        $this->assertSame(['customer_entity'], $changed);
        $this->assertContains(
            'DROP VIEW v; ALTER TABLE "customer_entity" ALTER COLUMN "email" TYPE citext; '
            . 'COMMENT ON COLUMN "customer_entity"."email" IS \'varchar(255)\'; '
            . 'CREATE VIEW v AS SELECT email FROM customer_entity',
            $this->executed
        );
    }

    public function testForeignKeyIsCreatedAgainWithTheSameTypeOnBothSides(): void
    {
        $key = ['ALTER TABLE item DROP CONSTRAINT k', 'ALTER TABLE item ADD CONSTRAINT k FOREIGN KEY'];
        (new CompatBootstrap())->ensure(
            $this->connection('', [['inventory_source', 'source_code', 'character varying(255)']], [], [
                [...$key, 'item', 'source', 'character varying(255)', 1],
                [...$key, 'inventory_source', 'source_code', 'character varying(255)', 1],
            ]),
            static fn () => null
        );

        $this->assertContains(
            'ALTER TABLE item DROP CONSTRAINT k; '
            . 'ALTER TABLE "inventory_source" ALTER COLUMN "source_code" TYPE citext; '
            . 'COMMENT ON COLUMN "inventory_source"."source_code" IS \'varchar(255)\'; '
            . 'ALTER TABLE "item" ALTER COLUMN "source" TYPE citext; '
            . 'COMMENT ON COLUMN "item"."source" IS \'varchar(255)\'; '
            . 'ALTER TABLE item ADD CONSTRAINT k FOREIGN KEY',
            $this->executed
        );
    }

    public function testMissingPermissionIsReported(): void
    {
        $connection = $this->createStub(\PDO::class);
        $connection->method('query')->willThrowException(new \PDOException('permission denied'));
        $bootstrap = new CompatBootstrap();

        try {
            $bootstrap->ensure($connection, static fn () => null);
            $this->fail('An exception was expected');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('permission denied', $e->getMessage());
            $this->assertFalse($bootstrap->isReady());
        }
    }

    private function connection(string $version, array $pending, array $views = [], array $keys = []): \PDO
    {
        $statement = $this->createStub(\PDOStatement::class);
        $statement->method('fetchColumn')->willReturn($version);
        $statement->method('fetchAll')->willReturn($pending);
        $viewsStatement = $this->createStub(\PDOStatement::class);
        $viewsStatement->method('fetchAll')->willReturn($views);
        $keysStatement = $this->createStub(\PDOStatement::class);
        $keysStatement->method('fetchAll')->willReturn($keys);
        $statement->method('fetch')->willReturn([$version, $pending ? 1 : 0]);
        $connection = $this->createStub(\PDO::class);
        $connection->method('query')->willReturnCallback(
            static fn (string $sql) => match (true) {
                str_contains($sql, 'DROP VIEW') => $viewsStatement,
                str_contains($sql, 'DROP CONSTRAINT') => $keysStatement,
                default => $statement,
            }
        );
        $connection->method('exec')->willReturnCallback(function (string $sql) {
            $this->executed[] = $sql;
            return 0;
        });
        return $connection;
    }
}
