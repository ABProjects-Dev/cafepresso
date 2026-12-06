# CafePress – Testing Strategy & Evidence Log

> Rule of this document: **no test is reported as passing unless the command was
> actually executed and its output reviewed.** Everything not executed is listed
> under "Not executed yet" with the reason.

---

## Current verification status — 2026-12-05

This addendum supersedes older "not executed yet" snapshots below when they
conflict. After the user requested completion of remaining work, `tools/qa.sh`
was run with jsdom installed: 259 PHP files linted, standards audit 209 files / 0
findings, translations 1253/1253, unit suite 427 passed / 2883 assertions, the
accessibility/contrast/responsive audits passed, and behaviour tests passed 19/19.
The WordPress 6.7 + SQLite smoke also completed: 18 passed, 0 failed. CI was not
triggered again during this follow-up.

Still not executed: real browser screenshots/visual RTL and screen-reader checks;
full manual security items (concurrent HTTP race, live contact-form rate limit,
malicious upload); real WooCommerce/Elementor checkout/plugin interoperability;
real provider delivery; and the complete platform compatibility matrix. These
require a browser or staging instance, real plugin versions, or merchant credentials.

## 1. Test pyramid for this product

| Level | Tool | Runs where | Scope |
|---|---|---|---|
| L0 Syntax | `php -l` on every file | sandbox | parse errors, 7.4 compatibility is enforced by a tokenizer check (see §3) |
| L1 Unit | `tools/run-tests.php` (own runner) | sandbox | pricing, discounts, option validation, capacity math, Jalali conversion, numerals, QR encoding matrix, sanitizer |
| L2 Static audit | `tools/check-standards.php` | sandbox | unescaped output heuristics, missing nonce, `$wpdb->query` without `prepare`, i18n text-domain mistakes, `$_POST` direct access |
| L2b Accessibility | `tools/check-accessibility.php` | sandbox | missing labels/alt text, unassociated controls, heading order, duplicate ids, unnamed interactive elements, positive tabindex, dialog names, RTL-blind markup (`dir="rtl"`, `align=`); has a `--self-test` that proves each rule fires |
| L2c Contrast | `tools/check-contrast.php` | sandbox | WCAG 2.1 AA on the design tokens: 30 real colour pairs, measured, not eyeballed |
| L2d Responsive | `tools/check-responsive.php` | sandbox | fixed widths, unbreakable min-widths, shrinking grids and `nowrap` at the 320px floor; `--self-test` proves the four rules fire |
| L2e Behaviour | `tools/check-behaviour.js` (jsdom) | dev machine / CI | the real `menu.js`, `order.js`, `reservations.js` in a real DOM: search, sort, pagination, dialog open/Escape/focus return, party-size slot filtering, no-slot submit message |
| L3 WordPress integration | `dev/wordpress-smoke.sh` (WP 6.7 + SQLite drop-in, fetched from codeload.github.com) | **run in this sandbox 2026-12-05: 17/17 HTTP, 47/47 PHP**; also wired as `wordpress.json`-style CI job | plugin activation, CPT/taxonomy registration, migrations, REST endpoints, template rendering |
| L4 Browser | manual + Playwright scripted (still not wired) | sandbox browser | RTL, mobile/tablet/desktop layouts, forms, cart, menu app |
| L5 Security | manual scripted list (§5) | dev/staging | IDOR, CSRF, XSS, SQLi, price tampering, rate limiting |
| L6 Compatibility | matrix run by maintainers | staging | WP 6.0/6.4/6.7 × PHP 7.4/8.1/8.3 × WC 7/8/9 × EL 3.5/3.25 |

Unit tests are **plain PHP** (no PHPUnit dependency in the ZIP); the runner uses
PHPUnit-compatible assertions so the same test files can be executed by real
PHPUnit in CI later. See `docs/development.md §1` for the exact commands.

---

## 2. What each module must be tested for

| Module | Mandatory unit tests |
|---|---|
| `Products\PriceResolver` | base price; sale price with/without schedule; single-select delta; multi-select delta + min/max; required group missing → error; out-of-stock → error; negative deltas rejected; float rounding to 4 dp; currency-agnostic |
| `Products\OptionValidator` | unknown option id, option from another group, too many selections, disabled option, duplicate selections |
| `Reservations\Availability` | closed weekday, special closed date, before open, after close, inside turn window, party > table capacity, party > max party, notice too short, max days ahead, daily capacity, table already booked at slot, overlapping slot math |
| `Reservations\Repository` | duplicate-key → `SlotUnavailable` exception; advisory lock released on error (try/finally) |
| `QR\Encoder` | byte/numeric/alphanumeric mode selection, version selection, known output vectors for fixed input (golden files), PNG and SVG writers |
| `Helpers\Jalali` | leap years, 1 Farvardin 1400/1403, 1404 (year of this sandbox), round-trip Gregorian↔Jalali, month lengths |
| `Helpers\Numbers` | Persian digit mapping, thousands separator, negative numbers, decimals |
| `Helpers\Sanitizer` | phone normalization (IR formats `+98`, `0098`, `09…`), email, hex color, date/time, integer ranges |
| `Notifications\Dispatcher` | event → enabled channels only; adapter failure logged, not fatal; no duplicate send in same request |
| `Settings\Schema` | unknown keys dropped, defaults filled, invalid type rejected, reset to defaults |

Integration tests (L3) must cover: activation, migration idempotency (run twice),
CPT/taxonomy registration, option group snapshot semantics, WC product bridge,
cart line meta, custom order status transitions, REST nonce rejection without
`X-WP-Nonce`, QR redirect resolving a valid token and 404 on an invalid one.

---

## 3. PHP 7.4 compatibility guard

The sandbox interpreter is PHP 8.5, so "it runs here" does **not** prove "it runs
on PHP 7.4". `tools/check-standards.php` therefore also scans with
`token_get_all()` for constructs that do not exist in 7.4:

`readonly`, `enum`, `match (`, `?->`, `str_contains(`, `str_starts_with(`,
`str_ends_with(`, typed properties (`public int $x`), constructor promotion
(`public function __construct(private `), named arguments, `#[\Attribute]`,
union types in signatures, `never` return type, first-class callable `(...)`.

Any hit fails the check. This is a static guarantee, not a runtime accident.

---

## 4. Evidence log

### 2026-12-05 — Phase 0 (discovery & documentation)

