# Bundled software and licences

LogicWeft Dispatch is GPL-2.0-or-later. Everything bundled with it is GPL-compatible and listed here and in readme.txt.

| Component | Where | Licence |
| --- | --- | --- |
| wc-ops-core (LogicWeft shared operations core) | vendor-prefixed/logicweft/wc-ops-core | GPL-2.0-or-later |
| wc-ops-core UI (shell, components, design tokens) | apps/wc-ops-core-ui (source, copied in at build), compiled into assets/ and apps/ui | GPL-2.0-or-later |
| Delivery-area matching and slot windows adapted from Plattivo 1.2.1 (D-002, D-024) | src/Area, src/Slots | GPL-2.0-or-later (LogicWeft's own code, same licence as this plugin) |
| QR code encoder (from LogicWeft Salon; ISO/IEC 18004 byte mode) | src/Qr/QrCode.php, src/Qr/ReedSolomon.php | GPL-2.0-or-later (LogicWeft's own code, same licence as this plugin) |
| qr 0.7.2 by Paul Miller, QR decoder fallback for the handover camera | compiled into assets/operator (source: the `qr` package in apps/operator/package.json) | MIT, chosen from MIT OR Apache-2.0 (qr-MIT.txt) |
| Workbox 7.4 (Operator App service worker) | assets/operator/sw.js | MIT (workbox-MIT.txt) |
| idb 7.1 by Jake Archibald (bundled by workbox-expiration) | assets/operator/sw.js | ISC (idb-ISC.txt) |
| React and React DOM | not bundled: the apps use the copy that ships with WordPress (Studio D-013, D-023, D-025) | MIT (react-MIT.txt, kept for the source in apps/) |
| Operator App icons (icon-192.png, icon-512.png) and the WordPress.org banner and icon | assets/operator; .wordpress-org (not in the zip) | GPL-2.0-or-later (made for this plugin) |

The new-order chime is generated with the Web Audio API; no sound file ships. No fonts ship and none are loaded from elsewhere: the apps name Inter and Manrope first and fall back to the system fonts when the device does not have them.

Add a row (and the licence text in this folder) for every library, font, sound or icon set added later, and the same line under "Third-party libraries" in readme.txt.
