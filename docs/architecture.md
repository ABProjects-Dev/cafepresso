# CafePress – Architecture Document

> **Version:** 1.0.0 (Phase 0 deliverable)
> **Product:** CafePress (WordPress theme) + Cafe Core (plugin)
> **Status:** Approved baseline for Phase 1 implementation.

---

## 1. Executive summary

CafePress is a commercial WordPress theme for coffee shops / cafés / small
restaurants, accompanied by an independent companion plugin **Cafe Core** that
owns *all business data* (menu, tables, reservations, QR codes, settings).

The theme is presentation only. The plugin is data + business logic. If the
theme is switched, renamed or deleted, every menu item, reservation, table and
setting must survive intact. The digital menu must remain usable **without
WooCommerce**; WooCommerce is only required for *online ordering*.

### Guiding principles

| Principle | Consequence in code |
|---|---|
| Theme = presentation | No CPT registration, no option writes in the theme except Customizer (presentation options). |
| Plugin = data & logic | All CPTs / taxonomies / custom tables live in `cafe-core`. |
| Degrade gracefully | Menu, QR, reservations work with WooCommerce **and** Elementor inactive. |
| One source of truth | `CafePress\CafeCore\*` namespaces only; no procedural globals beyond bootstrap. |
| Server is authoritative | Prices, discounts, availability, reservation capacity are re-validated on the server on every write. |
| Public API stability | Hooks/filters/`CafeCore::get()` accessors are the documented surface; internals are `internal`. |

---

## 2. Environment findings (Phase 0 discovery)

The sandbox is a clean checkout with **no pre-existing project files** (only a
`README.md`). Nothing was deleted or overwritten.

| Check | Result |
|---|---|
| Git | branch `arena/ed05e246-cafepresso`, base `3a3289d`, working tree clean |
| Existing files | `README.md` only |
| PHP in sandbox | not preinstalled |
| PHP made available for verification | `@php-wasm/cli` → **PHP 8.5.13 (NTS)** with `mbstring`, `sqlite3`, `pdo_sqlite`, `gd`, `zip`, `tokenizer`, `dom`, `openssl` |
| Node | v22.22.3, npm 10.9.8 |
| Network | `github.com`, `registry.npmjs.org`, `pypi.org` reachable; Debian apt mirrors **not** reachable (so no system package installs) |

Because PHP 8.5 is only the *highest* interpreter available, not the *minimum*
target, the declared compatibility floor was chosen from real-world market data,
not from the sandbox (see §3).

### Verification toolchain that will be used

| Purpose | Tool | Runs in sandbox |
|---|---|---|
| Syntax lint | `php -l` (php-wasm) over every PHP file | yes |
| Unit tests (pricing, capacity, validation, QR encoder) | self-contained PHPUnit-compatible runner `tools/run-tests.php` + real PHP | yes |
| Static standards review | `tools/check-standards.php` (escaping / nonce / prepare heuristics) | yes |
| Full WordPress integration | WordPress + SQLite drop-in boot on php-wasm (best effort, Phase 3+) | planned |
| CSS build/minify | no build step — plain CSS with tokens (deliberate, see §11) | n/a |

> **Honesty note:** anything that cannot be executed in this environment will be
> reported as *not executed* in `docs/testing.md`. Nothing is claimed as tested
> unless a command was actually run and its output reviewed.

---

## 3. Compatibility policy

| Component | Minimum | Recommended / tested target | Rationale |
|---|---|---|---|
| PHP | **7.4** | 8.1 – 8.3 | WordPress 6.x still supports 7.4; Iranian shared hosts commonly run 7.4/8.0. Code must avoid 8.0+ syntax (no named args, no `match`, no constructor promotion, no enums, no `readonly`). |
| WordPress | **6.0** | 6.4 – 6.7 | 6.0 gives stable block-editor APIs, `wp_enqueue_script` strategies/`in_footer` arrays, `wp_get_global_settings`, navigation/menu REST. |
| WooCommerce | **7.0** | 8.x – 9.x | HPOS (High-Performance Order Storage) declared compatible; custom order statuses registered via `wc_register_order_status`-compatible filter. |
| Elementor | **3.5** | 3.18 – 3.25 | Sufficient for `Widget_Base`, dynamic tags, container layout. |
| MySQL / MariaDB | 5.7 / 10.3 | 8.0 / 10.6 | Needed for `utf8mb4`, `InnoDB`, `ON DELETE CASCADE`. |
| Node (build only) | none | – | The product ships **without a build step**. |

