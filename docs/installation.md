# CafePress – Installation & Upgrade Guide

---

## 1. Requirements

| Component | Minimum | Recommended |
|---|---|---|
| PHP | 7.4 | 8.1 – 8.3 |
| WordPress | 6.0 | 6.7+ |
| MySQL / MariaDB | 5.7 / 10.3 (InnoDB, `utf8mb4`) | 8.0 / 10.6 |
| WooCommerce | 7.0 *(required and active before activation)* | 9.x |
| Elementor | 3.5 *(optional)* | 3.25+ |
| Memory limit | 128 MB | 256 MB |
| `max_execution_time` | 30 s | 60 s (demo import) |

WooCommerce is **required** and must be active before activating either Cafe Core or the CafePress theme. Elementor remains optional:
* CafePress menu entries can link to published, simple WooCommerce products. Their name, description, price, stock and image are read live from WooCommerce; CafePress categories, option groups and allergen details remain on the menu entry.
* without Elementor → shortcodes and page templates render the same content.

---

## 2. Install from ZIP

1. **Back up** your site (files + database). Always.
2. Install and activate **WooCommerce** first (*Plugins → Add New*).
3. WP Admin → *Plugins → Add New → Upload Plugin* →
   `cafe-core-1.1.0.zip` → **Install Now** → **Activate**.
   * Cafe Core owns the menu data and requires WooCommerce to be active.
4. WP Admin → *Appearance → Themes → Add New → Upload Theme* →
   `cafepress-1.1.0.zip` → **Install** → **Activate**.
5. The **CafePress setup wizard** opens automatically
   (`CafePress → Dashboard → Run setup wizard`).
6. Install Elementor if desired (*Plugins → Add New* → **Elementor**).

### Where the archives come from
The release ships two files, built from the tagged commit by
`tools/build-release.sh`:

| File | Installs into |
|---|---|
| `cafe-core-1.1.0.zip` | `wp-content/plugins/cafe-core/` — **install and activate first** |
| `cafepress-1.1.0.zip` | `wp-content/themes/cafepress/` |

`SHA256SUMS.txt` and `MANIFEST.txt` sit beside them: check the checksum if the
download came from anywhere other than the project page.

### Alternative: manual upload
Unzip both archives into `wp-content/plugins/cafe-core/` and
`wp-content/themes/cafepress/`, then activate in the admin. The archives already
contain exactly one top-level directory, so `unzip` needs no `--strip-components`.

### Multisite
Network-activate Cafe Core; each site gets its own tables (prefixed per site) on
first load. Per-site settings are independent.

---

## 3. Post-install checklist

- [ ] *CafePress → Settings → Business*: name, phone, WhatsApp number, address
- [ ] Upload logo + favicon (*Appearance → Customize → Identity*)
- [ ] Set opening hours (*CafePress → Opening Hours*)
- [ ] Create at least one menu category and one product
- [ ] Publish the menu page (*CafePress → Digital Menu* shows the assigned page;
      create it if missing with one click)
- [ ] Generate a QR code (*CafePress → QR Code*) and test-scan it with a phone
- [ ] If ordering: enable it in *Settings → Orders*, choose service types
- [ ] If reservations: create tables (*CafePress → Tables*), set slot length and
      capacity in *Settings → Reservations*
- [ ] Set the timezone in *Settings → General* (critical for reservations)

---

## 4. Page setup

Cafe Core creates the required pages on activation (if absent), each with the
matching page template or shortcode:

| Page | Template / shortcode |
|---|---|
| Digital Menu | template `templates/page-menu.php` (theme) / `[cafecore_menu]` |
| Reservations | template `templates/page-reservations.php` / `[cafecore_reservation_form]` |
| Gallery | `[cafecore_gallery]` |
| Contact | `[cafecore_contact_form]` |
| Order tracking | `[cafecore_order_tracking]` |
| My account | WooCommerce page (restyled by the theme) |

Pages are created as **drafts** if a page with the same slug already exists —
nothing is overwritten.

---

## 5. Emails

Notifications use `wp_mail()`. For reliable delivery on shared hosts install an
SMTP plugin (e.g. WP Mail SMTP) and configure it. Cafe Core ships an
"email channel" that merely calls `wp_mail()`; it does not include an SMTP
service.

Sender address can be set in *Settings → Notifications → Email*, and it is
validated against the site domain to avoid SPF failures.

---

## 6. Upgrade

1. Back up.
2. Replace the plugin folder / theme folder with the new version (or use the
   updater).
3. Cafe Core detects a newer `cafecore_db_version` and runs pending migrations
   automatically on the next request. Migrations are append-only (§`docs/database.md §6`).
4. Check *CafePress → Dashboard* for any migration warning notice.

Downgrading is not supported; restore the backup instead.

---

## 7. Uninstall / data retention

**Default:** uninstalling Cafe Core keeps all data (menu, reservations, tables,
settings). Only cron events and transients are removed.

To have data removed on uninstall, enable
*CafePress → Settings → Advanced → “Delete all CafePress data on uninstall”*.
Read the warning — it is irreversible. See `docs/database.md §7`.

Switching **themes** never deletes data: the theme stores only Customizer
presentation options.

---

## 8. Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| Menu page 404 | rewrite rules not flushed | *Settings → Permalinks → Save*, or deactivate/reactivate the plugin |
| QR scans to 404 | menu page not published | publish the page, or re-point the QR target |
| Reservations show wrong hours | WordPress timezone not set | *Settings → General → Timezone* |
| Ordering buttons missing | WooCommerce inactive or ordering disabled | activate WooCommerce, enable in *Settings → Orders* |
| Elementor widgets missing | Elementor inactive or out of date | activate Elementor ≥ 3.5 |
| Prices show `0` | linked WooCommerce product has no price, or a standalone CafePress item has no price | set a WooCommerce product price or `_cp_price` |
| SMS not sent | provider key missing/invalid | *Settings → Notifications → SMS*, check the log |
| White screen after update | PHP version below 7.4 | upgrade PHP (the plugin guard also shows a notice) |
