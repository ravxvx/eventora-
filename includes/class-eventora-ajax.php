<?php
/**
 * AJAX endpoints for listings and the calendar (public, read-only).
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Ajax
{
    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        foreach (['eventora_listings' => 'listings', 'eventora_calendar' => 'calendar'] as $action => $method) {
            add_action('wp_ajax_' . $action, [__CLASS__, $method]);
            add_action('wp_ajax_nopriv_' . $action, [__CLASS__, $method]);
        }
    }

    /**
     * Listing results.
     *
     * These requests only read published events, the same data the page
     * shows without JavaScript, so no nonce is needed (and cached pages
     * would break with one).
     *
     * @return void
     */
    public static function listings()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- public read-only search.
        $config = isset($_GET['config']) ? json_decode(wp_unslash($_GET['config']), true) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is sanitized in clean_filters().
        $config = is_array($config) ? $config : [];
        $active = isset($config['filters']) && is_array($config['filters']) ? array_map('sanitize_key', $config['filters']) : [];
        $layout = (isset($_GET['ev_layout']) && 'list' === $_GET['ev_layout']) ? 'list' : 'grid';
        $append = !empty($_GET['append']);
        // phpcs:enable

        $base = array_intersect_key(
            $config,
            array_flip(['per_page', 'show', 'category', 'type', 'venue', 'organizer', 'orderby', 'order', 'cancelled', 'keywords', 'location'])
        );
        $f          = Eventora_Query::clean_filters(array_merge($base, Eventora_Shortcodes::request_filters($active)));
        $pagination = (isset($config['pagination']) && in_array($config['pagination'], ['load_more', 'numbers', 'none'], true)) ? $config['pagination'] : 'load_more';
        $query      = Eventora_Query::run($f);

        $html = Eventora_Shortcodes::results_html($query, $f, $layout, $pagination, $append);
        $more = '';
        if ($append && 'load_more' === $pagination && $f['page'] < (int) $query->max_num_pages) {
            $more = add_query_arg('ev_page', $f['page'] + 1, wp_get_referer() ? wp_get_referer() : home_url('/'));
        }
        wp_send_json_success(
            [
                'html'  => $html,
                'more'  => $more,
                'page'  => $f['page'],
                'pages' => (int) $query->max_num_pages,
                'found' => (int) $query->found_posts,
            ]
        );
    }

    /**
     * Calendar month.
     *
     * @return void
     */
    public static function calendar()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- public read-only.
        $month  = isset($_GET['month']) ? sanitize_text_field(wp_unslash($_GET['month'])) : '';
        $config = isset($_GET['config']) ? json_decode(wp_unslash($_GET['config']), true) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in clean_filters().
        // phpcs:enable
        $config = is_array($config) ? $config : [];
        wp_send_json_success(
            [
                'html' => Eventora_Calendar::render(
                    $month,
                    [
                        'category' => isset($config['category']) ? sanitize_text_field((string) $config['category']) : '',
                        'type'     => isset($config['type']) ? sanitize_text_field((string) $config['type']) : '',
                    ]
                ),
            ]
        );
    }
}
