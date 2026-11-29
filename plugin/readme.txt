=== RouteLoom — Zero-Bloat 301/404 Redirect & Migration Manager ===
Contributors: caliberhttp
Tags: 301 redirect, redirects, 404 monitor, seo, migration
Requires at least: 6.2
Tested up to: 6.7
Requires PHP: 8.1
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Zero-bloat 301/302/307/410 redirect manager for WordPress. Strict PHP 8.4, pre-save loop guard, slug-change watcher, and bounded 404 ring buffer.

== Description ==

**RouteLoom** is a fast, zero-bloat 301/404 redirect and site migration manager built in strict PHP 8.1–8.4 with a lightweight vanilla JS admin UI (zero React bundle bloat and zero MySQL log table explosions).

### Free Features ($0 Forever)
* Unlimited 301, 302, 307, and 410 exact and wildcard (`*`) redirects
* Automatic post/page/product slug-change watcher (`post_updated`)
* Pre-save Redirect Loop & Self-Redirect Guard (blocks `A -> A` and `A -> B -> A` cycles)
* RFC-4180 CSV import/export + 1-click **Simple 301 Redirects** migration
* Clean vanilla JS + WordPress REST API interface

### Optional Pro Features (Polar.sh Perpetual or Monthly License)
* Regex & query-parameter redirect rules with live URL tester
* Bounded 500-entry IP-less Ring-Buffer 404 Monitor (zero MySQL table bloat, GDPR-clean) with 1-click "Convert to 301"
* Apache `.htaccess` and Nginx static redirect rule exporter
* Local multi-hop redirect chain, loop, and duplicate auditor

### Privacy & Zero Telemetry
RouteLoom collects zero telemetry and logs zero visitor IP addresses. The only outbound network requests occur if an administrator manually activates or validates an optional Pro license key via Polar.sh (`https://api.polar.sh`).

== Installation ==

1. Upload `routeloom-1.0.0.zip` via **Plugins → Add New → Upload Plugin**, or extract the `routeloom` folder into `/wp-content/plugins/`.
2. Activate **RouteLoom** through the **Plugins** menu in WordPress.
3. Open **Tools → RouteLoom** to manage redirects or import existing rules from Simple 301 Redirects / CSV.

== Frequently Asked Questions ==

= Does RouteLoom create huge MySQL log tables? =
No. RouteLoom stores its optional 404 monitor in a bounded 500-entry FIFO/LRU ring buffer with zero IP addresses so your database size remains constant.

= Is RouteLoom compatible with PHP 8.3 and PHP 8.4? =
Yes. Every file uses `declare(strict_types=1);` and modern PHP 8.1–8.4 typing with zero deprecated dynamic properties.

== Changelog ==

= 1.1.0 =
* Added Free Auto-Detecting Multi-Plugin CSV Migrator (`POST /routeloom/v1/import/auto`) supporting Redirection (`source,target,regex,code,hits`), Yoast SEO / RankMath (`Origin,Target,Type`), and Simple 301 Redirects CSV headers in 1 click with built-in loop protection.

= 1.0.0 =
* Initial release: exact & wildcard 301/302/307/410 redirects, slug-change watcher, pre-save loop detector, CSV & Simple 301 Redirects migrator, bounded 500-entry 404 monitor, `.htaccess`/Nginx exporter, and chain auditor.
