# CafePresso 2.0.1 — Test plan and evidence

This document distinguishes automated checks from tests that need an external site or provider. No test result is claimed until its command completes successfully.

## Automated checks

```bash
PHP_BIN=/path/to/php-wasm-cli bash tools/qa.sh
PHP_BIN=/path/to/php-wasm-cli bash dev/wordpress-smoke.sh
```

`tools/qa.sh` runs PHP syntax checks, standards rules, translation checks, unit tests, accessibility/contrast/responsive audits, and the jsdom behavior suite (requires `npm ci`). A gate counts as passed only when it exits 0 *and* prints its own verdict line, because the WebAssembly PHP build exits 0 even when a script fails. `dev/wordpress-smoke.sh` boots a temporary WordPress + SQLite instance with Hello Elementor active and a controlled WooCommerce stand-in. It checks activation gates, module wiring, plugin-owned pages/templates, linked product fields and HTTP rendering.

## Manual and environment-dependent checks

| Check | Why it needs another environment |
|---|---|
| Real browser visual pass at mobile/tablet/desktop, RTL and keyboard focus | Needs a browser with system libraries and human review; jsdom does not render layout |
| Screen reader pass | Needs assistive technology and a human tester |
| Actual WooCommerce / Elementor versions and real checkout/payment | Smoke uses a controlled WooCommerce stand-in; real gateways and order lifecycle need a staging shop |
| SMTP/SMS delivery | Requires configured provider accounts and credentials |
| Parallel reservation race, live rate limits, upload attack checks | Requires a running web server and authenticated staging environment |
| Full supported-version matrix | Needs multiple PHP/WP/WooCommerce/Elementor/database combinations |
| Independent Persian copy review | Needs a Persian-language editor |

## Migration checks for 1.x sites

Before upgrading, verify a database/files backup and keep WooCommerce active. The 2.0 plugin preserves legacy option/table/CPT/meta identifiers; switch from the old plugin file path to `cafepresso/cafepresso.php`. The old theme's Customizer settings are presentation-specific and are not migrated. After upgrade, inspect menu, reservations and order pages under the chosen theme.
