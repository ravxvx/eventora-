<?php
/**
 * Attendee storage: one row per ticket in {prefix}eventora_attendees.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Attendees
{
    const DB_VERSION = '4';

    /**
     * Table name.
     *
     * @return string
     */
    public static function table()
    {
        global $wpdb;
        return $wpdb->prefix . 'eventora_attendees';
    }

    /**
     * Create or update the table.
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
            event_id bigint(20) unsigned NOT NULL DEFAULT 0,
            booking varchar(40) NOT NULL DEFAULT '',
            code varchar(20) NOT NULL DEFAULT '',
            ticket_id varchar(20) NOT NULL DEFAULT '',
            ticket_name varchar(191) NOT NULL DEFAULT '',
            price decimal(12,2) NOT NULL DEFAULT 0,
            currency varchar(3) NOT NULL DEFAULT '',
            name varchar(191) NOT NULL DEFAULT '',
            email varchar(191) NOT NULL DEFAULT '',
            phone varchar(50) NOT NULL DEFAULT '',
            user_id bigint(20) unsigned NOT NULL DEFAULT 0,
            status varchar(20) NOT NULL DEFAULT 'pending',
            payment varchar(20) NOT NULL DEFAULT 'free',
            order_id bigint(20) unsigned NOT NULL DEFAULT 0,
            optin tinyint(1) NOT NULL DEFAULT 0,
            checked_in datetime DEFAULT NULL,
            checked_out datetime DEFAULT NULL,
            reminder_sent tinyint(1) NOT NULL DEFAULT 0,
            followup_sent tinyint(1) NOT NULL DEFAULT 0,
            seat varchar(20) NOT NULL DEFAULT '',
            list_price decimal(12,2) NOT NULL DEFAULT 0,
            discount decimal(12,2) NOT NULL DEFAULT 0,
            coupon varchar(40) NOT NULL DEFAULT '',
            rating tinyint(1) NOT NULL DEFAULT 0,
            feedback text NULL,
            fee decimal(12,2) NOT NULL DEFAULT 0,
            payout_id bigint(20) unsigned NOT NULL DEFAULT 0,
            payout_back tinyint(1) NOT NULL DEFAULT 0,
            created datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY  (id),
            UNIQUE KEY code (code),
            KEY event_status (event_id,status),
            KEY booking (booking),
            KEY email (email),
            KEY order_id (order_id),
            KEY created (created),
            KEY coupon (coupon),
            KEY payout_id (payout_id)
            ) {$charset};"
        );
        Eventora_Waitlist::install();
        Eventora_Payouts::install();
        update_option('eventora_db_version', self::DB_VERSION);
    }

    /**
     * Install when the table version is behind.
     *
     * @return void
     */
    public static function maybe_install()
    {
        if (get_option('eventora_db_version') !== self::DB_VERSION) {
            self::install();
        }
    }

    /**
     * Status names.
     *
     * @return array
     */
    public static function statuses()
    {
        return [
            'confirmed' => __('Confirmed', 'eventora'),
            'pending'   => __('Awaiting payment', 'eventora'),
            'cancelled' => __('Cancelled', 'eventora'),
        ];
    }

    /**
     * Payment method names.
     *
     * @return array
     */
    public static function payments()
    {
        return [
            'free'        => __('Free', 'eventora'),
            'offline'     => __('Pay later / at the door', 'eventora'),
            'woocommerce' => __('Online (WooCommerce)', 'eventora'),
            'manual'      => __('Added by staff', 'eventora'),
        ];
    }

    /**
     * Random code that is easy to read out (no 0/O, 1/I).
     *
     * @param int $length Length.
     * @return string
     */
    public static function random_code($length = 10)
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code  = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= $chars[wp_rand(0, 31)];
        }
        return $code;
    }

    /**
     * Create one booking with several tickets.
     *
     * @param int   $event_id Event.
     * @param array $buyer    name, email, phone, user_id, optin.
     * @param array $lines    [ticket array, quantity].
     * @param array $meta     status, payment.
     * @return array {booking: token, ids: int[]}
     */
    public static function create_booking($event_id, $buyer, $lines, $meta)
    {
        global $wpdb;
        $booking  = wp_generate_password(32, false, false);
        $ids      = [];
        $currency = (string) eventora_setting('currency', 'EUR');
        foreach ($lines as $line) {
            list($ticket, $qty) = $line;
            for ($i = 0; $i < $qty; $i++) {
                $row = [
                    'event_id'    => (int) $event_id,
                    'booking'     => $booking,
                    'code'        => self::unique_code(),
                    'ticket_id'   => (string) $ticket['id'],
                    'ticket_name' => (string) $ticket['name'],
                    'price'       => (float) $ticket['price'],
                    'list_price'  => (float) ($ticket['list_price'] ?? $ticket['price']),
                    'discount'    => (float) ($ticket['discount'] ?? 0),
                    'coupon'      => (string) ($meta['coupon'] ?? ''),
                    'seat'        => isset($ticket['seats'][$i]) ? (string) $ticket['seats'][$i] : '',
                    'currency'    => $currency,
                    'name'        => (string) $buyer['name'],
                    'email'       => (string) $buyer['email'],
                    'phone'       => (string) ($buyer['phone'] ?? ''),
                    'user_id'     => (int) ($buyer['user_id'] ?? 0),
                    'status'      => (string) $meta['status'],
                    'payment'     => (string) $meta['payment'],
                    'optin'       => empty($buyer['optin']) ? 0 : 1,
                    'created'     => current_time('mysql', true),
                ];
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table.
                if ($wpdb->insert(self::table(), $row)) {
                    $ids[] = (int) $wpdb->insert_id;
                }
            }
        }
        wp_cache_delete('counts_' . $event_id, 'eventora');
        return [
            'booking' => $booking,
            'ids'     => $ids,
        ];
    }

    /**
     * A code that is not used yet.
     *
     * @return string
     */
    private static function unique_code()
    {
        global $wpdb;
        $table = self::table();
        do {
            $code = self::random_code();
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table, fresh check.
            $taken = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE code = %s", $code));
        } while ($taken);
        return $code;
    }

    /**
     * One attendee.
     *
     * @param int $id ID.
     * @return object|null
     */
    public static function get($id)
    {
        global $wpdb;
        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id));
    }

    /**
     * Attendee by ticket code.
     *
     * @param string $code Code (dashes and case ignored).
     * @return object|null
     */
    public static function by_code($code)
    {
        global $wpdb;
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $code));
        if ('' === $code) {
            return null;
        }
        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE code = %s", $code));
    }

    /**
     * Tickets of a booking.
     *
     * @param string $booking Token.
     * @return array
     */
    public static function by_booking($booking)
    {
        global $wpdb;
        $booking = preg_replace('/[^A-Za-z0-9]/', '', (string) $booking);
        if (strlen($booking) < 20) {
            return [];
        }
        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
        return (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE booking = %s ORDER BY id", $booking));
    }

    /**
     * Attendees matching filters.
     *
     * @param array $args event_id, status, search, booking, email, user_id, limit, offset, order.
     * @return array {rows, total}
     */
    public static function query($args)
    {
        global $wpdb;
        $args  = wp_parse_args(
            $args,
            [
                'event_id' => 0,
                'events'   => [],
                'status'   => '',
                'search'   => '',
                'email'    => '',
                'user_id'  => 0,
                'checked'  => '',
                'limit'    => 50,
                'offset'   => 0,
                'order'    => 'id DESC',
            ]
        );
        $where = ['1=1'];
        $vals  = [];
        if ($args['event_id']) {
            $where[] = 'event_id = %d';
            $vals[]  = (int) $args['event_id'];
        }
        if ($args['events']) {
            $ids     = array_map('intval', (array) $args['events']);
            $where[] = 'event_id IN (' . implode(',', array_fill(0, count($ids), '%d')) . ')';
            $vals    = array_merge($vals, $ids);
        }
        if ($args['status']) {
            $where[] = 'status = %s';
            $vals[]  = (string) $args['status'];
        }
        if ('in' === $args['checked']) {
            $where[] = 'checked_in IS NOT NULL AND checked_out IS NULL';
        } elseif ('out' === $args['checked']) {
            $where[] = 'checked_out IS NOT NULL';
        } elseif ('none' === $args['checked']) {
            $where[] = 'checked_in IS NULL';
        }
        if ('' !== $args['email'] || $args['user_id']) {
            $where[] = '(email = %s OR (user_id > 0 AND user_id = %d))';
            $vals[]  = (string) $args['email'];
            $vals[]  = (int) $args['user_id'];
        }
        if ('' !== trim((string) $args['search'])) {
            $like    = '%' . $wpdb->esc_like(trim((string) $args['search'])) . '%';
            $code    = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $args['search']));
            $where[] = '(name LIKE %s OR email LIKE %s OR phone LIKE %s OR code = %s)';
            array_push($vals, $like, $like, $like, $code);
        }
        $orders = [
            'id DESC' => 'id DESC',
            'id ASC'  => 'id ASC',
            'name'    => 'name ASC, id ASC',
        ];
        $order = $orders[$args['order']] ?? 'id DESC';
        $table = self::table();
        $sql_where = implode(' AND ', $where);
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom table; placeholders built above.
        $count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$sql_where}";
        $total     = (int) ($vals ? $wpdb->get_var($wpdb->prepare($count_sql, $vals)) : $wpdb->get_var($count_sql));
        $limit     = max(1, min(5000, (int) $args['limit']));
        $rows_sql  = "SELECT * FROM {$table} WHERE {$sql_where} ORDER BY {$order} LIMIT %d OFFSET %d";
        $rows      = $wpdb->get_results($wpdb->prepare($rows_sql, array_merge($vals, [$limit, max(0, (int) $args['offset'])])));
        // phpcs:enable
        return [
            'rows'  => (array) $rows,
            'total' => $total,
        ];
    }

    /**
     * Places taken and check-in numbers of an event.
     *
     * @param int $event_id Event.
     * @return array confirmed, pending, taken, checked_in, checked_out, by_ticket[ticket_id] (taken).
     */
    public static function counts($event_id)
    {
        global $wpdb;
        $cached = wp_cache_get('counts_' . $event_id, 'eventora');
        if (is_array($cached)) {
            return $cached;
        }
        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table, cached in the object cache.
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT ticket_id, status, COUNT(*) AS n, SUM(checked_in IS NOT NULL AND checked_out IS NULL) AS inside, SUM(checked_out IS NOT NULL) AS left_count FROM {$table} WHERE event_id = %d GROUP BY ticket_id, status", $event_id));
        $out  = [
            'confirmed'   => 0,
            'pending'     => 0,
            'taken'       => 0,
            'checked_in'  => 0,
            'checked_out' => 0,
            'by_ticket'   => [],
        ];
        foreach ($rows as $row) {
            if ('cancelled' === $row->status) {
                continue;
            }
            $n = (int) $row->n;
            if ('confirmed' === $row->status) {
                $out['confirmed']   += $n;
                $out['checked_in']  += (int) $row->inside;
                $out['checked_out'] += (int) $row->left_count;
            } else {
                $out['pending'] += $n;
            }
            $out['taken'] += $n;
            $out['by_ticket'][$row->ticket_id] = ($out['by_ticket'][$row->ticket_id] ?? 0) + $n;
        }
        wp_cache_set('counts_' . $event_id, $out, 'eventora', 60);
        return $out;
    }

    /**
     * Update attendees.
     *
     * @param int[] $ids    IDs.
     * @param array $fields Column => value.
     * @return int Rows changed.
     */
    public static function update($ids, $fields)
    {
        global $wpdb;
        $changed = 0;
        foreach ((array) $ids as $id) {
            $row = self::get($id);
            if (!$row) {
                continue;
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
            if (false !== $wpdb->update(self::table(), $fields, ['id' => (int) $id])) {
                $changed++;
                wp_cache_delete('counts_' . $row->event_id, 'eventora');
            }
        }
        return $changed;
    }

    /**
     * Change status and fire hooks (emails listen to these).
     *
     * @param int[]  $ids    IDs.
     * @param string $status confirmed|pending|cancelled.
     * @return int
     */
    public static function set_status($ids, $status)
    {
        $by_booking = [];
        $changed    = 0;
        foreach ((array) $ids as $id) {
            $row = self::get($id);
            if (!$row || $row->status === $status) {
                continue;
            }
            self::update([$id], ['status' => $status]);
            $changed++;
            $by_booking[$row->booking][] = (int) $id;
        }
        foreach ($by_booking as $booking => $changed_ids) {
            /**
             * Attendees of a booking changed status.
             *
             * @param string $booking     Booking token.
             * @param string $status      New status.
             * @param int[]  $changed_ids Attendee IDs.
             */
            do_action('eventora_booking_status', $booking, $status, $changed_ids);
        }
        return $changed;
    }

    /**
     * Delete attendees.
     *
     * @param int[] $ids IDs.
     * @return int
     */
    public static function delete($ids)
    {
        global $wpdb;
        $n = 0;
        foreach ((array) $ids as $id) {
            $row = self::get($id);
            if (!$row) {
                continue;
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
            $n += (int) $wpdb->delete(self::table(), ['id' => (int) $id]);
            wp_cache_delete('counts_' . $row->event_id, 'eventora');
        }
        return $n;
    }

    /**
     * Does an event have any attendees (any status)?
     *
     * @param int $event_id Event.
     * @return bool
     */
    public static function event_has_any($event_id)
    {
        global $wpdb;
        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
        return (bool) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE event_id = %d LIMIT 1", $event_id));
    }

    /**
     * Check in, check out or reset one attendee.
     *
     * @param int    $id Attendee.
     * @param string $op in|out|reset.
     * @return object|null Updated row.
     */
    public static function check($id, $op)
    {
        $now = current_time('mysql', true);
        if ('in' === $op) {
            $fields = [
                'checked_in'  => $now,
                'checked_out' => null,
            ];
        } elseif ('out' === $op) {
            $row    = self::get($id);
            $fields = [
                'checked_in'  => ($row && $row->checked_in) ? $row->checked_in : $now,
                'checked_out' => $now,
            ];
        } else {
            $fields = [
                'checked_in'  => null,
                'checked_out' => null,
            ];
        }
        self::update([$id], $fields);
        $row = self::get($id);
        if ($row) {
            do_action('eventora_attendee_checked', $row, $op);
        }
        return $row;
    }

    /**
     * Where is the attendee: none|in|out.
     *
     * @param object $row Attendee.
     * @return string
     */
    public static function presence($row)
    {
        if ($row->checked_out) {
            return 'out';
        }
        return $row->checked_in ? 'in' : 'none';
    }

    /**
     * Local time of a GMT datetime column.
     *
     * @param string|null $gmt     GMT datetime.
     * @param string      $format  Format.
     * @return string
     */
    public static function local_time($gmt, $format = '')
    {
        if (!$gmt) {
            return '';
        }
        $ts = strtotime($gmt . ' UTC');
        return $ts ? wp_date($format ? $format : get_option('time_format'), $ts) : '';
    }

    /**
     * Ticket code shown to people: ABCDE-FGHJK.
     *
     * @param string $code Code.
     * @return string
     */
    public static function pretty_code($code)
    {
        return strlen($code) > 5 ? substr($code, 0, 5) . '-' . substr($code, 5) : $code;
    }

    /**
     * The address in the QR code: opens the check-in app for staff.
     *
     * @param string $code Code.
     * @return string
     */
    public static function checkin_url($code)
    {
        return add_query_arg('eventora_checkin', rawurlencode($code), home_url('/'));
    }

    /**
     * Page that shows the tickets of a booking.
     *
     * @param string $booking Token.
     * @param int    $event_id Event.
     * @return string
     */
    public static function booking_url($booking, $event_id)
    {
        $link = get_permalink($event_id);
        return add_query_arg('eventora_booking', rawurlencode($booking), $link ? $link : home_url('/'));
    }

    /**
     * Money text in the site currency.
     *
     * @param float  $amount   Amount.
     * @param string $currency Currency.
     * @return string
     */
    public static function money($amount, $currency = '')
    {
        $currency = $currency ? $currency : (string) eventora_setting('currency', 'EUR');
        $symbols  = [
            'EUR' => '€',
            'USD' => '$',
            'GBP' => '£',
            'PLN' => 'zł',
            'CHF' => 'CHF',
            'SEK' => 'kr',
            'NOK' => 'kr',
            'DKK' => 'kr',
            'CZK' => 'Kč',
            'JPY' => '¥',
            'AUD' => 'A$',
            'CAD' => 'C$',
        ];
        $amount = (float) $amount;
        $text   = number_format_i18n($amount, (floor($amount) == $amount) ? 0 : 2); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- float comparison.
        $symbol = $symbols[$currency] ?? $currency;
        return in_array($currency, ['PLN', 'SEK', 'NOK', 'DKK', 'CZK', 'CHF'], true) ? $text . ' ' . $symbol : $symbol . $text;
    }
}
