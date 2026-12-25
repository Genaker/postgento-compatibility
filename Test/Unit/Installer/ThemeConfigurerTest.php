<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\Installer;

use MageOS\Installer\Model\Command\ProcessResult;
use MageOS\Installer\Model\Command\ProcessRunner;
use MageOS\Installer\Model\Theme\ThemeRegistry;
use MageOS\Installer\Model\VO\DatabaseConfiguration;
use MageOS\Installer\Model\VO\ThemeConfiguration;
use Morozov\PgCompat\Installer\DatabaseServer;
use Morozov\PgCompat\Installer\ThemeConfigurer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

class ThemeConfigurerTest extends TestCase
{
    public function testTheThemeIsFoundInTheDatabaseAndSet(): void
    {
        $commands = [];
        $this->assertTrue($this->apply('7', $commands));
        $this->assertSame(
            [
                ['config:set', 'design/theme/theme_id', '7', '--scope=default', '--scope-code=0'],
                ['cache:clean', 'config', 'layout', 'full_page'],
            ],
            $commands
        );
    }

    public function testAnUnknownThemeIsReported(): void
    {
        $commands = [];
        $output = new BufferedOutput();
        $this->assertFalse($this->apply(false, $commands, $output));
        $this->assertSame([], $commands);
        $this->assertStringContainsString("Could not find theme 'My/theme'", $output->fetch());
    }

    private function apply(string|false $id, array &$commands, ?BufferedOutput $output = null): bool
    {
        $query = $this->createStub(\PDOStatement::class);
        $query->method('fetchColumn')->willReturn($id);
        $connection = $this->createMock(\PDO::class);
        $connection->expects($this->once())->method('prepare')
            ->with($this->stringContains('FROM "m2_theme" '))->willReturn($query);
        $server = $this->createStub(DatabaseServer::class);
        $server->method('connect')->willReturn($connection);
        $runner = $this->createStub(ProcessRunner::class);
        $runner->method('runMagentoCommand')->willReturnCallback(function (array $command) use (&$commands) {
            $commands[] = $command;
            return new ProcessResult(true, '');
        });
        return (new ThemeConfigurer($runner, new ThemeRegistry(), $server))->apply(
            new ThemeConfiguration(install: true, theme: 'My/theme'),
            new DatabaseConfiguration('db', 'shop', 'magento', 'secret', 'm2_'),
            '/shop',
            $output ?? new BufferedOutput()
        );
    }
}
