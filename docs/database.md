# CafePresso – Database & Data Model

> Part of the Phase 0 deliverable. Every table here is created by
> `CafePresso\CafeCore\Core\Migrator` and versioned through the option
> `cafecore_db_version`.

---

## 1. Design rules

1. **Prefer WordPress primitives.** A CPT or taxonomy earns its place when it
   benefits from revisions, the block editor, SEO plugins, WPML, or admin list
   tables. Custom tables win when we need atomic constraints, high row counts,
   or single-purpose fast queries.
2. **Every custom table** has: `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`,
   `created_at`, `updated_at` (`DATETIME`, UTC), and an index supporting its
   primary read pattern. FKs are declared only where the referenced row must not
   vanish (and only when `InnoDB` is confirmed; otherwise enforced in PHP).
3. **Times** are stored in UTC (`DATETIME`, not `TIMESTAMP`, to dodge the
   2038 problem and `tz` conversion surprises). Local display is computed from
   the site timezone.
4. **Money** is stored as `DECIMAL(15,4)` in *WooCommerce's* base currency unit
   — never as float, never converted for display in the DB.
5. **Nothing is deleted on uninstall without explicit consent** (§7).

Character set: `utf8mb4`, collation `utf8mb4_unicode_ci` (from `$wpdb->get_charset_collate()`).

---

## 2. WordPress-native entities

### 2.1 `cp_menu_item` (CPT)

| Aspect | Value |
|---|---|
| `public` | `true` (needed for single product URLs + SEO) |
| `show_in_rest` | `true` |
| `has_archive` | `false` (the menu page is a WooCommerce-free template page) |
| `menu_icon` | `dashicons-coffee` |
| `supports` | `title`, `editor`, `excerpt`, `thumbnail`, `page-attributes`, `custom-fields`, `revisions`, `author` |
| `rewrite` | `menu-item` slug, filterable via `cafecore/menu/item_slug` |
| `capability_type` | `cp_menu_item` → maps to `cafecore_manage_menu` for editing |
| Status proxy | `post_status` `publish` / `draft` / `private` for publish state; `_cp_stock_status` meta for availability |

**Post meta (registered with `register_post_meta`, all sanitized):**

| Meta key | Type | Notes |
|---|---|---|
| `_cp_price` | number | base price |
| `_cp_sale_price` | number | empty = no sale |
| `_cp_sale_starts_at` / `_cp_sale_ends_at` | string (datetime) | timed offers; validated server-side |
| `_cp_stock_status` | string | `instock` \| `outofstock` \| `onbackorder` |
| `_cp_prep_time` | integer | minutes, 0–600 (out of range falls back to 0) |
| `_cp_is_popular` | int (0/1) | stored as 0/1, never PHP `false` (see `docs/testing.md` §4) |
| `_cp_is_featured` | int (0/1) | special offers flag |
| `_cp_badge` | string | e.g. "New" (free text, escaped on output) |
| `_cp_gallery` | array<int> | attachment ids |
| `_cp_allergens` | array<string> | controlled vocabulary |
| `_cp_ingredients` | string | long text |
| `_cp_nutrition` | array | `calories`, `caffeine`, `sugar`, `fat` (integers) + `notes` |
| `_cp_option_groups` | array | **snapshot** of selected option groups with prices (see §2.3) |
| `_cp_wc_product_id` | integer | bridge to WooCommerce product |
| `_cp_sort_order` | integer | menu ordering within category |
| `_cp_customizable` | int (0/1) | allow notes / options |

Hard bounds enforced by `ProductMeta::sanitize()`: money is clamped to
`0 … 1e9` and rounded to 4 decimals, datetimes are stored as UTC
`Y-m-d H:i:s` and a non-existent date (e.g. `2026-02-30`) is rejected instead of
being rolled over. `_cp_stock_status` only accepts the three known values.

**Option-group snapshot shape** (`_cp_option_groups`, also the shape returned by
the preset REST endpoint):

