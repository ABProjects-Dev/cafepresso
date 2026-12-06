# CafePress – User Guide (site owner)

> For the shop owner, not the developer. Everything here is done from the
> WordPress admin, in Persian (RTL) by default.

---

## 1. First steps after install

1. Activate **Cafe Core**, then the **CafePress** theme.
2. The setup wizard opens: enter the café name, logo, phone, WhatsApp number,
   colours, opening hours, then pick a demo (optional).
3. The **menu page** is created for you on activation. Open it and check it looks
   right (`CafePress → Settings → Digital menu` controls layout, page size and
   search/category bar).
4. Open `CafePress → QR codes`, create a code named "Menu", download the PNG and
   print it.

---

## 2. The admin menu

`CafePress` in the sidebar contains 14 screens:

| Screen | What you do there |
|---|---|
| Dashboard | today's orders, new reservations, quick stats, system status |
| Business Info | name, logo, phone, WhatsApp, email, address, map, social links |
| Digital Menu | assign the menu page, layout, items per page, search on/off |
| Categories | create/edit menu categories (image, icon, order, active) |
| Menu Products | add products, prices, sale prices, photos, allergens, options |
| Add-ons & Options | reusable option presets (size, milk, syrup, extras) |
| QR codes | create/name/edit QR codes for the menu and each table, preview, download PNG/SVG, see download counts |
| Orders | open orders for the kitchen: items, options, where it goes, status buttons, invoice print |
| Reservations | list + calendar, approve, reject, cancel, seat |
| Tables | table name, code (for QR), capacity, zone, active |
| Opening Hours | weekly hours + closed days + special dates |
| Gallery | photos grouped by category, drag order |
| Notifications | email/SMS/WhatsApp channels and which events trigger them |
| Settings | orders, reservations, appearance, advanced (incl. data deletion) |

---

## 3. Adding a product

1. `CafePress → Menu Products → Add New`.
2. Title, short description, full description, main image, gallery.
3. Pick a **Category** (required) and tags (optional).
4. **Pricing**: base price; optionally a sale price with a start/end date. The
   sale price is only applied inside that window — the server enforces it.
5. **Availability**: in stock / out of stock / pre-order, plus preparation time.
6. **Options**: select presets (e.g. *Size*, *Milk*, *Extras*). When you select a
   preset it is **copied** into this product: later edits to the preset do not
   change products that already use it, and never change past orders.
7. **Publish**. Tick *Popular* / *Featured* to use it in those sections.

Price rules: final price = (base or active sale price) + sum of selected option
deltas. Quantity and options are always re-checked on the server.

---

## 4. The public menu

1. `CafePress → Settings → Digital menu`: choose the layout (grid or list), how
   many items per page (4–96), the default sort, and whether the search box and
   the category bar are shown.
2. Open the menu page (created for you, or any page with `[cafecore_menu]`).
3. Guests can switch category, search, sort and page through the menu. Every one
   of those works **without JavaScript** too — the page is complete HTML first
   and the script only makes it faster.
4. Each item's "Details" block lists its ingredients, allergens and add-on
   options with their prices. Out-of-stock items can be hidden with one setting.
5. The "Ask about this" button opens WhatsApp with the item name pre-filled (only
   when a WhatsApp number is set in Business info).

## 4.1 QR codes

* **Menu QR** — `CafePress → QR codes → New code`, name it ("Menu – entrance"),
  leave the target on *Digital menu*, save, then download **PNG** (social, quick
  print) or **SVG** (professional printing).
* **Table QR** — choose *A table* and type the table code. Scanning it opens the
  menu with the table remembered, so an order or reservation is attached to it.
* The printed code encodes `?cafecore_qr={token}`, never the page slug. Rename
  the menu page, move it, change its permalink — the printed code keeps working.
  You never reprint a sticker because of a rename.
* Editing a code changes its name and target but **not its link**.
* Download counts are shown per code, and the PNG/SVG use the colours and error
  level from `CafePress → Settings → QR codes`.
* An unknown or deleted token shows a 404 rather than silently opening the home
  page, so a misprinted sheet is noticed instead of hidden.

---

## 5. Online ordering (needs WooCommerce)

1. Install/activate WooCommerce and enable ordering in
   `CafePress → Settings → Orders`.
2. Choose allowed service types: dine-in, pickup, delivery (with fee and
   minimum order). The minimum order applies to pickup and delivery only — a
   guest sitting at a table can always order a single espresso.
3. In the CafePress menu-item editor, choose a **published simple WooCommerce
   product** in the linked-product field and save. Linking is selective; publishing
   a menu item does not import every shop product or create a hidden mirror. The
   linked product supplies its name, description, price, stock and image, while
   CafePress keeps the menu category, options and allergen details. Variable
   WooCommerce products are not supported in this release.
4. Every item card on the menu gets **Add to order**. Guests pick their options,
   and the price is always recalculated on the server — the browser never sends
   an amount, so a stale page or a tampered form cannot change what is charged.
5. The order page (`/order`) shows the lines, the chosen service and one form: a
   name and a phone number. Delivery needs an address; nothing else is required.
