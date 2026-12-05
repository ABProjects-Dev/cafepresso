# Changelog

All notable changes to this project are documented in this file.
Format based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/);
versioning follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added — Phase 5: Reservations
- **Tables** (`Reservations\TableRepository`, `Admin\TablesPage`,
  `templates/admin/tables.php`, `CafePress → Tables`): name, short code, seats
  (1–50), zone, ordering, on/off. The code is derived from the name when left
  empty; a duplicate code is refused with a message instead of a silent overwrite.
  Deleting a table keeps its bookings and clears their table reference.
- **Availability engine** (`Reservations\Rules` + `Reservations\Availability`),
  pure and database-free: slot grid from `OpeningHours` (resolution, closing
  buffer, special hours), closed weekdays, booking window, minimum notice, party
  cap, seats-per-slot cap, and a **turn window** — a table booked for 18:00 with a
  90-minute turn is busy until 19:30, so "4 seats left" can no longer seat two
  parties at one table. Tables are assigned smallest-that-fits; turned-off and
  too-small tables are never offered, and the three refusals are distinct
  (`capacity` / `table` / `party_size`) so the guest is told the truth.
- **Booking flow** (`Reservations\Bookings`): validate → slot lock → insert →
  verify. The lock is an atomic `add_option()` keyed per date+slot+party (with a
  10 s expiry so a wedged lock cannot block a slot); the verify step re-reads the
  day and backs out our own row if a racing request won, so a host that ignores
  the lock still cannot double-book. `UNIQUE(reserved_for, table_id)` is the last
  line of defence and is reported as "that table was just taken".
- **Public booking page** (`Frontend\Reservations`, `[cafecore_reservation_form]`,
  `templates/reservations.php`, provisioned `reservations` page): party size, a
  14-day date strip, the slots that actually have room, an optional table picker
  (only when the owner enabled it), name, phone, optional email and note.
  Works without JavaScript; `assets/js/reservations.js` re-filters slots locally
  when the party size changes and refuses a submit with no time chosen.
- **Guest self-service**: every booking gets a 32-character token and a
  `?cafecore_booking={token}` page that shows the booking and lets the guest
  cancel it — and nothing else.
- **Admin day sheet** (`Admin\ReservationsPage`, `templates/admin/reservations.php`):
  a strip of days, a slots × tables grid with parties on their table (and an
  "unassigned" column), seats used vs the cap per slot, the booking list with the
  next legal status buttons, a "move to another time" form, and a phone-booking
  form. Every write goes through `Bookings`, so the screen cannot make a move the
  engine refuses.
- **Status machine** (`Reservations\ReservationStatus`): pending → confirmed →
  seated → completed, with cancelled / no-show; cancelled and completed are final,
  a no-show may still be seated. `require_approval` decides whether a web booking
  starts as pending or confirmed; the owner's own bookings are always confirmed.
- **Guarded request layer**: the public form, the guest cancel, and the three
  admin actions are each tested through the real handler (nonce absent → stop,
  missing capability → deny), not only through the service underneath.
- **Rate limiting** per phone number (`form_rate_limit`, default 5/hour) applied
  before any table is read; the owner is exempt.
- **Graceful degradation**: with reservations switched off the page explains it
  and offers the cafe phone/WhatsApp — never a form that would fail on submit.
  A cafe with no tables configured still works: capacity-only mode, bookings left
  "unassigned" for the host to seat.

### Added — Phase 6: Elementor
- **18 widgets in one panel category** (`Elementor\Widgets\*`,
  `Elementor\ElementorSupport`): menu, featured items, categories, opening hours,
  business card, contact, location, reservation form, booking button, order button,
  QR code, gallery, testimonials, price list, hero banner, call to action, notice and
  social links. Registered on `elementor/widgets/register` and the category on
  `elementor/elements/categories_registered` — the 3.5+ hooks; the removed
  `widgets_registered` hook is not used, and a test asserts that it stays that way.
- **Optional by construction**: no widget file extends an Elementor class directly.
  `BaseWidget` is declared twice inside a `class_exists('\Elementor\Widget_Base')`
  guard, so on a site without Elementor the widget files are never loaded, no hook is
  added and no memory is used; on Elementor < 3.5 the widgets are not registered and
  one admin notice names the version (the shortcodes keep working). Every Elementor
  call sits behind `ElementorSupport`, which is the only class that names the builder.