| Command | Result |
|---|---|
| `git status --short` | `?? docs/` — clean baseline before Phase 0 docs, only `README.md` tracked |
| `php -v` (`@php-wasm/cli` 3.1.67) | `PHP 8.5.13 (cli) (built: Nov 25 2026) (NTS)` |
| `print_r(get_loaded_extensions())` | contains `sqlite3 pdo_sqlite mysqli mbstring gd zip tokenizer dom openssl curl imagick` |
| `apt-get update` | **failed** — Debian mirrors unreachable from sandbox (documented, no system PHP possible) |
| `curl -I https://objects.githubusercontent.com` | **failed** — GitHub release binaries blocked |
| `npm i @php-wasm/cli` | OK, 50 packages |
| `PHP_BIN=…/php-wasm-cli bash tools/lint-php.sh` | `PHP: 8.5.13` → `OK: 2 files linted, 0 errors` (the 2 files are the dev tools themselves) |
| `php tools/run-tests.php` | `No tests discovered yet` + `This runner is ready` — exit 0 (expected: no product code yet) |
| `php tools/check-standards.php` | `No product PHP files yet` — exit 0 (expected: `cafepress/` and `cafe-core/` are still empty) |

> The three verification commands now **exist and execute**, so every later phase
> only has to add code and re-run them. They were run against the dev tools
> themselves, which is why the file counts are 2 / 0 / 0 and not a fake "all green".

**Conclusion for Phase 0:** the deliverables are documentation plus three
executable dev tools (`tools/lint-php.sh`, `tools/run-tests.php`,
`tools/check-standards.php`). The docs were reviewed for internal consistency
(compatibility table, table list and option schema agree with
`architecture.md`). **No functional claim is made about the product itself**,
because it has no source code yet.

### Not executed yet (and why)

| Item | Why |
|---|---|
| Any PHP lint/test | no PHP source written yet (Phase 1 onward) |
| WordPress boot | requires WP core download; attempted in Phase 3 with the SQLite drop-in |
| WooCommerce / Elementor integration | plugins not installed in sandbox |
| Real SMS / WhatsApp / payment calls | require merchant credentials (documented limits R1–R3) |
| Browser/RTL visual tests | no browser tooling wired up yet |
| PHP 7.4 matrix | sandbox has only 8.5; mitigated by the static guard in §3 + CI note below |

### CI (wired in Phase 9; green since run 47531561624)

`.github/workflows/qa.yml` now exists with three jobs:

| Job | What it proves |
|---|---|
| `php` × `[7.4, 8.1, 8.3, 8.5]` | the 7.4 floor is real, not just statically scanned: lint, standards, unit suite, accessibility, contrast and responsive audits all run on each interpreter |
| `js` | renders the previews and runs the jsdom behaviour pass |
| `wordpress` | runs `dev/wordpress-smoke.sh` against a real WordPress + SQLite drop-in, with `pdo_sqlite` present |

**Status: all six jobs are green** (run `47531561624` on the branch, `47531654158` on
`main`): PHP 7.4, 8.1, 8.3, 8.5, `js` and `wordpress`. The first attempt was the
opposite — **every run from Phase 9 onward failed**, including on `main`, and the
failure was real each time:

| Job | What actually broke | Fix |
|---|---|---|
| `php 7.4` | two test files called `str_contains()`, a PHP 8 function. The product is 7.4-safe; the tests were not, and `check-standards.php` skipped `/tests/` entirely, so the floor was never enforced on the code the 7.4 job runs | tests moved to `Str::contains`; the standards gate now audits `cafe-core/tests` and `tools/run-tests.php` for the `php74` rules. Verified by re-introducing the call and watching the gate fail |
| `js` | `npm install --no-save jsdom` floated to jsdom 31, whose `engines` is `^22.22 \|\| ^24.15 \|\| >=26` — it cannot install on the Node 20 the job requests | jsdom is a pinned devDependency (`^26.1.0`, `engines >=18`) with a lockfile, installed by `npm ci` |

Pinning the version then exposed a second, quieter problem: under jsdom 26 two menu
tests failed. The scripts boot on `DOMContentLoaded` when `document.readyState` is
`'loading'`, and the harness evaluates them synchronously and never fired that
event — under jsdom 31 the document had already reached `'complete'`, so `boot()`
ran inline. **The gate had been depending on library startup timing.** The harness
now fires `DOMContentLoaded` explicitly, and the pass is 19/19 under both 26.1.0 and
31.0.1.

The lesson is the same one Phase 9 taught: a gate nobody has watched fail is not
evidence. These three defects were found by CI, not by the local suite, which had
been reporting green throughout.


### 2026-12-05 — Phase 3 (digital menu + QR)

All commands run from the repository root with
`PHP=/tmp/phpwasm/node_modules/.bin/php-wasm-cli`.

| Command | Result |
|---|---|
| `PHP_BIN=$PHP bash tools/lint-php.sh` | `OK: 127 files linted, 0 errors` |
| `$PHP tools/run-tests.php` | `Result: 250 passed, 0 failed, 1577 assertions` |
| `$PHP tools/check-standards.php` | `OK: 104 files, 5 rule groups, 0 findings` |
| `$PHP dev/render-menu-preview.php /tmp/menu-preview` | `index.html` + real CSS/JS, 8 sample items |
| jsdom driver over that preview (`/tmp/jsd/check.js`) | enhanced, paginates 6+2, search "cake" → 2, category coffee → 4, price_desc reorders, dialog opens |

**How the QR encoder was verified (this is the part that matters)**

Encoding by hand is worth nothing without an outside opinion, so the encoder was
checked against two independent references:

1. **Module-for-module against the reference implementation.** 176 fixed cases —
   5 texts × 4 levels × all 8 masks (160), the 16 largest version-37…40 cases, plus
   dedicated v1 and UTF-8 cases — compared with the Python `qrcode` 8.2 library
   (byte mode, quiet zone 4). All 176 match exactly. The five cases that matter
   most are committed as `cafe-core/tests/fixtures/qr-golden.php`, so the suite
   keeps checking the bytes instead of the implementation against itself.
2. **Round-trip decode.** Rendered PNGs of every sample (including Persian text,
   a 300-byte URL and a table code) were decoded back to their original string by
   OpenCV's `QRCodeDetector`. 18/20 decode at 8 px/module; the two failures are
   version-20+ symbols that OpenCV's detector also fails on for the *reference*
   library's output, so they are a detector limitation, not an encoder bug.