```
{ id, preset_id?, title, description, selection: single|multiple,
  required, min_selected, max_selected,
  options: [ { id, label, price_delta, is_default, is_active, sku_suffix } ] }
```

Invariants guaranteed by `OptionGroup::sanitize_groups()` and re-checked by
`PriceResolver`: ≤12 groups, ≤30 options per group, unique ids, one default for a
required single group, `min`/`max` always satisfiable, inactive options invisible
to pricing.

### 2.2 `cp_menu_category` (taxonomy, hierarchical)

Attached to `cp_menu_item`. Public, REST, `rewrite => ['slug' => 'menu-category']`.

**Term meta:** `_cp_image_id` (int), `_cp_icon` (string — dashicon/svg key),
`_cp_color` (hex), `_cp_sort_order` (int), `_cp_is_active` (bool),
`_cp_wc_category_id` (int).

### 2.3 Option groups

Two layers:

* **Preset**: CPT `cp_option_group` (private, `public => false`, `show_ui => false`
  — it has no screen of its own, it is edited through *CafePresso → Add-ons &
  options*, `supports => title` only),
  meta `_cp_options` = ordered array of
  `{ id, label, price_delta, is_default, is_active, sku_suffix }`,
  meta `_cp_selection_type` = `single` \| `multiple`,
  meta `_cp_min_selected` / `_cp_max_selected` (clamped to a satisfiable range),
  meta `_cp_required` (stored 0/1),
  meta `_cp_applies_to` (array of taxonomy term ids, for suggestions only — a
  preset is *copied* into a product when assigned).
* **Product snapshot**: `_cp_option_groups` post meta on the product holds a
  deep copy, so editing a preset never rewrites sold products and historical
  orders still resolve. This is the deliberate "copy-on-assign" decision from
  `architecture.md §11.7`.

### 2.4 `cp_menu_tag` (taxonomy, non-hierarchical)

Free tagging: `vegan`, `sugar-free`, `spicy`, `seasonal`…

There is no gallery post type and no message post type. A product's
`_cp_gallery` meta is a list of attachment ids for its additional images; a
contact message is delivered as a notification (admin notice and/or email) and
is not stored as a post.

---

## 3. Custom tables

### 3.1 `{prefix}cafecore_special_hours`

Dated opening-hours exceptions (holidays, late openings, private events). One row
per date; `UNIQUE(date)`.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | no | AI | PK |
| `date` | DATE | no | | site timezone, **UNIQUE** |
| `is_closed` | TINYINT(1) | no | 0 | 1 = closed all day |
| `open_time` / `close_time` | TIME | yes | NULL | NULL when closed; `close > open` validated in PHP |
| `note` | VARCHAR(190) | yes | '' | shown to staff only |
| `created_at` / `updated_at` | DATETIME | no | | UTC |

`Options\SpecialHours` caches lookups per request and exposes
`save()` / `delete()` / `for_date()` / `range()` / `upcoming()` / `flush_cache()`.
`Options\OpeningHours` consults it *before* the weekly schedule, so an exception
always wins. Weekly hours themselves live in the `cafecore_settings` option
(`hours.weekly`), not in a table, so a theme switch or plugin reinstall cannot
lose them.

### 3.2 `{prefix}cafecore_tables`

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | no | AI | PK |
| `name` | VARCHAR(120) | no | | display name ("Terrace 3") |
| `code` | VARCHAR(32) | no | | **UNIQUE** human/QR-safe code (`T3`, `A01`) |
| `capacity` | SMALLINT UNSIGNED | no | 2 | seats |
| `zone` | VARCHAR(60) | yes | NULL | salon / terrace / vip |
| `sort_order` | INT | no | 0 | |
| `is_active` | TINYINT(1) | no | 1 | |
| `created_at` / `updated_at` | DATETIME | no | | UTC |

Indexes: `PRIMARY(id)`, `UNIQUE(code)`, `KEY(is_active, sort_order)`.

