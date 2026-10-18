<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Test\Integration\Block;

use PerfCommerce\Base\Model\Cache\AbstractCacheType;

/**
 * Stands in for a module cache type, reusing the core "collections" type so no cache.xml is needed.
 */
class TestCacheType extends AbstractCacheType
{
    public const TYPE_IDENTIFIER = 'collections';
    public const CACHE_TAG = 'COLLECTION_DATA';
}