**Bugs this phase found in its own new code (all fixed before commit)**

1. `Encoder::finder()` drew the 7×7 finder as a ring of 3 modules — every symbol
   was unreadable. Replaced with the real 7×7/5×5/3×3 triple ring plus separator.
2. `Encoder::place_format()` wrote the 15 format bits in the wrong order *and* in
   the wrong two copies; the dark module overwrote a data module. Rewritten
   against the standard's two-run layout.
3. `Encoder::place_version()` wrote bit 0 where bit 17 belongs.
4. The terminator could push the bitstream past capacity on the exact-fit
   version/level combinations. Now clamped; verified for all 160 version/level
   pairs at exact capacity.
5. `Encoder::remainder_bits()` ended in a dead ternary for versions 35–40. The
   table is now explicit (0 for v1, 7 for v2–6, 0 for v7–13, 3 for v14–20, 4 for
   v21–27, 3 for v28–34, 0 for v35–40) and asserted in `QrEncoderTest`.
6. `Png::render()` wrote the scanline filter byte into the pixel data, so every
   PNG was corrupt. Fixed; the test now parses the chunks and verifies every CRC.
7. `QrCode::save()` rotated the token whenever a code was edited, which would
   invalidate a printed sticker after a typo fix. Tokens are now minted once.
8. `QrCode` accepted a custom target on any host (open redirect through a printed
   QR). It now compares the parsed host against `home_url()`.
9. The test bootstrap's `add_query_arg()` only implemented the three-argument
   signature, so `public_url()` came out as `token?`; and the fake `$wpdb` had no
   `query()` for the download counter. Both added — the second one is the kind of
   gap that silently skips a write in production code.

**Test suite composition (339 tests, 20 files)**

| File | Covers |
|---|---|
| `JalaliTest`, `SanitizerTest`, `NumbersTest`, `SchemaTest`, `ArrTest`, `StrTest` | Phase 1 helpers & settings schema |
| `OptionGroupTest` (13) | group clamps, dedup, single default, delta bounds, junk input |
| `PriceResolverTest` (17) | sale windows, deltas, quantity clamp, min/max, inactive options, drafts, out-of-stock, rounding |
| `ProductMetaTest` (11) | money/stock/boolean/datetime/nutrition/allergen/gallery sanitizers, availability |
| `OpeningHoursTest` (15) | week normalisation, minutes round-trip, open/closed states, buffers, slots, special dates, malformed dates |
| `WiringTest` (9) | modules really register CPT, taxonomies, meta and the capability bridge |
| `AdminControllerTest` (14) | hours save/exception/delete, preset create/refuse/delete, AJAX preset endpoint, nonce + capability denial, menu capabilities |
| `TemplateTest` (4) | admin templates render (settings with/without tabs, hours, option groups) |
| `OrdersTest` | service types, cart maths, minimum order, order status transitions |
| `ProductBridgeTest` | menu item ⇄ shop product sync, only on money/name/stock change |
| `Phase4Test` | checkout page provisioning, cart endpoint, invoice data |
| `ReservationsTest` (52) | slot policy, turn window, capacity vs tables, three refusal codes, slot lock + race back-out, rate limit, status machine, guest self-cancel, day sheet, rendered form |
| `OrdersTest` (48) | service types and fee/minimum rules, server-side pricing of a cart line, cart merge/update/remove, sold-out lines, status transitions and labels, checkout validation (name/phone/address/email/markup/limits), invoice rows and plain text, the WhatsApp link, order-list filtering/sorting/paging, and the two public endpoints driven the way WordPress drives them (nonce, redirect, cart survival) |
| `ProductBridgeTest` (9) | mirror product args, reuse vs. create, image passthrough, `needs_sync()` (money/name/stock, not prose), stock mapping, decimal amounts, category mapping, SKU, mirror trust |
| `Phase4Test` (12) | isolated module behavior when WooCommerce is absent, activation dependency gate, checkout page provisioning, `template_include`, shortcode/page parity, invoice escaping, and duck-typed WC order flattening |
| `QrEncoderTest` (22) | golden matrices, version choice per level, quiet zone, mask determinism, capacity overflow → `null`, UTF-8 bytes, block/alignment tables, Reed-Solomon vectors, remainder bits, SVG escaping & scaling, PNG chunks/CRC/IHDR, colour parsing, token lifecycle, open-redirect refusal, resolve/404, download counter, redirect signal |
| `FrontendMenuTest` (18) | server-rendered items, no-JS `<details>` + option deltas, category links, search toggle, sorts, input never widens the query, out-of-stock setting, empty state, per-page clamp, shortcode, active-option filtering, sale price, asset loading, WhatsApp link, page provisioning/adoption/idempotency, malformed groups, admin QR screen render, download scale/name |
| `ElementorTest` (37) | 18 widgets registered on the 3.5+ hook (and the removed one absent), category added once, no widget extends Elementor directly, empty states guest-silent/owner-explained, sanitising and escaping through the real renderer, the 11 dynamic tags and their empty values, control contract (ids, defaults among options), asset handles and the base-bundle dependency |

**Isolation & stubs.** `apply_filters()` in the test bootstrap is now a real
filter store (priority-ordered), because the menu legitimately relies on
`cafecore/frontend/assets/needed`. New stubs this phase: shortcodes, terms and
term meta, `get_page_by_path()`, loop/queried-object helpers, `wp_parse_url()`,
`rest_url()`, `wp_script_add_data()`, `esc_js()`, transients, `nocache_headers()`
and `status_header()`. `cafecore_test_reset()` clears all of them.

Two bootstrap gaps that mattered more than they look:

* `apply_filters()` was a pass-through, so a module could register a filter that
  never ran and no test would notice. It is now a real priority-ordered store.
* `wp_insert_post()` ignored `meta_input` and `post_name`, so the companion page
  template and the `menu` slug silently did not exist — the exact bug that makes
  a provisioned page land on a generic template in production. Both are honoured
  now and asserted by the provisioning tests.

---

### 2026-12-05 — Phase 2 (cafe management)

All commands run from the repository root with
`PHP=/tmp/phpwasm/node_modules/.bin/php-wasm-cli`.