### 3.3 `{prefix}cafecore_reservations`

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | no | AI | PK |
| `customer_name` | VARCHAR(120) | no | | sanitized |
| `customer_phone` | VARCHAR(32) | no | | normalized digits |
| `customer_email` | VARCHAR(190) | yes | NULL | |
| `party_size` | SMALLINT UNSIGNED | no | 2 | 1..50 |
| `reserved_for` | DATETIME | no | | UTC instant of the slot |
| `slot_minute` | SMALLINT UNSIGNED | no | | minute-of-day in site tz (denormalized for indexing) |
| `table_id` | BIGINT UNSIGNED | yes | NULL | FK → `cafecore_tables` |
| `status` | VARCHAR(20) | no | `pending` | `pending` `confirmed` `seated` `completed` `cancelled` `no_show` |
| `notes` | TEXT | yes | NULL | |
| `source` | VARCHAR(20) | no | `web` | `web` `qr` `admin` `phone` |
| `token` | CHAR(32) | no | | guest access token (hashed lookup) |
| `created_at` / `updated_at` | DATETIME | no | | |

Indexes:
`PRIMARY(id)`, `UNIQUE KEY slot_table (reserved_for, table_id)`,
`KEY slot_minute (slot_minute)`, `KEY status_date (status, reserved_for)`,
`KEY phone (customer_phone)`, `KEY token (token)`.

> **Double-booking protection (as implemented in Phase 5).**
> `UNIQUE(slot_table)` is the *hard* guarantee: two concurrent `INSERT`s for the
> same table and instant cannot both succeed, and the repository turns the failed
> insert into the "that table was just taken" answer.
>
> The key cannot see a status, so a booking that no longer holds a table must
> not keep one: cancelling a booking sets `table_id = NULL`. Without that, the
> calendar showed the table free while the database refused the next guest who
> picked it. A **no-show keeps its table**, because that guest may still walk in
> and be seated. Migration `1.1.1` released the tables of rows cancelled before
> 2.0.1.
>
> Around it, `Reservations\Bookings` runs: re-read the day → take a slot lock →
> validate → insert → re-read and back out if a racing row won. The lock is an
> atomic `add_option()` keyed on `sha1(date|time|party)` with a 10-second expiry,
> not `GET_LOCK()`: MySQL named locks are per *connection* and a shared host may
> pool or recycle connections between requests, while an option row always
> serialises writers. The lock is only an optimisation — the post-insert re-read
> is what makes the answer correct when the lock is ignored (object cache off,
> two PHP workers, a read replica).
>
> Capacity is counted **live** with `SELECT … WHERE reserved_for BETWEEN day
> AND day` and summed in PHP, so there is no counter to drift. The
> `cafecore_reservation_slots` table below therefore stays unused for now — it is
> created by the migrator so an upgrade will not need a second migration if a
> future phase needs a cached counter.

### 3.4 `{prefix}cafecore_qr_codes`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT UNSIGNED PK AI | |
| `label` | VARCHAR(120) | "Menu – entrance", "Table 3" |
| `token` | CHAR(16) | **UNIQUE**, URL-safe, used in the stable redirect |
| `target_type` | VARCHAR(16) | `menu` \| `table` \| `custom` |
| `target_ref` | VARCHAR(190) | `''` for `menu`, the table `code` for `table`, an absolute URL on this site for `custom` |
| `downloads` | INT UNSIGNED | counter, owner fetching a PNG/SVG (since 1.0.0) |
| `scans` | INT UNSIGNED | counter, a guest scanning the printed code (since 1.1.0) |
| `created_at` / `updated_at` | DATETIME | |

Indexes: `PRIMARY(id)`, `UNIQUE(token)`, `KEY(target_type)`.

The printed QR encodes `https://site/?cafecore_qr={token}`. Changing the menu
page slug only requires updating `target_ref`, never reprinting.

As implemented in Phase 3 (`QR\QrCode`):

