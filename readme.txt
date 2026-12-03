=== LogicWeft Dispatch – Delivery Slots, Click & Collect and Drivers for WooCommerce ===
Contributors: logicweft
Tags: delivery slots, click and collect, local pickup, delivery date, delivery time
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.1
WC requires at least: 9.5
WC tested up to: 11.3
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Delivery and pickup time slots at checkout with real capacity, a packing board, QR click and collect, a driver view and day close.

== Description ==

LogicWeft Dispatch is for local stores that deliver in town or offer click and collect: grocers, bakeries, florists, butchers, meal-prep kitchens, pharmacies and gift shops, anywhere in the world. Customers choose a delivery or pickup time slot at checkout, staff pack and hand over orders by slot from a tablet, drivers see the day's deliveries on a phone, and the owner closes the day with cash on delivery that matches WooCommerce.

Every order stays a normal WooCommerce order, so your payment gateways, taxes, coupons, emails, reports and other plugins keep working. Nothing is locked, there is no monthly fee, and no data leaves your site.

Try it first at [Mill Lane Bakery & Grocer](https://dispatch-demo.logicweft.com/), the live demo store: order with a pickup or delivery slot, then open the Operator App as the owner, a packer or a driver. It resets every night.

= Delivery and pickup time slots at checkout =
* A slot picker in the Checkout block and the classic checkout: the customer chooses delivery or pickup, then a day and a time
* Slots that are really free: each slot takes a set number of orders, and two customers can never take the last place at the same moment
* The chosen place is held for a few minutes while the customer pays, and given back if they don't
* Lead time, a same-day cut-off and how many days ahead customers can book, per method
* Holidays and closures, and pausing a slot or a whole method until a time (when the kitchen is behind, or a van breaks down)
* Full and nearly full slots are shown as such, never offered

= Click and collect =
* Pickup at your store, with its own hours, slots and instructions
* A QR code and a 4-digit code in the "ready for pickup" email; staff scan or type it to hand the order over
* Orders not collected by the end of the day are marked as such when you close the day

= Local delivery =
* A delivery area by postcode list (WooCommerce's shipping-zone syntax, so UK, US, Canadian, Dutch, Indian and other postcodes work, with wildcards and ranges) or by distance from the store
* A delivery fee and a minimum order for the area
* "Use my location" at checkout for distance areas, from the browser, with no map service

= The Operator App for staff and drivers =
* A web app at yoursite.com/dispatch-app/ that installs to a tablet or phone home screen
* Today board: the day's slots with their orders, New → Packing → Packed → Ready or Out → Collected or Delivered in one tap, a sound for new orders, and alerts for overbooked slots, slot conflicts and orders without a slot
* Pick lists per slot (totals per product) and packing slips, printed from the browser, with "Print again" for anything not marked printed
* Handover by QR code, 4-digit code or name
* A driver view: today's deliveries in slot order, tap to call, open the address in the phone's maps app, mark delivered with the cash collected, or mark a failed delivery
* Keeps status changes when the Wi-Fi drops and sends them when it is back; slots are never booked offline
* Day close: orders, delivered, collected and not collected, cash on delivery collected against expected, locked with a reason needed to reopen

= For the store owner =
* Store owner, store manager, packer and driver roles, each seeing only what it needs
* The slot on the order everywhere: the order received page, emails, My Account, the admin order screen (move an order to another slot) and the orders list, with a slot-date filter
* "Ready for pickup" and "Out for delivery" emails as WooCommerce emails, held back during quiet hours
* A setup wizard with starting values for a grocery, bakery, florist, butcher or meal-prep kitchen, and an optional demo store
* WP-CLI commands for the demo store and maintenance
* Privacy tools: personal data export and erasure, and suggested privacy policy text
* Works with HPOS and the older order storage, the Cart and Checkout blocks and the classic checkout
* Translation-ready, with right-to-left support

= LogicWeft Dispatch Pro =

A separate paid add-on, sold on logicweft.com, is for stores that want to charge for slots or run several drivers: paid and express slots, delivery zones with their own fees, a driver app with assigned runs and proof of delivery, and product rules. It is not needed for anything this plugin does.

== Installation ==

1. Install and activate WooCommerce 9.5 or later.
2. Install LogicWeft Dispatch from Plugins → Add New, or upload the zip under Plugins → Add New → Upload Plugin, and activate it.
3. Open Dispatch → Set up and follow the steps: your store type, delivery and pickup, weekly hours and your delivery area. It takes under 10 minutes, and you can load a demo store to try everything first.
4. Staff open the Operator App at yoursite.com/dispatch-app/ on a tablet or phone and sign in with their WordPress account.

== Frequently Asked Questions ==

= Is there a demo? =

Yes. [Mill Lane Bakery & Grocer](https://dispatch-demo.logicweft.com/) is a live demo store running this plugin. Order anything and choose a pickup time, or a delivery time with a Bristol postcode such as BS8 1QU (no payment is taken and no email is sent). Then log in at /dispatch-app/ as demo-owner, demo-packer or demo-driver (the password is the same as the username) to see the Operator App. The demo also runs LogicWeft Dispatch Pro, so it shows delivery zones, slot fees, product rules, standing orders and driver runs too; everything else is in this free plugin. It resets every night.

= Does it need WooCommerce? =

Yes. Delivery and pickup are WooCommerce shipping methods and every order is a WooCommerce order, so WooCommerce 9.5 or later must be active.

= Are there limits on orders, slots or staff? =

No. There are no limits on orders, slots, staff or drivers, and nothing is time-limited.

= What happens when two customers choose the last place in a slot at the same moment? =

Only one of them gets it. Every booking, at checkout, in the admin or in the Operator App, takes its place in a single database transaction, and the other customer is asked to choose another time.

= Can I offer only pickup, or only delivery? =

Yes. Switch either method off in the setup wizard or under Dispatch → Settings.

= Does it work with the Cart and Checkout blocks and HPOS? =

Yes, both, as well as the classic checkout and the older order storage.

= Does it work with WooCommerce's own Local Pickup? =

Yes. Dispatch pickup appears under the Checkout block's Pickup tab when Local Pickup is on. Orders that use WooCommerce's own Local Pickup get no slot, so the setup wizard tells you when it is on as well.

= Is it only for one country? =

No. Postcodes are matched the way WooCommerce's shipping zones match them, dates and times follow your WordPress settings, money follows your WooCommerce currency, and every text can be translated.

= Can I run more than one store from one site? =

Dispatch runs one store per site: deliveries go out from your WooCommerce store address and pickup is at it.

= Does the Operator App work offline? =

Status changes, handovers and deliveries made while the connection is down are kept on the device and sent when it is back. Moving an order to another slot needs a connection, so a slot can never be overbooked.

= Where is my data stored? =

In your own WordPress database. Nothing is sent to LogicWeft or anyone else. Customers' data can be exported and erased with the WordPress privacy tools.

= What happens to my data if I remove the plugin? =

Nothing is deleted unless you turn on "Delete all data on uninstall" in the settings. WooCommerce orders always stay.

== Screenshots ==

1. The slot picker in the Checkout block: pickup at the store, a day and a time, with full and nearly full slots marked.
2. Delivery on a phone at checkout, with the delivery fee and times for the next days.
3. The Operator App's Today board on a tablet: the day's slots, their orders and one-tap status changes.
4. The day's pick list, with totals per product and the orders in it, ready to print.
5. Handing over a pickup order by its QR code, its 4-digit code or the customer's name.
6. The driver's deliveries on a phone, in slot order, with call, maps and cash on delivery.
7. Day close: orders, collections, deliveries and cash on delivery against expected.
8. Weekly slot rules in the admin: opening hours, slot length and orders per slot for each method.
9. The setup wizard's first step: starting values for your kind of store.
10. The slot on the WooCommerce order screen, with its fulfilment status and a move to another slot.

== External services ==

LogicWeft Dispatch does not send data from your site to any outside service, and it loads no remote scripts, styles, fonts, images, sounds or map tiles. It has no analytics, no geocoding and no update checks.

= Phone and maps links in the Operator App (on a staff tap only) =
The driver view shows the customer's phone number as a `tel:` link and an "Open in maps" button. Nothing is sent when the page loads. When a driver taps the phone number, their device's phone app dials it. When a driver taps "Open in maps", the delivery address is handed to the maps app installed on their own device (a `geo:` link, or a `maps:` link on Apple devices), which then shows it under that app's own terms. The plugin itself contacts no map service.

= "Use my location" at checkout (browser only, on the customer's tap) =
For a delivery area by distance, the customer can tap "Use my location". The browser asks the customer for permission and gives this site the device's position, which is used only to check the distance from your store during that checkout session and is not saved with the order. How the browser or device works out the position is up to the browser and device.

= WordPress.org review link (on an admin's click only) =
The one-time review request on the plugin's own screens has a "Leave a review" link that opens this plugin's review form on WordPress.org (https://wordpress.org/support/plugin/logicweft-dispatch/reviews/) in a new tab only when an admin clicks it, under WordPress.org's own terms; nothing is sent from your site.

== Source code and build ==

The JavaScript and CSS in `assets/` are compiled. Their human-readable source ships with the plugin in `apps/`: the checkout slot picker (`apps/checkout`), the Operator App and its service worker (`apps/operator`), the admin screens for slot rules, closures, the delivery area and settings (`apps/admin`), the shared stylesheets (`apps/ui`) and the shared Operator App shell, components and design tokens (`apps/wc-ops-core-ui`), written in TypeScript and React.

To rebuild `assets/` from that source, use Node.js 20 or newer and pnpm 9 or newer in the plugin folder:

`pnpm install && pnpm build`

The build uses Vite, TypeScript and React, as listed in the `package.json` files. React itself is not bundled: the apps use the copy that ships with WordPress. The PHP code is not compiled. The shared operations library it uses ships as readable PHP in `vendor-prefixed/` (GPL-2.0-or-later), namespaced under `LogicWeft\Dispatch\Vendor` so it never clashes with other plugins.

== Third-party libraries ==

Everything bundled is GPL-compatible. The licence texts are in the plugin's `licenses/` folder.

* wc-ops-core, LogicWeft's shared WooCommerce operations library (GPLv2 or later, by the same author). PHP in `vendor-prefixed/` under the `LogicWeft\Dispatch\Vendor` namespace, so it cannot clash with another plugin's copy; its UI source in `apps/wc-ops-core-ui`.
* Delivery-area matching and slot windows adapted from Plattivo (GPLv2 or later, LogicWeft's own code), in `src/Area/` and `src/Slots/`.
* QR code encoder for pickup codes, from LogicWeft Salon (GPLv2 or later, LogicWeft's own code), in `src/Qr/`.
* qr by Paul Miller, the QR decoder used by the handover camera when the browser has no built-in barcode reader (MIT, chosen from MIT or Apache-2.0), compiled into the Operator App.
* Workbox 7 (MIT) with idb (ISC), in the Operator App's service worker.

== Changelog ==

= 1.1.0 =
* New: a one-time, easy-to-dismiss request for a WordPress.org review after 10 orders are delivered or collected and 14 days of use, shown only on LogicWeft Dispatch's own screens to users who manage its settings, and never while the demo store is loaded. "Maybe later" asks again in 30 days; "Leave a review" and "Don't ask again" end it. It sends nothing and loads nothing from outside your site.

= 1.0.1 =
* Fix: in the Checkout block, an empty, optional County (UK addresses) no longer stops the order with "Please enter a valid state/county". WooCommerce could keep that error from before the country was known; countries that require a state still ask for it.
* Fix: a slot filter that hides a time for a cart now also stops that time being held or checked out for that cart, not only hides it in the picker.
* Fix: the settings tabs and the other switch rows in the admin screens wrap on tablets and phones instead of widening the page.
* Fix: a long slot label wraps in the Operator App's order header instead of widening the screen on a phone.
* Fix: values a delivery step adds in the Operator App reach the `lwdispatch_delivery_completing` filter, as documented.
* Fix: `Extend\Lookup::order_slot()` and `Extend\Lookup::slot()` return the slot's current load.
* Developers: extension API 0.3.0 adds the `lwdispatch_deliveries` filter, `Extend\Slots::available()`, `Extend\Lookup::cart_slot()`, `Extend\Lookup::customer_point()` and the shipping method ids as constants on `Extend\Api`. Nothing was removed.

= 1.0.0 =
* First public release.
* Slot rules per method and weekday with lead time, same-day cut-off, days ahead, closures and timed pauses, generated in the store's time zone.
* A capacity guard that never overbooks, with holds while the customer pays, late-payment handling and nightly reconcile.
* Delivery and pickup shipping methods with a postcode or distance area, a flat fee and a minimum order.
* Slot picker for the Checkout block and the classic checkout; the slot on the order everywhere, with moves from the admin order screen.
* "Ready for pickup" and "Out for delivery" WooCommerce emails with quiet hours, and a QR and 4-digit pickup code.
* Operator App: Today board, pick lists and packing slips, handover, the driver's deliveries, slots and pauses, and day close, with offline status changes.
* Setup wizard with store-type presets, an optional demo store and WP-CLI commands.
* Privacy: personal data export and erasure, and suggested policy text.
* Translation template and right-to-left support.

== Upgrade Notice ==

= 1.1.0 =
Adds a one-time, easy-to-dismiss request for a WordPress.org review after 10 delivered or collected orders, on the plugin's own screens only.

= 1.0.1 =
Fixes an empty County stopping UK orders in the Checkout block, plus fixes for tablets and phones and for slot filters at checkout.

= 1.0.0 =
First public release.