| Command | Result |
|---|---|
| `PHP_BIN=$PHP bash tools/lint-php.sh` | `OK: 90 files linted, 0 errors` |
| `$PHP tools/run-tests.php` | `Result: 129 passed, 0 failed, 1125 assertions` |
| `$PHP tools/check-standards.php` | `OK: 74 files, 5 rule groups, 0 findings` |
| Linter self-test (temporary broken file) | `FAILED: 91 files linted, 1 errors` — the linter really fails |

**Bugs this phase found in previously "verified" code**

1. `tools/lint-php.sh` trusted `php -l`'s **exit code**. The WASM PHP build exits 0
   even on a parse error, so 104 "clean" files included a fatally broken
   `Admin/Wizard.php`. The linter now matches the tool's *output* and also probes
   the runtime before scanning; a regression test below keeps it honest.
2. `Admin/Wizard.php` really was broken (unbalanced `)` from an earlier automated
   patch). Fixed, and the new linter proves it.
3. `Admin::print_rtl_styles()` ignored the `general.admin_rtl` setting, so forced
   RTL could never be turned off. Now honoured.
4. `OpeningHours::to_minutes('24:00')` returned `1440` (a valid-looking time that
   would create an 01:00 slot) and `from_minutes()` wrapped instead of clamping.
   Both fixed and covered by tests.
5. `ProductMeta` stored booleans as PHP `false`, which `get_post_meta()` returns as
   the string `"0"` — truthy for `(bool)`. Now stored as `1`/`0`.
6. `Admin\Menu::render_planned()` required `MANAGE_SETTINGS` for every placeholder
   screen, so a reservations/table manager (who legitimately lacks settings access)
   got 403 on their own menu entry. It now uses the capability of the item.

**Test suite composition (129 tests)**

| File | Covers |
|---|---|
| `JalaliTest`, `SanitizerTest`, `NumbersTest`, `SchemaTest`, `ArrTest`, `StrTest` | Phase 1 helpers & settings schema |
| `OptionGroupTest` (13) | group clamps, dedup, single default, delta bounds, junk input |
| `PriceResolverTest` (17) | sale windows, deltas, quantity clamp, min/max, inactive options, drafts, out-of-stock, rounding |
| `ProductMetaTest` (11) | money/stock/boolean/datetime/nutrition/allergen/gallery sanitizers, availability |
| `OpeningHoursTest` (15) | week normalisation, minutes round-trip, open/closed states, buffers, slots, special dates, malformed dates |
| `WiringTest` (9) | modules really register CPT, taxonomies, meta and the capability bridge |
| `AdminControllerTest` (14) | hours save/exception/delete, preset create/refuse/delete, AJAX preset endpoint, nonce + capability denial, menu capabilities |
| `TemplateTest` (4) | admin templates render (settings with/without tabs, hours, option groups) |

Test isolation: `tools/run-tests.php` calls `cafecore_test_reset()` before every
test, so a shared fake `$wpdb`/option store can no longer make the result depend on
declaration order.

---

### 2026-12-05 — Phase 9 (QA)

All commands run from the repository root with
`PHP=/tmp/phpwasm/node_modules/.bin/php-wasm-cli`.

| Command | Result |
|---|---|
| `PHP_BIN=$PHP bash tools/lint-php.sh` | `OK: 245 files linted, 0 errors` |
| `$PHP tools/check-standards.php` | `OK: 209 files, 5 rule groups, 0 findings` |
| `$PHP tools/run-tests.php` | `Result: 415 passed, 0 failed, 2829 assertions` (410/2812 before the three Phase 9 regression tests) |
| `$PHP tools/run-tests.php --filter="Phase 9"` | `11 passed, 0 failed, 39 assertions` |
| `$PHP tools/check-accessibility.php --self-test` | `9 rules fired on a deliberately broken fragment` then `OK: 9 screens, 10 stylesheets, 0 findings` |
| `$PHP tools/check-contrast.php` | `OK: 30 colour pairs meet WCAG 2.1 AA (4.5:1 text, 3:1 UI)` |
| `$PHP tools/check-responsive.php --self-test` | `all four rules fired on their fixture` then `OK: 10 stylesheets, 3186 declarations` |
| `node tools/check-behaviour.js` | `Behaviour result: 19 passed, 0 failed` |
| `PHP_BIN=… bash dev/wordpress-smoke.sh` | **`Smoke result: 17 passed, 0 failed`** on a real WordPress 6.7 + SQLite site (47 PHP assertions inside it, also 0 failed) |
| `PHP_BIN=… bash tools/qa.sh` | every gate above, in order: `QA: all gates passed` |

#### The four real defects this phase found

0. **The shared JS advertised an API that does not exist.** `frontend.js` exported
   `window.cafecore.api`, a `fetch` wrapper posting to `cafe-core/v1/…`, and
   `Assets.php` handed it a `restUrl` and a `wp_rest` nonce — but the plugin
   registers **no REST routes at all** (every write is a real form post to
   `admin-post.php`, which is the better design because it works with JS blocked).
   Nothing called it yet, so nothing was broken in the browser; it was a trap
   waiting for the first feature that used it. Removed, and the dead
   `nonce`/`restUrl` localisation went with it. `docs/architecture.md` now says so
   instead of promising `X-WP-Nonce` on endpoints that do not exist.
1. **Text inputs lost their focus ring.** `base.css` had `input:focus { outline: none }`
   with only a faint amber glow as a replacement, and `:focus-visible` above it did
   not help because the more specific `:focus` rule won. A keyboard user tabbing
   through the booking form could not see which field they were on. Fixed with a
   real 2px `--cp-color-focus` ring plus a stronger glow, applied on `:focus` so it
   does not depend on browser support.
2. **The palette failed AA.** Measured, not guessed: white on `#c97b4a` is
   **3.27:1** and links (`#b3673a`) on cream are **4.03:1** — both below the 4.5:1
   floor for normal text. The terracotta and sage ramps were darkened
   (`#a3592b` = 5.22:1 with white, `#94501f` = 5.79:1 on cream, sage `#5f6d51` =
   5.54:1) and `theme.json`, `inc/assets.php`, the category-colour default and the
   editor CSS were updated together, because two sources of truth for one colour
   drift apart. `Phase9Test` now fails if they disagree.
3. **The active menu category was white-on-owner-colour.** The colour comes from a
   colour picker per category, so *any* value could be behind white text. It is now
   ink text on a 16% tint (`color-mix`, with the untinted surface as the fallback).
