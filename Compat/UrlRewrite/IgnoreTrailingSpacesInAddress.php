<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Compat\UrlRewrite;

use Magento\UrlRewrite\Model\OptionProvider;
use Magento\UrlRewrite\Model\Storage\DbStorage;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;

/**
 * MySQL ignores spaces at the end of a text when it compares, so a link to "shirt.html%20" still finds the page.
 */
class IgnoreTrailingSpacesInAddress
{
    /**
     * Look an unknown address up without the spaces at its end, and lead the visitor to the right one
     *
     * @param DbStorage $subject
     * @param UrlRewrite|null $result
     * @param array $data
     * @return UrlRewrite|null
     */
    public function afterFindOneByData(DbStorage $subject, ?UrlRewrite $result, array $data): ?UrlRewrite
    {
        $address = $data[UrlRewrite::REQUEST_PATH] ?? null;
        if ($result !== null || !is_string($address)) {
            return $result;
        }
        $trimmed = rtrim(urldecode($address), ' ');
        if ($trimmed === urldecode($address)) {
            return null;
        }
        $found = $subject->findOneByData([UrlRewrite::REQUEST_PATH => $trimmed] + $data);
        if ($found !== null && !$found->getRedirectType()) {
            $found->setEntityType('custom')->setEntityId(0)->setTargetPath($found->getRequestPath())
                ->setRequestPath($address)->setRedirectType(OptionProvider::PERMANENT);
        }
        return $found;
    }
}
