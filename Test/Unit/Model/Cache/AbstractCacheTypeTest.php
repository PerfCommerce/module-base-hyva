<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Test\Unit\Model\Cache;

use Magento\Framework\App\Cache\Type\FrontendPool;
use Magento\Framework\Cache\FrontendInterface;
use PerfCommerce\Base\Model\Cache\AbstractCacheType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AbstractCacheType::class)]
class AbstractCacheTypeTest extends TestCase
{
    #[Test]
    public function usesTheSubclassIdentifierAndTag(): void
    {
        $pool = $this->createMock(FrontendPool::class);
        $pool->expects(self::once())->method('get')->with('perfcommerce_example')
            ->willReturn($this->createStub(FrontendInterface::class));

        $type = new class ($pool) extends AbstractCacheType {
            public const TYPE_IDENTIFIER = 'perfcommerce_example';
            public const CACHE_TAG = 'PERFCOMMERCE_EXAMPLE';
        };

        self::assertSame('PERFCOMMERCE_EXAMPLE', $type->getTag());
    }

    #[Test]
    public function rejectsSubclassWithoutConstants(): void
    {
        $this->expectException(\LogicException::class);

        new class ($this->createStub(FrontendPool::class)) extends AbstractCacheType {
        };
    }
}