6. Orders appear in **WooCommerce → Orders** *and* in `CafePress → Orders` with
   café statuses: *received → preparing → ready → completed / cancelled*. The
   Orders screen shows only open work by default, with one button per next step,
   and each row prints an invoice (browser print / save as PDF) that contains the
   exact plain text a receipt printer or WhatsApp message would use.
7. **Pay at counter** is available out of the box. Online payments need a
   WooCommerce payment gateway plugin (Iranian or international) — Cafe Core does
   not store card data and ships no keys.
8. **WhatsApp ordering** sends a prefilled message with the order summary. It is
   a *message*, not a system order: nothing is saved until the shop confirms. It
   stays available when WooCommerce is not installed, so the menu is never a dead
   end.

---

## 6. Reservations

1. `CafePress → Tables`: add tables with capacity (optional — you can run
   reservations without table selection).
2. `CafePress → Settings → Reservations`: slot length, max party size, how far
   ahead guests may book, minimum notice, auto-confirm or manual approval, daily
   capacity, closed weekdays.
3. `CafePress → Opening Hours`: guests can only book inside open hours.
4. Guests submit name, phone, date, time, party size (and table if enabled).
5. `CafePress → Reservations` is a day sheet: one row per time, one column per
   table. A booking sits in the column of the table it holds and stays there for
   the whole turn (a 90-minute turn means a 18:00 booking occupies the table until
   19:30, so the next guest cannot be seated into it). The `Seats` column shows
   how many seats of the slot are used against your per-slot cap.
6. With *Require approval* on, a web booking arrives as **Awaiting approval**;
   approve it, or reject it with one click. With it off, bookings are confirmed
   immediately. The buttons offered are only the legal next steps — you cannot
   seat somebody who was never confirmed, and a cancelled booking is final; a
   guest marked **No show** can still be seated if they turn up.
7. To move a booking (a guest calls to come later), use **Move** on its row: type
   the new time and save. The same table is kept when it is still free, and the
   request is refused if it is not.
8. To take a booking on the phone, use **Add a booking** at the bottom of the
   screen: it is always confirmed, skips the minimum-notice rule (you are the one
   answering the phone) and is not rate limited.
9. Guests get a link with a code they can use to see and cancel their own
   booking. Nothing else about them is exposed by that link.
10. When the *Reservations* feature is switched off, the booking page explains
    that online booking is closed and shows your phone/WhatsApp instead of a form.
11. The system refuses double bookings for the same table and time, and also
    enforces the seats-per-slot cap — even under simultaneous requests.

**Running without tables.** You may leave `CafePress → Tables` empty. Reservations
then work in *capacity-only* mode: the seats-per-slot cap is the only limit and
bookings appear in the *Unassigned* column of the day sheet for you to seat at the
door. Add tables whenever you are ready; nothing is lost.

---

## 7. Gallery & contact messages

* Gallery items are grouped by category and can be reordered.
* Contact form submissions are stored in `CafePress → Messages` and emailed to
  the addresses in *Settings → Notifications*. Each message can be marked handled.

---

## 8. Appearance

`Appearance → Customize → CafePress`: logo, favicon, primary/accent/background
colours, font pair, header/footer layout, card radius, button style, container
width, mobile options. Colour pairs shipped by the three demos meet WCAG AA.

**If you change the primary colour yourself, check it before you go live.** The
shipped terracotta (`#A3592B`) reaches 5.2:1 against white text, which is the
accessibility minimum for small text. A light orange or a pastel will not, and the
result is a menu that older customers cannot read. Two quick rules:

* put your colour and `#FFFFFF` into any contrast checker — the score must be
  **4.5 or higher**;
* text on a photo needs a dark overlay behind it, whatever the colour is.

The plugin's own screens are audited automatically on every build
(`tools/check-contrast.php`); a colour *you* pick is your call, which is exactly
why the live preview is worth a look on a phone screen in daylight.

---

## 9. Demos

`CafePress → Dashboard → Demos`: *Minimal Cafe*, *Dark Coffee*, *Modern Cafe*.
Import is step-by-step, resumable, and **idempotent** — importing twice updates
the previously imported items instead of duplicating them. Nothing that already
exists on your site is replaced silently; you are shown what will be created.

---

## 10. Data safety

* Switching theme does **not** delete your menu, orders or reservations.
* Deactivating the plugin does not delete data.
* Uninstalling the plugin keeps data by default. Only if you tick
  *Settings → Advanced → Delete all data on uninstall* (with the warning shown)
  will uninstall remove it. Take a backup first.

---

## 11. FAQ

**Do I need WooCommerce?** Yes. Install and activate WooCommerce before activating Cafe Core or the CafePress theme. Menu items can link to published simple WooCommerce products; CafePress-specific categories and options stay on the menu entry.
**Do I need Elementor?** No — templates and shortcodes work; Elementor is only
for drag-and-drop page building with the 18 CafePress widgets.
**Why do my prices show without decimals?** Currency formatting follows your active WooCommerce currency and the CafePress display settings.
**Persian digits everywhere?** `Settings → General → Numeral system`. Inputs stay
in Latin digits on purpose so numbers remain valid.
**Reservations in the wrong time?** Set the site timezone in
*Settings → General → Timezone*.
