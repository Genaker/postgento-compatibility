<?php
declare(strict_types=1);

namespace Morozov\PgCompat\Test\Integration\DB;

use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * The bottom of a page of the admin, as an administrator sees it
 *
 * @magentoAppArea adminhtml
 */
class AdminFooterTest extends AbstractBackendController
{
    /** @var string */
    protected $uri = 'backend/admin/system_account/index';

    /** @var string */
    protected $resource = 'Magento_Backend::myaccount';

    public function testTheDatabaseIsNamedUnderTheVersionOfMagento(): void
    {
        $this->dispatch($this->uri);
        $page = preg_replace('/\s+/', ' ', strip_tags($this->getResponse()->getBody()));

        self::assertMatchesRegularExpression('/ ver\. \S+ PostgreSQL ver\. \d+(\.\d+)+ /', $page);
        self::assertSame(1, preg_match_all('/PostgreSQL ver\. \d/', $page), 'The line is there once');
    }
}
