<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Test\Integration\Model;

use PerfCommerce\Base\Model\AbstractCachedModel;

/**
 * Entity model for AbstractCachedModelTest (no resource model: the test only calls the cache hooks).
 */
class TestCachedModel extends AbstractCachedModel
{
    public const CACHE_TAG = 'perfcommerce_test';

    /**
     * @var string
     */
    protected $_cacheTag = self::CACHE_TAG;
}