- **Widgets reuse the plugin, they do not re-implement it**: the reservation widget
  renders `Frontend\Reservations` (the same form as `[cafecore_reservation_form]`),
  the menu widget renders `Frontend\Menu`'s normalised items, the QR widget renders
  `QR\Encoder` + `QR\Svg`, and the hours/map/business widgets read the same data as
  the pages. No markup is duplicated, so a widget cannot drift from the shortcode.
- **Editable, not hard-coded**: shared heading controls (level whitelisted to
  h1–h4/p), accent and text colour written to `--cp-widget-accent` / `--cp-widget-ink`,
  typography, responsive gap, plus per-widget controls (columns, layout, price/image/
  description toggles, overlay, height, size, colours, link targets).
- **Empty states that name the fix**: an empty widget prints nothing for a guest and
  a "Nothing to show yet + what to do" card for the owner in the editor preview —
  including on the server-rendered page, because a widget with no items is a setup
  mistake, not something to apologise for publicly.
- **11 dynamic tags** (`Elementor\DynamicTags\*`, one `cafecore` group): business
  name, tagline, phone, phone link, email, email link, address, map link, WhatsApp
  link, menu page and booking page. A tag with nothing configured returns an empty
  string rather than `tel:` or `mailto:`, so a button built on it disappears instead
  of dialling nowhere.
- **Progressive enhancement only**: the gallery works as plain links to the full-size
  files and the notice's close button is only rendered when the script can honour it;
  `assets/js/elementor.js` adds a focus-trapped, keyboard-navigable lightbox and
  `sessionStorage` dismissal, and re-initialises inside Elementor's editor. No jQuery
  dependency, no build step.
- **`assets/css/elementor.css`** (widget layout only, depends on `frontend.css` for
  buttons/pills/forms/notices; `elementor.css` registers the base bundle itself when
  a page has no shortcode, because a style whose dependency was never registered is
  a style WordPress silently refuses to print).
- **Preview without WordPress**: `dev/render-elementor-preview.php` renders all 18
  widgets to one HTML file with the real stylesheets, for review and for jsdom.

### Fixed — Phase 5
- A cafe that had set a party cap but configured **no tables** could not take a
  single reservation ("no table for 2 guests"). Capacity-only mode is now a
  first-class path in `Availability::evaluate()` and `Availability::slots()`.
- `Availability::seats_left()` no longer invents a number when the owner set no
  per-slot cap: it returns `-1` ("unlimited"), and the page hides the count.
- The public form no longer prints "20 seats left" on every slot; the count only
  appears when four or fewer seats remain, and the date strip shows "5 Dec"
  instead of repeating "Sat 5 Dec 2026".

### Added — Phase 4: Orders (WooCommerce)
- **Menu ⇄ shop bridge** (`Integrations\ProductBridge` + `Integrations\WooCommerce`):
  each menu item keeps a hidden, published WooCommerce mirror (`_cp_wc_product_id`,
  meta back-pointer `_cp_menu_item_id`, generated SKU `CP-{id}`). It is re-synced
  on product save only when the *money*, the name or the stock actually changed, so
  editing a description never churns the shop. Category mapping uses
  `_cp_wc_category_id`.
- **Server-side pricing, always.** The browser posts a product id, option ids and a
  quantity; `Orders\CartLine` re-resolves the price through `PriceResolver` on
  every read. Nothing in the request can influence an amount, a stale cart is
  re-priced on the next page load, and a line whose item sold out stays visible and
  flagged instead of disappearing.
- **Server-side cart** (`Orders\Cart`) in the WooCommerce session (request-scoped
  fallback without a shop): add/update/remove, merge on identical
  product+options+service, 50-line and 99-quantity caps, empty/full/closed states.
- **Service types** (`Orders\ServiceType`): dine-in / pickup / delivery, each
  switchable, `delivery_fee` applied only to delivery, `min_order` applied to
  pickup and delivery but deliberately **never** to dine-in (a guest at a table
  must be able to order one espresso).
- **Checkout** (`Orders\CheckoutRequest`, `Frontend\Checkout`,
  `templates/checkout.php`, provisioned `order` page): one screen — the lines, the
  service radio, a name and a phone. Delivery requires an address, an email is
  optional but a *typed* broken one is an error, markup in a name or note is
  stripped, every field is bounded. Submits to `admin-post.php`, not to a link.
