<?php
/**
 * Personal data export and erase (Tools → Export / Erase Personal Data)
 * and a suggested privacy policy text.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Privacy
{
    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_filter('wp_privacy_personal_data_exporters', [__CLASS__, 'exporters']);
        add_filter('wp_privacy_personal_data_erasers', [__CLASS__, 'erasers']);
        add_action('admin_init', [__CLASS__, 'policy']);
    }

    /**
     * Register the exporter.
     *
     * @param array $list Exporters.
     * @return array
     */
    public static function exporters($list)
    {
        $list['eventora'] = [
            'exporter_friendly_name' => __('Eventora bookings', 'eventora'),
            'callback'               => [__CLASS__, 'export'],
        ];
        return $list;
    }

    /**
     * Register the eraser.
     *
     * @param array $list Erasers.
     * @return array
     */
    public static function erasers($list)
    {
        $list['eventora'] = [
            'eraser_friendly_name' => __('Eventora bookings', 'eventora'),
            'callback'             => [__CLASS__, 'erase'],
        ];
        return $list;
    }

    /**
     * Export bookings of an email address.
     *
     * @param string $email Email.
     * @param int    $page  Page.
     * @return array
     */
    public static function export($email, $page = 1)
    {
        $per    = 100;
        $result = Eventora_Attendees::query(
            [
                'email'  => $email,
                'limit'  => $per,
                'offset' => ($page - 1) * $per,
                'order'  => 'id ASC',
            ]
        );
        $items = [];
        foreach ($result['rows'] as $row) {
            $items[] = [
                'group_id'    => 'eventora-bookings',
                'group_label' => __('Event bookings', 'eventora'),
                'item_id'     => 'eventora-attendee-' . $row->id,
                'data'        => [
                    ['name' => __('Event', 'eventora'), 'value' => get_the_title((int) $row->event_id)],
                    ['name' => __('Name', 'eventora'), 'value' => $row->name],
                    ['name' => __('Email', 'eventora'), 'value' => $row->email],
                    ['name' => __('Phone', 'eventora'), 'value' => $row->phone],
                    ['name' => __('Ticket', 'eventora'), 'value' => $row->ticket_name],
                    ['name' => __('Status', 'eventora'), 'value' => $row->status],
                    ['name' => __('Booked (UTC)', 'eventora'), 'value' => $row->created],
                    ['name' => __('Checked in (UTC)', 'eventora'), 'value' => (string) $row->checked_in],
                    ['name' => __('Seat', 'eventora'), 'value' => isset($row->seat) ? (string) $row->seat : ''],
                    ['name' => __('Discount code', 'eventora'), 'value' => isset($row->coupon) ? (string) $row->coupon : ''],
                    ['name' => __('Rating', 'eventora'), 'value' => !empty($row->rating) ? (string) $row->rating : ''],
                    ['name' => __('Feedback', 'eventora'), 'value' => !empty($row->feedback) ? (string) $row->feedback : ''],
                ],
            ];
        }
        $eventora_user = 1 === (int) $page ? get_user_by('email', $email) : false;
        if ($eventora_user) {
            $data = [];
            foreach (['eventora_payout_method' => __('Payout method', 'eventora'), 'eventora_paypal_email' => __('PayPal email', 'eventora'), 'eventora_bank_details' => __('Bank details', 'eventora'), 'eventora_stripe_account' => __('Stripe account', 'eventora')] as $key => $label) {
                $value = (string) get_user_meta($eventora_user->ID, $key, true);
                if ('' !== $value) {
                    $data[] = ['name' => $label, 'value' => $value];
                }
            }
            if ($data) {
                $items[] = [
                    'group_id'    => 'eventora-payouts',
                    'group_label' => __('Event payouts', 'eventora'),
                    'item_id'     => 'eventora-payout-settings',
                    'data'        => $data,
                ];
            }
        }
        if (1 === (int) $page && class_exists('Eventora_Waitlist')) {
            foreach (Eventora_Waitlist::by_email($email) as $entry) {
                $items[] = [
                    'group_id'    => 'eventora-waitlist',
                    'group_label' => __('Event waiting lists', 'eventora'),
                    'item_id'     => 'eventora-waitlist-' . $entry->id,
                    'data'        => [
                        ['name' => __('Event', 'eventora'), 'value' => get_the_title((int) $entry->event_id)],
                        ['name' => __('Name', 'eventora'), 'value' => $entry->name],
                        ['name' => __('Email', 'eventora'), 'value' => $entry->email],
                        ['name' => __('Places', 'eventora'), 'value' => (string) $entry->qty],
                        ['name' => __('Status', 'eventora'), 'value' => $entry->status],
                        ['name' => __('Joined (UTC)', 'eventora'), 'value' => $entry->created],
                    ],
                ];
            }
        }
        return [
            'data' => $items,
            'done' => $page * $per >= $result['total'],
        ];
    }

    /**
     * Anonymise bookings of an email address (the ticket counts stay).
     *
     * @param string $email Email.
     * @param int    $page  Page.
     * @return array
     */
    public static function erase($email, $page = 1)
    {
        $result = Eventora_Attendees::query(
            [
                'email' => $email,
                'limit' => 500,
            ]
        );
        $ids = array_map('intval', wp_list_pluck($result['rows'], 'id'));
        if ($ids) {
            Eventora_Attendees::update(
                $ids,
                [
                    'name'     => __('Deleted', 'eventora'),
                    'email'    => 'deleted@' . wp_parse_url(home_url('/'), PHP_URL_HOST),
                    'phone'    => '',
                    'user_id'  => 0,
                    'optin'    => 0,
                    'feedback' => '',
                ]
            );
        }
        $waitlist = (1 === (int) $page && class_exists('Eventora_Waitlist')) ? Eventora_Waitlist::erase($email) : 0;
        return [
            'items_removed'  => count($ids) > 0 || $waitlist > 0,
            'items_retained' => false,
            'messages'       => [],
            'done'           => count($ids) < 500,
        ];
    }

    /**
     * Suggested text for the privacy policy.
     *
     * @return void
     */
    public static function policy()
    {
        if (!function_exists('wp_add_privacy_policy_content')) {
            return;
        }
        wp_add_privacy_policy_content(
            'Eventora',
            wp_kses_post(wpautop(__('When you register for an event we store your name, email address, phone number (if asked), your tickets and when you checked in. We use them to send your tickets, reminders and messages about the event, and to let the organizer check you in. If you choose to receive news about future events, we keep that choice with your booking. Paid tickets are processed by our shop and payment provider.', 'eventora') . "\n\n" . __('Maps on event and venue pages are provided by Google Maps. When a map is shown, your browser connects to Google, which receives your IP address and the address of the place. “Add to Google Calendar” and calendar subscription links open Google Calendar only when you click them. See the Google Privacy Policy: https://policies.google.com/privacy', 'eventora')))
        );
    }
}
