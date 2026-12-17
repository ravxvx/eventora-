<?php
/**
 * Check-in app: a phone-friendly page for organizers and door staff.
 * Open it at /?eventora_checkin=app. A ticket QR code opens it with
 * that ticket loaded, so any phone camera can be used to scan.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Checkin
{
    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_action('template_redirect', [__CLASS__, 'app'], 2);
        add_action('wp_ajax_eventora_app_attendees', [__CLASS__, 'ajax_attendees']);
        add_action('wp_ajax_eventora_app_lookup', [__CLASS__, 'ajax_lookup']);
        add_action('wp_ajax_eventora_app_check', [__CLASS__, 'ajax_check']);
    }

    /**
     * App address.
     *
     * @param int $event_id Event to open.
     * @return string
     */
    public static function url($event_id = 0)
    {
        $args = ['eventora_checkin' => 'app'];
        if ($event_id) {
            $args['event'] = (int) $event_id;
        }
        return add_query_arg($args, home_url('/'));
    }

    /**
     * May the current user check people in for this event?
     *
     * @param int $event_id Event.
     * @return bool
     */
    public static function can_manage($event_id)
    {
        $post = get_post($event_id);
        if (!$post || Eventora_Post_Types::EVENT !== $post->post_type || !is_user_logged_in()) {
            return false;
        }
        $can = current_user_can('edit_post', $post->ID) || (int) $post->post_author === get_current_user_id();
        /**
         * Who may check in attendees of an event.
         *
         * @param bool    $can  Allowed.
         * @param WP_Post $post Event.
         */
        return (bool) apply_filters('eventora_can_check_in', $can, $post);
    }

    /**
     * Events the user can check people in for (recent and upcoming first).
     *
     * @return array [id, title, date, today]
     */
    public static function events()
    {
        $args = [
            'post_type'      => Eventora_Post_Types::EVENT,
            'post_status'    => ['publish', 'private'],
            'posts_per_page' => 100,
            'no_found_rows'  => true,
            'meta_key'       => '_eventora_start_ts', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- ordering.
            'orderby'        => 'meta_value_num',
            'order'          => 'ASC',
            'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- small admin-only list.
                [
                    'key'   => '_eventora_registration',
                    'value' => '1',
                ],
                [
                    'key'     => '_eventora_end_ts',
                    'value'   => time() - 2 * DAY_IN_SECONDS,
                    'compare' => '>=',
                    'type'    => 'NUMERIC',
                ],
            ],
        ];
        if (!current_user_can('edit_others_posts')) {
            $args['author'] = get_current_user_id();
        }
        $out   = [];
        $today = wp_date('Y-m-d');
        foreach (get_posts($args) as $post) {
            if (!self::can_manage($post->ID)) {
                continue;
            }
            $event = eventora_event($post);
            $out[] = [
                'id'    => (int) $post->ID,
                'title' => wp_specialchars_decode(get_the_title($post), ENT_QUOTES),
                'date'  => $event ? $event->date_text(true) : '',
                'today' => $event && wp_date('Y-m-d', (int) get_post_meta($post->ID, '_eventora_start_ts', true)) <= $today && !$event->has_ended(),
            ];
        }
        return $out;
    }

    /**
     * Render the app (a page of its own, no theme).
     *
     * @return void
     */
    public static function app()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- opening a page; actions use AJAX with a nonce.
        if (!isset($_GET['eventora_checkin'])) {
            return;
        }
        $code  = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', sanitize_text_field(wp_unslash($_GET['eventora_checkin']))));
        $event = isset($_GET['event']) ? absint($_GET['event']) : 0;
        // phpcs:enable
        if ('APP' === $code) {
            $code = '';
        }
        nocache_headers();
        if (!is_user_logged_in()) {
            $here = add_query_arg(
                array_filter(
                    [
                        'eventora_checkin' => $code ? $code : 'app',
                        'event'            => $event,
                    ]
                ),
                home_url('/')
            );
            wp_safe_redirect(wp_login_url($here));
            exit;
        }

        $events = self::events();
        wp_enqueue_style('eventora-app', EVENTORA_URL . 'assets/eventora-app.css', [], EVENTORA_VERSION);
        $eventora_app_css = Eventora_Appearance::app_css();
        if ('' !== $eventora_app_css) {
            wp_add_inline_style('eventora-app', $eventora_app_css);
        }
        wp_enqueue_script('eventora-app', EVENTORA_URL . 'assets/eventora-app.js', [], EVENTORA_VERSION, true);
        wp_localize_script(
            'eventora-app',
            'eventoraApp',
            [
                'ajax'   => admin_url('admin-ajax.php'),
                'nonce'  => wp_create_nonce('eventora_app'),
                'events' => $events,
                'event'  => $event,
                'code'   => $code,
                'i18n'   => [
                    'confirmed'    => __('Confirmed', 'eventora'),
                    'pending'      => __('Not paid yet', 'eventora'),
                    'cancelled'    => __('Cancelled', 'eventora'),
                    'none'         => __('Not arrived', 'eventora'),
                    'in'           => __('Checked in', 'eventora'),
                    'out'          => __('Checked out', 'eventora'),
                    'checkIn'      => __('Check in', 'eventora'),
                    'checkOut'     => __('Check out', 'eventora'),
                    'undo'         => __('Undo', 'eventora'),
                    'notFound'     => __('No ticket with this code.', 'eventora'),
                    'notAllowed'   => __('You cannot check in guests of this event.', 'eventora'),
                    'otherEvent'   => __('This ticket is for another event:', 'eventora'),
                    'already'      => __('Already checked in at', 'eventora'),
                    'notPaid'      => __('This ticket has not been paid.', 'eventora'),
                    'isCancelled'  => __('This ticket was cancelled.', 'eventora'),
                    'welcome'      => __('Welcome! Checked in.', 'eventora'),
                    'error'        => __('Something went wrong. Please try again.', 'eventora'),
                    'noCamera'     => __('This browser cannot scan here. Use your phone camera app to scan the QR code: it opens this page with the ticket.', 'eventora'),
                    'cameraDenied' => __('Camera not available. Check the browser permission.', 'eventora'),
                    'stopScan'     => __('Stop scanning', 'eventora'),
                    'scan'         => __('Scan QR code', 'eventora'),
                    'noResults'    => __('No attendees found.', 'eventora'),
                    'registered'   => __('Registered', 'eventora'),
                    'inside'       => __('Inside', 'eventora'),
                    'left'         => __('Left', 'eventora'),
                    'ticket'       => __('Ticket', 'eventora'),
                ],
            ]
        );
        $site = get_bloginfo('name');
        status_header(200);
        header('Content-Type: text/html; charset=' . get_option('blog_charset'));
        header('X-Robots-Tag: noindex, nofollow');
        ?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#1f2937">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<title><?php echo esc_html(__('Check-in', 'eventora') . ' · ' . $site); ?></title>
        <?php wp_print_styles(['eventora-app']); ?>
