<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Test\Unit\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use PerfCommerce\Base\Model\ResourceModel\StoreRelation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(StoreRelation::class)]
class StoreRelationTest extends TestCase
{
    /**
     * @param array<int|string> $input
     * @param int[] $expected
     */
    #[Test]
    #[DataProvider('storeIdLists')]
    public function normalizesStoreIds(array $input, array $expected): void
    {
        $storeRelation = new StoreRelation($this->createStub(ResourceConnection::class));

        self::assertSame($expected, $storeRelation->normalize($input));
    }

    /**
     * @return array<string, array{array<int|string>, int[]}>
     */
    public static function storeIdLists(): array
    {
        return [
            'specific views, sorted and unique' => [['3', 1, '3', '2'], [1, 2, 3]],
            'all store views wins' => [['1', '0', '2'], [0]],
            'empty means all store views' => [[], [0]],
            'multiselect strings' => [['2'], [2]],
        ];
    }
}
