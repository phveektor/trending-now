<?php
/**
 * Trending Now Data Handler
 *
 * Pluggable bot-filtered analytics fetcher supporting:
 * - jetpack (default): Jetpack Stats (WPCOM_Stats)
 * - clicky: Clicky Analytics API (auto-reads cawp_options or manual override)
 * - ga4_sitekit: Google Analytics 4 via Google Site Kit's connected OAuth module
 * - ga4_monsterinsights: Google Analytics 4 via MonsterInsights detection + GA4 Data API Service Account JWT
 *
 * Includes per-source transient caching, stampede locks, error backoff, and stale-while-error fallback.
 *
 * @package Trending_Now
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

class Trending_Data
{
    public const VALID_SOURCES = [
        'jetpack',
        'clicky',
        'ga4_sitekit',
        'ga4_monsterinsights',
    ];

    private const MAX_CACHED_ITEMS = 20;
    private const STALE_TTL        = DAY_IN_SECONDS;
    private const LOCK_TTL         = 15;
    private const BACKOFF_TTL      = 120;
    private const HTTP_TIMEOUT     = 6;
    public const VALID_POST_AGES   = [0, 7, 14, 30, 90, 180, 365];

    /**
     * Last fetch error message for diagnostics/admin probe.
     */
    private string $last_error = '';

    /**
     * Normalize and validate a requested source identifier.
     */
    public static function sanitize_source(string $source): string
    {
        $source = strtolower(trim($source));
        return in_array($source, self::VALID_SOURCES, true) ? $source : 'jetpack';
    }

    /**
     * Get the currently selected analytics source (defaults to 'jetpack').
     */
    public static function get_active_source(): string
    {
        return self::sanitize_source((string) get_option('trending_now_source', 'jetpack'));
    }

    /**
     * Get configured max post age in days (0 = all time).
     */
    public static function get_max_post_age(): int
    {
        $raw = absint(get_option('trending_now_max_post_age', 0));
        return in_array($raw, self::VALID_POST_AGES, true) ? $raw : 0;
    }

    /**
     * Check whether a post falls inside the configured max post age window.
     */
    private function is_within_max_age(int $post_id, int $max_age_days): bool
    {
        if ($max_age_days <= 0) {
            return true;
        }
        $published_ts = (int) get_post_time('U', true, $post_id);
        if ($published_ts <= 0) {
            return false;
        }
        return $published_ts >= (time() - ($max_age_days * DAY_IN_SECONDS));
    }

    private function get_fetch_limit(): int
    {
        return self::get_max_post_age() > 0 ? 100 : 60;
    }

    /**
     * Return live connection/configuration status for every supported analytics source.
     *
     * @return array<string, array{id: string, label: string, description: string, ready: bool, badge: string, detail: string}>
     */
    public static function get_source_statuses(): array
    {
        // 1. Jetpack Stats
        $jp_ready = class_exists('\\Automattic\\Jetpack\\Stats\\WPCOM_Stats')
            && (!class_exists('Jetpack') || !method_exists('Jetpack', 'is_module_active') || Jetpack::is_module_active('stats'));

        // 2. Clicky Analytics
        $clicky_creds = self::resolve_clicky_credentials();
        $clicky_ready = ($clicky_creds['site_id'] !== '' && $clicky_creds['site_key'] !== '');
        $clicky_src   = $clicky_creds['origin'];

        // 3. Site Kit GA4
        $sk_info  = self::inspect_sitekit_ga4();
        $sk_ready = $sk_info['ready'];

        // 4. MonsterInsights / GA4 Service Account Data API
        $mi_active = function_exists('MonsterInsights') || defined('MONSTERINSIGHTS_VERSION');
        $mi_meas   = ($mi_active && function_exists('monsterinsights_get_v4_id')) ? (string) monsterinsights_get_v4_id() : '';
        $mi_prop   = preg_replace('/[^0-9]/', '', (string) get_option('trending_now_ga4_property_id', '')) ?? '';
        $mi_sa     = self::decode_service_account();
        $mi_ready  = ($mi_prop !== '' && $mi_sa !== null);

        $mi_detail = $mi_active
            ? ($mi_meas !== '' ? sprintf('MonsterInsights detected (%s). ', $mi_meas) : 'MonsterInsights detected. ')
            : 'MonsterInsights plugin not active. ';
        if ($mi_ready) {
            $mi_detail .= sprintf('GA4 Property %s + Service Account configured.', $mi_prop);
        } else {
            $mi_detail .= 'Requires GA4 Property ID + Service Account JSON (MonsterInsights uses a private OAuth proxy).';
        }

        return [
            'jetpack' => [
                'id'          => 'jetpack',
                'label'       => 'Jetpack Stats (Default)',
                'description' => 'Uses Jetpack WPCOM_Stats directly. Fast, bot-filtered, zero extra keys.',
                'ready'       => $jp_ready,
                'badge'       => $jp_ready ? 'Connected' : 'Inactive',
                'detail'      => $jp_ready
                    ? 'Jetpack Stats module is active.'
                    : 'Activate Jetpack and enable the Stats module.',
            ],
            'clicky' => [
                'id'          => 'clicky',
                'label'       => 'Clicky Analytics',
                'description' => 'Reads bot-filtered pageviews from Clicky Stats API v4.',
                'ready'       => $clicky_ready,
                'badge'       => $clicky_ready ? 'Connected' : 'Needs Keys',
                'detail'      => $clicky_ready
                    ? sprintf('Credentials loaded from %s (Site ID %s).', $clicky_src, $clicky_creds['site_id'])
                    : 'Clicky Site ID and Site Key not found. Install/configure Clicky Analytics or enter override credentials below.',
            ],
            'ga4_sitekit' => [
                'id'          => 'ga4_sitekit',
                'label'       => 'Google Analytics 4 (via Site Kit)',
                'description' => 'Reuses Google Site Kit’s authenticated GA4 connection with zero extra credentials.',
                'ready'       => $sk_ready,
                'badge'       => $sk_ready ? 'Connected' : 'Not Ready',
                'detail'      => $sk_info['detail'],
            ],
            'ga4_monsterinsights' => [
                'id'          => 'ga4_monsterinsights',
                'label'       => 'Google Analytics 4 (via MonsterInsights / Service Account)',
                'description' => 'Detects MonsterInsights and queries GA4 Data API v1beta directly using a Service Account JSON.',
                'ready'       => $mi_ready,
                'badge'       => $mi_ready ? 'Configured' : ($mi_active ? 'Needs API Setup' : 'Not Installed'),
                'detail'      => $mi_detail,
            ],
        ];
    }

    /**
     * Get trending posts for a period ('24h' or '7d'), optionally overriding the configured source.
     *
     * @param string      $period          Either '24h' or '7d'.
     * @param int         $limit           Max posts to return (1-20).
     * @param string|null $source_override Optional explicit provider override.
     * @return array<int, array{id: int, title: string, url: string, thumbnail: string, views: int}>
     */
    public function get_trending_posts(string $period = '24h', int $limit = 10, ?string $source_override = null): array
    {
        $period = ('7d' === $period) ? '7d' : '24h';
        $limit  = max(1, min(self::MAX_CACHED_ITEMS, $limit));
        $source = ($source_override !== null) ? self::sanitize_source($source_override) : self::get_active_source();

        $transient_key = "trending_now_{$source}_{$period}";
        $stale_key     = "trending_now_{$source}_{$period}_stale";
        $lock_key      = "trending_now_{$source}_{$period}_lock";
        $backoff_key   = "trending_now_{$source}_{$period}_backoff";

        $cached = get_transient($transient_key);
        if (is_array($cached)) {
            return array_slice($cached, 0, $limit);
        }

        if (get_transient($backoff_key) || get_transient($lock_key)) {
            return array_slice($this->get_stale_or_fallback($period, $stale_key), 0, $limit);
        }

        set_transient($lock_key, 1, self::LOCK_TTL);
        $entries = $this->fetch_entries_for_source($source, $period);
        delete_transient($lock_key);

        if ($entries === null) {
            set_transient($backoff_key, 1, self::BACKOFF_TTL);
            $fallback = $this->get_stale_or_fallback($period, $stale_key);
            set_transient($transient_key, $fallback, 180);
            return array_slice($fallback, 0, $limit);
        }

        $hydrated       = $this->hydrate_posts($entries);
        $cache_duration = max(60, min(86400, (int) get_option('trending_now_cache_duration', 900)));

        set_transient($transient_key, $hydrated, $cache_duration);
        if (!empty($hydrated)) {
            set_transient($stale_key, $hydrated, self::STALE_TTL);
        }

        return array_slice($hydrated, 0, $limit);
    }

    /**
     * Live uncached diagnostic probe for a single analytics source (used by admin UI and verification).
     *
     * @return array{ok: bool, source: string, error?: string, count_24h?: int, count_7d?: int, sample_24h?: array, sample_7d?: array}
     */
    public function probe_source(string $source): array
    {
        $source = self::sanitize_source($source);

        $this->last_error = '';
        $entries_24       = $this->fetch_entries_for_source($source, '24h');
        $err_24           = $this->last_error;

        if ($entries_24 === null) {
            return [
                'ok'     => false,
                'source' => $source,
                'error'  => $err_24 !== '' ? $err_24 : 'Source returned unavailable or invalid response.',
            ];
        }

        $this->last_error = '';
        $entries_7        = $this->fetch_entries_for_source($source, '7d');
        $err_7            = $this->last_error;

        if ($entries_7 === null) {
            return [
                'ok'     => false,
                'source' => $source,
                'error'  => $err_7 !== '' ? $err_7 : '7-day report unavailable.',
            ];
        }

        $sample_24 = array_slice($this->hydrate_posts(array_slice($entries_24, 0, 5)), 0, 5);
        $sample_7  = array_slice($this->hydrate_posts(array_slice($entries_7, 0, 5)), 0, 5);

        return [
            'ok'         => true,
            'source'     => $source,
            'count_24h'  => count($entries_24),
            'count_7d'   => count($entries_7),
            'sample_24h' => $sample_24,
            'sample_7d'  => $sample_7,
        ];
    }

    /**
     * Dispatch to the requested provider adapter.
     *
     * @return array<int, array{id: int, views: int}>|null
     */
    private function fetch_entries_for_source(string $source, string $period): ?array
    {
        switch ($source) {
            case 'clicky':
                return $this->fetch_from_clicky($period);
            case 'ga4_sitekit':
                return $this->fetch_from_sitekit_ga4($period);
            case 'ga4_monsterinsights':
                return $this->fetch_from_ga4_service_account($period);
            case 'jetpack':
            default:
                return $this->fetch_from_jetpack_stats($period);
        }
    }

    /* -------------------------------------------------------------------------
     * Adapter 1: Jetpack Stats (WPCOM_Stats)
     * ---------------------------------------------------------------------- */

    private function fetch_from_jetpack_stats(string $period): ?array
    {
        if (!class_exists('\\Automattic\\Jetpack\\Stats\\WPCOM_Stats')) {
            $this->last_error = 'Jetpack Stats WPCOM_Stats class not found.';
            return null;
        }

        if (class_exists('Jetpack') && method_exists('Jetpack', 'is_module_active') && !Jetpack::is_module_active('stats')) {
            $this->last_error = 'Jetpack Stats module is not active.';
            return null;
        }

        $stats = new \Automattic\Jetpack\Stats\WPCOM_Stats();
        $days  = ('7d' === $period) ? 7 : 1;
        $max   = $this->get_fetch_limit();

        $posts = $this->extract_jetpack_posts(
            $stats->get_top_posts([
                'period'    => 'day',
                'num'       => $days,
                'max'       => $max,
                'summarize' => 1,
            ])
        );

        if ($posts === null) {
            return null;
        }

        if ('24h' === $period && count($posts) < 5) {
            $wider = $this->extract_jetpack_posts(
                $stats->get_top_posts([
                    'period'    => 'day',
                    'num'       => 2,
                    'max'       => $max,
                    'summarize' => 1,
                ])
            );
            if (is_array($wider) && count($wider) > count($posts)) {
                $posts = $wider;
            }
        }

        return $posts;
    }

    private function extract_jetpack_posts($response): ?array
    {
        if (is_wp_error($response) || !is_array($response)) {
            $this->last_error = is_wp_error($response) ? $response->get_error_message() : 'Invalid Jetpack Stats response.';
            $this->log_debug($this->last_error);
            return null;
        }

        $raw_items = $response['summary']['postviews'] ?? null;
        if (!is_array($raw_items)) {
            return [];
        }

        $filtered     = [];
        $seen_ids     = [];
        $max_age_days = self::get_max_post_age();

        foreach ($raw_items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $post_id = isset($item['id']) ? (int) $item['id'] : 0;
            $type    = (string) ($item['type'] ?? '');
            $status  = (string) ($item['status'] ?? '');
            $views   = isset($item['views']) ? (int) $item['views'] : 0;

            if ($post_id <= 0 || 'post' !== $type || 'publish' !== $status || $views <= 0 || isset($seen_ids[$post_id])) {
                continue;
            }

            if ('publish' !== get_post_status($post_id) || 'post' !== get_post_type($post_id)) {
                continue;
            }

            if (!$this->is_within_max_age($post_id, $max_age_days)) {
                continue;
            }

            $seen_ids[$post_id] = true;
            $filtered[]         = [
                'id'    => $post_id,
                'views' => $views,
            ];

            if (count($filtered) >= self::MAX_CACHED_ITEMS) {
                break;
            }
        }

        return $filtered;
    }

    /* -------------------------------------------------------------------------
     * Adapter 2: Clicky Analytics API v4
     * ---------------------------------------------------------------------- */

    /**
     * Resolve Clicky site_id and site_key (manual override first, then clicky-analytics plugin option).
     *
     * @return array{site_id: string, site_key: string, origin: string}
     */
    private static function resolve_clicky_credentials(): array
    {
        $manual_id  = preg_replace('/[^0-9]/', '', (string) get_option('trending_now_clicky_site_id', '')) ?? '';
        $manual_key = trim((string) get_option('trending_now_clicky_site_key', ''));

        if ($manual_id !== '' && $manual_key !== '') {
            return [
                'site_id'  => $manual_id,
                'site_key' => $manual_key,
                'origin'   => 'manual override',
            ];
        }

        $raw_cawp = get_option('cawp_options', []);
        if (is_string($raw_cawp)) {
            $decoded  = json_decode($raw_cawp, true);
            $raw_cawp = is_array($decoded) ? $decoded : [];
        }

        if (is_array($raw_cawp)) {
            $site_id  = preg_replace('/[^0-9]/', '', (string) ($raw_cawp['siteid'] ?? $raw_cawp['ca_siteid'] ?? '')) ?? '';
            $site_key = trim((string) ($raw_cawp['sitekey'] ?? $raw_cawp['ca_sitekey'] ?? ''));

            if ($site_id !== '' && $site_key !== '') {
                return [
                    'site_id'  => $site_id,
                    'site_key' => $site_key,
                    'origin'   => 'clicky-analytics',
                ];
            }
        }

        return [
            'site_id'  => '',
            'site_key' => '',
            'origin'   => 'none',
        ];
    }

    private function fetch_from_clicky(string $period): ?array
    {
        $creds = self::resolve_clicky_credentials();
        if ($creds['site_id'] === '' || $creds['site_key'] === '') {
            $this->last_error = 'Clicky Site ID and Site Key are not configured.';
            return null;
        }

        $date_range = ('7d' === $period) ? 'last-7-days' : 'today';
        $entries    = $this->request_clicky_pages($creds['site_id'], $creds['site_key'], $date_range);

        if ($entries === null) {
            return null;
        }

        if ('24h' === $period && count($entries) < 5) {
            $two_day_range = gmdate('Y-m-d', strtotime('-1 day')) . ',' . gmdate('Y-m-d');
            $wider         = $this->request_clicky_pages($creds['site_id'], $creds['site_key'], $two_day_range);
            if (is_array($wider) && count($wider) > count($entries)) {
                $entries = $wider;
            }
        }

        return $entries;
    }

    private function request_clicky_pages(string $site_id, string $site_key, string $date_range): ?array
    {
        $url = add_query_arg([
            'site_id' => $site_id,
            'sitekey' => $site_key,
            'type'    => 'pages',
            'date'    => $date_range,
            'limit'   => $this->get_fetch_limit(),
            'output'  => 'json',
        ], 'https://api.clicky.com/api/stats/4');

        $response = wp_safe_remote_get($url, [
            'timeout'     => self::HTTP_TIMEOUT,
            'redirection' => 2,
            'headers'     => [
                'Accept' => 'application/json',
            ],
        ]);

        if (is_wp_error($response)) {
            $this->last_error = 'Clicky API error: ' . $response->get_error_message();
            $this->log_debug($this->last_error);
            return null;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            $this->last_error = 'Clicky API returned HTTP ' . $code;
            $this->log_debug($this->last_error);
            return null;
        }

        $decoded = json_decode(wp_remote_retrieve_body($response), true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            $this->last_error = 'Clicky API returned invalid JSON.';
            return null;
        }

        if (isset($decoded[0]['error'])) {
            $this->last_error = 'Clicky API error: ' . sanitize_text_field((string) $decoded[0]['error']);
            return null;
        }

        $items = $decoded[0]['dates'][0]['items'] ?? null;
        if (!is_array($items)) {
            return [];
        }

        $url_views = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $page_url = (string) ($item['url'] ?? '');
            $views    = isset($item['value']) ? (int) $item['value'] : 0;
            if ($page_url === '' || $views <= 0) {
                continue;
            }
            $url_views[] = [
                'url'   => $page_url,
                'views' => $views,
            ];
        }

        return $this->map_urls_to_posts($url_views);
    }

    /* -------------------------------------------------------------------------
     * Adapter 3: Google Analytics 4 via Site Kit
     * ---------------------------------------------------------------------- */

    /**
     * Inspect Site Kit GA4 module availability without throwing in frontend requests.
     *
     * @return array{ready: bool, owner_id: int, property_id: string, detail: string}
     */
    private static function inspect_sitekit_ga4(): array
    {
        if (!class_exists('\\Google\\Site_Kit\\Plugin')) {
            return [
                'ready'       => false,
                'owner_id'    => 0,
                'property_id' => '',
                'detail'      => 'Google Site Kit plugin is not active.',
            ];
        }

        $settings    = get_option('googlesitekit_analytics-4_settings', []);
        $owner_id    = is_array($settings) ? (int) ($settings['ownerID'] ?? 0) : 0;
        $property_id = is_array($settings) ? (string) ($settings['propertyID'] ?? '') : '';
        $modules     = (array) get_option('googlesitekit_active_modules', []);

        if (!in_array('analytics-4', $modules, true)) {
            return [
                'ready'       => false,
                'owner_id'    => $owner_id,
                'property_id' => $property_id,
                'detail'      => 'Site Kit Analytics 4 module is not enabled.',
            ];
        }

        if ($owner_id <= 0 || $property_id === '') {
            return [
                'ready'       => false,
                'owner_id'    => $owner_id,
                'property_id' => $property_id,
                'detail'      => 'Site Kit Analytics 4 is not yet connected to a GA4 property.',
            ];
        }

        return [
            'ready'       => true,
            'owner_id'    => $owner_id,
            'property_id' => $property_id,
            'detail'      => sprintf('Site Kit GA4 connected (Property %s).', $property_id),
        ];
    }

    private function fetch_from_sitekit_ga4(string $period): ?array
    {
        $info = self::inspect_sitekit_ga4();
        if (!$info['ready']) {
            $this->last_error = $info['detail'];
            return null;
        }

        $prev_user = get_current_user_id();
        $switched  = false;

        try {
            if ($prev_user !== $info['owner_id']) {
                wp_set_current_user($info['owner_id']);
                $switched = true;
            }

            $sk        = \Google\Site_Kit\Plugin::instance();
            $ctx       = $sk->context();
            $opts      = new \Google\Site_Kit\Core\Storage\Options($ctx);
            $user_opts = new \Google\Site_Kit\Core\Storage\User_Options($ctx, $info['owner_id']);
            $auth      = new \Google\Site_Kit\Core\Authentication\Authentication($ctx, $opts, $user_opts);

            if (!$auth->is_authenticated()) {
                $this->last_error = 'Site Kit owner OAuth session is not authenticated.';
                return null;
            }

            $modules = new \Google\Site_Kit\Core\Modules\Modules($ctx, $opts, $user_opts, $auth);
            $ga4_mod = $modules->get_module('analytics-4');

            if (!$ga4_mod || !$ga4_mod->is_connected()) {
                $this->last_error = 'Site Kit Analytics 4 module is disconnected.';
                return null;
            }

            // Use -1 day for 24h to account for GA4 processing lag.
            $start_date = ('7d' === $period)
                ? gmdate('Y-m-d', strtotime('-7 days'))
                : gmdate('Y-m-d', strtotime('-1 day'));
            $end_date = gmdate('Y-m-d');

            $report = $ga4_mod->get_data('report', [
                'startDate'  => $start_date,
                'endDate'    => $end_date,
                'dimensions' => [['name' => 'pagePath']],
                'metrics'    => [['name' => 'screenPageViews']],
                'orderby'    => [['metric' => ['metricName' => 'screenPageViews'], 'desc' => true]],
                'limit'      => $this->get_fetch_limit(),
            ]);

            if (is_wp_error($report)) {
                $this->last_error = 'Site Kit GA4 error: ' . $report->get_error_message();
                $this->log_debug($this->last_error);
                return null;
            }

            $rows = [];
            if (is_object($report) && method_exists($report, 'getRows')) {
                $rows = (array) $report->getRows();
            } elseif (is_array($report) && isset($report['rows']) && is_array($report['rows'])) {
                $rows = $report['rows'];
            }

            $url_views = [];
            foreach ($rows as $row) {
                $path  = '';
                $views = 0;

                if (is_object($row) && method_exists($row, 'getDimensionValues') && method_exists($row, 'getMetricValues')) {
                    $dims    = $row->getDimensionValues();
                    $metrics = $row->getMetricValues();
                    $path    = isset($dims[0]) ? (string) $dims[0]->getValue() : '';
                    $views   = isset($metrics[0]) ? (int) $metrics[0]->getValue() : 0;
                } elseif (is_array($row)) {
                    $path  = (string) ($row['dimensionValues'][0]['value'] ?? '');
                    $views = (int) ($row['metricValues'][0]['value'] ?? 0);
                }

                if ($path === '' || $views <= 0) {
                    continue;
                }

                $url_views[] = [
                    'url'   => home_url($path),
                    'views' => $views,
                ];
            }

            return $this->map_urls_to_posts($url_views);
        } catch (\Throwable $e) {
            $this->last_error = 'Site Kit GA4 exception: ' . $e->getMessage();
            $this->log_debug($this->last_error);
            return null;
        } finally {
            if ($switched) {
                wp_set_current_user($prev_user);
            }
        }
    }

    /* -------------------------------------------------------------------------
     * Adapter 4: GA4 Data API v1beta (MonsterInsights / Service Account JWT)
     * ---------------------------------------------------------------------- */

    /**
     * Decode stored GA4 Service Account JSON safely.
     *
     * @return array{client_email: string, private_key: string, token_uri: string}|null
     */
    private static function decode_service_account(): ?array
    {
        $raw = trim((string) get_option('trending_now_ga4_service_account', ''));
        if ($raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (
            json_last_error() !== JSON_ERROR_NONE
            || !is_array($decoded)
            || empty($decoded['client_email'])
            || empty($decoded['private_key'])
        ) {
            return null;
        }

        $token_uri = (string) ($decoded['token_uri'] ?? 'https://oauth2.googleapis.com/token');
        if (!wp_http_validate_url($token_uri) || strtolower((string) wp_parse_url($token_uri, PHP_URL_SCHEME)) !== 'https') {
            $token_uri = 'https://oauth2.googleapis.com/token';
        }

        return [
            'client_email' => (string) $decoded['client_email'],
            'private_key'  => (string) $decoded['private_key'],
            'token_uri'    => $token_uri,
        ];
    }

    private function fetch_from_ga4_service_account(string $period): ?array
    {
        $property_id = preg_replace('/[^0-9]/', '', (string) get_option('trending_now_ga4_property_id', '')) ?? '';
        $sa          = self::decode_service_account();

        if ($property_id === '' || $sa === null) {
            $this->last_error = 'GA4 Property ID and Service Account JSON are required for MonsterInsights / direct GA4 Data API mode.';
            return null;
        }

        $token = $this->get_ga4_access_token($sa);
        if ($token === null) {
            return null;
        }

        $start_date = ('7d' === $period) ? '7daysAgo' : '1daysAgo';
        $endpoint   = "https://analyticsdata.googleapis.com/v1beta/properties/{$property_id}:runReport";

        $body = wp_json_encode([
            'dateRanges' => [
                [
                    'startDate' => $start_date,
                    'endDate'   => 'today',
                ],
            ],
            'dimensions' => [
                ['name' => 'pagePath'],
            ],
            'metrics' => [
                ['name' => 'screenPageViews'],
            ],
            'orderBys' => [
                [
                    'metric' => ['metricName' => 'screenPageViews'],
                    'desc'   => true,
                ],
            ],
            'limit' => $this->get_fetch_limit(),
        ]);

        $response = wp_safe_remote_post($endpoint, [
            'timeout' => self::HTTP_TIMEOUT,
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            'body'    => $body ?: '{}',
        ]);

        if (is_wp_error($response)) {
            $this->last_error = 'GA4 Data API error: ' . $response->get_error_message();
            $this->log_debug($this->last_error);
            return null;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            $this->last_error = 'GA4 Data API returned HTTP ' . $code;
            $this->log_debug($this->last_error);
            return null;
        }

        $decoded = json_decode(wp_remote_retrieve_body($response), true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            $this->last_error = 'GA4 Data API returned invalid JSON.';
            return null;
        }

        $url_views = [];
        foreach ((array) ($decoded['rows'] ?? []) as $row) {
            $path  = (string) ($row['dimensionValues'][0]['value'] ?? '');
            $views = (int) ($row['metricValues'][0]['value'] ?? 0);
            if ($path === '' || $views <= 0) {
                continue;
            }
            $url_views[] = [
                'url'   => home_url($path),
                'views' => $views,
            ];
        }

        return $this->map_urls_to_posts($url_views);
    }

    /**
     * Exchange an RS256-signed Service Account JWT for a cached OAuth2 access token.
     *
     * @param array{client_email: string, private_key: string, token_uri: string} $sa
     */
    private function get_ga4_access_token(array $sa): ?string
    {
        $cache_key = 'trending_now_ga4_token_' . substr(hash('sha256', $sa['client_email']), 0, 12);
        $cached    = get_transient($cache_key);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        if (!function_exists('openssl_sign')) {
            $this->last_error = 'PHP OpenSSL extension is required for Service Account authentication.';
            return null;
        }

        $now    = time();
        $header = $this->base64url_encode((string) wp_json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = $this->base64url_encode((string) wp_json_encode([
            'iss'   => $sa['client_email'],
            'scope' => 'https://www.googleapis.com/auth/analytics.readonly',
            'aud'   => $sa['token_uri'],
            'iat'   => $now,
            'exp'   => $now + 3600,
        ]));

        $signature = '';
        $signed    = openssl_sign("{$header}.{$claims}", $signature, $sa['private_key'], OPENSSL_ALGO_SHA256);
        if (!$signed) {
            $this->last_error = 'Failed to sign Service Account JWT with private key.';
            return null;
        }

        $jwt = "{$header}.{$claims}." . $this->base64url_encode($signature);

        $response = wp_safe_remote_post($sa['token_uri'], [
            'timeout' => self::HTTP_TIMEOUT,
            'body'    => [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => $jwt,
            ],
        ]);

        if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
            $this->last_error = is_wp_error($response)
                ? 'OAuth token error: ' . $response->get_error_message()
                : 'OAuth token endpoint returned HTTP ' . (int) wp_remote_retrieve_response_code($response);
            $this->log_debug($this->last_error);
            return null;
        }

        $decoded = json_decode(wp_remote_retrieve_body($response), true);
        $token   = is_array($decoded) ? (string) ($decoded['access_token'] ?? '') : '';
        if ($token === '') {
            $this->last_error = 'OAuth token endpoint did not return an access_token.';
            return null;
        }

        $ttl = max(300, min(3300, (int) ($decoded['expires_in'] ?? 3600) - 120));
        set_transient($cache_key, $token, $ttl);

        return $token;
    }

    private function base64url_encode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /* -------------------------------------------------------------------------
     * Shared URL Mapping, Hydration, Fallback & Cache Cleanup
     * ---------------------------------------------------------------------- */

    /**
     * Resolve URLs/paths to published blog posts, summing duplicate URL variants and sorting by views.
     *
     * @param array<int, array{url: string, views: int}> $url_views
     * @return array<int, array{id: int, views: int}>
     */
    private function map_urls_to_posts(array $url_views): array
    {
        $site_host    = strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));
        $agg          = [];
        $max_age_days = self::get_max_post_age();

        foreach ($url_views as $row) {
            $raw_url = $row['url'];
            $views   = $row['views'];
            if ($views <= 0 || $raw_url === '') {
                continue;
            }

            $parsed_host = strtolower((string) wp_parse_url($raw_url, PHP_URL_HOST));
            if ($parsed_host !== '' && $site_host !== '' && $parsed_host !== $site_host) {
                continue;
            }

            $path = (string) wp_parse_url($raw_url, PHP_URL_PATH);
            if ($path === '' || $path === '/') {
                continue;
            }

            $clean_url = home_url(trailingslashit($path));
            $post_id   = (int) url_to_postid($clean_url);
            if ($post_id <= 0) {
                $post_id = (int) url_to_postid(home_url(untrailingslashit($path)));
            }

            if ($post_id <= 0 || 'post' !== get_post_type($post_id) || 'publish' !== get_post_status($post_id)) {
                continue;
            }

            if (!$this->is_within_max_age($post_id, $max_age_days)) {
                continue;
            }

            $agg[$post_id] = ($agg[$post_id] ?? 0) + $views;
        }

        arsort($agg);

        $out = [];
        foreach ($agg as $post_id => $views) {
            $out[] = [
                'id'    => (int) $post_id,
                'views' => (int) $views,
            ];
            if (count($out) >= self::MAX_CACHED_ITEMS) {
                break;
            }
        }

        return $out;
    }

    /**
     * Convert filtered post ID + view entries into frontend display payloads.
     *
     * @param array<int, array{id: int, views: int}> $entries
     * @return array<int, array{id: int, title: string, url: string, thumbnail: string, views: int}>
     */
    private function hydrate_posts(array $entries): array
    {
        if (empty($entries)) {
            return [];
        }

        $show_thumbnails = (bool) get_option('trending_now_show_thumbnails', true);
        $ids             = array_column($entries, 'id');

        if ($show_thumbnails) {
            _prime_post_caches($ids, false, true);
        }

        $out = [];
        foreach ($entries as $entry) {
            $post_id   = $entry['id'];
            $thumbnail = '';

            if ($show_thumbnails && has_post_thumbnail($post_id)) {
                $thumb_id  = (int) get_post_thumbnail_id($post_id);
                $thumb_url = wp_get_attachment_image_url($thumb_id, 'thumbnail');
                $thumbnail = $thumb_url ? (string) $thumb_url : '';
            }

            $url = get_permalink($post_id);
            if (!$url) {
                continue;
            }

            $out[] = [
                'id'        => $post_id,
                'title'     => html_entity_decode(get_the_title($post_id), ENT_QUOTES, 'UTF-8'),
                'url'       => (string) $url,
                'thumbnail' => $thumbnail,
                'views'     => $entry['views'],
            ];
        }

        return $out;
    }

    /**
     * Prefer last known good cached data for the selected source, falling back to recent posts on cold outage.
     */
    private function get_stale_or_fallback(string $period, string $stale_key): array
    {
        $stale = get_transient($stale_key);
        if (is_array($stale) && !empty($stale)) {
            return $stale;
        }

        $days   = ('7d' === $period) ? 7 : 2;
        $recent = get_posts([
            'post_type'      => 'post',
            'post_status'    => 'publish',
            'posts_per_page' => self::MAX_CACHED_ITEMS,
            'orderby'        => 'date',
            'order'          => 'DESC',
            'date_query'     => [
                [
                    'after' => "{$days} days ago",
                ],
            ],
            'fields'         => 'ids',
        ]);

        $entries = [];
        foreach ($recent as $post_id) {
            $entries[] = [
                'id'    => (int) $post_id,
                'views' => 0,
            ];
        }

        return $this->hydrate_posts($entries);
    }

    /**
     * Clear all per-source and legacy Trending Now transients.
     */
    public function clear_cache(): void
    {
        foreach (['24h', '7d'] as $period) {
            delete_transient("trending_now_{$period}");
            delete_transient("trending_now_{$period}_stale");
            delete_transient("trending_now_{$period}_lock");
            delete_transient("trending_now_{$period}_backoff");

            foreach (self::VALID_SOURCES as $source) {
                delete_transient("trending_now_{$source}_{$period}");
                delete_transient("trending_now_{$source}_{$period}_stale");
                delete_transient("trending_now_{$source}_{$period}_lock");
                delete_transient("trending_now_{$source}_{$period}_backoff");
            }
        }
    }

    private function log_debug(string $message): void
    {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('[TrendingNow] ' . $message);
        }
    }
}
