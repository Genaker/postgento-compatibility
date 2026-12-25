<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\Installer;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\Encryption\KeyValidator;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Setup\ConfigOptionsListInterface;
use Magento\Setup\Model\ConfigGenerator;
use Magento\Setup\Model\ConfigOptionsList\DriverOptions;
use Magento\Setup\Validator\DbValidator;
use Morozov\PgCompat\Installer\ConfigOptionsList;
use PHPUnit\Framework\TestCase;

class ConfigOptionsListTest extends TestCase
{
    public function testPostgresIsTheDefaultDatabase(): void
    {
        $lists = $this->createStub(ConfigOptionsListInterface::class);
        $lists->method('getOptions')->willReturn([]);
        $objects = $this->createStub(ObjectManagerInterface::class);
        $objects->method('get')->willReturn($lists);
        ObjectManager::setInstance($objects);

        $options = new ConfigOptionsList(
            $this->createStub(ConfigGenerator::class),
            $this->createStub(DbValidator::class),
            $this->createStub(KeyValidator::class),
            $this->createStub(DriverOptions::class)
        );
        $defaults = [];
        foreach ($options->getOptions() as $option) {
            $defaults[$option->getName()] = $option->getDefault();
        }
        $this->assertSame('postgresql', $defaults['db-engine']);
    }
}