- **Order endpoint** (`Orders\PlaceOrder`): nonce + hashed-IP throttle (6 orders
  per 10 minutes), re-validates the whole cart, creates the WooCommerce order from
  server-priced lines, writes the delivery fee as a real fee line, sets the cafe
  status, clears the cart, redirects to the receipt. A failure always keeps the
  cart and explains itself.
- **Cafe order statuses** (`Orders\OrderStatus`): received → preparing → ready →
  completed / cancelled, registered with WooCommerce, with an explicit transition
  table (no skipping the kitchen, one-step undo, no silent revival of a cancelled
  order) shared by the UI and the handler.
- **Orders screen** (`Admin\OrdersPage`, `templates/admin/orders.php`): kitchen
  view of open orders with service/destination, items+options, guest phone, note,
  per-row status buttons and pagination; a status change is a POST with a nonce
  and a capability check behind `Orders\OrderList` (filtering/paging, unit-tested
  without WooCommerce).
- **Printable invoice** (`templates/admin/invoice.php`): standalone HTML + print
  stylesheet, no PDF library, plus a `<pre>` copy of the exact plain text that
  goes to WhatsApp (`Orders\OrderSummary::plain_text()` /
  `whatsapp_link()`), so the kitchen ticket and the guest's message cannot drift.
- **Ordering that degrades honestly**: the add-to-order form on the menu is a real
  form (works with the bundle blocked) and is upgraded to `fetch()` by
  `assets/js/order.js`. With WooCommerce off, the form is not rendered at all, the
  checkout explains itself and offers the WhatsApp path, and the orders screen
  offers the install link. `Pages` only provisions the `order` page when a shop
  exists.
- `templates/page-checkout.php` + `template_include` so the order page keeps its
  wide layout on any theme.

### Fixed (Phase 4, found while building it)
- `OrderStatus::key()` returned `wc-ready` instead of the registered `wc-cp-ready`
  — a status WooCommerce would never match.
- `CartLine` rejected an out-of-range quantity instead of clamping it, so a guest
  who typed 500 got an error where 99 was the intent.
- Checkout reported "WooCommerce missing" before "item sold out"; availability now
  comes first because it is the more useful answer.
- Error messages were URL-encoded twice in redirects (`rawurlencode` +
  `add_query_arg`), so guests saw `%2520` instead of spaces.
- The test bootstrap leaked the cart between tests; `cafecore_test_reset()` now
  clears it, which is what turned a leaked line into a "checkout renders empty"
  failure.

### Verified — Phase 4
- `tools/lint-php.sh` → `OK: 127 files linted, 0 errors`.
- `tools/run-tests.php` → `250 passed, 0 failed, 1577 assertions` (17 files).
- `tools/check-standards.php` → `OK: 104 files, 5 rule groups, 0 findings`.
- Checkout and invoice rendered with real sample data and inspected in jsdom:
  1 line with its options, 3 total rows (subtotal / delivery fee / total), the
  service radio pre-checked from the cart, the WhatsApp link present, invoice
  item/total rows and the plain-text block all correct.

### Added — Phase 3: Digital menu & QR
- **Public menu, rendered on the server.** `[cafecore_menu]` (and the provisioned
  menu page, which gets it automatically when its content is empty) prints every
  item, price, category, allergen and option group into the HTML. A guest with no
  JavaScript — or with a broken bundle — still sees the whole menu and can open
  each item's details through a native `<details>`. The bundle only *narrows*
  what is there: category tabs, live (debounced) search, five sort orders,
  client-side pagination and a product dialog built from a `<template>`.
- **Category bar, search, sort and pagination** all have working no-JS fallbacks
  (real links, a named `search` input, a `<select>`); JavaScript upgrades them in
  place. `assets/js/menu.js` is a self-contained controller with no dependencies.
- **Pure-PHP QR encoder** (`QR\Encoder`, `QR\QrTables`, `QR\ReedSolomon`): ISO/IEC
  18004 model 2, byte mode, versions 1–40, all four error-correction levels,
  automatic mask selection by penalty score. No GD, no Imagick, no library, no
  CDN, no network — a printed menu QR keeps working on an offline host.
- **Renderers** `QR\Svg` (one `<path>` for all dark modules, escapes its title) and
  `QR\Png` (hand-written 1-bit indexed PNG with correct CRCs, so it works with
  GD disabled, which is common on shared hosting).
