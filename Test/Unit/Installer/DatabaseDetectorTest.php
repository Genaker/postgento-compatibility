<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\Installer;

use Morozov\PgCompat\Installer\DatabaseDetector;
use PHPUnit\Framework\TestCase;

class DatabaseDetectorTest extends TestCase
{
    public function testItFindsTheFirstPortThatAnswers(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int)substr(strrchr(stream_socket_get_name($server, false), ':'), 1);
        $this->assertSame(['host' => 'localhost', 'port' => $port], (new DatabaseDetector([1, $port]))->detect());
        fclose($server);
        $this->assertNull((new DatabaseDetector([1]))->detect());
    }
}