PHP 7.4 constraint forces: `array()` allowed but short `[]` preferred, typed
properties **not** used, nullsafe operator **not** used, `str_contains()` **not**
used (polyfilled in `Helpers\Str` instead).

---

## 4. Product decomposition

```
cafepress/            → theme, presentation only (~35 files)
cafe-core/            → plugin, data + logic + admin + integrations (~120 files)
docs/                 → this documentation set
tools/                → dev-only verification scripts (not shipped in ZIP)
dev/                  → dev-only: WP bootstrap for integration tests
```

### 4.1 Namespaces & prefixes

| Item | Value |
|---|---|
| PHP namespace root (plugin) | `CafePress\CafeCore\` |
| PHP namespace root (theme) | `CafePress\Theme\` |
| Function prefix | `cafepress_` / `cafecore_` |
| Constant prefix | `CAFECORE_`, `CAFEPRESS_` |
| Option prefix | `cafepress_` (theme mods are native `theme_mod`) |
| Text domain (theme) | `cafepress` |
| Text domain (plugin) | `cafe-core` |
| Hook prefix | `cafecore/` action, `cafecore/` filter (e.g. `cafecore/pricing/item_total`) |
| DB table prefix | `{wpdb->prefix}cafecore_` |
| CSS custom property prefix | `--cp-` |
| AJAX action prefix | `cafecore_` |
| REST namespace | `cafe-core/v1` |

**Namespace collision note:** the plugin's *vendor* namespace is
`CafePress\CafeCore`. The theme uses `CafePress\Theme`. Both are unique to this
product; a site that installs two unrelated "cafe" plugins will not collide
because the root segment is `CafePress`, not `Cafe`.

### 4.2 Autoloading

No Composer in the shipped ZIP (commercial themes must not require shell access
on the customer's host). A compact **PSR-4 compatible** autoloader in
`cafe-core/includes/Autoloader.php` maps
`CafePress\CafeCore\Foo\Bar` → `includes/Foo/Bar.php`. `composer.json` is still
provided for development tooling only and the autoloader is registered with a
guard so Composer's autoloader wins if present.

---

## 5. Plugin architecture (Cafe Core)

### 5.1 Boot sequence

```
cafe-core.php
 ├─ constants + version guards (PHP/WP minimums) → admin notice + abort if unmet
 ├─ Autoloader registration
 ├─ Plugin::instance()->boot()        // plugins_loaded priority 5
 │    ├─ activate():  migrate DB, seed defaults, flush rewrite, schedule cron
 │    ├─ deactivate(): clear cron, do NOT delete data
 │    ├─ i18n loading (load_plugin_textdomain)
 │    ├─ Container::register(): singleton services by interface
 │    ├─ hooks registration per module (init, admin_init, rest_api_init…)
 └─ Modules are lazily instantiated, never in a global scope
