<?php
/**
 * Uninstall: removes data only when the site owner chose to.
 *
 * @package Eventora
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$eventora_settings = get_option('eventora_settings', []);
if (empty($eventora_settings['delete_on_uninstall'])) {
    return;
}

// The plugin is not loaded during uninstall: register what the queries need.
$eventora_types = ['eventora_event', 'eventora_organizer', 'eventora_venue', 'eventora_coupon'];
foreach ($eventora_types as $eventora_type) {
    register_post_type($eventora_type);
}
register_taxonomy('eventora_category', 'eventora_event');
register_taxonomy('eventora_type', 'eventora_event');
register_post_status('eventora_preview');

foreach ($eventora_types as $eventora_type) {
    do {
        $eventora_ids = get_posts(
            [
                'post_type'      => $eventora_type,
                'post_status'    => 'any',
                'posts_per_page' => 200,
                'fields'         => 'ids',
                'no_found_rows'  => true,
            ]
        );
        $eventora_preview = get_posts(
            [
                'post_type'      => $eventora_type,
                'post_status'    => ['eventora_preview', 'trash', 'auto-draft'],
                'posts_per_page' => 200,
                'fields'         => 'ids',
                'no_found_rows'  => true,
            ]
        );
        $eventora_ids = array_unique(array_merge($eventora_ids, $eventora_preview));
        foreach ($eventora_ids as $eventora_id) {
            wp_delete_post($eventora_id, true);
        }
    } while ($eventora_ids);
}

foreach (['eventora_category', 'eventora_type'] as $eventora_tax) {
    $eventora_terms = get_terms(
        [
            'taxonomy'   => $eventora_tax,
            'hide_empty' => false,
            'fields'     => 'ids',
        ]
    );
    if (!is_wp_error($eventora_terms)) {
        foreach ($eventora_terms as $eventora_term) {
            wp_delete_term($eventora_term, $eventora_tax);
        }
    }
}

foreach (['eventora_settings', 'eventora_fields', 'eventora_version', 'eventora_show_setup', 'eventora_db_version', 'eventora_wc_product'] as $eventora_option) {
    delete_option($eventora_option);
}
wp_clear_scheduled_hook('eventora_daily');
wp_clear_scheduled_hook('eventora_hourly');
wp_unschedule_hook('eventora_geocode');

global $wpdb;
$wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . 'eventora_attendees'); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own table on uninstall.
$wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . 'eventora_waitlist'); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own table on uninstall.
$wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . 'eventora_payouts'); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own table on uninstall.
$wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE meta_key IN ('eventora_avatar', 'eventora_city', 'eventora_phone', 'eventora_payout_method', 'eventora_paypal_email', 'eventora_bank_details', 'eventora_stripe_account', 'eventora_stripe_status', 'eventora_commission_mode', 'eventora_commission_percent', 'eventora_commission_fixed')"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- removing the plugin's own user meta on uninstall.
