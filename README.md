# PerfCommerce_Base

The shared foundation for all PerfCommerce Magento 2 / Hyvä modules:

- the **PerfCommerce** admin menu, which other modules attach their pages to
- the `PerfCommerce_Base::perfcommerce` ACL root
- the `perfcommerce` configuration tab
- an **About / Modules** admin page listing the installed PerfCommerce modules and their versions
- an **email sender service** for Magento email templates, sending from the store's configured identities,
  either immediately or through the message queue (default), so storefront requests never wait on the mail server
- shared building blocks for other modules: a **cached block base** that implements the caching contract, a **cache type base**,
  and a **store-relation service** for `<entity>_store` link tables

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
| `perfcommerce_base/email/async` | default | `1` | Queue emails and send them from the `perfcommerce.email.send` consumer |

## Sending email
Inject `PerfCommerce\Base\Api\EmailSenderInterface` plus the generated factories for the message and its addresses:
```php
public function __construct(
    private readonly EmailSenderInterface $emailSender,
    private readonly EmailMessageInterfaceFactory $messageFactory,   // PerfCommerce\Base\Api\Data\…
    private readonly AddressInterfaceFactory $addressFactory,
) {}

$this->emailSender->send($this->messageFactory->create([
    'storeId' => (int) $store->getId(),               // a store view, not 0
    'templateIdentifier' => 'my_module_email_template',  // email_templates.xml id or admin template ID
    'senderIdentity' => SenderIdentity::General,      // general|sales|support|custom1|custom2, never free text
    'to' => [$this->addressFactory->create(['email' => 'jane@example.com', 'name' => 'Jane'])],
    'templateVars' => ['form_title' => 'Contact', 'fields' => [['label' => 'Name', 'value' => 'Jane']]],
    'cc' => [],
    'bcc' => [],                                      // BCC display names are not sent
    'replyTo' => $this->addressFactory->create(['email' => 'reply@example.com']),
]));
```
- **Template variables:** scalars, `null` and nested arrays only (no models or objects), so the message can be queued
  as JSON. Templates read array keys with dot syntax: `{{var form.title}}` for `['form' => ['title' => …]]`.
- **Store context:** the template renders in the frontend area of `storeId`, with that store's theme, locale and
  `{{var store.*}}`. The sender name and address are resolved for that store.
- **Errors:** `send()` never throws. Invalid messages (bad store or address, header-injection characters in a name,
  objects in template vars, sender identity not configured) and delivery failures are logged to
  `var/log/perfcommerce_email.log`, with recipients masked as `j***@example.com`. Shoppers never see them.

### Async mode (default) and the consumer
With **Send Asynchronously = Yes**, `send()` validates the message during the request (invalid messages are logged
right away and never queued) and publishes it to the `perfcommerce.email.send` topic. The
`perfcommerce.email.send` consumer sends it.

- **Queue backend:** none is configured in the module. Magento uses `queue/default_connection`, otherwise AMQP if
  `env.php` has an `amqp` section, otherwise MySQL (`Magento_MysqlMq`). RabbitMQ is optional; to switch, run
  `bin/magento setup:config:set --amqp-host=… --amqp-user=… --amqp-password=…` and then `setup:upgrade`.
- **Running the consumer:** something must run it, or emails stay queued (nothing is lost).
  - Magento cron starts it automatically (`cron_consumers_runner`), and only when messages are waiting
    (`onlySpawnWhenMessageAvailable`). If `env.php` restricts `cron_consumers_runner.consumers`, add `perfcommerce.email.send`.
  - Or by hand / supervisor: `bin/magento queue:consumers:start perfcommerce.email.send --max-messages=10`.
    The consumer exits after 60 idle seconds (`maxIdleTime`).
- **Failures:** a failed send is retried twice inside the consumer, after 2s and 10s (`retryDelays` argument of
  `PerfCommerce\Base\Model\Email\Consumer` in `di.xml`), then logged and dropped. Messages that are invalid when
  they're consumed (e.g. the store was deleted) are logged and dropped without retrying. The queue's own error status is
  not used, because Magento's consumer never retries rejected messages.