4. **The product dialog was not a dialog to a screen reader and ate focus.** It had
   no `role`, no `aria-modal`, no accessible name, Escape only worked through the
   native `<dialog>` behaviour, and closing left focus on `<body>` — the classic way
   a modal makes a keyboard user start over from the top of the page. Now named,
   modal, Escape-aware on the dialog itself (so the non-`showModal` fallback closes
   too), and focus returns to the trigger.
5. **No throttle on the public cart endpoint.** `PlaceOrder` and the booking form
   both throttle; adding to the cart did not, on an endpoint anyone can post to.
   A floor of 40 writes / 5 minutes per hashed address was added, checked before any
   cart work, with a test that proves a flood is refused *and* adds nothing.

6. **The checkout form was unsubmittable without saying so.** When
   `PlaceOrder` is not ready (no shop, shop closed, cart gone) the template still
   rendered six inputs and no button — a keyboard user could tab into fields that
   could never be submitted. They are now wrapped in a disabled `<fieldset>` with
   the existing `role="status"` explanation, which is both the accessible pattern
   and the honest one. New rule A10 catches the pattern anywhere else.

#### What the audits can and cannot see

| Gate | Sees | Does not see |
|---|---|---|
| `check-accessibility.php` | what is in the DOM: labels, names, alt text, heading order, ids, roles, tabindex, hard-coded direction | computed contrast, visual focus, reading order after CSS, ARIA live-region behaviour |
| `check-contrast.php` | the token pairs the product actually uses | colours a site owner picks in the Customizer, photographs, gradients, `opacity` |
| `check-responsive.php` | declarations that cannot fit 320px | reflow of long Persian words, `clamp()` maths, real paint |
| `check-behaviour.js` | the scripts' logic in a DOM | layout, paint, touch gestures, Safari/Firefox differences |
| `dev/wordpress-smoke.sh` | activation, tables, cron, a real dispatch, screen rendering, rendered page content | **run here: 17/17 + 47/47** (no browser, so no paint) |

Every checker above has a `--self-test` that injects a known violation and asserts
it is reported. A checker that has never failed is not evidence; that flag is the
difference between an audit and a decoration.

#### The self-test catches the audit lying

Each one was verified by breaking the product on purpose and re-running:

| Injected defect | Result |
|---|---|
| removed the `<label for>` around the contact name | `frontend/contact [A1] <input#cafecore-contact-name> form control has no label…` |
| set `--cp-color-primary` back to `#c97b4a` | `4 contrast finding(s): T3 ×3, T4 ×1` |
| removed `role="dialog"` and the focus return from `menu.js` | `Behaviour result: 17 passed, 2 failed` |
| disabled the cart throttle | `the flood is refused once the window is full — 'cafecore_error=' not found` |

#### The real-WordPress pass (executed 2026-12-05)

The previous revision of this document said the WordPress smoke test could not run
because wordpress.org was unreachable. That was true and it was not the end of the
story: **github.com and codeload.github.com are reachable from this sandbox**, and
the WordPress project tags its releases in its own repository. `dev/wordpress-smoke.sh`
now downloads WP 6.7 and the SQLite drop-in from `codeload.github.com`, unpacks them
(by PHP when `unzip` is absent), installs the site through `wp_install()` (so no
wp-cli is needed), and asserts against a live install.

Two harness bugs had to be fixed first, and both had been making the test *lie*:

* The download step was guarded only on `wp-load.php`, so a run that died between
  the two downloads left a WordPress that could never reach a database, and every
  later run reused it. It now also requires `wp-content/db.php`.
* The HTTP pass requested pretty URLs like `/menu/`. The PHP built-in server has no
  rewrite engine, so **every** path returned the front page with status 200 — a
  test that could not fail. The HTTP pass now requests the permalinks WordPress
  actually generated (`?page_id=N`), and the 404 check is `?p=999999`.

What the run proves, assertion by assertion:

| # | Assertion | Result |
|---|---|---|
| 1 | WordPress 6.7 + SQLite drop-in boots and installs | `installed user_id=1`, `version=6.7` |
| 2 | `cafe-core` activates without a fatal | active |
| 3 | `cafepress` theme activates | `cafepress` |
| 4 | CPTs and taxonomy registered | `cp_menu_item`, `cp_menu_category`, `cp_option_group` |
| 5 | Six `cafecore_*` tables exist | all six, verified by querying each one |
| 6 | Demo preset installs | products and tables created |
| 7 | Demo preset is idempotent | second run creates 0 products, 0 tables |
| 8 | All six pages provisioned with URLs | menu, reservations, checkout, gallery, contact, tracking |
| 9 | Theme templates and template parts resolve | header, footer, front-page, index, 3 parts, WooCommerce archive |
| 10 | Retry + cleanup cron scheduled on the 300 s schedule | yes |
| 11 | Dispatcher refuses an unknown event without throwing, and logs nothing for it | yes (the documented policy) |
| 12 | Dispatcher sends an *enabled* event and writes a log row | yes |
| 13 | A contact message reaches the site admin | yes |
| 14 | Two admin screens render without a fatal | dashboard, notifications |
| 15 | The five provisioned pages answer 200 **and render their own content** | 5/5 |
| 16 | A missing post is a 404 and does not render the contact page | yes |
| 17 | No fatal error in `debug.log` for the whole run | yes |

#### Three product defects this pass found

All three had passed every unit test, the a11y/contrast/responsive audits and the
jsdom behaviour pass. None of them was visible without a real site.

1. **`Admin` and `Frontend` were never loaded — every front-end shortcode was dead.**
   `Plugin::boot_modules()` wrote its first six entries as fully qualified class
   names but the last two as `Admin\Admin::class` and `Frontend\Frontend::class`.
   The file is in `namespace CafePress\CafeCore\Core`, so those resolve to
   `CafePress\CafeCore\Core\Admin\Admin` and `…\Core\Frontend\Frontend`, which
   do not exist. `class_exists()` said no, `continue` skipped them, and boot carried
   on looking healthy. The result: **no admin screens at all, and a visitor to the
   contact page saw the literal text `[cafecore_contact_form]`** where the form
   should be. Menu, gallery, tracking and checkout were equally dead.
   Fixed with absolute names, plus a new `Core\Diagnostics` that records every
   skipped module (debug log, an admin notice for the owner, and an option a test
   can assert on) so a skipped module can never be silent again.
