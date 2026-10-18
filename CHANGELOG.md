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
- About / Modules page listing installed PerfCommerce modules, Composer package, version and status.
