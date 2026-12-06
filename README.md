# CafePresso

**CafePresso is a standalone WordPress plugin for café operations.** It manages a digital menu, QR codes, table reservations, ordering, notifications, and café settings. Use it with any WordPress theme; **Hello Elementor is the recommended presentation theme**. The former `CafePress` theme is no longer part of this repository or release.

## Install

1. Install and activate **WooCommerce** (required).
2. Install `release/cafepresso-2.0.1.zip` from **Plugins → Add New → Upload Plugin**.
3. Optionally install **Elementor** (3.5+) to use the 17 CafePresso widgets, then use Hello Elementor or another theme to design the site.
4. Add business details, opening hours, menu products and tables under **CafePresso** in the admin sidebar. There is no setup wizard and no demo content: the plugin starts empty and the menu, reservation and checkout pages are created for you.

See [`docs/installation.md`](docs/installation.md) for updates and migration from Cafe Core 1.x, and [`CHANGELOG.md`](CHANGELOG.md) for what 2.0.1 changes.

## What the plugin does

- **Menu management:** menu products, categories, tags, prices, stock, option groups, allergens, dietary details, featured items, and additional images.
- **Digital menu:** server-rendered responsive menu with search, filters, sorting, item details, and progressive JavaScript.
- **QR codes:** stable menu/table URLs, downloadable PNG/SVG codes, and scan counts.
- **Reservations:** availability rules, capacity and table assignment, guest booking links, approval, cancellation, rescheduling, and an admin day sheet.
- **Ordering:** a server-priced cart, dine-in/pickup/delivery rules, checkout, café order statuses, kitchen screen, and printable invoice.
- **WooCommerce products:** selectively link each CafePresso menu entry to a published simple product. WooCommerce supplies its name, description, price, stock, and image; CafePresso retains menu categories, options, and allergens.
- **Notifications:** admin and email channels and SMS adapters, with a log of every send and a retry queue. Real external delivery requires provider setup and credentials.
- **Elementor:** 17 plugin-owned widgets and 10 dynamic tags when Elementor is installed; shortcodes work without Elementor.

## Theme independence

CafePresso does not ship or require a CafePresso theme. Plugin-owned pages and templates provide menu, reservation, and checkout content under any active theme; shortcodes and Elementor widgets are also provided by the plugin. The active theme controls the site-wide header, footer, typography, colors, page chrome, and WooCommerce appearance. Hello Elementor does not inherit CafePress-specific theme settings or demo layouts—build those with Elementor/Hello or another theme.

The plugin adds its own design tokens for CafePresso components, including Persian/RTL-ready behavior. It does not overwrite the active theme's global design system. Switching themes does not delete CafePresso data.

## Requirements

| Component | Requirement |
|---|---|
| PHP | 7.4+ |
| WordPress | 6.0+ |
| WooCommerce | 7.0+; required and active |
| Elementor | 3.5+; optional |
| Theme | Any WordPress theme; Hello Elementor recommended |

## Development & checks

```bash
PHP_BIN=/path/to/php-wasm-cli bash tools/qa.sh
PHP_BIN=/path/to/php-wasm-cli bash dev/wordpress-smoke.sh
PHP_BIN=/path/to/php-wasm-cli bash tools/build-release.sh
```

The plugin's persisted WordPress options, tables, CPTs, and capability identifiers retain their `cafecore_`/`cp_` prefixes for data continuity. The new plugin slug and text domain are `cafepresso`.

## Upgrade from Cafe Core 1.x

Back up the site, keep WooCommerce active, deactivate the old Cafe Core plugin, install/activate CafePresso 2.0.1, and then choose Hello Elementor (or another theme). The plugin preserves the existing data identifiers; theme-specific appearance settings do not transfer. See the upgrade guide before deleting the old plugin.

## License

GPL v2 or later. The QR encoder is an original implementation; the plugin has no runtime build step or Composer dependency.
