# CafePress – Development Plan & Status

> This file is the single source of truth for **what is done, what is in
> progress and what was actually verified**. It is updated at the end of every
> phase. Claims here are only made after running the command shown.

---

## Current completion status — CafePress 1.2.0

This section supersedes older phase snapshots below where they conflict. The 1.2.0
source and installable packages are released; all implementation phases are complete.

Latest local verification (2026-12-05, after the release, PHP 8.5.13):

| Gate | Result |
|---|---|
| `tools/qa.sh` | 259 PHP files linted; standards 209 files / 0 findings; 1253 Persian strings; 427 unit tests / 2883 assertions; accessibility 0 findings; 30 contrast pairs pass; responsive audit passes; jsdom behaviour 19/19 pass |
| `dev/wordpress-smoke.sh` | WordPress 6.7 + SQLite; 18 smoke checks pass, including WooCommerce activation guard and linked-product name/price/stock behavior |
| Package build | 17 version/archive structure checks passed when preparing 1.2.0; these are packaging checks, not the test suite |

Still unverified or blocked: real-browser visual/RTL and screen-reader review; the full
manual security checklist (concurrent HTTP reservation race, live rate-limit and
malicious upload checks); production WooCommerce/Elementor and payment integrations;
real SMTP/SMS/WhatsApp provider delivery; and the complete cross-version/database
compatibility matrix. These need a browser/staging environment, actual plugin versions,
or merchant credentials not available in this workspace. The translation catalog is
complete and automated checks pass, but independent Persian editorial review is not
recorded.

The v1.2.0 GitHub Release has direct ZIP download links in its notes, and the ZIPs
are tracked under `release/`; GitHub's release-asset upload endpoint returned EOF, so
they are not attached as native Release assets yet.

## 1. How to verify anything in this repo

The sandbox has no system PHP, so PHP runs through WebAssembly:

```bash
# one-time
mkdir -p /tmp/phpwasm && cd /tmp/phpwasm && npm init -y && npm i @php-wasm/cli
PHP="/tmp/phpwasm/node_modules/.bin/php-wasm-cli"

# syntax-lint every PHP file
bash tools/lint-php.sh

# run the unit/integration test suite (pure PHP, no WordPress needed)
$PHP tools/run-tests.php

# static standards heuristics (escaping, nonce, prepare, i18n)
$PHP tools/check-standards.php

# QA audits (Phase 9): accessibility, contrast, responsive layout
$PHP tools/check-accessibility.php --self-test
$PHP tools/check-contrast.php
$PHP tools/check-responsive.php --self-test

# behaviour pass in a real DOM (needs `npm i jsdom`); renders the previews first
node tools/check-behaviour.js

# translations: regenerate the templates, then the Persian catalogues
$PHP tools/make-pot.php            # writes */languages/*.pot from the source
$PHP tools/build-fa.php            # writes the fa_IR .po files
$PHP tools/po2mo.php cafe-core/languages/cafe-core-fa_IR.po
$PHP tools/po2mo.php cafepress/languages/fa_IR.po
$PHP tools/check-i18n.php          # placeholders, plurals, newlines
$PHP tools/build-fa.php --check    # the committed .po matches the source

# everything above, one command
bash tools/qa.sh

# preview the public menu as a static page (no WordPress needed)
$PHP dev/render-menu-preview.php   # writes dev/menu-preview/index.html

# boot a real WordPress + SQLite and run integration tests   (still pending)
bash dev/wordpress-smoke.sh
```

`tools/lint-php.sh` prints a summary line such as
`OK: 104 files linted, 0 errors`.

---

## 2. Conventions (binding for all phases)

### PHP
* **PHP 7.4 syntax only.** No typed properties, no `match`, no named arguments,
  no constructor promotion, no `str_contains`, no union types, no enums, no
  `readonly`, no first-class callable syntax.
* `declare(strict_types=1);` at the top of every PHP file that contains only
  class declarations/statements. (Templates that emit HTML also use it — it only
  affects function calls, not output.)
* One class per file, file name === class name, PSR-4 path mapping.
* Final classes unless designed for extension; `private` by default, `protected`
  for template hooks, `public` only for the documented API.
* Type hints + return types on every method. `array` / `?Type` where relevant.
  Docblocks with `@param`, `@return`, `@throws` for anything non-obvious.
* No `echo` inside service classes. Rendering goes through `Helpers\View`.
* No direct `$_POST`/`$_GET` access outside `Helpers\Input`.

