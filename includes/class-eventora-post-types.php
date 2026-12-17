<?php
/**
 * Post types, taxonomies, post statuses and meta registration.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Post_Types
{
    const EVENT     = 'eventora_event';
    const ORGANIZER = 'eventora_organizer';
    const VENUE     = 'eventora_venue';
    const CATEGORY  = 'eventora_category';
    const TYPE      = 'eventora_type';
    const PREVIEW   = 'eventora_preview';

    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_action('init', [__CLASS__, 'register'], 5);
    }

    /**
     * Register everything.
     *
     * @return void
     */
    public static function register()
    {
        register_post_type(
            self::EVENT,
            [
                'labels'        => [
                    'name'               => __('Events', 'eventora'),
                    'singular_name'      => __('Event', 'eventora'),
                    'menu_name'          => __('Eventora', 'eventora'),
                    'all_items'          => __('All events', 'eventora'),
                    'add_new'            => __('Add event', 'eventora'),
                    'add_new_item'       => __('Add new event', 'eventora'),
                    'edit_item'          => __('Edit event', 'eventora'),
                    'new_item'           => __('New event', 'eventora'),
                    'view_item'          => __('View event', 'eventora'),
                    'view_items'         => __('View events', 'eventora'),
                    'search_items'       => __('Search events', 'eventora'),
                    'not_found'          => __('No events found.', 'eventora'),
                    'not_found_in_trash' => __('No events found in the trash.', 'eventora'),
                    'item_published'     => __('Event published.', 'eventora'),
                    'item_updated'       => __('Event updated.', 'eventora'),
                ],
                'public'        => true,
                'show_in_rest'  => true,
                'menu_icon'     => 'dashicons-calendar-alt',
                'menu_position' => 26,
                'has_archive'   => true,
                'rewrite'       => ['slug' => _x('event', 'URL slug', 'eventora'), 'with_front' => false],
                'supports'      => ['title', 'editor', 'excerpt', 'thumbnail', 'author', 'custom-fields'],
                'taxonomies'    => [self::CATEGORY, self::TYPE],
            ]
        );

        register_post_type(
            self::ORGANIZER,
            [
                'labels'       => [
                    'name'          => __('Organizers', 'eventora'),
                    'singular_name' => __('Organizer', 'eventora'),
                    'all_items'     => __('Organizers', 'eventora'),
                    'add_new'       => __('Add organizer', 'eventora'),
                    'add_new_item'  => __('Add new organizer', 'eventora'),
                    'edit_item'     => __('Edit organizer', 'eventora'),
                    'view_item'     => __('View organizer', 'eventora'),
                    'search_items'  => __('Search organizers', 'eventora'),
                    'not_found'     => __('No organizers found.', 'eventora'),
                ],
                'public'       => true,
                'show_in_rest' => true,
                'show_in_menu' => 'edit.php?post_type=' . self::EVENT,
                'has_archive'  => false,
                'rewrite'      => ['slug' => _x('organizer', 'URL slug', 'eventora'), 'with_front' => false],
                'supports'     => ['title', 'editor', 'thumbnail', 'author', 'custom-fields'],
            ]
        );

        register_post_type(
            self::VENUE,
            [
                'labels'       => [
                    'name'          => __('Venues', 'eventora'),
                    'singular_name' => __('Venue', 'eventora'),
                    'all_items'     => __('Venues', 'eventora'),
                    'add_new'       => __('Add venue', 'eventora'),
                    'add_new_item'  => __('Add new venue', 'eventora'),
                    'edit_item'     => __('Edit venue', 'eventora'),
                    'view_item'     => __('View venue', 'eventora'),
                    'search_items'  => __('Search venues', 'eventora'),
                    'not_found'     => __('No venues found.', 'eventora'),
                ],
                'public'       => true,
                'show_in_rest' => true,
                'show_in_menu' => 'edit.php?post_type=' . self::EVENT,
                'has_archive'  => false,
                'rewrite'      => ['slug' => _x('venue', 'URL slug', 'eventora'), 'with_front' => false],
                'supports'     => ['title', 'editor', 'thumbnail', 'author', 'custom-fields'],
            ]
        );

        register_taxonomy(
            self::CATEGORY,
            [self::EVENT],
            [
                'labels'            => [
                    'name'          => __('Event categories', 'eventora'),
                    'singular_name' => __('Event category', 'eventora'),
                    'menu_name'     => __('Categories', 'eventora'),
                    'add_new_item'  => __('Add new category', 'eventora'),
                    'edit_item'     => __('Edit category', 'eventora'),
                    'search_items'  => __('Search categories', 'eventora'),
                ],
                'hierarchical'      => true,
                'show_in_rest'      => true,
                'show_admin_column' => true,
                'public'            => true,
                'rewrite'           => ['slug' => _x('event-category', 'URL slug', 'eventora'), 'with_front' => false],
            ]
        );

        register_taxonomy(
            self::TYPE,
            [self::EVENT],
            [
                'labels'            => [
                    'name'          => __('Event types', 'eventora'),
                    'singular_name' => __('Event type', 'eventora'),
                    'menu_name'     => __('Types', 'eventora'),
                    'add_new_item'  => __('Add new type', 'eventora'),
                    'edit_item'     => __('Edit type', 'eventora'),
                    'search_items'  => __('Search types', 'eventora'),
                ],
                'hierarchical'      => true,
                'show_in_rest'      => true,
                'show_admin_column' => true,
                'public'            => true,
                'rewrite'           => ['slug' => _x('event-type', 'URL slug', 'eventora'), 'with_front' => false],
            ]
        );

        // Events that were filled in on the front end but not yet submitted.
        register_post_status(
            self::PREVIEW,
            [
                'label'                     => _x('Preview', 'post status', 'eventora'),
                'public'                    => false,
                'internal'                  => true,
                'exclude_from_search'       => true,
                'show_in_admin_all_list'    => false,
                'show_in_admin_status_list' => false,
            ]
        );

        self::register_meta();
    }

    /**
     * Keep a ticket-holders-only meeting link out of the REST API.
     *
     * @param WP_REST_Response $response Response.
     * @param WP_Post          $post     Event.
     * @return WP_REST_Response
     */
    public static function rest_hide_private_link($response, $post)
    {
        $data = $response->get_data();
        if (isset($data['meta']['_eventora_online_url']) && !current_user_can('edit_post', $post->ID)) {
            $event = eventora_event($post);
            if ($event && $event->online_private()) {
                $data['meta']['_eventora_online_url'] = '';
                $response->set_data($data);
            }
        }
        return $response;
    }

    /**
     * Expose the main meta in the REST API (read-only for the public,
     * editable by users who can edit the post).
     *
     * @return void
     */
    private static function register_meta()
    {
        add_filter('rest_prepare_' . self::EVENT, [__CLASS__, 'rest_hide_private_link'], 10, 2);
        $auth = static function ($allowed, $meta_key, $post_id) {
            return current_user_can('edit_post', $post_id);
        };
        $string = ['_eventora_start', '_eventora_end', '_eventora_attendance', '_eventora_event_status', '_eventora_location', '_eventora_city', '_eventora_country', '_eventora_online_url', '_eventora_ticket_url', '_eventora_price'];
        foreach ($string as $key) {
            register_post_meta(
                self::EVENT,
                $key,
                [
                    'type'          => 'string',
                    'single'        => true,
                    'show_in_rest'  => true,
                    'auth_callback' => $auth,
                ]
            );
        }
        foreach (['_eventora_start_ts', '_eventora_end_ts', '_eventora_venue_id'] as $key) {
            register_post_meta(
                self::EVENT,
                $key,
                [
                    'type'          => 'integer',
                    'single'        => true,
                    'show_in_rest'  => true,
                    'auth_callback' => $auth,
                ]
            );
        }
    }
}