```

### 5.2 Modules & responsibilities

| Module | Folder | Responsibility | Depends on |
|---|---|---|---|
| Core | `Core/` | Container, Plugin kernel, Migrator, Activator, Capabilities, Assets | – |
| Settings | `Options/` | Settings registry (schema-driven), Business info, Opening hours, Appearance bridge | Core |
| Menu | `Menu/` | `cp_menu_category` taxonomy (of `cp_menu_item`), menu page templates, menu query builder | Core |
| Products | `Products/` | `cp_menu_item` CPT, Product Meta boxes, `PriceResolver`, option groups, add-ons, availability | Core, Options |
| QR | `QR/` | `Encoder`/`QrTables`/`ReedSolomon` (ISO 18004), `Svg`/`Png` renderers, `QrCode` records, `Redirect` for `?cafecore_qr={token}` | Core, Frontend, Reservations |
| Orders | `Orders/` | `ServiceType` rules, `CartLine` + `Cart` (server-priced, session-backed), `OrderStatus` transition table, `CheckoutRequest`, `PlaceOrder`/`CartEndpoint` (admin-post), `OrderList` + `OrderSummary` (filtering/paging, plain-text invoice, WhatsApp link) | Core, Products, **WooCommerce (soft)** |
| Integrations | `Integrations/` | `ProductBridge` (menu item ⇄ hidden shop product, pure mapping) and `WooCommerce` (cart item data, line meta, fees, checkout guard, status registration) — every shop call guarded, so the plugin runs without a shop | Core, Products, **WooCommerce (soft)** |
| Reservations | `Reservations/` | Tables, reservation CPT/table, availability engine, capacity locking | Core, Options |
| Notifications | `Notifications/` | Event bus → channel adapters (admin, email, SMS, WhatsApp link) | Core |
| Elementor | `Elementor/` | 18 widgets, category registration, dynamic tags | Core + Elementor |
| Admin | `Admin/` | Menu tree, 14 screens, list tables, dashboard widgets, wizard, importer UI | all |
| Frontend | `Frontend/` | `Menu` (server-rendered `[cafecore_menu]`, page adoption, assets), `Checkout` (`[cafecore_checkout]` + `template_include` for the order page), template loader, AJAX endpoints | Menu, Products, Orders, Reservations, QR |
| REST | `REST/` | `cafe-core/v1` controllers (menu, product, reservation, form) | all |
| Helpers | `Helpers/` | Str, Arr, Dates (Jalali), Numbers (fa digits), Sanitizer, View | – |

### 5.3 Data ownership rule

Screens in `Admin/` **never** write SQL directly; they call module services.
Modules never render HTML except through `Helpers\View` templates in
`cafe-core/templates/`, so themes/child themes can override:
`cafecore/templates/{relative path}` lookup order = child theme → parent theme → plugin.

---

## 6. Theme architecture

### 6.1 Structure

```
cafepress/
  style.css              (header + reset/base import)
  functions.php          (bootstrap only, ~20 lines)
  inc/
    setup.php            theme supports, menus, image sizes, title-tag
    assets.php           conditional enqueue, inline CSS from tokens
    integrations/        woocommerce.php, elementor.php, seo.php
    customizer/          panels: Identity(bridge), Colors, Typography, Layout, Header, Footer, Business display
    template-tags.php    cafepress_business_info() etc.
    template-functions.php
  template-parts/        header/, footer/, card/, loop/, sections/
  templates/             page-templates: menu.php, reservations.php, gallery.php, contact.php, full-width.php
  assets/css/            tokens.css, base.css, layout.css, components.css, menu.css, forms.css, woocommerce.css, rtl.css, editor.css
  assets/js/             navigation.js, menu-app.js, product-modal.js, reservations.js, forms.js (all vanilla, no deps)
  theme.json             design tokens mirrored for block editor
  languages/             cafepress.pot
```

### 6.2 Design system (CSS custom properties)

Two-layer token model:

1. **Primitive tokens** (`tokens.css`): raw palette, spacing scale, radii, shadows, type scale, durations.
2. **Semantic tokens** (`tokens.css` → `:root`): `--cp-color-primary`, `--cp-color-surface`, `--cp-radius-card`, `--cp-shadow-card`, `--cp-font-heading`…

Customizer writes *only* semantic tokens, emitted as an inline `wp_add_inline_style`
block so no build step and no extra HTTP request is needed. `theme.json`
consumes the same primitives for the block editor so front-end and editor match.

Palette: warm, natural, minimal-modern — cream `#FBF8F3`, sand `#EFE7DA`,
espresso `#2B211B`, mocha `#6F5647`, terracotta accent `#A3592B` (darkened in Phase 9 to reach 5.2:1 with white text), sage
`#7E8C6E`. All shipped pairs are WCAG AA verified (contrast table in
`docs/user-guide.md`).

---

## 7. Data model

