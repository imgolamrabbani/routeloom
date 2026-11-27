# RouteLoom — WordPress.org Listing Copy & SVN Submission Checklist (`LISTING_COPY.md`)

Ready-to-paste copy, reviewer notes, and SVN submission checklist for **WordPress.org Plugin Directory ($0)**.

---

## 1. Plugin Metadata

- **Plugin Name:** `RouteLoom — Zero-Bloat 301/404 Redirect & Migration Manager`
- **Plugin Slug:** `routeloom`
- **License:** `GPLv2 or later` (`https://www.gnu.org/licenses/gpl-2.0.html`)
- **Requires at least:** `6.2` · **Tested up to:** `6.7` · **Requires PHP:** `8.1`
- **Tags (max 5 on WordPress.org):** `redirects`, `301 redirect`, `404 monitor`, `htaccess`, `migration`
- **Assets Included (`products/routeloom/store-assets/`):**
  - `icon-256x256.png` (256×256 PNG)
  - `banner-772x250.png` (772×250 PNG)
  - `banner-1544x500.png` (1544×500 PNG)
  - `screenshot-1.png` (1280×800 PNG — Rules & Loop Guard)
  - `screenshot-2.png` (1280×800 PNG — 404 Ring-Buffer Monitor & Regex Tester)
  - `screenshot-3.png` (1280×800 PNG — Apache/Nginx Static Export & Chain Auditor)

---

## 2. WordPress.org SVN Submission Checklist

1. Submit `products/routeloom/dist-packages/routeloom-1.0.0.zip` via https://wordpress.org/plugins/developers/add/ ($0).
2. Confirm `readme.txt` passes the WordPress.org Readme Validator (`Stable tag: 1.0.0`, `Requires PHP: 8.1`, `Tested up to: 6.7`, GPLv2+ license).
3. Once approved and SVN repo is provisioned:
   - Place plugin files in `trunk/` and tag `tags/1.0.0/`.
   - Place `icon-256x256.png`, `banner-772x250.png`, `banner-1544x500.png`, `screenshot-1.png`, `screenshot-2.png`, `screenshot-3.png` in `assets/`.
4. Verify zero telemetry, zero remote scripts/CDNs, and zero IP logging in 404 monitor.

---

## 3. Reviewer Notes

- **Zero MySQL Table Bloat:** Free redirect rules are stored cleanly in `wp_options` (`routeloom_rules`), and the optional Pro 404 Monitor uses a bounded 500-entry IP-less ring buffer (`routeloom_404_log`)—never creating unbounded `wp_redirection_logs` tables.
- **Security & Escaping:** All admin/REST actions check `manage_options` capability + `X-WP-Nonce` / `check_ajax_referer`, sanitize inputs (`sanitize_text_field`, `esc_url_raw`), and escape all outputs (`esc_html`, `esc_attr`).
- **Clean Uninstall:** `uninstall.php` removes all `routeloom_*` options on plugin deletion.
- **Optional Pro Licensing:** Uses Polar.sh public Customer Portal License Keys API (`https://api.polar.sh/v1/customer-portal/license-keys/*`) only when an admin explicitly enters a license key.
