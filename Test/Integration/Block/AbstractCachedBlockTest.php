<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Test\Integration\Block;

use Magento\Framework\App\Cache\StateInterface as CacheState;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Http\Context as HttpContext;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\ObjectManager;
use PerfCommerce\Base\Block\AbstractCachedBlock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The CLAUDE.md §6 caching contract: block cache on/off via the module cache type, invalidation by entity tag and
 * by refreshing the cache type, identities and cache key variation.
 */
#[CoversClass(AbstractCachedBlock::class)]
#[AppArea('frontend')]
class AbstractCachedBlockTest extends TestCase
{
    /**
     * @var ObjectManager
     */
    private $objectManager;

    /**
     * @var array<string, bool>
     */
    private $initialCacheState = [];

    protected function setUp(): void
    {
        /** @var ObjectManager $objectManager */
        $objectManager = Bootstrap::getObjectManager();
        $this->objectManager = $objectManager;
        $cacheState = $this->objectManager->get(CacheState::class);
        foreach (['block_html', TestCacheType::TYPE_IDENTIFIER] as $type) {
            $this->initialCacheState[$type] = $cacheState->isEnabled($type);
            $cacheState->setEnabled($type, true);
        }
        $this->objectManager->get(CacheInterface::class)->clean(['perfcommerce_test_7']);
        TestCachedBlock::$renderCount = 0;
    }

    protected function tearDown(): void
    {
        $cacheState = $this->objectManager->get(CacheState::class);
        foreach ($this->initialCacheState as $type => $enabled) {
            $cacheState->setEnabled($type, $enabled);
        }
        $this->objectManager->get(CacheInterface::class)->clean(['perfcommerce_test_7']);
        $this->objectManager->get(HttpContext::class)->unsValue('customer_group');
        $this->objectManager->get(HttpContext::class)->unsValue(HttpContext::CONTEXT_CURRENCY);
    }

    public function testSecondRenderIsServedFromCache(): void
    {
        self::assertSame('render #1', $this->createBlock()->toHtml());
        self::assertSame('render #1', $this->createBlock()->toHtml());
        self::assertSame(1, TestCachedBlock::$renderCount);
    }

    public function testCleaningEntityTagInvalidates(): void
    {
        $this->createBlock()->toHtml();

        // What saving the entity model (cache tag "perfcommerce_test", ID 7) does.
        $this->objectManager->get(CacheInterface::class)->clean(['perfcommerce_test_7']);

        self::assertSame('render #2', $this->createBlock()->toHtml());
    }

    public function testRefreshingModuleCacheTypeInvalidates(): void
    {
        $this->createBlock()->toHtml();

        // System → Cache Management → Refresh on the module's cache type.
        $this->objectManager->get(TypeListInterface::class)->cleanType(TestCacheType::TYPE_IDENTIFIER);

        self::assertSame('render #2', $this->createBlock()->toHtml());
    }

    public function testDisabledModuleCacheTypeMeansNoBlockCache(): void
    {
        $this->objectManager->get(CacheState::class)->setEnabled(TestCacheType::TYPE_IDENTIFIER, false);

        $this->createBlock()->toHtml();

        self::assertSame('render #2', $this->createBlock()->toHtml());
    }

    public function testBlockWithoutEntityIsNotCachedAndHasNoIdentities(): void
    {
        $block = $this->createBlock(['test_entity_id' => null]);
        $block->unsetData('test_entity_id');

        $block->toHtml();
        $block->toHtml();

        self::assertSame(2, TestCachedBlock::$renderCount);
        self::assertSame([], $block->getIdentities());
    }

    public function testIdentitiesIncludeEntityAndRelatedTags(): void
    {
        $block = $this->createBlock(['test_related' => ['cat_p_12', 'cms_b_3', 'cat_p_12']]);

        self::assertSame(['perfcommerce_test_7', 'cat_p_12', 'cms_b_3'], $block->getIdentities());
    }

    public function testCacheKeyVariesByCustomerGroupOnlyWhenOptedIn(): void
    {
        $httpContext = $this->objectManager->get(HttpContext::class);

        $httpContext->setValue('customer_group', 1, 0);
        $plainGroup1 = $this->createBlock()->getCacheKey();
        $varyingGroup1 = $this->createBlock(['test_vary_by_group' => true])->getCacheKey();
        $httpContext->setValue('customer_group', 2, 0);

        self::assertSame($plainGroup1, $this->createBlock()->getCacheKey());
        self::assertNotSame($varyingGroup1, $this->createBlock(['test_vary_by_group' => true])->getCacheKey());
    }

    public function testCacheKeyVariesByCurrencyOnlyWhenOptedIn(): void
    {
        $httpContext = $this->objectManager->get(HttpContext::class);

        $default = $this->createBlock(['test_vary_by_currency' => true])->getCacheKeyInfo();
        $httpContext->setValue(HttpContext::CONTEXT_CURRENCY, 'EUR', 'USD');
        $euro = $this->createBlock(['test_vary_by_currency' => true])->getCacheKeyInfo();

        self::assertNotSame('', $default['currency'], 'Falls back to the store\'s current currency.');
        self::assertSame('EUR', $euro['currency']);
        self::assertArrayNotHasKey('currency', $this->createBlock()->getCacheKeyInfo());
    }

    public function testCacheKeyContainsEntityStoreThemeAndTemplate(): void
    {
        $info = $this->createBlock(['template' => 'PerfCommerce_Base::example.phtml'])->getCacheKeyInfo();

        self::assertSame('collections', $info['type']);
        self::assertSame('7', $info['entity']);
        self::assertSame('1', $info['store']);
        self::assertNotSame('', $info['theme']);
        self::assertSame('PerfCommerce_Base::example.phtml', $info['template']);
        self::assertArrayNotHasKey('customer_group', $info);
        self::assertArrayNotHasKey('currency', $info);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function createBlock(array $data = []): AbstractCachedBlock
    {
        /** @var TestCachedBlock $block */
        $block = $this->objectManager->get(LayoutInterface::class)
            ->createBlock(TestCachedBlock::class, '', ['data' => $data + ['test_entity_id' => 7]]);

        return $block;
    }
}
