<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Test\Integration\Block;

use PerfCommerce\Base\Block\AbstractCachedBlock;

/**
 * Concrete AbstractCachedBlock for tests: counts renders, uses the core "collections" cache type as its
 * module cache type.
 */
class TestCachedBlock extends AbstractCachedBlock
{
    /**
     * @var int
     */
    public static int $renderCount = 0;

    /**
     * @inheritDoc
     */
    protected function getCacheTypeClass(): string
    {
        return TestCacheType::class;
    }

    /**
     * @inheritDoc
     */
    protected function getEntityCacheTag(): string
    {
        return 'perfcommerce_test';
    }

    /**
     * @inheritDoc
     */
    protected function getCacheEntityId(): ?int
    {
        return $this->hasData('test_entity_id') ? (int) $this->getData('test_entity_id') : null;
    }

    /**
     * @inheritDoc
     */
    protected function getRelatedIdentities(): array
    {
        return (array) $this->getData('test_related');
    }

    /**
     * @inheritDoc
     */
    protected function isCacheVaryByCustomerGroup(): bool
    {
        return (bool) $this->getData('test_vary_by_group');
    }

    /**
     * @inheritDoc
     */
    protected function isCacheVaryByCurrency(): bool
    {
        return (bool) $this->getData('test_vary_by_currency');
    }

    /**
     * Render counter output.
     *
     * @return string
     */
    protected function _toHtml()
    {
        self::$renderCount++;
        return 'render #' . self::$renderCount;
    }
}
