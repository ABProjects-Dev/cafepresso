# CafePresso — Development status

CafePresso 2.0 is a single installable WordPress plugin. The old CafePress theme has been removed from the source tree and release packaging. The plugin can be developed and tested with Hello Elementor as the active theme.

## Project structure

- `cafepresso/` — plugin source, templates, styles, scripts, tests and translations.
- `dev/` — preview renderers and WordPress + SQLite smoke harness; not shipped.
- `tools/` — QA, translation and release tools; not shipped.
- `docs/` — user, install, architecture and release documentation.

## Requirements

PHP 7.4+, WordPress 6.0+, and active WooCommerce 7.0+. Elementor 3.5+ is optional. Internal database and content identifiers retain the 1.x prefixes (`cafecore_`, `cp_`, `_cp_`) so existing installs can retain data.

## Verify

```bash
PHP_BIN=/path/to/php-wasm-cli bash tools/lint-php.sh
PHP_BIN=/path/to/php-wasm-cli bash tools/qa.sh
PHP_BIN=/path/to/php-wasm-cli bash dev/wordpress-smoke.sh
PHP_BIN=/path/to/php-wasm-cli bash tools/build-release.sh
```

The WordPress smoke fetches WordPress 6.7, SQLite integration and Hello Elementor from codeload.github.com, adds a controlled WooCommerce stand-in, and checks plugin activation, database setup, plugin-owned templates, linked product data and front-end routes. This does not replace testing against an actual shop's WooCommerce/payment/provider configuration.

## Current known gaps

- Real browser visual review, especially Persian RTL at mobile/tablet/desktop sizes, plus screen-reader testing.
- Live WooCommerce checkout/order lifecycle and compatibility against the actual Hello Elementor/Elementor versions intended for deployment.
- Manual security checks requiring an HTTP staging site (parallel reservation requests, contact throttling, malicious upload attempts).
- Real SMTP/SMS/WhatsApp delivery and payment gateway integration; provider accounts and credentials are required.
- Full PHP/WordPress/WooCommerce/Elementor/MySQL/MariaDB compatibility matrix.
- Independent Persian editorial review.

The plugin is intentionally not a theme: site-wide branding, headers, footers, and WooCommerce page design are configured in the active theme/Elementor. See `docs/architecture.md` and `docs/testing.md`.
