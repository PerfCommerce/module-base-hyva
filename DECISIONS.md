# Decisions: PerfCommerce_Base

Assumptions and answered questions for this module. Newest milestone at the bottom.

## Planning (2026-10-18)
The plan was approved without individual answers to the open questions, so each one below uses the default the plan proposed.

Environment checked: Magento Open Source 2.4.9 (framework 103.0.9), PHP 8.3.35, Hyvä 1.5.x, PHPUnit 12.5.

| # | Topic | Decision |
|---|---|---|
| D1 | Root composer | The `path` repository for `packages/perfcommerce/*` already existed. Added only `"perfcommerce/module-base": "^1.0@dev"` to root `require` (`@dev` because `minimum-stability` is `stable`). Ran `composer require` in the container (no Composer on the host). `composer.lock` updated. |
| D2 | Package name | `perfcommerce/module-base` per CLAUDE.md, although the git remote is `module-base-hyva`. The old README heading was replaced. |
| D3 | Branch alias | `extra.branch-alias: dev-main → 1.0.x-dev`, so dependants can require `^1.0` before the first tag. |
| D4 | PHPStan | `bitexpert/phpstan-magento` is **not** added yet: M1 uses no generated classes. Integration tests extend classes in `dev/tests/integration/framework`, which the root does not autoload, so the module ships `phpstan.neon.dist` with `scanDirectories` for that folder. PHPStan is run with `-c vendor/perfcommerce/module-base/phpstan.neon.dist`. |
| D5 | Template vars (M2) | Scalars and arrays only, in both sync and async mode, so the queue payload is plain JSON. Callers pass IDs or plain data, never models. |
| D6 | Async failures (M3) | **Changed at M3:** retries happen inside the consumer, with backoff, not by re-publishing. See the Milestone 3 section. |
| D7 | Shared helpers (M4) | Final at M4: (a) store relation as a **service** (`Model\ResourceModel\StoreRelation`), not a trait. (b) cache contract as `Block\AbstractCachedBlock` + `Model\Cache\AbstractCacheType`, with no separate key-builder class. (c) no admin store helper. See the Milestone 4 section. |
| D8 | Config section in M1 | A tab only renders when it has a visible section. M1 therefore adds `perfcommerce_base/email/async` (Yes/No, default scope only, default Yes). `Model\Config::isEmailAsync()` has no store argument because the field is global. |
| D9 | About page | Plain admin Template block with a static table, not a UI grid. Lists `PerfCommerce_*` modules from `FullModuleList` (so disabled ones show too). The version comes from `Composer\InstalledVersions`, with a fallback to `PackageInfo` (which only reads a composer.json `version` key that VCS/path packages lack). |
| D10 | Menu icon | The top-level `li.item-perfcommerce` uses the brand kit's `svg/mark/perfcommerce-mark-ember-on-dark.svg` (the kit recommends the on-dark variant for dark backgrounds, and the admin menu is dark), shipped as `view/adminhtml/web/images/perfcommerce-mark-ember-on-dark.svg` and set as the `a:before` background in `_module.less`. The label is reduced to `.9rem` with no letter-spacing for this item only: at the default 1rem / .025em, "PERFCOMMERCE" is about 84px in Open Sans, wider than the 78px column, so the final E wrapped. At .9rem it is about 73px. The selector is `.admin__menu .item-perfcommerce.level-0 > a`: core's default glyph rule `.admin__menu .level-0 > a:before` has the same specificity and is compiled after module `_module.less` files, so without the extra class it drew the hexagon over the mark. (History, 2026-10-18: admin font "tool" glyph → 64px PNG of the standard Ember mark → on-dark SVG.) |
| D11 | Queue connection (M3) | `connection` is left out of the queue XML, so `DefaultValueProvider` picks `queue/default_connection`, then stomp, then amqp from env.php, otherwise `db`. It runs on MySQL now (no amqp in env.php) and switches by deployment config only. |
| D12 | Consumer runtime (M3) | `cron_consumers_runner` is not set, so cron would start consumers. **This environment has no cron, by the owner's choice (2026-10-18), so cron must not be added.** Verification uses `queue:consumers:start perfcommerce.email.send --max-messages=10`. The README documents cron, supervisor and the allow-list case. |
| D13 | Mail transport (M2) | Checked at M2: Magento's own SMTP transport is configured (`system/smtp/transport=smtp`, host `mailcatcher`, port 1025). No sendmail binary is involved. Sent mail can be read at http://localhost:1080. |
| D14 | Menu order | Base's own children use sortOrder 990 (Configuration) and 1000 (About), so module pages (below 990) appear above them. |

