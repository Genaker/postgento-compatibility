<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Installer;

use Magento\Framework\Config\ConfigOptionsListConstants;
use Magento\Setup\Model\ConfigOptionsList as MagentoOptions;
use Morozov\PgCompat\DB\DbEngine;

/**
 * Makes PostgreSQL the default of bin/magento setup:install --db-engine.
 */
class ConfigOptionsList extends MagentoOptions
{
    /**
     * @inheritdoc
     */
    public function getOptions()
    {
        $options = parent::getOptions();
        foreach ($options as $option) {
            if ($option->getName() === ConfigOptionsListConstants::INPUT_KEY_DB_ENGINE) {
                $option->setDefault(DbEngine::NAME);
            }
        }
        return $options;
    }
}