### Naming
| Thing | Pattern | Example |
|---|---|---|
| Hook | `cafecore/{module}/{event}` | `cafecore/reservation/created` |
| Filter | `cafecore/{area}/{thing}` | `cafecore/pricing/option_delta` |
| Option | `cafecore_{module}_...` | `cafecore_settings` |
| Cron | `cafecore_{task}` | `cafecore_cleanup_logs` |
| Nonce | `cafecore_{screen}_{action}` | `cafecore_reservation_save` |
| Cap | `cafecore_{manage,x}` | `cafecore_manage_reservations` |
| CSS var | `--cp-{token}` | `--cp-color-primary` |
| CSS class | `cp-{block}__{elem}--{mod}` (BEM) | `cp-card__media--ratio` |

### Security checklist for every write path
1. Capability check first (`current_user_can`), then nonce.
2. `wp_unslash` → `sanitize_*` → validate → only then persist.
3. Escape at output, always (`esc_html`/`esc_attr`/`esc_url`/`wp_kses_post`).
4. All SQL through `$wpdb->prepare` inside repositories.
5. REST/AJAX return `WP_Error` with correct HTTP status, never a raw `false`.
6. Prices/availability recomputed server-side; client values are hints only.

### Theme
* Presentation only. Using `add_theme_support`, `register_nav_menus`,
  Customizer and templates. Never `register_post_type`, never business options.
* Every template escapes; every string translated with `cafepress`.
* All front-end assets enqueued conditionally and versioned by filemtime in dev
  / `CAFEPRESS_VERSION` in production.

---

## 3. Phase plan & status

Legend: ✅ done & verified · 🟡 in progress · ⬜ not started

### Phase 0 — Discovery & Architecture
| Item | Status | Evidence |
|---|---|---|
| Repo/environment audit (no files overwritten) | ✅ | `git status` clean, only `README.md` existed |
| PHP runtime provisioned for verification | ✅ | `php -v` → 8.5.13 (php-wasm) |
| Architecture document | ✅ | `docs/architecture.md` |
| Data model & DDL plan | ✅ | `docs/database.md` |
| Dependency list | ✅ | `docs/architecture.md §3, §9` + `docs/installation.md` |
| Risk register & open questions | ✅ | `docs/architecture.md §12` (R1–R12) |
| Executable plan | ✅ | this file |

### Phase 1 — Core foundation (plugin + theme skeleton) — ✅ done
| Item | Status | Files |
|---|---|---|
| PSR-4 autoloader (no Composer at runtime) | ✅ | `cafe-core/includes/Autoloader.php` |
| Plugin kernel + service container | ✅ | `Core/Plugin.php`, `Core/Container.php` |
| Requirements guard (PHP/WP/mbstring, soft WC/EL detection) | ✅ | `Core/Requirements.php` |
| Activation / deactivation / cron registry | ✅ | `Core/Activator.php`, `Core/Deactivator.php`, `Core/Cron.php` |
| Database migration v1.0.0 (6 tables, dbDelta, version option, error surfacing) | ✅ | `Core/Migrator.php`, `Database/Tables.php` |
| Capabilities (6 granular caps + roles) | ✅ | `Core/Capabilities.php` |
| Settings schema (9 sections, whitelist sanitizer, secrets, weekly hours) | ✅ | `Core/Schema.php`, `Core/Settings.php` |
| Admin menu (14 sub-screens) + dashboard + settings UI + 5-step wizard | ✅ | `Admin/*`, `templates/admin/*` |
| Request plumbing (single superglobal reader) | ✅ | `Helpers/Input.php` |
| Helpers: Arr, Str, Numbers, Jalali, Sanitizer, View, Pages | ✅ | `includes/Helpers/*` |
| Admin CSS/JS (media picker, RTL, no jQuery) | ✅ | `assets/css/admin.css`, `assets/js/admin.js` |
| Uninstall policy (keeps data by default) | ✅ | `uninstall.php` |
| Theme bootstrap, supports, assets, template tags | ✅ | `cafepress/functions.php`, `inc/*` |
| Design tokens + base/layout/components/RTL/editor CSS | ✅ | `cafepress/assets/css/*` |
| theme.json mirroring the tokens | ✅ | `cafepress/theme.json` |
| Templates: header, footer, index, page, single, archive, search, 404, front, comments, full-width | ✅ | `cafepress/*.php` |
| Mobile navigation (vanilla, accessible) | ✅ | `assets/js/navigation.js` |
| Screenshot 1200×900 | ✅ | `cafepress/screenshot.png` |
| Unit tests for Phase 1 logic | ✅ | `cafe-core/tests/unit/*.php` (47 tests) |