</head>
<body class="eventora-app-body">
<main class="eventora-app" id="eventora-app">
    <header class="eventora-app__bar">
        <h1><?php esc_html_e('Check-in', 'eventora'); ?></h1>
        <a href="<?php echo esc_url(home_url('/')); ?>" class="eventora-app__site"><?php echo esc_html($site); ?></a>
    </header>
        <?php if (!$events && '' === $code) : ?>
        <p class="eventora-app__empty"><?php esc_html_e('No events to check in. Events appear here when they take registrations on this site and you can edit them.', 'eventora'); ?></p>
        <?php else : ?>
        <label class="eventora-app__label" for="eventora-app-event"><?php esc_html_e('Event', 'eventora'); ?></label>
        <select id="eventora-app-event" class="eventora-app__select">
            <?php foreach ($events as $item) : ?>
                <option value="<?php echo esc_attr($item['id']); ?>"><?php echo esc_html($item['title'] . ' · ' . $item['date']); ?></option>
            <?php endforeach; ?>
        </select>
        <div class="eventora-app__stats" aria-live="polite">
            <div><strong data-stat="confirmed">0</strong><span><?php esc_html_e('Registered', 'eventora'); ?></span></div>
            <div><strong data-stat="checked_in">0</strong><span><?php esc_html_e('Inside', 'eventora'); ?></span></div>
            <div><strong data-stat="checked_out">0</strong><span><?php esc_html_e('Left', 'eventora'); ?></span></div>
        </div>
        <section class="eventora-app__scan">
            <button type="button" class="eventora-app__button eventora-app__button--primary" id="eventora-app-scan"><?php esc_html_e('Scan QR code', 'eventora'); ?></button>
            <video id="eventora-app-video" playsinline muted hidden></video>
            <p class="eventora-app__hint" id="eventora-app-hint" hidden></p>
            <label class="eventora-app__toggle"><input type="checkbox" id="eventora-app-auto"> <?php esc_html_e('Check in automatically after scanning', 'eventora'); ?></label>
            <form id="eventora-app-code-form" class="eventora-app__code">
                <label class="screen-reader-text" for="eventora-app-code"><?php esc_html_e('Ticket code', 'eventora'); ?></label>
                <input type="text" id="eventora-app-code" autocomplete="off" autocapitalize="characters" placeholder="<?php esc_attr_e('Ticket code, e.g. ABCDE-23456', 'eventora'); ?>">
                <button type="submit" class="eventora-app__button"><?php esc_html_e('Find', 'eventora'); ?></button>
            </form>
        </section>
        <section id="eventora-app-result" class="eventora-app__result" aria-live="assertive" hidden></section>
        <section class="eventora-app__list">
            <label class="screen-reader-text" for="eventora-app-search"><?php esc_html_e('Search attendees', 'eventora'); ?></label>
            <input type="search" id="eventora-app-search" placeholder="<?php esc_attr_e('Search by name, email or code', 'eventora'); ?>">
            <ul id="eventora-app-attendees"></ul>
        </section>
        <?php endif; ?>
