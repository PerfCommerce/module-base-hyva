<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Test\Integration\Model\ResourceModel;

use Magento\Cms\Api\Data\BlockInterface;
use Magento\Cms\Test\Fixture\Block as BlockFixture;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DataObject;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Test\Fixture\Store as StoreFixture;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorage;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PerfCommerce\Base\Model\ResourceModel\StoreRelation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * StoreRelation against a real link table: cms_block / cms_block_store (block_id, store_id) has the same shape
 * as PerfCommerce "<entity>_store" tables.
 */
#[CoversClass(StoreRelation::class)]
#[DbIsolation(true)]
#[DataFixture(StoreFixture::class, as: 'store2')]
#[DataFixture(BlockFixture::class, as: 'blockA')]
#[DataFixture(BlockFixture::class, as: 'blockB')]
#[DataFixture(BlockFixture::class, as: 'blockC')]
class StoreRelationTest extends TestCase
{
    private const ID_FIELD = 'block_id';

    /**
     * @var StoreRelation
     */
    private $storeRelation;

    /**
     * @var ResourceConnection
     */
    private $resource;

    /**
     * @var DataFixtureStorage
     */
    private $fixtures;

    /**
     * @var string
     */
    private $linkTable;

    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->storeRelation = $objectManager->get(StoreRelation::class);
        $this->resource = $objectManager->get(ResourceConnection::class);
        $this->fixtures = DataFixtureStorageManager::getStorage();
        $this->linkTable = $this->resource->getTableName('cms_block_store');
    }

    public function testSaveReplacesOnlyChangedRowsAndNormalizes(): void
    {
        $blockId = $this->blockId('blockA');
        $store2 = $this->storeId('store2');

        $this->storeRelation->save($this->linkTable, self::ID_FIELD, $blockId, ['1', (string) $store2]);
        self::assertSame([1, $store2], $this->storeRelation->load($this->linkTable, self::ID_FIELD, $blockId));

        $this->storeRelation->save($this->linkTable, self::ID_FIELD, $blockId, [(string) $store2]);
        self::assertSame([$store2], $this->storeRelation->load($this->linkTable, self::ID_FIELD, $blockId));

        $this->storeRelation->save($this->linkTable, self::ID_FIELD, $blockId, ['0', '1']);
        self::assertSame([0], $this->storeRelation->load($this->linkTable, self::ID_FIELD, $blockId));

        $this->storeRelation->save($this->linkTable, self::ID_FIELD, $blockId, []);
        self::assertSame([0], $this->storeRelation->load($this->linkTable, self::ID_FIELD, $blockId));
    }

    public function testLoadManyAndAttachToItemsUseOneLookup(): void
    {
        $a = $this->blockId('blockA');
        $b = $this->blockId('blockB');
        $this->storeRelation->save($this->linkTable, self::ID_FIELD, $a, [1]);
        $this->storeRelation->save($this->linkTable, self::ID_FIELD, $b, [0]);

        self::assertSame(
            [$a => [1], $b => [0]],
            $this->storeRelation->loadMany($this->linkTable, self::ID_FIELD, [$a, $b])
        );

        $items = [new DataObject([self::ID_FIELD => $a]), new DataObject([self::ID_FIELD => $b])];
        $this->storeRelation->attachToItems($items, $this->linkTable, self::ID_FIELD);
        self::assertSame([1], $items[0]->getData('store_ids'));
        self::assertSame([0], $items[1]->getData('store_ids'));
    }

    public function testStoreFilterIncludesAllStoreViewsUnlessDisabled(): void
    {
        $a = $this->blockId('blockA');
        $b = $this->blockId('blockB');
        $c = $this->blockId('blockC');
        $this->storeRelation->save($this->linkTable, self::ID_FIELD, $a, [1]);
        $this->storeRelation->save($this->linkTable, self::ID_FIELD, $b, [0]);
        $this->storeRelation->save($this->linkTable, self::ID_FIELD, $c, [$this->storeId('store2')]);

        self::assertSame([$a, $b], $this->filteredIds([$a, $b, $c], 1, true));
        self::assertSame([$a], $this->filteredIds([$a, $b, $c], 1, false));
        self::assertSame([$b, $c], $this->filteredIds([$a, $b, $c], [$this->storeId('store2')], true));
    }

    /**
     * @param int[] $candidateIds
     * @param int|int[] $storeIds
     * @return int[]
     */
    private function filteredIds(array $candidateIds, int|array $storeIds, bool $includeAll): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from(['main_table' => $this->resource->getTableName('cms_block')], [self::ID_FIELD])
            ->where('main_table.block_id IN (?)', $candidateIds)
            ->order('main_table.block_id ASC');
        $this->storeRelation->addStoreFilter(
            $select,
            $this->linkTable,
            self::ID_FIELD,
            'main_table.block_id',
            $storeIds,
            $includeAll
        );

        return array_map('intval', $connection->fetchCol($select));
    }

    private function blockId(string $fixture): int
    {
        /** @var BlockInterface $block */
        $block = $this->fixtures->get($fixture);
        return (int) $block->getId();
    }

    private function storeId(string $fixture): int
    {
        /** @var StoreInterface $store */
        $store = $this->fixtures->get($fixture);
        return (int) $store->getId();
    }
}
