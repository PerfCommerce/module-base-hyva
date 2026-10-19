<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Model;

use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\Model\AbstractModel;

/**
 * Base for PerfCommerce entity models whose HTML is cached by an AbstractCachedBlock (CLAUDE.md §6).
 *
 * Saving or deleting the entity cleans the cache entries tagged with its identities, and nothing else:
 * - application cache (block cache): cleanModelCache() cleans getIdentities(), e.g. "perfcommerce_slider_7".
 *   Core's AbstractModel::cleanModelCache() cleans only the generic $_cacheTag ("perfcommerce_slider"). That equals
 *   the module cache type's tag ("PERFCOMMERCE_SLIDER"; tags are case-insensitive) which AbstractCachedBlock puts on
 *   every entry, so saving one entity would clean every cached entity of that module.
 * - full page cache / Varnish: core's clean_cache_by_tags event, which purges by getIdentities() already.
 *
 * A subclass sets $_cacheTag to the entity tag prefix (the same as its block's getEntityCacheTag()) and can add more
 * identities by overriding getIdentities().
 */
abstract class AbstractCachedModel extends AbstractModel implements IdentityInterface
{
    /**
     * "<cache tag>_<id>"; empty for an entity that hasn't been saved.
     *
     * @return string[]
     */
    public function getIdentities()
    {
        $id = $this->getId();

        return $id && is_string($this->_cacheTag) ? [$this->_cacheTag . '_' . $id] : [];
    }

    /**
     * Clean the application cache by this entity's identities instead of the generic cache tag.
     *
     * @return $this
     */
    public function cleanModelCache()
    {
        $tags = array_values(array_unique(array_filter($this->getIdentities())));
        if ($tags) {
            $this->_cacheManager->clean($tags);
        }

        return $this;
    }
}