2. **A guest's contact message reached nobody.** `contact_message` was not in the
   default enabled events, so the dispatcher refused it — and a refused *event* is
   deliberately not logged. Meanwhile `Notifier::contact_handled()` returned true
   unconditionally, which suppressed `Contact`'s own `wp_mail()` fallback. With the
   shipped defaults: no email, no log row, no trace. Fixed by making
   `contact_message` a default event, and by making `contact_handled()` check the
   event state first: when the owner has deliberately turned it off it now records
   one `skipped` row and returns false so the plain `wp_mail()` fallback runs.
3. **Clearing the contact address silenced the form.** `Settings::get( 'contact.email',
   get_option( 'admin_email' ) )` returns the *stored* `''` once the owner has
   saved the field empty — a default only applies to a missing key — so `wp_mail('')`
   was called and failed quietly. It now falls back to the site admin address when
   the stored value is empty.

The first two are pinned by `cafe-core/tests/unit/WiringTest.php` (source-level:
the module list may not use relative class names) and
`NotificationsTest.php` (behaviour at the shipped defaults). The third needs a
real request, so it lives in the smoke harness.

#### Still not executed (and why)

| Item | Why |
|---|---|
| `.github/workflows/qa.yml` | historical snapshot: it has since run successfully (see §4 CI note); it was not rerun in the current follow-up |
| Real browser / Playwright pass | the Playwright browser CDN is blocked in this sandbox (`SSL_ERROR_SYSCALL` to `cdn.playwright.dev`); jsdom covers logic, not paint |
| RTL *visual* review | the RTL stylesheet and logical properties were audited statically (0 physical-direction declarations outside `rtl.css`), but no Persian page was rendered in a browser here |
| WooCommerce / Elementor real plugins | not present in the sandbox |
| Real SMTP / SMS / WhatsApp delivery | requires merchant credentials (unchanged from Phase 8) |

### 2026-12-05 — Phase 8 (Notifications)

All commands run from the repository root with
`PHP=/tmp/phpwasm/node_modules/.bin/php-wasm-cli`.

| Command | Result |
|---|---|
| `PHP_BIN=$PHP bash tools/lint-php.sh` | `OK: 240 files linted, 0 errors` |
| `$PHP tools/run-tests.php` | `Result: 399 passed, 0 failed, 2773 assertions` |
| `$PHP tools/run-tests.php --filter="Notifications"` | `39 passed, 0 failed, 149 assertions` |
| `$PHP tools/check-standards.php` | `OK: 209 files, 5 rule groups, 0 findings` |

**How delivery is tested without a mail server or a provider**

The bootstrap now stubs the two seams every channel goes through: `wp_mail()`
records what WordPress was *asked* to send (and can be told to fail) and
`wp_remote_request()` records the request and replays a canned response. That means
the interesting contracts are assertable:

- **Request shape** — the Kavenegar URL carries the key in the path and the phone
  in `receptor`; Ghasedak carries the key in the body as `apikey`; MelliPayamak
  posts `from`/`to`/`text`. A provider changing its field names fails here.
- **Error parsing** — a `200` with `{"status":"error","message":"invalid receptor"}`
  is a failure, and the provider's own words reach the log; a `401` is a failure.
- **Secret hygiene** — an error body containing the API key is scrubbed to
  `[redacted]` before it is stored.
- **WhatsApp** — link mode never touches the network (`0` recorded HTTP calls); the
  automatic path refuses to start without a token and phone-number id, and a `400`
  from the Graph API surfaces its `error.message`.

**What the notification tests pin down**

- **Non-sending is a first-class outcome.** A disabled channel, a disabled event, a
  guest with no email address and a duplicate inside 60 seconds all end in a log
  row with a reason, and in zero emails.
- **Duplicate detection** uses the *meaning* of a message: a different recipient
  name is the same message, a different body is a different message.
- **Failures are retried, then dropped.** A failed send is queued; `Retry::run()`
  delivers it when the server comes back and clears the queue; three failed attempts
  flip the row to `failed` so it stops looking retryable; queue entries expire after
  15 minutes.
- **Masking.** The log stores `a****@example.test` and `0912***89`, never the full
  address — asserted, because a log that becomes a contact list is the failure mode.
- **Wording follows reality.** A `pending` reservation's guest message says "we
  received your request … the cafe will confirm shortly", not "confirmed". A
  cancelled booking's message contains no cancel link.
- **Order statuses are announced once.** This test caught a real defect:
  `OrderStatus::RECEIVED` is `cp-received` but `normalize()` returns the short slug,
  so the guard never matched and every new order was announced twice.
- **Admin notices** are drawn only for a user who can act on them, never on the
  notifications screen itself (where they are already listed), and expired notices
  are dropped rather than shown a day later.

Latest full-suite numbers (this phase):

| | |
|---|---|
| Unit suite | 399 passed / 0 failed / 2773 assertions (23 files) |
| Lint | 240 files, 0 errors |
| Standards | 208 files, 0 findings |

### 2026-12-05 — Phase 7 (Theme)

All commands run from the repository root with
`PHP=/tmp/phpwasm/node_modules/.bin/php-wasm-cli`.

| Command | Result |
|---|---|
| `PHP_BIN=$PHP bash tools/lint-php.sh` | `OK: 225 files linted, 0 errors` |
| `$PHP tools/run-tests.php` | `Result: 360 passed, 0 failed, 2624 assertions` |
| `$PHP tools/run-tests.php --filter="Demo"` | `8 passed, 0 failed, 201 assertions` |
| `$PHP tools/run-tests.php --filter="Phase 7"` | `13 passed, 0 failed, 74 assertions` |
| `$PHP tools/check-standards.php` | `OK: 194 files, 5 rule groups, 0 findings` |
| `node --check cafepress/assets/js/customize-preview.js` | clean |
| `bash -n dev/wordpress-smoke.sh` | clean; preflight exercised with `PHP_BIN=…` (stops at the `pdo_sqlite` check, which is the honest outcome in this sandbox) |

**What the Phase 7 tests pin down**

- **Preset integrity** — every preset has all nine keys; category names are unique;
  every product's `category` resolves to a category in the same preset; every price is
  within `ProductMeta::MAX_PRICE`; option-group `type` is `radio` or `checkbox`;
  preset page slugs are already slugs. A typo in the data fails here rather than
  producing an orphaned menu item on a real site.
- **Hours expansion** — `Installer::week()` returns seven named days, and every open
  day opens before it closes. This is the bug that `Schema::sanitize_week()` would
  otherwise swallow by silently falling back to defaults.
