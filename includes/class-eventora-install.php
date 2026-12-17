<?php
/**
 * Activation and deactivation.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Install
{
    const CRON = 'eventora_daily';

    /**
     * On activation.
     *
     * @return void
     */
    public static function activate()
    {
        Eventora_Post_Types::register();
        if (false === get_option(Eventora_Settings::OPTION)) {
            add_option(Eventora_Settings::OPTION, []);
            add_option('eventora_show_setup', 1);
        }
        if (!wp_next_scheduled(self::CRON)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CRON);
        }
        if (!wp_next_scheduled(Eventora_Notifications::CRON)) {
            wp_schedule_event(time() + 300, 'hourly', Eventora_Notifications::CRON);
        }
        Eventora_Attendees::install();
        update_option('eventora_version', EVENTORA_VERSION);
        flush_rewrite_rules();
    }

    /**
     * On deactivation.
     *
     * @return void
     */
    public static function deactivate()
    {
        wp_clear_scheduled_hook(self::CRON);
        wp_clear_scheduled_hook(Eventora_Notifications::CRON);
        wp_unschedule_hook('eventora_geocode');
        flush_rewrite_rules();
    }

    /**
     * Create the Events, Submit event and Event dashboard pages.
     *
     * @return void
     */
    public static function create_pages()
    {
        $pages = [
            'page_listings'  => [__('Events', 'eventora'), '<!-- wp:eventora/events {"align":"wide"} /-->'],
            'page_submit'    => [__('Submit an event', 'eventora'), '<!-- wp:eventora/submit-event /-->'],
            'page_dashboard' => [__('Event dashboard', 'eventora'), '<!-- wp:eventora/dashboard {"align":"wide"} /-->'],
            'page_tickets'   => [__('My tickets', 'eventora'), '<!-- wp:eventora/my-tickets /-->'],
        ];
        $ids = [];
        foreach ($pages as $key => $page) {
            $existing = (int) eventora_setting($key, 0);
            if ($existing && 'publish' === get_post_status($existing)) {
                continue;
            }
            $id = wp_insert_post(
                [
                    'post_type'    => 'page',
                    'post_status'  => 'publish',
                    'post_title'   => $page[0],
                    'post_content' => $page[1],
                ]
            );
            if ($id && !is_wp_error($id)) {
                $ids[$key] = (int) $id;
            }
        }
        if ($ids) {
            Eventora_Settings::update($ids);
        }
        delete_option('eventora_show_setup');
    }
}
