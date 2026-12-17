<?php
/**
 * Front-end registration: the booking form on event pages, the booking
 * (ticket) view and self-service cancellation.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Registration
{
    /** @var WP_Error|null */
    private static $errors = null;

    /** @var array */
    private static $old = [];

    /** @var array Event IDs whose form was printed. */
    private static $printed = [];

    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_action('template_redirect', [__CLASS__, 'handle'], 5);
        add_action('eventora_event_fields_saved', [__CLASS__, 'sync_price'], 10);
    }

    /**
     * Keep the "Free / Paid" filter and the price in step with the tickets.
     *
     * @param int $post_id Event.
     * @return void
     */
    public static function sync_price($post_id)
    {
        if ('1' !== (string) get_post_meta($post_id, '_eventora_registration', true)) {
            return;
        }
        $tickets = get_post_meta($post_id, '_eventora_tickets', true);
        if (!is_array($tickets) || !$tickets) {
            return;
        }
        $paid = array_filter(array_map('floatval', wp_list_pluck($tickets, 'price')));
        update_post_meta($post_id, '_eventora_ticket_type', $paid ? 'paid' : 'free');
        if ($paid) {
            update_post_meta($post_id, '_eventora_price', (string) min($paid));
        } else {
            delete_post_meta($post_id, '_eventora_price');
        }
    }

    /**
     * How paid tickets are paid: offline|woocommerce.
     *
     * @return string
     */
    public static function payment_method()
    {
        $method = (string) eventora_setting('reg_payment', 'offline');
        if ('woocommerce' === $method && !Eventora_Woo::available()) {
            $method = 'offline';
        }
        return $method;
    }

    /**
     * Largest number of tickets in one booking.
     *
     * @return int
     */
    public static function max_per_order()
    {
        return max(1, (int) eventora_setting('reg_max_per_order', 10));
    }

    /**
     * Process the booking form and the cancel button.
     *
     * @return void
     */
    public static function handle()
    {
        if (!isset($_SERVER['REQUEST_METHOD']) || 'POST' !== sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']))) {
            return;
        }
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- nonces verified in each branch.
        if (isset($_POST['eventora_register'])) {
            self::register(absint($_POST['eventora_register']));
        } elseif (isset($_POST['eventora_cancel_booking'])) {
            self::cancel(sanitize_text_field(wp_unslash($_POST['eventora_cancel_booking'])));
        }
        // phpcs:enable
    }

    /**
     * Book tickets.
     *
     * @param int $event_id Event.
     * @return void
     */
    private static function register($event_id)
    {
        global $wpdb;
        $errors = new WP_Error();
        $nonce  = isset($_POST['_eventora_reg_nonce']) ? sanitize_text_field(wp_unslash($_POST['_eventora_reg_nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'eventora_register_' . $event_id)) {
            $errors->add('nonce', __('Your session expired. Please try again.', 'eventora'));
            self::fail($event_id, $errors);
            return;
        }
        $post  = get_post($event_id);
        $event = ($post && 'publish' === $post->post_status) ? eventora_event($post) : null;
        if (!$event || !$event->takes_registrations() || !$event->registration_open()) {
            $errors->add('closed', __('Registration for this event is closed.', 'eventora'));
            self::fail($event_id, $errors);
            return;
        }
        // Honeypot: real visitors never fill this in.
        if (!empty($_POST['eventora_website'])) {
            wp_safe_redirect(get_permalink($event_id));
            exit;
        }

        $name  = isset($_POST['eventora_name']) ? sanitize_text_field(wp_unslash($_POST['eventora_name'])) : '';
        $email = isset($_POST['eventora_email']) ? sanitize_email(wp_unslash($_POST['eventora_email'])) : '';
        $phone = isset($_POST['eventora_phone']) ? sanitize_text_field(wp_unslash($_POST['eventora_phone'])) : '';
        $optin = !empty($_POST['eventora_optin']);
        $terms = !empty($_POST['eventora_terms']);
        $qty   = isset($_POST['eventora_qty']) && is_array($_POST['eventora_qty']) ? array_map('absint', wp_unslash($_POST['eventora_qty'])) : [];
        $code  = isset($_POST['eventora_coupon']) ? Eventora_Pricing::clean_code(sanitize_text_field(wp_unslash($_POST['eventora_coupon']))) : '';
        $seats = isset($_POST['eventora_seats']) ? Eventora_Seating::parse(sanitize_text_field(wp_unslash($_POST['eventora_seats']))) : [];
        $phone_mode = (string) eventora_setting('reg_phone', 'off');

        self::$old = [
            'name'  => $name,
            'email' => $email,
            'phone' => $phone,
            'optin' => $optin,
            'qty'   => $qty,
            'code'  => $code,
            'seats' => $seats,
        ];

        if ('' === $name) {
            $errors->add('name', __('Please enter your name.', 'eventora'));
        }
        if (!is_email($email)) {
            $errors->add('email', __('Please enter a valid email address.', 'eventora'));
        }
        if ('required' === $phone_mode && '' === $phone) {
            $errors->add('phone', __('Please enter your phone number.', 'eventora'));
        }
        if ((int) eventora_setting('reg_terms_page') && !$terms) {
            $errors->add('terms', __('Please accept the terms to continue.', 'eventora'));
        }

        $lines = [];
        $count = 0;
        $total = 0.0;
        foreach ($event->tickets() as $ticket) {
            $n = (int) ($qty[$ticket['id']] ?? 0);
            if ($n > 0) {
                $price                = Eventora_Pricing::ticket_price($event, $ticket);
                $ticket['list_price'] = $price['list'];
                $ticket['discount']   = round($price['list'] - $price['price'], 2);
                $ticket['price']      = $price['price'];
                $lines[] = [$ticket, $n];
                $count  += $n;
                $total  += $n * (float) $ticket['price'];
            }
        }
        if (!$count) {
            $errors->add('qty', __('Please choose at least one ticket.', 'eventora'));
        } elseif ($count > self::max_per_order()) {
            /* translators: %d: number */
            $errors->add('qty', sprintf(__('You can book up to %d tickets at once.', 'eventora'), self::max_per_order()));
        }
        $coupon = null;
        if ('' !== $code && $total > 0) {
            $coupon = Eventora_Pricing::find($code, $event_id, $count);
            if (is_wp_error($coupon)) {
                $errors->add('coupon', $coupon->get_error_message());
            } else {
                $applied = Eventora_Pricing::apply($lines, $coupon);
                $lines   = $applied['lines'];
                $total   = 0.0;
                foreach ($lines as $line) {
                    $total += $line[1] * (float) $line[0]['price'];
                }
            }
        }
        if (Eventora_Seating::enabled($event) && $count && count($seats) !== $count) {
            /* translators: %d: number of tickets */
            $errors->add('seats', sprintf(_n('Please choose %d seat on the seating plan.', 'Please choose %d seats on the seating plan.', $count, 'eventora'), $count));
        }
        if ($errors->has_errors()) {
            self::fail($event_id, $errors);
            return;
        }

        // One booking at a time per event, so the last places are not sold twice.
        $lock = 'eventora_book_' . $event_id;
        $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- named lock.
        wp_cache_delete('counts_' . $event_id, 'eventora');
        $left_total = $event->places_left();
        if (null !== $left_total && $count > $left_total) {
            /* translators: %d: number */
            $errors->add('qty', sprintf(_n('Sorry, only %d place is left.', 'Sorry, only %d places are left.', $left_total, 'eventora'), $left_total));
        }
        foreach ($lines as $line) {
            $left = $event->ticket_left($line[0]);
            if (null !== $left && $line[1] > $left) {
                /* translators: 1: ticket name, 2: number */
                $errors->add('qty', sprintf(__('Sorry, only %2$d “%1$s” tickets are left.', 'eventora'), $line[0]['name'], $left));
            }
        }
        if (Eventora_Seating::enabled($event)) {
            $assigned = Eventora_Seating::assign($event, $lines, $seats);
            if (is_wp_error($assigned)) {
                $errors->add('seats', $assigned->get_error_message());
            } else {
                $lines = $assigned;
            }
        }
        if ($errors->has_errors()) {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- named lock.
            self::fail($event_id, $errors);
            return;
        }

        $method = $total > 0 ? self::payment_method() : 'free';
        $result = Eventora_Attendees::create_booking(
            $event_id,
            [
                'name'    => $name,
                'email'   => $email,
                'phone'   => 'off' === $phone_mode ? '' : $phone,
                'user_id' => get_current_user_id(),
                'optin'   => $optin && eventora_setting('reg_optin'),
            ],
            $lines,
            [
                'status'  => 'free' === $method ? 'confirmed' : 'pending',
                'payment' => $method,
                'coupon'  => ($coupon && !is_wp_error($coupon)) ? $coupon['code'] : '',
            ]
        );
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- named lock.

        if (!$result['ids']) {
            $errors->add('db', __('Something went wrong. Please try again.', 'eventora'));
            self::fail($event_id, $errors);
            return;
        }
        $booking = $result['booking'];

        /**
         * A booking was made.
         *
         * @param string $booking  Token.
         * @param int    $event_id Event.
         * @param string $method   free|offline|woocommerce.
         */
        do_action('eventora_booking_created', $booking, $event_id, $method);

        if ('woocommerce' === $method) {
            $checkout = Eventora_Woo::add_booking_to_cart($booking);
            if ($checkout) {
                wp_safe_redirect($checkout);
                exit;
            }
            // Cart not available: keep the places, pay later.
            Eventora_Attendees::update($result['ids'], ['payment' => 'offline']);
            Eventora_Notifications::booking_pending($booking);
        } elseif ('offline' === $method) {
            Eventora_Notifications::booking_pending($booking);
        } else {
            Eventora_Notifications::booking_confirmed($booking);
        }
        Eventora_Notifications::organizer_new_booking($booking);

        wp_safe_redirect(add_query_arg('eventora_new_booking', 1, Eventora_Attendees::booking_url($booking, $event_id)) . '#eventora-booking');
        exit;
    }

    /**
     * Keep errors for the form.
     *
     * @param int      $event_id Event.
     * @param WP_Error $errors   Errors.
     * @return void
     */
    private static function fail($event_id, $errors)
    {
        self::$errors = $errors;
        self::$old['event'] = (int) $event_id;
    }

    /**
     * Can the visitor cancel this booking themselves?
     *
     * @param array          $rows  Attendees.
     * @param Eventora_Event $event Event.
     * @return bool
     */
    public static function can_cancel($rows, $event)
    {
        if (!eventora_setting('reg_allow_cancel') || !$rows || $event->has_ended() || $event->is_live()) {
            return false;
        }
        foreach ($rows as $row) {
            if ('cancelled' === $row->status || $row->checked_in) {
                return false;
            }
            // Paid online: refunds go through the shop.
            if ('woocommerce' === $row->payment && 'confirmed' === $row->status) {
                return false;
            }
        }
        return true;
    }

    /**
     * Cancel a booking from its page.
     *
     * @param string $booking Token.
     * @return void
     */
    private static function cancel($booking)
    {
        $nonce = isset($_POST['_eventora_cancel_nonce']) ? sanitize_text_field(wp_unslash($_POST['_eventora_cancel_nonce'])) : '';
        $rows  = Eventora_Attendees::by_booking($booking);
        if (!$rows || !wp_verify_nonce($nonce, 'eventora_cancel_' . $booking)) {
            return;
        }
        $post  = get_post((int) $rows[0]->event_id);
        $event = $post ? eventora_event($post) : null;
        if (!$event || !self::can_cancel($rows, $event)) {
            return;
        }
        Eventora_Attendees::set_status(wp_list_pluck($rows, 'id'), 'cancelled');
        wp_safe_redirect(add_query_arg('eventora_cancelled', 1, Eventora_Attendees::booking_url($booking, $event->id)) . '#eventora-booking');
        exit;
    }

    /**
     * Booking box shown on the event page when the visitor has the link.
     *
     * @param Eventora_Event $event Event.
     * @return string
     */
    public static function booking_html($event)
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- the token is the access key; read-only view.
        if (empty($_GET['eventora_booking'])) {
            return '';
        }
        $rows = Eventora_Attendees::by_booking(sanitize_text_field(wp_unslash($_GET['eventora_booking'])));
        $new  = !empty($_GET['eventora_new_booking']);
        $gone = !empty($_GET['eventora_cancelled']);
        // phpcs:enable
        if (!$rows || (int) $rows[0]->event_id !== (int) $event->id) {
            return '<div class="eventora eventora-booking" id="eventora-booking"><p class="eventora-message eventora-message--error">' . esc_html__('We could not find this booking.', 'eventora') . '</p></div>';
        }
        wp_enqueue_style('eventora');
        wp_enqueue_script('eventora');
        return eventora_template_html(
            'booking',
            [
                'event'      => $event,
                'rows'       => $rows,
                'new'        => $new,
                'cancelled'  => $gone,
                'can_cancel' => self::can_cancel($rows, $event),
            ]
        );
    }

    /**
     * The booking form.
     *
     * @param Eventora_Event $event Event.
     * @param bool           $force Print even if already printed on this page.
     * @return string
     */
    public static function form_html($event, $force = false)
    {
        if (!$event->takes_registrations()) {
            return '';
        }
        if (!$force && isset(self::$printed[$event->id])) {
            return '';
        }
        self::$printed[$event->id] = true;
        wp_enqueue_style('eventora');
        wp_enqueue_script('eventora');

        $user = wp_get_current_user();
        $old  = (isset(self::$old['event']) && (int) self::$old['event'] === (int) $event->id) ? self::$old : [];
        $tickets = [];
        foreach ($event->tickets() as $ticket) {
            $price                 = Eventora_Pricing::ticket_price($event, $ticket);
            $ticket['left']        = $event->ticket_left($ticket);
            $ticket['list_price']  = $price['list'];
            $ticket['price']       = $price['price'];
            $ticket['early_ends']  = $price['early'] ? $price['until'] : 0;
            $tickets[]             = $ticket;
        }
        $terms = (int) eventora_setting('reg_terms_page');

        return eventora_template_html(
            'registration-form',
            [
                'event'     => $event,
                'tickets'   => $tickets,
                'errors'    => ($old && self::$errors) ? self::$errors : null,
                'name'      => $old['name'] ?? ($user->exists() ? $user->display_name : ''),
                'email'     => $old['email'] ?? ($user->exists() ? $user->user_email : ''),
                'phone'     => $old['phone'] ?? ($user->exists() ? (string) get_user_meta($user->ID, 'eventora_phone', true) : ''),
                'optin'     => !empty($old['optin']),
                'qty'       => $old['qty'] ?? [],
                'phone_mode' => (string) eventora_setting('reg_phone', 'off'),
                'show_optin' => (bool) eventora_setting('reg_optin'),
                'terms_url' => $terms ? get_permalink($terms) : '',
                'max'       => self::max_per_order(),
                'open'      => $event->registration_open(),
                'sold_out'  => $event->sold_out(),
                'method'    => self::payment_method(),
                'code'      => $old['code'] ?? '',
                'codes'     => Eventora_Pricing::has_codes(),
                'seats'     => $old['seats'] ?? [],
            ]
        );
    }

    /**
     * Bookings of the logged-in user, grouped and split into upcoming and past.
     *
     * @return array all, upcoming, past (lists of booking arrays).
     */
    public static function my_bookings()
    {
        $out = [
            'all'      => [],
            'upcoming' => [],
            'past'     => [],
        ];
        if (!is_user_logged_in()) {
            return $out;
        }
        $user   = wp_get_current_user();
        $result = Eventora_Attendees::query(
            [
                'email'   => $user->user_email,
                'user_id' => $user->ID,
                'limit'   => 500,
            ]
        );
        $groups = [];
        foreach ($result['rows'] as $row) {
            $groups[$row->booking]['event_id'] = (int) $row->event_id;
            $groups[$row->booking]['rows'][]   = $row;
        }
        $now = time();
        foreach ($groups as $token => $group) {
            $post = get_post($group['event_id']);
            if (!$post || Eventora_Post_Types::EVENT !== $post->post_type) {
                continue;
            }
            $event    = eventora_event($post);
            $statuses = wp_list_pluck($group['rows'], 'status');
            $status   = in_array('confirmed', $statuses, true) ? 'confirmed' : (in_array('pending', $statuses, true) ? 'pending' : 'cancelled');
            $total    = 0.0;
            $live     = [];
            foreach ($group['rows'] as $row) {
                if ('cancelled' !== $row->status) {
                    $total += (float) $row->price;
                    $live[] = $row;
                }
            }
            $start   = $event && $event->start() ? $event->start()->getTimestamp() : 0;
            $end     = (int) get_post_meta($post->ID, '_eventora_end_ts', true);
            $booking = [
                'token'    => (string) $token,
                'event_id' => $post->ID,
                'event'    => $event,
                'post'     => $post,
                'rows'     => $group['rows'],
                'live'     => $live,
                'status'   => $status,
                'total'    => $total,
                'currency' => $group['rows'][0]->currency,
                'start'    => $start,
                'url'      => Eventora_Attendees::booking_url((string) $token, $post->ID) . '#eventora-booking',
            ];
            $out['all'][(string) $token] = $group;
            if ('cancelled' !== $status && ($end ? $end : $start) >= $now) {
                $out['upcoming'][] = $booking;
            } else {
                $out['past'][] = $booking;
            }
        }
        usort(
            $out['upcoming'],
            static function ($a, $b) {
                return $a['start'] <=> $b['start'];
            }
        );
        usort(
            $out['past'],
            static function ($a, $b) {
                return $b['start'] <=> $a['start'];
            }
        );
        return $out;
    }

    /**
     * "My tickets" list for the logged-in user.
     *
     * @return string
     */
    public static function my_tickets_html()
    {
        if (!is_user_logged_in()) {
            return Eventora_Forms::login_prompt(__('Please log in to see your tickets.', 'eventora'));
        }
        wp_enqueue_style('eventora');
        $bookings = self::my_bookings();
        return eventora_template_html(
            'my-tickets',
            [
                'bookings' => $bookings['all'],
                'upcoming' => $bookings['upcoming'],
                'past'     => $bookings['past'],
            ]
        );
    }
}
