<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\DB;

use Magento\Framework\Exception\ConfigurationMismatchException;
use Morozov\PgCompat\DB\RequirePostgres;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;

class RequirePostgresTest extends TestCase
{
    #[DoesNotPerformAssertions]
    public function testPostgresIsAccepted(): void
    {
        (new RequirePostgres())->check(['engine' => 'postgresql', 'host' => 'db']);
    }

    #[DataProvider('otherDatabases')]
    public function testOtherDatabasesAreRefused(array $config, string $engine): void
    {
        $this->expectException(ConfigurationMismatchException::class);
        $this->expectExceptionMessage('Only PostgreSQL is available. This connection has the engine "' . $engine . '"');
        (new RequirePostgres())->check($config);
    }

    #[DataProvider('otherDatabases')]
    #[DoesNotPerformAssertions]
    public function testOtherDatabasesCanBeAllowed(array $config, string $engine): void // phpcs:ignore
    {
        (new RequirePostgres(true))->check($config);
    }

    public static function otherDatabases(): array
    {
        return [
            'mysql' => [['engine' => 'mysql', 'host' => 'db'], 'mysql'],
            'old env.php' => [['engine' => 'innodb', 'host' => 'db'], 'innodb'],
            'no engine' => [['host' => 'db'], 'mysql'],
        ];
    }
}
