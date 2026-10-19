<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Test\Integration\Model;

use Magento\Framework\App\CacheInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PerfCommerce\Base\Model\AbstractCachedModel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Saving an entity cleans only its own cache entries, not every entry of the module's cache type.
 */
#[CoversClass(AbstractCachedModel::class)]
class AbstractCachedModelTest extends TestCase
{
    private const ENTRIES = [
        'own' => ['pc_test_entry_own', ['perfcommerce_test_7', 'PERFCOMMERCE_TEST']],
        'other' => ['pc_test_entry_other', ['perfcommerce_test_8', 'PERFCOMMERCE_TEST']],
        'type' => ['pc_test_entry_type', ['PERFCOMMERCE_TEST']],
    ];

    /**
     * @var CacheInterface
     */
    private $cache;

    protected function setUp(): void
    {
        $this->cache = Bootstrap::getObjectManager()->get(CacheInterface::class);
        // Like AbstractCachedBlock entries: the entity identity plus the module cache type's tag.
        foreach (self::ENTRIES as [$id, $tags]) {
            $this->cache->save('html', $id, $tags);
        }
    }

    protected function tearDown(): void
    {
        foreach (self::ENTRIES as [$id]) {
            $this->cache->remove($id);
        }
    }

    public function testSavingCleansOnlyTheEntitysOwnEntries(): void
    {
        $this->createModel(7)->afterSave();

        self::assertFalse($this->cache->load('pc_test_entry_own'));
        self::assertSame('html', $this->cache->load('pc_test_entry_other'));
        self::assertSame('html', $this->cache->load('pc_test_entry_type'));
    }

    public function testCoreGenericTagWouldCleanEveryEntryOfTheCacheType(): void
    {
        // What core AbstractModel::cleanModelCache() cleans: the generic $_cacheTag. Cache tags are case-insensitive,
        // so it matches the cache type tag "PERFCOMMERCE_TEST" on every entry.
        $this->cache->clean([TestCachedModel::CACHE_TAG]);

        foreach (self::ENTRIES as [$id]) {
            self::assertFalse($this->cache->load($id), $id);
        }
    }

    public function testUnsavedEntityHasNoIdentitiesAndCleansNothing(): void
    {
        $model = $this->createModel(null);
        $model->cleanModelCache();

        self::assertSame([], $model->getIdentities());
        foreach (self::ENTRIES as [$id]) {
            self::assertSame('html', $this->cache->load($id), $id);
        }
    }

    /**
     * @param int|null $id
     * @return TestCachedModel
     */
    private function createModel(?int $id): TestCachedModel
    {
        /** @var TestCachedModel $model */
        $model = Bootstrap::getObjectManager()->create(TestCachedModel::class);
        if ($id !== null) {
            $model->setId($id);
        }

        return $model;
    }
}
