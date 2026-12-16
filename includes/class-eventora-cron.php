<?php
/**
 * Daily housekeeping.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Cron
{
    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_action(Eventora_Install::CRON, [__CLASS__, 'run']);
        // Re-schedule if the event was lost (e.g. after a migration).
        add_action(
            'admin_init',
            static function () {
                if (!wp_next_scheduled(Eventora_Install::CRON)) {
                    wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', Eventora_Install::CRON);
                }
            }
        );
    }

    /**
     * Move finished events to drafts or trash, and drop old unsubmitted previews.
     *
     * @return void
     */
    public static function run()
    {
        $action = eventora_setting('finished_action', 'none');
        if (in_array($action, ['draft', 'trash'], true)) {
            $before = time() - DAY_IN_SECONDS * (int) eventora_setting('finished_after_days', 30);
            $ids    = get_posts(
                [
                    'post_type'      => Eventora_Post_Types::EVENT,
                    'post_status'    => 'publish',
                    'posts_per_page' => 200,
                    'fields'         => 'ids',
                    'no_found_rows'  => true,
                    'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- daily cron.
                        [
                            'key'     => '_eventora_end_ts',
                            'value'   => $before,
                            'compare' => '<',
                            'type'    => 'NUMERIC',
                        ],
                    ],
                ]
            );
            foreach ($ids as $id) {
                if ('trash' === $action) {
                    wp_trash_post($id);
                } else {
                    wp_update_post(
                        [
                            'ID'          => $id,
                            'post_status' => 'draft',
                        ]
                    );
                }
            }
        }

        // Previews nobody submitted within a week.
        $stale = get_posts(
            [
                'post_type'      => Eventora_Post_Types::EVENT,
                'post_status'    => Eventora_Post_Types::PREVIEW,
                'posts_per_page' => 100,
                'fields'         => 'ids',
                'no_found_rows'  => true,
                'date_query'     => [
                    [
                        'before' => '7 days ago',
                        'column' => 'post_modified_gmt',
                    ],
                ],
            ]
        );
        foreach ($stale as $id) {
            wp_delete_post($id, true);
        }
    }
}