- **Queue unavailable:** if publishing fails (not a validation error), the email is sent synchronously and a warning
  is logged, so it isn't lost.

### Test from the CLI
```bash
bin/magento perfcommerce:email:test --to=you@example.com [--mode=sync|async] [--store=1] [--identity=general] \
    [--template=perfcommerce_base_test_email]
```
`--mode` (default `sync`) ignores the configuration setting so both paths can be tested. `sync` sends right away and
prints every validation or delivery error (`EmailSenderInterface` only logs them). `async` validates and queues; then run
the consumer as shown above.

## Caching helpers (for modules that render HTML)
**1. Cache type:** your module's switch in System → Cache Management.
```php
namespace PerfCommerce\Slider\Model\Cache;

class Type extends \PerfCommerce\Base\Model\Cache\AbstractCacheType
{
    public const TYPE_IDENTIFIER = 'perfcommerce_slider';
    public const CACHE_TAG = 'PERFCOMMERCE_SLIDER';
}
```
```xml
<!-- etc/cache.xml -->
<type name="perfcommerce_slider" translate="label,description" instance="PerfCommerce\Slider\Model\Cache\Type">
    <label>PerfCommerce Slider</label>
    <description>Rendered slider HTML</description>
</type>
```
**2. Block:** extend `PerfCommerce\Base\Block\AbstractCachedBlock` (add `BlockInterface` for widgets):
```php
protected function getCacheTypeClass(): string { return \PerfCommerce\Slider\Model\Cache\Type::class; }
protected function getEntityCacheTag(): string { return \PerfCommerce\Slider\Model\Slider::CACHE_TAG; } // 'perfcommerce_slider'
protected function getCacheEntityId(): ?int { return $this->getSlider()?->getId() ? (int) $this->getSlider()->getId() : null; }
// optional:
protected function getRelatedIdentities(): array { return ['cat_p_12', 'cms_b_3']; } // entities shown in the output
protected function getAdditionalCacheKeyInfo(): array { return [$this->getData('css_class')]; } // widget params etc.
protected function isCacheVaryByCustomerGroup(): bool { return $this->showsPrices(); }
protected function isCacheVaryByCurrency(): bool { return $this->showsPrices(); }
```
What you get:
- **Cached only when both cache types are enabled:** your module's type and Magento's "Blocks HTML output". Not cached
  when `getCacheEntityId()` is null.
- **Cache key:** cache type, entity, store, theme and template, plus customer group / currency only if you opt in.
  The block's name in layout is not part of the key, so widgets with random names share cache entries.
- **Identities:** `perfcommerce_slider_<id>` plus the related tags. Full page cache tags every page that renders the
  block, including widgets inside CMS content.
- Entries carry your cache type's tag, so **Refresh** in Cache Management cleans them. Default lifetime is
  1 day; set `cache_lifetime` in layout or block data to change it.

**3. Entity model:** extend `PerfCommerce\Base\Model\AbstractCachedModel` and give it the same cache tag. Saving or
deleting an entity then cleans **only that entity's** block cache entries and pages (and purges Varnish through core's
`clean_cache_by_tags`):
```php
class Slider extends \PerfCommerce\Base\Model\AbstractCachedModel implements SliderInterface
{
    public const CACHE_TAG = 'perfcommerce_slider';
    protected $_cacheTag = self::CACHE_TAG;
    // getIdentities() returns ['perfcommerce_slider_<id>']; override it to add more (e.g. an identifier tag).
}
```
Don't extend core `AbstractModel` directly. Its `cleanModelCache()` cleans the generic `$_cacheTag`, which equals your cache
type's tag (cache tags are case-insensitive), so saving one entity would clean every cached entity of the module.
**4. Core entities rendered in your block (CMS blocks, …):** return their identities from `getRelatedIdentities()`. For CMS
blocks that is all you need. Core only purges the full page cache when a CMS block is saved, so Base's
`Observer\CleanCacheByEntityIdentities` (global `clean_cache_by_tags`) also cleans block cache entries by the block's identities
(`cms_b_<id>`, `cms_b_<identifier>`). To cover another core entity (one implementing `IdentityInterface` that isn't EAV; EAV entities
are cleaned by core already), add its model class in your module's **global** `etc/di.xml` (an area-scoped argument would replace
the list):
```xml
<type name="PerfCommerce\Base\Observer\CleanCacheByEntityIdentities">
    <arguments>
        <argument name="entityClasses" xsi:type="array">
            <item name="cms_page" xsi:type="string">Magento\Cms\Model\Page</item>
        </argument>
    </arguments>
</type>
```

