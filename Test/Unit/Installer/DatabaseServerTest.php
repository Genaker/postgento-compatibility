<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\Installer;

use Morozov\PgCompat\Installer\DatabaseServer;
use PHPUnit\Framework\TestCase;

class DatabaseServerTest extends TestCase
{
    public function testThePortIsReadFromTheHost(): void
    {
        $server = new DatabaseServer();
        $this->assertSame('pgsql:host=db;port=5432;dbname=shop', $server->getDsn('db', 'shop'));
        $this->assertSame('pgsql:host=db;port=5433;dbname=shop', $server->getDsn('db:5433', 'shop'));
    }
}
