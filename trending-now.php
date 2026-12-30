<?php
/**
 * Plugin Name: Trending Now
 * Plugin URI: https://github.com/phvvektor
 * Description: Displays bot-filtered trending posts powered by Jetpack Stats (default), Clicky, or Google Analytics (Site Kit / MonsterInsights) with admin toggles.
 * Version: 1.3.0
 * Author: Phveektor
 * Author URI: https://github.com/phvvektor
 * License: GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: trending-now
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 8.3
 *
 * @package Trending_Now
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('TRENDING_NOW_VERSION', '1.3.0');
define('TRENDING_NOW_PLUGIN_URL', plugin_dir_url(__FILE__));
define('TRENDING_NOW_PLUGIN_PATH', plugin_dir_path(__FILE__));

/**
 * Autoload required include files for plugin classes.
 */
function trending_now_autoload_includes(): void
{
    $includes = [
        'includes/class-trending-data.php',
        'includes/class-trending-widget.php',
    ];

    foreach ($includes as $file) {
        $path = TRENDING_NOW_PLUGIN_PATH . $file;
        if (file_exists($path)) {
            require_once $path;
        }
    }
}

trending_now_autoload_includes();

/**
 * Clear cached rankings whenever source or display/cache settings change.
 */
foreach ([
    'trending_now_source',
    'trending_now_cache_duration',
    'trending_now_show_thumbnails',
    'trending_now_max_post_age',
    'trending_now_clicky_site_id',
    'trending_now_clicky_site_key',
    'trending_now_ga4_property_id',
    'trending_now_ga4_service_account',
] as $tn_opt) {
    add_action("update_option_{$tn_opt}", static function (): void {
        if (class_exists('Trending_Data')) {
            (new Trending_Data())->clear_cache();
        }
    });
}

// Admin menu and settings page.
add_action('admin_menu', function (): void {
    add_options_page(
        __('Trending Now Settings', 'trending-now'),
        __('Trending Now', 'trending-now'),
        'manage_options',
        'trending-now-settings',
        'trending_now_settings_page'
    );
});

// Register settings.
add_action('admin_init', function (): void {
    register_setting('trending_now_settings', 'trending_now_source', [
        'type'              => 'string',
        'sanitize_callback' => static fn($v): string => class_exists('Trending_Data')
            ? Trending_Data::sanitize_source((string) $v)
            : 'jetpack',
        'default'           => 'jetpack',
    ]);

    register_setting('trending_now_settings', 'trending_now_cache_duration', [
        'type'              => 'integer',
        'sanitize_callback' => static fn($v): int => max(60, min(86400, absint($v))),
        'default'           => 900,
    ]);

    register_setting('trending_now_settings', 'trending_now_show_thumbnails', [
        'type'              => 'boolean',
        'sanitize_callback' => 'rest_sanitize_boolean',
        'default'           => true,
    ]);

    register_setting('trending_now_settings', 'trending_now_accent_color', [
        'type'              => 'string',
        'sanitize_callback' => static fn($v): string => sanitize_hex_color((string) $v) ?: '#c41e3a',
        'default'           => '#c41e3a',
    ]);

    register_setting('trending_now_settings', 'trending_now_theme', [
        'type'              => 'string',
        'sanitize_callback' => static fn($v): string => in_array((string) $v, ['dark', 'light', 'auto'], true) ? (string) $v : 'dark',
        'default'           => 'dark',
    ]);

    register_setting('trending_now_settings', 'trending_now_max_post_age', [
        'type'              => 'integer',
        'sanitize_callback' => static fn($v): int => in_array(absint($v), [0, 7, 14, 30, 90, 180, 365], true) ? absint($v) : 0,
        'default'           => 0,
    ]);

    register_setting('trending_now_settings', 'trending_now_clicky_site_id', [
        'type'              => 'string',
        'sanitize_callback' => static fn($v): string => preg_replace('/[^0-9]/', '', (string) $v) ?? '',
        'default'           => '',
    ]);

    register_setting('trending_now_settings', 'trending_now_clicky_site_key', [
        'type'              => 'string',
        'sanitize_callback' => static function ($v): string {
            $trimmed = trim((string) $v);
            if ($trimmed === '') {
                return (string) get_option('trending_now_clicky_site_key', '');
            }
            if ($trimmed === '__CLEAR__') {
                return '';
            }
            return sanitize_text_field($trimmed);
        },
        'default'           => '',
        'show_in_rest'      => false,
    ]);

    register_setting('trending_now_settings', 'trending_now_ga4_property_id', [
        'type'              => 'string',
        'sanitize_callback' => static fn($v): string => preg_replace('/[^0-9]/', '', (string) $v) ?? '',
        'default'           => '',
    ]);

    register_setting('trending_now_settings', 'trending_now_ga4_service_account', [
        'type'              => 'string',
        'sanitize_callback' => static function ($v): string {
            $raw = trim((string) wp_unslash($v));
            if ($raw === '') {
                return (string) get_option('trending_now_ga4_service_account', '');
            }
            if ($raw === '__CLEAR__') {
                return '';
            }
            $decoded = json_decode($raw, true);
            if (
                json_last_error() !== JSON_ERROR_NONE
                || !is_array($decoded)
                || empty($decoded['client_email'])
                || empty($decoded['private_key'])
                || strpos((string) $decoded['private_key'], 'PRIVATE KEY') === false
            ) {
                add_settings_error(
                    'trending_now_ga4_service_account',
                    'invalid_sa_json',
                    __('Invalid GA4 Service Account JSON. Must include valid client_email and private_key fields.', 'trending-now'),
                    'error'
                );
                return (string) get_option('trending_now_ga4_service_account', '');
            }
            return wp_json_encode([
                'client_email' => sanitize_email((string) $decoded['client_email']),
                'private_key'  => (string) $decoded['private_key'],
                'token_uri'    => !empty($decoded['token_uri']) && wp_http_validate_url((string) $decoded['token_uri'])
                    ? (string) $decoded['token_uri']
                    : 'https://oauth2.googleapis.com/token',
            ]) ?: '';
        },
        'default'           => '',
        'show_in_rest'      => false,
    ]);
});