Never render per-customer data in these blocks; use Hyvä private section data on the client.

## Store-view assignment helper
`PerfCommerce\Base\Model\ResourceModel\StoreRelation` handles `<entity>_store` link tables (store ID `0` = all store views).
```xml
<!-- etc/db_schema.xml -->
<table name="perfcommerce_slider_store" resource="default" engine="innodb" comment="Slider to store view">
    <column xsi:type="int" name="slider_id" unsigned="true" nullable="false"/>
    <column xsi:type="smallint" name="store_id" unsigned="true" nullable="false"/>
    <constraint xsi:type="primary" referenceId="PRIMARY"><column name="slider_id"/><column name="store_id"/></constraint>
    <!-- Serves StoreRelation::addStoreFilter(): WHERE store_id IN (<store>, 0) -->
    <index referenceId="PERFCOMMERCE_SLIDER_STORE_STORE_ID" indexType="btree"><column name="store_id"/></index>
    <constraint xsi:type="foreign" referenceId="PERFCOMMERCE_SLIDER_STORE_SLIDER_ID_PERFCOMMERCE_SLIDER_SLIDER_ID"
                table="perfcommerce_slider_store" column="slider_id" referenceTable="perfcommerce_slider"
                referenceColumn="slider_id" onDelete="CASCADE"/>
    <constraint xsi:type="foreign" referenceId="PERFCOMMERCE_SLIDER_STORE_STORE_ID_STORE_STORE_ID"
                table="perfcommerce_slider_store" column="store_id" referenceTable="store"
                referenceColumn="store_id" onDelete="CASCADE"/>
</table>
```
The link column has the same name as the main table's ID field. Call the service from your resource model and collection:
```php
// ResourceModel\Slider
protected function _afterSave(AbstractModel $object)
{
    if ($object->hasData('store_ids')) {
        $this->storeRelation->save($this->getTable('perfcommerce_slider_store'), $this->getIdFieldName(),
            (int) $object->getId(), (array) $object->getData('store_ids'));
    }
    return parent::_afterSave($object);
}
protected function _afterLoad(AbstractModel $object)
{
    $object->setData('store_ids', $this->storeRelation->load($this->getTable('perfcommerce_slider_store'),
        $this->getIdFieldName(), (int) $object->getId()));
    return parent::_afterLoad($object);
}

// ResourceModel\Slider\Collection
public function addStoreFilter(int $storeId): self
{
    $this->storeRelation->addStoreFilter($this->getSelect(), $this->getTable('perfcommerce_slider_store'),
        'slider_id', 'main_table.slider_id', $storeId);
    return $this;
}
protected function _afterLoad()
{
    $this->storeRelation->attachToItems($this->getItems(), $this->getTable('perfcommerce_slider_store'), 'slider_id');
    return parent::_afterLoad();
}
```
- `save()` changes only the rows that differ. "All store views" (`0`) replaces specific views, and an empty
  selection is saved as `0`.
- `attachToItems()` loads the store IDs of every item in one query.
- Admin grids and forms use core components with data key `store_ids`. Grid column:
  `Magento\Store\Ui\Component\Listing\Column\Store` with `<argument name="storeKey" xsi:type="string">store_ids</argument>`.
  Form multiselect options: `Magento\Store\Ui\Component\Listing\Column\Store\Options`.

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
