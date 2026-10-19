# Changelog
All notable changes to this module are documented here. Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/);
versioning: [SemVer](https://semver.org/).

## [Unreleased]
### Added
- Module skeleton (`PerfCommerce_Base`, `perfcommerce/module-base`).
- Top-level **PerfCommerce** admin menu with "Configuration" and "About / Modules" entries.
- ACL root `PerfCommerce_Base::perfcommerce`, plus `PerfCommerce_Base::about` and `PerfCommerce_Base::config`.
- `perfcommerce` configuration tab with section `perfcommerce_base` (`email/async`, default Yes).
- PerfCommerce brand mark (Ember, on-dark SVG) as the admin menu icon; smaller menu label so "PerfCommerce" fits on one line.
- Email sender service: `EmailSenderInterface`, message/address DTOs, `SenderIdentity` enum, server-side
  validation, `var/log/perfcommerce_email.log` channel.
- Async mode (default on): `perfcommerce.email.send` topic and consumer on the default queue connection (MySQL or
  AMQP), in-consumer retries with backoff, synchronous fallback when the queue is unavailable.
- `Block\AbstractCachedBlock` (caching contract: module cache type switch, identities, cache key) and
  `Model\Cache\AbstractCacheType`.
- `Model\ResourceModel\StoreRelation` for `<entity>_store` link tables (load, batch load, diff save, store filter).
- `perfcommerce:email:test` CLI command (`--mode=sync|async`) and `perfcommerce_base_test_email` template.
- About / Modules page listing installed PerfCommerce modules, Composer package, version and status.
- `Model\AbstractCachedModel`: entity models whose saves and deletes clean only their own cache entries (by identities).
- `Observer\CleanCacheByEntityIdentities`: saving or deleting a CMS block (or another configured core entity) also cleans block
  cache entries tagged with its identities.

### Fixed
- The documented entity-model recipe (core `AbstractModel` + `_cacheTag`) cleaned every cached entity of a module on any save. Use
  `Model\AbstractCachedModel` instead.