</main>
        <?php wp_print_scripts(['eventora-app']); ?>
</body>
</html>
        <?php
        exit;
    }

    /**
     * Answer a request with an expired nonce.
     *
     * @return void
     */
    private static function expired()
    {
        wp_send_json_error(['message' => __('Your session expired. Reload the page.', 'eventora')], 403);
    }

    /**
     * Attendee as JSON.
     *
     * @param object $row Attendee.
     * @return array
     */
    public static function row_json($row)
    {
        return [
            'id'       => (int) $row->id,
            'event_id' => (int) $row->event_id,
            'name'     => $row->name,
            'email'    => $row->email,
            'ticket'   => $row->ticket_name,
            'code'     => Eventora_Attendees::pretty_code($row->code),
            'status'   => $row->status,
            'presence' => Eventora_Attendees::presence($row),
            'in'       => Eventora_Attendees::local_time($row->checked_in),
            'out'      => Eventora_Attendees::local_time($row->checked_out),
        ];
    }

    /**
     * Stats as JSON.
     *
     * @param int $event_id Event.
     * @return array
     */
    private static function stats($event_id)
    {
        wp_cache_delete('counts_' . $event_id, 'eventora');
        $c = Eventora_Attendees::counts($event_id);
        return [
            'confirmed'   => $c['confirmed'],
            'checked_in'  => $c['checked_in'],
            'checked_out' => $c['checked_out'],
        ];
    }

    /**
     * Attendee list of an event.
     *
     * @return void
     */
    public static function ajax_attendees()
    {
        if (!check_ajax_referer('eventora_app', 'nonce', false)) {
            self::expired();
        }
        $event_id = isset($_POST['event']) ? absint($_POST['event']) : 0;
        if (!self::can_manage($event_id)) {
            wp_send_json_error(['message' => __('You cannot check in guests of this event.', 'eventora')], 403);
        }
        $result = Eventora_Attendees::query(
            [
                'event_id' => $event_id,
                'search'   => isset($_POST['q']) ? sanitize_text_field(wp_unslash($_POST['q'])) : '',
                'limit'    => 300,
                'order'    => 'name',
            ]
        );
        wp_send_json_success(
            [
                'stats'     => self::stats($event_id),
                'attendees' => array_map([__CLASS__, 'row_json'], $result['rows']),
                'total'     => $result['total'],
            ]
        );
    }

    /**
     * Find a ticket by code.
     *
     * @return void
     */
    public static function ajax_lookup()
    {
        if (!check_ajax_referer('eventora_app', 'nonce', false)) {
            self::expired();
        }
        $code = isset($_POST['code']) ? sanitize_text_field(wp_unslash($_POST['code'])) : '';
        // A full check-in address may be pasted or scanned.
        if (false !== strpos($code, 'eventora_checkin=')) {
            $query = (string) wp_parse_url($code, PHP_URL_QUERY);
            parse_str($query, $vars);
            $code = isset($vars['eventora_checkin']) ? (string) $vars['eventora_checkin'] : '';
        }
        $row = Eventora_Attendees::by_code($code);
        if (!$row) {
            wp_send_json_error(['message' => __('No ticket with this code.', 'eventora')], 404);
        }
        if (!self::can_manage((int) $row->event_id)) {
            wp_send_json_error(['message' => __('You cannot check in guests of this event.', 'eventora')], 403);
        }
        $post  = get_post((int) $row->event_id);
        $event = $post ? eventora_event($post) : null;
        wp_send_json_success(
            [
                'attendee' => self::row_json($row),
                'event'    => [
                    'id'    => (int) $row->event_id,
                    'title' => $post ? wp_specialchars_decode(get_the_title($post), ENT_QUOTES) : '',
                    'date'  => $event ? $event->date_text(true) : '',
                ],
            ]
        );
    }

    /**
     * Check in / out / reset.
     *
     * @return void
     */
    public static function ajax_check()
    {
        if (!check_ajax_referer('eventora_app', 'nonce', false)) {
            self::expired();
        }
        $id  = isset($_POST['id']) ? absint($_POST['id']) : 0;
        $op  = isset($_POST['op']) ? sanitize_key(wp_unslash($_POST['op'])) : '';
        $row = Eventora_Attendees::get($id);
        if (!$row || !in_array($op, ['in', 'out', 'reset'], true)) {
            wp_send_json_error(['message' => __('Something went wrong. Please try again.', 'eventora')], 400);
        }
        if (!self::can_manage((int) $row->event_id)) {
            wp_send_json_error(['message' => __('You cannot check in guests of this event.', 'eventora')], 403);
        }
        if ('reset' !== $op && 'confirmed' !== $row->status) {
            wp_send_json_error(['message' => 'pending' === $row->status ? __('This ticket has not been paid.', 'eventora') : __('This ticket was cancelled.', 'eventora')], 409);
        }
        $row = Eventora_Attendees::check($id, $op);
        wp_send_json_success(
            [
                'attendee' => self::row_json($row),
                'stats'    => self::stats((int) $row->event_id),
            ]
        );
    }
}
