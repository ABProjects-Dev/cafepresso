# Changelog

All notable changes to this project are documented in this file.
Format based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/);
versioning follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added — Phase 0: Discovery & Architecture
- `docs/architecture.md`: environment audit, compatibility policy (PHP 7.4 /
  WP 6.0 / WC 7.0 / Elementor 3.5), namespace & prefix scheme, plugin module map,
  boot sequence, theme structure, design-token model, security architecture,
  performance budgets, i18n/RTL strategy, 8 deliberate technical decisions and a
  12-item risk register.
- `docs/database.md`: data-ownership matrix, WordPress-native entities with their
  meta keys, DDL for six custom tables (`tables`, `reservations`, `qr_codes`,
  `notifications_log`, `special_hours`, `reservation_slots`) including the
  `UNIQUE(reserved_for, table_id)` double-booking guarantee, the full
  `cafecore_settings` schema, append-only migration plan and the uninstall
  data-retention policy.
- `docs/development.md`: coding conventions, naming patterns, security checklist,
  dependency inventory and the phase-by-phase status table.
- `docs/installation.md`: requirements, install order (plugin first), post-install
  checklist, upgrade/migration behaviour, troubleshooting.
- `docs/testing.md`: test pyramid, per-module mandatory tests, PHP 7.4 static
  guard rules, evidence log and 12-step manual security script.
- `docs/user-guide.md`: owner-facing guide for menu, QR, orders, reservations.
- `tools/lint-php.sh`, `tools/run-tests.php`, `tools/check-standards.php`:
  dependency-free verification tooling (lint, PHPUnit-compatible test runner,
  static audit for escaping/nonce/SQL/i18n/PHP-7.4 violations).
- Project skeleton: `cafepress/`, `cafe-core/` module folders, `dev/`, `tools/`.

### Verified
- `bash tools/lint-php.sh` → `OK: 2 files linted, 0 errors` (PHP 8.5.13 via
  `@php-wasm/cli`, since no system PHP is installable in the sandbox).
- `php tools/run-tests.php` → runner operational, no product tests yet.
- `php tools/check-standards.php` → no product source files yet, as expected.

### Notes
- No product source code has been written yet. Nothing in this release claims a
  working theme or plugin; Phase 1 starts with the plugin kernel, autoloader,
  migrator, settings schema and the theme foundation.
