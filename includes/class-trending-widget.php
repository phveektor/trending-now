<?php
/**
 * Trending Now Widget
 *
 * @package Trending_Now
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class Trending_Widget
 * WordPress widget for displaying trending posts.
 */
class Trending_Widget extends WP_Widget
{
    /**
     * Constructor.
     */
    public function __construct()
    {
        parent::__construct(
            'trending_now_widget',
            __('Trending Now', 'trending-now'),
            [
                'description' => __('Displays trending posts with tabbed filtering.', 'trending-now'),
                'classname' => 'widget_trending_now',
            ]
        );
    }

    /**
     * Output widget content.
     *
     * @param array<string, mixed> $args     Widget arguments.
     * @param array<string, mixed> $instance Widget instance settings.
     * @return void
     */
    public function widget($args, $instance): void
    {
        $title_raw = !empty($instance['title']) ? $instance['title'] : __('Trending Now', 'trending-now');
        $title = apply_filters('widget_title', $title_raw, $instance, $this->id_base);
        $limit = !empty($instance['limit']) ? max(1, min(20, (int) $instance['limit'])) : 10;

        if (!class_exists('Trending_Data')) {
            echo $args['before_widget'];
            printf('<p>%s</p>', esc_html__('Trending data class not found.', 'trending-now'));
            echo $args['after_widget'];
            return;
        }

        $data = new Trending_Data();
        $posts_24h = $data->get_trending_posts('24h', $limit);
        $posts_7d = $data->get_trending_posts('7d', $limit);

        echo $args['before_widget'];

        if (!empty($title)) {
            echo $args['before_title'] . esc_html($title) . $args['after_title'];
        }

        // Load template
        $template = TRENDING_NOW_PLUGIN_PATH . 'templates/widget-display.php';
        if (file_exists($template)) {
            include $template;
        } else {
            printf('<p>%s</p>', esc_html__('Template file not found.', 'trending-now'));
        }

        echo $args['after_widget'];
    }

    /**
     * Output widget settings form.
     *
     * @param array<string, mixed> $instance Current settings.
     * @return void
     */
    public function form($instance): void
    {
        $title = $instance['title'] ?? __('Trending Now', 'trending-now');
        $limit = $instance['limit'] ?? 10;
        ?>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('title')); ?>">
                <?php esc_html_e('Title:', 'trending-now'); ?>
            </label>
            <input class="widefat" id="<?php echo esc_attr($this->get_field_id('title')); ?>"
                name="<?php echo esc_attr($this->get_field_name('title')); ?>" type="text"
                value="<?php echo esc_attr($title); ?>" />
        </p>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('limit')); ?>">
                <?php esc_html_e('Number of posts:', 'trending-now'); ?>
            </label>
            <input class="tiny-text" id="<?php echo esc_attr($this->get_field_id('limit')); ?>"
                name="<?php echo esc_attr($this->get_field_name('limit')); ?>" type="number"
                value="<?php echo esc_attr((string) $limit); ?>" min="1" max="20" step="1" />
            <small>
                <?php esc_html_e('(1-20 posts)', 'trending-now'); ?>
            </small>
        </p>
        <?php
    }

    /**
     * Save widget settings.
     *
     * @param array<string, mixed> $new_instance New settings.
     * @param array<string, mixed> $old_instance Previous settings.
     * @return array<string, mixed>
     */
    public function update($new_instance, $old_instance): array
    {
        return [
            'title' => !empty($new_instance['title']) ? sanitize_text_field($new_instance['title']) : '',
            'limit' => !empty($new_instance['limit']) ? min(20, max(1, (int) $new_instance['limit'])) : 10,
        ];
    }
}

// Register the widget
add_action('widgets_init', function (): void {
    register_widget('Trending_Widget');
});
