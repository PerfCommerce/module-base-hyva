<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Model\ModuleInfo;

/**
 * One installed PerfCommerce module as shown on the About page.
 */
class ModuleInfo
{
    /**
     * @param string $name Magento module name, e.g. PerfCommerce_Base
     * @param string $packageName Composer package name, empty when unknown
     * @param string $version Installed package version, empty when unknown
     * @param bool $enabled
     */
    public function __construct(
        public readonly string $name,
        public readonly string $packageName,
        public readonly string $version,
        public readonly bool $enabled
    ) {
    }
}
