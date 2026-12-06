# Changelog

All notable changes to this project are documented in this file.
Format based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/);
versioning follows [Semantic Versioning](https://semver.org/).

## [2.0.1] — 2026-12-06

Audit fixes. Features that were never wired are removed, the two settings that
promised something now do it, and the booking, ordering, notification, search
and asset paths are hardened. No data is deleted on upgrade; database migration
`1.1.1` runs by itself on the first admin page load.

### Removed
- Photo gallery: the `cp_gallery_item` post type and its taxonomy, the
  `[cafecore_gallery]` shortcode, the Elementor gallery widget, its templates
  and the lightbox. A product's additional images (`_cp_gallery`) are unchanged.
- Setup wizard and demo content installer (`Admin\Wizard`, `Admin\DemoPage`,
  `Demo\*`), their screens, templates and assets.
- WhatsApp: the notification channel, the Elementor dynamic tag, the order
  button and every WhatsApp setting.
- `Helpers\Media`, which nothing used.

### Added
- Menu search understands Persian and Arabic spelling: `Str::search_key()` and
  its mirror `utils.searchKey` fold Arabic yeh/kaf, alef variants, teh marbuta,
  vowel marks, half-spaces and Persian/Arabic digits, on the server and in the
  browser.
- `Helpers\Throttle`: rate limits on placing an order, updating the cart and
  sending the contact form, keyed by a salted hash of the address and the shop
  session (or user id), so the transient table stores no address.
- QR codes count scans (`cafecore_qr_codes.scans`, migration `1.1.0`), shown
  next to downloads on the QR screen.
- `Frontend\ScannedTable`: a table QR fills the table in on the order and
  reservation forms.
- `Diagnostics::log()`: General → Debug mode writes the errors CafePresso
  contains on purpose to the PHP error log, with credentials redacted.
- `Jalali::display()`: General → Date format now chooses the calendar guests
  read; Jalali is the default.
- `OpeningHours::shift_date()` for whole-day arithmetic in the site timezone.

### Fixed
- **Reservations**
  - A cancelled booking releases its table, so the table can be booked again;
    a no-show keeps it. Migration `1.1.1` releases rows cancelled before this.
  - Table capacities in the booking form come from one root data attribute, so
    the script no longer disables the wrong tables.
  - A booking at minute 0 blocks its turn; a slot time that does not exist on a
    daylight-saving change is not offered; the booking window rounds instead of
    truncating.
  - The status filter of `ReservationRepository::range()` is applied in SQL
    before the limit; the phone rate limit uses a UTC window.
  - The Move form takes a date and a table, and only an owner can change the
    table; phone bookings have an email field.
  - Table QR codes resolve only active tables; the day picker never repeats or
    skips a date across a daylight-saving change.
- **Ordering and WooCommerce**
  - Fees, order meta, status sync and cart clearing apply only to orders that
    contain CafePresso lines; lines are priced on the server.
  - A half-made order is deleted when a hook or gateway throws, and a line the
    shop refuses is reported instead of creating an empty order.
  - Mirror products get a sale price, and a mirror whose name, price, stock,
    image and categories are unchanged is not rewritten.
  - `CheckoutRequest` caps name, address, note and table at their documented
    lengths without appending an ellipsis, so a table code still matches its
    sticker.
- **Contact form** — a message that failed validation is no longer sent anyway.
- **Notifications**
  - Admin notices are shown only to users who can act on them.
  - The send log pages with an offset in the query, counts the whole log, and
    retries any queued row rather than only the newest 200.
  - The retry queue is written under a lock and drops expired entries.
- **Admin** — the dashboard's "today" uses the site timezone and paginated order
  queries; product sale dates are converted to UTC; the media library loads only
  on the screens that use it; the linked-product list reads each product once.
- **Menu** — category ordering reads every term; a linked shop product is read
  once per request; duplicating a product copies everything except the shop
  link; option groups keep their preset id.
- **Opening hours** — the weekday is looked up numerically, so a non-English
  site no longer shows every day as closed; collapsed rows show short labels.
- **Numbers** — `50,000` and `۵۰٬۰۰۰` are fifty thousand, `1,5` is one and a
  half.
- **Elementor** — a call-to-action with nothing to link to shows one
  empty-state box that says why.
- **Tooling** — `tools/check-standards.php` no longer reports back-references
  as unescaped output, and its summary counts are computed; `tools/qa.sh` no
  longer reports a false green under the WebAssembly PHP build, which exits 0
  even when a gate fails.

### Changed
- The translation template is regenerated (968 strings, all translated in
  `fa_IR`); the catalogue headers name the plugin version they belong to.
- `Jalali::format()` reads the site timezone and returns the ISO weekday for
  `N`, with `D`, `M` and time tokens added.
- Front-end scripts and styles are registered on every public request and
  enqueued only by the page that uses them; a page without CafePresso markup
  loads nothing from the plugin.

## [2.0.0] — 2026-12-06

CafePresso becomes a standalone café-management plugin; the CafePress theme is retired.

### Changed
- Move the plugin entry point to `cafepresso/cafepresso.php` and adopt the
  public plugin name and text domain `CafePresso` / `cafepresso`.
- Remove the CafePress theme from the repository and release artifacts. Plugin
  pages, menu templates, design tokens, Elementor widgets, translations and
  release tooling now ship from the standalone plugin; Hello Elementor or another
  WordPress theme supplies site-wide presentation.
- Preserve the legacy `cafecore_`, `cp_`, and `_cp_` database, option, post and
  capability identifiers so existing café data remains available after upgrade.
- Replace the two-package release process with one `cafepresso-2.0.0.zip`.

### Migration notes
- Deactivate the old Cafe Core plugin before activating CafePresso 2.0.0. Back up
  files and database first; keep WooCommerce active.
- WordPress keeps the old CafePress Customizer data in its inactive
  `theme_mods_cafepress` option, but the standalone plugin does not apply it.
  Recreate site-wide design in Hello Elementor/Elementor or another active theme.

## [1.2.0] — 2026-12-06

WooCommerce-backed menu products and a hard WooCommerce activation requirement.

### Added
- Link a CafePresso menu entry to a published, simple WooCommerce product. The
  linked product supplies its name, description, price, stock and image; CafePresso
  categories, option groups and allergen details remain editable on the menu entry.
- Require active WooCommerce to activate the Cafe Core plugin or CafePress
  theme; restore the previous theme/deactivate Cafe Core if that dependency is removed.

### Fixed
- Demo installer now reads existing option-group presets as `WP_Post` objects.

## [1.1.0] — 2026-12-06

Persian translation, complete, plus the three silent bugs that kept it from
loading. No database changes; both packages must be updated together.

### Added
- **Persian (`fa_IR`) translation, complete:** 1156 strings in `cafepresso` and
  93 in the theme — 1249 in total, including all 13 plural entries and the 11
  contextual ones. Persian declares `nplurals=1`; the Jalali calendar,
  Toman/Rial and café-facing wording are used throughout.
- `tools/make-pot.php`, `tools/build-fa.php`, `tools/po2mo.php` — a POT
  extractor, a PO generator that follows the template order, and a MO compiler.
  `msgfmt`/`xgettext` are not available on the build box, so these replace them.
- `tools/check-i18n.php` — compares each translation's format specifiers,
  positional style, newlines and literal `%` against its source. Wired into
  `tools/qa.sh` and CI, alongside a staleness check on the committed `.po`.
- `docs/translation.md` — coverage, the file-naming rule, and the known gaps.
- `cafepresso/tests/unit/I18nTest.php` — 10 tests pinning the catalogue, the
  plugin/theme file naming, the MO header offsets and the checker's rules.

### Fixed
- **The plugin's translation never loaded.** `load_plugin_textdomain()` ran on
  `init`, but `has_ready_pages()` translates page titles during boot; WordPress
  6.7 caches "this domain has no translation" on first use, so the cache was
  poisoned before the catalogue was registered. The domain is now registered and
  loaded during boot, before the first `__()` call.
- **The plugin catalogue was named like a theme's.** WordPress looks for
  `cafepresso-{locale}.mo` in a plugin and `{locale}.mo` in a theme; the wrong
  name fails silently and leaves the site English.
- **The MO writer produced files WordPress rejected.** A hash address of `0`
  made WordPress compute a negative directory length, refuse the file and fall
  back to English with no warning. The header is now consistent, and the parser
  keeps `msgctxt` entries and the header instead of dropping them.

## [1.0.0] — 2026-12-05

First public release. Two installable archives, built from the tagged commit:

| Artifact | Contents |
|---|---|
| `cafepresso-1.0.0.zip` | companion plugin (184 tracked files, `tests/` excluded) |
| `cafepress-1.0.0.zip` | theme (47 tracked files) |
| `SHA256SUMS.txt`, `MANIFEST.txt` | checksums and build provenance |

### Added
- `tools/build-release.sh` — builds both archives from `git ls-files` (never the
  working tree, so an editor backup cannot ship), verifies each archive has one
  top-level directory and every required file, confirms `tests/` is excluded,
  re-reads the version out of the packaged file, and writes checksums.
- `LICENSE` — the GPL-2.0 text both plugin and theme headers already declared.
- `docs/release-1.0.0.md` — what is in the release and, in the same document,
  what is **not**.

### Verified before tagging
- Both archives install on a real WordPress 6.7: plugin activates, theme passes
  `wp_get_theme()`, 6/6 tables created, front-end shortcodes register, boot
  diagnostics empty.
- All 209 shipped PHP files parse (checked inside the archive, not the checkout).
- No `.git/`, `.DS_Store`, `node_modules`, `.env`, `.log` or `.sqlite` in either
  archive.

### Known gaps at 1.0.0
- No translation files: strings are translatable, but no `.pot`/`.po` exists and
  no Persian translation is shipped. The interface is English. *(Closed in
  Unreleased: both packages now ship a complete `fa_IR` catalogue.)*
- No bundled payment gateway; online payment is only possible through WooCommerce.
- Real SMTP/SMS/WhatsApp delivery is untested (needs merchant credentials).
- No real-browser pass: rendering, layout and RTL were reviewed statically and in
  jsdom, not painted in a browser.
- WooCommerce and Elementor were never exercised with the real plugins.

## Pre-1.0.0 development log

### Fixed — the two CI failures, and the gaps that hid them
- **PHP 7.4 job.** Two unit test files called `str_contains()`, a PHP 8 function —
  the product code is 7.4-safe via `Str::contains`, the tests were not. Worse,
  `tools/check-standards.php` skips `/tests/` entirely, so the interpreter floor
  was never enforced on the code the 7.4 matrix job executes. The tests now use
  `Str::contains`, and the standards gate audits `cafepresso/tests` and
  `tools/run-tests.php` for the `php74` rules (verified by re-introducing the call).
- **jsdom job.** `npm install --no-save jsdom` floated to jsdom 31, whose `engines`
  is `^22.22 || ^24.15 || >=26`; it cannot install on Node 20. jsdom is now a pinned
  devDependency (`^26.1.0`) with a lockfile, installed by `npm ci`.
- **A harness bug that pinning exposed.** Under jsdom 26 two menu tests failed,
  because the harness evaluated the scripts while `document.readyState` was
  `'loading'` and never fired `DOMContentLoaded` — under jsdom 31 the document had
  already completed, so `boot()` ran inline. The gate had been depending on library
  startup timing. The harness now fires the event explicitly; 19/19 under both
  26.1.0 and 31.0.1.

### Fixed — Phase 9 follow-up: three defects only a real WordPress could show
- **`Admin` and `Frontend` were never loaded, so every front-end shortcode was
  dead.** `Plugin::boot_modules()` wrote its first six entries as fully qualified
  class names and its last two as `Admin\Admin::class` / `Frontend\Frontend::class`.
  The file lives in `namespace CafePressoo\CafeCore\Core`, so those two resolve to
  `…\Core\Admin\Admin` and `…\Core\Frontend\Frontend` — classes that do not
  exist. `class_exists()` said no and boot skipped them without a word: **no admin
  screens, and a visitor to the contact page saw the literal text
  `[cafecore_contact_form]`** instead of a form. Menu, gallery, tracking and
  checkout were equally dead; the reservation form survived only because
  `ReservationsModule` registers it separately. Fixed with absolute class names.
- **A guest's contact message reached nobody.** `contact_message` was not among the
  default enabled events, so the dispatcher refused it, and a refused *event* is
  deliberately not logged; at the same time `Notifier::contact_handled()` returned
  `true` unconditionally, which suppressed the form's own `wp_mail()` fallback.
  With the shipped defaults that meant no email, no log row and no trace. The event
  is now enabled by default, and `contact_handled()` checks the setting first: when
  an owner deliberately turns it off it writes one `skipped` row explaining why and
  returns `false` so the plain mail fallback sends.
- **Clearing the contact address silenced the form.** A saved-but-empty
  `contact.email` made `Settings::get()` return `''` (a default only covers a
  missing key), so `wp_mail('')` was called and failed quietly. It now falls back to
  the site admin address.

### Added — Phase 9 follow-up
- `cafepresso/includes/Core/Diagnostics.php` — records every module that could not be
  loaded: a `WP_DEBUG` log line, an admin notice naming the missing classes, an
  option for support, and `problems()` for tests and the smoke harness. A skipped
  module used to be completely silent, which is how the bug above survived six
  phases of green tests.
- `Core\Plugin::render_boot_problem_notice()` — the owner-facing notice.
- Three regression tests in `WiringTest` (one of them source-level, because
  `class_exists()` on a misspelt name is quiet) and two in `NotificationsTest` that
  assert the behaviour **at the shipped defaults** rather than at a hand-written
  event list — the existing test set every event explicitly, which is exactly why it
  never saw the bug.
- `dev/wordpress-smoke.sh` now runs. It downloads WordPress 6.7 and the SQLite
  drop-in from `codeload.github.com` (wordpress.org is filtered here), unpacks with
  PHP when `unzip` is missing, and installs through `wp_install()` rather than
  wp-cli. Two harness bugs that made it lie were fixed: a download guard that
  accepted a half-downloaded tree, and HTTP checks against pretty URLs that the
  built-in server answered with the front page (so they could not fail). It now
  asserts the rendered *content* of every provisioned page.

### Added — Phase 9: QA
- **Four executable audits**, each with a `--self-test` that injects a known
  violation and fails if the rule does not fire — a checker that has never failed
  is decoration:
  - `tools/check-accessibility.php` — renders seven real screens (dashboard,
    booking form, contact, gallery, tracking, notifications, the public menu) and
    inspects them: unlabelled or unassociated controls, images without `alt`,
    duplicate ids, unnamed buttons and links, heading jumps, positive tabindex,
    forms without a submit, unnamed dialogs, hard-coded RTL/LTR and `align=`.
  - `tools/check-contrast.php` — resolves the design tokens through their `var()`
    chain and computes WCAG 2.1 ratios for the 30 colour pairs the product
    actually uses.
  - `tools/check-responsive.php` — fixed widths, unbreakable `min-width`s,
    non-shrinking grids and `nowrap` at the 320px floor, ignoring declarations
    that only apply once the viewport is already wide.
  - `tools/check-behaviour.js` — the real `menu.js` and `reservations.js` in a
    jsdom DOM: search, sorting, pagination, dialog open/Escape/focus-return,
    party-size slot filtering, and the message a no-slot submit gets.
- `tools/qa.sh` — one command for lint, standards, the suite and all four audits,
  stopping at the first failure and naming the gate in the log.
- `.github/workflows/qa.yml` — a PHP 7.4/8.1/8.3/8.5 matrix, a jsdom job and the
  WordPress smoke job. It has now run: the first six attempts all failed (PHP 7.4
  job: `str_contains` in tests; jsdom job: dependency needing Node ≥ 22.22), both
  are fixed and every job is green.
- `dev/wordpress-smoke.sh` now also asserts the custom tables exist, both cron
  jobs are scheduled, the five-minute schedule is registered, a dispatch with no
  provider configured neither throws nor sends, the dispatch writes a log row, and
  the dashboard and notifications screens render without a fatal.
- `Phase9Test` (11 tests) pins the contrast floor of every text token, the focus
  rings, theme/plugin colour agreement, the uninstall cleanup and the cart
  throttle, so none of this can silently regress.

### Changed — Phase 9
- `--cp-terracotta-500/600`, `--cp-sage-500/600` and `--cp-clay-400` are darker.
  **This changes the look of every screen** — the accent is now `#A3592B` instead
  of `#C97B4A`. It is the same hue family, chosen because the old value could not
  carry white text; a site that overrode the accent in the Customizer is
  unaffected.
- `window.cafecore.api` and the `restUrl`/`nonce` values it used are gone. A child
  theme or plugin that called them was calling routes that never existed.

### Fixed — Phase 9
- **Focus rings were removed from every text input** (`outline: none` with a faint
  glow as the only replacement). A keyboard user could not see the field they were
  tabbing into. Inputs now keep a real 2px `--cp-color-focus` ring on `:focus`, so
  it does not depend on `:focus-visible` support.
- **The palette failed WCAG AA.** White on `#c97b4a` was 3.27:1 and links on cream
  4.03:1. Terracotta and sage were darkened (5.22:1 and 5.54:1 with white) across
  `tokens.css`, `theme.json`, `inc/assets.php`, the editor CSS, the category-colour
  default and the `frontend.css` fallbacks; a test now fails if the theme and the
  plugin disagree.
- **The active menu category was white text on an owner-chosen colour**, which no
  contrast guarantee can cover. It is now ink text on a 16% tint of that colour
  (`color-mix`), with the plain surface as the fallback.
- **A form field's edge used the decorative border** (1.3:1) instead of the strong
  one (3.5:1). Inputs in the theme and the plugin now use
  `--cp-color-border-strong`.
- **The product dialog was unnamed and dropped focus.** It had no `role`, no
  `aria-modal`, no accessible name; Escape only worked through the native
  `<dialog>`, and closing left focus on `<body>`. It is now a named modal,
  Escape-aware on the dialog itself (so the fallback path closes too), and focus
  returns to the trigger.
- **The public cart endpoint had no throttle** while every other public writer did.
  40 writes / 5 minutes per hashed address, checked before any cart work.
- **The shared JS shipped an API to nowhere.** `window.cafecore.api` posted to
  `cafepresso/v1/…`, a namespace the plugin never registers, and `Assets.php` even
  handed it a `wp_rest` nonce. Nothing called it yet; it was removed, together with
  the misleading `restUrl`/`nonce` localisation and the architecture doc's promise
  of `X-WP-Nonce` on endpoints that do not exist.
- **Two selector injections** made safe: the menu dialog id and the pagination
  state are now escaped before becoming part of a selector (`CSS.escape` with a
  fallback), so an odd data attribute cannot take a click handler down.
- **The checkout form was unsubmittable without saying why.** With `PlaceOrder` not
  ready, the template rendered six live inputs and no button. The fields are now
  wrapped in a disabled `<fieldset>` with the status message that was already
  there, and rule **A10** of the accessibility audit enforces that pattern.
- `dev/render-*-preview.php` use `require_once`, so the accessibility audit can
  render the menu, checkout and reservation previews in-process.

### Added — Phase 5: Reservations
- **Tables** (`Reservations\TableRepository`, `Admin\TablesPage`,
  `templates/admin/tables.php`, `CafePresso → Tables`): name, short code, seats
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

### Added — Phase 8: Notifications
- **Event and channel layer** (`Notifications\Event`, `Notifications\Channels\Channel`):
  an event is plain data with two audiences — the **owner** and the **guest** — a
  plain-text body that flattens with its links, an SMS-safe cut that always keeps
  the link whole, and a fingerprint that ignores the person's name so a retyped
  confirmation is still recognised as the same message.
- **Four channels**: **admin notice** (stored in an option, dismissible per notice,
  expires after a day — the channel a cafe actually watches during service),
  **email** (`wp_mail()`, so whatever SMTP plugin the site uses keeps working; a
  `From` on the site's own domain to avoid SPF failures, and a guest `Reply-To` on
  customer messages), **SMS** (Kavenegar, Ghasedak, MelliPayamak behind one
  interface, 5-second timeout, provider errors parsed and scrubbed of the API key)
  and **WhatsApp** (link mode by default; the Cloud API only when the owner turns it
  on *and* supplies a token and phone-number id).
- **Dispatcher with four gates** — event enabled, channel enabled, channel can
  deliver, not sent in the last minute — where **every** outcome is logged,
  including the ones that sent nothing. A channel that throws is caught, logged and
  does not stop the other channels; a dead mail server must not cost the owner the
  admin notice.
- **Log** (`Notifications\Log`, `{prefix}cafecore_notifications_log`): one row per
  attempt with a **masked** recipient, the error, the attempt count and a payload
  hash. A log that becomes a contact list is a privacy problem, so the full address
  is never stored.
- **Retry** (`Notifications\Retry`, `cafecore_notification_retry` five-minutely):
  failed sends are queued with the message itself (the log only holds a hash), one
  more attempt each pass, three attempts then given up on, entries expire after 15
  minutes so nobody gets yesterday's confirmation.
- **Handlers** (`Notifications\Notifier`): new reservation (owner + guest, with the
  guest wording following the real status — a pending request never reads as
  "confirmed"), confirmation, cancellation, new order with the line items and
  formatted total, order status changes, and the contact form — which now claims
  the message through `cafecore/contact/handled` instead of sending its own mail,
  so it gets the log, the channels and the retry queue like everything else.
- **wp-admin surface** (`Notifications\AdminNotices`): pending notices are drawn
  on every admin screen for a user who can act on them, with their links and a
  shortcut to the full list. Never duplicated on the notifications screen itself.
- **Notifications screen** (`Admin\NotificationsPage`, `templates/admin/notifications.php`):
  channel health before the owner has to wonder ("SMS is on but has no API key"),
  a **send-a-test** button, the last 50 attempts with the reason nothing went out,
  "retry now", dismiss and per-row delete. The settings themselves stay on the
  schema-driven settings screen, so there is still one write path.

### Fixed — Phase 8
- `OrderStatus::normalize()` returns the short slug while the constants carry the
  `cp-` prefix; the notifier compared against the constant, so **every new order
  was announced twice** (once as `received`, once as the real status). Caught by the
  notification test and fixed by comparing the normalised slug.
- `Pages::url()` now accepts query args, so a booking token or a QR source is
  appended through one helper instead of being hand-built at each call site.
- An SMS longer than the limit no longer truncates its own booking link: the link is
  budgeted for first and the body is shortened around it.

### Added — Phase 7: Theme, demo content and the last three pages
- **Gallery page** (`Frontend\Gallery`, `[cafecore_gallery]`, `templates/gallery.php`):
  a photo grid fed by `general.gallery` (comma-separated ids) through the new
  `Helpers\Media`, which accepts every shape the UI produces (string, id array, the
  media picker's `['id' => n]`) and silently drops attachments that no longer exist.
  Real `width`/`height` from the attachment metadata, `loading="lazy"`, and every tile
  is a plain link to the full-size file — the lightbox is layered on top.
- **Contact page** (`Frontend\Contact`, `[cafecore_contact_form]`, `templates/contact.php`):
  name / email-or-phone / message, a honeypot, a nonce, and `wp_mail()` to the public
  address with `Reply-To`. The phone, address, socials and the week's hours are printed
  beside the form, so a site whose mail is broken is still a useful page. A
  `cafecore/contact/handled` filter lets Phase 8 take the message over instead.
- **Order tracking page** (`Frontend\Tracking`, `[cafecore_order_tracking]`,
  `templates/tracking.php`): the guest types the order number **and** the phone from
  the receipt; both are normalised (`Sanitizer::phone()`, Persian digits accepted)
  before the order is shown. Four-step timeline; a cancelled order shows no completed
  step and an explicit note. Says "not available" when WooCommerce is missing instead
  of pretending the order does not exist.
- **`Pages::definitions()` is complete** — `gallery`, `contact` and `tracking` are now
  `ready => true`, so `Pages::install()` provisions them and an existing site
  self-heals on the next request.
- **Header split into parts** — `template-parts/header/{site-branding,navigation,actions}.php`
  — and the header's "View menu" button, cart link and open-status badge are now
  individually replaceable by a child theme.
- **Front page sections** — `template-parts/sections/{featured,hours,reservation-cta}.php`
  with `inc/sections.php` supplying the data (featured items through the menu
  normaliser, the week's hours, the reservation CTA). Each section disappears when it
  has nothing to say; no empty band of colour on a fresh install.
- **Footer social profiles** from `contact.social`, with text labels rather than an
  icon font (no extra request, and screen readers get a real name).
- **Customizer** (`cafepress/inc/customizer.php`, `assets/js/customize-preview.js`):
  one panel — primary, accent, surface and ink colours, corner radius, content width,
  sticky header, open-status badge. Every setting writes a CSS custom property that
  `cafepress_inline_tokens()` already reads, so the Customizer cannot produce invalid
  CSS, and a child theme can override a single token. `postMessage` live preview, no
  build step, no jQuery.
- **WooCommerce templates**: `archive-product.php`, `single-product.php`,
  `cart/cart.php`, `checkout/form-checkout.php`, `myaccount/my-account.php` — built on
  WooCommerce's own hooks and loop parts so extensions keep working, with
  `assets/css/shop.css` (loaded only when WooCommerce is active) doing the visual work.
  The cart collapses into stacked rows on a phone instead of scrolling sideways.
- **Three demo presets** (`Demo\Presets`: coffee shop, bakery, restaurant) with an
  honest installer (`Demo\Installer`): settings, hours, categories, products, option
  groups, tables and extra pages. Idempotent by slug, never destructive — a menu that
  already has items is left untouched and the report says so — and a `$dry_run` mode
  that walks the same code path, so the admin screen's numbers cannot drift from the
  button's behaviour.
- **Demo content screen** (`Admin\DemoPage`, `templates/admin/demo.php`,
  `CafePresso → Demo content`): one card per preset showing exactly what would be
  created (counted by a dry run), what was installed last, and the full report of the
  last run.
- **Wizard's last step asks for a preset** (`none` is the default): a fresh install can
  start from a plausible cafe, but nothing is installed unless the owner picks one.
- **`dev/wordpress-smoke.sh`** is no longer a stub: it downloads WordPress and the
  SQLite drop-in, links the working tree in as the plugin and theme, activates, installs
  a preset twice, asserts the CPT/taxonomy/template surface, starts PHP's built-in
  server and checks that `/menu/`, `/gallery/`, `/contact/`, `/order-tracking/` answer
  200 and render, plus a 404 that stays a 404 and a fatal-free `debug.log`.

### Fixed — Phase 7
- `Helpers\Media::ids()` drops a **negative** id instead of `abs()`-ing it: a typo in
  the gallery option must not become a real photo.
- `Frontend\Tracking::lookup()` reports `fields` for a half-filled form even when
  WooCommerce is absent — the guest's mistake should not be blamed on the shop.
- `Frontend\Contact` reads every superglobal through `Helpers\Input`, so the standards
  audit sees no direct `$_POST`/`$_GET` access in a public handler.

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
- Project skeleton: `cafepress/`, `cafepresso/` module folders, `dev/`, `tools/`.

### Verified
- `bash tools/lint-php.sh` → `OK: 2 files linted, 0 errors` (PHP 8.5.13 via
  `@php-wasm/cli`, since no system PHP is installable in the sandbox).
- `php tools/run-tests.php` → runner operational, no product tests yet.
- `php tools/check-standards.php` → no product source files yet, as expected.

### Notes
- No product source code has been written yet. Nothing in this release claims a
  working theme or plugin; Phase 1 starts with the plugin kernel, autoloader,
  migrator, settings schema and the theme foundation.