### Phase 2 — Cafe management — ✅ done
| Item | Status | Files |
|---|---|---|
| Product post type `cp_menu_item` (REST `menu-items`, rewrite `menu-item`, own caps) | ✅ | `Products/ProductPostType.php` |
| 17 product meta keys with typed sanitizers + availability | ✅ | `Products/ProductMeta.php` |
| Option-group model: preset + snapshot, clamps, dedup, single default | ✅ | `Products/OptionGroup.php` |
| Price authority: sale windows, option deltas, quantity, itemised result | ✅ | `Products/PriceResolver.php` |
| Product editor: 6 meta boxes, group editor (JS clone/preset), gallery, list columns/filters/duplicate | ✅ | `Products/ProductMetaBoxes.php`, `Products/ProductDuplicator.php`, `templates/admin/*`, `assets/js/product-editor.js` |
| Option-group preset CRUD + AJAX endpoint | ✅ | `Admin/OptionGroupsPage.php`, `templates/admin/option-groups.php` |
| Weekly hours screen + exceptions CRUD | ✅ | `Admin/HoursPage.php`, `templates/admin/hours.php` |
| Business info screen (general + contact on one page, no tabs) | ✅ | `Admin/SettingsPage.php`, `templates/admin/settings-page.php` |
| Hours engine (open/closed, windows, slots, buffers) | ✅ | `Options/OpeningHours.php` |
| Special-hours table CRUD with request cache | ✅ | `Options/SpecialHours.php` |
| Categories + tags taxonomies (image, icon, colour, sort meta) | ✅ | `Menu/CategoryTaxonomy.php`, `Menu/MenuTagTaxonomy.php` |
| Capability bridge (`map_meta_cap`) so one capability governs products | ✅ | `Core/PostTypeCaps.php` |
| Reusable media + gallery field | ✅ | `Admin/Fields/ImageField.php` |
| Tests: pricing, option sanitizer, meta, hours, wiring, handlers, templates | ✅ | `cafe-core/tests/unit/*.php` (82 new tests) |

**Notes / deliberate limits**

- Product images use the featured image plus a gallery meta field; WordPress media
  modal is reused instead of a bespoke uploader.
- `ProductMeta::is_available()` is the single "can I sell this" predicate; it returns
  `false` for anything that is not a `cp_menu_item`.
- Form handlers end with `Admin::finish()`. In production it redirects and exits; in
  the test suite it throws `Core\RedirectSignal`, which is the only way to test a
  handler without killing the runner.

### Phase 3 — Digital menu
✅ done (`Frontend\Menu`, `QR\{Encoder,QrTables,ReedSolomon,Svg,Png,QrCode,Redirect}`,
`templates/{menu,page-menu}.php`, `assets/{css/frontend.css,js/menu.js}`,
`Admin\QrPage`): server-rendered public menu with progressive JS (category filter,
search, sort, pagination, detail dialog), pure-PHP QR encoder, PNG/SVG downloads
and the stable `?cafecore_qr={token}` 302. The menu page is provisioned on
activation with its companion template. Preview a menu look without WordPress:
`php dev/render-menu-preview.php`. The WordPress integration smoke is now implemented
and has passed (18 checks on WordPress 6.7 + SQLite); browser automation and visual
review remain outstanding.

### Phase 4 — WooCommerce integration  ✅ implemented; real-plugin checkout unverified
Cafe Core requires WooCommerce and a CafePress menu item can be explicitly linked
to a published **simple** WooCommerce product. The linked product supplies its
name, description, price, stock and image; CafePress retains categories, option
groups and allergen details. This is selective linking, not automatic import or
creation of hidden mirror products. Variable products are not supported.

The local integration smoke uses a controlled WooCommerce stand-in and verifies
the dependency guard plus linked name/price/stock behavior; it does not prove real
WooCommerce checkout, gateway, or order lifecycle interoperability.