Full DDL, indexes, rationale and migration plan: **`docs/database.md`**.
Summary of the decision matrix:

| Entity | Storage | Why |
|---|---|---|
| Menu category | Taxonomy `cp_menu_category` | Hierarchical, has archive, SEO-friendly, WP-native queries. Term meta: image_id, icon, order, active. |
| Menu product | CPT `cp_menu_item` | Editing UX, revisions, media, SEO plugins already handle CPTs. Meta: price, sale_price… |
| Product option group | CPT `cp_option_group` (reusable presets) + product-level copies in meta | Buyers need reusable presets ("Milk type") but also per-product overrides without mutating the preset. |
| Selected options on an order line | WooCommerce order item meta | Survives, prints on invoice, readable in admin. |
| Cafe table | Custom table `cafecore_tables` | Needs code column, capacity, zone, active; queried by QR (`code`) with unique index. |
| Reservation | Custom table `cafecore_reservations` | High-volume, needs atomic capacity checks, date/slot indexes, `UNIQUE(table_id, slot_at)` for double-booking protection. Not a CPT: no public URLs, no revisions. |
| QR code record | Custom table `cafecore_qr_codes` | Named codes pointing at a stable target URL; regenerating not required when menu slug changes. |
| Business settings | Single option `cafecore_settings` (array, schema-validated) | Fast autoload read on every request. |
| Opening hours | Inside settings + `cafecore_special_hours` table for date exceptions | Exceptions are row-per-date. |
| Contact messages | CPT `cp_message` (private) | Simple inbox, admin list table handles pagination/search. |
| Notifications log | Custom table `cafecore_notifications_log` | Channel, status, retry count, payload hash. |
| Gallery | CPT `cp_gallery_item` + taxonomy `cp_gallery_cat` | Media-centric, WP-native grid. |
| Demo imports | Option `cafecore_imported_demos` (map of source-id → created-id) | Idempotency: re-import updates instead of duplicating. |

### Tables (created by `Migrator`, versioned via `cafecore_db_version`)

* `cafecore_tables` — id, name, code (unique), capacity, zone, sort_order, is_active, created_at, updated_at
* `cafecore_reservations` — id, customer_name, customer_phone, customer_email, party_size, reserved_date, reserved_time, slot_at (unique with table_id), table_id, status, notes, source, lang, created_at, updated_at
* `cafecore_reservation_slots` — cache of computed availability (optional, drop-and-rebuild)
* `cafecore_qr_codes` — id, label, code, target_type (menu|table|custom), target_ref, url_token (unique), downloads, created_at, updated_at
* `cafecore_notifications_log` — id, event, channel, recipient, status, attempts, last_error, created_at
* `cafecore_special_hours` — id, date, is_closed, open_time, close_time, note

### Uninstall policy

`uninstall.php` reads `cafecore_settings['general']['delete_data_on_uninstall']`
(default **false**). It also honours the `cafecore/uninstall/delete_data` filter
so hosts can force-keep data. When deletion is not authorized it does **nothing**
except remove transients and cron events. See `docs/database.md §7`.

---

## 8. Security architecture

| Threat | Control |
|---|---|
| CSRF | `wp_nonce_field` / `check_admin_referer` on every admin form and every public `admin-post.php` handler; per-action nonce on AJAX, verified with `check_ajax_referer`. **No REST namespace is registered** (Phase 9): every public write is a real form post, so there is no `X-WP-Nonce` surface and no fetch helper pretending there is one |
| Privilege escalation | 6 granular caps (`cafecore_manage_settings`, `_manage_menu`, `_manage_orders`, `_manage_reservations`, `_manage_tables`, `_manage_reports`), granted to `administrator` + `shop_manager`. Never `manage_options` for module screens. |
| IDOR | Reservation/order lookups always scoped by capability **and** ownership token; public status endpoint requires `order_key` (WooCommerce) or signed token (reservation) |
| SQL injection | `$wpdb->prepare` for every variable; custom tables only touched through repository classes; no `query()` with concatenation |
| XSS | Output escaped at render (`esc_html`, `esc_attr`, `esc_url`, `wp_kses_post`); no `echo` of raw meta |
| Price tampering | Client sends only `product_id`, `group[]`/`option[]` ids and quantities; server recomputes unit price from stored data (`PriceResolver`) and compares the WooCommerce-calculated cart total |
| Double booking | Transactional insert with `UNIQUE(table_id, slot_at)` + `SELECT … FOR UPDATE`-equivalent (`get_lock` fallback documented) and capacity re-count inside the same lock |
| Form spam | Honeypot + time-trap + per-IP rate limit (transient token bucket) + optional reCAPTCHA v3 hook |
| Secret leakage | Provider credentials stored in settings, masked in UI (`••••1234`), never logged, never echoed; `debug.log` writes redacted |
| File uploads | Only via `media_handle_upload` with capability + MIME check |

