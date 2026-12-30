=== Trending Now ===
Contributors: phveektor
Tags: trending posts, popular posts, jetpack stats, clicky, google analytics
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Displays bot-filtered 24-hour and 7-day trending posts powered by Jetpack Stats (default), Clicky, or GA4 (Site Kit / MonsterInsights).

== Description ==

Trending Now replaces inaccurate, cache-breaking PHP post-meta view counters with real analytics data. It writes nothing to the database on frontend page loads, caches results per source in transients, and lets admins switch analytics providers with toggle cards.

= Supported Analytics Sources =
* **Jetpack Stats (Default):** Uses `WPCOM_Stats::get_top_posts()` with zero extra credentials.
* **Clicky Analytics:** Auto-reads credentials from the Clicky Analytics plugin (`cawp_options`) or accepts manual override keys.
* **Google Analytics 4 (via Site Kit):** Reuses Google Site Kit's connected Analytics 4 module.
* **Google Analytics 4 (via MonsterInsights / Service Account):** Detects MonsterInsights and queries the official GA4 Data API v1beta via a read-only Google Cloud Service Account JSON (RS256 JWT).

= Key Features =
* Instant, accessible 24 Hours / 7 Days tabs (no artificial skeleton delay).
* Live status badges, diagnostic source test button, and cache purge button in Settings -> Trending Now.
* Per-source transient caching, 15s stampede lock, 120s error backoff, and 24h stale real-data fallback.
* Theme presets: Dark (default), Light, and Auto (system preference) via CSS variables.
* Max Post Age freshness filter (All time, 7, 14, 30, 90, 180, or 365 days) evaluated only on cache refresh.
* Filters strictly to published blog posts and sums duplicate URL variants.
* Frontend CSS/JS load only when the widget is active, with deferred JS execution.
* Clean uninstall removing all plugin options and transients without flushing object cache.

== Installation ==

1. Upload the `trending-now` folder to `/wp-content/plugins/` (or upload the ZIP via Plugins -> Add New -> Upload Plugin).
2. Activate **Trending Now** through the **Plugins** menu.
3. Go to **Settings -> Trending Now**, pick your analytics source, and click **Test Selected Source Live**.
4. Add the **Trending Now** widget under **Appearance -> Widgets**.

== Frequently Asked Questions ==

= Why does MonsterInsights mode ask for a Service Account JSON? =
MonsterInsights proxies its dashboard reports through its own cloud service and does not expose a Google OAuth read token to third-party plugins. Providing a numeric GA4 Property ID and read-only Service Account JSON lets Trending Now query the official GA4 Data API directly.

= Does this plugin write to the database on visitor page views? =
No. Frontend views perform zero `postmeta` writes. Data is fetched only on cache misses and stored in transients.

= How do I clear saved API keys or Service Account JSON? =
Enter `__CLEAR__` in the field and save. Leaving the field blank preserves the saved value.

== Changelog ==

= 1.3.0 =
* Added Widget Theme Preset option (`dark` default, `light`, `auto`).
* Added Max Post Age freshness filter (`0`, `7`, `14`, `30`, `90`, `180`, `365` days) across all analytics sources.

= 1.2.0 =
* Added admin source toggle cards for Jetpack Stats (default), Clicky, GA4 via Site Kit, and GA4 via MonsterInsights / Service Account JWT.
* Added live connection status badges, Test Selected Source Live probe, and Clear All Caches button.
* Isolated per-source transient caches and hardened secret storage (`autoload = false`, `show_in_rest = false`).

= 1.1.0 =
* Replaced PHP `wp` hook view counter with Jetpack Stats (`WPCOM_Stats`).
* Added stampede locking, error backoff, stale-while-error fallback, accessible instant tabs, and conditional deferred assets.
* Removed `wp_cache_flush()` from `uninstall.php`.

= 1.0.0 =
* Initial release.
