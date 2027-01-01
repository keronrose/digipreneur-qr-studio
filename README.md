![QR Studio](portfolio-cover.jpg)

# Digipreneur QR Studio

Create branded PNG and SVG QR codes inside WordPress. Choose dynamic codes to change destinations after printing and report on visits, or static codes to link directly.

**[Download WordPress plugin](https://github.com/keronrose/digipreneur-qr-studio/releases/latest/download/digipreneur-qr-studio.zip)**

I used QR Studio on CNC3's *Morning Brew* to give viewers a direct route from an on-screen QR code to Digipreneur Jobs. [Watch the segment](https://www.youtube.com/watch?v=2PbBH-cMESs).

## Install

1. Back up WordPress and its database. Prefer checking the plugin on staging first.
2. Confirm `/go/` is available: this plugin reserves `/go/{slug}` for its redirects. Do not use it alongside another shortlink service that owns that path.
3. In **Plugins → Add New Plugin → Upload Plugin**, select `digipreneur-qr-studio.zip`. Install and activate.
4. Open **QR Studio** in the WordPress admin menu. Access requires `manage_options` (administrators by default).
5. Use working pretty permalinks in **Settings → Permalinks**. The web server must send non-file paths to WordPress. Standard WordPress permalink configuration is sufficient; the plugin does not change rewrite rules or `.htaccess`.
6. Exclude **all `/go/*` URLs** from page caching at every layer: WordPress cache plugin, host/server cache and CDN. On a subdirectory installation, exclude its full path, such as `/site/go/*`. Purge any existing cached copies. Also leave `/wp-admin/` and `/wp-admin/admin-ajax.php` uncached, as normal for WordPress.
7. Complete the checks below before distributing a code.

The plugin supplies no theme templates or public generator. Newsblock and Elementor Pro are not needed.

## Everyday use

**Create:** Open QR Studio and paste a complete `https://…` destination. After a short pause the plugin saves it and displays the QR automatically. Download PNG or SVG. If entering optional settings first, use **Generate & save** when ready. Once saved, edits require **Save changes**.

**Create another:** Click **+ New code** before entering a different campaign or URL. Otherwise you are editing the currently loaded code.

**Change a dynamic destination:** Find the entry in the library, click **Edit / download**, replace its destination, and click **Save changes**. Its shortlink, slug and QR content remain the same. Existing printed codes continue to work. The slug and mode are intentionally fixed after creation.

**Disable / enable:** Use the entry's **Disable** or **Enable** button. Disabled dynamic links return HTTP 410. Unknown shortlinks return 404. Re-enabling restores the same shortlink. Static codes cannot be disabled by the plugin, because they encode the destination directly.

**Static:** Select Static before creating a code. This directly encodes the destination and works without the plugin or website remaining active. Its destination is permanent; create a new code for a new destination. A saved static code can be reopened to download or restyle it. It has no redirect analytics.

**More options:** Add a recognizable name, custom slug before creation, caption, or optional PNG/JPEG logo. Empty names are automatically filled from the destination domain and path. Custom slugs accept 1–64 lowercase letters, digits and hyphens, starting and ending with a letter or digit. Empty slugs receive a random 10-character identifier.

**Branding:** Choose **Inside the QR code** to center your logo, or **Below the QR code** for more room. The centered logo uses a small white backing and leaves the outer quiet zone intact. Captions sit below the QR. Use a PNG or JPEG up to 1 MB and 5,000 pixels per side. The logo stays in your browser and is embedded in both export formats. Select it again when reopening a saved code. Test the final export at its intended size and viewing distance.

**Export:** PNG and SVG downloads contain solid black QR modules on white, four modules of quiet space and high error correction. Target widths are 512, 1024 and 2048 pixels, rounded down slightly so every QR module occupies whole pixels. Branding increases the image height. SVG scales for print. Avoid cropping the white border or applying image effects. Test the final printed size, viewing distance and actual camera before producing a batch.

## Installation acceptance checks

1. Paste an ordinary destination such as a published page on `digipreneur.network`. Confirm a QR appears, and download both formats. Scan the saved PNG using a phone; open or rasterize the SVG and scan it as well.
2. Confirm that a dynamic QR contains `https://digipreneur.network/go/{slug}` and lands on the saved destination without an intermediate ad or page.
3. Open the shortlink in a private browser window. Then edit the destination from the library, save, and open **the exact same shortlink** in another private window. Confirm the new destination loads. Also scan the original downloaded QR. This is the essential cache test.
4. Disable the entry and confirm the shortlink returns 410. Re-enable and confirm it redirects again. Check an unknown `/go/` slug returns 404.
5. Make a static code and confirm a scanner reads the final URL directly, without `/go/`.
6. For analytics, use a logged-out browser or phone without DNT/GPC enabled. Visit twice and refresh the library: filtered visits should rise twice, and that day's unique estimate normally once. Your logged-in administrator visits are excluded. Browser privacy signals, bot detection and network configuration can change these estimates.
7. Confirm an editor/subscriber and a logged-out visitor cannot access QR Studio or the private library.
8. If using a logo/caption, scan each final export and a physical proof at its intended size.

If `/go/` returns the theme's 404 page, check pretty permalinks, server routing and path conflicts. If an old destination or disabled link still redirects, bypass and purge every cache layer for `/go/*`. If the QR does not appear, check the on-screen error, refresh the admin session, and confirm that local plugin scripts load. Very long static URLs should use Dynamic instead.

## Analytics and privacy

- **Date ranges and reports:** Open **QR analytics** for all dynamic codes, or select **Stats** beside a saved dynamic code. Choose **Last 7 days**, **Last 30 days** or **Lifetime**. Short ranges include the current partial UTC day and use daily totals. Lifetime uses monthly totals and starts with the oldest retained visit. The all-codes report ranks codes by visits. The trend table is also available as a CSV.
- **Filtered visits:** eligible GET requests reaching the dynamic redirect handler. Repeat requests count, up to 120 per link, visitor fingerprint and UTC day. HEAD requests never count. A camera scan, a shared shortlink and a typed shortlink can all lead to the same URL and count the same way.
- **Daily unique estimates:** one daily keyed hash of link ID, UTC date, connection IP and truncated browser user agent. Reporting sums these daily estimates. The same visitor can contribute again on another day or code.
- **Hour and operating system:** eligible visits are aggregated into UTC hour buckets and broad operating system categories. Operating systems are inferred from the browser user agent; unusual or ambiguous clients may be grouped as Other / unknown. The report shows how many visits have breakdown data.
- Known bot/preview/monitor user agents, prefetch headers, blank user agents, logged-in administrators, `DNT: 1` and `Sec-GPC: 1` are excluded. Sophisticated bots can still appear human; this is basic filtering, not bot-proof measurement.
- No analytics cookies, raw IP addresses, raw user-agent strings, referrers, location data or third-party analytics requests are stored by this plugin. Daily visitor hashes are pseudonymous data. Your host/CDN and other plugins may keep their own logs and cookies.
- The plugin uses the direct connection IP and deliberately does not trust forwarded-IP headers. Behind a proxy/CDN, people with the same browser user agent may be grouped together, reducing unique estimates.
- Aggregate counts are retained for lifetime reporting starting in version 1.2.0. Existing daily totals are carried forward. Data already removed by earlier versions' 90-day cleanup cannot be restored, and historical visits do not gain an hour or OS classification. Visitor hash rows are kept for about three calendar days with regular WP-Cron. Delayed WP-Cron can delay physical deletion.

**Campaign tracking:** Give TV, YouTube and print their own dynamic codes when you want to compare placements in QR Studio. For post-visit measurement, add UTM parameters to their destination URLs and configure conversion reporting on the destination site. For example, use `utm_source=cnc3&utm_medium=qr&utm_campaign=remote_customer_service_jobs` for a TV placement. The plugin records redirect activity on your WordPress site. It does not collect location or post-redirect conversions.

[Google Analytics campaign URL documentation](https://support.google.com/analytics/answer/10917952)

## Security and operational notes

All saves, library reads and toggles require administrator capability and a WordPress nonce. Only HTTP/HTTPS destinations are accepted. Credentials, custom ports, literal private/reserved IPs, malformed URLs, control characters and same-site `/go/` chains are rejected. The server does not fetch destination pages or use an external URL-checking service; domain validation is syntactic, not a reputation check or a guarantee about DNS resolution. Only save destinations you trust.

Static destinations are limited to 1,200 bytes for high-correction QR capacity. Dynamic destinations allow up to 2,048 bytes. Redirects use HTTP 302 with no-store headers, noindex and no-referrer. Incoming shortlink query parameters are not appended to the destination; put required campaign parameters in the saved destination itself. Destinations may include their own query and fragment.

The library is private; dynamic redirect links are intentionally public. Dynamic codes depend on this domain, WordPress, the plugin and the saved database records remaining available. Back up the four tables (`{prefix}dpqr_codes`, `{prefix}dpqr_stats`, `{prefix}dpqr_visitors`, `{prefix}dpqr_activity`) with your WordPress database. Deactivation clears the scheduled cleanup job and preserves records. Deleting the plugin also preserves tables intentionally; there is no automatic data-wipe routine. Removing/deactivating the plugin stops its dynamic redirects. Changing domains changes newly displayed dynamic URLs and does not update existing printed codes.

## Bundled components

The QR encoder is Project Nayuki's QR Code generator, bundled locally under its MIT license. Its full notice is preserved in `assets/qrcodegen.js`.

- Encoder: https://www.nayuki.io/page/qr-code-generator-library
- Redirect behavior reference: https://developer.wordpress.org/reference/functions/wp_redirect/

Plugin code: GPL-2.0-or-later. Version 1.2.1. Requires WordPress 6.4+ and PHP 7.4+. Current desktop/mobile browsers with JavaScript and Canvas are required for the admin generator. No build step or Composer/npm installation is needed on your website.

## Try this walkthrough

Scan a printed dynamic code, change its destination and scan the same print again. Verify both destinations and compare the reporting periods. A repeat scan can come from the same person.

[More projects by Keron Rose](https://github.com/keronrose/keronrose) · [Digipreneur Network](https://github.com/keronrose/digipreneur-portfolio) · [Luna product tour](https://github.com/keronrose/luna)
