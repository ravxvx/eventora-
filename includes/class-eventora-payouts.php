<?php
/**
 * Organizer earnings and payouts (Stripe Connect, PayPal Payouts or by hand).
 *
 * Customers pay the site owner as before (WooCommerce or pay later). Eventora
 * works out what each organizer earned from their confirmed paid tickets,
 * minus an optional site commission, and pays it out after the event.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Payouts
{
    const STRIPE_API = 'https://api.stripe.com/v1/';

    /**
     * Payouts table.
     *
     * @return string
     */
    public static function table()
    {
        global $wpdb;
        return $wpdb->prefix . 'eventora_payouts';
    }

    /**
     * Create / update the table.
     *
     * @return void
     */
    public static function install()
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table   = self::table();
        $charset = $wpdb->get_charset_collate();
        dbDelta(
            "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL DEFAULT 0,
            amount decimal(12,2) NOT NULL DEFAULT 0,
            gross decimal(12,2) NOT NULL DEFAULT 0,
            fee decimal(12,2) NOT NULL DEFAULT 0,
            tickets int(11) NOT NULL DEFAULT 0,
            currency varchar(3) NOT NULL DEFAULT '',
            method varchar(20) NOT NULL DEFAULT '',
            status varchar(20) NOT NULL DEFAULT 'processing',
            reference varchar(100) NOT NULL DEFAULT '',
            parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
            note text NULL,
            created datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            paid datetime DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY user_status (user_id,status),
            KEY parent_id (parent_id)
            ) {$charset};"
        );
    }

    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_action('eventora_booking_status', [__CLASS__, 'booking_status'], 20, 2);
        add_action(Eventora_Install::CRON, [__CLASS__, 'daily']);
        add_action(Eventora_Notifications::CRON, [__CLASS__, 'check_paypal']);
        add_action('template_redirect', [__CLASS__, 'front_actions']);
        if (is_admin()) {
            add_action('admin_menu', [__CLASS__, 'menu'], 30);
            add_action('admin_post_eventora_payout', [__CLASS__, 'admin_pay']);
            add_action('show_user_profile', [__CLASS__, 'user_fields']);
            add_action('edit_user_profile', [__CLASS__, 'user_fields']);
            add_action('personal_options_update', [__CLASS__, 'save_user_fields']);
            add_action('edit_user_profile_update', [__CLASS__, 'save_user_fields']);
        }
    }

    /**
     * Are payouts switched on?
     *
     * @return bool
     */
    public static function enabled()
    {
        return (bool) eventora_setting('payouts_enabled', 0);
    }

    /* ------------------------------------------------------------------
     * Commission and earnings
     * ------------------------------------------------------------------ */

    /**
     * Commission rule for an organizer: site setting or their own.
     *
     * @param int $user_id User.
     * @return array mode (none|percent|fixed|both), percent, fixed.
     */
    public static function rule($user_id)
    {
        $rule = [
            'mode'    => (string) eventora_setting('commission_mode', 'none'),
            'percent' => (float) eventora_setting('commission_percent', 0),
            'fixed'   => (float) eventora_setting('commission_fixed', 0),
        ];
        $own = (string) get_user_meta($user_id, 'eventora_commission_mode', true);
        if ('' !== $own && 'site' !== $own) {
            $rule = [
                'mode'    => $own,
                'percent' => (float) get_user_meta($user_id, 'eventora_commission_percent', true),
                'fixed'   => (float) get_user_meta($user_id, 'eventora_commission_fixed', true),
            ];
        }
        return (array) apply_filters('eventora_commission_rule', $rule, $user_id);
    }

    /**
     * Commission on one ticket.
     *
     * @param float $price Price paid.
     * @param array $rule  Rule.
     * @return float
     */
    public static function fee($price, $rule)
    {
        $price = (float) $price;
        $fee   = 0.0;
        if (in_array($rule['mode'], ['percent', 'both'], true)) {
            $fee += $price * max(0, min(100, (float) $rule['percent'])) / 100;
        }
        if (in_array($rule['mode'], ['fixed', 'both'], true)) {
            $fee += max(0, (float) $rule['fixed']);
        }
        return round(min($price, $fee), 2);
    }

    /**
     * Human text of a rule.
     *
     * @param array $rule Rule.
     * @return string
     */
    public static function rule_text($rule)
    {
        $pct   = number_format_i18n((float) $rule['percent'], fmod((float) $rule['percent'], 1.0) ? 2 : 0) . '%';
        $fixed = Eventora_Attendees::money((float) $rule['fixed']);
        switch ($rule['mode']) {
            case 'percent':
                return $pct;
            case 'fixed':
                /* translators: %s: amount */
                return sprintf(__('%s per ticket', 'eventora'), $fixed);
            case 'both':
                /* translators: 1: percent, 2: amount */
                return sprintf(__('%1$s + %2$s per ticket', 'eventora'), $pct, $fixed);
        }
        return __('No commission', 'eventora');
    }

    /**
     * Should this user be paid? Site admins sell for themselves.
     *
     * @param int $user_id User.
     * @return bool
     */
    public static function payee($user_id)
    {
        $ok = $user_id > 0 && !user_can($user_id, 'manage_options');
        return (bool) apply_filters('eventora_is_payee', $ok, $user_id);
    }

    /**
     * Paid tickets of an organizer's events.
     *
     * @param int $user_id User.
     * @return array
     */
    private static function rows($user_id)
    {
        global $wpdb;
        $a = Eventora_Attendees::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
        return (array) $wpdb->get_results($wpdb->prepare("SELECT a.id, a.event_id, a.price, a.fee, a.payout_id, a.currency, m.meta_value AS end_ts FROM {$a} a INNER JOIN {$wpdb->posts} p ON p.ID = a.event_id LEFT JOIN {$wpdb->postmeta} m ON m.post_id = a.event_id AND m.meta_key = '_eventora_end_ts' WHERE p.post_author = %d AND a.status = 'confirmed' AND a.price > 0 AND a.payment IN ('woocommerce', 'offline')", $user_id));
    }

    /**
     * Earnings summary of an organizer.
     *
     * @param int $user_id User.
     * @return array upcoming, available, paid, deductions, ids (available attendee IDs), gross, fee, rule.
     */
    public static function summary($user_id)
    {
        $rule = self::rule($user_id);
        $hold = max(0, (int) eventora_setting('payout_hold_days', 3)) * DAY_IN_SECONDS;
        $out  = [
            'upcoming'   => 0.0,
            'available'  => 0.0,
            'paid'       => 0.0,
            'gross'      => 0.0,
            'fee'        => 0.0,
            'deductions' => 0.0,
            'ids'        => [],
            'tickets'    => 0,
            'rule'       => $rule,
        ];
        foreach (self::rows($user_id) as $row) {
            if ((int) $row->payout_id) {
                continue;
            }
            $fee  = self::fee($row->price, $rule);
            $earn = (float) $row->price - $fee;
            $end  = (int) $row->end_ts;
            if ($end && $end + $hold <= time()) {
                $out['available'] += $earn;
                $out['gross']     += (float) $row->price;
                $out['fee']       += $fee;
                $out['ids'][]      = (int) $row->id;
            } else {
                $out['upcoming'] += $earn;
            }
        }
        $out['tickets']    = count($out['ids']);
        $out['deductions'] = self::open_deductions($user_id);
        $out['available']  = round($out['available'] + $out['deductions'], 2);
        $out['paid']       = self::paid_total($user_id);
        $out['upcoming']   = round($out['upcoming'], 2);
        return $out;
    }

    /**
     * Sum of deductions (refunds after a payout) not taken yet.
     *
     * @param int $user_id User.
     * @return float Negative or 0.
     */
    private static function open_deductions($user_id)
    {
        global $wpdb;
        $t = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
        return (float) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount), 0) FROM {$t} WHERE user_id = %d AND status = 'deduction' AND parent_id = 0", $user_id));
    }

    /**
     * Total paid out.
     *
     * @param int $user_id User.
     * @return float
     */
    private static function paid_total($user_id)
    {
        global $wpdb;
        $t = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
        return (float) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount), 0) FROM {$t} WHERE user_id = %d AND status IN ('paid', 'sent', 'processing')", $user_id));
    }

    /**
     * Payout history.
     *
     * @param int $user_id User (0 = everyone).
     * @param int $limit   Rows.
     * @return array
     */
    public static function history($user_id = 0, $limit = 50)
    {
        global $wpdb;
        $t = self::table();
        if ($user_id) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
            return (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t} WHERE user_id = %d AND status <> 'deduction' ORDER BY id DESC LIMIT %d", $user_id, $limit));
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
        return (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t} WHERE status <> 'deduction' ORDER BY id DESC LIMIT %d", $limit));
    }

    /**
     * Organizers that sold paid tickets.
     *
     * @return int[]
     */
    public static function organizers()
    {
        global $wpdb;
        $a = Eventora_Attendees::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
        $ids = (array) $wpdb->get_col("SELECT DISTINCT p.post_author FROM {$a} a INNER JOIN {$wpdb->posts} p ON p.ID = a.event_id WHERE a.price > 0 AND a.status = 'confirmed'");
        return array_values(array_filter(array_map('intval', $ids), [__CLASS__, 'payee']));
    }

    /**
     * Ticket cancelled after it was paid out: take it back from the next payout.
     *
     * @param string $booking Booking token.
     * @param string $status  New status.
     * @return void
     */
    public static function booking_status($booking, $status)
    {
        if ('cancelled' !== $status) {
            return;
        }
        global $wpdb;
        foreach (Eventora_Attendees::by_booking($booking) as $row) {
            if (!(int) $row->payout_id || (int) $row->payout_back) {
                continue;
            }
            $post = get_post((int) $row->event_id);
            if (!$post) {
                continue;
            }
            $amount = round((float) $row->price - (float) $row->fee, 2);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table.
            $wpdb->insert(
                self::table(),
                [
                    'user_id'  => (int) $post->post_author,
                    'amount'   => -$amount,
                    'gross'    => -(float) $row->price,
                    'fee'      => -(float) $row->fee,
                    'tickets'  => -1,
                    'currency' => $row->currency,
                    'method'   => '',
                    'status'   => 'deduction',
                    /* translators: %s: ticket code */
                    'note'     => sprintf(__('Ticket %s cancelled after the payout', 'eventora'), Eventora_Attendees::pretty_code($row->code)),
                    'created'  => current_time('mysql', true),
                ]
            );
            Eventora_Attendees::update([(int) $row->id], ['payout_back' => 1]);
        }
    }

    /* ------------------------------------------------------------------
     * Payout methods
     * ------------------------------------------------------------------ */

    /**
     * Methods the site offers.
     *
     * @return array key => label
     */
    public static function methods()
    {
        $out = [];
        if (eventora_setting('payout_stripe', 0) && '' !== (string) eventora_setting('stripe_secret', '')) {
            $out['stripe'] = __('Stripe', 'eventora');
        }
        if (eventora_setting('payout_paypal', 0) && '' !== (string) eventora_setting('paypal_client_id', '') && '' !== (string) eventora_setting('paypal_secret', '')) {
            $out['paypal'] = __('PayPal', 'eventora');
        }
        if (eventora_setting('payout_manual', 1)) {
            $out['manual'] = __('Bank transfer', 'eventora');
        }
        return $out;
    }

    /**
     * The organizer's chosen method, if usable.
     *
     * @param int $user_id User.
     * @return string '' when nothing is set up.
     */
    public static function user_method($user_id)
    {
        $methods = self::methods();
        $method  = (string) get_user_meta($user_id, 'eventora_payout_method', true);
        if (!isset($methods[$method])) {
            return '';
        }
        if ('stripe' === $method && 'active' !== (string) get_user_meta($user_id, 'eventora_stripe_status', true)) {
            return '';
        }
        if ('paypal' === $method && !is_email((string) get_user_meta($user_id, 'eventora_paypal_email', true))) {
            return '';
        }
        if ('manual' === $method && '' === trim((string) get_user_meta($user_id, 'eventora_bank_details', true))) {
            return '';
        }
        return $method;
    }

    /**
     * Pay out everything available to an organizer.
     *
     * @param int    $user_id User.
     * @param string $method  Method ('' = organizer's choice).
     * @param string $note    Note (manual payouts).
     * @return int|WP_Error Payout ID.
     */
    public static function pay($user_id, $method = '', $note = '')
    {
        global $wpdb;
        $method = '' === $method ? self::user_method($user_id) : $method;
        if ('' === $method || !isset(self::methods()[$method])) {
            return new WP_Error('eventora_payout', __('This organizer has not set up a payout method yet.', 'eventora'));
        }
        if (!self::payee($user_id)) {
            return new WP_Error('eventora_payout', __('This user does not receive payouts.', 'eventora'));
        }
        // One payout at a time per organizer.
        $lock = 'eventora_payout_lock_' . $user_id;
        if (get_transient($lock)) {
            return new WP_Error('eventora_payout', __('A payout for this organizer is already running.', 'eventora'));
        }
        set_transient($lock, 1, 5 * MINUTE_IN_SECONDS);

        $sum = self::summary($user_id);
        $min = max(0, (float) eventora_setting('payout_min', 0));
        if ($sum['available'] <= 0 || $sum['available'] < $min) {
            delete_transient($lock);
            return new WP_Error('eventora_payout', __('There is nothing to pay out yet.', 'eventora'));
        }
        $currency = (string) eventora_setting('currency', 'EUR');
        if ($sum['deductions'] < 0) {
            /* translators: %s: amount */
            $less = sprintf(__('Less %s for tickets refunded after an earlier payout.', 'eventora'), Eventora_Attendees::money(abs($sum['deductions']), $currency));
            $note = trim($note . ' ' . $less);
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table.
        $wpdb->insert(
            self::table(),
            [
                'user_id'  => $user_id,
                'amount'   => $sum['available'],
                'gross'    => round($sum['gross'], 2),
                'fee'      => round($sum['fee'], 2),
                'tickets'  => $sum['tickets'],
                'currency' => $currency,
                'method'   => $method,
                'status'   => 'processing',
                'note'     => $note,
                'created'  => current_time('mysql', true),
            ]
        );
        $payout_id = (int) $wpdb->insert_id;
        foreach ($sum['ids'] as $id) {
            $row = Eventora_Attendees::get($id);
            if ($row) {
                Eventora_Attendees::update([$id], ['payout_id' => $payout_id, 'fee' => self::fee($row->price, $sum['rule'])]);
            }
        }
        $t = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
        $wpdb->query($wpdb->prepare("UPDATE {$t} SET parent_id = %d WHERE user_id = %d AND status = 'deduction' AND parent_id = 0", $payout_id, $user_id));

        if ('stripe' === $method) {
            $result = self::stripe_transfer($payout_id, $user_id, $sum['available'], $currency);
        } elseif ('paypal' === $method) {
            $result = self::paypal_payout($payout_id, $user_id, $sum['available'], $currency);
        } else {
            $result = ['status' => 'paid', 'reference' => ''];
        }
        if (is_wp_error($result)) {
            self::undo($payout_id, $result->get_error_message());
            delete_transient($lock);
            return $result;
        }
        self::set_payout(
            $payout_id,
            [
                'status'    => $result['status'],
                'reference' => $result['reference'],
                'paid'      => 'paid' === $result['status'] ? current_time('mysql', true) : null,
            ]
        );
        delete_transient($lock);
        if ('paid' === $result['status']) {
            self::notify($payout_id);
        }
        do_action('eventora_payout_created', $payout_id, $user_id, $method);
        return $payout_id;
    }

    /**
     * Failed payout: give the tickets back to "available".
     *
     * @param int    $payout_id Payout.
     * @param string $why       Reason.
     * @return void
     */
    private static function undo($payout_id, $why)
    {
        global $wpdb;
        $a = Eventora_Attendees::table();
        $t = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
        $wpdb->query($wpdb->prepare("UPDATE {$a} SET payout_id = 0, fee = 0 WHERE payout_id = %d", $payout_id));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
        $wpdb->query($wpdb->prepare("UPDATE {$t} SET parent_id = 0 WHERE parent_id = %d AND status = 'deduction'", $payout_id));
        self::set_payout(
            $payout_id,
            [
                'status' => 'failed',
                'note'   => $why,
            ]
        );
    }

    /**
     * Update a payout row.
     *
     * @param int   $id     Payout.
     * @param array $fields Fields.
     * @return void
     */
    private static function set_payout($id, $fields)
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
        $wpdb->update(self::table(), $fields, ['id' => (int) $id]);
    }

    /**
     * One payout.
     *
     * @param int $id Payout.
     * @return object|null
     */
    public static function get($id)
    {
        global $wpdb;
        $t = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE id = %d", $id));
    }

    /**
     * Email the organizer about a payout.
     *
     * @param int $id Payout.
     * @return void
     */
    private static function notify($id)
    {
        $payout = self::get($id);
        $user   = $payout ? get_userdata((int) $payout->user_id) : null;
        if (!$user) {
            return;
        }
        $html  = '<p>' . sprintf(/* translators: %s: name */ esc_html__('Hi %s,', 'eventora'), esc_html($user->display_name)) . '</p>';
        $html .= '<p>' . esc_html(
            sprintf(
                /* translators: 1: amount, 2: method */
                __('We have paid out %1$s to you by %2$s.', 'eventora'),
                Eventora_Attendees::money((float) $payout->amount, $payout->currency),
                self::methods()[$payout->method] ?? $payout->method
            )
        ) . '</p>';
        $html .= '<p>' . esc_html(
            sprintf(
                /* translators: 1: tickets, 2: ticket sales, 3: commission */
                __('Tickets: %1$d · Ticket sales: %2$s · Commission: %3$s', 'eventora'),
                (int) $payout->tickets,
                Eventora_Attendees::money((float) $payout->gross, $payout->currency),
                Eventora_Attendees::money((float) $payout->fee, $payout->currency)
            )
        ) . '</p>';
        $html .= '<p><a href="' . esc_url(self::dashboard_url()) . '">' . esc_html__('See your earnings', 'eventora') . '</a></p>';
        /* translators: %s: amount */
        Eventora_Notifications::send_html($user->user_email, sprintf(__('Payout sent: %s', 'eventora'), Eventora_Attendees::money((float) $payout->amount, $payout->currency)), $html);
    }

    /**
     * Earnings tab URL.
     *
     * @return string
     */
    public static function dashboard_url()
    {
        $page = (int) eventora_setting('page_dashboard', 0);
        return add_query_arg('eventora_tab', 'earnings', $page ? (string) get_permalink($page) : home_url('/'));
    }

    /**
     * Daily: automatic payouts.
     *
     * @return void
     */
    public static function daily()
    {
        if (!self::enabled() || !eventora_setting('payout_auto', 0)) {
            return;
        }
        foreach (self::organizers() as $user_id) {
            $method = self::user_method($user_id);
            if (in_array($method, ['stripe', 'paypal'], true)) {
                self::pay($user_id, $method);
            }
        }
    }

    /* ------------------------------------------------------------------
     * Stripe Connect
     * ------------------------------------------------------------------ */

    /**
     * Call the Stripe API.
     *
     * @param string $method HTTP method.
     * @param string $path   Path.
     * @param array  $body   Form fields.
     * @param string $idem   Idempotency key.
     * @return array|WP_Error
     */
    public static function stripe($method, $path, $body = [], $idem = '')
    {
        $key = (string) eventora_setting('stripe_secret', '');
        if ('' === $key) {
            return new WP_Error('eventora_stripe', __('Stripe is not set up.', 'eventora'));
        }
        $headers = [
            'Authorization'  => 'Bearer ' . $key,
            'Stripe-Version' => '2024-06-20',
        ];
        if ('' !== $idem) {
            $headers['Idempotency-Key'] = $idem;
        }
        $res = wp_remote_request(
            self::STRIPE_API . $path,
            [
                'method'  => $method,
                'headers' => $headers,
                'body'    => $body,
                'timeout' => 30,
            ]
        );
        if (is_wp_error($res)) {
            return $res;
        }
        $data = json_decode((string) wp_remote_retrieve_body($res), true);
        $code = (int) wp_remote_retrieve_response_code($res);
        if ($code >= 300 || !is_array($data)) {
            $msg = is_array($data) && isset($data['error']['message']) ? (string) $data['error']['message'] : __('Stripe did not answer.', 'eventora');
            return new WP_Error('eventora_stripe', 'Stripe: ' . $msg);
        }
        return $data;
    }

    /**
     * Smallest currency unit.
     *
     * @param float  $amount   Amount.
     * @param string $currency Currency.
     * @return int
     */
    public static function minor($amount, $currency)
    {
        $zero = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];
        return in_array(strtoupper($currency), $zero, true) ? (int) round($amount) : (int) round($amount * 100);
    }

    /**
     * Start (or continue) Stripe onboarding for the current user.
     *
     * @param int $user_id User.
     * @return string|WP_Error Onboarding URL.
     */
    public static function stripe_onboarding_url($user_id)
    {
        $account = (string) get_user_meta($user_id, 'eventora_stripe_account', true);
        if ('' === $account) {
            $user = get_userdata($user_id);
            $body = [
                'type'                               => 'express',
                'email'                              => $user ? $user->user_email : '',
                'capabilities[transfers][requested]' => 'true',
                'metadata[wp_user]'                  => (string) $user_id,
                'metadata[site]'                     => home_url('/'),
            ];
            $country = strtoupper((string) eventora_setting('stripe_country', ''));
            if (preg_match('/^[A-Z]{2}$/', $country)) {
                $body['country'] = $country;
            }
            $created = self::stripe('POST', 'accounts', $body, 'eventora-acct-' . $user_id . '-' . md5(home_url('/')));
            if (is_wp_error($created)) {
                return $created;
            }
            $account = (string) $created['id'];
            update_user_meta($user_id, 'eventora_stripe_account', $account);
            update_user_meta($user_id, 'eventora_stripe_status', 'pending');
        }
        $base = self::dashboard_url();
        $link = self::stripe(
            'POST',
            'account_links',
            [
                'account'     => $account,
                'type'        => 'account_onboarding',
                'refresh_url' => add_query_arg('eventora_stripe', 'refresh', $base),
                'return_url'  => add_query_arg('eventora_stripe', 'return', $base),
            ]
        );
        return is_wp_error($link) ? $link : (string) $link['url'];
    }

    /**
     * Refresh the account state from Stripe.
     *
     * @param int $user_id User.
     * @return string active|pending|''.
     */
    public static function stripe_refresh($user_id)
    {
        $account = (string) get_user_meta($user_id, 'eventora_stripe_account', true);
        if ('' === $account) {
            return '';
        }
        $data = self::stripe('GET', 'accounts/' . rawurlencode($account));
        if (is_wp_error($data)) {
            return (string) get_user_meta($user_id, 'eventora_stripe_status', true);
        }
        $status = (!empty($data['capabilities']['transfers']) && 'active' === $data['capabilities']['transfers'] && !empty($data['details_submitted'])) ? 'active' : 'pending';
        update_user_meta($user_id, 'eventora_stripe_status', $status);
        return $status;
    }

    /**
     * Send money to a connected account.
     *
     * @param int    $payout_id Payout.
     * @param int    $user_id   User.
     * @param float  $amount    Amount.
     * @param string $currency  Currency.
     * @return array|WP_Error
     */
    private static function stripe_transfer($payout_id, $user_id, $amount, $currency)
    {
        $account = (string) get_user_meta($user_id, 'eventora_stripe_account', true);
        if ('' === $account) {
            return new WP_Error('eventora_stripe', __('The organizer has not connected a Stripe account.', 'eventora'));
        }
        $data = self::stripe(
            'POST',
            'transfers',
            [
                'amount'               => self::minor($amount, $currency),
                'currency'             => strtolower($currency),
                'destination'          => $account,
                'description'          => wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES) . ' – ' . __('event ticket earnings', 'eventora'),
                'transfer_group'       => 'eventora_payout_' . $payout_id,
                'metadata[payout_id]'  => (string) $payout_id,
                'metadata[wp_user]'    => (string) $user_id,
            ],
            'eventora-payout-' . $payout_id . '-' . md5(home_url('/'))
        );
        if (is_wp_error($data)) {
            return $data;
        }
        return [
            'status'    => 'paid',
            'reference' => (string) $data['id'],
        ];
    }

    /* ------------------------------------------------------------------
     * PayPal Payouts
     * ------------------------------------------------------------------ */

    /**
     * PayPal API base.
     *
     * @return string
     */
    private static function paypal_base()
    {
        return eventora_setting('paypal_sandbox', 1) ? 'https://api-m.sandbox.paypal.com/' : 'https://api-m.paypal.com/';
    }

    /**
     * Call PayPal.
     *
     * @param string $method HTTP method.
     * @param string $path   Path.
     * @param array  $body   JSON body.
     * @return array|WP_Error
     */
    public static function paypal($method, $path, $body = null)
    {
        $token = get_transient('eventora_paypal_token');
        if (!$token) {
            $res = wp_remote_post(
                self::paypal_base() . 'v1/oauth2/token',
                [
                    'headers' => [
                        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP basic auth.
                        'Authorization' => 'Basic ' . base64_encode(eventora_setting('paypal_client_id', '') . ':' . eventora_setting('paypal_secret', '')),
                    ],
                    'body'    => ['grant_type' => 'client_credentials'],
                    'timeout' => 30,
                ]
            );
            $data = is_wp_error($res) ? null : json_decode((string) wp_remote_retrieve_body($res), true);
            if (empty($data['access_token'])) {
                return new WP_Error('eventora_paypal', __('PayPal: could not sign in with the client ID and secret.', 'eventora'));
            }
            $token = (string) $data['access_token'];
            set_transient('eventora_paypal_token', $token, max(60, (int) ($data['expires_in'] ?? 3600) - 120));
        }
        $args = [
            'method'  => $method,
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
            ],
            'timeout' => 30,
        ];
        if (null !== $body) {
            $args['body'] = wp_json_encode($body);
        }
        $res = wp_remote_request(self::paypal_base() . $path, $args);
        if (is_wp_error($res)) {
            return $res;
        }
        $data = json_decode((string) wp_remote_retrieve_body($res), true);
        $code = (int) wp_remote_retrieve_response_code($res);
        if (401 === $code) {
            delete_transient('eventora_paypal_token');
        }
        if ($code >= 300 || !is_array($data)) {
            $msg = is_array($data) ? (string) ($data['message'] ?? $data['name'] ?? '') : '';
            return new WP_Error('eventora_paypal', 'PayPal: ' . ('' !== $msg ? $msg : __('no answer.', 'eventora')));
        }
        return $data;
    }

    /**
     * Send a PayPal payout to the organizer's PayPal email.
     *
     * @param int    $payout_id Payout.
     * @param int    $user_id   User.
     * @param float  $amount    Amount.
     * @param string $currency  Currency.
     * @return array|WP_Error
     */
    private static function paypal_payout($payout_id, $user_id, $amount, $currency)
    {
        $email = (string) get_user_meta($user_id, 'eventora_paypal_email', true);
        if (!is_email($email)) {
            return new WP_Error('eventora_paypal', __('The organizer has no PayPal email address.', 'eventora'));
        }
        $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $data = self::paypal(
            'POST',
            'v1/payments/payouts',
            [
                'sender_batch_header' => [
                    'sender_batch_id' => 'eventora-' . $payout_id . '-' . substr(md5(home_url('/')), 0, 8),
                    /* translators: %s: site name */
                    'email_subject'   => sprintf(__('You have a payout from %s', 'eventora'), $site),
                ],
                'items'               => [
                    [
                        'recipient_type' => 'EMAIL',
                        'receiver'       => $email,
                        'amount'         => [
                            'value'    => number_format((float) $amount, 2, '.', ''),
                            'currency' => strtoupper($currency),
                        ],
                        'note'           => __('Event ticket earnings', 'eventora'),
                        'sender_item_id' => 'eventora-' . $payout_id,
                    ],
                ],
            ]
        );
        if (is_wp_error($data)) {
            return $data;
        }
        return [
            'status'    => 'sent',
            'reference' => (string) ($data['batch_header']['payout_batch_id'] ?? ''),
        ];
    }

    /**
     * Hourly: see whether sent PayPal payouts arrived.
     *
     * @return void
     */
    public static function check_paypal()
    {
        global $wpdb;
        $t = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
        $rows = (array) $wpdb->get_results("SELECT * FROM {$t} WHERE method = 'paypal' AND status = 'sent' AND reference <> '' ORDER BY id ASC LIMIT 20");
        foreach ($rows as $row) {
            $data = self::paypal('GET', 'v1/payments/payouts/' . rawurlencode($row->reference));
            if (is_wp_error($data)) {
                continue;
            }
            $item = $data['items'][0]['transaction_status'] ?? '';
            if ('SUCCESS' === $item) {
                self::set_payout(
                    (int) $row->id,
                    [
                        'status' => 'paid',
                        'paid'   => current_time('mysql', true),
                    ]
                );
                self::notify((int) $row->id);
            } elseif (in_array($item, ['FAILED', 'RETURNED', 'BLOCKED', 'REFUNDED', 'REVERSED'], true) || 'DENIED' === ($data['batch_header']['batch_status'] ?? '')) {
                /* translators: %s: PayPal status */
                self::undo((int) $row->id, sprintf(__('PayPal status: %s', 'eventora'), $item ? $item : $data['batch_header']['batch_status']));
            }
        }
    }

    /* ------------------------------------------------------------------
     * Organizer side (dashboard tab)
     * ------------------------------------------------------------------ */

    /**
     * Show the Earnings tab to this user?
     *
     * @param int $user_id User.
     * @return bool
     */
    public static function show_tab($user_id)
    {
        return self::enabled() && self::payee($user_id);
    }

    /**
     * Form posts and Stripe returns on the dashboard.
     *
     * @return void
     */
    public static function front_actions()
    {
        if (!is_user_logged_in() || !self::enabled()) {
            return;
        }
        $user_id = get_current_user_id();
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only return from Stripe.
        if (isset($_GET['eventora_stripe']) && 'return' === sanitize_key(wp_unslash($_GET['eventora_stripe']))) {
            $status = self::stripe_refresh($user_id);
            if ('active' === $status) {
                update_user_meta($user_id, 'eventora_payout_method', 'stripe');
            }
            wp_safe_redirect(add_query_arg('eventora_saved', 'active' === $status ? 'stripe' : 'stripe_pending', self::dashboard_url()));
            exit;
        }
        // phpcs:enable
        if (!isset($_POST['eventora_payout_action'], $_POST['_eventora_payout_nonce'])) {
            return;
        }
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_eventora_payout_nonce'])), 'eventora_payout_' . $user_id) || !self::show_tab($user_id)) {
            wp_die(esc_html__('Your session expired. Please try again.', 'eventora'));
        }
        $action = sanitize_key(wp_unslash($_POST['eventora_payout_action']));
        $back   = self::dashboard_url();
        if ('stripe_connect' === $action) {
            $url = self::stripe_onboarding_url($user_id);
            if (is_wp_error($url)) {
                wp_safe_redirect(add_query_arg('eventora_error', rawurlencode($url->get_error_message()), $back));
                exit;
            }
            wp_redirect($url); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Stripe onboarding page.
            exit;
        }
        if ('stripe_dashboard' === $action) {
            $account = (string) get_user_meta($user_id, 'eventora_stripe_account', true);
            $link    = '' !== $account ? self::stripe('POST', 'accounts/' . rawurlencode($account) . '/login_links') : new WP_Error('x', '');
            if (!is_wp_error($link) && !empty($link['url'])) {
                wp_redirect((string) $link['url']); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Stripe Express dashboard.
                exit;
            }
            wp_safe_redirect(add_query_arg('eventora_error', rawurlencode(__('Stripe did not open the dashboard. Please try again later.', 'eventora')), $back));
            exit;
        }
        if ('save' === $action) {
            $method = isset($_POST['eventora_payout_method']) ? sanitize_key(wp_unslash($_POST['eventora_payout_method'])) : '';
            if (isset(self::methods()[$method])) {
                update_user_meta($user_id, 'eventora_payout_method', $method);
            }
            if (isset($_POST['eventora_paypal_email'])) {
                $email = sanitize_email(wp_unslash($_POST['eventora_paypal_email']));
                update_user_meta($user_id, 'eventora_paypal_email', is_email($email) ? $email : '');
            }
            if (isset($_POST['eventora_bank_details'])) {
                update_user_meta($user_id, 'eventora_bank_details', sanitize_textarea_field(wp_unslash($_POST['eventora_bank_details'])));
            }
            wp_safe_redirect(add_query_arg('eventora_saved', 'payout', $back));
            exit;
        }
    }

    /**
     * Earnings tab content.
     *
     * @return string
     */
    public static function tab_html()
    {
        $user_id = get_current_user_id();
        $status  = (string) get_user_meta($user_id, 'eventora_stripe_status', true);
        if ('pending' === $status) {
            $status = self::stripe_refresh($user_id);
        }
        return eventora_template_html(
            'dashboard-earnings',
            [
                'summary'  => self::summary($user_id),
                'history'  => self::history($user_id, 30),
                'methods'  => self::methods(),
                'method'   => (string) get_user_meta($user_id, 'eventora_payout_method', true),
                'ready'    => self::user_method($user_id),
                'stripe'   => $status,
                'paypal'   => (string) get_user_meta($user_id, 'eventora_paypal_email', true),
                'bank'     => (string) get_user_meta($user_id, 'eventora_bank_details', true),
                'hold'     => (int) eventora_setting('payout_hold_days', 3),
                'auto'     => (bool) eventora_setting('payout_auto', 0),
                'user_id'  => $user_id,
            ]
        );
    }

    /**
     * Status label.
     *
     * @param string $status Status.
     * @return string
     */
    public static function status_label($status)
    {
        $labels = [
            'processing' => __('Processing', 'eventora'),
            'sent'       => __('Sent, waiting for PayPal', 'eventora'),
            'paid'       => __('Paid', 'eventora'),
            'failed'     => __('Failed', 'eventora'),
        ];
        return $labels[$status] ?? $status;
    }

    /* ------------------------------------------------------------------
     * Admin
     * ------------------------------------------------------------------ */

    /**
     * Payouts screen.
     *
     * @return void
     */
    public static function menu()
    {
        if (!self::enabled()) {
            return;
        }
        add_submenu_page('edit.php?post_type=' . Eventora_Post_Types::EVENT, __('Payouts', 'eventora'), __('Payouts', 'eventora'), 'manage_options', 'eventora-payouts', [__CLASS__, 'admin_page']);
    }

    /**
     * "Pay now" from the admin.
     *
     * @return void
     */
    public static function admin_pay()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to do this.', 'eventora'));
        }
        check_admin_referer('eventora_payout_admin');
        $user_id = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
        $method  = isset($_POST['method']) ? sanitize_key(wp_unslash($_POST['method'])) : '';
        $note    = isset($_POST['note']) ? sanitize_text_field(wp_unslash($_POST['note'])) : '';
        $back    = admin_url('edit.php?post_type=' . Eventora_Post_Types::EVENT . '&page=eventora-payouts');
        $ids     = $user_id ? [$user_id] : self::organizers();
        $done    = 0;
        $errors  = [];
        foreach ($ids as $id) {
            $result = self::pay($id, $user_id ? $method : '', $note);
            if (is_wp_error($result)) {
                if ($user_id) {
                    $errors[] = $result->get_error_message();
                }
            } else {
                $done++;
            }
        }
        wp_safe_redirect(add_query_arg(['eventora_paid' => $done, 'eventora_error' => rawurlencode(implode(' ', $errors))], $back));
        exit;
    }

    /**
     * Admin page.
     *
     * @return void
     */
    public static function admin_page()
    {
        $orgs = self::organizers();
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- notices only.
        $paid  = isset($_GET['eventora_paid']) ? absint($_GET['eventora_paid']) : null;
        $error = isset($_GET['eventora_error']) ? sanitize_text_field(wp_unslash($_GET['eventora_error'])) : '';
        // phpcs:enable
        $site_fees = 0.0;
        foreach (self::history(0, 1000) as $row) {
            if ('paid' === $row->status || 'sent' === $row->status) {
                $site_fees += (float) $row->fee;
            }
        }
        include EVENTORA_DIR . 'templates/admin-payouts.php';
    }

    /**
     * Commission override on the user profile (admins only).
     *
     * @param WP_User $user User.
     * @return void
     */
    public static function user_fields($user)
    {
        if (!self::enabled() || !current_user_can('manage_options')) {
            return;
        }
        $mode = (string) get_user_meta($user->ID, 'eventora_commission_mode', true);
        wp_nonce_field('eventora_user_commission', '_eventora_user_commission');
        ?>
        <h2><?php esc_html_e('Eventora payouts', 'eventora'); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="eventora-commission-mode"><?php esc_html_e('Commission', 'eventora'); ?></label></th>
                <td>
                    <select id="eventora-commission-mode" name="eventora_commission_mode">
                        <option value="site" <?php selected('' === $mode || 'site' === $mode); ?>><?php echo esc_html(sprintf(/* translators: %s: rule */ __('Site setting (%s)', 'eventora'), self::rule_text(['mode' => eventora_setting('commission_mode', 'none'), 'percent' => eventora_setting('commission_percent', 0), 'fixed' => eventora_setting('commission_fixed', 0)]))); ?></option>
                        <option value="none" <?php selected($mode, 'none'); ?>><?php esc_html_e('No commission', 'eventora'); ?></option>
                        <option value="percent" <?php selected($mode, 'percent'); ?>><?php esc_html_e('Percent of each ticket', 'eventora'); ?></option>
                        <option value="fixed" <?php selected($mode, 'fixed'); ?>><?php esc_html_e('Fixed amount per ticket', 'eventora'); ?></option>
                        <option value="both" <?php selected($mode, 'both'); ?>><?php esc_html_e('Percent + fixed amount', 'eventora'); ?></option>
                    </select>
                    <input type="number" step="0.01" min="0" max="100" class="small-text" name="eventora_commission_percent" value="<?php echo esc_attr((string) get_user_meta($user->ID, 'eventora_commission_percent', true)); ?>"> %
                    <input type="number" step="0.01" min="0" class="small-text" name="eventora_commission_fixed" value="<?php echo esc_attr((string) get_user_meta($user->ID, 'eventora_commission_fixed', true)); ?>"> <?php echo esc_html((string) eventora_setting('currency', 'EUR')); ?>
                    <p class="description"><?php esc_html_e('Only for this organizer. Changes apply to tickets that were not paid out yet.', 'eventora'); ?></p>
                </td>
            </tr>
        </table>
        <?php
    }

    /**
     * Save the override.
     *
     * @param int $user_id User.
     * @return void
     */
    public static function save_user_fields($user_id)
    {
        if (!current_user_can('manage_options') || !isset($_POST['_eventora_user_commission']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_eventora_user_commission'])), 'eventora_user_commission')) {
            return;
        }
        $mode = isset($_POST['eventora_commission_mode']) ? sanitize_key(wp_unslash($_POST['eventora_commission_mode'])) : 'site';
        $mode = in_array($mode, ['site', 'none', 'percent', 'fixed', 'both'], true) ? $mode : 'site';
        update_user_meta($user_id, 'eventora_commission_mode', $mode);
        update_user_meta($user_id, 'eventora_commission_percent', isset($_POST['eventora_commission_percent']) ? min(100, max(0, (float) $_POST['eventora_commission_percent'])) : 0);
        update_user_meta($user_id, 'eventora_commission_fixed', isset($_POST['eventora_commission_fixed']) ? max(0, (float) $_POST['eventora_commission_fixed']) : 0);
    }
}