## Milestone 1: skeleton, menu, ACL, config tab
- Admin router frontName `perfcommerce`. The About URL is `perfcommerce/about/index`.
- ACL "hidden without it" is proven by integration tests. `AboutTest` and `ConfigSectionTest` inherit `testAclHasAccess` / `testAclNoAccess` from `AbstractBackendController`, and `MenuTest` checks `isAllowed()` on the menu items with the resources denied.
- The Tailwind/Hyvä DoD step was run but does nothing for Base, which has no storefront code. Base is not registered with the Hyvä Tailwind build.
- Denying a config section returns a **302**, not a 403. `AbstractConfig::_isAllowed()` passes as long as the user has
  `Magento_Config::config`, and `Edit` then redirects away from a section that isn't allowed. `ConfigSectionTest` sets
  `$expectedNoAccessResponseCode = 302` and also asserts that the section's field is not rendered and the redirect does not point to it.
- `MenuTest` extends `AbstractBackendController` to get a logged-in admin. Its two inherited URI-based ACL tests
  are skipped by design because the class has no `$uri`.
- **DoD environment note:** the sandbox install for integration tests fails (compiled factory: "Cannot instantiate interface
  …TwoFactorAuth…") while `generated/metadata` from `setup:di:compile` exists. Since the app is in developer mode,
  `generated/metadata` is deleted after the compile check and before integration tests. Also delete
  `generated/code/PerfCommerce` after changing a constructor or return type, or stale interceptors cause a fatal error.
- The unit-test run prints an Allure "config file doesn't exist" runner warning. It comes from the relative path in
  `dev/tests/unit/phpunit.xml.dist` when run from the Magento root and is unrelated to this module.

## Milestone 2: email sender (sync)
- **Store emulation is done the way core does it, with no outer emulation.** `SyncSender` passes
  `['area' => 'frontend', 'store' => $storeId]` as template options. `Magento\Email\Model\Template` then runs
  `applyDesignConfig()` → `Emulation::startEnvironmentEmulation(..., force: true)` around both body and subject rendering
  (theme, locale, current store, `{{var store.*}}`). `Emulation` does **not** nest
  (`initialEnvironmentInfo !== null → return`). If we started our own emulation around the send, the template's start would be
  skipped and its `stopEnvironmentEmulation()` would end ours partway through. The sender name and address are resolved
  per store via `setFromByScope($identity, $storeId)`. Inline translation is suspended and resumed around the send, as in
  `Magento\Contact\Model\Mail`.
- **Fresh `TransportBuilder` per send** (via `TransportBuilderFactory`). The builder only resets itself inside
  `getTransport()`. With the shared instance, a failure in `setFromByScope()` would leave the recipients behind for the
  next email sent by the same long-running consumer. For M3 integration tests, the test framework's shared
  `TransportBuilderMock` has to be returned by a stubbed factory.
- **Split API:** `Sender` (the `EmailSenderInterface` preference) never throws and logs instead. `SyncSender` throws
  `InvalidMessageException` (every validation problem at once) or the mail/template exception. The CLI command and the
  M3 consumer use `SyncSender` directly so they can report errors and retry.
- **Validation:** store must be an existing store view (`0` is rejected). The sender identity must resolve to a valid
  address, and this is only checked once the store is valid, because store-scoped config throws for unknown stores.
  At least one `to`. Every to/cc/bcc/reply-to address must pass Magento's `EmailAddress` validator. No control characters
  in display names (header injection). Template vars may contain only scalars, null and arrays. Template existence is
  **not** pre-checked: a numeric admin template ID or a missing identifier fails at send time and is logged.
- **Log channel:** Monolog virtual type `PerfCommerceEmailLogger` → `var/log/perfcommerce_email.log`. Log context has store,
  template, sender identity and masked `to` addresses (`j***@example.com`). Full addresses are not logged (GDPR); cc/bcc
  are omitted.
- (Superseded in M3) Until M3, `Sender` always sent synchronously.
- **DTOs** are immutable constructor-only value objects created through the generated `EmailMessageInterfaceFactory` /
  `AddressInterfaceFactory` (named constructor arguments). `SenderIdentity` is a backed enum in `Api/Data`.
- **Test template:** `perfcommerce_base_test_email` (frontend area, standard header/footer). Used by the CLI command and
  available to other modules for smoke tests.
- **Verified by hand against mailcatcher:** subject `PerfCommerce test email from Main Website Store`, From
  `Owner <owner@example.com>` (general) and `support@example.com` (support), header and footer rendered. The CLI reports
  every validation error for a bad store and address. `EmailSenderInterface` with a CR/LF in a name and an object in the
  vars returned normally and wrote one log line listing both problems.
- PHPCS note: native intersection-typed properties (`A&MockObject $x`) aren't recognised as documented by the Magento
  sniff, so mock properties in tests are untyped, with `@var A&MockObject` docblocks (core convention).

## Milestone 3: async queue mode
- **Queue config** (`communication.xml`, `queue_publisher.xml`, `queue_topology.xml`, `queue_consumer.xml`): topic and queue
  `perfcommerce.email.send`, exchange `magento`, `request="string"` (a JSON payload). No `connection` attribute
  anywhere (D11). Locally it runs on MySQL: `Magento_MysqlMq` created queue row `perfcommerce.email.send` at `setup:upgrade`.
- **Payload:** a versioned JSON envelope (`MessageSerializer::VERSION = 1`) with store, template, vars, sender identity
  and `[email, name]` pairs. `unserialize()` checks every field's type and the sender enum, and throws
  `\InvalidArgumentException` for anything else. If the format changes, bump the version so old queued messages are
  rejected cleanly instead of being misread.
- **Validate before queueing.** `AsyncPublisher` runs `MessageValidator` in the request, so invalid messages are logged
  where they were created and never queued. The consumer validates again via `SyncSender` (the store or identity config
  may change while a message waits).
- **Retries (changes D6).** Core `Consumer` calls `reject($message, requeue: false)` on any exception, so a failed
  message is never retried by Magento. Re-publishing with an attempt counter (the plan's default) would retry almost
  at once: the consumer picks up the republished message within about a second, so a short SMTP outage would use up all
  attempts. Instead `Consumer::process()` retries in-process after `retryDelays` seconds (default `[2, 10]` →
  3 attempts), then logs an error and returns normally (the message is acknowledged). Invalid messages and malformed
  payloads are logged and not retried. The handler never throws.
- **Area:** `queue:consumers:start` sets the `global` area. The consumer wraps the send in
  `State::emulateAreaCode('frontend')`, the same as the CLI command. Store, theme and locale still come from the template's
  own emulation (M2).
- **Queue unavailable → sync fallback.** If publishing throws anything other than `InvalidMessageException`, `Sender`
  logs a warning and sends synchronously instead of losing the email. This is a deliberate trade-off: in that case the
  request does wait on SMTP, but a broken queue connection is an outage anyway.
- **Consumer settings:** `maxIdleTime="60"`, so a consumer started by hand exits after 60 idle seconds instead of
  waiting for `--max-messages` (env.php has `consumers_wait_for_messages=1`). `onlySpawnWhenMessageAvailable="1"`,
  so the cron runner starts it only when mail is waiting. No `maxMessages` (the runner's default applies).
- **CLI:** `--mode=sync|async` (default `sync`) ignores the config setting so both paths can be tested on demand.
- **Integration test** (`Test/Integration/Model/Email/SenderTest.php`): with the `Config` fixture, sync mode sends
  during the call and queues nothing. Async mode sends nothing during the call, leaves exactly one queued message,
  and after `ConsumerFactory::get('perfcommerce.email.send')->process(1)` the email has been sent and the queue is empty.
  Both modes check subject, To, From (`support` identity) and body. `TransportBuilderFactory` is stubbed to return the
  framework's shared `TransportBuilderMock`, because `SyncSender` creates a builder per send (M2). The sandbox was
  reinstalled so MysqlMq created the queue.
- **Verified by hand (no cron):** `perfcommerce:email:test --mode=async` → mailcatcher unchanged, one message pending in
  the queue → `bin/magento queue:consumers:start perfcommerce.email.send --max-messages=10` delivered it (rendered for
  the store, "delivery mode: async") and exited after about 61s (idle limit). Repeated after `setup:di:compile`.

## Milestone 4: shared abstractions
Who uses them: the store relation is needed by Modal, Slider, Forms, MegaMenu items and ProductAttachments; the cached
block and cache type by Modal, Slider, Forms and MegaMenu (ProductAttachments decides in its own plan).

- **Store relation is a service, not a trait (changes the D7 wording).** A trait that overrides `_afterSave`/`_afterLoad`
  collides with resource models that override them too, and it can't get dependencies injected. The service is called
  explicitly with one line in each hook. Table names are passed already resolved (`$this->getTable(...)`), and the link column has
  the same name as the main ID field.
- **Store normalisation:** values are cast to int, de-duplicated and sorted. `0` (all store views) replaces specific
  views, and an empty selection becomes `[0]`, so an entity is never saved invisible by accident. Modules that need
  "no store" must validate that themselves.
- **`save()` diffs** instead of delete-all-and-insert: fewer writes and no gap. It runs inside the resource model's save
  transaction when called from `_afterSave`.
- **`addStoreFilter()`** uses `entity IN (SELECT id FROM link WHERE store_id IN (store, 0))`, served by the required
  `store_id` index. A JOIN would need DISTINCT or GROUP BY when an entity is in several stores. Note: Zend quotes a Select
  as `(...)`, so the placeholder is `IN ?`, not `IN (?)`, which would become a scalar subquery.
- **`loadMany()`/`attachToItems()`:** one query for a whole collection (no N+1), ordered by entity then store. Data key
  `store_ids` (core grid column with `storeKey=store_ids`).
- **Cached block:** core's `_loadCache`/`_saveCache` check `self::CACHE_GROUP` (`block_html`), which a subclass
  can't override. So the module cache type is a second switch, applied in `getCacheLifetime()` (null when disabled or
  when there is no entity). Caching therefore needs both types enabled. Entries also get the module cache type's tag
  (Refresh in Cache Management cleans them). The cache key is type, entity, store, theme, template, plus opt-in customer group
  (`customer_group` http context) and currency (`HttpContext::CONTEXT_CURRENCY`, falling back to the store's
  current currency) and `getAdditionalCacheKeyInfo()`. `nameInLayout` is deliberately left out (widgets get random
  names). Default lifetime is 86400 s, overridable via `cache_lifetime`; freshness comes from tag cleaning.
- **No separate cache-key builder class (changes the D7 wording):** the logic is about 20 lines and only blocks
  cache HTML. View models that need caching render the module's block.
- (Superseded on 2026-10-19, see below) **Model side is documentation only:** core `AbstractModel` already dispatches
  `clean_cache_by_tags` and cleans `_cacheTag` identities on save/delete, which the FPC observer turns into page purges.
  Modules only set `_cacheTag` + `IdentityInterface`.
- **Tests:** `StoreRelationTest` (integration) runs against core `cms_block`/`cms_block_store`, which has the same
  shape as our link tables, so Base needs no schema. `AbstractCachedBlockTest` uses a test block plus a
  `TestCacheType` mapped to core `collections` (tag `COLLECTION_DATA`). It covers: second render cached, entity tag clean,
  Refresh on the cache type, type disabled → not cached, no entity → not cached, identities, cache key by group and by currency
  only when opted in.
- **Bug caught by PHPStan:** `StoreManagerInterface::CONTEXT_CURRENCY` doesn't exist; the constant is on
  `Magento\Framework\App\Http\Context`. The currency branch had no test, so it would have caused a fatal error. Fixed, and a test was added.

## Change from the Modal session (2026-10-19): `Model\AbstractCachedModel`
Made from the PerfCommerce_Modal session with the owner's explicit approval (an exception to CLAUDE.md §9, "do not modify
other repos from a module session").
- **The M4 statement above was wrong.** Core `AbstractModel::cleanModelCache()` (called from `afterSave()` and
  `beforeDelete()`) cleans only the generic `$_cacheTag` (e.g. `perfcommerce_modal`), not the entity's identities. Block cache
  entries were still cleaned on save, but only by accident: cache tags are case-insensitive, so the generic tag equals the module
  cache type's tag (`PERFCOMMERCE_MODAL`) that `AbstractCachedBlock` puts on every entry. **Saving one entity cleaned every cached
  entity of the module.** Pages were unaffected (the FPC and Varnish are purged per identity through `clean_cache_by_tags`). If either
  tag had been renamed, block cache entries would have gone stale after a save.
- **Fix:** `Model\AbstractCachedModel` (extends `AbstractModel`, implements `IdentityInterface`). `getIdentities()` defaults to
  `<cache tag>_<id>`, and `cleanModelCache()` cleans `getIdentities()` instead of the generic tag. An abstract class rather than a
  trait, to match `AbstractCachedBlock`/`AbstractCacheType`. The README recipe now extends it.
- **Proof:** `Test/Integration/Model/AbstractCachedModelTest`. With entries tagged like `AbstractCachedBlock` ones, saving entity 7
  cleans only its own entry; cleaning the generic tag (core behaviour) removes every entry. The first test fails when the test model
  uses the old recipe (checked).
- **Module impact:** PerfCommerce_Modal's `Model\Modal` now extends it. Slider, Forms, MegaMenu, … should follow the README recipe.

## Change from the Modal session (2026-10-19): `Observer\CleanCacheByEntityIdentities`
Also made from the PerfCommerce_Modal session with the owner's explicit approval (CLAUDE.md §9 exception).
- **Problem (found by PerfCommerce_Modal's cache tests):** saving a CMS block purges the FPC by its identities (`clean_cache_by_tags`),
  but the application cache only by the generic `cms_b` tag (`AbstractModel::cleanModelCache()`). Core's `FlushCacheByTags` plugin,
  which cleans by identities, is only attached to EAV resource models. A cached PerfCommerce block that renders a CMS block therefore kept
  the old content after a save (up to its lifetime) and re-filled pages with it. Core doesn't hit this because it doesn't block-cache CMS
  blocks.
- **Fix:** a global `clean_cache_by_tags` observer that, for the entity classes in its `entityClasses` di argument, cleans
  `CacheInterface` by `getIdentities()`. The default is `Magento\Cms\Model\Block`; modules add classes in their global `etc/di.xml`.
  The classes are only referenced by name, so Base gains no Composer dependency on `magento/module-cms`. It is restricted to a list
  (not every entity) so the extra clean only runs where a PerfCommerce block can cache the entity. PerfCommerce models use
  `Model\AbstractCachedModel` instead.
- **Proof:** `Test/Integration/Observer/CleanCacheByEntityIdentitiesTest`: a save cleans entries tagged with the block's ID and
  identifier and leaves another block's entry; a delete cleans; an entity that isn't configured (CMS page) is left alone. The save and
  Modal's `ModalCacheTest::savingTheCmsBlockCleansAModalThatShowsIt` both fail without the observer (checked).
- Replaces PerfCommerce_Modal's own `Observer\CleanCacheByCmsBlockTags`, which was removed there.
