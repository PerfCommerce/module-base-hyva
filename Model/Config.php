<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Typed access to the perfcommerce_base configuration section.
 */
class Config
{
    public const XML_PATH_EMAIL_ASYNC = 'perfcommerce_base/email/async';

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Whether emails are queued and sent by the consumer instead of during the request (global setting).
     *
     * @return bool
     */
    public function isEmailAsync(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_EMAIL_ASYNC);
    }
}
