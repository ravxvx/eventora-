<?php
/**
 * Shortcodes (also used by the blocks).
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Shortcodes
{
    /**
     * Request parameter prefix for listing filters.
     */
    const P = 'ev_';

    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        $map = [
            'eventora_events'           => 'events',
            'eventora_past_events'      => 'past_events',
            'eventora_upcoming_events'  => 'upcoming_events',
            'eventora_event'            => 'event',
            'eventora_calendar'         => 'calendar',
            'eventora_submit_event'     => 'submit_event',
            'eventora_submit_organizer' => 'submit_organizer',
            'eventora_submit_venue'     => 'submit_venue',
            'eventora_dashboard'        => 'dashboard',
            'eventora_organizers'       => 'organizers',
            'eventora_venues'           => 'venues',
            'eventora_organizer'        => 'organizer',
            'eventora_venue'            => 'venue',
            'eventora_registration'     => 'registration',
            'eventora_my_tickets'       => 'my_tickets',
            'eventora_map'              => 'map',
            'eventora_subscribe'        => 'subscribe',
            'eventora_google_calendar'  => 'google_calendar',
        ];
        foreach ($map as $tag => $method) {
            add_shortcode($tag, [__CLASS__, $method]);
        }
    }

    /**
     * Shortcode reference for the admin screen and blocks.
     *
     * @return array
     */
    public static function reference()
    {
        return [
            'eventora_events'           => [
                __('Event listings with search, filters, grid/list view and pagination.', 'eventora'),
                'per_page="10" layout="grid|list" show_filters="yes|no" filters="keywords,location,date,category,type,price,online" show="upcoming|past|all" category="slug-or-id" type="slug-or-id" venue="ID" organizer="ID" orderby="start|title|date" order="ASC|DESC" pagination="load_more|numbers|none" cancelled="yes|no"',
            ],
            'eventora_past_events'      => [__('Events that have already ended, newest first.', 'eventora'), 'per_page="10" layout="grid|list" category="" type=""'],
            'eventora_upcoming_events'  => [__('A compact list of the next events, good for sidebars and home pages.', 'eventora'), 'limit="5" category="" type="" venue="" organizer="" show_image="yes|no"'],
            'eventora_event'            => [__('One event as a card.', 'eventora'), 'id="123"'],
            'eventora_calendar'         => [__('Month calendar of events with previous / next month navigation.', 'eventora'), 'category="" type=""'],
            'eventora_submit_event'     => [__('Front-end form to submit and edit events.', 'eventora'), ''],
            'eventora_submit_organizer' => [__('Front-end form to add an organizer.', 'eventora'), ''],
            'eventora_submit_venue'     => [__('Front-end form to add a venue.', 'eventora'), ''],
            'eventora_dashboard'        => [__('Logged-in users manage their events, organizers and venues.', 'eventora'), ''],
            'eventora_registration'     => [__('Registration and ticket form of an event (it is already added to event pages automatically).', 'eventora'), 'id="123"'],
            'eventora_my_tickets'       => [__('The logged-in visitor’s bookings with links to their tickets.', 'eventora'), ''],
            'eventora_map'              => [__('Google map with a pin for every upcoming in-person event (needs a Google Maps API key).', 'eventora'), 'category="slug" type="slug" limit="100" height="440"'],
            'eventora_google_calendar'  => [__('A public Google Calendar shown on the page (month, week or agenda view).', 'eventora'), 'id="calendar-id@group.calendar.google.com" mode="month|week|agenda" height="600" title=""'],
            'eventora_subscribe'        => [__('Buttons to subscribe to your events in Google Calendar, Apple Calendar or Outlook.', 'eventora'), 'category="slug" title="Never miss an event" compact="yes|no"'],
            'eventora_organizers'       => [__('Directory of all organizers.', 'eventora'), 'show_events="yes|no"'],
            'eventora_venues'           => [__('Directory of all venues.', 'eventora'), 'show_events="yes|no"'],
            'eventora_organizer'        => [__('One organizer with their upcoming events.', 'eventora'), 'id="123"'],
            'eventora_venue'            => [__('One venue with its upcoming events.', 'eventora'), 'id="123"'],
        ];
    }

    /**
     * Load front-end assets.
     *
     * @return void
     */
    public static function assets()
    {
        wp_enqueue_style('eventora');
        wp_enqueue_script('eventora');
    }

    /**
     * Shortcode attribute helper: yes/no/true/1 → bool.
     *
     * @param mixed $value Value.
     * @return bool
     */
    public static function yes($value)
    {
        return in_array(strtolower((string) $value), ['1', 'yes', 'true', 'on'], true);
    }

    /**
     * [eventora_events].
     *
     * @param array|string $atts Attributes.
     * @return string
     */
    public static function events($atts)
    {
        self::assets();
        $atts = shortcode_atts(
            [
                'per_page'     => eventora_setting('per_page', 10),
                'layout'       => eventora_setting('default_layout', 'grid'),
                'show_filters' => 'yes',
                'filters'      => 'keywords,location,date,category,type,price,online',
                'show'         => '',
                'category'     => '',
                'type'         => '',
                'venue'        => '',
                'organizer'    => '',
                'orderby'      => 'start',
                'order'        => '',
                'pagination'   => 'load_more',
                'cancelled'    => '',
                'keywords'     => '',
                'location'     => '',
            ],
            $atts,
            'eventora_events'
        );
        if ('' === $atts['order']) {
            $atts['order'] = ('past' === $atts['show']) ? 'DESC' : 'ASC';
        }

        $active = self::yes($atts['show_filters']) ? array_map('trim', explode(',', $atts['filters'])) : [];
        // Filters fixed by the shortcode are not offered to visitors.
        if ('' !== $atts['category'] || !eventora_setting('enable_categories')) {
            $active = array_diff($active, ['category']);
        }
        if ('' !== $atts['type'] || !eventora_setting('enable_types')) {
            $active = array_diff($active, ['type']);
        }
        if (!eventora_setting('enable_price_filter')) {
            $active = array_diff($active, ['price']);
        }
        $active = array_values($active);

        $request = self::request_filters($active);
        $f       = Eventora_Query::clean_filters(array_merge($atts, $request));
        $layout  = self::layout($atts['layout']);

        $config = [
            'per_page'   => $f['per_page'],
            'show'       => $f['show'],
            'category'   => $atts['category'],
            'type'       => $atts['type'],
            'venue'      => $atts['venue'],
            'organizer'  => $atts['organizer'],
            'orderby'    => $f['orderby'],
            'order'      => $f['order'],
            'pagination' => in_array($atts['pagination'], ['load_more', 'numbers', 'none'], true) ? $atts['pagination'] : 'load_more',
            'cancelled'  => $atts['cancelled'],
            'filters'    => $active,
            'keywords'   => $atts['keywords'],
            'location'   => $atts['location'],
        ];

        $query = Eventora_Query::run($f);
        $subscribe = '';
        if (eventora_setting('subscribe_listings') && eventora_setting('ics_feed') && 'past' !== $f['show']) {
            $subscribe = Eventora_Google::subscribe_html(['category' => is_string($atts['category']) && false === strpos($atts['category'], ',') && !is_numeric($atts['category']) ? $atts['category'] : '']);
        }
        return eventora_template_html(
            'listings',
            [
                'filters' => $active ? eventora_template_html(
                    'filters',
                    [
                        'active' => $active,
                        'values' => $f,
                    ]
                ) : '',
                'results' => self::results_html($query, $f, $layout, $config['pagination']),
                'layout'  => $layout,
                'config'  => $config,
                'toggle'  => true,
            ]
        ) . $subscribe;
    }

    /**
     * Layout from a request or attribute.
     *
     * @param string $default Default.
     * @return string
     */
    private static function layout($default)
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view switch.
        $layout = isset($_GET[self::P . 'layout']) ? sanitize_key(wp_unslash($_GET[self::P . 'layout'])) : $default;
        return 'list' === $layout ? 'list' : 'grid';
    }

    /**
     * Filters from the query string (public, read-only search).
     *
     * @param array $active Filters shown.
     * @return array
     */
    public static function request_filters($active)
    {
        $out = [];
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- public, read-only search form.
        foreach (['keywords', 'location', 'date', 'from', 'to', 'price'] as $k) {
            if (in_array($k, $active, true) || (in_array($k, ['from', 'to'], true) && in_array('date', $active, true))) {
                if (isset($_GET[self::P . $k]) && '' !== $_GET[self::P . $k]) {
                    $out[$k] = sanitize_text_field(wp_unslash($_GET[self::P . $k]));
                }
            }
        }
        foreach (['category', 'type'] as $k) {
            if (in_array($k, $active, true) && !empty($_GET[self::P . $k])) {
                $out[$k] = array_map('absint', (array) wp_unslash($_GET[self::P . $k]));
            }
        }
        if (in_array('online', $active, true) && !empty($_GET[self::P . 'online'])) {
            $out['online'] = 1;
        }
        if (!empty($_GET[self::P . 'page'])) {
            $out['page'] = absint($_GET[self::P . 'page']);
        }
        // phpcs:enable
        return $out;
    }

    /**
     * Event cards + pagination HTML.
     *
     * @param WP_Query $query      Query.
     * @param array    $f          Filters.
     * @param string   $layout     grid|list.
     * @param string   $pagination load_more|numbers|none.
     * @param bool     $items_only Only the cards (for "load more").
     * @return string
     */
    public static function results_html($query, $f, $layout, $pagination, $items_only = false)
    {
        $html = '';
        if ($query->have_posts()) {
            foreach ($query->posts as $post) {
                $event = eventora_event($post);
                if ($event) {
                    $html .= eventora_template_html(
                        'event-card',
                        [
                            'event'  => $event,
                            'layout' => $layout,
                        ]
                    );
                }
            }
        }
        if ($items_only) {
            return $html;
        }
        if ('' === $html) {
            return eventora_template_html('no-events', ['filters' => $f]);
        }
        $count = sprintf(
            /* translators: %s: number of events */
            _n('%s event', '%s events', (int) $query->found_posts, 'eventora'),
            number_format_i18n((int) $query->found_posts)
        );
        $out  = '<p class="eventora-count" aria-live="polite">' . esc_html($count) . '</p>';
        $out .= '<div class="eventora-items eventora-items--' . esc_attr($layout) . '">' . $html . '</div>';
        $out .= self::pagination_html($query, $f, $pagination);
        return $out;
    }

    /**
     * Pagination.
     *
     * @param WP_Query $query      Query.
     * @param array    $f          Filters.
     * @param string   $pagination Mode.
     * @return string
     */
    private static function pagination_html($query, $f, $pagination)
    {
        $pages = (int) $query->max_num_pages;
        if ($pages < 2 || 'none' === $pagination) {
            return '';
        }
        $current = (int) $f['page'];
        if ('load_more' === $pagination) {
            if ($current >= $pages) {
                return '';
            }
            $url = add_query_arg(self::P . 'page', $current + 1);
            return '<div class="eventora-more"><a class="eventora-button eventora-load-more" href="' . esc_url($url) . '" data-page="' . esc_attr($current + 1) . '">' . esc_html__('Load more events', 'eventora') . '</a></div>';
        }
        $links = paginate_links(
            [
                'base'      => esc_url_raw(add_query_arg(self::P . 'page', '%#%')),
                'format'    => '',
                'current'   => $current,
                'total'     => $pages,
                'type'      => 'list',
                'prev_text' => __('Previous', 'eventora'),
                'next_text' => __('Next', 'eventora'),
            ]
        );
        return $links ? '<nav class="eventora-pagination" aria-label="' . esc_attr__('Event pages', 'eventora') . '">' . $links . '</nav>' : '';
    }

    /**
     * [eventora_past_events].
     *
     * @param array|string $atts Attributes.
     * @return string
     */
    public static function past_events($atts)
    {
        $atts         = is_array($atts) ? $atts : [];
        $atts['show'] = 'past';
        if (empty($atts['order'])) {
            $atts['order'] = 'DESC';
        }
        if (!isset($atts['show_filters'])) {
            $atts['filters'] = 'keywords,location,category,type';
        }
        return self::events($atts);
    }

    /**
     * [eventora_upcoming_events].
     *
     * @param array|string $atts Attributes.
     * @return string
     */
    public static function upcoming_events($atts)
    {
        self::assets();
        $atts = shortcode_atts(
            [
                'limit'      => 5,
                'category'   => '',
                'type'       => '',
                'venue'      => '',
                'organizer'  => '',
                'show_image' => 'yes',
                'title'      => '',
            ],
            $atts,
            'eventora_upcoming_events'
        );
        $f = Eventora_Query::clean_filters(
            [
                'per_page'  => $atts['limit'],
                'show'      => 'upcoming',
                'category'  => $atts['category'],
                'type'      => $atts['type'],
                'venue'     => $atts['venue'],
                'organizer' => $atts['organizer'],
            ]
        );
        $query = new WP_Query(array_merge(Eventora_Query::args($f), ['no_found_rows' => true]));
        return eventora_template_html(
            'upcoming',
            [
                'events'     => array_filter(array_map('eventora_event', $query->posts)),
                'show_image' => self::yes($atts['show_image']),
                'title'      => $atts['title'],
            ]
        );
    }

    /**
     * [eventora_event id="..."].
     *
     * @param array|string $atts Attributes.
     * @return string
     */
    public static function event($atts)
    {
        self::assets();
        $atts  = shortcode_atts(['id' => 0], $atts, 'eventora_event');
        $event = eventora_event((int) $atts['id']);
        if (!$event || 'publish' !== $event->post->post_status) {
            return '';
        }
        return '<div class="eventora eventora-single-card">' . eventora_template_html(
            'event-card',
            [
                'event'  => $event,
                'layout' => 'list',
            ]
        ) . '</div>';
    }

    /**
     * [eventora_calendar].
     *
     * @param array|string $atts Attributes.
     * @return string
     */
    public static function calendar($atts)
    {
        self::assets();
        $atts = shortcode_atts(
            [
                'category' => '',
                'type'     => '',
                'month'    => '',
            ],
            $atts,
            'eventora_calendar'
        );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only month navigation.
        $month = isset($_GET[self::P . 'month']) ? sanitize_text_field(wp_unslash($_GET[self::P . 'month'])) : $atts['month'];
        return Eventora_Calendar::render($month, $atts);
    }

    /**
     * [eventora_submit_event].
     *
     * @return string
     */
    public static function submit_event()
    {
        self::assets();
        return Eventora_Forms::event_form();
    }

    /**
     * [eventora_submit_organizer].
     *
     * @return string
     */
    public static function submit_organizer()
    {
        self::assets();
        return Eventora_Forms::simple_form('organizer');
    }

    /**
     * [eventora_submit_venue].
     *
     * @return string
     */
    public static function submit_venue()
    {
        self::assets();
        return Eventora_Forms::simple_form('venue');
    }

    /**
     * [eventora_dashboard].
     *
     * @return string
     */
    public static function dashboard()
    {
        self::assets();
        return Eventora_Dashboard::render();
    }

    /**
     * [eventora_registration id="123"].
     *
     * @param array|string $atts Attributes.
     * @return string
     */
    public static function registration($atts)
    {
        $atts  = shortcode_atts(['id' => 0], $atts, 'eventora_registration');
        $id    = absint($atts['id']) ? absint($atts['id']) : (int) get_the_ID();
        $post  = get_post($id);
        $event = ($post && 'publish' === $post->post_status) ? eventora_event($post) : null;
        if (!$event) {
            return '';
        }
        self::assets();
        return Eventora_Registration::form_html($event, true);
    }

    /**
     * [eventora_map].
     *
     * @param array|string $atts Attributes.
     * @return string
     */
    public static function map($atts)
    {
        return Eventora_Google::events_map_html(is_array($atts) ? $atts : []);
    }

    /**
     * [eventora_google_calendar].
     *
     * @param array|string $atts Attributes.
     * @return string
     */
    public static function google_calendar($atts)
    {
        return Eventora_Google::calendar_embed_html(is_array($atts) ? $atts : []);
    }

    /**
     * [eventora_subscribe].
     *
     * @param array|string $atts Attributes.
     * @return string
     */
    public static function subscribe($atts)
    {
        return Eventora_Google::subscribe_html(is_array($atts) ? $atts : []);
    }

    /**
     * [eventora_my_tickets].
     *
     * @return string
     */
    public static function my_tickets()
    {
        self::assets();
        return Eventora_Registration::my_tickets_html();
    }

    /**
     * [eventora_organizers].
     *
     * @param array|string $atts Attributes.
     * @return string
     */
    public static function organizers($atts)
    {
        return self::directory(Eventora_Post_Types::ORGANIZER, $atts, 'eventora_organizers');
    }

    /**
     * [eventora_venues].
     *
     * @param array|string $atts Attributes.
     * @return string
     */
    public static function venues($atts)
    {
        return self::directory(Eventora_Post_Types::VENUE, $atts, 'eventora_venues');
    }

    /**
     * Organizer / venue directory.
     *
     * @param string       $type Post type.
     * @param array|string $atts Attributes.
     * @param string       $tag  Shortcode.
     * @return string
     */
    private static function directory($type, $atts, $tag)
    {
        self::assets();
        $atts  = shortcode_atts(['show_events' => 'yes'], $atts, $tag);
        $posts = get_posts(
            [
                'post_type'      => $type,
                'post_status'    => 'publish',
                'posts_per_page' => 500,
                'orderby'        => 'title',
                'order'          => 'ASC',
                'no_found_rows'  => true,
            ]
        );
        return eventora_template_html(
            'directory',
            [
                'posts'       => $posts,
                'type'        => $type,
                'show_events' => self::yes($atts['show_events']),
            ]
        );
    }

    /**
     * [eventora_organizer id="..."].
     *
     * @param array|string $atts Attributes.
     * @return string
     */
    public static function organizer($atts)
    {
        self::assets();
        $atts = shortcode_atts(['id' => 0], $atts, 'eventora_organizer');
        return self::profile((int) $atts['id'], Eventora_Post_Types::ORGANIZER, true);
    }

    /**
     * [eventora_venue id="..."].
     *
     * @param array|string $atts Attributes.
     * @return string
     */
    public static function venue($atts)
    {
        self::assets();
        $atts = shortcode_atts(['id' => 0], $atts, 'eventora_venue');
        return self::profile((int) $atts['id'], Eventora_Post_Types::VENUE, true);
    }

    /**
     * Organizer / venue profile with events.
     *
     * @param int    $id         Post.
     * @param string $type       Post type.
     * @param bool   $with_intro Include the title and description.
     * @return string
     */
    public static function profile($id, $type, $with_intro)
    {
        $post = get_post($id);
        if (!$post || $type !== $post->post_type || 'publish' !== $post->post_status) {
            return '';
        }
        $key = Eventora_Post_Types::VENUE === $type ? 'venue' : 'organizer';
        $f   = Eventora_Query::clean_filters(
            [
                $key       => $post->ID,
                'per_page' => 20,
                'show'     => 'upcoming',
            ]
        );
        $upcoming = Eventora_Query::run($f);
        $f['show']  = 'past';
        $f['order'] = 'DESC';
        $f['per_page'] = 6;
        $past = Eventora_Query::run($f);
        return eventora_template_html(
            'profile',
            [
                'post'       => $post,
                'kind'       => $key,
                'upcoming'   => array_filter(array_map('eventora_event', $upcoming->posts)),
                'past'       => array_filter(array_map('eventora_event', $past->posts)),
                'with_intro' => $with_intro,
            ]
        );
    }
}
