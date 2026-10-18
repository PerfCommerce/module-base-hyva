<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Model\ModuleInfo;

use Composer\InstalledVersions;

/**
 * Reads installed package versions from Composer's runtime metadata.
 *
 * Magento's PackageInfo only knows the "version" key of a module's composer.json, which VCS and path
 * packages do not carry; Composer's installed.php always has the resolved version.
 */
class ComposerVersionResolver
{
    /**
     * Installed pretty version (e.g. "1.2.0" or "1.0.x-dev"), or null when the package is not installed via Composer.
     *
     * @param string $packageName
     * @return string|null
     */
    public function getVersion(string $packageName): ?string
    {
        if ($packageName === '' || !InstalledVersions::isInstalled($packageName)) {
            return null;
        }

        return InstalledVersions::getPrettyVersion($packageName);
    }
}
