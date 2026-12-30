<?php
/**
 * Uninstall Trending Now Plugin
 *
 * Removes all plugin options and per-source transients cleanly without flushing site object cache.
 *
 * @package Trending_Now
 */

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

foreach ([
    'trending_now_source',
    'trending_now_cache_duration',
    'trending_now_show_thumbnails',
    'trending_now_accent_color',
    'trending_now_theme',
    'trending_now_max_post_age',
    'trending_now_clicky_site_id',
    'trending_now_clicky_site_key',
    'trending_now_ga4_property_id',
    'trending_now_ga4_service_account',
] as $option_key) {
    delete_option($option_key);
}

$sources = ['jetpack', 'clicky', 'ga4_sitekit', 'ga4_monsterinsights'];
foreach (['24h', '7d'] as $period) {
    delete_transient("trending_now_{$period}");
    delete_transient("trending_now_{$period}_stale");
    delete_transient("trending_now_{$period}_lock");
    delete_transient("trending_now_{$period}_backoff");

    foreach ($sources as $source) {
        delete_transient("trending_now_{$source}_{$period}");
        delete_transient("trending_now_{$source}_{$period}_stale");
        delete_transient("trending_now_{$source}_{$period}_lock");
        delete_transient("trending_now_{$source}_{$period}_backoff");
    }
}
