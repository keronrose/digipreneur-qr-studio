=== Digipreneur QR Studio ===
Contributors: keronrose
Tags: qr code, dynamic qr code, short links, analytics, marketing
Requires at least: 6.4
Requires PHP: 7.4
Tested up to: 7.1
Stable tag: 1.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Create branded QR codes in WordPress. Download PNG or SVG, edit dynamic destinations and report on visits.

== Description ==
Digipreneur QR Studio creates QR codes from a private WordPress admin screen. Dynamic codes use editable first-party short links. Static codes encode the destination directly.

* Download QR codes as PNG and SVG.
* Add a logo inside or below the code and an optional caption.
* Keep the same dynamic short link when a destination changes.
* View 7-day, 30-day and lifetime reports and download trend data as a CSV.
* Compare visits by QR code, UTC hour and operating system.

Dynamic links use `/go/{slug}`. They require working pretty permalinks and a cache exclusion for that path. Visit reporting uses first-party redirects. Daily estimates use short-lived, keyed hashes. The QR encoder is bundled locally.

See README.md in the plugin for setup, measurement and privacy details.

== Installation ==
Upload the ZIP in Plugins > Add New Plugin > Upload Plugin, then activate. Open QR Studio. Use working pretty permalinks and exclude /go/* from all page/CDN caches before distributing codes.

== Changelog ==
= 1.2.1 =
Improve database query preparation and redirect handling. Add WordPress compatibility metadata.

= 1.2.0 =
Add 7-day, 30-day and lifetime analytics, individual QR reports, code rankings, hour and operating system breakdowns, and trend CSV exports. Keep new aggregate statistics for lifetime reporting.

= 1.1.0 =
Place a logo inside or below the QR code. Keep edits attached to the original code when the first save is still in progress.

= 1.0.0 =
Initial release: private generator/library, static and dynamic QR, PNG/SVG exports, optional caption/local logo, secure edits, link disable/enable and filtered redirect metrics.
