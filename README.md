# CafePress

> A commercial WordPress theme for coffee shops, cafés and small restaurants —
> with an independent companion plugin, **Cafe Core**, that owns the menu, QR
> codes, orders and table reservations.

**Status:** Phases 0–4 are complete and verified: architecture & data model, the
plugin kernel (migrations, settings, admin UI, theme foundation), café management
(products, options, pricing, hours), the digital menu — a server-rendered public
menu with progressive JavaScript plus an original pure-PHP QR encoder, PNG/SVG
downloads and stable `?cafecore_qr={token}` links — and ordering: a server-priced
cart, dine-in/pickup/delivery rules, checkout, cafe order statuses, a kitchen
orders screen and a printable invoice, bridged into WooCommerce when it is active.
Later phases are tracked honestly in
[`docs/development.md`](docs/development.md).

| | |
|---|---|
| Theme | `cafepress` — presentation only |
| Plugin | `cafe-core` — all business data & logic |
| Text domains | `cafepress`, `cafe-core` |
| PHP namespace | `CafePress\Theme`, `CafePress\CafeCore` |
| Minimums | PHP **7.4**, WordPress **6.0**; WooCommerce **7.0** and Elementor **3.5** optional |
| Languages | Persian (RTL) first, fully translatable, English-ready |
| Currency | Toman / Rial aware, WooCommerce-compatible |

## Why two packages

The theme renders; the plugin stores and decides. Switching, changing or
deleting the theme must never lose a menu item, a reservation or a setting.
The digital menu, QR codes and reservations work **without WooCommerce**;
WooCommerce is only required for online ordering.

## Repository layout

```
cafepress/     WordPress theme (assets, templates, inc/, languages/)
cafe-core/     companion plugin (includes/, templates/, assets/, tests/)
docs/          architecture, database, installation, development, testing, user guide
tools/         dev-only verification (lint, test runner, static standards audit)
dev/           dev-only WordPress bootstrap for integration tests
```

## Documentation

| Document | Contents |
|---|---|
| [`docs/architecture.md`](docs/architecture.md) | environment audit, compatibility policy, module map, security & performance architecture, deliberate decisions, risk register |
| [`docs/database.md`](docs/database.md) | full data model, DDL for custom tables, indexes, migration & uninstall policy |
| [`docs/development.md`](docs/development.md) | conventions, how to verify, phase plan and **live status table** |
| [`docs/installation.md`](docs/installation.md) | install, upgrade, troubleshooting |
| [`docs/testing.md`](docs/testing.md) | test strategy, PHP 7.4 guard, **real evidence log**, manual security script |
| [`docs/user-guide.md`](docs/user-guide.md) | how the shop owner uses the product |

## What already works

* Activates cleanly, creates its six tables and records the schema version.
* `CafePress` admin menu with dashboard, business info, hours, notifications and
  settings screens driven by a validated schema.
* Five-step setup wizard (business details, logo, hours, features, finish).
* Business details, opening hours and contact data are stored in the plugin and
  exposed to the theme (`cafepress_business()`), so switching themes never loses
  them.
* Theme renders header/footer/index/page/single/archive/search/404 with the
  design tokens, RTL support and a fully static layout without JS.
* Ordering: server-priced cart (the browser never sends a price), dine-in /
  pickup / delivery with fee and minimum rules, checkout with only a name and a
  phone required, cafe order statuses (received → preparing → ready → done), a
  kitchen orders screen and a printable invoice that doubles as the WhatsApp
  message. Without WooCommerce the menu, QR codes and the WhatsApp order path
  still work and the online form is simply not offered.
* Nothing is faked: menu pages, QR codes, orders and reservations appear in the
  admin menu with an explicit "scheduled for phase N" panel until they ship.

## Verify the repository

No build step, no Composer, no npm at runtime. To lint and test locally:

```bash
PHP_BIN=php bash tools/lint-php.sh   # syntax on every PHP file
php tools/run-tests.php             # unit + integration tests
php tools/check-standards.php       # escaping / nonce / SQL / i18n / PHP 7.4 guard
```

## License

GPL v2 or later. The QR encoder is an original implementation (no third-party
code, no external service).

## Known external dependencies (not shipped, documented)

Iranian payment gateways, SMS providers and the WhatsApp Business API require
merchant credentials / Meta approval. Cafe Core ships adapters and link-based
fallbacks; it never fakes a successful send or payment. See
`docs/architecture.md §12` (R1–R3).
