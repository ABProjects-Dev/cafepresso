# CaféPress — Translation guide (English + Persian today)

> Rule of this document: numbers are measured, not estimated. The ones below
> come from `php tools/build-fa.php`, which prints `translated/total` per
> package.

---

## 1. What is translated

| Package | Strings | Persian | File |
|---|---|---|---|
| `cafe-core` (plugin) | 1156 | 1156 | `cafe-core/languages/cafe-core-fa_IR.po` → `.mo` |
| `cafepress` (theme) | 93 | 93 | `cafepress/languages/fa_IR.po` → `.mo` |
| **total** | **1249** | **1249** | |

13 of the plugin strings are plural entries (`_n()`). Persian declares
`nplurals=1` — there is one form for every count, so `_n( '%d table', '%d tables', 5 )`
prints «۵ میز» with no separate plural branch. 11 strings carry a `msgctxt`;
`_x( 'Ready', 'order status' )` is «آماده» while an uncontextual `Ready`
translated separately would be a different entry.

The theme repeats about 40 strings that also exist in the plugin on purpose: a
theme has to be translatable when the plugin is not installed.

## 2. How the catalogue is produced

`msgfmt`, `xgettext` and `msginit` are not available on the build box, so the
three pieces they would provide are in `tools/`:

| Command | What it does |
|---|---|
| `php tools/make-pot.php` | tokenises the source and writes `*/languages/*.pot`. Literal arguments only — a call with a variable in it is reported by `--problems` instead of being shipped as a half-sentence. |
| `php tools/build-fa.php` | merges the dictionaries in `tools/i18n/` into PO files **in template order**, so the POT decides entry order, references and plural structure. Fails on a dictionary key that no longer exists in the source. `--check` fails when the committed PO is stale. |
| `php tools/po2mo.php <file.po>` | compiles to the binary MO WordPress reads. |
| `php tools/check-i18n.php` | compares every translation's format specifiers, positional style, newlines and literal `%` against its source. |

All four run inside `tools/qa.sh` and in CI, so a translation cannot drift away
from the source without a red build.

### Editing translations

Edit `tools/i18n/parts/*.php` (plain PHP arrays: `'English' => 'فارسی'`), then:

```bash
php tools/build-fa.php
php tools/po2mo.php cafe-core/languages/cafe-core-fa_IR.po
php tools/po2mo.php cafepress/languages/fa_IR.po
php tools/check-i18n.php
```

The `.po` files are generated — hand-editing them gets overwritten, and
`build-fa.php --check` will report it.

## 3. The file name decides whether it works at all

WordPress resolves two different names, and neither warns when it finds nothing:

| Package | Name WordPress looks for |
|---|---|
| plugin | `{plugin-dir}/languages/cafe-core-{locale}.mo` — `<domain>-<locale>.mo` |
| theme | `{theme-dir}/languages/{locale}.mo` — `<locale>.mo` |

A friendly Persian pack for the *theme* therefore does nothing for the
*plugin*. This is pinned by a unit test (`i18n: the plugin catalogue is named
the way WordPress looks for it`), because it is invisible in the admin.

## 4. Loading order matters

Since WordPress 6.7 a text domain is resolved on first use and the answer is
cached for the request. Calling `__()` before `load_plugin_textdomain()` has
run means the domain is remembered as "no translation" and the page stays
English even with a perfect `.mo` on disk.

`Core\Plugin::load_textdomain()` therefore runs during boot, not on `init`:
it registers the directory *and* loads `cafe-core-{locale}.mo` immediately.

## 5. Persian decisions worth knowing

* **Calendar.** Jalali names (`Farvardin` → `فروردین`), weekdays, and the
  «امروز» / «تعطیل» vocabulary a shop owner expects.
* **Money.** `Toman` → «تومان», `Rial` → «ریال». Amounts keep Latin digits:
  a price or an invoice line has to be readable to a bookkeeper.
* **Numbers in the interface.** Counters are written with Latin digits too
  (`%d` from `sprintf`), because the numeral filter is applied where the design
  calls for Persian digits — the catalogue must not double-convert.
* **Placeholders.** `%s`, `%d`, `%1$s`, `%2$d` and `\n` are preserved exactly.
  Persian reorders clauses, which is only safe with positional specifiers —
  `check-i18n.php` allows reordering for `%1$s` and forbids it for plain `%s`.
* **Tone.** Interface copy reads as a café speaking to a guest («میز رزرو
  کنید»), not a literal calque of the English.

## 6. Known gaps

* **Core weekday abbreviations are English.** The reservation page and the
  opening-hours widget render `wp_date( 'D' )`, so «Sun Mon Tue…» comes from
  WordPress's own `fa_IR` language pack. That pack is not bundled here (it is
  downloaded by WordPress from wordpress.org), and the offline test site did
  not have it, so those six abbreviations showed up in Latin script in the
  rendered markup. Everything around them was Persian.
* **`is_rtl()` needs the same core pack.** The theme loads `assets/css/rtl.css`
  on `is_rtl()`, which is a core-language-pack answer. The stylesheet ships and
  the hook is correct, but a site with the Persian pack *missing* will not get
  `dir="rtl"` from WordPress. The admin screens have their own
  *Right-to-left admin* switch for this reason.
* **WooCommerce, Elementor and WordPress core strings are not ours.** Those
  come from their own translation packs. The plugin only translates its own
  domain.
* **No native-speaker review yet.** The catalogue was written against the
  source and verified mechanically (placeholders, plurals, coverage, rendered
  markup), not proofread by a Persian-speaker editor. Wording is consistent
  throughout, but a review pass is the honest next step.
* **No RTL browser screenshot.** The rendered HTML was inspected as markup;
  the theme was never painted in a real browser with `dir="rtl"`.

## 7. Adding another language

1. `php tools/make-pot.php` (templates are already generated).
2. Copy `tools/i18n/fa-cafe-core.php` to `tools/i18n/<locale>-cafe-core.php`
   and translate the values; the keys stay English.
3. Point `build-fa.php` at the new dictionary and set the header
   `Language:` / `Plural-Forms:` lines for that language — Persian's
   `nplurals=1` is a property of Persian, not of gettext.
4. Compile, run `check-i18n.php`, add the pair to the test in
   `cafe-core/tests/unit/I18nTest.php`.
