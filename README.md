# PerfCommerce_Base

The shared foundation for all PerfCommerce Magento 2 / Hyvä modules:

- the **PerfCommerce** admin menu, which other modules attach their pages to
- the `PerfCommerce_Base::perfcommerce` ACL root
- the `perfcommerce` configuration tab
- an **About / Modules** admin page listing the installed PerfCommerce modules and their versions
- *(planned, milestones 2–4)* an email sender service (sync/async through the message queue) and shared
  store-relation and caching helpers

Base ships no storefront code: no templates, no JS, no CSS.

## Requirements
- Magento Open Source / Adobe Commerce 2.4.7 or later
- PHP 8.3 or later

## Installation
Production (VCS or private registry):
```bash
composer require perfcommerce/module-base
bin/magento setup:upgrade
```
Development (path repository, symlinked). The root `composer.json` contains:
```json
{ "type": "path", "url": "packages/perfcommerce/*", "options": { "symlink": true } }
```
and requires `"perfcommerce/module-base": "^1.0@dev"`.

## Admin
| Item | Location | ACL resource |
|---|---|---|
| PerfCommerce menu | Main admin menu | `PerfCommerce_Base::perfcommerce` |
| About / Modules | PerfCommerce → About / Modules | `PerfCommerce_Base::about` |
| Base configuration | Stores → Configuration → PerfCommerce → Base | `PerfCommerce_Base::config` |

## Configuration
| Path | Scope | Default | Meaning |
|---|---|---|---|
| `perfcommerce_base/email/async` | default | `1` | Queue emails and send them from the consumer (used from milestone 3) |

## Extension points (for other PerfCommerce modules)
Depend on Base in both `composer.json` (`"perfcommerce/module-base": "^1.0"`) and `etc/module.xml`
(`<sequence><module name="PerfCommerce_Base"/></sequence>`). Then:

**Menu** (`etc/adminhtml/menu.xml`):
```xml
<add id="PerfCommerce_Slider::sliders" title="Sliders" module="PerfCommerce_Slider" sortOrder="20"
     parent="PerfCommerce_Base::perfcommerce" action="perfcommerce_slider/slider/index"
     resource="PerfCommerce_Slider::sliders"/>
```
Use a sortOrder below 990. Base's own "Configuration" (990) and "About / Modules" (1000) entries stay last.

**ACL** (`etc/acl.xml`): nest resources under the Base root:
```xml
<resource id="Magento_Backend::admin">
    <resource id="PerfCommerce_Base::perfcommerce">
        <resource id="PerfCommerce_Slider::sliders" title="Sliders"/>
    </resource>
</resource>
```
**Configuration** (`etc/adminhtml/system.xml`): put sections in the shared tab with `<tab>perfcommerce</tab>`.
Do not redeclare the tab.

## Tests
From the Magento root (in the container):
```bash
vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist vendor/perfcommerce/module-base/Test/Unit
vendor/bin/phpstan analyse -l 6 -c vendor/perfcommerce/module-base/phpstan.neon.dist vendor/perfcommerce/module-base
# integration
cd dev/tests/integration && ../../../vendor/bin/phpunit -c phpunit.xml.dist ../../../vendor/perfcommerce/module-base/Test/Integration
```

## License
OSL-3.0. See [LICENSE](LICENSE).
