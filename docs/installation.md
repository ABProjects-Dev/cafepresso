# CafePresso 2.0.0 — Installation and upgrade

## Requirements

- WordPress 6.0+
- PHP 7.4+
- WooCommerce 7.0+, installed and active (required)
- Elementor 3.5+ (optional; needed for the CafePresso Elementor widgets)
- Any WordPress theme. Hello Elementor is the recommended theme; the former CafePress theme is discontinued and is not included.

## Fresh install

1. Back up your site and database.
2. Install and activate WooCommerce.
3. Under **Plugins → Add New → Upload Plugin**, upload `cafepresso-2.0.0.zip`; activate **CafePresso**.
4. Optionally install Elementor and activate Hello Elementor (or another theme).
5. Run **CafePresso → Dashboard → Setup wizard**.
6. Add business details, opening hours, menu categories/products, and (if applicable) tables and notification settings.
7. Open the generated menu, reservation and order pages. Adjust their layout using the active theme or Elementor.

## Upgrade from Cafe Core 1.x

This release replaces two packages (Cafe Core plugin + CafePress theme) with one plugin. Make a full backup first.

1. Keep WooCommerce active.
2. Deactivate the old **Cafe Core** plugin.
3. Install and activate `cafepresso-2.0.0.zip`.
4. Activate Hello Elementor or your preferred theme; do not install the old CafePress theme.
5. Visit **CafePresso → Dashboard** and confirm the database status and menu products.
6. Rebuild the visual design in Elementor/Hello: old CafePress Customizer values, demo homepage sections, header/footer, and theme-specific shop styling are not applied by CafePresso. WordPress retains the Customizer values under the inactive theme's `theme_mods_cafepress` option, but the plugin does not import them.
7. Once the new plugin is confirmed, the old plugin files can be removed. CafePresso 2.0 preserves the existing `cafecore_`, `cp_`, and `_cp_` data identifiers; deactivation/removal does not erase that data by default.

If the site already has pages created by Cafe Core, CafePresso adopts pages by their stored IDs/slugs. It does not overwrite existing page content. Check the selected menu/reservation/checkout pages after upgrade.

## Release files

The single package is `release/cafepresso-2.0.0.zip`. `SHA256SUMS.txt` and `MANIFEST.txt` accompany it. The ZIP has one top-level `cafepresso/` folder, contains the plugin's runtime files and release notes, and excludes tests/development tooling.

## Theme and Elementor

CafePresso provides the business features and its own menu/reservation/checkout wrappers. The active theme supplies the site's general design. Elementor is optional; without it, the plugin's shortcodes still render their content. The plugin's 18 Elementor widgets are available when Elementor 3.5+ is active.

## WooCommerce product linking

Link a CafePresso menu item to a published simple WooCommerce product in the menu-item editor. WooCommerce provides the linked product's name, description, price, stock and image. CafePresso retains menu categories, option groups, allergens and related café-specific details. Variable products are not supported in this release.

## Data retention

Switching themes does not remove CafePresso data. Deactivating the plugin preserves its tables and content; uninstall keeps data by default unless the explicit delete-data setting is enabled. Back up before any upgrade or uninstall.