Shipped: `Integrations\ProductBridge` (menu item ⇄ linked WooCommerce product,
`_cp_wc_product_id` / `_cp_menu_item_id`);
`Integrations\WooCommerce` (cart item data, line-item meta, delivery fee,
checkout guard, status registration, post-checkout handoff);
`Orders\CartLine` + `Orders\Cart` (server-priced, session-backed cart);
`Orders\ServiceType` (dine-in / pickup / delivery, fee, minimum, validation);
`Orders\OrderStatus` (received → preparing → ready → completed/cancelled with a
transition table); `Orders\CheckoutRequest`, `Orders\PlaceOrder`,
`Orders\CartEndpoint`, `Frontend\Checkout`, `templates/checkout.php`,
`templates/page-checkout.php` (provisioned `order` page, only with a shop);
`Admin\OrdersPage` + `templates/admin/orders.php` (kitchen view, status buttons);
`templates/admin/invoice.php` (print view) with `Orders\OrderSummary`
(plain-text invoice + WhatsApp order link, also used by the menu);
`assets/js/order.js` (progressive enhancement of the add-to-order form).

Deliberately **not** done in this phase:
- No payment gateway of its own: the order is created and marked `cp-received`;
  money is still WooCommerce's (the shop checkout remains reachable as an
  alternative path and is linked from the screen when available).
- No kitchen printer integration, no sound alert on a new order.
- No customer "track my order" page (`Pages` still has `tracking` as `ready =>
  false`); the receipt is WooCommerce's order-received page.
- The local WordPress smoke test uses a controlled WooCommerce stand-in to check
  the activation requirement and linked-product name/price/stock path. A live
  WooCommerce checkout and payment method still need a real-site/browser pass.

### Phase 5 — Reservations  ✅ done
| Item | Status | Files |
|---|---|---|
| Table CRUD (name, code, seats, zone, order, on/off) | ✅ | `Reservations/TableRepository.php`, `Admin/TablesPage.php`, `templates/admin/tables.php` |
| Availability engine (hours, exceptions, closed days, window, notice, party cap) | ✅ | `Reservations/Rules.php` |
| Capacity + turn window + smallest-fit table assignment | ✅ | `Reservations/Availability.php` |
| Booking flow with slot lock, post-insert verify, unique-key fallback | ✅ | `Reservations/Bookings.php` |
| Status machine (pending → confirmed → seated → completed, cancel, no-show) | ✅ | `Reservations/ReservationStatus.php` |
| Guest self-service by token (view + cancel) | ✅ | `Frontend/Reservations.php` |
| Public booking page (provisioned `reservations`) | ✅ | `templates/reservations.php`, `templates/page-reservations.php` |
| Admin day sheet + list + phone booking | ✅ | `Admin/ReservationsPage.php`, `templates/admin/reservations.php` |
| Day grid builder (pure, reusable) | ✅ | `Reservations/Calendar.php` |
| Slot re-filtering script | ✅ | `assets/js/reservations.js` |
| Styles (public + admin) | ✅ | `assets/css/frontend.css`, `assets/css/admin.css` |
| Preview renderer (no WordPress) | ✅ | `dev/render-reservations-preview.php` |
| Tests (policy, capacity, flow, handlers, rendering) | ✅ | `cafe-core/tests/unit/ReservationsTest.php` (52) |

Shipped: `Reservations\TableRepository` + `Admin\TablesPage` +
`templates/admin/tables.php` (table CRUD: name, code, seats 1–50, zone, order,
on/off; a deleted table keeps its bookings and loses only the reference);
`Reservations\Rules` + `Reservations\Availability` (pure policy: opening hours,
special hours, closed weekdays, booking window, minimum notice, party cap,
seats-per-slot cap, **turn window** 18:00 → 19:30, smallest-fitting-table
assignment, three distinct refusal codes); `Reservations\Bookings` (validate →
slot lock → insert → verify, with a 10 s `add_option()` lock and a post-insert
re-read so a racing request cannot double-book a table even when the lock is
ignored); `Reservations\ReservationStatus` (transition table); public
`Frontend\Reservations` + `[cafecore_reservation_form]` +
`templates/{reservations,page-reservations}.php` (provisioned `reservations` page,
tokenised guest lookup and self-cancel); `assets/js/reservations.js` (local slot
re-filtering, submit guard); `Admin\ReservationsPage` +
`templates/admin/reservations.php` (day strip, slots × tables day sheet, seats vs
cap, status buttons, move form, phone booking); `assets/css/{frontend,admin}.css`;
`cafe-core/tests/unit/ReservationsTest.php` (52 tests, 253 assertions, including the
real public/admin handlers: nonce, capability, booking, self-cancel, illegal move).
Preview the screens without WordPress: `php dev/render-reservations-preview.php`
(writes `booking.html`, `admin-reservations.html`, `admin-tables.html`).

