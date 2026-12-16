<?php
/**
 * Classic "Upcoming events" widget.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Widget extends WP_Widget
{
    /**
     * Constructor.
     */
    public function __construct()
    {
        parent::__construct(
            'eventora_upcoming',
            __('Upcoming events (Eventora)', 'eventora'),
            [
                'description'                 => __('A short list of the next events.', 'eventora'),
                'customize_selective_refresh' => true,
            ]
        );
    }

    /**
     * Output.
     *
     * @param array $args     Sidebar args.
     * @param array $instance Settings.
     * @return void
     */
    public function widget($args, $instance)
    {
        $title = apply_filters('widget_title', $instance['title'] ?? __('Upcoming events', 'eventora'), $instance, $this->id_base);
        echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
        if ($title) {
            echo $args['before_title'] . esc_html($title) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
        }
        $html = Eventora_Shortcodes::upcoming_events(
            [
                'limit'      => isset($instance['limit']) ? (int) $instance['limit'] : 5,
                'category'   => $instance['category'] ?? '',
                'show_image' => !empty($instance['show_image']) ? 'yes' : 'no',
            ]
        );
        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the template.
        echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
    }

    /**
     * Settings form.
     *
     * @param array $instance Settings.
     * @return string
     */
    public function form($instance)
    {
        $title      = $instance['title'] ?? __('Upcoming events', 'eventora');
        $limit      = isset($instance['limit']) ? (int) $instance['limit'] : 5;
        $category   = $instance['category'] ?? '';
        $show_image = !empty($instance['show_image']);
        $terms      = get_terms(
            [
                'taxonomy'   => Eventora_Post_Types::CATEGORY,
                'hide_empty' => false,
            ]
        );
        ?>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('title')); ?>"><?php esc_html_e('Title:', 'eventora'); ?></label>
            <input class="widefat" id="<?php echo esc_attr($this->get_field_id('title')); ?>" name="<?php echo esc_attr($this->get_field_name('title')); ?>" type="text" value="<?php echo esc_attr($title); ?>">
        </p>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('limit')); ?>"><?php esc_html_e('Number of events:', 'eventora'); ?></label>
            <input class="tiny-text" id="<?php echo esc_attr($this->get_field_id('limit')); ?>" name="<?php echo esc_attr($this->get_field_name('limit')); ?>" type="number" min="1" max="20" value="<?php echo esc_attr($limit); ?>">
        </p>
        <?php if (!is_wp_error($terms) && $terms) : ?>
            <p>
                <label for="<?php echo esc_attr($this->get_field_id('category')); ?>"><?php esc_html_e('Category:', 'eventora'); ?></label>
                <select class="widefat" id="<?php echo esc_attr($this->get_field_id('category')); ?>" name="<?php echo esc_attr($this->get_field_name('category')); ?>">
                    <option value=""><?php esc_html_e('All categories', 'eventora'); ?></option>
                    <?php foreach ($terms as $term) : ?>
                        <option value="<?php echo esc_attr($term->slug); ?>" <?php selected($category, $term->slug); ?>><?php echo esc_html($term->name); ?></option>
                    <?php endforeach; ?>
                </select>
            </p>
        <?php endif; ?>
        <p>
            <input type="checkbox" id="<?php echo esc_attr($this->get_field_id('show_image')); ?>" name="<?php echo esc_attr($this->get_field_name('show_image')); ?>" value="1" <?php checked($show_image); ?>>
            <label for="<?php echo esc_attr($this->get_field_id('show_image')); ?>"><?php esc_html_e('Show images', 'eventora'); ?></label>
        </p>
        <?php
        return '';
    }

    /**
     * Save settings.
     *
     * @param array $new_instance New.
     * @param array $old_instance Old.
     * @return array
     */
    public function update($new_instance, $old_instance)
    {
        return [
            'title'      => sanitize_text_field($new_instance['title'] ?? ''),
            'limit'      => max(1, min(20, absint($new_instance['limit'] ?? 5))),
            'category'   => sanitize_title($new_instance['category'] ?? ''),
            'show_image' => empty($new_instance['show_image']) ? 0 : 1,
        ];
    }
}
