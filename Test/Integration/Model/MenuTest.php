<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Test\Integration\Model;

use Magento\Backend\Model\Menu;
use Magento\Backend\Model\Menu\Config as MenuConfig;
use Magento\Framework\Acl\Builder as AclBuilder;
use Magento\Framework\App\Area;
use Magento\Framework\Authorization;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Magento\User\Model\User;

/**
 * The PerfCommerce menu is visible with its ACL resource and hidden without it.
 *
 * @magentoAppArea adminhtml
 */
class MenuTest extends AbstractBackendController
{
    public function testMenuItemsAllowedForAdmin(): void
    {
        $menu = $this->getMenu();

        self::assertTrue($menu->get('PerfCommerce_Base::perfcommerce')?->isAllowed());
        self::assertTrue($menu->get('PerfCommerce_Base::about')?->isAllowed());
        self::assertTrue($menu->get('PerfCommerce_Base::config_link')?->isAllowed());
    }

    public function testMenuItemsHiddenWithoutAcl(): void
    {
        $acl = $this->_objectManager->get(AclBuilder::class)->getAcl();
        /** @var User $user */
        $user = $this->_auth->getUser();
        $acl->deny($user->getRoles(), 'PerfCommerce_Base::perfcommerce');
        $acl->deny($user->getRoles(), 'PerfCommerce_Base::config');

        $menu = $this->getMenu();

        self::assertFalse($menu->get('PerfCommerce_Base::perfcommerce')?->isAllowed());
        self::assertFalse($menu->get('PerfCommerce_Base::about')?->isAllowed());
        self::assertFalse($menu->get('PerfCommerce_Base::config_link')?->isAllowed());
    }

    private function getMenu(): Menu
    {
        Bootstrap::getInstance()->loadArea(Area::AREA_ADMINHTML);
        $this->_objectManager->removeSharedInstance(Authorization::class);

        return $this->_objectManager->create(MenuConfig::class)->getMenu();
    }
}
