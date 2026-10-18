<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use PerfCommerce\Base\Model\ModuleInfo\ModuleInfo;
use PerfCommerce\Base\Model\ModuleInfo\Provider;

/**
 * About / Modules page content.
 */
class About extends Template
{
    /**
     * @var string
     */
    protected $_template = 'PerfCommerce_Base::about.phtml';

    /**
     * @param Context $context
     * @param Provider $moduleInfoProvider
     * @param mixed[] $data
     */
    public function __construct(
        Context $context,
        private readonly Provider $moduleInfoProvider,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Installed PerfCommerce modules.
     *
     * @return ModuleInfo[]
     */
    public function getModules(): array
    {
        return $this->moduleInfoProvider->getModules();
    }
}
