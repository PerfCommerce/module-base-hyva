<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Observer;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

/**
 * clean_cache_by_tags: for the configured core entities, also clean the application cache (block cache) by the saved
 * or deleted entity's identities.
 *
 * Core only cleans the full page cache by identities for these entities. Their models' own cleanModelCache() cleans a
 * generic tag (e.g. "cms_b"), and Magento\Framework\App\Cache\FlushCacheByTags only runs for EAV entities. A cached
 * PerfCommerce block that renders such an entity (e.g. a CMS block in a modal body) and returns its identities from
 * getRelatedIdentities() would otherwise keep the old content after a save.
 *
 * Entity classes come from the "entityClasses" argument in di.xml (Magento\Cms\Model\Block by default). Modules add
 * items in their global etc/di.xml.
 */
class CleanCacheByEntityIdentities implements ObserverInterface
{
    /**
     * @param CacheInterface $cache
     * @param array<string,class-string> $entityClasses
     */
    public function __construct(
        private readonly CacheInterface $cache,
        private readonly array $entityClasses = []
    ) {
    }

    /**
     * Clean by the entity's identities when it is one of the configured classes.
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer)
    {
        $object = $observer->getEvent()->getData('object');
        if (!$object instanceof IdentityInterface || !$this->isConfigured($object)) {
            return;
        }
        $tags = array_values(array_unique(array_filter((array) $object->getIdentities())));
        if ($tags) {
            $this->cache->clean($tags);
        }
    }

    /**
     * Whether the object is an instance of one of the configured entity classes.
     *
     * @param object $object
     * @return bool
     */
    private function isConfigured(object $object): bool
    {
        foreach ($this->entityClasses as $class) {
            if ($object instanceof $class) {
                return true;
            }
        }

        return false;
    }
}
