<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Test\Integration\Controller\Adminhtml;

use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Acl\Builder as AclBuilder;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Magento\User\Model\User;

/**
 * Stores → Configuration → PerfCommerce → Base: ACL allow/deny (inherited tests) and tab rendering.
 *
 * @magentoAppArea adminhtml
 */
class ConfigSectionTest extends AbstractBackendController
{
    /**
     * @var string
     */
    protected $resource = 'PerfCommerce_Base::config';

    /**
     * @var string
     */
    protected $uri = 'backend/admin/system_config/edit/section/perfcommerce_base';

    /**
     * Config\Edit redirects to the config index when the user has Magento_Config::config but not the section.
     *
     * @var int
     */
    protected $expectedNoAccessResponseCode = 302;

    public function testSectionRendersInPerfCommerceTab(): void
    {
        $this->dispatch($this->uri);

        /** @var HttpResponse $response */
        $response = $this->getResponse();
        $body = (string) $response->getBody();
        self::assertStringContainsString('perfcommerce_base_email_async', $body);
        self::assertMatchesRegularExpression('/admin__page-nav-title[^>]*>\s*<strong>PerfCommerce<\/strong>/', $body);
    }

    public function testSectionNotRenderedWithoutAcl(): void
    {
        /** @var User $user */
        $user = $this->_auth->getUser();
        $this->_objectManager->get(AclBuilder::class)->getAcl()->deny($user->getRoles(), $this->resource);

        $this->dispatch($this->uri);

        /** @var HttpResponse $response */
        $response = $this->getResponse();
        self::assertStringNotContainsString('perfcommerce_base_email_async', (string) $response->getBody());
        $location = $response->getHeader('Location');
        self::assertNotFalse($location);
        self::assertStringNotContainsString('section/perfcommerce_base', $location->getFieldValue());
    }
}
