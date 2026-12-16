<?php
/**
 * Front-end dashboard: a user's events, organizers and venues.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Dashboard
{
    /** @var string */
    private static $message = '';

    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_action('template_redirect', [__CLASS__, 'actions'], 6);
    }

    /**
     * Run dashboard actions (cancel, duplicate, delete).
     *
     * @return void
     */
    public static function actions()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- nonce checked below.
        if (empty($_GET['eventora_action']) || empty($_GET['eventora_id']) || !is_user_logged_in()) {
            return;
        }
        $action = sanitize_key(wp_unslash($_GET['eventora_action']));
        $id     = absint($_GET['eventora_id']);
        $nonce  = isset($_GET['_eventora_nonce']) ? sanitize_text_field(wp_unslash($_GET['_eventora_nonce'])) : '';
        // phpcs:enable
        if (!wp_verify_nonce($nonce, 'eventora_dash_' . $action . '_' . $id)) {
            self::$message = __('That link has expired. Please try again.', 'eventora');
            return;
        }
        $post = get_post($id);
        if (!$post || !self::owns($post)) {
            self::$message = __('You cannot change this item.', 'eventora');
            return;
        }

        $done = '';
        switch ($action) {
            case 'delete':
                wp_trash_post($id);
                $done = 'deleted';
                break;
            case 'cancel':
                if (Eventora_Post_Types::EVENT === $post->post_type) {
                    update_post_meta($id, '_eventora_event_status', 'cancelled');
                    $done = 'cancelled';
                }
                break;
            case 'restore':
                if (Eventora_Post_Types::EVENT === $post->post_type) {
                    update_post_meta($id, '_eventora_event_status', 'scheduled');
                    $done = 'restored';
                }
                break;
            case 'duplicate':
                if (Eventora_Post_Types::EVENT === $post->post_type && true === Eventora_Forms::can_submit()) {
                    $copy = Eventora_Admin::duplicate($id, Eventora_Post_Types::PREVIEW);
                    if ($copy) {
                        // Open the copy in the form so the user can change the date.
                        wp_safe_redirect(add_query_arg('eventora_edit', $copy, remove_query_arg(['eventora_action', 'eventora_id', '_eventora_nonce', 'eventora_tab'])));
                        exit;
                    }
                }
                break;
        }
        if ($done) {
            wp_safe_redirect(add_query_arg('eventora_msg', $done, remove_query_arg(['eventora_action', 'eventora_id', '_eventora_nonce'])));
            exit;
        }
    }

    /**
     * Does the current user own this post?
     *
     * @param WP_Post $post Post.
     * @return bool
     */
    private static function owns($post)
    {
        if (!in_array($post->post_type, [Eventora_Post_Types::EVENT, Eventora_Post_Types::ORGANIZER, Eventora_Post_Types::VENUE], true)) {
            return false;
        }
        return (int) $post->post_author === get_current_user_id() || current_user_can('delete_post', $post->ID);
    }

    /**
     * Action link.
     *
     * @param string $action Action.
     * @param int    $id     Post.
     * @return string
     */
    public static function action_url($action, $id)
    {
        return add_query_arg(
            [
                'eventora_action' => $action,
                'eventora_id'     => $id,
                '_eventora_nonce' => wp_create_nonce('eventora_dash_' . $action . '_' . $id),
            ],
            remove_query_arg(['eventora_msg', 'eventora_done', 'eventora_what'])
        );
    }

    /**
     * Render the dashboard.
     *
     * @return string
     */
    public static function render()
    {
        if (!is_user_logged_in()) {
            return Eventora_Forms::login_prompt(__('Please log in to manage your events.', 'eventora'));
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- view switches only.
        $tab  = isset($_GET['eventora_tab']) ? sanitize_key(wp_unslash($_GET['eventora_tab'])) : 'events';
        $tab  = in_array($tab, ['events', 'organizers', 'venues', 'tickets'], true) ? $tab : 'events';
        $attendees = isset($_GET['eventora_attendees']) ? absint($_GET['eventora_attendees']) : 0;
        $form = isset($_GET['eventora_new']) || isset($_GET['eventora_edit']) || isset($_GET['eventora_done']);
        $msg  = isset($_GET['eventora_msg']) ? sanitize_key(wp_unslash($_GET['eventora_msg'])) : '';
        // phpcs:enable

        $messages = [
            'deleted'    => __('Deleted.', 'eventora'),
            'cancelled'  => __('The event is now marked as cancelled.', 'eventora'),
            'restored'   => __('The event is scheduled again.', 'eventora'),
        ];
        $notice = self::$message ? self::$message : ($messages[$msg] ?? '');

        $inner = '';
        if ('tickets' === $tab) {
            $inner = Eventora_Registration::my_tickets_html();
        } elseif ($attendees && Eventora_Checkin::can_manage($attendees)) {
            $result = Eventora_Attendees::query(
                [
                    'event_id' => $attendees,
                    'limit'    => 1000,
                    'order'    => 'name',
                ]
            );
            $inner  = '<p class="eventora-back"><a href="' . esc_url(remove_query_arg(['eventora_attendees'])) . '">&larr; ' . esc_html__('Back to the list', 'eventora') . '</a></p>';
            $inner .= eventora_template_html(
                'dashboard-attendees',
                [
                    'event_id' => $attendees,
                    'rows'     => $result['rows'],
                ]
            );
        } elseif ($form) {
            $inner  = 'events' === $tab ? Eventora_Forms::event_form() : Eventora_Forms::simple_form('organizers' === $tab ? 'organizer' : 'venue');
            $inner  = '<p class="eventora-back"><a href="' . esc_url(remove_query_arg(['eventora_new', 'eventora_edit', 'eventora_done', 'eventora_what'])) . '">&larr; ' . esc_html__('Back to the list', 'eventora') . '</a></p>' . $inner;
        } else {
            $type  = [
                'events'     => Eventora_Post_Types::EVENT,
                'organizers' => Eventora_Post_Types::ORGANIZER,
                'venues'     => Eventora_Post_Types::VENUE,
            ][$tab];
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- pagination.
            $paged = isset($_GET['eventora_p']) ? max(1, absint($_GET['eventora_p'])) : 1;
            $query = new WP_Query(
                [
                    'post_type'      => $type,
                    'post_status'    => ['publish', 'pending', 'draft', 'future', Eventora_Post_Types::PREVIEW],
                    'author'         => get_current_user_id(),
                    'posts_per_page' => 20,
                    'meta_query'     => 'events' === $tab ? [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- hide the extra dates of repeating events.
                        [
                            'key'     => '_eventora_recur_parent',
                            'compare' => 'NOT EXISTS',
                        ],
                    ] : [],
                    'paged'          => $paged,
                    'orderby'        => 'date',
                    'order'          => 'DESC',
                ]
            );
            $inner = eventora_template_html(
                'dashboard-' . ('events' === $tab ? 'events' : 'people'),
                [
                    'query' => $query,
                    'tab'   => $tab,
                    'paged' => $paged,
                ]
            );
        }

        return eventora_template_html(
            'dashboard',
            [
                'tab'    => $tab,
                'notice' => $notice,
                'inner'  => $inner,
            ]
        );
    }

    /**
     * Status label for the dashboard.
     *
     * @param WP_Post $post Post.
     * @return string
     */
    public static function status_label($post)
    {
        switch ($post->post_status) {
            case 'publish':
                return __('Published', 'eventora');
            case 'pending':
                return __('Waiting for approval', 'eventora');
            case Eventora_Post_Types::PREVIEW:
                return __('Not submitted yet', 'eventora');
            case 'future':
                return __('Scheduled', 'eventora');
            default:
                return __('Draft', 'eventora');
        }
    }
}