A dedicated `Security` subsection in `docs/testing.md` lists the manual tests
(and the automated heuristics in `tools/check-standards.php`).

---

## 9. Performance budget

| Metric | Budget | How |
|---|---|---|
| Menu page CSS | ≤ 28 KB uncompressed | single conditional bundle, no framework |
| Menu page JS | ≤ 22 KB uncompressed | vanilla, no jQuery dependency (uses `@wordpress/interactivity`-free custom code) |
| Product card query count | ≤ 3 queries per page | one `WP_Query` + `update_meta_cache` + one term query |
| Elementor assets | only on Elementor pages | `elementor/frontend/after_enqueue_styles` gated by `Elementor\Plugin::$instance->documents->get()->is_built_with_elementor()` |
| Images | responsive + `loading="lazy"` + `srcset` | `wp_get_attachment_image` always, custom sizes registered |
| Core Web Vitals | LCP < 2.5 s on 4G | no webfont CDN by default (system font stack + optional local font), preload hero |
| Autoloaded options | ≤ 3 (`cafecore_settings`, `cafecore_db_version`, `cafecore_flush`) | everything else `add_option(..., autoload: no)` semantics |

---

## 10. Internationalisation & RTL

* 100 % of user-visible strings use `__()`, `esc_html__()`, `_n()`, `_x()`, with
  the correct text domain and context (`_x('Small', 'drink size')`).
* `languages/*.pot` generated for both packages (see `docs/development.md` for the
  generation command).
* Direction handled by `is_rtl()` + `assets/css/rtl.css` (logical properties are
  used first — `margin-inline-start` — with RTL file as fallback for older browsers).
* Persian numerals and Jalali dates are **settings**, not hardcoded: `Numbers::localize()` and `Dates::format()` honour `settings['general']['numeral_system']` and `['date_format']`. Default for `fa_IR` locale is `jalali` + `persian`.
* Currency: IRT (toman) / IRR (rial) supported via a display-format setting that wraps WooCommerce currency output, plus `IRR`/`IRT` registration filter. Conversion is a *display* rule only; never silently rewrites stored prices.

---

## 11. Deliberate technical decisions

