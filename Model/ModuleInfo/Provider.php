<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Model\ModuleInfo;

use Magento\Framework\Module\FullModuleList;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\Module\PackageInfo;

/**
 * Lists the PerfCommerce modules known to this installation.
 */
class Provider
{
    public const MODULE_PREFIX = 'PerfCommerce_';

    /**
     * @param FullModuleList $fullModuleList
     * @param ModuleListInterface $enabledModuleList
     * @param PackageInfo $packageInfo
     * @param ComposerVersionResolver $versionResolver
     */
    public function __construct(
        private readonly FullModuleList $fullModuleList,
        private readonly ModuleListInterface $enabledModuleList,
        private readonly PackageInfo $packageInfo,
        private readonly ComposerVersionResolver $versionResolver
    ) {
    }

    /**
     * PerfCommerce modules (enabled and disabled), sorted by name.
     *
     * @return ModuleInfo[]
     */
    public function getModules(): array
    {
        $names = array_filter(
            $this->fullModuleList->getNames(),
            static fn (string $name): bool => str_starts_with($name, self::MODULE_PREFIX)
        );
        sort($names);

        $modules = [];
        foreach ($names as $name) {
            $packageName = (string) $this->packageInfo->getPackageName($name);
            $version = $this->versionResolver->getVersion($packageName)
                ?? (string) $this->packageInfo->getVersion($name);
            $modules[] = new ModuleInfo($name, $packageName, $version, $this->enabledModuleList->has($name));
        }

        return $modules;
    }
}
