<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Model\Cache;

use Magento\Framework\App\Cache\Type\FrontendPool;
use Magento\Framework\Cache\Frontend\Decorator\TagScope;

/**
 * Base for a PerfCommerce module's own cache type (System → Cache Management), which is that module's
 * "enable caching" switch. A subclass only defines the two constants and is declared in etc/cache.xml:
 *
 *     class Type extends AbstractCacheType
 *     {
 *         public const TYPE_IDENTIFIER = 'perfcommerce_slider';
 *         public const CACHE_TAG = 'PERFCOMMERCE_SLIDER';
 *     }
 */
abstract class AbstractCacheType extends TagScope
{
    public const TYPE_IDENTIFIER = '';
    public const CACHE_TAG = '';

    /**
     * @param FrontendPool $cacheFrontendPool
     * @throws \LogicException When the subclass does not define both constants.
     */
    public function __construct(FrontendPool $cacheFrontendPool)
    {
        if (static::TYPE_IDENTIFIER === '' || static::CACHE_TAG === '') {
            throw new \LogicException(static::class . ' must define TYPE_IDENTIFIER and CACHE_TAG.');
        }
        parent::__construct($cacheFrontendPool->get(static::TYPE_IDENTIFIER), static::CACHE_TAG);
    }
}