/**
 * Admin AJAX: Test a selected analytics source directly (no cache).
 */
add_action('wp_ajax_tn_test_source', static function (): void {
    check_ajax_referer('tn_admin');
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['error' => 'forbidden'], 403);
    }

    if (!class_exists('Trending_Data')) {
        wp_send_json_error(['error' => 'missing_data_class'], 500);
    }

    $source = isset($_GET['source'])
        ? Trending_Data::sanitize_source(sanitize_key((string) wp_unslash($_GET['source'])))
        : Trending_Data::get_active_source();

    $td     = new Trending_Data();
    $result = $td->probe_source($source);

    if (!$result['ok']) {
        wp_send_json_error($result, 200);
    }

    wp_send_json_success($result);
});

/**
 * Admin AJAX: Purge all Trending Now transients.
 */
add_action('wp_ajax_tn_clear_cache', static function (): void {
    check_ajax_referer('tn_admin');
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['error' => 'forbidden'], 403);
    }

    if (class_exists('Trending_Data')) {
        (new Trending_Data())->clear_cache();
    }

    wp_send_json_success(['cleared' => true]);
});

/**
 * Render the plugin settings page in the admin dashboard.
 */
function trending_now_settings_page(): void
{
    if (!current_user_can('manage_options')) {
        return;
    }

    $template = TRENDING_NOW_PLUGIN_PATH . 'templates/admin-page.php';
    if (file_exists($template)) {
        require $template;
    } else {
        printf('<div class="notice notice-error"><p>%s</p></div>', esc_html__('Admin template file missing.', 'trending-now'));
    }
}

/**
 * Main plugin class for Trending Now.
 */
final class TrendingNow
{
    private static ?TrendingNow $instance = null;

    public static function get_instance(): TrendingNow
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        add_action('init', [$this, 'init']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);

        register_activation_hook(__FILE__, [$this, 'activate']);
        register_deactivation_hook(__FILE__, [$this, 'deactivate']);
    }

    public function init(): void
    {
        load_plugin_textdomain('trending-now', false, dirname(plugin_basename(__FILE__)) . '/languages');
    }

    public function enqueue_assets(): void
    {
        if (is_feed() || wp_is_json_request()) {
            return;
        }

        if (!is_active_widget(false, false, 'trending_now_widget', true)) {
            return;
        }

        $css_file = TRENDING_NOW_PLUGIN_PATH . 'assets/trending-now.css';
        $js_file  = TRENDING_NOW_PLUGIN_PATH . 'assets/trending-now.js';

        wp_enqueue_style(
            'trending-now-style',
            TRENDING_NOW_PLUGIN_URL . 'assets/trending-now.css',
            [],
            file_exists($css_file) ? (string) filemtime($css_file) : TRENDING_NOW_VERSION
        );

        wp_enqueue_script(
            'trending-now-script',
            TRENDING_NOW_PLUGIN_URL . 'assets/trending-now.js',
            [],
            file_exists($js_file) ? (string) filemtime($js_file) : TRENDING_NOW_VERSION,
            [
                'in_footer' => true,
                'strategy'  => 'defer',
            ]
        );
    }

    public function activate(): void
    {
        if (false === get_option('trending_now_source')) {
            add_option('trending_now_source', 'jetpack');
        }
        if (false === get_option('trending_now_clicky_site_key')) {
            add_option('trending_now_clicky_site_key', '', '', false);
        }
        if (false === get_option('trending_now_ga4_service_account')) {
            add_option('trending_now_ga4_service_account', '', '', false);
        }
        if (class_exists('Trending_Data')) {
            (new Trending_Data())->clear_cache();
        }
    }

    public function deactivate(): void
    {
        if (class_exists('Trending_Data')) {
            (new Trending_Data())->clear_cache();
        }
    }
}

TrendingNow::get_instance();