- **QR code records** (`QR\QrCode` over `cafecore_qr_codes`): named menu, table
  and custom codes. The token is 16 chars of `[a-z0-9]`, minted once, never
  rotated on edit, and the printed link is `?cafecore_qr={token}`.
- **Stable redirect** (`QR\Redirect`): `template_redirect` resolves the token to
  the *current* menu/table/custom target with a 302 (never a cached 301, so the
  owner can repoint a sticker) and answers an unknown token with a real 404
  instead of silently bouncing to the home page.
- **Admin → QR codes screen**: create/edit/delete, live SVG preview, download
  counters, and PNG/SVG downloads at print resolution (capped at 2048 px) using
  the configured colours and error level.
- **Menu page is provisioned** (`Pages::definitions()['menu']` is `ready`): the
  page is created with its companion template `templates/page-menu.php`, an empty
  body (so the owner can write an intro — the menu is appended automatically) and
  `menu.page_id` is filled. The template ships in the plugin and is registered
  with the theme, so the menu page keeps its layout on any theme.
- **Dev tool**: `dev/render-menu-preview.php` renders the real template with
  sample data into a standalone page with the real CSS/JS — review a menu look
  without WordPress. Its output directory is git-ignored.

### Fixed (Phase 3, found while building it)
- Finder, format-information, version-information and remainder-bit generation in
  the new encoder were all wrong on the first pass; fixed against the reference
  implementation and pinned by golden matrices (`tests/fixtures/qr-golden.php`).
- The terminator could overflow capacity on exact-fit symbols; the PNG writer
  emitted a corrupt file because the filter byte landed in the pixel data;
  editing a QR rotated its token; a custom QR target accepted any host (open
  redirect). All fixed and covered by tests.
- The test bootstrap's `add_query_arg()` only knew its three-argument form and its
  fake `$wpdb` had no `query()`, so `?cafecore_qr=` URLs and the download counter
  could not be exercised. Both implemented; `apply_filters()` is now a real
  priority-ordered filter store.

### Verified — Phase 3
- `tools/lint-php.sh` → `OK: 106 files linted, 0 errors` (at the time of Phase 3).
- `tools/run-tests.php` → `180 passed, 0 failed, 1325 assertions` (15 files) at the time of Phase 3.
- `tools/check-standards.php` → `OK: 86 files, 5 rule groups, 0 findings` (at the time of Phase 3).
- Encoder output compared module-for-module with the Python `qrcode` 8.2
  reference library (176 cases: 5 texts × 4 levels × 8 masks, plus v37–v40), and
  rendered PNGs decoded back with OpenCV. Details in `docs/testing.md` §4.

### Added — Phase 2: Cafe management
- **Menu products** (`cp_menu_item`): own post type with REST base `menu-items`,
  `menu-item` rewrite (filterable), featured image + gallery, 17 typed meta keys
  (price, timed sale price/window, stock status, prep time, badge, popular/featured,
  allergens, ingredients, nutrition, option groups, WooCommerce product link, sort
  order, customizability), all sanitized server-side with hard bounds.
- **Price authority** (`PriceResolver`): one class computes every price — regular
  vs. active sale window, option deltas, quantity clamping (1–99), itemised
  selections and 4-decimal rounding. It rejects unknown/inactive options, drafts,
  out-of-stock items and unsatisfiable selections, and fires
  `cafecore/pricing/resolved` as the last hook before an order line.
- **Option groups**: two-layer model (reusable preset post + per-product snapshot).
  Sanitizer enforces ≤12 groups × ≤30 options, unique ids, bounded deltas,
  satisfiable min/max, exactly one default and drops groups with no active option.
  Preset CRUD screen plus an AJAX endpoint the product editor uses to copy a preset.
- **Product editor**: 6 meta boxes (pricing & sale window, stock & prep, media &
  gallery, option groups with JS row cloning + preset picker, details, allergens &
  nutrition), list-table columns, category/stock filters, sortable price, and a
  duplicate action with its own nonce.
- **Business hours**: weekly schedule screen, slot resolution and last-reservation
  buffer, plus dated exceptions (holidays, late openings) with validation that a
  closing time is after its opening time; `OpeningHours` answers open/closed,
  windows and bookable slots in the site timezone.
