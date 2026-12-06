# CafePresso – User Guide (site owner)

> For the shop owner, not the developer. Everything here is done from the
> WordPress admin, in Persian (RTL) by default.

---

## 1. First steps after install

1. Activate **CafePresso** (WooCommerce must be active first). Choose Hello
   Elementor or another theme; CafePresso is a plugin, not a theme. There is no
   setup wizard and no demo content: the plugin starts with your data only.
2. The **menu**, **table reservation**, **order**, **contact** and **order
   tracking** pages are created for you on activation. Open them and check they
   look right.
3. Fill in `CafePresso → Business info` (name, logo, phone, address, social
   links) and `CafePresso → Opening hours`.
4. Add categories and products under `CafePresso → Categories` and
   `CafePresso → Menu products`.
5. Open `CafePresso → QR codes`, create a code named "Menu", download the PNG
   and print it.

Site-wide colours, fonts and layout are set in the active theme or Elementor,
not in CafePresso.

---

## 2. The admin menu

`CafePresso` in the sidebar contains 13 screens:

| Screen | What you do there |
|---|---|
| Dashboard | today's orders, new reservations, quick stats, system status |
| Business Info | name, logo, phone, email, address, map, social links |
| Digital Menu | assign the menu page, layout, items per page, search/category bar |
| Categories | create/edit menu categories (image, icon, order, active) |
| Menu Products | add products, prices, sale prices, photos, allergens, options |
| Add-ons & Options | reusable option presets (size, milk, syrup, extras) |
| QR codes | create/name/edit QR codes for the menu and each table, preview, download PNG/SVG, see scan and download counts |
| Orders | open orders for the kitchen: items, options, where it goes, status buttons, invoice print |
| Reservations | list + calendar, approve, reject, cancel, seat, move |
| Tables | table name, code (for QR), capacity, zone, active |
| Opening Hours | weekly hours + closed days + special dates |
| Notifications | email/SMS channels, which events trigger them, the send log and the retry queue |
| Settings | nine tabs: General, Contact details, Opening hours, Digital menu, QR codes, Reservations, Orders, Notifications, Advanced |

---

## 3. Adding a product

1. `CafePresso → Menu Products → Add New`.
2. Title, short description, full description, main image, additional images.
3. Pick a **Category** and, if you like, tags. An item without a category is
   still listed, but only under *Everything*.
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

1. `CafePresso → Digital Menu`: choose the layout (grid or list), how many items
   per page, the default sort, and whether the search box and the category bar
   are shown.
2. Open the menu page (created for you, or any page with `[cafecore_menu]`).
3. Guests can switch category, search, sort and page through the menu. Every one
   of those works **without JavaScript** too — the page is complete HTML first
   and the script only makes it faster.
4. Search understands Persian and Arabic spelling: «کاپوچینو» and «كاپوچينو»
   find the same item, Arabic and Persian digits are the same, and half-spaces
   are ignored.
5. Each item's "Details" block lists its ingredients, allergens and add-on
   options with their prices. Out-of-stock items can be hidden with one setting.
6. With ordering enabled, each item gets **Add to order** (see §5).

### 4.1 QR codes

* **Menu QR** — `CafePresso → QR codes → New code`, name it ("Menu – entrance"),
  leave the target on *Digital menu*, save, then download **PNG** (social, quick
  print) or **SVG** (professional printing).
* **Table QR** — choose *A table* and type the table code. Scanning it opens the
  menu with the table remembered, so an order or reservation is attached to it.
* The printed code encodes `?cafecore_qr={token}`, never the page slug. Rename
  the menu page, move it, change its permalink — the printed code keeps working.
  You never reprint a sticker because of a rename.
* Editing a code changes its name and target but **not its link**.
* Scan counts (guests scanning the printed code) and download counts (you
  fetching the image) are shown per code. The PNG/SVG use the colours and error
  level from `CafePresso → Settings → QR codes`.
* An unknown or deleted token shows a 404 rather than silently opening the home
  page, so a misprinted sheet is noticed instead of hidden.

---

## 5. Online ordering (needs WooCommerce)

1. Install/activate WooCommerce and turn on `CafePresso → Settings → Orders →
   Enable ordering`. The buttons on the menu page have their own switch,
   `Settings → Digital menu → Allow online ordering`.
2. Choose allowed service types: dine-in, pickup, delivery (with fee and
   minimum order). The minimum order applies to pickup and delivery only — a
   guest sitting at a table can always order a single espresso.
3. In the CafePresso menu-item editor, choose a **published simple WooCommerce
   product** in the linked-product field and save. Linking is selective; publishing
   a menu item does not import every shop product or create a hidden mirror. The
   linked product supplies its name, description, price, stock and image, while
   CafePresso keeps the menu category, options and allergen details. Variable
   WooCommerce products are not supported in this release.
4. Every item card on the menu gets **Add to order**. Guests pick their options,
   and the price is always recalculated on the server — the browser never sends
   an amount, so a stale page or a tampered form cannot change what is charged.
5. The order page (`/order`) shows the lines, the chosen service and one form: a
   name and a phone number. Delivery needs an address; nothing else is required.
   A table scanned from a table QR is filled in for the guest.
6. Orders appear in **WooCommerce → Orders** *and* in `CafePresso → Orders` with
   café statuses: *received → preparing → ready → completed / cancelled*. The
   Orders screen shows only open work by default, with one button per next step,
   and each row prints an invoice (browser print / save as PDF) that contains the
   exact plain text a receipt printer would use.
