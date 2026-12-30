<?php
/**
 * Trending Now Widget Display Template
 *
 * @package Trending_Now
 *
 * @var array<int, array{id: int, title: string, url: string, thumbnail: string, views?: int}> $posts_24h
 * @var array<int, array{id: int, title: string, url: string, thumbnail: string, views?: int}> $posts_7d
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

$accent_color = sanitize_hex_color((string) get_option('trending_now_accent_color', '#c41e3a')) ?: '#c41e3a';
$raw_theme    = (string) get_option('trending_now_theme', 'dark');
$theme        = in_array($raw_theme, ['dark', 'light', 'auto'], true) ? $raw_theme : 'dark';
$widget_id    = wp_unique_id('tn_');
?>
<div id="<?php echo esc_attr($widget_id); ?>" class="trending-now-container tn-theme-<?php echo esc_attr($theme); ?>" style="--tn-accent: <?php echo esc_attr($accent_color); ?>;">

    <div class="trending-now-tabs" role="tablist">
        <button type="button" class="trending-now-tab active" data-period="24h" role="tab" aria-selected="true">
            <?php esc_html_e('24 Hours', 'trending-now'); ?>
        </button>
        <button type="button" class="trending-now-tab" data-period="7d" role="tab" aria-selected="false">
            <?php esc_html_e('7 Days', 'trending-now'); ?>
        </button>
    </div>

    <div class="trending-now-content">
        <ol class="trending-now-list trending-now-panel active" data-panel="24h" role="tabpanel">
            <?php if (empty($posts_24h)): ?>
                <li class="trending-now-empty">
                    <?php esc_html_e('No trending posts yet.', 'trending-now'); ?>
                </li>
            <?php else: ?>
                <?php foreach ($posts_24h as $post): ?>
                    <li class="trending-now-item">
                        <a href="<?php echo esc_url($post['url']); ?>" class="trending-now-link">
                            <span class="tn-badge" aria-hidden="true"></span>
                            <?php if (!empty($post['thumbnail'])): ?>
                                <img src="<?php echo esc_url($post['thumbnail']); ?>" alt="<?php echo esc_attr($post['title']); ?>"
                                    width="64" height="48" class="trending-now-thumbnail" loading="lazy" decoding="async" />
                            <?php endif; ?>
                            <span class="trending-now-title">
                                <?php echo esc_html($post['title']); ?>
                            </span>
                        </a>
                    </li>
                <?php endforeach; ?>
            <?php endif; ?>
        </ol>

        <ol class="trending-now-list trending-now-panel" data-panel="7d" role="tabpanel" hidden>
            <?php if (empty($posts_7d)): ?>
                <li class="trending-now-empty">
                    <?php esc_html_e('No trending posts yet.', 'trending-now'); ?>
                </li>
            <?php else: ?>
                <?php foreach ($posts_7d as $post): ?>
                    <li class="trending-now-item">
                        <a href="<?php echo esc_url($post['url']); ?>" class="trending-now-link">
                            <span class="tn-badge" aria-hidden="true"></span>
                            <?php if (!empty($post['thumbnail'])): ?>
                                <img src="<?php echo esc_url($post['thumbnail']); ?>" alt="<?php echo esc_attr($post['title']); ?>"
                                    width="64" height="48" class="trending-now-thumbnail" loading="lazy" decoding="async" />
                            <?php endif; ?>
                            <span class="trending-now-title">
                                <?php echo esc_html($post['title']); ?>
                            </span>
                        </a>
                    </li>
                <?php endforeach; ?>
            <?php endif; ?>
        </ol>
    </div>
</div>