- **Business info screen**: General + Contact merged on one tab-less page.
- **Taxonomies**: `cp_menu_category` and `cp_menu_tag` with image, icon, colour,
  sort and WooCommerce-category mapping, all behind `cafecore_manage_menu`.
- **Capability bridge**: `map_meta_cap` translates every `cp_*` post-type
  capability into the plugin's own capabilities, so a menu manager needs exactly
  one capability and read access is never widened.
- **Tooling fixes**: the linter no longer trusts `php -l`'s exit code (the WASM
  build returns 0 on parse errors), probes the runtime first, and the standards
  audit now honours `phpcs:ignore` for the "unchecked insert" rule and skips test
  files for the superglobal rule.

### Verified (Phase 2)
- `bash tools/lint-php.sh` → `OK: 90 files linted, 0 errors` (plus a negative test
  proving a broken file fails)
- `php tools/run-tests.php` → `Result: 129 passed, 0 failed, 1125 assertions`
- `php tools/check-standards.php` → `OK: 74 files, 5 rule groups, 0 findings`

### Fixed (Phase 2 audit of Phase 1 code)
- `Admin/Wizard.php` had a real syntax error that the old linter could not see.
- Forced RTL ignored the `general.admin_rtl` setting.
- `to_minutes('24:00')` / `from_minutes()` produced invalid or wrapped times.
- Product booleans were stored as `false`, which reads back as truthy `"0"`.
- Placeholder admin screens demanded settings access from reservations/table staff.

### Added — Phase 1: Core foundation
- **Plugin architecture**: PSR-4 autoloader (no Composer at runtime), kernel with
  a tiny service container, requirement guard (PHP 7.4 / WP 6.0 / mbstring) that
  deactivates cleanly instead of fataling, activation/deactivation hooks and a
  cron registry.
- **Database**: versioned migrator (`cafecore_db_version`) creating the six
  custom tables with `dbDelta`, capturing `$wpdb->last_error` into an admin
  notice instead of failing silently.
- **Capabilities**: six granular capabilities granted to `administrator` and
  `shop_manager` (never blanket `manage_options`).
- **Settings framework**: schema-driven registry with 9 sections
  (general, contact, hours, menu, QR, reservations, orders, notifications,
  advanced) — strict whitelist sanitizer, typed sanitizers per field, bounded
  numbers, `sanitize_hex_color`, phone/WhatsApp normalisation, weekly-hours
  validation, masked secrets that survive a save, per-section reset, and a
  `merge_submitted()` writer so saving one tab can never wipe another.
- **Admin UI**: CaféPress menu with 14 sub-screens, dashboard with real counters
  and system status, tabbed settings screen rendered from the schema, 5-step
  setup wizard on `admin-post.php`, RTL enforcement, media picker, unsaved-safe
  reset action with its own nonce.
- **Helpers**: `Arr`, `Str` (PHP 7.4-safe polyfills), `Numbers` (Persian digits,
  separators, safe float parsing), `Jalali` (full Jalali↔Gregorian algorithm),
  `Sanitizer`, `View` (child-theme-overridable templates), `Pages`, `Input`
  (the only file that reads `$_GET`/`$_POST`).
- **Uninstall**: keeps all data by default; only the explicit opt-in (or the
  `cafecore/uninstall/should_delete_data` filter) removes posts, terms, tables,
  options and capabilities.
- **Theme**: thin bootstrap, theme supports, conditional asset loading,
  Customizer-driven design tokens with fallbacks, `theme.json` mirroring the
  token palette, header/footer/index/page/single/archive/search/404/front-page/
  comments templates, accessible vanilla mobile navigation, WooCommerce and
  Elementor integration guards, SEO duplicate-output protection, 1200×900
  screenshot.
- **Tests**: 47 unit tests / 836 assertions covering Jalali conversion, schema
  whitelisting, secret handling, tab-isolation, sanitizers, numerals and
  helpers. Found and fixed a real bug (`Arr::ids()` turning negative ids into
  positive ones).

### Verified (Phase 1)
- `bash tools/lint-php.sh` → `OK: 64 files linted, 0 errors`
- `php tools/run-tests.php` → `Result: 47 passed, 0 failed, 836 assertions`
- `php tools/check-standards.php` → `OK: 62 files, 5 rule groups, 0 findings`
  (superglobal, SQL, nonce, escaping, i18n and PHP 7.4 guard all clean)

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
