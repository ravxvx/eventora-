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
    }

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
}