Deliberately **not** done in this phase:
- No email/SMS/WhatsApp notification on a new booking — `cafecore_notifications_log`
  and the channels are Phase 8; the event hooks (`cafecore/reservation/created`,
  `/rescheduled`, `/status`) are already fired and only need subscribers.
- `cafecore_reservation_slots` is **not** used as a cache: capacity is counted
  live from `cafecore_reservations` on every check. The table exists (created by
  the migrator) but nothing writes it, so there is no stale-counter bug to fix;
  a denormalised counter is only worth adding if a real site shows the count
  query is hot.
- No drag-and-drop on the day sheet, no multi-day view, no waitlist.
- No REST endpoints yet (`includes/REST/` is still empty); the screens post to
  `admin-post.php` and the public form to `admin-post.php` with a nonce.
- No reminder for guests who forgot; no "table ready" flow.
- The current WordPress + SQLite smoke passes, but SQL behavior against MySQL and
  the race path under concurrent HTTP requests have not been verified; this remains
  a staging/manual check.

### Phase 6 — Elementor  ✅ done
| Item | Status | Files |
|---|---|---|
| Widget base (dual-mode: real `Widget_Base` or inert stub) | ✅ | `Elementor/BaseWidget.php` |
| Guarded Elementor access, category, registration, assets | ✅ | `Elementor/ElementorSupport.php`, `Elementor/Assets.php` |
| Data layer for widgets (no Elementor imports) | ✅ | `Elementor/Data.php` |
| 18 widgets in the `cafecore` category | ✅ | `Elementor/Widgets/*.php` (18) |
| Widget templates (theme-overridable) | ✅ | `templates/elementor/*.php` (15) + `partials/heading.php` |
| Dynamic tags (11, one group) | ✅ | `Elementor/DynamicTags/*.php` (13 incl. bases) |
| Module + hook wiring | ✅ | `Elementor/ElementorModule.php`, `Core/Plugin.php` |
| Widget stylesheet | ✅ | `assets/css/elementor.css` |
| Gallery lightbox + notice dismissal | ✅ | `assets/js/elementor.js` |
| Preview renderer (no WordPress) | ✅ | `dev/render-elementor-preview.php` |
| Tests (registration, rendering, degradation, controls) | ✅ | `cafe-core/tests/unit/ElementorTest.php` (37), `cafe-core/tests/elementor-shim.php` |

Shipped: `Elementor\ElementorSupport` (the only class that names Elementor: version
floor `3.5.0`, `elementor/widgets/register`, `elementor/elements/categories_registered`,
`elementor/frontend/after_register_styles`, a registered style handle that depends on
the shortcode bundle); `Elementor\BaseWidget` declared twice inside a
`class_exists('\Elementor\Widget_Base')` guard so the widget files never fatal on a
site without the builder; `Elementor\Data` (items, categories, hours, business card,
map link, socials, logo, gallery ids, testimonials, price rows — zero Elementor
imports, so it is unit-testable); 18 `Elementor\Widgets\*` classes and 15 templates
whose empty states explain the fix to the owner and print nothing for a guest;
`Elementor\DynamicTags\{BaseTag,UrlTag}` + 11 tags in one `cafecore` group;
`Elementor\ElementorModule`; `assets/css/elementor.css`; `assets/js/elementor.js`
(lightbox with focus trap + arrow keys + escape, `sessionStorage` notice dismissal,
editor re-init, no jQuery, no build step); `dev/render-elementor-preview.php` (18
widgets → one HTML file with the real CSS); `cafe-core/tests/elementor-shim.php` +
`cafe-core/tests/unit/ElementorTest.php` (37 tests, 513 assertions).

Deliberately **not** done in this phase:
- **No JS map widget.** A key-less Google/OSM embed is a grey box or a cookie the
  guest did not ask for; the Location widget is a styled address card that opens the
  guest's own maps app (`Data::map_link()`), and it ships no iframe.
- **No fake contact form.** The Contact widget renders the message form only when
  `admin_post_(nopriv_)cafecore_contact_message` actually has a handler (Phase 8);
  until then it shows phone/WhatsApp/email. A form that thanks the guest for a message
  nobody receives is worse than no form.