* `token` — 16 chars of `[a-z0-9]`, minted once by `QrCode::new_token()`
  (≈82 bits). It is **never rotated on edit**; a rename must not invalidate a
  printed sticker. Read back through `by_token()`, which only accepts
  `^[a-z0-9]{4,32}$` so a token can never carry SQL or markup.
* `target_type = menu` → stored `target_ref` is always `''`; the URL is resolved
  at scan time from `Pages::url('menu')`.
* `target_type = table` → `target_ref` is the table code, and the resolved URL is
  the menu plus `?table={code}` (filter `cafecore/qr/table_url`, so Phase 5 can
  point it at the reservation form without touching the printed code).
* `target_type = custom` → `target_ref` must parse to the same host as
  `home_url()`, otherwise the save is refused with the `url` error code. An open
  redirect through a printed QR is a phishing vector.
* `downloads` — incremented by `QrCode::count_download()` on every PNG/SVG render.
* `scans` — incremented by `QrCode::count_scan()` when a token that resolves to a
  row is redirected. A token that does not resolve 404s and counts nothing.
* Deleting a row makes its token 404. `QR\Redirect` deliberately does **not**
  fall back to the home page (404 is the honest answer for a retired sticker).

### 3.5 `{prefix}cafecore_notifications_log`

`id`, `event VARCHAR(40)`, `channel VARCHAR(20)`, `recipient VARCHAR(190)`,
`status VARCHAR(12)` (`queued|sent|failed|skipped`), `attempts TINYINT`, `last_error TEXT`,
`payload_hash CHAR(40)`, `created_at`, `updated_at`.
Index: `KEY(event, created_at)`, `KEY(status)`.

### 3.6 `{prefix}cafecore_reservation_slots` (derived cache, optional)

`id`, `slot_date DATE`, `slot_minute SMALLINT`, `capacity_total SMALLINT`,
`capacity_used SMALLINT`, `updated_at`.
`UNIQUE(slot_date, slot_minute)`. **Unused in Phase 5** — capacity is counted live
from `cafecore_reservations`. The table is kept (and created) as the place a
cached counter would go if live counting ever became hot; dropping it changes
nothing today.

---

## 4. Options

| Option | Autoload | Shape |
|---|---|---|
| `cafecore_settings` | yes | nested array, validated against the settings schema |
| `cafecore_db_version` | yes | string, currently `1.1.1` |
| `cafecore_db_error` | no | last `$wpdb` error during a migration, or absent |
| `cafecore_flush_rewrite` | no | transient-ish flag |
| `cafecore_page_menu` / `cafecore_page_reservations` / `cafecore_page_checkout` / `cafecore_page_contact` / `cafecore_page_tracking` | no | provisioned page ids |
| `cafecore_rlock_{hash}` | no | short-lived reservation slot lock (option, 10 s expiry) |
| `cafecore_notification_retry` | no | `{ log_id: { log_id, channel, event, added_at } }`, 15-minute TTL, at most 25 entries |
| `cafecore_notification_retry_lock` | no | write lock around the queue (option, 10 s expiry) |
| `cafecore_notification_retry_result` | no | summary of the last retry pass |
| `cafecore_notification_test` | no | queued test message from the Notifications screen |
| `cafecore_admin_notices` | no | pending admin notices, 24-hour TTL |
| `cafecore_boot_problems` | no | `{ module_name: first_seen_utc }` for modules that failed to resolve |

Rate-limit buckets are transients (`get_transient` / `set_transient`), keyed by a
salted hash of the client, so they expire on their own and never store an IP
address in plain text.

### `cafecore_settings` schema (abridged)

