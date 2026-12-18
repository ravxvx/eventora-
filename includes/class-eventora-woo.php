<?php
/**
 * Optional online payment through WooCommerce: tickets go to the cart as a
 * hidden "Event ticket" product, the order status confirms or cancels them.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Woo
{
    const OPTION = 'eventora_wc_product';

    /**
     * Is WooCommerce active?
     *
     * @return bool
     */
    public static function available()
    {
        return class_exists('WooCommerce') && function_exists('WC');
    }

    /**
     * Hooks (only when WooCommerce is active).
     *
     * @return void
     */
    public static function init()
    {
        if (!self::available()) {
            return;
        }
        add_action('woocommerce_before_calculate_totals', [__CLASS__, 'prices'], 20);
        add_filter('woocommerce_cart_item_name', [__CLASS__, 'cart_name'], 10, 2);
        add_filter('woocommerce_get_item_data', [__CLASS__, 'cart_data'], 10, 2);
        add_filter('woocommerce_cart_item_quantity', [__CLASS__, 'cart_quantity'], 10, 3);
        add_filter('woocommerce_store_api_product_quantity_editable', [__CLASS__, 'store_api_editable'], 10, 3);
        add_action('woocommerce_checkout_create_order_line_item', [__CLASS__, 'line_item'], 10, 4);
        add_action('woocommerce_order_status_changed', [__CLASS__, 'order_status'], 10, 4);
        add_action('woocommerce_remove_cart_item', [__CLASS__, 'removed'], 10, 2);
        add_action('woocommerce_check_cart_items', [__CLASS__, 'check_cart']);
        add_action('woocommerce_order_details_after_order_table', [__CLASS__, 'order_links']);
        add_filter('woocommerce_order_item_display_meta_key', [__CLASS__, 'meta_label'], 10, 2);
        add_action('woocommerce_order_refunded', [__CLASS__, 'refunded'], 10, 2);
        add_filter('woocommerce_payment_complete_order_status', [__CLASS__, 'autocomplete'], 10, 3);
        add_filter('woocommerce_cod_process_payment_order_status', [__CLASS__, 'autocomplete_cod'], 10, 2);
        // Confirm tickets before WooCommerce sends the order emails (they run on the from_to hooks).
        add_action('woocommerce_order_status_processing', [__CLASS__, 'early_confirm'], 5, 2);
        add_action('woocommerce_order_status_completed', [__CLASS__, 'early_confirm'], 5, 2);
        // Settings are read inside the callbacks (translations are not loaded yet here).
        add_filter('woocommerce_get_query_vars', [__CLASS__, 'query_vars']);
        add_filter('woocommerce_account_menu_items', [__CLASS__, 'account_menu']);
        add_action('woocommerce_account_' . self::ENDPOINT . '_endpoint', [__CLASS__, 'account_page']);
        add_filter('woocommerce_endpoint_' . self::ENDPOINT . '_title', [__CLASS__, 'account_title']);
        add_action('woocommerce_email_after_order_table', [__CLASS__, 'email_tickets'], 10, 4);
        add_filter('woocommerce_email_attachments', [__CLASS__, 'email_attachments'], 10, 4);
        add_action('add_meta_boxes', [__CLASS__, 'order_box']);
    }

    const ENDPOINT = 'event-tickets';

    /**
     * Temporary PDF files to delete after the request.
     *
     * @var array
     */
    private static $tmp = [];

    /**
     * The hidden product used for all tickets.
     *
     * @return int
     */
    public static function product_id()
    {
        $id      = (int) get_option(self::OPTION);
        $product = $id ? wc_get_product($id) : null;
        if ($product && 'trash' !== $product->get_status()) {
            return $id;
        }
        $product = new WC_Product_Simple();
        $product->set_name(__('Event ticket', 'eventora'));
        $product->set_status('publish');
        $product->set_catalog_visibility('hidden');
        $product->set_virtual(true);
        $product->set_regular_price('0');
        $product->set_reviews_allowed(false);
        $product->set_description(__('Used by Eventora for event tickets. Do not delete.', 'eventora'));
        $id = (int) $product->save();
        update_option(self::OPTION, $id, false);
        return $id;
    }

    /**
     * Put a booking in the cart.
     *
     * @param string $booking Token.
     * @return string Checkout URL or '' on failure.
     */
    public static function add_booking_to_cart($booking)
    {
        if (!self::available()) {
            return '';
        }
        if (null === WC()->cart && function_exists('wc_load_cart')) {
            wc_load_cart();
        }
        if (!WC()->cart) {
            return '';
        }
        $rows   = Eventora_Attendees::by_booking($booking);
        $groups = [];
        foreach ($rows as $row) {
            $groups[$row->ticket_id][] = $row;
        }
        $product = self::product_id();
        $added   = 0;
        foreach ($groups as $ticket_id => $group) {
            $key = WC()->cart->add_to_cart(
                $product,
                count($group),
                0,
                [],
                [
                    'eventora' => [
                        'booking'     => $booking,
                        'event_id'    => (int) $group[0]->event_id,
                        'ticket_id'   => (string) $ticket_id,
                        'ticket_name' => $group[0]->ticket_name,
                        'price'       => (float) $group[0]->price,
                        'ids'         => array_map('intval', wp_list_pluck($group, 'id')),
                    ],
                ]
            );
            if ($key) {
                $added++;
            }
        }
        return $added ? wc_get_checkout_url() : '';
    }

    /**
     * Ticket prices in the cart.
     *
     * @param WC_Cart $cart Cart.
     * @return void
     */
    public static function prices($cart)
    {
        foreach ($cart->get_cart() as $item) {
            if (!empty($item['eventora']['ids'])) {
                $item['data']->set_price((float) $item['eventora']['price']);
            }
        }
    }

    /**
     * "Event title – Ticket" as the cart item name.
     *
     * @param string $name Name.
     * @param array  $item Cart item.
     * @return string
     */
    public static function cart_name($name, $item)
    {
        if (empty($item['eventora'])) {
            return $name;
        }
        return esc_html(get_the_title((int) $item['eventora']['event_id']) . ' – ' . $item['eventora']['ticket_name']);
    }

    /**
     * Event date under the cart item.
     *
     * @param array $data Item data.
     * @param array $item Cart item.
     * @return array
     */
    public static function cart_data($data, $item)
    {
        if (empty($item['eventora'])) {
            return $data;
        }
        $post  = get_post((int) $item['eventora']['event_id']);
        $event = $post ? eventora_event($post) : null;
        if ($event) {
            $data[] = [
                'key'   => __('Event', 'eventora'),
                'value' => get_the_title($post),
            ];
            $data[] = [
                'key'   => __('Date', 'eventora'),
                'value' => $event->date_text(),
            ];
        }
        return $data;
    }

    /**
     * The number of tickets is fixed in the cart.
     *
     * @param string $html Quantity HTML.
     * @param string $key  Cart item key.
     * @param array  $item Cart item.
     * @return string
     */
    public static function cart_quantity($html, $key, $item = [])
    {
        if (empty($item['eventora'])) {
            return $html;
        }
        return (string) (int) $item['quantity'];
    }

    /**
     * Same for the block cart.
     *
     * @param bool       $editable Editable.
     * @param WC_Product $product  Product.
     * @param array      $item     Cart item.
     * @return bool
     */
    public static function store_api_editable($editable, $product, $item)
    {
        return empty($item['eventora']) ? $editable : false;
    }

    /**
     * Copy the booking onto the order line.
     *
     * @param WC_Order_Item_Product $line   Line.
     * @param string                $key    Cart key.
     * @param array                 $values Cart item.
     * @param WC_Order              $order  Order.
     * @return void
     */
    public static function line_item($line, $key, $values, $order)
    {
        if (empty($values['eventora'])) {
            return;
        }
        $data = $values['eventora'];
        $post = get_post((int) $data['event_id']);
        $line->set_name(($post ? get_the_title($post) : '') . ' – ' . $data['ticket_name']);
        $line->add_meta_data('_eventora_booking', $data['booking'], true);
        $line->add_meta_data('_eventora_event_id', (int) $data['event_id'], true);
        $line->add_meta_data('_eventora_ids', implode(',', array_map('intval', $data['ids'])), true);
        $event = $post ? eventora_event($post) : null;
        if ($event) {
            $line->add_meta_data('eventora_date', $event->date_text(), true);
        }
    }

    /**
     * Readable label for our visible line meta.
     *
     * @param string $key  Key.
     * @param object $meta Meta.
     * @return string
     */
    public static function meta_label($key, $meta)
    {
        return 'eventora_date' === $key ? __('Date', 'eventora') : $key;
    }

    /**
     * Bookings in an order: token => attendee IDs.
     *
     * @param WC_Order $order Order.
     * @return array
     */
    private static function order_bookings($order)
    {
        $out = [];
        foreach ($order->get_items() as $line) {
            $booking = (string) $line->get_meta('_eventora_booking');
            if ('' === $booking) {
                continue;
            }
            $ids = array_filter(array_map('intval', explode(',', (string) $line->get_meta('_eventora_ids'))));
            $out[$booking] = array_merge($out[$booking] ?? [], $ids);
        }
        return $out;
    }

    /**
     * Paid → confirmed; cancelled / refunded / failed → cancelled.
     *
     * @param int      $order_id Order.
     * @param string   $from     Old status.
     * @param string   $to       New status.
     * @param WC_Order $order    Order.
     * @return void
     */
    public static function order_status($order_id, $from, $to, $order)
    {
        if (!$order instanceof WC_Order) {
            $order = wc_get_order($order_id);
        }
        if (!$order) {
            return;
        }
        if (in_array($to, ['processing', 'completed'], true)) {
            self::sync_discounts($order);
        }
        foreach (self::order_bookings($order) as $booking => $ids) {
            Eventora_Attendees::update($ids, ['order_id' => (int) $order_id]);
            if (in_array($to, ['processing', 'completed'], true)) {
                $pending = [];
                foreach ($ids as $id) {
                    $row = Eventora_Attendees::get($id);
                    // Expired holds are taken back when the money arrives.
                    if ($row && 'confirmed' !== $row->status) {
                        $pending[] = $id;
                    }
                }
                Eventora_Attendees::set_status($pending, 'confirmed');
            } elseif (in_array($to, ['cancelled', 'refunded', 'failed'], true)) {
                Eventora_Attendees::set_status($ids, 'cancelled');
            }
        }
    }

    /**
     * Ticket removed from the cart: free the places.
     *
     * @param string  $key  Cart item key.
     * @param WC_Cart $cart Cart.
     * @return void
     */
    public static function removed($key, $cart)
    {
        $item = $cart->cart_contents[$key] ?? null;
        if (empty($item['eventora']['ids'])) {
            return;
        }
        $free = [];
        foreach ($item['eventora']['ids'] as $id) {
            $row = Eventora_Attendees::get($id);
            if ($row && 'pending' === $row->status && !(int) $row->order_id) {
                $free[] = (int) $id;
            }
        }
        Eventora_Attendees::update($free, ['status' => 'cancelled']);
    }

    /**
     * Drop expired reservations from the cart.
     *
     * @return void
     */
    public static function check_cart()
    {
        foreach (WC()->cart->get_cart() as $key => $item) {
            if (empty($item['eventora']['ids'])) {
                continue;
            }
            foreach ($item['eventora']['ids'] as $id) {
                $row = Eventora_Attendees::get($id);
                if (!$row || 'cancelled' === $row->status) {
                    WC()->cart->remove_cart_item($key);
                    wc_add_notice(__('Your ticket reservation expired. Please book again.', 'eventora'), 'error');
                    break;
                }
            }
        }
    }

    /**
     * Ticket links on the order page.
     *
     * @param WC_Order $order Order.
     * @return void
     */
    public static function order_links($order)
    {
        $bookings = self::order_bookings($order);
        if (!$bookings) {
            return;
        }
        echo '<section class="eventora-order-tickets"><h2>' . esc_html__('Your tickets', 'eventora') . '</h2><ul>';
        foreach (array_keys($bookings) as $booking) {
            $rows = Eventora_Attendees::by_booking($booking);
            if (!$rows) {
                continue;
            }
            echo '<li><a href="' . esc_url(Eventora_Attendees::booking_url($booking, (int) $rows[0]->event_id) . '#eventora-booking') . '">' . esc_html(get_the_title((int) $rows[0]->event_id)) . '</a></li>';
        }
        echo '</ul></section>';
    }

    /**
     * Free places held for online payment that never turned into an order.
     *
     * @return int
     */
    public static function release_stale()
    {
        global $wpdb;
        $hours  = max(1, (int) eventora_setting('reg_hold_hours', 2));
        $before = gmdate('Y-m-d H:i:s', time() - $hours * HOUR_IN_SECONDS);
        $table  = Eventora_Attendees::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table, cron.
        $ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$table} WHERE status = 'pending' AND payment = 'woocommerce' AND order_id = 0 AND created < %s LIMIT 500", $before));
        return Eventora_Attendees::update(array_map('intval', $ids), ['status' => 'cancelled']);
    }

    /* ------------------------------------------------------------------
     * Coupons, refunds, order status
     * ------------------------------------------------------------------ */

    /**
     * Save WooCommerce coupon discounts on the tickets (once per line).
     *
     * @param WC_Order $order Order.
     * @return void
     */
    public static function sync_discounts($order)
    {
        $codes = implode(', ', array_map('strtoupper', $order->get_coupon_codes()));
        foreach ($order->get_items() as $line) {
            if ('' === (string) $line->get_meta('_eventora_booking') || $line->get_meta('_eventora_synced')) {
                continue;
            }
            $ids = array_filter(array_map('intval', explode(',', (string) $line->get_meta('_eventora_ids'))));
            $qty = count($ids);
            $off = (float) $line->get_subtotal() - (float) $line->get_total();
            if ($qty && $off > 0.001) {
                $each = round($off / $qty, 2);
                foreach ($ids as $id) {
                    $row = Eventora_Attendees::get($id);
                    if (!$row) {
                        continue;
                    }
                    $coupon = trim(implode(', ', array_filter([(string) $row->coupon, $codes])), ', ');
                    Eventora_Attendees::update(
                        [$id],
                        [
                            'price'      => max(0, round((float) $row->price - $each, 2)),
                            'discount'   => round((float) $row->discount + $each, 2),
                            'list_price' => (float) $row->list_price > 0 ? (float) $row->list_price : (float) $row->price,
                            'coupon'     => substr($coupon, 0, 60),
                        ]
                    );
                }
            }
            $line->update_meta_data('_eventora_synced', 1);
            $line->save();
        }
    }

    /**
     * Partial refund: cancel as many tickets as were refunded on each line.
     *
     * @param int $order_id  Order.
     * @param int $refund_id Refund.
     * @return void
     */
    public static function refunded($order_id, $refund_id)
    {
        $order  = wc_get_order($order_id);
        $refund = wc_get_order($refund_id);
        if (!$order || !$refund) {
            return;
        }
        foreach ($refund->get_items() as $item) {
            $line_id = (int) $item->get_meta('_refunded_item_id');
            $qty     = (int) abs($item->get_quantity());
            $line    = $line_id ? $order->get_item($line_id) : null;
            if (!$line || $qty < 1 || '' === (string) $line->get_meta('_eventora_booking')) {
                continue;
            }
            $ids    = array_reverse(array_filter(array_map('intval', explode(',', (string) $line->get_meta('_eventora_ids')))));
            $cancel = [];
            foreach ($ids as $id) {
                $row = Eventora_Attendees::get($id);
                // Tickets already used at the door are kept.
                if ($row && 'cancelled' !== $row->status && empty($row->checked_in)) {
                    $cancel[] = $id;
                }
                if (count($cancel) >= $qty) {
                    break;
                }
            }
            if ($cancel) {
                Eventora_Attendees::set_status($cancel, 'cancelled');
                $order->add_order_note(
                    sprintf(
                        /* translators: %s: ticket codes */
                        __('Eventora: tickets cancelled after the refund: %s', 'eventora'),
                        implode(', ', array_map(static function ($id) {
                            $row = Eventora_Attendees::get($id);
                            return $row ? Eventora_Attendees::pretty_code($row->code) : (string) $id;
                        }, $cancel))
                    )
                );
            }
        }
    }

    /**
     * Confirm tickets as soon as the order is paid.
     *
     * @param int      $order_id Order.
     * @param WC_Order $order    Order.
     * @return void
     */
    public static function early_confirm($order_id, $order = null)
    {
        $order = $order instanceof WC_Order ? $order : wc_get_order($order_id);
        if ($order) {
            self::order_status($order_id, '', $order->get_status(), $order);
        }
    }

    /**
     * Cash on delivery: same rule as paid orders.
     *
     * @param string   $status Status.
     * @param WC_Order $order  Order.
     * @return string
     */
    public static function autocomplete_cod($status, $order = null)
    {
        return $order instanceof WC_Order ? self::autocomplete($status, $order->get_id(), $order) : $status;
    }

    /**
     * Paid orders that hold only tickets go straight to Completed.
     *
     * @param string   $status   Status.
     * @param int      $order_id Order.
     * @param WC_Order $order    Order.
     * @return string
     */
    public static function autocomplete($status, $order_id, $order = null)
    {
        if (!eventora_setting('woo_autocomplete', 1) || 'processing' !== $status) {
            return $status;
        }
        $order = $order instanceof WC_Order ? $order : wc_get_order($order_id);
        if (!$order || !$order->get_items()) {
            return $status;
        }
        foreach ($order->get_items() as $line) {
            if ('' === (string) $line->get_meta('_eventora_booking')) {
                return $status;
            }
        }
        return 'completed';
    }

    /* ------------------------------------------------------------------
     * My account
     * ------------------------------------------------------------------ */

    /**
     * Register the endpoint with WooCommerce.
     *
     * @param array $vars Query vars.
     * @return array
     */
    public static function query_vars($vars)
    {
        if (!eventora_setting('woo_account_tab', 1)) {
            return $vars;
        }
        $vars[self::ENDPOINT] = self::ENDPOINT;
        return $vars;
    }

    /**
     * Menu item after Orders.
     *
     * @param array $items Items.
     * @return array
     */
    public static function account_menu($items)
    {
        if (!eventora_setting('woo_account_tab', 1)) {
            return $items;
        }
        $out = [];
        foreach ($items as $key => $label) {
            $out[$key] = $label;
            if ('orders' === $key) {
                $out[self::ENDPOINT] = __('Event tickets', 'eventora');
            }
        }
        if (!isset($out[self::ENDPOINT])) {
            $out = array_slice($out, 0, 1, true) + [self::ENDPOINT => __('Event tickets', 'eventora')] + array_slice($out, 1, null, true);
        }
        return $out;
    }

    /**
     * Endpoint title.
     *
     * @return string
     */
    public static function account_title()
    {
        return __('Event tickets', 'eventora');
    }

    /**
     * Endpoint content.
     *
     * @return void
     */
    public static function account_page()
    {
        echo Eventora_Registration::my_tickets_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the template.
    }

    /* ------------------------------------------------------------------
     * Emails
     * ------------------------------------------------------------------ */

    /**
     * Confirmed ticket rows of an order, grouped by booking.
     *
     * @param WC_Order $order Order.
     * @return array booking => rows
     */
    private static function confirmed_rows($order)
    {
        $out = [];
        foreach (self::order_bookings($order) as $booking => $ids) {
            $rows = array_values(
                array_filter(
                    Eventora_Attendees::by_booking($booking),
                    static function ($r) use ($ids) {
                        return 'confirmed' === $r->status && in_array((int) $r->id, $ids, true);
                    }
                )
            );
            if ($rows) {
                $out[$booking] = $rows;
            }
        }
        return $out;
    }

    /**
     * Is this a customer email about a paid order?
     *
     * @param object $email Email.
     * @return bool
     */
    private static function ticket_email($email)
    {
        return is_object($email) && isset($email->id) && in_array($email->id, ['customer_processing_order', 'customer_completed_order', 'customer_invoice'], true);
    }

    /**
     * Ticket list in the order email.
     *
     * @param WC_Order $order         Order.
     * @param bool     $sent_to_admin Admin copy.
     * @param bool     $plain_text    Plain text.
     * @param object   $email         Email.
     * @return void
     */
    public static function email_tickets($order, $sent_to_admin = false, $plain_text = false, $email = null)
    {
        if ($sent_to_admin || !$order instanceof WC_Order || !self::ticket_email($email) || !eventora_setting('woo_email_tickets', 1)) {
            return;
        }
        $groups = self::confirmed_rows($order);
        if (!$groups) {
            return;
        }
        if ($plain_text) {
            echo "\n" . esc_html(strtoupper(__('Your tickets', 'eventora'))) . "\n\n";
            foreach ($groups as $booking => $rows) {
                echo esc_html(wp_specialchars_decode(get_the_title((int) $rows[0]->event_id), ENT_QUOTES)) . "\n";
                foreach ($rows as $row) {
                    echo '- ' . esc_html($row->ticket_name . ($row->seat ? ' · ' . $row->seat : '') . ' · ' . Eventora_Attendees::pretty_code($row->code)) . "\n";
                }
                echo esc_url_raw(Eventora_Attendees::booking_url($booking, (int) $rows[0]->event_id)) . "\n\n";
            }
            return;
        }
        echo '<h2>' . esc_html__('Your tickets', 'eventora') . '</h2>';
        foreach ($groups as $booking => $rows) {
            $post  = get_post((int) $rows[0]->event_id);
            $event = $post ? eventora_event($post) : null;
            if (!$event) {
                continue;
            }
            echo '<div style="margin:0 0 16px;padding:12px 14px;border:1px solid #e5e5e5;border-radius:8px">';
            echo '<p style="margin:0 0 4px"><strong>' . esc_html(get_the_title($post)) . '</strong><br>' . esc_html($event->date_text()) . ($event->place_text() ? '<br>' . esc_html($event->place_text()) : '') . '</p>';
            echo '<ul style="margin:8px 0;padding-left:18px">';
            foreach ($rows as $row) {
                echo '<li>' . esc_html($row->ticket_name);
                if (!empty($row->seat)) {
                    /* translators: %s: seat */
                    echo ' · <strong>' . esc_html(sprintf(__('Seat %s', 'eventora'), $row->seat)) . '</strong>';
                }
                echo ' · <span style="font-family:monospace;letter-spacing:1px">' . esc_html(Eventora_Attendees::pretty_code($row->code)) . '</span></li>';
            }
            echo '</ul>';
            echo '<p style="margin:0"><a href="' . esc_url(Eventora_Attendees::booking_url($booking, $event->id)) . '">' . esc_html__('Show tickets with QR codes', 'eventora') . '</a>';
            if (eventora_setting('pdf_tickets_email', 1)) {
                echo ' · <a href="' . esc_url(Eventora_Tickets_PDF::tickets_url($booking)) . '">' . esc_html__('Download PDF', 'eventora') . '</a>';
            }
            $online = Eventora_Notifications::join_url($event->id);
            if ($online) {
                echo ' · <a href="' . esc_url($online) . '">' . esc_html__('Join online', 'eventora') . '</a>';
            }
            echo '</p>';
            $wallet = Eventora_Wallet::buttons_html($rows, $event);
            if ('' !== $wallet) {
                echo '<p style="margin:8px 0 0">' . wp_kses_post(str_replace('class="eventora-button', 'style="display:inline-block;margin:0 8px 0 0;padding:6px 12px;border-radius:6px;background:#111;color:#fff;text-decoration:none" class="eventora-button', $wallet)) . '</p>';
            }
            echo '</div>';
        }
    }

    /**
     * PDF tickets attached to the customer's order email.
     *
     * @param array  $attachments Files.
     * @param string $id          Email ID.
     * @param mixed  $order       Order.
     * @param object $email       Email.
     * @return array
     */
    public static function email_attachments($attachments, $id, $order = null, $email = null)
    {
        if (!$order instanceof WC_Order || !in_array($id, ['customer_processing_order', 'customer_completed_order', 'customer_invoice'], true) || !eventora_setting('pdf_tickets_email', 1) || !eventora_setting('woo_email_tickets', 1)) {
            return $attachments;
        }
        foreach (self::confirmed_rows($order) as $rows) {
            $post  = get_post((int) $rows[0]->event_id);
            $event = $post ? eventora_event($post) : null;
            $pdf   = $event ? Eventora_Tickets_PDF::tickets_pdf($rows, $event) : '';
            if ('' === $pdf) {
                continue;
            }
            $dir = trailingslashit(get_temp_dir()) . 'eventora-' . wp_generate_password(12, false, false);
            if (!wp_mkdir_p($dir)) {
                continue;
            }
            $file = $dir . '/' . sanitize_file_name($post->post_name . '-tickets.pdf');
            file_put_contents($file, $pdf); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- temporary attachment.
            $attachments[] = $file;
            if (!self::$tmp) {
                add_action('shutdown', [__CLASS__, 'cleanup']);
            }
            self::$tmp[] = $file;
        }
        return $attachments;
    }

    /**
     * Delete temporary PDF files.
     *
     * @return void
     */
    public static function cleanup()
    {
        foreach (self::$tmp as $file) {
            wp_delete_file($file);
            @rmdir(dirname($file)); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- empty temp folder.
        }
        self::$tmp = [];
    }

    /* ------------------------------------------------------------------
     * Order screen
     * ------------------------------------------------------------------ */

    /**
     * Tickets box on the order screen (HPOS and legacy).
     *
     * @return void
     */
    public static function order_box()
    {
        if (!eventora_setting('woo_admin_box', 1)) {
            return;
        }
        $screens = ['shop_order'];
        if (function_exists('wc_get_page_screen_id')) {
            $screens[] = wc_get_page_screen_id('shop-order');
        }
        foreach (array_unique($screens) as $screen) {
            add_meta_box('eventora-order-tickets', __('Event tickets', 'eventora'), [__CLASS__, 'order_box_html'], $screen, 'normal', 'default');
        }
    }

    /**
     * Box content.
     *
     * @param mixed $post_or_order Post or order.
     * @return void
     */
    public static function order_box_html($post_or_order)
    {
        $order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order($post_or_order instanceof WP_Post ? $post_or_order->ID : 0);
        $all   = $order ? self::order_bookings($order) : [];
        if (!$all) {
            echo '<p class="description">' . esc_html__('This order has no event tickets.', 'eventora') . '</p>';
            return;
        }
        $statuses = Eventora_Attendees::statuses();
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__('Event', 'eventora') . '</th><th>' . esc_html__('Ticket', 'eventora') . '</th><th>' . esc_html__('Code', 'eventora') . '</th><th>' . esc_html__('Status', 'eventora') . '</th><th>' . esc_html__('Check-in', 'eventora') . '</th></tr></thead><tbody>';
        foreach ($all as $ids) {
            foreach ($ids as $id) {
                $row = Eventora_Attendees::get($id);
                if (!$row) {
                    continue;
                }
                echo '<tr><td>' . esc_html(get_the_title((int) $row->event_id)) . '</td><td>' . esc_html($row->ticket_name . ($row->seat ? ' · ' . $row->seat : '')) . '</td><td><code>' . esc_html(Eventora_Attendees::pretty_code($row->code)) . '</code></td><td>' . esc_html($statuses[$row->status] ?? $row->status) . '</td><td>' . esc_html($row->checked_in ? Eventora_Attendees::local_time($row->checked_in, 'Y-m-d H:i') : '—') . '</td></tr>';
            }
        }
        echo '</tbody></table>';
        $first = Eventora_Attendees::get((int) current(current($all)));
        if ($first) {
            echo '<p><a class="button" href="' . esc_url(admin_url('edit.php?post_type=' . Eventora_Post_Types::EVENT . '&page=eventora-attendees&event_id=' . (int) $first->event_id)) . '">' . esc_html__('Open in Attendees', 'eventora') . '</a></p>';
        }
    }
}
