<?php
/**
 * Early bird prices and discount codes.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Pricing
{
    /** Discount code post type. */
    const COUPON = 'eventora_coupon';

    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_action('init', [__CLASS__, 'register']);
        add_action('wp_ajax_eventora_coupon', [__CLASS__, 'ajax_check']);
        add_action('wp_ajax_nopriv_eventora_coupon', [__CLASS__, 'ajax_check']);
        if (is_admin()) {
            add_action('add_meta_boxes_' . self::COUPON, [__CLASS__, 'meta_box']);
            add_action('save_post_' . self::COUPON, [__CLASS__, 'save'], 10, 2);
            add_filter('manage_' . self::COUPON . '_posts_columns', [__CLASS__, 'columns']);
            add_action('manage_' . self::COUPON . '_posts_custom_column', [__CLASS__, 'column'], 10, 2);
            add_filter('enter_title_here', [__CLASS__, 'title_placeholder'], 10, 2);
        }
    }

    /**
     * Register the discount code type (admin only, not public).
     *
     * @return void
     */
    public static function register()
    {
        register_post_type(
            self::COUPON,
            [
                'labels'          => [
                    'name'               => __('Discount codes', 'eventora'),
                    'singular_name'      => __('Discount code', 'eventora'),
                    'add_new'            => __('Add discount code', 'eventora'),
                    'add_new_item'       => __('Add discount code', 'eventora'),
                    'edit_item'          => __('Edit discount code', 'eventora'),
                    'search_items'       => __('Search discount codes', 'eventora'),
                    'not_found'          => __('No discount codes yet.', 'eventora'),
                    'not_found_in_trash' => __('No discount codes in the trash.', 'eventora'),
                    'menu_name'          => __('Discount codes', 'eventora'),
                ],
                'public'          => false,
                'show_ui'         => true,
                'show_in_menu'    => 'edit.php?post_type=' . Eventora_Post_Types::EVENT,
                'supports'        => ['title'],
                'capability_type' => 'post',
                'map_meta_cap'    => true,
                // Editors and administrators only.
                'capabilities'    => [
                    'edit_posts'    => 'edit_others_posts',
                    'create_posts'  => 'edit_others_posts',
                    'publish_posts' => 'edit_others_posts',
                ],
                'rewrite'         => false,
                'query_var'       => false,
            ]
        );
    }

    /* ------------------------------------------------------------------
     * Early bird
     * ------------------------------------------------------------------ */

    /**
     * Price of a ticket right now.
     *
     * @param Eventora_Event $event  Event.
     * @param array          $ticket Ticket.
     * @param int|null       $now    Timestamp (tests).
     * @return array price, list, early (bool), until (timestamp or 0).
     */
    public static function ticket_price($event, $ticket, $now = null)
    {
        $now   = null === $now ? time() : (int) $now;
        $list  = (float) ($ticket['price'] ?? 0);
        $out   = [
            'price' => $list,
            'list'  => $list,
            'early' => false,
            'until' => 0,
        ];
        $early = $ticket['early_price'] ?? '';
        $date  = (string) ($ticket['early_until'] ?? '');
        if ('' === (string) $early || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || (float) $early >= $list) {
            return $out;
        }
        try {
            $until = (new DateTimeImmutable($date . ' 23:59:59', $event->timezone()))->getTimestamp();
        } catch (Exception $e) {
            return $out;
        }
        if ($now <= $until) {
            $out['price'] = max(0, (float) $early);
            $out['early'] = true;
            $out['until'] = $until;
        }
        return $out;
    }

    /* ------------------------------------------------------------------
     * Discount codes
     * ------------------------------------------------------------------ */

    /**
     * Are there any active codes (show the code field)?
     *
     * @return bool
     */
    public static function has_codes()
    {
        $counts = wp_count_posts(self::COUPON);
        return $counts && !empty($counts->publish);
    }

    /**
     * Normalise a code as typed.
     *
     * @param string $code Code.
     * @return string
     */
    public static function clean_code($code)
    {
        return strtoupper(substr(preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $code), 0, 40));
    }

    /**
     * Code settings.
     *
     * @param int $id Post ID.
     * @return array
     */
    public static function coupon_data($id)
    {
        $events = get_post_meta($id, '_eventora_coupon_events', true);
        return [
            'id'      => (int) $id,
            'code'    => self::clean_code(get_the_title($id)),
            'type'    => 'fixed' === get_post_meta($id, '_eventora_coupon_type', true) ? 'fixed' : 'percent',
            'amount'  => (float) get_post_meta($id, '_eventora_coupon_amount', true),
            'events'  => is_array($events) ? array_map('intval', $events) : [],
            'max'     => (int) get_post_meta($id, '_eventora_coupon_max', true),
            'expires' => (string) get_post_meta($id, '_eventora_coupon_expires', true),
            'tickets' => (int) get_post_meta($id, '_eventora_coupon_min', true),
        ];
    }

    /**
     * Bookings that used a code (cancelled ones give the use back).
     *
     * @param string $code Code.
     * @return int
     */
    public static function uses($code)
    {
        global $wpdb;
        $table = Eventora_Attendees::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table, live count.
        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT booking) FROM {$table} WHERE coupon = %s AND status <> 'cancelled'", $code));
    }

    /**
     * Find a code that can be used for an event.
     *
     * @param string $code     Code.
     * @param int    $event_id Event.
     * @param int    $tickets  Tickets in the booking.
     * @return array|WP_Error
     */
    public static function find($code, $event_id, $tickets = 1)
    {
        $code = self::clean_code($code);
        if ('' === $code) {
            return new WP_Error('code', __('Please enter a discount code.', 'eventora'));
        }
        $posts = get_posts(
            [
                'post_type'      => self::COUPON,
                'post_status'    => 'publish',
                'title'          => $code,
                'posts_per_page' => 5,
                'no_found_rows'  => true,
            ]
        );
        $found = null;
        foreach ($posts as $post) {
            if (self::clean_code($post->post_title) === $code) {
                $found = self::coupon_data($post->ID);
                break;
            }
        }
        $invalid = new WP_Error('code', __('This discount code is not valid.', 'eventora'));
        if (!$found || $found['amount'] <= 0) {
            return $invalid;
        }
        if ($found['events'] && !in_array((int) $event_id, $found['events'], true)) {
            $parent = (int) get_post_meta($event_id, '_eventora_recur_parent', true);
            if (!$parent || !in_array($parent, $found['events'], true)) {
                return $invalid;
            }
        }
        if ($found['expires'] && preg_match('/^\d{4}-\d{2}-\d{2}$/', $found['expires'])) {
            $end = (new DateTimeImmutable($found['expires'] . ' 23:59:59', wp_timezone()))->getTimestamp();
            if (time() > $end) {
                return new WP_Error('code', __('This discount code has expired.', 'eventora'));
            }
        }
        if ($found['max'] > 0 && self::uses($found['code']) >= $found['max']) {
            return new WP_Error('code', __('This discount code has been used up.', 'eventora'));
        }
        if ($found['tickets'] > 1 && $tickets < $found['tickets']) {
            /* translators: %d: number of tickets */
            return new WP_Error('code', sprintf(__('This discount code needs at least %d tickets in one booking.', 'eventora'), $found['tickets']));
        }
        return $found;
    }

    /**
     * Apply a code to booking lines. Each ticket gets its share, so the
     * price stored per ticket is what was paid.
     *
     * @param array $lines  [ticket, qty] with ticket price already set.
     * @param array $coupon Code data.
     * @return array lines, discount (total).
     */
    public static function apply($lines, $coupon)
    {
        $subtotal = 0.0;
        foreach ($lines as $line) {
            $subtotal += $line[1] * (float) $line[0]['price'];
        }
        if ($subtotal <= 0) {
            return [
                'lines'    => $lines,
                'discount' => 0.0,
            ];
        }
        $ratio = 'percent' === $coupon['type'] ? min(100, $coupon['amount']) / 100 : min(1, $coupon['amount'] / $subtotal);
        $total = 0.0;
        foreach ($lines as $i => $line) {
            $price = (float) $line[0]['price'];
            $off   = round($price * $ratio, 2);
            $lines[$i][0]['price']    = max(0, round($price - $off, 2));
            $lines[$i][0]['discount'] = round((float) ($line[0]['discount'] ?? 0) + $off, 2);
            $total += $off * $line[1];
        }
        return [
            'lines'    => $lines,
            'discount' => round($total, 2),
        ];
    }

    /**
     * Code check for the live total in the booking form.
     *
     * @return void
     */
    public static function ajax_check()
    {
        check_ajax_referer('eventora_coupon', 'nonce');
        $event_id = isset($_POST['event']) ? absint($_POST['event']) : 0;
        $tickets  = isset($_POST['tickets']) ? max(1, absint($_POST['tickets'])) : 1;
        $code     = isset($_POST['code']) ? sanitize_text_field(wp_unslash($_POST['code'])) : '';
        $found    = self::find($code, $event_id, $tickets);
        if (is_wp_error($found)) {
            wp_send_json_error(['message' => $found->get_error_message()]);
        }
        wp_send_json_success(
            [
                'type'    => $found['type'],
                'amount'  => $found['amount'],
                'message' => 'percent' === $found['type']
                    /* translators: %s: percentage */
                    ? sprintf(__('Code applied: %s%% off.', 'eventora'), number_format_i18n($found['amount'], 0.0 === fmod((float) $found['amount'], 1.0) ? 0 : 2))
                    /* translators: %s: amount */
                    : sprintf(__('Code applied: %s off.', 'eventora'), Eventora_Attendees::money($found['amount'])),
            ]
        );
    }

    /* ------------------------------------------------------------------
     * Admin
     * ------------------------------------------------------------------ */

    /**
     * Title field placeholder.
     *
     * @param string  $text Placeholder.
     * @param WP_Post $post Post.
     * @return string
     */
    public static function title_placeholder($text, $post)
    {
        return self::COUPON === $post->post_type ? __('Code, e.g. EARLY10', 'eventora') : $text;
    }

    /**
     * Settings box.
     *
     * @return void
     */
    public static function meta_box()
    {
        add_meta_box('eventora-coupon', __('Discount', 'eventora'), [__CLASS__, 'box'], self::COUPON, 'normal', 'high');
    }

    /**
     * Box markup.
     *
     * @param WP_Post $post Post.
     * @return void
     */
    public static function box($post)
    {
        $d = self::coupon_data($post->ID);
        wp_nonce_field('eventora_coupon_' . $post->ID, 'eventora_coupon_nonce');
        $events = get_posts(
            [
                'post_type'      => Eventora_Post_Types::EVENT,
                'post_status'    => ['publish', 'future', 'draft'],
                'posts_per_page' => 300,
                'orderby'        => 'meta_value_num',
                'meta_key'       => '_eventora_start_ts', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin screen.
                'order'          => 'DESC',
                'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin screen; one entry per repeating series.
                    'relation' => 'OR',
                    [
                        'key'     => '_eventora_recur_parent',
                        'compare' => 'NOT EXISTS',
                    ],
                    [
                        'key'   => '_eventora_recur_parent',
                        'value' => '0',
                    ],
                ],
            ]
        );
        ?>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="eventora-coupon-amount"><?php esc_html_e('Discount', 'eventora'); ?></label></th>
                <td>
                    <input type="number" min="0" step="0.01" id="eventora-coupon-amount" name="eventora_coupon_amount" value="<?php echo esc_attr($d['amount'] ? (string) $d['amount'] : ''); ?>" class="small-text" required>
                    <select name="eventora_coupon_type">
                        <option value="percent" <?php selected($d['type'], 'percent'); ?>><?php esc_html_e('% off', 'eventora'); ?></option>
                        <option value="fixed" <?php selected($d['type'], 'fixed'); ?>>
                            <?php
                            /* translators: %s: currency code */
                            echo esc_html(sprintf(__('%s off the booking', 'eventora'), (string) eventora_setting('currency', 'EUR')));
                            ?>
                        </option>
                    </select>
                    <p class="description"><?php esc_html_e('Users type the code (the title above) in the ticket form. Codes are not case sensitive.', 'eventora'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="eventora-coupon-events"><?php esc_html_e('Events', 'eventora'); ?></label></th>
                <td>
                    <select multiple id="eventora-coupon-events" name="eventora_coupon_events[]" size="8" style="min-width:320px">
                        <?php foreach ($events as $e) : ?>
                            <?php $ts = (int) get_post_meta($e->ID, '_eventora_start_ts', true); ?>
                            <option value="<?php echo esc_attr($e->ID); ?>" <?php selected(in_array((int) $e->ID, $d['events'], true)); ?>><?php echo esc_html(get_the_title($e) . ($ts ? ' – ' . wp_date(get_option('date_format'), $ts) : '')); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description"><?php esc_html_e('Leave nothing selected to allow the code for all events. A repeating event covers all its dates. Hold Ctrl (Cmd on a Mac) to pick several.', 'eventora'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="eventora-coupon-max"><?php esc_html_e('Limits', 'eventora'); ?></label></th>
                <td>
                    <p><label><?php esc_html_e('Can be used', 'eventora'); ?> <input type="number" min="0" step="1" id="eventora-coupon-max" name="eventora_coupon_max" value="<?php echo esc_attr($d['max'] ? (string) $d['max'] : ''); ?>" class="small-text" placeholder="∞"> <?php esc_html_e('times (bookings)', 'eventora'); ?></label></p>
                    <p><label><?php esc_html_e('Valid until', 'eventora'); ?> <input type="date" name="eventora_coupon_expires" value="<?php echo esc_attr($d['expires']); ?>"></label></p>
                    <p><label><?php esc_html_e('Only for bookings of at least', 'eventora'); ?> <input type="number" min="0" step="1" name="eventora_coupon_min" value="<?php echo esc_attr($d['tickets'] > 1 ? (string) $d['tickets'] : ''); ?>" class="small-text" placeholder="1"> <?php esc_html_e('tickets (group discount)', 'eventora'); ?></label></p>
                    <?php if ($d['code']) : ?>
                        <p class="description">
                            <?php
                            /* translators: %d: number of bookings */
                            echo esc_html(sprintf(_n('Used in %d booking so far.', 'Used in %d bookings so far.', self::uses($d['code']), 'eventora'), self::uses($d['code'])));
                            ?>
                        </p>
                    <?php endif; ?>
                </td>
            </tr>
        </table>
        <?php
    }

    /**
     * Save the box.
     *
     * @param int     $post_id Post ID.
     * @param WP_Post $post    Post.
     * @return void
     */
    public static function save($post_id, $post)
    {
        if (!isset($_POST['eventora_coupon_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['eventora_coupon_nonce'])), 'eventora_coupon_' . $post_id)) {
            return;
        }
        if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || !current_user_can('edit_post', $post_id)) {
            return;
        }
        $type   = isset($_POST['eventora_coupon_type']) && 'fixed' === $_POST['eventora_coupon_type'] ? 'fixed' : 'percent';
        $amount = isset($_POST['eventora_coupon_amount']) ? max(0, round((float) str_replace(',', '.', sanitize_text_field(wp_unslash($_POST['eventora_coupon_amount']))), 2)) : 0;
        if ('percent' === $type) {
            $amount = min(100, $amount);
        }
        $events  = isset($_POST['eventora_coupon_events']) ? array_values(array_filter(array_map('absint', (array) wp_unslash($_POST['eventora_coupon_events'])))) : [];
        $expires = isset($_POST['eventora_coupon_expires']) ? sanitize_text_field(wp_unslash($_POST['eventora_coupon_expires'])) : '';
        update_post_meta($post_id, '_eventora_coupon_type', $type);
        update_post_meta($post_id, '_eventora_coupon_amount', (string) $amount);
        update_post_meta($post_id, '_eventora_coupon_events', $events);
        update_post_meta($post_id, '_eventora_coupon_max', isset($_POST['eventora_coupon_max']) ? absint($_POST['eventora_coupon_max']) : 0);
        update_post_meta($post_id, '_eventora_coupon_min', isset($_POST['eventora_coupon_min']) ? absint($_POST['eventora_coupon_min']) : 0);
        update_post_meta($post_id, '_eventora_coupon_expires', preg_match('/^\d{4}-\d{2}-\d{2}$/', $expires) ? $expires : '');

        // Store the code in capitals, as users see it.
        $clean = self::clean_code($post->post_title);
        if ('' !== $clean && $clean !== $post->post_title) {
            remove_action('save_post_' . self::COUPON, [__CLASS__, 'save'], 10);
            wp_update_post(
                [
                    'ID'         => $post_id,
                    'post_title' => $clean,
                ]
            );
            add_action('save_post_' . self::COUPON, [__CLASS__, 'save'], 10, 2);
        }
    }

    /**
     * List columns.
     *
     * @param array $cols Columns.
     * @return array
     */
    public static function columns($cols)
    {
        return [
            'cb'                => $cols['cb'] ?? '',
            'title'             => __('Code', 'eventora'),
            'eventora_discount' => __('Discount', 'eventora'),
            'eventora_events'   => __('Events', 'eventora'),
            'eventora_uses'     => __('Used', 'eventora'),
            'eventora_expires'  => __('Valid until', 'eventora'),
        ];
    }

    /**
     * Column values.
     *
     * @param string $col     Column.
     * @param int    $post_id Post.
     * @return void
     */
    public static function column($col, $post_id)
    {
        $d = self::coupon_data($post_id);
        if ('eventora_discount' === $col) {
            echo esc_html('percent' === $d['type'] ? number_format_i18n($d['amount'], 0 === fmod($d['amount'], 1.0) ? 0 : 2) . '%' : Eventora_Attendees::money($d['amount']));
        } elseif ('eventora_events' === $col) {
            echo $d['events'] ? esc_html(implode(', ', array_map('get_the_title', array_slice($d['events'], 0, 3))) . (count($d['events']) > 3 ? ' …' : '')) : esc_html__('All events', 'eventora');
        } elseif ('eventora_uses' === $col) {
            $n = self::uses($d['code']);
            echo esc_html($d['max'] ? $n . ' / ' . $d['max'] : (string) $n);
        } elseif ('eventora_expires' === $col) {
            echo $d['expires'] ? esc_html(wp_date(get_option('date_format'), strtotime($d['expires'] . ' 12:00'))) : '—';
        }
    }
}