1. **No JS build step.** Shipping untranspiled, readable ES2017 gives buyers
   (and their host's security scanners) auditable code and removes the #1 cause
   of broken commercial themes (stale `dist/`). Code is written for evergreen
   browsers with progressive enhancement (menu works without JS: server-rendered
   list + `<details>` fallback).
2. **No jQuery** on the front end. Admin screens may use WP's bundled jQuery
   only if unavoidable (they won't).
3. **Custom tables only where justified** (§7). Menu/products use WP primitives
   so SEO plugins, WPML, revisions and the block editor keep working.
4. **Pure-PHP QR encoder.** No external library, no CDN, no API key. Reason: a
   commercial theme must not depend on a third-party service for a core feature;
   also keeps the ZIP small and offline-capable. Own implementation → own tests.
5. **No Composer at runtime.** See §4.2.
6. **Reservations are not WooCommerce orders.** They are a separate concern with
   their own table, own capacity rules and own notifications. Coupling them to
   WooCommerce would break the "works without WooCommerce" requirement.
7. **Option group presets are copied, not referenced**, at the moment a product
   selects them — protects historical orders from later preset edits.
8. **Stable QR URLs**: `?cafecore_qr={token}` → 302 to current menu/table
   target, so a printed QR never becomes dead after a slug change. The redirect
   is 302 (never 301, which browsers cache and owners cannot undo) and an unknown
   token answers 404 instead of bouncing to the home page.
9. **The public menu is server-rendered, not a JS app.** `Frontend\Menu` builds
   the data and `templates/menu.php` prints every item, price, allergen and option
   into the HTML; `assets/js/menu.js` only filters/paginates what is already there.
   Consequences accepted on purpose: no REST call for the first paint, no loading
   skeleton, no SEO or no-JS gap, and every filter has a working URL form
   (`?cafecore_cat=`, `?cafecore_q=`, `?cafecore_sort=`). The price of that
   decision is that filtering is client-side up to the 300-item safety cap — a
   real cafe menu is far below it, and the cap keeps one data-entry mistake from
   turning into an unbounded query.
10. **Print output depends on nothing.** The QR encoder, the SVG writer and the
    PNG writer are original PHP with no GD/Imagick/zlib-extension assumptions
    (`gzcompress()` is core). A menu QR must survive a host where the image
    extensions are disabled — and a printed code that cannot be regenerated is
    worthless, which is why the token is immutable.

---

## 12. Risks & open questions

| # | Risk / ambiguity | Impact | Mitigation (decision taken) |
|---|---|---|---|
| R1 | Iranian payment gateways (Zarinpal, IDPay, Zibal…) are **plugins**, not core. | Cannot ship a working gateway without merchant credentials. | Document WooCommerce-compatible gateways; provide a *test-mode* "Pay at counter" gateway in Cafe Core plus a documented adapter interface. **No gateway invented, no fake success.** |
| R2 | SMS providers require paid API keys. | Cannot be end-to-end tested here. | `Notifications\Sms\SmsProviderInterface` + Kavenegar/MelliPayamak/Ghasedak adapters implemented against their documented HTTP APIs; disabled until credentials entered; failures logged, never fatal. |
| R3 | WhatsApp **Business API** requires Meta approval. | Automatic sending impossible without it. | Default feature = prefilled `wa.me` link (no API). Cloud API adapter is opt-in and documented as requiring a token + template approval. |
| R4 | Elementor's API can change between majors. | Widget breakage. | Guarded loading (`class_exists('\Elementor\Widget_Base')`), version check, all widgets use only stable `controls/` API, integration tests with 3 widgets. |
| R5 | Jalali (Shamsi) calendar has no PHP intl support in many hosts. | Wrong dates. | Self-contained `Helpers\Jalali` algorithm (well-known, deterministic) with unit tests against known date pairs. |
| R6 | Reservation race conditions on MyISAM hosts. | Double bookings. | InnoDB required + unique index (hard guarantee even without transactions); documented fallback to advisory lock. |
| R7 | Demo import on hosts with low `max_execution_time`. | Partial import. | Chunked import via AJAX steps, resumable state, idempotent mapping table. |
| R8 | Theme review (ThemeForest/WP.org) requires specific rules (e.g. no plugin-territory features in theme). | Rejection. | Theme contains **zero** CPT/taxonomy/shortcode registration; all in plugin. |
| R9 | Persian numerals inside `<input type=number>`. | Broken input. | Numerals localized on *display* only; inputs stay ASCII. |
| R10 | `theme.json` + custom CSS duplication. | Maintenance. | Single source of truth = `tokens.css`; `theme.json` mirrors it and a dev check compares both. |
| R11 | Uninstall data loss complaints. | Support burden. | Default = keep data; explicit opt-in checkbox with warning; documented. |
| R12 | Licensing / GPL compliance. | Legal. | Everything GPLv2+; no bundled non-GPL assets; QR code is original implementation. |

---

## 13. Definition of "done" for each phase

A phase is complete when: (a) all its files are written, (b) `php -l` passes on
all of them, (c) the phase's tests run and pass, (d) `docs/` is updated, and
(e) `docs/testing.md` records the actual command output. See
`docs/development.md` for the phase-by-phase plan and current status table.
