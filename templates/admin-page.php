<?php
/**
 * Trending Now Admin Page Template
 *
 * Provides analytics source toggles (Jetpack Stats default, Clicky, GA4 via Site Kit,
 * GA4 via MonsterInsights / Service Account), credentials fields, styling options,
 * and live connection testing.
 *
 * @package Trending_Now
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

$active_source = class_exists('Trending_Data') ? Trending_Data::get_active_source() : 'jetpack';
$statuses      = class_exists('Trending_Data') ? Trending_Data::get_source_statuses() : [];

$cache_duration = max(60, min(86400, (int) get_option('trending_now_cache_duration', 900)));
$show_thumbs    = (bool) get_option('trending_now_show_thumbnails', true);
$accent_color   = sanitize_hex_color((string) get_option('trending_now_accent_color', '#c41e3a')) ?: '#c41e3a';
$raw_theme      = (string) get_option('trending_now_theme', 'dark');
$theme          = in_array($raw_theme, ['dark', 'light', 'auto'], true) ? $raw_theme : 'dark';
$max_post_age   = class_exists('Trending_Data') ? Trending_Data::get_max_post_age() : 0;

$clicky_site_id  = (string) get_option('trending_now_clicky_site_id', '');
$clicky_has_key  = ((string) get_option('trending_now_clicky_site_key', '')) !== '';
$ga4_property_id = (string) get_option('trending_now_ga4_property_id', '');

$sa_email = '';
$raw_sa   = (string) get_option('trending_now_ga4_service_account', '');
if ($raw_sa !== '') {
    $dec_sa = json_decode($raw_sa, true);
    if (is_array($dec_sa) && !empty($dec_sa['client_email'])) {
        $sa_email = (string) $dec_sa['client_email'];
    }
}
?>
<style>
.tn-dashboard-wrap {
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
    color: #e2e8f0;
    padding: 36px;
    border-radius: 16px;
    margin: 20px 20px 20px 0;
    box-shadow: 0 20px 40px rgba(0, 0, 0, 0.35);
    max-width: 960px;
}
.tn-dashboard-header {
    margin-bottom: 28px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.1);
    padding-bottom: 18px;
}
.tn-dashboard-header h1 {
    color: #fff;
    font-size: 26px;
    font-weight: 700;
    margin: 0 0 8px 0;
}
.tn-dashboard-header p {
    margin: 0;
    color: #94a3b8;
    font-size: 14px;
}
.tn-glass-card {
    background: rgba(255, 255, 255, 0.05);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 12px;
    padding: 24px;
    margin-bottom: 22px;
}
.tn-glass-card h2 {
    color: #fff;
    margin: 0 0 14px 0;
    font-size: 18px;
    font-weight: 600;
}
.tn-source-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 12px;
}
@media (max-width: 782px) {
    .tn-source-grid { grid-template-columns: 1fr; }
}
.tn-source-card {
    position: relative;
    display: flex;
    flex-direction: column;
    gap: 6px;
    padding: 16px;
    border-radius: 10px;
    border: 1.5px solid rgba(255, 255, 255, 0.12);
    background: rgba(15, 23, 42, 0.55);
    cursor: pointer;
    transition: border-color 0.2s ease, background 0.2s ease;
}
.tn-source-card:hover {
    border-color: rgba(59, 130, 246, 0.6);
}
.tn-source-card.selected {
    border-color: #3b82f6;
    background: rgba(59, 130, 246, 0.14);
}
.tn-source-card input[type="radio"] {
    position: absolute;
    opacity: 0;
    pointer-events: none;
}
.tn-source-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}
.tn-source-title {
    color: #fff;
    font-weight: 600;
    font-size: 14px;
}
.tn-badge-pill {
    padding: 2px 9px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 600;
    white-space: nowrap;
}
.tn-badge-ok { background: rgba(34, 197, 94, 0.2); color: #86efac; }
.tn-badge-warn { background: rgba(245, 158, 11, 0.2); color: #fcd34d; }
.tn-source-desc {
    color: #cbd5e1;
    font-size: 12.5px;
    line-height: 1.45;
}
.tn-source-detail {
    color: #94a3b8;
    font-size: 11.5px;
    line-height: 1.4;
}
.tn-field {
    margin-bottom: 18px;
}
.tn-field label.tn-label {
    display: block;
    color: #e2e8f0;
    font-weight: 500;
    margin-bottom: 6px;
}
.tn-modern-input,
.tn-textarea {
    width: 100%;
    max-width: 520px;
    background: rgba(0, 0, 0, 0.28) !important;
    border: 1px solid rgba(255, 255, 255, 0.2) !important;
    color: #fff !important;
    border-radius: 8px !important;
    padding: 8px 12px !important;
    box-shadow: none !important;
}
.tn-textarea {
    max-width: 100%;
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    font-size: 12px;
}
.tn-modern-input:focus,
.tn-textarea:focus {
    border-color: #3b82f6 !important;
    outline: none !important;
}
.tn-modern-input option {
    background: #1e293b;
    color: #f1f5f9;
}
.tn-help {
    margin: 5px 0 0 0;
    color: #94a3b8;
    font-size: 12px;
}
.tn-toggle-row {
    display: flex;
    align-items: center;
    gap: 12px;
}
.tn-toggle {
    position: relative;
    display: inline-block;
    width: 44px;
    height: 24px;
    flex-shrink: 0;
}
.tn-toggle input { opacity: 0; width: 0; height: 0; }
.tn-slider {
    position: absolute;
    cursor: pointer;
    top: 0; left: 0; right: 0; bottom: 0;
    background-color: rgba(255, 255, 255, 0.2);
    transition: 0.25s;
    border-radius: 34px;
}
.tn-slider:before {
    position: absolute;
    content: "";
    height: 18px;
    width: 18px;
    left: 3px;
    bottom: 3px;
    background-color: #fff;
    transition: 0.25s;
    border-radius: 50%;
}
input:checked + .tn-slider { background-color: #3b82f6; }
input:checked + .tn-slider:before { transform: translateX(20px); }
.tn-color-input {
    -webkit-appearance: none;
    border: none;
    width: 42px;
    height: 42px;
    border-radius: 50%;
    cursor: pointer;
    padding: 0;
    background: transparent;
}
.tn-color-input::-webkit-color-swatch-wrapper { padding: 0; }
.tn-color-input::-webkit-color-swatch { border: 2px solid rgba(255,255,255,0.25); border-radius: 50%; }
.tn-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px;
}
.tn-btn {
    border: none;
    border-radius: 8px;
    padding: 10px 20px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    transition: transform 0.15s ease, background 0.2s ease;
}
.tn-btn-primary {
    background: #3b82f6;
    color: #fff;
}
.tn-btn-primary:hover { background: #2563eb; }
.tn-btn-secondary {
    background: rgba(255, 255, 255, 0.1);
    color: #f1f5f9;
    border: 1px solid rgba(255, 255, 255, 0.18);
}
.tn-btn-secondary:hover { background: rgba(255, 255, 255, 0.16); }
.tn-probe-output {
    margin-top: 14px;
    padding: 14px;
    border-radius: 8px;
    background: rgba(0, 0, 0, 0.38);
    border: 1px solid rgba(255, 255, 255, 0.12);
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    font-size: 12px;
    line-height: 1.5;
    white-space: pre-wrap;
    color: #e2e8f0;
    display: none;
}
.tn-probe-output.visible { display: block; }
.tn-cred-section { display: none; margin-top: 14px; padding-top: 14px; border-top: 1px solid rgba(255,255,255,0.08); }
.tn-cred-section.visible { display: block; }
</style>

<div class="tn-dashboard-wrap">
    <div class="tn-dashboard-header">
        <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
        <p><?php esc_html_e('Switch between bot-filtered analytics sources with cached lookups and zero frontend database writes.', 'trending-now'); ?></p>
    </div>

    <?php settings_errors(); ?>

    <form action="options.php" method="post">
        <?php settings_fields('trending_now_settings'); ?>

        <div class="tn-glass-card">
            <h2><?php esc_html_e('Analytics Data Source', 'trending-now'); ?></h2>
            <div class="tn-source-grid" id="tn-source-grid">
                <?php foreach ($statuses as $source_id => $meta):
                    $is_selected = ($active_source === $source_id);
                    $badge_cls   = $meta['ready'] ? 'tn-badge-ok' : 'tn-badge-warn';
                ?>
                <label class="tn-source-card<?php echo $is_selected ? ' selected' : ''; ?>" data-source="<?php echo esc_attr($source_id); ?>">
                    <input type="radio" name="trending_now_source" value="<?php echo esc_attr($source_id); ?>" <?php checked($active_source, $source_id); ?> />
                    <span class="tn-source-top">
                        <span class="tn-source-title"><?php echo esc_html($meta['label']); ?></span>
                        <span class="tn-badge-pill <?php echo esc_attr($badge_cls); ?>"><?php echo esc_html($meta['badge']); ?></span>
                    </span>
                    <span class="tn-source-desc"><?php echo esc_html($meta['description']); ?></span>
                    <span class="tn-source-detail"><?php echo esc_html($meta['detail']); ?></span>
                </label>
                <?php endforeach; ?>
            </div>

            <div class="tn-actions" style="margin-top: 14px;">
                <button type="button" id="tn-test-source" class="tn-btn tn-btn-secondary"><?php esc_html_e('Test Selected Source Live', 'trending-now'); ?></button>
                <button type="button" id="tn-clear-cache" class="tn-btn tn-btn-secondary"><?php esc_html_e('Clear All Caches', 'trending-now'); ?></button>
            </div>
            <div id="tn-probe-output" class="tn-probe-output" role="status" aria-live="polite"></div>

            <!-- Optional Clicky overrides -->
            <div class="tn-cred-section<?php echo ('clicky' === $active_source) ? ' visible' : ''; ?>" data-cred="clicky">
                <h2 style="font-size:15px;margin-bottom:8px;"><?php esc_html_e('Clicky Credentials Override (Optional)', 'trending-now'); ?></h2>
                <p class="tn-help" style="margin-bottom:12px;">
                    <?php esc_html_e('Leave blank to auto-read Site ID and Site Key from the active Clicky Analytics plugin.', 'trending-now'); ?>
                </p>
                <div class="tn-field">
                    <label class="tn-label" for="tn-clicky-id"><?php esc_html_e('Clicky Site ID', 'trending-now'); ?></label>
                    <input id="tn-clicky-id" type="text" name="trending_now_clicky_site_id" value="<?php echo esc_attr($clicky_site_id); ?>" class="tn-modern-input" placeholder="e.g. 101234567" />
                </div>
                <div class="tn-field">
                    <label class="tn-label" for="tn-clicky-key"><?php esc_html_e('Clicky Site Key', 'trending-now'); ?></label>
                    <input id="tn-clicky-key" type="password" name="trending_now_clicky_site_key" value="" class="tn-modern-input" autocomplete="new-password" placeholder="<?php echo $clicky_has_key ? esc_attr__('Saved — enter new value to replace or __CLEAR__ to remove', 'trending-now') : esc_attr__('Optional override key', 'trending-now'); ?>" />
                </div>
            </div>

            <!-- Optional MonsterInsights / direct GA4 Data API credentials -->
            <div class="tn-cred-section<?php echo ('ga4_monsterinsights' === $active_source) ? ' visible' : ''; ?>" data-cred="ga4_monsterinsights">
                <h2 style="font-size:15px;margin-bottom:8px;"><?php esc_html_e('GA4 Data API Credentials (MonsterInsights Mode)', 'trending-now'); ?></h2>
                <p class="tn-help" style="margin-bottom:12px;">
                    <?php esc_html_e('MonsterInsights does not expose a Google OAuth token to third-party plugins. Provide your numeric GA4 Property ID and a read-only Google Cloud Service Account JSON granted Viewer access on the GA4 property.', 'trending-now'); ?>
                </p>
                <div class="tn-field">
                    <label class="tn-label" for="tn-ga4-prop"><?php esc_html_e('GA4 Numeric Property ID', 'trending-now'); ?></label>
                    <input id="tn-ga4-prop" type="text" name="trending_now_ga4_property_id" value="<?php echo esc_attr($ga4_property_id); ?>" class="tn-modern-input" placeholder="e.g. 123456789" />
                </div>
                <div class="tn-field">
                    <label class="tn-label" for="tn-ga4-sa"><?php esc_html_e('Service Account JSON', 'trending-now'); ?></label>
                    <?php if ($sa_email !== ''): ?>
                        <p class="tn-help" style="color:#86efac;margin-bottom:6px;"><?php echo esc_html(sprintf('Saved service account: %s (enter new JSON to replace or __CLEAR__ to remove)', $sa_email)); ?></p>
                    <?php endif; ?>
                    <textarea id="tn-ga4-sa" name="trending_now_ga4_service_account" rows="4" class="tn-textarea" placeholder='{"client_email":"...","private_key":"-----BEGIN PRIVATE KEY-----..."}'></textarea>
                </div>
            </div>
        </div>

        <div class="tn-glass-card">
            <h2><?php esc_html_e('Display & Caching', 'trending-now'); ?></h2>
            <div class="tn-field">
                <label class="tn-label" for="tn-cache-duration"><?php esc_html_e('Cache Duration (seconds)', 'trending-now'); ?></label>
                <input id="tn-cache-duration" type="number" name="trending_now_cache_duration" value="<?php echo esc_attr((string) $cache_duration); ?>" min="60" max="86400" step="60" class="tn-modern-input" style="max-width:200px;" />
                <p class="tn-help"><?php esc_html_e('How long to cache rankings from the active source (60-86400 seconds).', 'trending-now'); ?></p>
            </div>

            <div class="tn-field">
                <label class="tn-label" for="tn-max-post-age"><?php esc_html_e('Max Post Age (Freshness Filter)', 'trending-now'); ?></label>
                <select id="tn-max-post-age" name="trending_now_max_post_age" class="tn-modern-input" style="max-width:260px;">
                    <option value="0" <?php selected($max_post_age, 0); ?>><?php esc_html_e('All time (no age limit)', 'trending-now'); ?></option>
                    <option value="7" <?php selected($max_post_age, 7); ?>><?php esc_html_e('Published in last 7 days', 'trending-now'); ?></option>
                    <option value="14" <?php selected($max_post_age, 14); ?>><?php esc_html_e('Published in last 14 days', 'trending-now'); ?></option>
                    <option value="30" <?php selected($max_post_age, 30); ?>><?php esc_html_e('Published in last 30 days', 'trending-now'); ?></option>
                    <option value="90" <?php selected($max_post_age, 90); ?>><?php esc_html_e('Published in last 90 days', 'trending-now'); ?></option>
                    <option value="180" <?php selected($max_post_age, 180); ?>><?php esc_html_e('Published in last 180 days', 'trending-now'); ?></option>
                    <option value="365" <?php selected($max_post_age, 365); ?>><?php esc_html_e('Published in last year', 'trending-now'); ?></option>
                </select>
                <p class="tn-help"><?php esc_html_e('Prevents older evergreen articles from dominating trending lists. Evaluated only on cache refresh.', 'trending-now'); ?></p>
            </div>

            <div class="tn-field">
                <label class="tn-label" for="tn-theme"><?php esc_html_e('Widget Theme Preset', 'trending-now'); ?></label>
                <select id="tn-theme" name="trending_now_theme" class="tn-modern-input" style="max-width:260px;">
                    <option value="dark" <?php selected($theme, 'dark'); ?>><?php esc_html_e('Dark (Default)', 'trending-now'); ?></option>
                    <option value="light" <?php selected($theme, 'light'); ?>><?php esc_html_e('Light', 'trending-now'); ?></option>
                    <option value="auto" <?php selected($theme, 'auto'); ?>><?php esc_html_e('Auto (System Preference)', 'trending-now'); ?></option>
                </select>
                <p class="tn-help"><?php esc_html_e('Match dark or light site designs using lightweight CSS variables.', 'trending-now'); ?></p>
            </div>

            <div class="tn-field tn-toggle-row">
                <label class="tn-toggle">
                    <input type="checkbox" name="trending_now_show_thumbnails" value="1" <?php checked(true, $show_thumbs); ?> />
                    <span class="tn-slider"></span>
                </label>
                <span><?php esc_html_e('Show post thumbnails', 'trending-now'); ?></span>
            </div>

            <div class="tn-field" style="margin-bottom:0;">
                <label class="tn-label" for="tn-accent-color"><?php esc_html_e('Accent Color', 'trending-now'); ?></label>
                <input id="tn-accent-color" type="color" name="trending_now_accent_color" value="<?php echo esc_attr($accent_color); ?>" class="tn-color-input" />
            </div>
        </div>

        <button type="submit" class="tn-btn tn-btn-primary" style="padding:12px 28px;font-size:15px;">
            <?php esc_html_e('Save Settings', 'trending-now'); ?>
        </button>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var tnCfg = <?php echo wp_json_encode([
        'ajaxUrl' => esc_url_raw(admin_url('admin-ajax.php')),
        'nonce'   => wp_create_nonce('tn_admin'),
    ]); ?>;

    var cards = document.querySelectorAll('.tn-source-card');
    var credSections = document.querySelectorAll('.tn-cred-section');
    var output = document.getElementById('tn-probe-output');

    function selectedSource() {
        var checked = document.querySelector('input[name="trending_now_source"]:checked');
        return checked ? checked.value : 'jetpack';
    }

    function syncCards() {
        var src = selectedSource();
        cards.forEach(function (card) {
            card.classList.toggle('selected', card.getAttribute('data-source') === src);
        });
        credSections.forEach(function (sec) {
            sec.classList.toggle('visible', sec.getAttribute('data-cred') === src);
        });
    }

    cards.forEach(function (card) {
        var input = card.querySelector('input[type="radio"]');
        if (input) {
            input.addEventListener('change', syncCards);
        }
        card.addEventListener('click', function () {
            if (input && !input.checked) {
                input.checked = true;
                syncCards();
            }
        });
    });

    function showOutput(text) {
        if (!output) return;
        output.textContent = text;
        output.classList.add('visible');
    }

    document.getElementById('tn-test-source')?.addEventListener('click', function () {
        var src = selectedSource();
        showOutput('Testing "' + src + '" live...');
        fetch(tnCfg.ajaxUrl + '?action=tn_test_source&source=' + encodeURIComponent(src) + '&_wpnonce=' + encodeURIComponent(tnCfg.nonce))
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res || !res.success) {
                    showOutput('FAILED [' + src + ']: ' + (res && res.data && res.data.error ? res.data.error : 'Unknown error'));
                    return;
                }
                var d = res.data;
                var lines = [
                    'OK [' + d.source + '] — 24h: ' + d.count_24h + ' posts | 7d: ' + d.count_7d + ' posts',
                    '',
                    'Top 7d:'
                ];
                (d.sample_7d || []).forEach(function (p, i) {
                    lines.push('  ' + (i + 1) + '. [' + p.views + ' views] ' + p.title);
                });
                showOutput(lines.join('\n'));
            })
            .catch(function (err) {
                showOutput('Request error: ' + err.message);
            });
    });

    document.getElementById('tn-clear-cache')?.addEventListener('click', function () {
        showOutput('Clearing caches...');
        fetch(tnCfg.ajaxUrl + '?action=tn_clear_cache&_wpnonce=' + encodeURIComponent(tnCfg.nonce))
            .then(function (r) { return r.json(); })
            .then(function () {
                showOutput('All Trending Now source caches cleared.');
            })
            .catch(function (err) {
                showOutput('Request error: ' + err.message);
            });
    });

    syncCards();
});
</script>
