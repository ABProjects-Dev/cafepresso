# CafePresso — Architecture

## Product boundary

CafePresso is one WordPress plugin. There is no CafePresso theme. Theme selection is owned by the site operator; Hello Elementor is the recommended theme, but the plugin is designed to work under any standards-compliant WordPress theme.

The plugin owns all café data and behavior: business settings, menu CPT/taxonomies, option groups, QR records, reservations, order workflow, notifications, shortcodes, plugin page templates, assets, and Elementor widgets. WordPress themes own site-wide presentation: global layout, header/footer, typography, colors, navigation, and normal post/shop templates.

WooCommerce is a required integration. CafePresso can selectively link a menu entry to one published simple WooCommerce product. It does not import all products automatically. Variable products are not supported in the 2.0 series.

## Theme-independent rendering

- Menu, reservation form, checkout, contact form and order tracking use plugin-owned shortcodes.
- CafePresso provisions menu, reservation, and order pages. `template_include` selects plugin-owned full-page wrappers for the menu, reservation, and checkout pages while calling the active theme's `get_header()` / `get_footer()` where available.
- Shortcode/Elementor CSS and JavaScript are shipped and enqueued by the plugin only when needed.
- The plugin supplies isolated `--cp-*` design tokens as component defaults. These do not set the site's global typography or page colors; Elementor/theme controls remain authoritative for the overall design.
- `Helpers\View` resolves plugin templates with child-theme and parent-theme overrides first, then the bundled plugin template.
- Elementor support is optional and guarded. The 17 widgets and 10 dynamic tags are registered by the plugin, not the former theme.

## Data compatibility

The Cafe Core 1.x internal storage contract is retained intentionally: database tables and options use `cafecore_`, menu CPT/meta identifiers use their existing `cp_` / `_cp_` keys, and capability identifiers remain unchanged. This avoids dropping café data during the move from the old two-package product to the standalone `cafepresso` plugin. The PHP implementation namespace is now `CafePresso\CafeCore`; extensions that depended on the old internal PHP namespace need updating.

The plugin folder and entry file are now `cafepresso/cafepresso.php`; the text domain is `cafepresso`. Existing WordPress installs must deactivate Cafe Core 1.x and activate the new plugin package. The old theme-specific Customizer values are not applied or imported, because those are presentation settings and should be rebuilt in Hello Elementor/Elementor. WordPress retains them in the inactive theme's `theme_mods_cafepress` option; CafePresso does not delete or read that option.

## Key modules

| Module | Responsibility |
|---|---|
| Core / Database | boot, dependency checks, migrations, capabilities, cron |
| Products / Menu | menu item CPT, taxonomy, metadata, pricing, options, WooCommerce product bridge |
| QR | stable tokens, PNG/SVG encoding and redirect |
| Orders | server-priced cart, service types, checkout integration, statuses and invoices |
| Reservations | schedule rules, capacity, table allocation, booking lifecycle |
| Notifications | event dispatch, admin/email/SMS adapters, send log and retry queue |
| Frontend | theme-independent templates, shortcodes and conditional assets |
| Elementor | 17 widgets, one panel category and 10 dynamic tags when Elementor is active |
| Admin | dashboard, business info, menu, hours, orders, reservations, tables and settings screens |

## Security and compatibility

The product retains the previous guarantees: server-side price/availability validation, capabilities and nonces on write paths, escaping on output, prepared database queries, PHP 7.4 syntax, and data-preserving deactivation.

Failures that are contained on purpose — a notification channel that throws, an order a gateway breaks — are invisible to the guest by design. They are written to the PHP error log when **General → Debug mode** is on (or `WP_DEBUG` is), with anything that looks like a credential redacted first. See `docs/database.md` for schema details and `docs/testing.md` for current verification and open compatibility gaps.
