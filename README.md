# Trending Now

A lightweight, bot-resistant WordPress widget that displays **Last 24 Hours** and **Last 7 Days** trending posts powered by real analytics—with zero frontend database writes and instant admin source switching.

![WordPress](https://img.shields.io/badge/WordPress-6.0%2B-21759b?logo=wordpress&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.3%2B-777bb4?logo=php&logoColor=white)
![Version](https://img.shields.io/badge/Version-1.3.0-0ea5e9)
![License](https://img.shields.io/badge/License-GPL--2.0%2B-22c55e)

---

## Why Trending Now?

Traditional WordPress view counters increment `postmeta` on every page load—which means they slow down writes, bloat `wp_postmeta`, count bots/crawlers, and break completely behind full-page caching or CDNs (where cached human visits never reach PHP).

**Trending Now** reads bot-filtered post views directly from analytics services you already trust, caches results per source in WordPress transients, and keeps public page views 100% write-free.

---

## Features

- **4 Pluggable Analytics Sources** (selectable via toggle cards under **Settings → Trending Now**):
  - **Jetpack Stats** *(Default)* — Direct `WPCOM_Stats::get_top_posts()` integration. Zero extra keys needed.
  - **Clicky Analytics** — Auto-reads credentials from the active Clicky Analytics plugin (`cawp_options`), or accepts optional manual override credentials.
  - **Google Analytics 4 (via Site Kit)** — Reuses Google Site Kit’s authenticated Analytics 4 connection with no extra API setup.
  - **Google Analytics 4 (via MonsterInsights / Service Account)** — Detects MonsterInsights and queries the official GA4 Data API v1beta directly using a read-only Google Cloud Service Account JSON (RS256 JWT signed via PHP OpenSSL).
- **Live Admin Diagnostics:** Real-time status badges (`Connected`, `Inactive`, `Needs Keys`, `Not Ready`, `Not Installed`), a **Test Selected Source Live** probe, and a **Clear All Caches** action.
- **Built for High-Traffic Caching & CDNs:**
  - Zero frontend database writes.
  - Per-source transient namespaces (`trending_now_{source}_{period}`).
  - Stampede lock (`15s`), upstream error backoff (`120s`), short failure cache (`180s`), and 24-hour stale real-data fallback before cold-start recent posts fallback.
- **Fast, Accessible Frontend Widget:**
  - Instant **24 Hours / 7 Days** switching with zero artificial delay.
  - Semantic ARIA tabs (`role="tablist"`, `role="tab"`, `role="tabpanel"`, `aria-selected`, `hidden`).
  - Assets load **only** when the widget is active (skipped on feeds/JSON requests), with `defer` + `in_footer` script loading.
  - Thumbnails include explicit `width`/`height`, `loading="lazy"`, and `decoding="async"`.
  - Customizable accent color, **Dark / Light / Auto** theme preset, and thumbnail visibility.
  - Optional **Max Post Age** freshness filter (`All time`, `7`, `14`, `30`, `90`, `180`, or `365` days) evaluated only during cache refreshes.
- **Strict Data Filtering:**
  - Excludes homepages, pages, archives, drafts, and non-post URLs.
  - Strips query strings/fragments, sums duplicate URL variants per post ID, and verifies every post is currently `publish`ed.
- **Hardened Security:**
  - Allowlist validation on source selection (`jetpack` fallback on invalid input).
  - Admin AJAX endpoints enforce both `check_ajax_referer('tn_admin')` and `current_user_can('manage_options')`.
  - Secret fields (`trending_now_clicky_site_key`, `trending_now_ga4_service_account`) are stored with `autoload = false`, `show_in_rest = false`, and are never echoed back into HTML inputs.
  - Outbound HTTP requests use `wp_safe_remote_get()` / `wp_safe_remote_post()` with tight timeouts (`6s`).
  - Temporarily switching user context for Site Kit’s owner OAuth session is always restored inside `try`/`finally`.
- **Clean Uninstall:** Removes all plugin options and per-source transients without calling `wp_cache_flush()`.

---

## Requirements

- WordPress **6.0+**
- PHP **8.3+** (with `openssl` extension if using GA4 Service Account JWT mode)
- At least one configured analytics source:
  - **Jetpack** with the **Stats** module active *(default)*, **or**
  - **Clicky Analytics** plugin (or Clicky Site ID + Site Key), **or**
  - **Google Site Kit** with the **Analytics 4** module connected, **or**
  - **GA4 Property ID** + read-only Google Cloud **Service Account JSON** (works alongside MonsterInsights or standalone).

---

## Installation

### From ZIP
1. Download or archive the `trending-now` directory as `trending-now.zip`.
2. In WordPress admin, go to **Plugins → Add New Plugin → Upload Plugin**.
3. Upload `trending-now.zip`, click **Install Now**, then **Activate**.

### From Git
```bash
cd wp-content/plugins
git clone https://github.com/phveektor/trending-now.git
```
Then activate **Trending Now** under **Plugins** in wp-admin.

---

## Configuration

1. Navigate to **Settings → Trending Now**.
2. Select one of the four **Analytics Data Source** toggle cards:
   - **Jetpack Stats:** Ready automatically once Jetpack Stats is enabled.
   - **Clicky Analytics:** Auto-detects credentials from Clicky Analytics, or enter optional override **Clicky Site ID** and **Clicky Site Key** values.
   - **GA4 (via Site Kit):** Ready automatically once Site Kit’s Analytics 4 module is connected.
   - **GA4 (via MonsterInsights / Service Account):** Enter your numeric **GA4 Property ID** (e.g. `123456789`) and paste a Google Cloud **Service Account JSON** granted **Viewer** access to that GA4 property. *(MonsterInsights routes its own reports through a private OAuth proxy and does not expose a Google read token to third-party plugins.)*
3. Click **Test Selected Source Live** to confirm real `24h` and `7d` post data before saving.
4. Configure **Cache Duration** (`60–86400` seconds, default `900`), **Max Post Age**, **Widget Theme Preset** (`Dark`, `Light`, or `Auto`), **Show post thumbnails**, and **Accent Color**.
5. Click **Save Settings**.
6. Add the **Trending Now** widget via **Appearance → Widgets** (set Title and Number of posts: `1–20`).

> **Clearing saved secrets:** Leave Clicky Site Key or Service Account JSON blank to keep the stored value, paste a new value to replace it, or submit `__CLEAR__` to remove it.

---

## How Each Time Window Is Queried

| Source | `24 Hours` Tab | `7 Days` Tab |
|---|---|---|
| **Jetpack Stats** | `period=day, num=1` (widens to `num=2` if `< 5` posts appear right after midnight) | `period=day, num=7` |
| **Clicky Analytics** | `date=today` (widens to `YYYY-MM-DD,YYYY-MM-DD` 2-day range if `< 5` posts) | `date=last-7-days` |
| **GA4 (Site Kit)** | `-1 day` to `today` (accounts for GA4 processing lag) | `-7 days` to `today` |
| **GA4 (Service Account)** | `1daysAgo` to `today` | `7daysAgo` to `today` |

---

## Architecture & File Structure

```text
trending-now/
├── trending-now.php                 # Plugin bootstrap, settings registration, AJAX probes, asset enqueue
├── uninstall.php                    # Removes all plugin options and per-source transients
├── includes/
│   ├── class-trending-data.php      # Pluggable adapters, caching, locking, backoff, URL mapping
│   └── class-trending-widget.php    # WP_Widget registration, form, sanitization, rendering
├── templates/
│   ├── admin-page.php               # Source toggle cards, credential forms, live test console
│   └── widget-display.php           # Accessible 24h / 7d tabbed widget markup
└── assets/
    ├── trending-now.css             # Dark glassmorphic widget styles with CSS variable accent
    └── trending-now.js              # Lightweight instant tab switcher (deferred)
```

---

## Options & Transients Reference

### Options
| Option | Default | Notes |
|---|---|---|
| `trending_now_source` | `jetpack` | Allowlisted: `jetpack`, `clicky`, `ga4_sitekit`, `ga4_monsterinsights` |
| `trending_now_cache_duration` | `900` | Clamped integer (`60–86400` seconds) |
| `trending_now_show_thumbnails` | `true` | Boolean |
| `trending_now_accent_color` | `#c41e3a` | Validated hex color |
| `trending_now_theme` | `dark` | Allowlisted: `dark`, `light`, `auto` |
| `trending_now_max_post_age` | `0` | Allowlisted days: `0` (all time), `7`, `14`, `30`, `90`, `180`, `365` |
| `trending_now_clicky_site_id` | `""` | Numeric override ID |
| `trending_now_clicky_site_key` | `""` | `autoload=false`, `show_in_rest=false` |
| `trending_now_ga4_property_id` | `""` | Numeric GA4 Property ID |
| `trending_now_ga4_service_account` | `""` | `autoload=false`, `show_in_rest=false`, validated JSON |

### Transients
For each `{source}` in `jetpack`, `clicky`, `ga4_sitekit`, `ga4_monsterinsights` and `{period}` in `24h`, `7d`:
- `trending_now_{source}_{period}` — active cache (`cache_duration`, or `180s` on error)
- `trending_now_{source}_{period}_stale` — last known good data (`24h`)
- `trending_now_{source}_{period}_lock` — stampede lock (`15s`)
- `trending_now_{source}_{period}_backoff` — error backoff (`120s`)
- `trending_now_ga4_token_{hash}` — cached OAuth2 access token when using Service Account mode

---

## Troubleshooting

- **Jetpack Stats shows `Inactive`:** Ensure Jetpack is connected and the **Stats** module is turned on.
- **Clicky returns `Needs Keys`:** Confirm the Clicky Analytics plugin has a valid Site ID and Site Key configured, or enter them manually under the Clicky override section.
- **GA4 (Site Kit) returns `Not Ready`:** Confirm Site Kit’s **Analytics 4** module is enabled and connected to a GA4 property.
- **GA4 (MonsterInsights) returns an error:** Verify the numeric **Property ID** (not the `G-XXXX` Measurement ID), confirm the Service Account email has **Viewer** permission in GA4, and confirm the **Google Analytics Data API** is enabled in your Google Cloud project.
- **Widget shows recent posts instead of ranked views:** That indicates the active source had no cached stale data during an outage or is unconfigured—run **Test Selected Source Live** under **Settings → Trending Now** to see the exact error message.

---

## Changelog

### 1.3.0
- Added **Widget Theme Preset** option (`dark` default, `light`, `auto` following `prefers-color-scheme`) powered by lightweight CSS variables.
- Added **Max Post Age** freshness filter (`0`, `7`, `14`, `30`, `90`, `180`, `365` days), evaluated once on cache refresh across all sources.

### 1.2.0
- Added pluggable analytics source architecture with admin toggle cards: Jetpack Stats (default), Clicky Analytics, GA4 via Site Kit, and GA4 via MonsterInsights / Service Account JWT.
- Added live status badges, `tn_test_source` diagnostic probe, and `tn_clear_cache` AJAX button.
- Namespaced transients per source and added URL aggregation/deduplication.
- Stored secret fields with `autoload=false` and `show_in_rest=false`, never echoing them back in admin forms.

### 1.1.0
- Replaced PHP `wp` hook `postmeta` view counter with bot-filtered Jetpack Stats (`WPCOM_Stats`).
- Added stampede lock, error backoff, and 24-hour stale fallback caching.
- Removed artificial 400ms skeleton tab delay; added ARIA tab roles and thumbnail dimensions/lazy decoding.
- Gated frontend CSS/JS to active widget pages and deferred script execution.
- Removed `wp_cache_flush()` from `uninstall.php`.

### 1.0.0
- Initial release.

---

## License

Released under the [GNU General Public License v2.0 or later](https://www.gnu.org/licenses/gpl-2.0.html).

Author: [Phveektor](https://github.com/phveektor)
