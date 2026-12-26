<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\Compat\UrlRewrite;

use Magento\Framework\Serialize\Serializer\Json;
use Magento\UrlRewrite\Model\Storage\DbStorage;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;
use Morozov\PgCompat\Compat\UrlRewrite\IgnoreTrailingSpacesInAddress;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class IgnoreTrailingSpacesInAddressTest extends TestCase
{
    #[TestWith(['shirt.html ', 0, 'shirt.html', 301])]
    #[TestWith(['shirt.html%20', 0, 'shirt.html', 301])]
    #[TestWith(['shirt.html ', 302, 'catalog/product/view/id/1', 302])]
    public function testAddressIsFoundWithoutTheSpaces(string $asked, int $type, string $target, int $expected): void
    {
        $storage = $this->createMock(DbStorage::class);
        $storage->expects($this->once())->method('findOneByData')
            ->with(['request_path' => 'shirt.html', 'store_id' => 1])->willReturn($this->address($type));

        $found = (new IgnoreTrailingSpacesInAddress())
            ->afterFindOneByData($storage, null, ['request_path' => $asked, 'store_id' => 1]);
        $this->assertSame([$target, $expected], [$found->getTargetPath(), (int) $found->getRedirectType()]);
    }

    public function testNothingIsAskedWhenTheAddressIsKnownOrHasNoSpaces(): void
    {
        $storage = $this->createMock(DbStorage::class);
        $storage->expects($this->never())->method('findOneByData');
        $plugin = new IgnoreTrailingSpacesInAddress();
        $known = $this->address(0);
        $this->assertSame($known, $plugin->afterFindOneByData($storage, $known, ['request_path' => 'shirt.html ']));
        $this->assertNull($plugin->afterFindOneByData($storage, null, ['request_path' => 'hat.html']));
        $this->assertNull($plugin->afterFindOneByData($storage, null, ['entity_id' => 1]));
    }

    private function address(int $redirectType): UrlRewrite
    {
        return new UrlRewrite([
            'entity_type' => 'product',
            'entity_id' => 1,
            'request_path' => 'shirt.html',
            'target_path' => 'catalog/product/view/id/1',
            'redirect_type' => $redirectType,
        ], new Json());
    }
}
