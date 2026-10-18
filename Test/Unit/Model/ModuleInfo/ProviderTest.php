<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Test\Unit\Model\ModuleInfo;

use Magento\Framework\Module\FullModuleList;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\Module\PackageInfo;
use PerfCommerce\Base\Model\ModuleInfo\ComposerVersionResolver;
use PerfCommerce\Base\Model\ModuleInfo\ModuleInfo;
use PerfCommerce\Base\Model\ModuleInfo\Provider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Provider::class)]
#[CoversClass(ModuleInfo::class)]
class ProviderTest extends TestCase
{
    #[Test]
    public function listsOnlyPerfCommerceModulesSortedWithVersionAndStatus(): void
    {
        $fullModuleList = $this->createStub(FullModuleList::class);
        $fullModuleList->method('getNames')
            ->willReturn(['PerfCommerce_Slider', 'Magento_Catalog', 'PerfCommerce_Base', 'Hyva_Theme']);

        $enabledModuleList = $this->createStub(ModuleListInterface::class);
        $enabledModuleList->method('has')->willReturnMap([
            ['PerfCommerce_Base', true],
            ['PerfCommerce_Slider', false],
        ]);

        $packageInfo = $this->createStub(PackageInfo::class);
        $packageInfo->method('getPackageName')->willReturnMap([
            ['PerfCommerce_Base', 'perfcommerce/module-base'],
            ['PerfCommerce_Slider', 'perfcommerce/module-slider'],
        ]);
        $packageInfo->method('getVersion')->willReturnMap([
            ['PerfCommerce_Slider', '0.9.0'],
        ]);

        $versionResolver = $this->createStub(ComposerVersionResolver::class);
        $versionResolver->method('getVersion')->willReturnMap([
            ['perfcommerce/module-base', '1.0.x-dev'],
            ['perfcommerce/module-slider', null],
        ]);

        $modules = (new Provider($fullModuleList, $enabledModuleList, $packageInfo, $versionResolver))
            ->getModules();

        self::assertEquals(
            [
                new ModuleInfo('PerfCommerce_Base', 'perfcommerce/module-base', '1.0.x-dev', true),
                // Falls back to PackageInfo's composer.json version when Composer has no record.
                new ModuleInfo('PerfCommerce_Slider', 'perfcommerce/module-slider', '0.9.0', false),
            ],
            $modules
        );
    }

    #[Test]
    public function returnsEmptyListWhenNoPerfCommerceModules(): void
    {
        $fullModuleList = $this->createStub(FullModuleList::class);
        $fullModuleList->method('getNames')->willReturn(['Magento_Catalog']);

        $provider = new Provider(
            $fullModuleList,
            $this->createStub(ModuleListInterface::class),
            $this->createStub(PackageInfo::class),
            $this->createStub(ComposerVersionResolver::class)
        );

        self::assertSame([], $provider->getModules());
    }
}
