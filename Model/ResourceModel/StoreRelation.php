<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DataObject;
use Magento\Framework\DB\Select;

/**
 * Store-view assignment for storefront entities, kept in an "<entity>_store" link table:
 * (<id field>, store_id) primary key, index on store_id, foreign keys with ON DELETE CASCADE.
 * store_id 0 means "all store views".
 *
 * Table names are full (prefixed) names, e.g. $resourceModel->getTable('perfcommerce_slider_store'). The link
 * table's entity column has the same name as the main table's ID field.
 */
class StoreRelation
{
    public const ALL_STORE_VIEWS = 0;

    /**
     * @param ResourceConnection $resourceConnection
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection
    ) {
    }

    /**
     * Store IDs assigned to one entity, sorted.
     *
     * @param string $linkTable
     * @param string $idField
     * @param int $entityId
     * @return int[]
     */
    public function load(string $linkTable, string $idField, int $entityId): array
    {
        return $this->loadMany($linkTable, $idField, [$entityId])[$entityId] ?? [];
    }

    /**
     * Store IDs for many entities in one query: [entity ID => store IDs], ordered by entity then store ID.
     *
     * Entities without rows are omitted.
     *
     * @param string $linkTable
     * @param string $idField
     * @param int[] $entityIds
     * @return array<int, int[]>
     */
    public function loadMany(string $linkTable, string $idField, array $entityIds): array
    {
        if (!$entityIds) {
            return [];
        }
        $connection = $this->resourceConnection->getConnection();
        $rows = $connection->fetchAll(
            $connection->select()
                ->from($linkTable, [$idField, 'store_id'])
                ->where($connection->quoteIdentifier($idField) . ' IN (?)', array_map('intval', $entityIds))
                ->order([$idField . ' ASC', 'store_id ASC'])
        );

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row[$idField]][] = (int) $row['store_id'];
        }

        return $result;
    }

    /**
     * Replace an entity's store assignment, changing only the rows that differ.
     *
     * Call it from the resource model's _afterSave() so it runs inside the save transaction.
     *
     * @param string $linkTable
     * @param string $idField
     * @param int $entityId
     * @param array<int|string> $storeIds Raw values, e.g. from an admin multiselect; see normalize()
     * @return void
     */
    public function save(string $linkTable, string $idField, int $entityId, array $storeIds): void
    {
        $connection = $this->resourceConnection->getConnection();
        $wanted = $this->normalize($storeIds);
        $current = $this->load($linkTable, $idField, $entityId);

        $toDelete = array_values(array_diff($current, $wanted));
        if ($toDelete) {
            $connection->delete($linkTable, [
                $connection->quoteIdentifier($idField) . ' = ?' => $entityId,
                'store_id IN (?)' => $toDelete,
            ]);
        }
        $toInsert = array_values(array_diff($wanted, $current));
        if ($toInsert) {
            $connection->insertMultiple($linkTable, array_map(
                static fn (int $storeId): array => [$idField => $entityId, 'store_id' => $storeId],
                $toInsert
            ));
        }
    }

    /**
     * Unique, sorted integer store IDs. "All store views" (0) replaces any specific views; an empty list means
     * "all store views" too, so an entity is never saved invisible by accident.
     *
     * @param array<int|string> $storeIds
     * @return int[]
     */
    public function normalize(array $storeIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $storeIds)));
        if (!$ids || in_array(self::ALL_STORE_VIEWS, $ids, true)) {
            return [self::ALL_STORE_VIEWS];
        }
        sort($ids);

        return $ids;
    }

    /**
     * Restrict a select to entities visible in the given store view(s), including "all store views" by default.
     *
     * Adds "<entity column> IN (SELECT <id field> FROM <link table> WHERE store_id IN (…))", served by the link
     * table's store_id index.
     *
     * @param Select $select
     * @param string $linkTable
     * @param string $idField
     * @param string $entityColumn Qualified column in the select, e.g. "main_table.slider_id"
     * @param int|int[] $storeIds
     * @param bool $includeAllStoreViews
     * @return void
     */
    public function addStoreFilter(
        Select $select,
        string $linkTable,
        string $idField,
        string $entityColumn,
        int|array $storeIds,
        bool $includeAllStoreViews = true
    ): void {
        $storeIds = array_map('intval', (array) $storeIds);
        if ($includeAllStoreViews) {
            $storeIds[] = self::ALL_STORE_VIEWS;
        }
        $connection = $this->resourceConnection->getConnection();
        $subSelect = $connection->select()
            ->from($linkTable, [$idField])
            ->where('store_id IN (?)', array_values(array_unique($storeIds)));

        // No parentheses around "?": quoting a Select already wraps it in them.
        $select->where($connection->quoteIdentifier($entityColumn) . ' IN ?', $subSelect);
    }

    /**
     * Set each item's store IDs (one query for all items), e.g. from a collection's _afterLoad().
     *
     * @param iterable<DataObject> $items
     * @param string $linkTable
     * @param string $idField
     * @param string $dataKey Item data key that receives the store IDs (the grid's storeKey)
     * @return void
     */
    public function attachToItems(
        iterable $items,
        string $linkTable,
        string $idField,
        string $dataKey = 'store_ids'
    ): void {
        $byId = [];
        foreach ($items as $item) {
            $byId[(int) $item->getData($idField)] = $item;
        }
        $storeIds = $this->loadMany($linkTable, $idField, array_keys($byId));
        foreach ($byId as $entityId => $item) {
            $item->setData($dataKey, $storeIds[$entityId] ?? []);
        }
    }
}