- **Installer idempotency** — a second run creates no products, no pages and no
  tables; the report says so; the table count in the (fake) `$wpdb` is unchanged.
- **Non-destructiveness** — with one owner product already in the menu, the installer
  creates zero products, leaves the owner's title intact, and explains why in
  `skipped_reasons`.
- **Dry run** — counts equal the preset's array sizes, `settings` is `false`, and
  nothing lands in `get_posts()` or `Installer::installed()`.
- **Gallery media** — `Media::ids()` accepts a comma string, an id array and the media
  picker's `['id' => n]` shape; drops duplicates, zeros and negative ids (a negative id
  must not `abs()` into a real attachment); `Media::images()` drops an id whose URL no
  longer resolves.
- **Contact page** — the phone, address and honeypot are present before any send; the
  success and error states only appear when asked for.
- **Demo screen** — all three cards render through `View::render()` with a dry-run plan
  each, so an undefined template variable is a test failure rather than a blank page.
- **Tracking** — a blank form returns `fields` rather than `unavailable`; without
  WooCommerce a real attempt returns `unavailable`; the timeline marks past steps
  `done`, the current step `current`, and **nothing** as done on a cancelled order.

Latest full-suite numbers (this phase):

| | |
|---|---|
| Unit suite | 360 passed / 0 failed / 2624 assertions (22 files) |
| Lint | 225 files, 0 errors |
| Standards | 194 files, 0 findings |

### 2026-12-05 — Phase 6 (Elementor)

All commands run from the repository root with
`PHP=/tmp/phpwasm/node_modules/.bin/php-wasm-cli`.

| Command | Result |
|---|---|
| `PHP_BIN=$PHP bash tools/lint-php.sh` | `OK: 199 files linted, 0 errors` |
| `$PHP tools/run-tests.php` | `Result: 339 passed, 0 failed, 2345 assertions` |
| `$PHP tools/run-tests.php --filter="Phase 6"` | `37 passed, 0 failed, 513 assertions` |
| `$PHP tools/check-standards.php` | `OK: 170 files, 5 rule groups, 0 findings` |
| `$PHP dev/render-elementor-preview.php /tmp/elem-prev` | `widgets.html`, 18 widgets, 76 KB, real CSS |
| jsdom driver over that preview (`/tmp/jsd/check6.js`) | 19 checks: 18 sections, lightbox opens on the clicked image, `aria-modal`, scroll lock, arrow-key paging, `Esc` closes, notice dismisses and is remembered, one `<h1>`, every image lazy/decoded |

**How Elementor is tested without Elementor**

`cafe-core/tests/elementor-shim.php` defines `Elementor\Widget_Base`,
`Controls_Stack`, `Repeater`, `Plugin` (with `editor->is_edit_mode()`), the elements
and widgets managers and `Elementor\Core\DynamicTags\Tag`, and the bootstrap defines
`ELEMENTOR_VERSION = 3.25.0` *before* the plugin loads. That means the suite always
exercises the "Elementor is present" branch of `BaseWidget`/`BaseTag` — the branch a
real builder site runs — instead of the inert stub.

The shim also records what a widget declares, so the tests can assert on the panel
contract: every widget has a title, an icon, keywords, the cafe category, the shared
style handle, at least one control, unique control ids, and every `select` control
has options and a default that exists among them (a default that is not an option is
the classic reason a widget shows an empty field on drop).

**What the Elementor tests actually pin down**

- **Registration contract**: 18 widgets, unique `cafecore-` names, all registered on
  `elementor/widgets/register`; the removed `elementor/widgets/widgets_registered`
  hook is asserted *absent*; the category is added once and never overwritten; a
  manager without `register()` is refused instead of fataling.
- **Graceful degradation**: no widget file extends an Elementor class directly (a
  file-scan test, because this is the mistake that would white-screen a site without
  the builder); with reservations off the reservation widget prints nothing for a
  guest and an explanation for the owner; the booking button falls back to `tel:`;
  the order button falls back to the menu page.
- **Empty states**: an empty price list / gallery / call-to-action is silent for a
  guest and explains the fix in the editor — asserted by flipping
  `$GLOBALS['cafecore_test_elementor_edit']`.
- **Escaping and sanitising**: a `<script>` in a repeater title is stripped by
  `Sanitizer` and an `<em>` in a heading is escaped at output; a phone number goes
  through the project's canonical `Sanitizer::phone()` before it becomes a `tel:` link.
- **Data flow**: dynamic tags return the values the plugin owns (name, tagline,
  phone, `tel:`, email, `mailto:`, address, map link, WhatsApp, menu page, booking
  page) and return `''` — not `tel:` — when the setting is empty.
- **Assets**: `elementor.css` depends on `cafecore-frontend`, which is registered by
  the integration because an Elementor-only page has no shortcode to trigger it;
  both files exist, are non-trivial, and the script is wired to
  `data-cafecore-lightbox` / `data-cafecore-dismiss`.

### 2026-12-05 — Phase 5 (reservations)

All commands run from the repository root with
`PHP=/tmp/phpwasm/node_modules/.bin/php-wasm-cli`.

| Command | Result |
|---|---|
| `PHP_BIN=$PHP bash tools/lint-php.sh` | `OK: 145 files linted, 0 errors` |
| `$PHP tools/run-tests.php` | `Result: 302 passed, 0 failed, 1832 assertions` |
| `$PHP tools/run-tests.php --filter="Phase 5"` | `52 passed, 0 failed, 253 assertions` |
| `$PHP tools/check-standards.php` | `OK: 119 files, 5 rule groups, 0 findings` |
| `$PHP dev/render-reservations-preview.php /tmp/res-prev` | `booking.html`, `admin-reservations.html`, `admin-tables.html` + real CSS; 28 slots offered |
| jsdom driver over that preview (`/tmp/jsd/check5.js`) | 18 slots rendered; party 6 + "Long table" enables all 18; party 8 with no table enables 0; submit with no time blocked with `Please choose a time.`; submit with a time allowed |

**What the reservation tests actually pin down** (they are not smoke tests)

- The **turn window**: a 18:00 booking with a 90-minute turn blocks 18:00, 18:30
  and 18:59, and frees 19:30 — asserted on the boundary, because the off-by-one
  here is exactly how a table gets double booked.
