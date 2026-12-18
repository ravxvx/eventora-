<?php
/**
 * Front-end dashboard: overview, tickets, and a user's events, organizers and venues.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Dashboard
{
    /** @var string */
    private static $message = '';

    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_action('template_redirect', [__CLASS__, 'actions'], 6);
    }

    /**
     * Run dashboard actions (cancel, duplicate, delete).
     *
     * @return void
     */
    public static function actions()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- nonce checked below.
        if (empty($_GET['eventora_action']) || empty($_GET['eventora_id']) || !is_user_logged_in()) {
            return;
        }
        $action = sanitize_key(wp_unslash($_GET['eventora_action']));
        $id     = absint($_GET['eventora_id']);
        $nonce  = isset($_GET['_eventora_nonce']) ? sanitize_text_field(wp_unslash($_GET['_eventora_nonce'])) : '';
        // phpcs:enable
        if (!wp_verify_nonce($nonce, 'eventora_dash_' . $action . '_' . $id)) {
            self::$message = __('That link has expired. Please try again.', 'eventora');
            return;
        }
        $post = get_post($id);
        if (!$post || !self::owns($post)) {
            self::$message = __('You cannot change this item.', 'eventora');
            return;
        }

        $done = '';
        switch ($action) {
            case 'delete':
                wp_trash_post($id);
                $done = 'deleted';
                break;
            case 'cancel':
                if (Eventora_Post_Types::EVENT === $post->post_type) {
                    update_post_meta($id, '_eventora_event_status', 'cancelled');
                    $done = 'cancelled';
                }
                break;
            case 'restore':
                if (Eventora_Post_Types::EVENT === $post->post_type) {
                    update_post_meta($id, '_eventora_event_status', 'scheduled');
                    $done = 'restored';
                }
                break;
            case 'duplicate':
                if (Eventora_Post_Types::EVENT === $post->post_type && true === Eventora_Forms::can_submit()) {
                    $copy = Eventora_Admin::duplicate($id, Eventora_Post_Types::PREVIEW);
                    if ($copy) {
                        // Open the copy in the form so the user can change the date.
                        wp_safe_redirect(add_query_arg('eventora_edit', $copy, remove_query_arg(['eventora_action', 'eventora_id', '_eventora_nonce', 'eventora_tab'])));
                        exit;
                    }
                }
                break;
        }
        if ($done) {
            wp_safe_redirect(add_query_arg('eventora_msg', $done, remove_query_arg(['eventora_action', 'eventora_id', '_eventora_nonce'])));
            exit;
        }
    }

    /**
     * Does the current user own this post?
     *
     * @param WP_Post $post Post.
     * @return bool
     */
    private static function owns($post)
    {
        if (!in_array($post->post_type, [Eventora_Post_Types::EVENT, Eventora_Post_Types::ORGANIZER, Eventora_Post_Types::VENUE], true)) {
            return false;
        }
        return (int) $post->post_author === get_current_user_id() || current_user_can('delete_post', $post->ID);
    }

    /**
     * Action link.
     *
     * @param string $action Action.
     * @param int    $id     Post.
     * @return string
     */
    public static function action_url($action, $id)
    {
        return add_query_arg(
            [
                'eventora_action' => $action,
                'eventora_id'     => $id,
                '_eventora_nonce' => wp_create_nonce('eventora_dash_' . $action . '_' . $id),
            ],
            remove_query_arg(['eventora_msg', 'eventora_done', 'eventora_what'])
        );
    }

    /**
     * IDs of all events owned by the current user (every status, every date).
     *
     * @return int[]
     */
    public static function owned_event_ids()
    {
        static $ids = null;
        if (null !== $ids) {
            return $ids;
        }
        $ids = array_map(
            'absint',
            get_posts(
                [
                    'post_type'      => Eventora_Post_Types::EVENT,
                    'post_status'    => ['publish', 'pending', 'draft', 'future', 'private', Eventora_Post_Types::PREVIEW],
                    'author'         => get_current_user_id(),
                    'posts_per_page' => 2000,
                    'fields'         => 'ids',
                    'no_found_rows'  => true,
                ]
            )
        );
        return $ids;
    }

    /**
     * Ticket sales for the user's events.
     *
     * @return array sold, confirmed, pending, checked_in, revenue (currency => amount), recent (rows).
     */
    public static function organizer_stats()
    {
        global $wpdb;
        $out = [
            'sold'       => 0,
            'confirmed'  => 0,
            'pending'    => 0,
            'checked_in' => 0,
            'revenue'    => [],
            'recent'     => [],
        ];
        $ids = self::owned_event_ids();
        if (!$ids) {
            return $out;
        }
        $table = Eventora_Attendees::table();
        $in    = implode(',', array_map('absint', $ids));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- custom table; $in holds integers only.
        $rows = (array) $wpdb->get_results("SELECT status, currency, COUNT(*) AS n, SUM(price) AS total, SUM(checked_in IS NOT NULL) AS checked FROM {$table} WHERE event_id IN ({$in}) GROUP BY status, currency");
        foreach ($rows as $row) {
            if ('cancelled' === $row->status) {
                continue;
            }
            $n           = (int) $row->n;
            $out['sold'] += $n;
            if ('confirmed' === $row->status) {
                $out['confirmed']  += $n;
                $out['checked_in'] += (int) $row->checked;
                $cur                = $row->currency ? $row->currency : (string) eventora_setting('currency', 'EUR');
                if ((float) $row->total > 0) {
                    $out['revenue'][$cur] = ($out['revenue'][$cur] ?? 0) + (float) $row->total;
                }
            } else {
                $out['pending'] += $n;
            }
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- custom table; $in holds integers only.
        $out['recent'] = (array) $wpdb->get_results("SELECT booking, event_id, MAX(name) AS name, MAX(status) AS status, MAX(currency) AS currency, COUNT(*) AS n, SUM(price) AS total, MAX(created) AS created FROM {$table} WHERE event_id IN ({$in}) GROUP BY booking, event_id ORDER BY created DESC LIMIT 5");
        return $out;
    }

    /**
     * The user's own upcoming events (each date of a series counts).
     *
     * @param int $limit Rows.
     * @return WP_Post[]
     */
    public static function organizer_upcoming($limit = 4)
    {
        return get_posts(
            [
                'post_type'      => Eventora_Post_Types::EVENT,
                'post_status'    => ['publish', 'future', 'pending'],
                'author'         => get_current_user_id(),
                'posts_per_page' => $limit,
                'no_found_rows'  => true,
                'meta_key'       => '_eventora_start_ts', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small per-user list.
                'orderby'        => 'meta_value_num',
                'order'          => 'ASC',
                'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- small per-user list.
                    [
                        'key'     => '_eventora_end_ts',
                        'value'   => time(),
                        'compare' => '>=',
                        'type'    => 'NUMERIC',
                    ],
                ],
            ]
        );
    }

    /**
     * Whether the organizer parts of the dashboard are shown.
     *
     * @return bool
     */
    public static function is_organizer()
    {
        return true === Eventora_Forms::can_submit() || (bool) self::owned_event_ids();
    }

    /**
     * Capacity: the capacity field, or the sum of limited ticket types.
     *
     * @param Eventora_Event $event Event.
     * @return int|null
     */
    public static function capacity($event)
    {
        $cap = $event->meta('capacity');
        if ('' !== $cap && null !== $cap) {
            return (int) $cap;
        }
        $sum = 0;
        foreach ($event->tickets() as $ticket) {
            if (!isset($ticket['qty']) || '' === (string) $ticket['qty']) {
                return null;
            }
            $sum += (int) $ticket['qty'];
        }
        return $sum > 0 ? $sum : null;
    }

    /**
     * Render the dashboard.
     *
     * @return string
     */
    public static function render()
    {
        if (!is_user_logged_in()) {
            return Eventora_Forms::login_prompt(__('Please log in to manage your events.', 'eventora'));
        }
        $organizer = self::is_organizer();
        $allowed   = $organizer ? ['overview', 'tickets', 'events', 'organizers', 'venues', 'profile'] : ['overview', 'tickets', 'profile'];
        $earnings  = $organizer && Eventora_Payouts::show_tab(get_current_user_id());
        if ($earnings) {
            $allowed[] = 'earnings';
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- view switches only.
        $tab  = isset($_GET['eventora_tab']) ? sanitize_key(wp_unslash($_GET['eventora_tab'])) : 'overview';
        $tab  = in_array($tab, $allowed, true) ? $tab : 'overview';
        $attendees = isset($_GET['eventora_attendees']) ? absint($_GET['eventora_attendees']) : 0;
        $form = isset($_GET['eventora_new']) || isset($_GET['eventora_edit']) || isset($_GET['eventora_done']);
        $msg  = isset($_GET['eventora_msg']) ? sanitize_key(wp_unslash($_GET['eventora_msg'])) : '';
        // phpcs:enable
        if ($attendees || ($form && 'overview' === $tab)) {
            $tab = 'overview' === $tab ? 'events' : $tab;
        }

        $messages = [
            'deleted'    => __('Deleted.', 'eventora'),
            'cancelled'  => __('The event is now marked as cancelled.', 'eventora'),
            'restored'   => __('The event is scheduled again.', 'eventora'),
        ];
        $notice = self::$message ? self::$message : ($messages[$msg] ?? '');

        $bookings = Eventora_Registration::my_bookings();
        $inner    = '';
        if ('overview' === $tab) {
            $inner = eventora_template_html(
                'dashboard-overview',
                [
                    'bookings'  => $bookings,
                    'organizer' => $organizer,
                    'stats'     => $organizer ? self::organizer_stats() : null,
                    'upcoming'  => $organizer ? self::organizer_upcoming(4) : [],
                ]
            );
        } elseif ('profile' === $tab) {
            $inner = Eventora_Profile::html();
        } elseif ('earnings' === $tab) {
            $inner = Eventora_Payouts::tab_html();
        } elseif ('tickets' === $tab) {
            $inner = eventora_template_html(
                'my-tickets',
                [
                    'bookings' => $bookings['all'],
                    'upcoming' => $bookings['upcoming'],
                    'past'     => $bookings['past'],
                ]
            );
        } elseif ($attendees && Eventora_Checkin::can_manage($attendees)) {
            $result = Eventora_Attendees::query(
                [
                    'event_id' => $attendees,
                    'limit'    => 1000,
                    'order'    => 'name',
                ]
            );
            $inner  = '<p class="eventora-back"><a href="' . esc_url(remove_query_arg(['eventora_attendees'])) . '">&larr; ' . esc_html__('Back to the list', 'eventora') . '</a></p>';
            $inner .= eventora_template_html(
                'dashboard-attendees',
                [
                    'event_id' => $attendees,
                    'rows'     => $result['rows'],
                ]
            );
        } elseif ($form) {
            $inner  = 'events' === $tab ? Eventora_Forms::event_form() : Eventora_Forms::simple_form('organizers' === $tab ? 'organizer' : 'venue');
            $inner  = '<p class="eventora-back"><a href="' . esc_url(remove_query_arg(['eventora_new', 'eventora_edit', 'eventora_done', 'eventora_what'])) . '">&larr; ' . esc_html__('Back to the list', 'eventora') . '</a></p>' . $inner;
        } else {
            $type  = [
                'events'     => Eventora_Post_Types::EVENT,
                'organizers' => Eventora_Post_Types::ORGANIZER,
                'venues'     => Eventora_Post_Types::VENUE,
            ][$tab];
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- pagination.
            $paged = isset($_GET['eventora_p']) ? max(1, absint($_GET['eventora_p'])) : 1;
            $query = new WP_Query(
                [
                    'post_type'      => $type,
                    'post_status'    => ['publish', 'pending', 'draft', 'future', Eventora_Post_Types::PREVIEW],
                    'author'         => get_current_user_id(),
                    'posts_per_page' => 20,
                    'meta_query'     => 'events' === $tab ? [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- hide the extra dates of repeating events.
                        [
                            'key'     => '_eventora_recur_parent',
                            'compare' => 'NOT EXISTS',
                        ],
                    ] : [],
                    'paged'          => $paged,
                    'orderby'        => 'date',
                    'order'          => 'DESC',
                ]
            );
            $inner = eventora_template_html(
                'dashboard-' . ('events' === $tab ? 'events' : 'people'),
                [
                    'query' => $query,
                    'tab'   => $tab,
                    'paged' => $paged,
                ]
            );
        }

        $tabs = [
            'overview' => [__('Overview', 'eventora'), 'home', 0],
            'tickets'  => [__('My tickets', 'eventora'), 'ticket', array_sum(array_map('count', wp_list_pluck($bookings['upcoming'], 'live')))],
        ];
        if ($organizer) {
            $tabs['events']     = [__('My events', 'eventora'), 'calendar', 0];
            $tabs['organizers'] = [__('My organizers', 'eventora'), 'user', 0];
            $tabs['venues']     = [__('My venues', 'eventora'), 'pin', 0];
        }
        if ($earnings) {
            $tabs['earnings'] = [__('Earnings', 'eventora'), 'money', 0];
        }
        $tabs['profile'] = [__('My profile', 'eventora'), 'user', 0];

        return eventora_template_html(
            'dashboard',
            [
                'tab'       => $tab,
                'tabs'      => $tabs,
                'notice'    => $notice,
                'inner'     => $inner,
                'organizer' => $organizer,
            ]
        );
    }

    /**
     * One booking as a compact card (used on the overview and My tickets).
     *
     * @param array $booking Booking from Eventora_Registration::my_bookings().
     * @param bool  $qr      Show a QR code of the first ticket.
     * @return string
     */
    public static function booking_card_html($booking, $qr = true)
    {
        return eventora_template_html(
            'dashboard-booking',
            [
                'booking' => $booking,
                'qr'      => $qr,
            ]
        );
    }

    /**
     * Status label for the dashboard.
     *
     * @param WP_Post $post Post.
     * @return string
     */
    public static function status_label($post)
    {
        switch ($post->post_status) {
            case 'publish':
                return __('Published', 'eventora');
            case 'pending':
                return __('Waiting for approval', 'eventora');
            case Eventora_Post_Types::PREVIEW:
                return __('Not submitted yet', 'eventora');
            case 'future':
                return __('Scheduled', 'eventora');
            default:
                return __('Draft', 'eventora');
        }
    }
}
