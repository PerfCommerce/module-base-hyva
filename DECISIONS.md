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
| D6 | Async failures (M3) | The consumer logs to the dedicated channel and retries up to N times (default 3, re-published with an attempt counter), then drops the message. It never requeues forever. |
| D7 | Shared helpers (M4) | (a) Store-relation trait/handler: **yes** (Modal, Slider, Forms, MegaMenu items, Attachments). (b) Cache contract: **yes**, as a composable cache-key builder plus a thin cached-block base (Modal, Slider, Forms, MegaMenu). (c) Admin store-view column/filter: **no**, core `Magento\Store\Ui\Component\Listing\Column\Store` and `Magento\Store\Model\System\Store` cover it. Final review at M4. |
| D8 | Config section in M1 | A tab only renders when it has a visible section. M1 therefore adds `perfcommerce_base/email/async` (Yes/No, default scope only, default Yes). `Model\Config::isEmailAsync()` has no store argument because the field is global. |
| D9 | About page | Plain admin Template block with a static table, not a UI grid. Lists `PerfCommerce_*` modules from `FullModuleList` (so disabled ones show too). The version comes from `Composer\InstalledVersions`, with a fallback to `PackageInfo` (which only reads a composer.json `version` key that VCS/path packages lack). |
| D10 | Menu icon | The top-level `li.item-perfcommerce` uses the brand kit's `svg/mark/perfcommerce-mark-ember-on-dark.svg` (the kit recommends the on-dark variant for dark backgrounds, and the admin menu is dark), shipped as `view/adminhtml/web/images/perfcommerce-mark-ember-on-dark.svg` and set as the `a:before` background in `_module.less`. The label is reduced to `.9rem` with no letter-spacing for this item only: at the default 1rem / .025em, "PERFCOMMERCE" is about 84px in Open Sans, wider than the 78px column, so the final E wrapped. At .9rem it is about 73px. The selector is `.admin__menu .item-perfcommerce.level-0 > a`: core's default glyph rule `.admin__menu .level-0 > a:before` has the same specificity and is compiled after module `_module.less` files, so without the extra class it drew the hexagon over the mark. (History, 2026-10-18: admin font "tool" glyph → 64px PNG of the standard Ember mark → on-dark SVG.) |
| D11 | Queue connection (M3) | `connection` is left out of the queue XML, so `DefaultValueProvider` picks `queue/default_connection`, then stomp, then amqp from env.php, otherwise `db`. It runs on MySQL now (no amqp in env.php) and switches by deployment config only. |
| D12 | Consumer runtime (M3) | `cron_consumers_runner` is not set, so cron starts consumers by default. The README will document `queue:consumers:start perfcommerce.email.send` and the `cron_consumers_runner.consumers` allow-list case. |
| D13 | Mail transport (M2) | Manual tests use the local `mailcatcher-m2perf` container. The PHP container's mail routing will be checked at the start of M2. |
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
