<?php
/**
 * Events → Attendees screen, CSV export, manual bookings and messages
 * to attendees.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Admin_Attendees
{
    const SLUG = 'eventora-attendees';

    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_action('admin_menu', [__CLASS__, 'menu'], 20);
        add_action('admin_post_eventora_attendees', [__CLASS__, 'handle']);
        add_action('admin_post_eventora_export', [__CLASS__, 'export']);
        add_filter('manage_' . Eventora_Post_Types::EVENT . '_posts_columns', [__CLASS__, 'column_head'], 20);
        add_action('manage_' . Eventora_Post_Types::EVENT . '_posts_custom_column', [__CLASS__, 'column'], 10, 2);
    }

    /**
     * Menu entry.
     *
     * @return void
     */
    public static function menu()
    {
        add_submenu_page(
            'edit.php?post_type=' . Eventora_Post_Types::EVENT,
            __('Attendees', 'eventora'),
            __('Attendees', 'eventora'),
            'edit_posts',
            self::SLUG,
            [__CLASS__, 'render']
        );
    }

    /**
     * Screen URL.
     *
     * @param array $args Query args.
     * @return string
     */
    public static function url($args = [])
    {
        return add_query_arg(
            array_merge(
                [
                    'post_type' => Eventora_Post_Types::EVENT,
                    'page'      => self::SLUG,
                ],
                $args
            ),
            admin_url('edit.php')
        );
    }

    /**
     * Events with registration the user may manage.
     *
     * @return WP_Post[]
     */
    private static function events()
    {
        $args = [
            'post_type'      => Eventora_Post_Types::EVENT,
            'post_status'    => ['publish', 'private', 'draft', 'pending', 'future'],
            'posts_per_page' => 300,
            'no_found_rows'  => true,
            'meta_key'       => '_eventora_start_ts', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin list.
            'orderby'        => 'meta_value_num',
            'order'          => 'DESC',
            'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin list.
                [
                    'key'   => '_eventora_registration',
                    'value' => '1',
                ],
            ],
        ];
        if (!current_user_can('edit_others_posts')) {
            $args['author'] = get_current_user_id();
        }
        return get_posts($args);
    }

    /**
     * Current filters from the request.
     *
     * @return array
     */
    private static function filters()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- list filters.
        $f = [
            'event_id' => isset($_GET['event_id']) ? absint($_GET['event_id']) : 0,
            'status'   => isset($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : '',
            'checked'  => isset($_GET['checked']) ? sanitize_key(wp_unslash($_GET['checked'])) : '',
            'search'   => isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '',
            'paged'    => isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1,
        ];
        // phpcs:enable
        if (!array_key_exists($f['status'], Eventora_Attendees::statuses())) {
            $f['status'] = '';
        }
        if (!in_array($f['checked'], ['in', 'out', 'none'], true)) {
            $f['checked'] = '';
        }
        if ($f['event_id'] && !Eventora_Checkin::can_manage($f['event_id'])) {
            $f['event_id'] = 0;
        }
        return $f;
    }

    /**
     * Query args for the filters (limits non-editors to their events).
     *
     * @param array $f Filters.
     * @return array
     */
    private static function query_args($f)
    {
        $args = [
            'event_id' => $f['event_id'],
            'status'   => $f['status'],
            'checked'  => $f['checked'],
            'search'   => $f['search'],
        ];
        if (!$f['event_id'] && !current_user_can('edit_others_posts')) {
            $ids            = wp_list_pluck(self::events(), 'ID');
            $args['events'] = $ids ? $ids : [0];
        }
        return $args;
    }

    /**
     * Render the screen.
     *
     * @return void
     */
    public static function render()
    {
        if (!current_user_can('edit_posts')) {
            return;
        }
        $f        = self::filters();
        $per_page = 50;
        $result   = Eventora_Attendees::query(
            self::query_args($f) + [
                'limit'  => $per_page,
                'offset' => ($f['paged'] - 1) * $per_page,
            ]
        );
        $events   = self::events();
        $statuses = Eventora_Attendees::statuses();
        $payments = Eventora_Attendees::payments();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- notice only.
        $msg      = isset($_GET['eventora_msg']) ? sanitize_text_field(wp_unslash($_GET['eventora_msg'])) : '';
        ?>
        <div class="wrap eventora-attendees">
            <h1 class="wp-heading-inline"><?php esc_html_e('Attendees', 'eventora'); ?></h1>
            <a class="page-title-action" href="<?php echo esc_url(Eventora_Checkin::url($f['event_id'])); ?>" target="_blank"><?php esc_html_e('Open check-in app', 'eventora'); ?></a>
            <hr class="wp-header-end">
            <?php if ($msg) : ?>
                <div class="notice notice-success is-dismissible"><p><?php echo esc_html($msg); ?></p></div>
            <?php endif; ?>

            <form method="get" class="eventora-attendee-filters">
                <input type="hidden" name="post_type" value="<?php echo esc_attr(Eventora_Post_Types::EVENT); ?>">
                <input type="hidden" name="page" value="<?php echo esc_attr(self::SLUG); ?>">
                <label class="screen-reader-text" for="eventora-filter-event"><?php esc_html_e('Event', 'eventora'); ?></label>
                <select name="event_id" id="eventora-filter-event">
                    <option value="0"><?php esc_html_e('All events', 'eventora'); ?></option>
                    <?php foreach ($events as $post) : ?>
                        <?php $ev = eventora_event($post); ?>
                        <option value="<?php echo esc_attr($post->ID); ?>" <?php selected($f['event_id'], $post->ID); ?>><?php echo esc_html(get_the_title($post) . ($ev ? ' · ' . $ev->date_text(true) : '')); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="status" aria-label="<?php esc_attr_e('Status', 'eventora'); ?>">
                    <option value=""><?php esc_html_e('Any status', 'eventora'); ?></option>
                    <?php foreach ($statuses as $key => $label) : ?>
                        <option value="<?php echo esc_attr($key); ?>" <?php selected($f['status'], $key); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="checked" aria-label="<?php esc_attr_e('Check-in', 'eventora'); ?>">
                    <option value=""><?php esc_html_e('Any check-in state', 'eventora'); ?></option>
                    <option value="none" <?php selected($f['checked'], 'none'); ?>><?php esc_html_e('Not arrived', 'eventora'); ?></option>
                    <option value="in" <?php selected($f['checked'], 'in'); ?>><?php esc_html_e('Checked in', 'eventora'); ?></option>
                    <option value="out" <?php selected($f['checked'], 'out'); ?>><?php esc_html_e('Checked out', 'eventora'); ?></option>
                </select>
                <label class="screen-reader-text" for="eventora-attendee-search"><?php esc_html_e('Search', 'eventora'); ?></label>
                <input type="search" id="eventora-attendee-search" name="s" value="<?php echo esc_attr($f['search']); ?>" placeholder="<?php esc_attr_e('Name, email, phone or code', 'eventora'); ?>">
                <?php submit_button(__('Filter', 'eventora'), '', '', false); ?>
                <a class="button" href="<?php echo esc_url(wp_nonce_url(add_query_arg(array_filter(['action' => 'eventora_export', 'event_id' => $f['event_id'], 'status' => $f['status'], 'checked' => $f['checked'], 's' => $f['search']]), admin_url('admin-post.php')), 'eventora_export')); ?>"><?php esc_html_e('Export CSV', 'eventora'); ?></a>
            </form>

            <?php
            if ($f['event_id']) {
                self::event_summary($f['event_id']);
            }
            ?>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="eventora_attendees">
                <input type="hidden" name="back" value="<?php echo esc_attr(self::url(array_filter(['event_id' => $f['event_id'], 'status' => $f['status'], 'checked' => $f['checked'], 's' => $f['search'], 'paged' => $f['paged'] > 1 ? $f['paged'] : 0]))); ?>">
                <?php wp_nonce_field('eventora_attendees'); ?>
                <div class="tablenav top">
                    <div class="alignleft actions bulkactions">
                        <label class="screen-reader-text" for="eventora-bulk"><?php esc_html_e('Bulk action', 'eventora'); ?></label>
                        <select name="do" id="eventora-bulk">
                            <option value=""><?php esc_html_e('Bulk actions', 'eventora'); ?></option>
                            <option value="confirm"><?php esc_html_e('Mark as paid / confirm', 'eventora'); ?></option>
                            <option value="cancel"><?php esc_html_e('Cancel', 'eventora'); ?></option>
                            <option value="checkin"><?php esc_html_e('Check in', 'eventora'); ?></option>
                            <option value="checkout"><?php esc_html_e('Check out', 'eventora'); ?></option>
                            <option value="reset"><?php esc_html_e('Undo check-in', 'eventora'); ?></option>
                            <option value="resend"><?php esc_html_e('Send tickets again', 'eventora'); ?></option>
                            <option value="delete"><?php esc_html_e('Delete permanently', 'eventora'); ?></option>
                        </select>
                        <?php submit_button(__('Apply', 'eventora'), 'action', '', false); ?>
                    </div>
                    <div class="tablenav-pages">
                        <span class="displaying-num">
                            <?php
                            /* translators: %s: number */
                            printf(esc_html(_n('%s attendee', '%s attendees', $result['total'], 'eventora')), esc_html(number_format_i18n($result['total'])));
                            ?>
                        </span>
                        <?php
                        echo wp_kses_post(
                            (string) paginate_links(
                                [
                                    'base'    => add_query_arg('paged', '%#%'),
                                    'format'  => '',
                                    'current' => $f['paged'],
                                    'total'   => max(1, (int) ceil($result['total'] / $per_page)),
                                ]
                            )
                        );
                        ?>
                    </div>
                </div>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <td class="manage-column column-cb check-column"><input type="checkbox" aria-label="<?php esc_attr_e('Select all', 'eventora'); ?>" class="eventora-check-all"></td>
                            <th scope="col"><?php esc_html_e('Name', 'eventora'); ?></th>
                            <th scope="col"><?php esc_html_e('Event', 'eventora'); ?></th>
                            <th scope="col"><?php esc_html_e('Ticket', 'eventora'); ?></th>
                            <th scope="col"><?php esc_html_e('Status', 'eventora'); ?></th>
                            <th scope="col"><?php esc_html_e('Check-in', 'eventora'); ?></th>
                            <th scope="col"><?php esc_html_e('Booked', 'eventora'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$result['rows']) : ?>
                            <tr><td colspan="7"><?php esc_html_e('No attendees found.', 'eventora'); ?></td></tr>
                        <?php endif; ?>
                        <?php foreach ($result['rows'] as $row) : ?>
                            <?php $presence = Eventora_Attendees::presence($row); ?>
                            <tr>
                                <th scope="row" class="check-column"><input type="checkbox" name="ids[]" value="<?php echo esc_attr($row->id); ?>" aria-label="<?php echo esc_attr($row->name); ?>"></th>
                                <td>
                                    <strong><?php echo esc_html($row->name); ?></strong><br>
                                    <a href="mailto:<?php echo esc_attr($row->email); ?>"><?php echo esc_html($row->email); ?></a>
                                    <?php if ($row->phone) : ?>
                                        <br><?php echo esc_html($row->phone); ?>
                                    <?php endif; ?>
                                    <div class="row-actions">
                                        <?php
                                        $actions = [];
                                        if ('confirmed' !== $row->status) {
                                            $actions[] = '<a href="' . esc_url(self::action_url('confirm', $row->id)) . '">' . esc_html('pending' === $row->status ? __('Mark as paid', 'eventora') : __('Confirm', 'eventora')) . '</a>';
                                        }
                                        if ('confirmed' === $row->status && 'in' !== $presence) {
                                            $actions[] = '<a href="' . esc_url(self::action_url('checkin', $row->id)) . '">' . esc_html__('Check in', 'eventora') . '</a>';
                                        }
                                        if ('in' === $presence) {
                                            $actions[] = '<a href="' . esc_url(self::action_url('checkout', $row->id)) . '">' . esc_html__('Check out', 'eventora') . '</a>';
                                        }
                                        if ('none' !== $presence) {
                                            $actions[] = '<a href="' . esc_url(self::action_url('reset', $row->id)) . '">' . esc_html__('Undo check-in', 'eventora') . '</a>';
                                        }
                                        if ('confirmed' === $row->status) {
                                            $actions[] = '<a href="' . esc_url(self::action_url('resend', $row->id)) . '">' . esc_html__('Send tickets again', 'eventora') . '</a>';
                                        }
                                        $actions[] = '<a href="' . esc_url(Eventora_Attendees::booking_url($row->booking, (int) $row->event_id)) . '#eventora-booking" target="_blank">' . esc_html__('View tickets', 'eventora') . '</a>';
                                        if ('cancelled' !== $row->status) {
                                            $actions[] = '<span class="trash"><a href="' . esc_url(self::action_url('cancel', $row->id)) . '">' . esc_html__('Cancel', 'eventora') . '</a></span>';
                                        }
                                        echo wp_kses_post(implode(' | ', $actions));
                                        ?>
                                    </div>
                                </td>
                                <td><a href="<?php echo esc_url(self::url(['event_id' => $row->event_id])); ?>"><?php echo esc_html(get_the_title((int) $row->event_id)); ?></a></td>
                                <td>
                                    <?php echo esc_html($row->ticket_name); ?>
                                    <?php if (!empty($row->seat)) : ?>
                                        <span class="eventora-badge"><?php echo esc_html(sprintf(/* translators: %s: seat label */ __('Seat %s', 'eventora'), $row->seat)); ?></span>
                                    <?php endif; ?>
                                    <br>
                                    <code><?php echo esc_html(Eventora_Attendees::pretty_code($row->code)); ?></code><br>
                                    <span class="description"><?php echo esc_html((float) $row->price > 0 ? Eventora_Attendees::money($row->price, $row->currency) : __('Free', 'eventora')); ?></span>
                                    <?php if (!empty($row->coupon)) : ?>
                                        <br><span class="description"><?php echo esc_html(sprintf(/* translators: %s: discount code */ __('Code: %s', 'eventora'), $row->coupon)); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="eventora-status eventora-status--<?php echo esc_attr($row->status); ?>"><?php echo esc_html($statuses[$row->status] ?? $row->status); ?></span><br>
                                    <span class="description"><?php echo esc_html($payments[$row->payment] ?? $row->payment); ?></span>
                                    <?php if ((int) $row->order_id && current_user_can('edit_shop_orders')) : ?>
                                        <?php $order_url = function_exists('wc_get_order') && wc_get_order((int) $row->order_id) ? wc_get_order((int) $row->order_id)->get_edit_order_url() : ''; ?>
                                        <?php if ($order_url) : ?>
                                            <br><a href="<?php echo esc_url($order_url); ?>">
                                                <?php
                                                /* translators: %d: order number */
                                                printf(esc_html__('Order #%d', 'eventora'), (int) $row->order_id);
                                                ?>
                                            </a>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                    if ('in' === $presence) {
                                        /* translators: %s: time */
                                        printf(esc_html__('In since %s', 'eventora'), esc_html(Eventora_Attendees::local_time($row->checked_in)));
                                    } elseif ('out' === $presence) {
                                        /* translators: 1: time in, 2: time out */
                                        printf(esc_html__('In %1$s, out %2$s', 'eventora'), esc_html(Eventora_Attendees::local_time($row->checked_in)), esc_html(Eventora_Attendees::local_time($row->checked_out)));
                                    } else {
                                        echo '—';
                                    }
                                    ?>
                                </td>
                                <td><?php echo esc_html(Eventora_Attendees::local_time($row->created, get_option('date_format') . ' ' . get_option('time_format'))); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </form>

            <?php if ($f['event_id']) : ?>
                <div class="eventora-attendee-tools">
                    <?php self::add_form($f['event_id']); ?>
                    <?php self::message_form($f['event_id']); ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Numbers for one event.
     *
     * @param int $event_id Event.
     * @return void
     */
    private static function event_summary($event_id)
    {
        $post  = get_post($event_id);
        $event = $post ? eventora_event($post) : null;
        if (!$event) {
            return;
        }
        wp_cache_delete('counts_' . $event_id, 'eventora');
        $c       = Eventora_Attendees::counts($event_id);
        $revenue = 0.0;
        $paid    = Eventora_Attendees::query(
            [
                'event_id' => $event_id,
                'status'   => 'confirmed',
                'limit'    => 5000,
            ]
        );
        foreach ($paid['rows'] as $row) {
            $revenue += (float) $row->price;
        }
        ?>
        <div class="eventora-summary">
            <h2><a href="<?php echo esc_url(get_edit_post_link($event_id) ? get_edit_post_link($event_id) : get_permalink($event_id)); ?>"><?php echo esc_html(get_the_title($post)); ?></a> <span class="description"><?php echo esc_html($event->date_text()); ?></span></h2>
            <ul>
                <li><strong><?php echo esc_html($c['confirmed']); ?></strong> <?php esc_html_e('confirmed', 'eventora'); ?></li>
                <li><strong><?php echo esc_html($c['pending']); ?></strong> <?php esc_html_e('awaiting payment', 'eventora'); ?></li>
                <li><strong><?php $eventora_left = $event->places_left(); echo esc_html(null !== $eventora_left ? (string) $eventora_left : '∞'); ?></strong> <?php esc_html_e('places left', 'eventora'); ?></li>
                <li><strong><?php echo esc_html($c['checked_in']); ?></strong> <?php esc_html_e('inside now', 'eventora'); ?></li>
                <li><strong><?php echo esc_html($c['checked_out']); ?></strong> <?php esc_html_e('checked out', 'eventora'); ?></li>
                <li><strong><?php echo esc_html(Eventora_Attendees::money($revenue)); ?></strong> <?php esc_html_e('confirmed revenue', 'eventora'); ?></li>
            </ul>
            <?php foreach ($event->tickets() as $ticket) : ?>
                <?php $left = $event->ticket_left($ticket); ?>
                <span class="eventora-pill"><?php echo esc_html($ticket['name'] . ': ' . ($c['by_ticket'][$ticket['id']] ?? 0) . ('' !== (string) $ticket['qty'] ? ' / ' . (int) $ticket['qty'] : '')); ?></span>
            <?php endforeach; ?>
        </div>
        <?php
    }

    /**
     * Add an attendee by hand.
     *
     * @param int $event_id Event.
     * @return void
     */
    private static function add_form($event_id)
    {
        $post  = get_post($event_id);
        $event = $post ? eventora_event($post) : null;
        if (!$event || !$event->tickets()) {
            return;
        }
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="eventora-tool-box">
            <h2><?php esc_html_e('Add an attendee', 'eventora'); ?></h2>
            <input type="hidden" name="action" value="eventora_attendees">
            <input type="hidden" name="do" value="add">
            <input type="hidden" name="event_id" value="<?php echo esc_attr($event_id); ?>">
            <input type="hidden" name="back" value="<?php echo esc_attr(self::url(['event_id' => $event_id])); ?>">
            <?php wp_nonce_field('eventora_attendees'); ?>
            <p><label><?php esc_html_e('Name', 'eventora'); ?><br><input type="text" name="name" class="regular-text" required></label></p>
            <p><label><?php esc_html_e('Email', 'eventora'); ?><br><input type="email" name="email" class="regular-text" required></label></p>
            <p><label><?php esc_html_e('Ticket', 'eventora'); ?><br>
                <select name="ticket">
                    <?php foreach ($event->tickets() as $ticket) : ?>
                        <option value="<?php echo esc_attr($ticket['id']); ?>"><?php echo esc_html($ticket['name']); ?></option>
                    <?php endforeach; ?>
                </select></label>
                <label><?php esc_html_e('Quantity', 'eventora'); ?> <input type="number" name="qty" value="1" min="1" max="50" class="small-text"></label>
            </p>
            <p><label><input type="checkbox" name="send" value="1" checked> <?php esc_html_e('Email the tickets', 'eventora'); ?></label></p>
            <?php submit_button(__('Add attendee', 'eventora'), 'secondary', '', false); ?>
            <p class="description"><?php esc_html_e('Added as confirmed (for example guests, staff or tickets paid in cash). Place limits are not checked.', 'eventora'); ?></p>
        </form>
        <?php
    }

    /**
     * Email the attendees of an event.
     *
     * @param int $event_id Event.
     * @return void
     */
    private static function message_form($event_id)
    {
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="eventora-tool-box">
            <h2><?php esc_html_e('Email the attendees', 'eventora'); ?></h2>
            <input type="hidden" name="action" value="eventora_attendees">
            <input type="hidden" name="do" value="message">
            <input type="hidden" name="event_id" value="<?php echo esc_attr($event_id); ?>">
            <input type="hidden" name="back" value="<?php echo esc_attr(self::url(['event_id' => $event_id])); ?>">
            <?php wp_nonce_field('eventora_attendees'); ?>
            <p><label><?php esc_html_e('Send to', 'eventora'); ?><br>
                <select name="who">
                    <option value="confirmed"><?php esc_html_e('Confirmed attendees', 'eventora'); ?></option>
                    <option value="all"><?php esc_html_e('Everyone booked (also awaiting payment)', 'eventora'); ?></option>
                    <option value="checked_in"><?php esc_html_e('Only people who checked in', 'eventora'); ?></option>
                    <option value="not_arrived"><?php esc_html_e('Confirmed, not checked in', 'eventora'); ?></option>
                </select></label></p>
            <p><label><?php esc_html_e('Subject', 'eventora'); ?><br><input type="text" name="subject" class="large-text" required></label></p>
            <p><label><?php esc_html_e('Message', 'eventora'); ?><br><textarea name="message" rows="6" class="large-text" required></textarea></label></p>
            <p class="description"><?php echo esc_html__('You can use:', 'eventora') . ' {name} {event} {date} {place} {event_url} {tickets_url}'; ?></p>
            <?php submit_button(__('Send', 'eventora'), 'secondary eventora-confirm-send', '', false); ?>
        </form>
        <?php
    }

    /**
     * Row action link.
     *
     * @param string $do Action.
     * @param int    $id Attendee.
     * @return string
     */
    private static function action_url($do, $id)
    {
        return wp_nonce_url(
            add_query_arg(
                [
                    'action' => 'eventora_attendees',
                    'do'     => $do,
                    'ids[]'  => (int) $id,
                    'back'   => rawurlencode(remove_query_arg('eventora_msg')),
                ],
                admin_url('admin-post.php')
            ),
            'eventora_attendees'
        );
    }

    /**
     * Run an action.
     *
     * @return void
     */
    public static function handle()
    {
        check_admin_referer('eventora_attendees');
        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('Sorry, you are not allowed to do that.', 'eventora'));
        }
        // phpcs:disable WordPress.Security.NonceVerification -- verified above.
        $req  = wp_unslash($_REQUEST);
        $do   = isset($req['do']) ? sanitize_key($req['do']) : '';
        $back = isset($req['back']) ? esc_url_raw(rawurldecode((string) $req['back'])) : self::url();
        // phpcs:enable
        if (0 !== strpos($back, admin_url())) {
            $back = self::url();
        }
        $msg = '';

        if ('add' === $do || 'message' === $do) {
            $event_id = absint($req['event_id'] ?? 0);
            if (!Eventora_Checkin::can_manage($event_id)) {
                wp_die(esc_html__('Sorry, you are not allowed to do that.', 'eventora'));
            }
            if ('add' === $do) {
                $msg = self::add($event_id, $req);
            } else {
                $n   = Eventora_Notifications::broadcast(
                    $event_id,
                    sanitize_key($req['who'] ?? 'confirmed'),
                    sanitize_text_field((string) ($req['subject'] ?? '')),
                    sanitize_textarea_field((string) ($req['message'] ?? ''))
                );
                /* translators: %d: number of emails */
                $msg = sprintf(_n('%d email sent.', '%d emails sent.', $n, 'eventora'), $n);
            }
        } else {
            $ids = array_filter(array_map('absint', (array) ($req['ids'] ?? [])));
            $ok  = [];
            foreach ($ids as $id) {
                $row = Eventora_Attendees::get($id);
                if ($row && Eventora_Checkin::can_manage((int) $row->event_id)) {
                    $ok[] = $id;
                }
            }
            $n = 0;
            switch ($do) {
                case 'confirm':
                    $n = Eventora_Attendees::set_status($ok, 'confirmed');
                    break;
                case 'cancel':
                    $n = Eventora_Attendees::set_status($ok, 'cancelled');
                    break;
                case 'checkin':
                case 'checkout':
                case 'reset':
                    foreach ($ok as $id) {
                        $row = Eventora_Attendees::get($id);
                        if ('reset' === $do || 'confirmed' === $row->status) {
                            Eventora_Attendees::check($id, ['checkin' => 'in', 'checkout' => 'out', 'reset' => 'reset'][$do]);
                            $n++;
                        }
                    }
                    break;
                case 'resend':
                    $done = [];
                    foreach ($ok as $id) {
                        $row = Eventora_Attendees::get($id);
                        if ('confirmed' === $row->status && !isset($done[$row->booking])) {
                            Eventora_Notifications::booking_confirmed($row->booking);
                            $done[$row->booking] = true;
                            $n++;
                        }
                    }
                    break;
                case 'delete':
                    $n = Eventora_Attendees::delete($ok);
                    break;
            }
            /* translators: %d: number */
            $msg = sprintf(_n('%d attendee updated.', '%d attendees updated.', $n, 'eventora'), $n);
        }
        wp_safe_redirect(add_query_arg('eventora_msg', rawurlencode($msg), $back));
        exit;
    }

    /**
     * Add attendees by hand.
     *
     * @param int   $event_id Event.
     * @param array $req      Request.
     * @return string Message.
     */
    private static function add($event_id, $req)
    {
        $post   = get_post($event_id);
        $event  = $post ? eventora_event($post) : null;
        $ticket = $event ? $event->ticket(sanitize_key((string) ($req['ticket'] ?? ''))) : null;
        $name   = sanitize_text_field((string) ($req['name'] ?? ''));
        $email  = sanitize_email((string) ($req['email'] ?? ''));
        if (!$ticket || '' === $name || !is_email($email)) {
            return __('Please fill in the name, a valid email and the ticket.', 'eventora');
        }
        $qty    = max(1, min(50, absint($req['qty'] ?? 1)));
        $result = Eventora_Attendees::create_booking(
            $event_id,
            [
                'name'  => $name,
                'email' => $email,
            ],
            [[$ticket, $qty]],
            [
                'status'  => 'confirmed',
                'payment' => 'manual',
            ]
        );
        if (!empty($req['send'])) {
            Eventora_Notifications::booking_confirmed($result['booking']);
        }
        /* translators: %d: number */
        return sprintf(_n('%d attendee added.', '%d attendees added.', count($result['ids']), 'eventora'), count($result['ids']));
    }

    /**
     * CSV of the filtered attendees.
     *
     * @return void
     */
    public static function export()
    {
        check_admin_referer('eventora_export');
        $f = self::filters();
        // Event authors without admin access may export their own event.
        if (!current_user_can('edit_posts') && !$f['event_id']) {
            wp_die(esc_html__('Sorry, you are not allowed to do that.', 'eventora'));
        }
        $result = Eventora_Attendees::query(self::query_args($f) + ['limit' => 5000, 'order' => 'id ASC']);
        $statuses = Eventora_Attendees::statuses();
        $payments = Eventora_Attendees::payments();
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="eventora-attendees-' . gmdate('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- streaming the CSV.
        fputcsv($out, ['Event', 'Event date', 'Name', 'Email', 'Phone', 'Ticket', 'Price', 'Currency', 'Code', 'Status', 'Payment', 'Order', 'News opt-in', 'Checked in', 'Checked out', 'Booked (UTC)', 'Seat', 'List price', 'Discount', 'Discount code', 'Rating']);
        $cache = [];
        foreach ($result['rows'] as $row) {
            if (!isset($cache[$row->event_id])) {
                $post = get_post((int) $row->event_id);
                $ev   = $post ? eventora_event($post) : null;
                $cache[$row->event_id] = [$post ? wp_specialchars_decode(get_the_title($post), ENT_QUOTES) : '', $ev ? $ev->date_text(true) : ''];
            }
            fputcsv(
                $out,
                array_map(
                    [__CLASS__, 'csv_safe'],
                    [
                        $cache[$row->event_id][0],
                        $cache[$row->event_id][1],
                        $row->name,
                        $row->email,
                        $row->phone,
                        $row->ticket_name,
                        $row->price,
                        $row->currency,
                        Eventora_Attendees::pretty_code($row->code),
                        $statuses[$row->status] ?? $row->status,
                        $payments[$row->payment] ?? $row->payment,
                        $row->order_id ? $row->order_id : '',
                        $row->optin ? 'yes' : 'no',
                        Eventora_Attendees::local_time($row->checked_in, 'Y-m-d H:i'),
                        Eventora_Attendees::local_time($row->checked_out, 'Y-m-d H:i'),
                        $row->created,
                        isset($row->seat) ? $row->seat : '',
                        isset($row->list_price) ? $row->list_price : '',
                        isset($row->discount) ? $row->discount : '',
                        isset($row->coupon) ? $row->coupon : '',
                        !empty($row->rating) ? $row->rating : '',
                    ]
                )
            );
        }
        fclose($out); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streaming the CSV.
        exit;
    }

    /**
     * Stop spreadsheet formulas in exported cells.
     *
     * @param mixed $value Value.
     * @return string
     */
    public static function csv_safe($value)
    {
        $value = (string) $value;
        if ('' !== $value && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) && !is_numeric($value)) {
            $value = "'" . $value;
        }
        return $value;
    }

    /**
     * Attendees column in the events list.
     *
     * @param array $columns Columns.
     * @return array
     */
    public static function column_head($columns)
    {
        $out = [];
        foreach ($columns as $key => $label) {
            $out[$key] = $label;
            if ('title' === $key) {
                $out['eventora_attendees'] = __('Attendees', 'eventora');
            }
        }
        return $out;
    }

    /**
     * Column value.
     *
     * @param string $column  Column.
     * @param int    $post_id Event.
     * @return void
     */
    public static function column($column, $post_id)
    {
        if ('eventora_attendees' !== $column) {
            return;
        }
        if ('1' !== (string) get_post_meta($post_id, '_eventora_registration', true)) {
            echo '—';
            return;
        }
        $c   = Eventora_Attendees::counts($post_id);
        $cap = (string) get_post_meta($post_id, '_eventora_capacity', true);
        echo '<a href="' . esc_url(self::url(['event_id' => $post_id])) . '">' . esc_html($c['taken'] . ('' !== $cap ? ' / ' . $cap : '')) . '</a>';
    }
}
