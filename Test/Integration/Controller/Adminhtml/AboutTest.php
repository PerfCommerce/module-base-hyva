<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Test\Integration\Controller\Adminhtml;

use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * PerfCommerce → About / Modules: ACL allow/deny (testAclHasAccess / testAclNoAccess are inherited).
 *
 * @magentoAppArea adminhtml
 */
class AboutTest extends AbstractBackendController
{
    /**
     * @var string
     */
    protected $resource = 'PerfCommerce_Base::about';

    /**
     * @var string
     */
    protected $uri = 'backend/perfcommerce/about/index';

    public function testPageListsBaseModule(): void
    {
        $this->dispatch($this->uri);

        /** @var HttpResponse $response */
        $response = $this->getResponse();
        $body = (string) $response->getBody();
        self::assertStringContainsString('PerfCommerce_Base', $body);
        self::assertStringContainsString('perfcommerce/module-base', $body);
    }
}