7. **Pay at counter** is available out of the box. Online payments need a
   WooCommerce payment gateway plugin (Iranian or international) — CafePresso does
   not store card data and ships no keys.
8. Guests follow their order on the tracking page with the order number from
   their receipt and the phone number they used; both have to match.

---

## 6. Reservations

1. `CafePresso → Tables`: add tables with capacity (optional — you can run
   reservations without table selection).
2. `CafePresso → Settings → Reservations`: max party size, how far ahead guests
   may book, minimum notice, auto-confirm or manual approval, guests per slot
   (capacity), table turn time, closed weekdays. Slot length and the cut-off
   before closing are on `CafePresso → Opening hours`.
3. `CafePresso → Opening hours`: guests can only book inside open hours.
4. Guests submit name, phone, date, time, party size (and table if enabled).
5. `CafePresso → Reservations` is a day sheet: one row per time, one column per
   table. A booking sits in the column of the table it holds and stays there for
   the whole turn (a 90-minute turn means a 18:00 booking occupies the table until
   19:30, so the next guest cannot be seated into it). The `Seats` column shows
   how many seats of the slot are used against your per-slot cap.
6. With *Require approval* on, a web booking arrives as **Awaiting approval**;
   approve it, or reject it with one click. With it off, bookings are confirmed
   immediately. The buttons offered are only the legal next steps — you cannot
   seat somebody who was never confirmed, and a cancelled booking is final; a
   guest marked **No show** can still be seated if they turn up.
7. To move a booking (a guest calls to come later), use **Move** on its row:
   pick the new date and time, and a table if you want a different one, then
   save. The same table is kept when it is still free, and the request is refused
   if it is not.
8. To take a booking on the phone, use **Add a booking** at the bottom of the
   screen: it is always confirmed, skips the minimum-notice rule (you are the one
   answering the phone) and is not rate limited.
9. Guests get a link with a code they can use to see and cancel their own
   booking. Nothing else about them is exposed by that link.
10. When the *Reservations* feature is switched off, the booking page explains
    that online booking is closed and shows your phone number instead of a form.
11. The system refuses double bookings for the same table and time, and also
    enforces the seats-per-slot cap — even under simultaneous requests. A
    cancelled booking gives its table back immediately, so the next guest can
    book it.

**Running without tables.** You may leave `CafePresso → Tables` empty. Reservations
then work in *capacity-only* mode: the seats-per-slot cap is the only limit and
bookings appear in the *Unassigned* column of the day sheet for you to seat at the
door. Add tables whenever you are ready; nothing is lost.

---

## 7. Contact messages

The contact form (`/contact`, or `[cafecore_contact_form]`) sends each message as
a notification: an admin notice at the top of your WordPress screens and an email
to the addresses in `CafePresso → Settings → Notifications`, when the *Contact
message* event is on. Pending notices are listed on `CafePresso → Notifications`,
where they can be dismissed. Messages are not stored as posts.

To cut down on spam, the form has a honeypot field, and
`Settings → Advanced → Contact form messages per hour per visitor` limits how
often one visitor can send (20 per hour by default). Messages beyond the limit
are dropped silently.

---

## 8. Appearance

CafePresso does not add a theme Customizer panel. Set the site-wide logo, fonts,
colors, header/footer and container width in the active theme or Elementor. The
plugin's own menu and forms have accessible component styles that work with
Hello Elementor and other themes, and they do not overwrite the theme's own
design.

**If you choose custom colors, check contrast before going live.** Text should
reach at least 4.5:1 against its background; focus indicators should remain
visible. Text on a photo needs a dark overlay behind it.

---

## 9. Data safety

* Switching theme does **not** delete your menu, orders or reservations.
* Deactivating the plugin does not delete data.
* Uninstalling the plugin keeps data by default. Only if you tick
  *Settings → General → Delete all data on uninstall* (with the warning shown)
  will uninstall remove it. Take a backup first.

---

## 10. FAQ

**Do I need WooCommerce?** Yes. Install and activate WooCommerce before activating CafePresso. Menu items can link to published simple WooCommerce products; CafePresso-specific categories and options stay on the menu entry.
**Do I need Elementor?** No — templates and shortcodes work; Elementor is only
for drag-and-drop page building with the 17 CafePresso widgets.
**Why do my prices show without decimals, and where is the currency symbol?**
CafePresso prints whole amounts with the code of your active WooCommerce
currency next to them (change it in *WooCommerce → Settings → General*). It adds
no symbol and no decimals of its own.
**Persian digits everywhere?** `Settings → General → Numerals` switches the
numbers CafePresso prints to Persian digits. What guests type is accepted in
either system: Persian and Arabic digits in a price, phone number, search box or
order number are read correctly.
**Persian (Jalali) dates?** `Settings → General → Date format`. Jalali is the
default: the dates guests read on the reservation form, in booking
confirmations and in notifications are printed in the Persian calendar.
Choose Gregorian to keep WordPress's own date formatting.
**Reservations in the wrong time?** The plugin uses the site timezone from
*WordPress → Settings → General → Timezone*.
**Something stopped working and nobody was told?** Turn on
`Settings → General → Debug mode`: the errors CafePresso contains on purpose
(a notification channel that fails, an order a gateway breaks) are then written
to the PHP error log, with anything that looks like a password or key removed.