- **No third-party QR image.** The QR widget renders the plugin's own `QR\Encoder` +
  `QR\Svg` inline, so nothing leaks to a QR service and nothing breaks offline.
- No Elementor **Pro** features (posts/widget loops, forms, popups), no Theme Builder
  header/footer templates (that is Phase 7's job), no per-widget custom CSS UI beyond
  the shared colour/typography/spacing controls.
- Not exercised against a **live Elementor install** (`dev/wordpress-smoke.sh` is still
  a stub): the API surface was verified against Elementor 3.25.0 source and is pinned
  by tests against a shim, but "renders correctly inside the real editor" is a claim
  this phase cannot make yet.

### Phase 7 — Theme  ✅ done
| Item | Status | Files |
|---|---|---|
| Every provisioned page is real (`gallery`, `contact`, `tracking`) | ✅ | `Frontend/{Gallery,Contact,Tracking}.php`, `templates/{gallery,contact,tracking}.php` |
| `Pages::definitions()` no longer has a `ready => false` entry | ✅ | `Helpers/Pages.php` |
| Gallery photo list (every stored shape) | ✅ | `Helpers/Media.php` |
| Header split into overridable parts | ✅ | `template-parts/header/{site-branding,navigation,actions}.php` |
| Front-page sections (featured, hours, reservation CTA) | ✅ | `template-parts/sections/*.php`, `inc/sections.php` |
| Footer: social profiles, business info | ✅ | `template-parts/footer/business-info.php` |
| Customizer (colours, radius, width, header) | ✅ | `cafepress/inc/customizer.php`, `assets/js/customize-preview.js` |
| WooCommerce templates | ✅ | `cafepress/woocommerce/{archive-product,single-product,cart/cart,checkout/form-checkout,myaccount/my-account}.php` |
| Shop stylesheet, loaded only with WooCommerce | ✅ | `cafepress/assets/css/shop.css` |
| 3 demo presets + idempotent installer | ✅ | `Demo/Presets.php`, `Demo/Installer.php` |
| Demo admin screen (dry-run preview) | ✅ | `Admin/DemoPage.php`, `templates/admin/demo.php` |
| Wizard's last step installs a preset | ✅ | `Admin/Wizard.php`, `templates/admin/wizard.php` |
| WordPress smoke test (no longer a stub) | ✅ | `dev/wordpress-smoke.sh` |
| Tests | ✅ | `tests/unit/{DemoTest,Phase7Test}.php` (19) |

Shipped: `Frontend\Gallery` (`[cafecore_gallery]` — a plain `<a>` grid to the full
file, lightbox on top, empty state that says where to add photos), `Frontend\Contact`
(`[cafecore_contact_form]` — honeypot, nonce, `wp_mail()` to the public address,
`cafecore/contact/handled` filter so Phase 8 can take the message over, and the phone
number/address/hours rendered next to the form so a broken mail server is not a dead
end), `Frontend\Tracking` (`[cafecore_order_tracking]` — order number **and** phone
must match, normalised through `Sanitizer::phone()`, Persian digits accepted, four-step
timeline where a cancelled order is never shown as half-delivered); `Helpers\Media`
(ids from string/array/picker shapes, drops deleted attachments); the theme's
`inc/customizer.php` (panel with colours, radius, content width, sticky header,
open-status toggle — every value writes a CSS custom property, so nothing can break the
layout) and `inc/sections.php` + three section parts; five WooCommerce templates that
reuse WooCommerce's own hooks and loop parts, with `shop.css` doing the visual work so
the overrides are an enhancement rather than a requirement.

Deliberately **not** done in this phase:
- **No third-party map iframe** (unchanged from Phase 6) and no cookie banner.
- **No message store.** The contact form mails; storing messages in a table nobody
  opens would be worse. Phase 8 owns notifications and will own the log.
- **No order tracking without a matching phone.** An order id alone is guessable.
- **Exercised on a live WordPress.** `dev/wordpress-smoke.sh` boots a real WP 6.7
  with the SQLite drop-in (fetched from `codeload.github.com`, because wordpress.org
  is filtered here), activates the plugin and theme, installs the demo preset twice,
  checks the tables, the cron, a real dispatch and both admin screens, then requests
  every provisioned page and asserts it renders its own content. It reports
  `17 passed, 0 failed` with 47 PHP assertions inside it. It is what found the three
  Phase 9 defects: unloaded `Admin`/`Frontend` modules, the swallowed contact
  message, and the empty-recipient fallback. No browser is involved, so paint and
  JavaScript layout are still covered only by jsdom.

### Phase 8 — Notifications & integrations  ✅ done
| Item | Status | Files |
|---|---|---|
| Event object (two audiences, SMS-safe text, fingerprint) | ✅ | `Notifications/Event.php` |
| Channel contract | ✅ | `Notifications/Channels/Channel.php` |
| Admin notice channel (stored, dismissible, expiring) | ✅ | `Notifications/Channels/AdminChannel.php` |
| Email channel (`wp_mail`, SPF-safe From, guest Reply-To) | ✅ | `Notifications/Channels/EmailChannel.php` |
| SMS channel (Kavenegar / Ghasedak / MelliPayamak) | ✅ | `Notifications/Channels/SmsChannel.php` |
| WhatsApp channel (link mode by default, Cloud API on request) | ✅ | `Notifications/Channels/WhatsAppChannel.php` |
| Dispatcher (four gates, per-channel log, error containment) | ✅ | `Notifications/Dispatcher.php` |
| Log repository (masked recipients, duplicate window, counts) | ✅ | `Notifications/Log.php` |
| Retry queue + five-minute cron job | ✅ | `Notifications/Retry.php`, `Core/Cron.php` |
| Event handlers (reservations, orders, contact form) | ✅ | `Notifications/Notifier.php` |
| wp-admin notice renderer | ✅ | `Notifications/AdminNotices.php` |
| Admin screen: channel health, test send, log, retry now | ✅ | `Admin/NotificationsPage.php`, `templates/admin/notifications.php` |
| Module + kernel wiring | ✅ | `Notifications/NotificationsModule.php`, `Core/Plugin.php` |
| Tests | ✅ | `tests/unit/NotificationsTest.php` (39) |

Shipped: `Notifications\Event` (a plain value object with two audiences — `admin`
and `customer` — a link block, a body that flattens to plain text, and a
fingerprint that deliberately ignores the person's *name* so a retyped confirmation
is still recognised as the same message); four channels behind one
`Channels\Channel` interface; `Notifications\Dispatcher` with four independent
gates (event on? channel on? can this channel deliver? was it just sent?) where
**every** path ends in a log row, including the ones that sent nothing;
`Notifications\Log` (one row per attempt, recipient masked, payload stored as a
hash rather than as text); `Notifications\Retry` (a 15-minute option queue plus a
five-minute cron job, three attempts, then given up on); `Notifications\Notifier`
which is the only class that knows what a sentence about a booking or an order
says; `Notifications\AdminNotices` which draws the admin channel's notices on every
wp-admin screen for a user who can act on them; and an admin screen
(`CafePress → Notifications`) that reports channel health before the owner wonders,
sends a test message on demand, lists the last 50 attempts with the reason nothing
went out, and runs a retry pass.

Deliberately **not** done in this phase:
- **No third-party delivery library.** Every channel is `wp_mail()` or
  `wp_remote_request()`; the plugin never opens a socket, never bundles an SDK and
  never stores a provider's credentials anywhere but the settings option.
- **No queue table.** The retry queue is an option with a 15-minute life. A cafe
  takes tens of bookings a day, not thousands; a table plus a worker would be
  infrastructure the product does not need, and a message that is still worth
  sending 15 minutes later is almost never worth sending.
- **No automatic WhatsApp by default.** Link mode is the default because
  business-initiated messages need an approved template and a verified number;
  a plugin that quietly tries anyway gets the cafe's number restricted.
- **No payload in the log.** The log keeps a hash, so a retry cannot be rebuilt
  from it — that is why the queue exists separately. The alternative (guests'
  phone numbers and messages in a database table for 90 days) is worse.
- **Not exercised against real SMTP/provider accounts** in this sandbox: the
  channel contracts, the request shapes, the error parsing and the retry path are
  covered by unit tests against a `wp_mail()`/`wp_remote_request()` stub, and the
  live provider handshake remains a Phase 9 checklist item.

### Phase 9 — QA  ✅ automated gates pass; real-world checks remain
| Item | Status | Latest evidence |
|---|---|---|
| Full lint | ✅ | `OK: 259 files linted, 0 errors` (2026-12-05) |
| Standards audit | ✅ | `209 files, 5 rule groups, 0 findings` |
| Unit suite | ✅ | `427 passed, 0 failed, 2883 assertions` |
| Translation audit | ✅ | 1253 strings, complete and current |
| Accessibility / contrast / responsive audits | ✅ | 9 screens / 0 findings; 30 pairs pass; 3186 declarations, no forced overflow at 320px |
| Behaviour pass (jsdom) | ✅ | 19 passed, 0 failed |
| WordPress integration smoke | ✅ | WordPress 6.7 + SQLite; `Smoke result: 18 passed, 0 failed` |
| CI matrix | ✅ historical | PHP 7.4/8.1/8.3/8.5, jsdom and WordPress smoke previously green; not rerun in this turn |
| Real browser / visual RTL / screen reader | ⬜ | Needs browser and human review; jsdom does not prove visual layout |
| Production WC/Elementor/provider integrations | ⬜ | Needs real plugin versions and merchant/provider accounts |
| Manual security checklist | 🟡 partial | concurrent HTTP race, live rate limit, malicious image upload still require staging |
| Full compatibility matrix | ⬜ | WP/WC/Elementor/MySQL/MariaDB combinations not all exercised |

Shipped: four executable audits (`tools/check-accessibility.php`,
`tools/check-contrast.php`, `tools/check-responsive.php`,
`tools/check-behaviour.js`), a single runner (`tools/qa.sh`) that runs lint,
standards, the suite and all four audits in one command, a CI workflow with a real
PHP version matrix, and `Phase9Test` (11 tests) that keeps the colour tokens, the
focus rings, the uninstall cleanup and the cart throttle from regressing.

The QA pass found and fixed seven defects rather than decorating the build:

1. **Focus rings were removed from every text input** (`outline: none` with no
   replacement) — a keyboard user could not see the field they were on.
2. **The palette failed WCAG AA**: white on the primary colour was 3.27:1 and links
   on cream 4.03:1. Terracotta and sage were darkened across `tokens.css`,
   `theme.json`, `inc/assets.php`, the editor CSS and the category-colour default;
   `Phase9Test` asserts theme and plugin agree.
3. **The active menu category used white text on an owner-chosen colour** — now ink
   on a 16% tint of that colour.
4. **The product dialog was unnamed, had no `role`, and dropped focus on close.**
5. **The public cart endpoint had no throttle** while every other public writer did.
6. **The checkout form was unsubmittable without saying why** — six live inputs and
   no button when the order endpoint cannot accept the order. Now a disabled
   fieldset plus the existing status message, and rule A10 enforces the pattern.
7. **The shared JS advertised a REST API that does not exist** (`cafecore.api` +
   a `wp_rest` nonce for a namespace the plugin never registers). Removed.

The table above is the current status. Historical CI and phase notes remain below
as evidence of earlier runs; they should not be read as the current gate counts.

### Phase 10 — Release ✅ done for 1.2.0
Version metadata, changelog, Persian release notes, reproducible installable ZIPs,
checksums, manifest, tag `v1.2.0` and GitHub Release are published. The ZIPs are
linked in the release notes but are not native GitHub Release assets because the
upload endpoint returned EOF. See the current completion status above.

---

## 4. Dependency inventory

| Dependency | Ship in ZIP? | Why |
|---|---|---|
| WordPress ≥ 6.0 | no | platform |
| WooCommerce ≥ 7.0 | **required** | must be installed and active before activating Cafe Core or CafePress; linked menu items use published simple products |
| Elementor ≥ 3.5 | **optional** | widgets gate on `did_action('elementor/loaded')` |
| PHP ≥ 7.4 | no | platform |
| Composer | no (dev only) | autoloader is bundled |
| npm / Node | no | no build step |
| QR encoder | bundled, original code | no external service |
| Google Fonts | **not used by default** | privacy + performance; optional local font upload in Phase 7 |
| Google Maps | optional | only if an API key is entered; otherwise a static link (documented) |
| Iranian payment gateways | no | external plugins; documented + test gateway shipped |
| SMS providers | no | adapters only; require merchant API key |
| WhatsApp Business API | no | requires Meta approval; link mode works without it |

---

## 5. Definition of done (per phase)

1. Code written and `php -l` clean.
2. Phase tests written and green (`tools/run-tests.php`).
3. `tools/check-standards.php` shows no new findings.
4. Docs updated (`docs/*.md`, this status table).
5. `docs/testing.md` has the real command output pasted in.
