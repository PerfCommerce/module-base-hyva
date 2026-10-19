<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Test\Integration\Observer;

use Magento\Cms\Api\BlockRepositoryInterface;
use Magento\Cms\Api\Data\BlockInterface;
use Magento\Cms\Model\Page;
use Magento\Cms\Test\Fixture\Block as BlockFixture;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PerfCommerce\Base\Observer\CleanCacheByEntityIdentities;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Saving or deleting a CMS block cleans block cache entries tagged with its identities (core only purges the FPC).
 */
#[CoversClass(CleanCacheByEntityIdentities::class)]
#[DbIsolation(true)]
#[DataFixture(BlockFixture::class, ['identifier' => 'pc_base_observer_block'], 'cmsBlock')]
class CleanCacheByEntityIdentitiesTest extends TestCase
{
    /**
     * @var CacheInterface
     */
    private $cache;

    /**
     * @var string[]
     */
    private $ids = [];

    protected function setUp(): void
    {
        $this->cache = Bootstrap::getObjectManager()->get(CacheInterface::class);
    }

    protected function tearDown(): void
    {
        foreach ($this->ids as $id) {
            $this->cache->remove($id);
        }
    }

    public function testSavingACmsBlockCleansEntriesTaggedWithItsIdentities(): void
    {
        $block = $this->cmsBlock();
        $byId = $this->cacheEntry(['cms_b_' . $block->getId(), 'BLOCK_HTML']);
        $byIdentifier = $this->cacheEntry(['cms_b_pc_base_observer_block', 'BLOCK_HTML']);
        $otherBlock = $this->cacheEntry(['cms_b_999999', 'BLOCK_HTML']);

        $block->setContent('<p>changed</p>');
        Bootstrap::getObjectManager()->get(BlockRepositoryInterface::class)->save($block);

        self::assertFalse($this->cache->load($byId));
        self::assertFalse($this->cache->load($byIdentifier));
        self::assertSame('html', $this->cache->load($otherBlock), 'Only the saved block\'s entries are cleaned.');
    }

    public function testDeletingACmsBlockCleansItsEntries(): void
    {
        $block = $this->cmsBlock();
        $entry = $this->cacheEntry(['cms_b_' . $block->getId()]);

        Bootstrap::getObjectManager()->get(BlockRepositoryInterface::class)->delete($block);

        self::assertFalse($this->cache->load($entry));
    }

    public function testEntitiesThatAreNotConfiguredAreLeftAlone(): void
    {
        /** @var Page $page */
        $page = Bootstrap::getObjectManager()->create(Page::class);
        $page->setId(424242);
        $entry = $this->cacheEntry($page->getIdentities());

        Bootstrap::getObjectManager()->get(EventManager::class)->dispatch('clean_cache_by_tags', ['object' => $page]);

        self::assertSame('html', $this->cache->load($entry));
    }

    /**
     * The fixture CMS block, loaded through the repository.
     *
     * @return BlockInterface
     */
    private function cmsBlock(): BlockInterface
    {
        /** @var BlockInterface $fixture */
        $fixture = DataFixtureStorageManager::getStorage()->get('cmsBlock');

        return Bootstrap::getObjectManager()->get(BlockRepositoryInterface::class)->getById((string) $fixture->getId());
    }

    /**
     * Save a cache entry with the given tags under a unique ID (tag indexes outlive remove()).
     *
     * @param string[] $tags
     * @return string
     */
    private function cacheEntry(array $tags): string
    {
        $id = uniqid('pc_base_observer_');
        $this->cache->save('html', $id, $tags);
        $this->ids[] = $id;
        self::assertSame('html', $this->cache->load($id));

        return $id;
    }
}
