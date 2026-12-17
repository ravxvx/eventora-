<?php
/**
 * Admin: menus, meta boxes, list columns, duplicate, setup notice.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Admin
{
    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_init', [Eventora_Settings::class, 'register']);
        add_action('admin_init', [__CLASS__, 'setup_actions']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'assets']);
        add_action('add_meta_boxes', [__CLASS__, 'meta_boxes']);
        add_action('save_post', [__CLASS__, 'save'], 10, 2);
        add_action('admin_notices', [__CLASS__, 'notices']);

        $event = Eventora_Post_Types::EVENT;
        add_filter("manage_{$event}_posts_columns", [__CLASS__, 'columns']);
        add_action("manage_{$event}_posts_custom_column", [__CLASS__, 'column'], 10, 2);
        add_filter("manage_edit-{$event}_sortable_columns", [__CLASS__, 'sortable']);
        add_action('pre_get_posts', [__CLASS__, 'admin_query']);
        add_action('restrict_manage_posts', [__CLASS__, 'filters']);
        add_filter('post_row_actions', [__CLASS__, 'row_actions'], 10, 2);
        add_action('admin_action_eventora_duplicate', [__CLASS__, 'duplicate_action']);
        add_filter('display_post_states', [__CLASS__, 'post_states'], 10, 2);
        add_filter('plugin_action_links_' . plugin_basename(EVENTORA_FILE), [__CLASS__, 'plugin_links']);
    }

    /**
     * Admin menu items under Eventora.
     *
     * @return void
     */
    public static function menu()
    {
        $parent = 'edit.php?post_type=' . Eventora_Post_Types::EVENT;
        add_submenu_page($parent, __('Form fields', 'eventora'), __('Form fields', 'eventora'), 'manage_options', 'eventora-fields', [Eventora_Field_Editor::class, 'render']);
        add_submenu_page($parent, __('Shortcodes', 'eventora'), __('Shortcodes', 'eventora'), 'edit_posts', 'eventora-shortcodes', [__CLASS__, 'shortcodes_page']);
        add_submenu_page($parent, __('Eventora settings', 'eventora'), __('Settings', 'eventora'), 'manage_options', 'eventora-settings', [Eventora_Settings::class, 'render_page']);
    }

    /**
     * Settings link on the Plugins screen.
     *
     * @param array $links Links.
     * @return array
     */
    public static function plugin_links($links)
    {
        array_unshift($links, '<a href="' . esc_url(admin_url('edit.php?post_type=' . Eventora_Post_Types::EVENT . '&page=eventora-settings')) . '">' . esc_html__('Settings', 'eventora') . '</a>');
        return $links;
    }

    /**
     * Admin CSS/JS on our screens.
     *
     * @param string $hook Hook suffix.
     * @return void
     */
    public static function assets($hook)
    {
        $screen = get_current_screen();
        $ours   = $screen && (in_array($screen->post_type, [Eventora_Post_Types::EVENT, Eventora_Post_Types::ORGANIZER, Eventora_Post_Types::VENUE], true));
        if (!$ours && 'plugins.php' !== $hook) {
            return;
        }
        if ($screen && false !== strpos((string) $screen->id, 'eventora-settings')) {
            wp_enqueue_style('eventora-preview', EVENTORA_URL . 'assets/eventora.css', [], EVENTORA_VERSION);
        }
        wp_enqueue_style('eventora-admin', EVENTORA_URL . 'assets/admin.css', [], EVENTORA_VERSION);
        if ($screen && Eventora_Post_Types::EVENT === $screen->post_type && 'post' === $screen->base) {
            wp_enqueue_style('eventora-seats', EVENTORA_URL . 'assets/eventora-seats.css', [], EVENTORA_VERSION);
        }
        wp_enqueue_script('eventora-admin', EVENTORA_URL . 'assets/admin.js', [], EVENTORA_VERSION, true);
        wp_localize_script(
            'eventora-admin',
            'eventoraAdmin',
            [
                'confirmDelete' => __('Delete this field? Values already saved stay in the database.', 'eventora'),
                'confirmSend'   => __('Send this email to the selected attendees now?', 'eventora'),
                'confirmBulk'   => __('Delete the selected attendees permanently?', 'eventora'),
            ]
        );
    }

    /**
     * Setup notice and "create pages" action.
     *
     * @return void
     */
    public static function setup_actions()
    {
        if (!isset($_GET['eventora_setup']) || !current_user_can('manage_options')) {
            return;
        }
        check_admin_referer('eventora_setup');
        $what = sanitize_key(wp_unslash($_GET['eventora_setup']));
        if ('create' === $what) {
            Eventora_Install::create_pages();
        }
        delete_option('eventora_show_setup');
        wp_safe_redirect(admin_url('edit.php?post_type=' . Eventora_Post_Types::EVENT . '&page=eventora-settings&eventora_pages=' . ('create' === $what ? '1' : '0')));
        exit;
    }

    /**
     * Admin notices.
     *
     * @return void
     */
    public static function notices()
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        if (get_option('eventora_show_setup')) {
            $create  = wp_nonce_url(admin_url('admin.php?eventora_setup=create'), 'eventora_setup');
            $dismiss = wp_nonce_url(admin_url('admin.php?eventora_setup=skip'), 'eventora_setup');
            ?>
            <div class="notice notice-info eventora-setup">
                <p><strong><?php esc_html_e('Welcome to Eventora!', 'eventora'); ?></strong> <?php esc_html_e('Create the Events, Submit an event and Event dashboard pages in one click, or add the blocks to your own pages.', 'eventora'); ?></p>
                <p>
                    <a class="button button-primary" href="<?php echo esc_url($create); ?>"><?php esc_html_e('Create the pages', 'eventora'); ?></a>
                    <a class="button" href="<?php echo esc_url($dismiss); ?>"><?php esc_html_e('I will do it myself', 'eventora'); ?></a>
                </p>
            </div>
            <?php
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
        if (isset($_GET['eventora_pages']) && '1' === $_GET['eventora_pages']) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('The pages were created and selected below.', 'eventora') . '</p></div>';
        }
        if (get_transient('eventora_no_date_' . get_current_user_id())) {
            delete_transient('eventora_no_date_' . get_current_user_id());
            echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__('This event has no start date yet, so it will not appear in event lists or the calendar.', 'eventora') . '</p></div>';
        }
        $screen = get_current_screen();
        if ($screen && 'edit-' . Eventora_Post_Types::EVENT === $screen->id) {
            $pending = (int) wp_count_posts(Eventora_Post_Types::EVENT)->pending;
            if ($pending) {
                printf(
                    '<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
                    esc_html(
                        sprintf(
                            /* translators: %d: number of events */
                            _n('%d event is waiting for approval.', '%d events are waiting for approval.', $pending, 'eventora'),
                            $pending
                        )
                    ),
                    esc_url(admin_url('edit.php?post_status=pending&post_type=' . Eventora_Post_Types::EVENT)),
                    esc_html__('Review them', 'eventora')
                );
            }
        }
    }

    /**
     * Meta boxes.
     *
     * @return void
     */
    public static function meta_boxes()
    {
        add_meta_box('eventora-event', __('Event details', 'eventora'), [__CLASS__, 'event_box'], Eventora_Post_Types::EVENT, 'normal', 'high');
        add_meta_box('eventora-organizer', __('Organizer details', 'eventora'), [__CLASS__, 'simple_box'], Eventora_Post_Types::ORGANIZER, 'normal', 'high', ['object' => 'organizer']);
        add_meta_box('eventora-venue', __('Venue details', 'eventora'), [__CLASS__, 'simple_box'], Eventora_Post_Types::VENUE, 'normal', 'high', ['object' => 'venue']);
    }

    /**
     * Admin fields of an object.
     *
     * @param string $object Object.
     * @return array
     */
    private static function admin_fields($object)
    {
        return array_filter(
            Eventora_Fields::get($object, false),
            static function ($f) {
                return !empty($f['admin']) && !in_array($f['store'] ?? '', ['title', 'content', 'thumbnail', 'taxonomy'], true);
            }
        );
    }

    /**
     * Event details box.
     *
     * @param WP_Post $post Post.
     * @return void
     */
    public static function event_box($post)
    {
        $fields   = self::admin_fields('event');
        $parent   = (int) get_post_meta($post->ID, '_eventora_recur_parent', true);
        if ($parent) {
            unset($fields['event_repeat'], $fields['event_repeat_interval'], $fields['event_repeat_days'], $fields['event_repeat_until']);
            echo '<div class="notice notice-info inline"><p>';
            printf(
                /* translators: %s: link to the first event */
                esc_html__('This is one date of a repeating event. Changes saved here apply to this date only, and later changes to the series no longer update it. To change every date, edit %s.', 'eventora'),
                '<a href="' . esc_url((string) get_edit_post_link($parent)) . '">' . esc_html(get_the_title($parent)) . '</a>'
            );
            echo '</p></div>';
        } else {
            $count = count(Eventora_Recurring::children($post->ID));
            if ($count) {
                echo '<div class="notice notice-info inline"><p>';
                /* translators: %d: number of dates */
                echo esc_html(sprintf(_n('This event repeats: %d more date was created. Saving updates all dates that were not edited on their own.', 'This event repeats: %d more dates were created. Saving updates all dates that were not edited on their own.', $count, 'eventora'), $count));
                echo '</p></div>';
            }
        }
        $values   = Eventora_Fields::values('event', $post->ID, $fields);
        $sections = Eventora_Fields::event_sections();
        $grouped  = [];
        foreach ($fields as $key => $field) {
            $grouped[isset($sections[$field['section']]) ? $field['section'] : 'extra'][$key] = $field;
        }
        wp_nonce_field('eventora_save', 'eventora_admin_nonce');
        echo '<div class="eventora-admin-box">';
        foreach ($sections as $id => $label) {
            if (empty($grouped[$id])) {
                continue;
            }
            echo '<fieldset class="eventora-admin-section eventora-admin-section--' . esc_attr($id) . '"><legend>' . esc_html($label) . '</legend><div class="eventora-admin-grid">';
            foreach ($grouped[$id] as $key => $field) {
                $field['required'] = false;
                Eventora_Fields::render($field, $values[$key] ?? '', 'admin');
            }
            echo '</div></fieldset>';
        }
        echo '</div>';
    }

    /**
     * Organizer / venue details box.
     *
     * @param WP_Post $post Post.
     * @param array   $box  Box args.
     * @return void
     */
    public static function simple_box($post, $box)
    {
        $object = $box['args']['object'];
        $fields = self::admin_fields($object);
        $values = Eventora_Fields::values($object, $post->ID, $fields);
        wp_nonce_field('eventora_save', 'eventora_admin_nonce');
        echo '<div class="eventora-admin-box"><div class="eventora-admin-grid">';
        foreach ($fields as $key => $field) {
            $field['required'] = false;
            Eventora_Fields::render($field, $values[$key] ?? '', 'admin');
        }
        echo '</div>';
        if ('publish' === $post->post_status) {
            $key = 'venue' === $object ? 'venue' : 'organizer';
            /* translators: %s: shortcode */
            echo '<p class="description">' . sprintf(esc_html__('Show this %1$s with its events anywhere: %2$s', 'eventora'), esc_html('venue' === $object ? __('venue', 'eventora') : __('organizer', 'eventora')), '<code>[eventora_' . esc_html($key) . ' id="' . (int) $post->ID . '"]</code>') . '</p>';
        }
        echo '</div>';
    }

    /**
     * Save meta box values.
     *
     * @param int     $post_id Post.
     * @param WP_Post $post    Post.
     * @return void
     */
    public static function save($post_id, $post)
    {
        if (!isset($_POST['eventora_admin_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['eventora_admin_nonce'])), 'eventora_save')) {
            return;
        }
        if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || wp_is_post_revision($post_id) || !current_user_can('edit_post', $post_id)) {
            return;
        }
        $map = [
            Eventora_Post_Types::EVENT     => 'event',
            Eventora_Post_Types::ORGANIZER => 'organizer',
            Eventora_Post_Types::VENUE     => 'venue',
        ];
        if (!isset($map[$post->post_type])) {
            return;
        }
        $object = $map[$post->post_type];
        $fields = self::admin_fields($object);
        foreach ($fields as &$field) {
            $field['required'] = false;
        }
        unset($field);
        $current = Eventora_Fields::values($object, $post_id, $fields);
        list($values) = Eventora_Fields::collect($fields, wp_unslash($_POST), [], $current);

        remove_action('save_post', [__CLASS__, 'save'], 10);
        Eventora_Fields::save($post_id, $fields, $values);
        add_action('save_post', [__CLASS__, 'save'], 10, 2);

        if ('event' === $object && '' === (string) get_post_meta($post_id, '_eventora_start', true) && 'auto-draft' !== $post->post_status) {
            set_transient('eventora_no_date_' . get_current_user_id(), 1, 60);
        }
        if ('venue' === $object) {
            self::refresh_venue_events($post_id);
        }
    }

    /**
     * Venue changed: update the search text of its events.
     *
     * @param int $venue_id Venue.
     * @return void
     */
    private static function refresh_venue_events($venue_id)
    {
        $ids = get_posts(
            [
                'post_type'      => Eventora_Post_Types::EVENT,
                'post_status'    => 'any',
                'posts_per_page' => 500,
                'fields'         => 'ids',
                'no_found_rows'  => true,
                'meta_key'       => '_eventora_venue_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- on venue save only.
                'meta_value'     => $venue_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- on venue save only.
            ]
        );
        foreach ($ids as $id) {
            Eventora_Event::refresh_search_location($id);
        }
    }

    /**
     * Event list columns.
     *
     * @param array $columns Columns.
     * @return array
     */
    public static function columns($columns)
    {
        $out = [];
        foreach ($columns as $key => $label) {
            if ('date' === $key) {
                continue;
            }
            $out[$key] = $label;
            if ('title' === $key) {
                $out['eventora_when']  = __('Event date', 'eventora');
                $out['eventora_where'] = __('Location', 'eventora');
                $out['eventora_state'] = __('Event status', 'eventora');
            }
        }
        $out['date'] = __('Published', 'eventora');
        return $out;
    }

    /**
     * Column content.
     *
     * @param string $column  Column.
     * @param int    $post_id Post.
     * @return void
     */
    public static function column($column, $post_id)
    {
        $event = eventora_event($post_id);
        if (!$event) {
            return;
        }
        switch ($column) {
            case 'eventora_when':
                $text = $event->date_text(true);
                echo $text ? esc_html($text) : '<span class="eventora-missing">' . esc_html__('No date', 'eventora') . '</span>';
                break;
            case 'eventora_where':
                echo esc_html($event->place_text());
                break;
            case 'eventora_state':
                if ($event->status_label()) {
                    echo '<span class="eventora-pill eventora-pill--' . esc_attr($event->status()) . '">' . esc_html($event->status_label()) . '</span> ';
                }
                if ($event->is_live()) {
                    echo '<span class="eventora-pill eventora-pill--live">' . esc_html__('Now', 'eventora') . '</span>';
                } elseif ($event->has_ended()) {
                    echo '<span class="eventora-pill eventora-pill--past">' . esc_html__('Ended', 'eventora') . '</span>';
                } elseif ($event->start()) {
                    echo '<span class="eventora-pill eventora-pill--upcoming">' . esc_html__('Upcoming', 'eventora') . '</span>';
                }
                break;
        }
    }

    /**
     * Sortable columns.
     *
     * @param array $columns Columns.
     * @return array
     */
    public static function sortable($columns)
    {
        $columns['eventora_when'] = 'eventora_start';
        return $columns;
    }

    /**
     * Admin list sorting and "upcoming / past" filter.
     *
     * @param WP_Query $q Query.
     * @return void
     */
    public static function admin_query($q)
    {
        if (!is_admin() || !$q->is_main_query() || Eventora_Post_Types::EVENT !== $q->get('post_type')) {
            return;
        }
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- list filters.
        if ('eventora_start' === $q->get('orderby')) {
            $q->set('meta_key', '_eventora_start_ts'); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- sorting.
            $q->set('orderby', 'meta_value_num');
        }
        $when = isset($_GET['eventora_when']) ? sanitize_key(wp_unslash($_GET['eventora_when'])) : '';
        // phpcs:enable
        if ('upcoming' === $when || 'past' === $when) {
            $q->set(
                'meta_query',
                [
                    [
                        'key'     => '_eventora_end_ts',
                        'value'   => time(),
                        'compare' => 'upcoming' === $when ? '>=' : '<',
                        'type'    => 'NUMERIC',
                    ],
                ]
            );
            if (!$q->get('orderby')) {
                $q->set('meta_key', '_eventora_start_ts'); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- sorting.
                $q->set('orderby', 'meta_value_num');
                $q->set('order', 'upcoming' === $when ? 'ASC' : 'DESC');
            }
        }
    }

    /**
     * Upcoming / past drop-down above the list.
     *
     * @param string $post_type Post type.
     * @return void
     */
    public static function filters($post_type)
    {
        if (Eventora_Post_Types::EVENT !== $post_type) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- list filter.
        $when = isset($_GET['eventora_when']) ? sanitize_key(wp_unslash($_GET['eventora_when'])) : '';
        echo '<label class="screen-reader-text" for="eventora-when">' . esc_html__('Filter by date', 'eventora') . '</label>';
        echo '<select name="eventora_when" id="eventora-when">';
        echo '<option value="">' . esc_html__('Upcoming and past', 'eventora') . '</option>';
        echo '<option value="upcoming"' . selected($when, 'upcoming', false) . '>' . esc_html__('Upcoming and ongoing', 'eventora') . '</option>';
        echo '<option value="past"' . selected($when, 'past', false) . '>' . esc_html__('Ended', 'eventora') . '</option>';
        echo '</select>';
    }

    /**
     * "Duplicate" row action.
     *
     * @param array   $actions Actions.
     * @param WP_Post $post    Post.
     * @return array
     */
    public static function row_actions($actions, $post)
    {
        if (Eventora_Post_Types::EVENT === $post->post_type && current_user_can('edit_posts')) {
            $url = wp_nonce_url(admin_url('admin.php?action=eventora_duplicate&post=' . $post->ID), 'eventora_duplicate_' . $post->ID);
            $actions['eventora_duplicate'] = '<a href="' . esc_url($url) . '">' . esc_html__('Duplicate', 'eventora') . '</a>';
        }
        return $actions;
    }

    /**
     * Handle the duplicate action.
     *
     * @return void
     */
    public static function duplicate_action()
    {
        $id = isset($_GET['post']) ? absint($_GET['post']) : 0;
        check_admin_referer('eventora_duplicate_' . $id);
        if (!$id || !current_user_can('edit_posts') || !current_user_can('read_post', $id)) {
            wp_die(esc_html__('You cannot duplicate this event.', 'eventora'));
        }
        $copy = self::duplicate($id, 'draft');
        if (!$copy) {
            wp_die(esc_html__('The event could not be duplicated.', 'eventora'));
        }
        wp_safe_redirect(admin_url('post.php?action=edit&post=' . $copy));
        exit;
    }

    /**
     * Copy an event with its meta and terms.
     *
     * @param int    $id     Event.
     * @param string $status Status of the copy.
     * @return int New post ID or 0.
     */
    public static function duplicate($id, $status)
    {
        $post = get_post($id);
        if (!$post || Eventora_Post_Types::EVENT !== $post->post_type) {
            return 0;
        }
        $copy = wp_insert_post(
            wp_slash(
                [
                    'post_type'    => $post->post_type,
                    'post_title'   => $post->post_title,
                    'post_content' => $post->post_content,
                    'post_excerpt' => $post->post_excerpt,
                    'post_status'  => $status,
                    'post_author'  => get_current_user_id(),
                ]
            ),
            true
        );
        if (is_wp_error($copy) || !$copy) {
            return 0;
        }
        foreach (get_post_meta($id) as $key => $values) {
            if (0 !== strpos($key, '_eventora_') && '_thumbnail_id' !== $key) {
                continue;
            }
            if (in_array($key, ['_eventora_event_status', '_eventora_recur_parent', '_eventora_recur_date', '_eventora_recur_detached'], true)) {
                continue;
            }
            foreach ($values as $value) {
                add_post_meta($copy, $key, maybe_unserialize($value));
            }
        }
        foreach ([Eventora_Post_Types::CATEGORY, Eventora_Post_Types::TYPE] as $tax) {
            $terms = wp_get_object_terms($id, $tax, ['fields' => 'ids']);
            if (!is_wp_error($terms)) {
                wp_set_object_terms($copy, $terms, $tax);
            }
        }
        return (int) $copy;
    }

    /**
     * Mark the Eventora pages in the Pages list.
     *
     * @param array   $states States.
     * @param WP_Post $post   Post.
     * @return array
     */
    public static function post_states($states, $post)
    {
        $labels = [
            'page_listings'  => __('Events page', 'eventora'),
            'page_submit'    => __('Submit event page', 'eventora'),
            'page_dashboard' => __('Event dashboard', 'eventora'),
            'page_tickets'   => __('My tickets', 'eventora'),
        ];
        foreach ($labels as $key => $label) {
            if ((int) eventora_setting($key) === (int) $post->ID) {
                $states['eventora_' . $key] = $label;
            }
        }
        return $states;
    }

    /**
     * Shortcode reference screen.
     *
     * @return void
     */
    public static function shortcodes_page()
    {
        ?>
        <div class="wrap eventora-shortcodes">
            <h1><?php esc_html_e('Eventora shortcodes', 'eventora'); ?></h1>
            <p><?php esc_html_e('Every shortcode also exists as a block (search for “Eventora” in the block inserter). With Elementor, use the widgets in the “Eventora” group of the Elementor panel; in other page builders, put a shortcode in their Shortcode widget.', 'eventora'); ?></p>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Shortcode', 'eventora'); ?></th>
                        <th><?php esc_html_e('What it shows', 'eventora'); ?></th>
                        <th><?php esc_html_e('Options', 'eventora'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach (Eventora_Shortcodes::reference() as $tag => $info) : ?>
                        <tr>
                            <td><code>[<?php echo esc_html($tag); ?>]</code></td>
                            <td><?php echo esc_html($info[0]); ?></td>
                            <td><?php echo $info[1] ? '<code class="eventora-opts">' . esc_html($info[1]) . '</code>' : '—'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <h2><?php esc_html_e('Theme templates', 'eventora'); ?></h2>
            <p><?php esc_html_e('To change how something looks, copy a file from wp-content/plugins/eventora/templates/ to wp-content/themes/your-theme/eventora/ and edit the copy.', 'eventora'); ?></p>
            <h2><?php esc_html_e('Calendar feed', 'eventora'); ?></h2>
            <p><code><?php echo esc_html(add_query_arg('eventora_ics', 'feed', home_url('/'))); ?></code></p>
        </div>
        <?php
    }
}
