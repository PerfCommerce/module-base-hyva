<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Block;

use Magento\Framework\App\Http\Context as HttpContext;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Store\Model\Store;
use PerfCommerce\Base\Model\Cache\AbstractCacheType;

/**
 * Base for PerfCommerce blocks that render one entity's HTML (the caching contract in CLAUDE.md §6).
 *
 * - The module's own cache type is the on/off switch: when it is disabled (or the entity is unknown) the block
 *   is not cached. Magento additionally requires the core "Blocks HTML output" type to be enabled.
 * - Identities: "<entity tag>_<id>" plus getRelatedIdentities(); FPC tags every page that renders the block, and
 *   saving the entity (an AbstractCachedModel with the same cache tag) cleans its block and page cache entries.
 * - Cache entries carry the module cache type's tag, so refreshing that type in Cache Management cleans them.
 * - Cache key: cache type, entity id, store, theme, template; customer group and currency only when opted in.
 *   Never render per-customer data in these blocks.
 */
abstract class AbstractCachedBlock extends Template implements IdentityInterface
{
    public const DEFAULT_CACHE_LIFETIME = 86400;

    /**
     * Http context key for the customer group (\Magento\Customer\Model\Context::CONTEXT_GROUP).
     */
    private const CONTEXT_CUSTOMER_GROUP = 'customer_group';

    /**
     * @param Context $context
     * @param HttpContext $httpContext
     * @param mixed[] $data
     */
    public function __construct(
        Context $context,
        private readonly HttpContext $httpContext,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * The module's cache type class.
     *
     * @return class-string<AbstractCacheType>
     */
    abstract protected function getCacheTypeClass(): string;

    /**
     * Entity cache tag prefix, the same as the entity model's $_cacheTag, e.g. "perfcommerce_slider".
     *
     * @return string
     */
    abstract protected function getEntityCacheTag(): string;

    /**
     * ID of the rendered entity, or null when there is nothing to render (then the block is not cached).
     *
     * @return int|null
     */
    abstract protected function getCacheEntityId(): ?int;

    /**
     * Tags of other entities in the output, e.g. "cat_p_12" or "cms_b_3".
     *
     * @return string[]
     */
    protected function getRelatedIdentities(): array
    {
        return [];
    }

    /**
     * Extra cache key parts for anything else that changes the output (e.g. widget parameters).
     *
     * @return string[]
     */
    protected function getAdditionalCacheKeyInfo(): array
    {
        return [];
    }

    /**
     * Whether the output depends on the customer group (e.g. it shows prices).
     *
     * @return bool
     */
    protected function isCacheVaryByCustomerGroup(): bool
    {
        return false;
    }

    /**
     * Whether the output depends on the display currency.
     *
     * @return bool
     */
    protected function isCacheVaryByCurrency(): bool
    {
        return false;
    }

    /**
     * @inheritDoc
     */
    public function getIdentities()
    {
        $entityId = $this->getCacheEntityId();
        if ($entityId === null) {
            return [];
        }

        return array_values(array_unique([
            $this->getEntityCacheTag() . '_' . $entityId,
            ...$this->getRelatedIdentities(),
        ]));
    }

    /**
     * Cache key parts.
     *
     * @return array<string, string>
     */
    public function getCacheKeyInfo()
    {
        /** @var Store $store */
        $store = $this->_storeManager->getStore();
        $info = [
            'type' => $this->getCacheTypeClass()::TYPE_IDENTIFIER,
            'entity' => (string) $this->getCacheEntityId(),
            'store' => (string) $store->getId(),
            'theme' => (string) $this->_design->getDesignTheme()->getId(),
            'template' => (string) $this->getTemplate(),
        ];
        if ($this->isCacheVaryByCustomerGroup()) {
            $info['customer_group'] = (string) $this->httpContext->getValue(self::CONTEXT_CUSTOMER_GROUP);
        }
        if ($this->isCacheVaryByCurrency()) {
            $info['currency'] = (string) ($this->httpContext->getValue(HttpContext::CONTEXT_CURRENCY)
                ?: $store->getCurrentCurrencyCode());
        }

        return [...$info, ...array_map('strval', $this->getAdditionalCacheKeyInfo())];
    }

    /**
     * @inheritDoc
     */
    protected function getCacheLifetime()
    {
        $cacheType = $this->getCacheTypeClass()::TYPE_IDENTIFIER;
        if ($this->getCacheEntityId() === null || !$this->_cacheState->isEnabled($cacheType)) {
            return null;
        }

        return $this->hasData('cache_lifetime') ? parent::getCacheLifetime() : self::DEFAULT_CACHE_LIFETIME;
    }

    /**
     * Block cache tags plus the module cache type's tag.
     *
     * @return string[]
     */
    protected function getCacheTags()
    {
        return array_values(array_unique([...parent::getCacheTags(), $this->getCacheTypeClass()::CACHE_TAG]));
    }
}