- **Three distinct refusals**: `capacity` (slot cap reached), `table` (tables exist,
  none free), `party_size` (no table in the room is that big). The guest message
  differs for each, so the tests check the code, not just `ok === false`.
- **Smallest-fitting-table assignment**, including the ordering of the returned
  free-table list.
- **Release on cancel / no-show**, and that `seated` still blocks.
- **The flow**: guest booking → `pending` under `require_approval`, `confirmed`
  without it; owner booking always `confirmed`; a second booking for the only
  table in the same slot is refused and only one row exists afterwards; the slot
  lock is gone from the options table after every request; the rate limit fires
  on the third booking from one phone and never for the owner; a cancelled booking
  frees its table; a reschedule keeps the table only when it is free, and is
  refused for a cancelled row.
- **Rendering**: the form posts the right action, carries a nonce, names the field
  the handler reads, says "Request a table" under approval mode, and renders no
  form at all when the feature is off. A quote in a table name comes out escaped.

**Bugs this phase found in its own new code (all fixed before commit)**

1. **A cafe with no tables could not take a single booking.** The engine treated
   "no free table" as "no room", but a site that has not drawn a table plan yet
   is a supported configuration (capacity-only mode). `Availability::evaluate()`
   and `::slots()` now have that path explicitly, and the day sheet has an
   *Unassigned* column for those bookings.
2. **`seats_left()` invented a number.** With `daily_capacity = 0` (no cap) it
   returned the room's total seats, which read as a real limit. It now returns
   `-1` and the page shows no count.
3. **The race guard compared database ids.** The post-insert re-read decided "is
   this my row?" by id, which a host that reuses ids can get wrong. It now compares
   the booking token, which is ours and unique.
4. **A failed insert on a chosen table was reported as a generic error.** The
   unique `(reserved_for, table_id)` key firing is the *expected* answer in a race,
   so it is now translated into "that table was just taken".
5. **The owner was held to the minimum-notice rule.** Taking a booking for tonight
   from someone standing at the counter is the normal case; `Rules::validate()`
   now takes an `is_admin` flag that skips the notice window (never the
   double-booking check).
6. **The public form shouted "20 seats left" on all 18 slots.** Noise. The count
   now only renders at four or fewer, while the exact value stays in the DOM for
   the script. The date strip also showed "Sat 5 Dec 2026" beside "Sat" — it now
   shows "5 Dec".
7. **jsdom caught a `scrollIntoView` call that would throw** on a node created
   outside a full layout; guarded with a typeof check.

**Still not verified:** the SQL shapes have been exercised against WordPress 6.7
with SQLite, not a MySQL/MariaDB matrix; the concurrency path is exercised by
re-entering `Bookings::create()` in tests, not by parallel HTTP requests. The
smoke harness is implemented and passes 18 checks, but the "10 concurrent curl
requests, exactly one success" claim remains untested (see §5 item 7).

---

## 5. Manual security test script (run before release)

> Status per item after Phase 9: **[auto]** the unit suite already asserts it, so the
> manual step is now a confirmation; **[manual]** it can only be checked against a
> running site; **[n/a]** the surface does not exist. Nothing in this list was
> executed here — the marks say what the suite covers, not what was clicked.

1. **[auto]** **CSRF** — take an admin form, remove the nonce, submit: must fail with
   "link expired" and no data change (`Endpoint: a missing nonce is a hard failure`).
2. **[auto]** **Capability** — create a `subscriber`, log in, hit every admin screen URL and
   every AJAX action: must get 403/`wp_die`, never data.
3. **[n/a]** **IDOR** — there is no REST namespace to attack (see Phase 9 item 0).
   The equivalent surface is the booking lookup token: a guess must not reveal
   somebody else's reservation. That is covered by `ReservationsTest`.
4. **[auto]** **Price tampering** — intercept "add to cart", set `price=0` / `option delta=-99`:
   cart total must stay server-calculated.
5. **[auto]** **XSS** — save `<script>` in product name, category description, reservation
   note, contact message: must render escaped everywhere including the admin list
   tables and the invoice print view.
6. **[auto]** **SQLi** — `?s=' OR 1=1-- ` in menu search and in every admin filter.
7. **[manual]** **Race** — fire 10 concurrent reservation requests for one table/slot
   with `xargs -P10 curl`: exactly one success, nine `SlotUnavailable`. The
   lock-and-back-out logic is unit-tested, but real concurrency needs a web server.
8. **[auto]** **Rate limit** — the booking form (per phone), order placement and —
   since Phase 9 — the public cart endpoint are all throttled and tested. The
   contact form shares the notification path and needs the manual 30/minute check.
9. **[auto]** **Secret exposure** — grep the whole codebase and `debug.log` for the SMS key:
   none, masked in UI.
10. **[auto]** **Uninstall** — uninstall with the option off: all data intact; with the
    option on: all `cp_*` / `cafecore_*` removed and nothing else touched.
11. **[manual]** **Upload** — try uploading a `.php` renamed to `.png` as category image: rejected.
12. **[n/a]** **REST auth** — no routes exist; the nonce checks on `admin-post.php` are the equivalent and are `[auto]` — call a mutating endpoint without `X-WP-Nonce`: 401.

---

## 6. Accessibility & RTL checklist (manual, per page)

Phase 9 turned most of this list into executable checks. What is left needs eyes.

| Check | Where it is now proven |
|---|---|
| One `<h1>`, no skipped levels | `tools/check-accessibility.php` rule A6, on 7 rendered screens |
| Every field labelled; errors `role="alert"` | rules A1/A2, plus `reservations.js` submit test |
| Focus visible, logical tab order, skip link | rule A7 (no positive tabindex) + the contrast gate on the focus ring; the **visual** result still needs a human |
| Contrast ≥ 4.5:1 / 3:1 | `tools/check-contrast.php`, 30 pairs, computed |
| Keyboard: filter, modal (focus return + `Esc`), reservation form | `tools/check-behaviour.js`, 19 assertions |
| RTL: no sideways scroll at 320 px | `tools/check-responsive.php`; the **visual** RTL review is still manual |
| Digits localised on display only | unit tests (`Numbers`, `Jalali`) |
| Images have `alt`, decorative `alt=""` | rule A3 (an `<img>` without `alt` fails) |

Still manual, and honestly not done here: a real browser at 320/768/1440 in both
`dir` values, with a screen reader (NVDA + Firefox) on the booking form and the
product dialog, on a device with a touch screen.
