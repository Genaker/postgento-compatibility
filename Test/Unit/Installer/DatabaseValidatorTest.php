<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\Installer;

use Morozov\PgCompat\Installer\DatabaseServer;
use Morozov\PgCompat\Installer\DatabaseValidator;
use PHPUnit\Framework\TestCase;

class DatabaseValidatorTest extends TestCase
{
    private const ACCESS = ['db:5433', 'shop', 'magento', 'secret'];

    public function testAConnectionThatOpensIsAccepted(): void
    {
        $server = $this->createMock(DatabaseServer::class);
        $server->expects($this->once())->method('connect')->with(...self::ACCESS);
        $this->assertSame(
            ['success' => true, 'error' => null],
            (new DatabaseValidator($server))->validate(...self::ACCESS)
        );
    }

    public function testTheErrorOfTheServerIsShown(): void
    {
        $server = $this->createStub(DatabaseServer::class);
        $server->method('connect')->willThrowException(new \PDOException('password authentication failed'));
        $validator = new DatabaseValidator($server);
        $check = $validator->validate(...self::ACCESS);
        $this->assertFalse($check['success']);
        $this->assertStringContainsString('password authentication failed', $check['error']);
        $creation = $validator->createDatabaseIfNotExists(...self::ACCESS);
        $this->assertFalse($creation['created']);
        $this->assertStringContainsString('password authentication failed', $creation['error']);
    }

    public function testAMissingDatabaseIsCreated(): void
    {
        $connection = $this->createConnection(false);
        $connection->expects($this->once())->method('exec')
            ->with('CREATE DATABASE "shop" ENCODING \'UTF8\' TEMPLATE template0');
        $this->assertSame(
            ['created' => true, 'existed' => false, 'error' => null],
            $this->createDatabase($connection)
        );
    }

    public function testAnExistingDatabaseIsKept(): void
    {
        $connection = $this->createConnection(1);
        $connection->expects($this->never())->method('exec');
        $this->assertSame(
            ['created' => false, 'existed' => true, 'error' => null],
            $this->createDatabase($connection)
        );
    }

    private function createConnection(int|false $found): \PDO&\PHPUnit\Framework\MockObject\MockObject
    {
        $statement = $this->createStub(\PDOStatement::class);
        $statement->method('fetchColumn')->willReturn($found);
        $connection = $this->createMock(\PDO::class);
        $connection->method('prepare')->willReturn($statement);
        return $connection;
    }

    private function createDatabase(\PDO $connection): array
    {
        $server = $this->createMock(DatabaseServer::class);
        $server->expects($this->once())->method('connect')
            ->with('db:5433', 'postgres', 'magento', 'secret')->willReturn($connection);
        return (new DatabaseValidator($server))->createDatabaseIfNotExists(...self::ACCESS);
    }
}
