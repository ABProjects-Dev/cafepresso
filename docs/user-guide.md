# CafePress – User Guide (site owner)

> For the shop owner, not the developer. Everything here is done from the
> WordPress admin, in Persian (RTL) by default.

---

## 1. First steps after install

1. Activate **Cafe Core**, then the **CafePress** theme.
2. The setup wizard opens: enter the café name, logo, phone, WhatsApp number,
   colours, opening hours, then pick a demo (optional).
3. Open `CafePress → Digital Menu`, click **Create menu page** if it says the page
   is missing, and publish it.
4. Open `CafePress → QR Code`, generate a QR for the menu, download PNG, print it.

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
| QR Code | generate/name/download QR codes for the menu and each table |
| Orders | WooCommerce orders with café-specific statuses and invoice print |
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

## 4. QR codes

* **Menu QR** — one per menu page. Encodes a short stable link
  (`?cafecore_qr=xxxx`), so if you later change the menu page slug the printed QR
  still works.
* **Table QR** — one per table; scanning it opens the menu *and* remembers the
  table, so an order or reservation is attached to that table.
* Download as **PNG** (print/social) or **SVG** (professional printing).
* Invalid/tampered codes are rejected by the server.

---

## 5. Online ordering (needs WooCommerce)

1. Install/activate WooCommerce and enable ordering in
   `CafePress → Settings → Orders`.
2. Choose allowed service types: dine-in, pickup, delivery (with fee and
   minimum order).
3. Each menu product is linked to a WooCommerce product automatically; you can
   also link an existing one manually.
4. Orders appear in **WooCommerce → Orders** *and* in `CafePress → Orders` with
   café statuses: *received → preparing → ready → completed / cancelled*.
5. **Pay at counter** is available out of the box. Online payments need a
   WooCommerce payment gateway plugin (Iranian or international) — Cafe Core does
   not store card data and ships no keys.
6. **WhatsApp ordering** sends a prefilled message with the order summary. It is
   a *message*, not a system order: nothing is saved until the shop confirms.

---

## 6. Reservations

1. `CafePress → Tables`: add tables with capacity (optional — you can run
   reservations without table selection).
2. `CafePress → Settings → Reservations`: slot length, max party size, how far
   ahead guests may book, minimum notice, auto-confirm or manual approval, daily
   capacity, closed weekdays.
3. `CafePress → Opening Hours`: guests can only book inside open hours.
4. Guests submit name, phone, date, time, party size (and table if enabled).
5. You get a notification; approve or reject from `CafePress → Reservations`.
6. The system refuses double bookings for the same table and time, and also
   enforces total capacity per slot — even under simultaneous requests.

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

**Do I need WooCommerce?** No — menu, QR and reservations work without it.
**Do I need Elementor?** No — templates and shortcodes work; Elementor is only
for drag-and-drop page building with the 18 CafePress widgets.
**Why do my prices show without decimals?** Currency formatting follows
WooCommerce (or the display setting when WooCommerce is inactive).
**Persian digits everywhere?** `Settings → General → Numeral system`. Inputs stay
in Latin digits on purpose so numbers remain valid.
**Reservations in the wrong time?** Set the site timezone in
*Settings → General → Timezone*.