```
general:      business_name, tagline, logo_id, numeral_system(latin|persian),
              date_format(jalali|gregorian), admin_rtl(bool),
              delete_data_on_uninstall(bool), debug_mode(bool)
contact:      phone, email, address, map_lat, map_lng, map_url,
              social{instagram, telegram, x, youtube, tiktok, tripadvisor}
hours:        weekly{ monday..sunday: { closed, open, close } }, slot_resolution,
              last_reservation
menu:         page_id, per_page, layout(grid|list), default_sort, show_out_of_stock,
              show_search, show_category_bar, enable_ordering(bool)
qr:           fg_color, bg_color, error_level(L|M|Q|H)
reservations: enabled, max_party_size, min_notice_minutes, max_days_ahead,
              require_approval, allow_table_choice, daily_capacity (guests per slot,
              0 = no cap), turn_minutes, closed_weekdays[], form_rate_limit (per phone,
              per hour)
orders:       enabled, service_dine_in, service_pickup, service_delivery, delivery_fee,
              min_order, invoice_footer, thank_you_note
notifications:channels[admin,email,sms], events[], admin_recipients, from_name,
              from_email, sms_provider, sms_api_key, sms_sender
advanced:     contact_rate_limit (per visitor, per hour)
```

`general.date_format` chooses the calendar guests read: `jalali` (the default)
prints reservation and notification dates in the Persian calendar, `gregorian`
leaves them as WordPress formats them. `general.debug_mode` writes the
integration errors that are caught on purpose to the PHP error log.

Every key has an entry in `Options\Schema` with `type`, `default`,
`sanitize_callback`, `validate_callback` and `capability`. Unknown keys are
dropped on save (whitelist), so no arbitrary option injection is possible.

---

## 5. Relationships

```
cp_option_group (preset)
      │ copy-on-assign
      ▼
cp_menu_item ──(many-to-many)── cp_menu_category   [hierarchical]
      │                          cp_menu_tag
      │ _cp_wc_product_id
      ▼
WC_Product ── cart line ⇄ order item meta (options snapshot)

cafecore_tables 1 ──── n cafecore_reservations (nullable table_id)
cafecore_qr_codes ──(by token)──► menu page | table | custom URL
```

---

## 6. Migration & upgrade

```php
final class Migrator {
    const VERSION = '1.1.1';
    public function migrate(): void {
        $installed = (string) get_option('cafecore_db_version', '0');
        foreach ($this->steps() as $version => $callback) {   // ordered
            if (version_compare($installed, $version, '<')) {
                $callback();
                update_option('cafecore_db_version', $version, true);
            }
        }
    }
}
```

| Step | What it does |
|---|---|
| `1.0.0` | Creates the six tables |
| `1.1.0` | Adds `cafecore_qr_codes.scans` |
| `1.1.1` | Sets `table_id = NULL` on reservations that are already `cancelled`, so the unique key stops holding their table |

* Steps are append-only. A released step is never edited; corrections go in a
  new step. This keeps already-sold sites upgradable.
* `dbDelta()` is used for every `CREATE TABLE` so column updates are automatic.
* Migration runs on `activation` **and** on `plugins_loaded` when the stored
  version is behind (covers updates that don't re-run activation).
* A `cafecore_db_error` admin notice surfaces any `$wpdb->last_error` during
  migration instead of failing silently.

---

## 7. Uninstall policy (must-read)

`uninstall.php`:

1. Loads `cafecore_settings`; reads `general.delete_data_on_uninstall`.
2. Applies filter `cafecore/uninstall/should_delete_data` (default = the setting).
3. If **not** authorized → deletes only: cron events, transients
   (`cafecore_*`), the `cafecore_flush_rewrite` flag. **CPTs, taxonomies, tables
   and options stay.** This is the default.
4. If authorized → deletes posts of every `cp_*` CPT, terms, all `cafecore_*`
   tables, `cafecore_*` options. A confirmation checkbox and a warning in the
   settings screen are the only ways to enable it, and the string spells out
   exactly what will be destroyed.

---

## 8. Backup & restore notes

Users are advised (docs/user-guide.md) to take a DB backup before enabling
"delete data on uninstall". There is no export/import tool: a restore is a
database restore of the `cafecore_*` tables and options plus the `cp_*` posts
and terms.
