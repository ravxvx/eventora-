<?php
/**
 * Front end: assets, single pages, archives, schema.org and .ics.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Frontend
{
    /** @var bool */
    private static $in_content = false;

    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_action('init', [__CLASS__, 'register_assets']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue']);
        add_filter('the_content', [__CLASS__, 'content'], 20);
        add_action('wp_head', [__CLASS__, 'schema']);
        add_action('template_redirect', [__CLASS__, 'ics'], 1);
        add_action('pre_get_posts', [__CLASS__, 'archives']);
        add_action('wp_head', [__CLASS__, 'feed_link']);
        add_filter('body_class', [__CLASS__, 'body_class']);
        add_filter('render_block_core/post-featured-image', [__CLASS__, 'hide_theme_image_block'], 10, 3);
        add_filter('post_thumbnail_html', [__CLASS__, 'hide_theme_image'], 10, 2);
        add_action('wp_enqueue_scripts', [__CLASS__, 'hero_script'], 30);
    }

    /** @var bool Drawing our own header image. */
    private static $hero_image = false;

    /**
     * Does the compact event header replace the theme image here?
     *
     * @param int $post_id Post.
     * @return bool
     */
    private static function hero_replaces($post_id)
    {
        return !self::$hero_image && eventora_setting('event_hero', 1) && eventora_setting('single_details') && is_singular(Eventora_Post_Types::EVENT) && (int) $post_id === (int) get_queried_object_id();
    }

    /**
     * Block themes: no big featured image above the event.
     *
     * @param string   $content  Block HTML.
     * @param array    $block    Block.
     * @param WP_Block $instance Block instance.
     * @return string
     */
    public static function hide_theme_image_block($content, $block, $instance = null)
    {
        $post_id = ($instance && isset($instance->context['postId'])) ? (int) $instance->context['postId'] : (int) get_the_ID();
        return self::hero_replaces($post_id) ? '' : $content;
    }

    /**
     * Classic themes: same, for the_post_thumbnail().
     *
     * @param string $html    Image HTML.
     * @param int    $post_id Post.
     * @return string
     */
    public static function hide_theme_image($html, $post_id)
    {
        return (self::hero_replaces($post_id) && !self::$in_content && did_action('wp_head')) ? '' : $html;
    }

    /**
     * Image for the event header.
     *
     * @param Eventora_Event $event Event.
     * @return string
     */
    public static function hero_image($event)
    {
        if (!has_post_thumbnail($event->post)) {
            return '';
        }
        self::$hero_image = true;
        $html = get_the_post_thumbnail(
            $event->post,
            'large',
            [
                'class'         => 'eventora-hero__img',
                'loading'       => 'eager',
                'fetchpriority' => 'high',
                'sizes'         => '(max-width: 700px) 100vw, 420px',
            ]
        );
        self::$hero_image = false;
        return (string) $html;
    }

    /**
     * Live countdown on event pages.
     *
     * @return void
     */
    public static function hero_script()
    {
        if (!is_singular(Eventora_Post_Types::EVENT) || !eventora_setting('event_hero', 1)) {
            return;
        }
        wp_enqueue_script('eventora');
        wp_localize_script(
            'eventora',
            'eventoraCountdown',
            [
                /* translators: %d: days */
                'days'  => __('Starts in %d days', 'eventora'),
                /* translators: %d: days */
                'day'   => __('Starts in %d day', 'eventora'),
                /* translators: %s: hours and minutes */
                'soon'  => __('Starts in %s', 'eventora'),
                'live'  => __('Happening now', 'eventora'),
            ]
        );
    }

    /**
     * Register (not enqueue) assets; shortcodes and blocks enqueue them when used.
     *
     * @return void
     */
    public static function register_assets()
    {
        wp_register_style('eventora', EVENTORA_URL . 'assets/eventora.css', [], EVENTORA_VERSION);
        wp_register_script('eventora', EVENTORA_URL . 'assets/eventora.js', [], EVENTORA_VERSION, true);
        wp_localize_script(
            'eventora',
            'eventoraData',
            [
                'ajax'    => admin_url('admin-ajax.php'),
                'loading' => __('Loading events…', 'eventora'),
                'error'   => __('Something went wrong. Please try again.', 'eventora'),
                'confirm' => __('Are you sure? This cannot be undone.', 'eventora'),
            ]
        );
    }

    /**
     * Styles on event, organizer and venue pages.
     *
     * @return void
     */
    public static function enqueue()
    {
        if (self::is_eventora_view() || self::page_uses_eventora()) {
            wp_enqueue_style('eventora');
        }
    }

    /**
     * Does the current page contain an Eventora shortcode, block or
     * Elementor widget? Then load the styles in <head> (no flash of
     * unstyled content).
     *
     * @return bool
     */
    private static function page_uses_eventora()
    {
        if (!is_singular()) {
            return false;
        }
        $post = get_queried_object();
        if (!$post instanceof WP_Post) {
            return false;
        }
        if (false !== strpos($post->post_content, '[eventora_') || false !== strpos($post->post_content, '<!-- wp:eventora/')) {
            return true;
        }
        $elementor = get_post_meta($post->ID, '_elementor_data', true);
        return is_string($elementor) && (false !== strpos($elementor, '[eventora_') || false !== strpos($elementor, '"widgetType":"eventora-'));
    }

    /**
     * Single event / organizer / venue, or an event archive.
     *
     * @return bool
     */
    public static function is_eventora_view()
    {
        return is_singular([Eventora_Post_Types::EVENT, Eventora_Post_Types::ORGANIZER, Eventora_Post_Types::VENUE])
            || is_post_type_archive(Eventora_Post_Types::EVENT)
            || is_tax([Eventora_Post_Types::CATEGORY, Eventora_Post_Types::TYPE]);
    }

    /**
     * Body classes.
     *
     * @param array $classes Classes.
     * @return array
     */
    public static function body_class($classes)
    {
        if (self::is_eventora_view()) {
            $classes[] = 'eventora-page';
        }
        return $classes;
    }

    /**
     * Add details around the content of single events, organizers and venues.
     *
     * @param string $content Content.
     * @return string
     */
    public static function content($content)
    {
        if (self::$in_content || is_admin() || is_feed() || !is_singular() || doing_filter('get_the_excerpt')) {
            return $content;
        }
        $post = get_post();
        if (!$post || (int) $post->ID !== (int) get_queried_object_id()) {
            return $content;
        }
        if (!in_array($post->post_type, [Eventora_Post_Types::EVENT, Eventora_Post_Types::ORGANIZER, Eventora_Post_Types::VENUE], true)) {
            return $content;
        }
        if (!apply_filters('eventora_add_content', true, $post)) {
            return $content;
        }

        self::$in_content = true;
        if (Eventora_Post_Types::EVENT === $post->post_type) {
            $event = eventora_event($post);
            if ($event) {
                $extra = Eventora_Registration::form_html($event) . self::more_dates_html($event);
                if (eventora_setting('single_details')) {
                    $hero    = eventora_setting('event_hero', 1) ? eventora_template_html('event-hero', ['event' => $event]) : '';
                    $before  = $hero . eventora_template_html(
                        'event-details',
                        [
                            'event'  => $event,
                            'custom' => self::custom_values($event->id),
                        ]
                    );
                    $after   = eventora_template_html('event-after', ['event' => $event]);
                    $content = $before . '<div class="eventora-content">' . $content . '</div>' . $extra . $after;
                } else {
                    $content .= $extra;
                }
                $content = Eventora_Registration::booking_html($event) . $content;
            }
        } else {
            if (Eventora_Post_Types::VENUE === $post->post_type) {
                $content .= Eventora_Google::venue_map($post);
            }
            $content .= Eventora_Shortcodes::profile($post->ID, $post->post_type, false);
        }
        self::$in_content = false;
        return $content;
    }

    /**
     * Other upcoming dates of a repeating event.
     *
     * @param Eventora_Event $event Event.
     * @return string
     */
    public static function more_dates_html($event)
    {
        $items = [];
        foreach (Eventora_Recurring::series($event->id) as $post) {
            if ((int) $post->ID === (int) $event->id || (int) get_post_meta($post->ID, '_eventora_end_ts', true) < time()) {
                continue;
            }
            $other = eventora_event($post);
            if ($other) {
                $items[] = '<li><a href="' . esc_url(get_permalink($post)) . '">' . esc_html($other->date_text()) . '</a></li>';
            }
            if (count($items) >= (int) apply_filters('eventora_more_dates_limit', 8)) {
                break;
            }
        }
        if (!$items) {
            return '';
        }
        return '<section class="eventora eventora-more-dates"><h2 class="eventora-section-title">' . esc_html__('More dates', 'eventora') . '</h2><ul>' . implode('', $items) . '</ul></section>';
    }

    /**
     * Public custom fields made in the field editor.
     *
     * @param int $post_id Event.
     * @return array label => HTML value.
     */
    public static function custom_values($post_id)
    {
        $out = [];
        foreach (Eventora_Fields::get('event') as $field) {
            if (empty($field['custom']) || empty($field['public'])) {
                continue;
            }
            $value = get_post_meta($post_id, $field['meta'], true);
            if ('' === $value || [] === $value || null === $value) {
                continue;
            }
            switch ($field['type']) {
                case 'url':
                    $html = '<a href="' . esc_url($value) . '" target="_blank" rel="noopener">' . esc_html(preg_replace('#^https?://#', '', (string) $value)) . '</a>';
                    break;
                case 'email':
                    $html = '<a href="' . esc_url('mailto:' . antispambot($value)) . '">' . esc_html(antispambot($value)) . '</a>';
                    break;
                case 'checkbox':
                    $html = esc_html__('Yes', 'eventora');
                    break;
                case 'date':
                    $html = esc_html(wp_date(get_option('date_format'), strtotime($value . ' 12:00:00')));
                    break;
                case 'multiselect':
                    $html = esc_html(implode(', ', (array) $value));
                    break;
                case 'textarea':
                    $html = nl2br(esc_html($value));
                    break;
                default:
                    $html = esc_html((string) $value);
            }
            $out[$field['label']] = $html;
        }
        return $out;
    }

    /**
     * JSON-LD on single events.
     *
     * @return void
     */
    public static function schema()
    {
        if (!eventora_setting('schema') || !is_singular(Eventora_Post_Types::EVENT)) {
            return;
        }
        $event = eventora_event(get_queried_object());
        if (!$event) {
            return;
        }
        $data = $event->schema();
        if ($data) {
            echo '<script type="application/ld+json">' . wp_json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . "</script>\n";
        }
    }

    /**
     * Calendar feed link in <head>.
     *
     * @return void
     */
    public static function feed_link()
    {
        if (eventora_setting('ics_feed') && self::is_eventora_view()) {
            printf(
                '<link rel="alternate" type="text/calendar" title="%s" href="%s">' . "\n",
                esc_attr(get_bloginfo('name') . ' – ' . __('Events', 'eventora')),
                esc_url(add_query_arg('eventora_ics', 'feed', home_url('/')))
            );
        }
    }

    /**
     * Upcoming-first ordering on event archives and taxonomy pages.
     *
     * @param WP_Query $q Query.
     * @return void
     */
    public static function archives($q)
    {
        if (is_admin() || !$q->is_main_query()) {
            return;
        }
        if (!$q->is_post_type_archive(Eventora_Post_Types::EVENT) && !$q->is_tax([Eventora_Post_Types::CATEGORY, Eventora_Post_Types::TYPE])) {
            return;
        }
        $meta = [
            'eventora_start' => [
                'key'     => '_eventora_start_ts',
                'compare' => 'EXISTS',
                'type'    => 'NUMERIC',
            ],
        ];
        if (eventora_setting('hide_past')) {
            $meta[] = [
                'key'     => '_eventora_end_ts',
                'value'   => time(),
                'compare' => '>=',
                'type'    => 'NUMERIC',
            ];
        }
        $q->set('meta_query', $meta);
        $q->set('orderby', ['eventora_start' => 'ASC']);
    }

    /**
     * Serve .ics for one event (?eventora_ics=ID) or the feed (?eventora_ics=feed).
     *
     * @return void
     */
    public static function ics()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public, read-only download.
        if (!isset($_GET['eventora_ics'])) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public, read-only download.
        $which = sanitize_key(wp_unslash($_GET['eventora_ics']));
        $events = [];
        $name   = 'events';
        $term   = null;

        if ('feed' === $which) {
            if (!eventora_setting('ics_feed')) {
                return;
            }
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public, read-only feed.
            $category = isset($_GET['category']) ? sanitize_title(wp_unslash($_GET['category'])) : '';
            $q = Eventora_Query::run(
                Eventora_Query::clean_filters(
                    [
                        'show'      => 'upcoming',
                        'per_page'  => 100,
                        'cancelled' => 'yes',
                        'category'  => $category,
                    ]
                )
            );
            if ('' !== $category) {
                $term = get_term_by('slug', $category, Eventora_Post_Types::CATEGORY);
                $name = $term ? 'events-' . $term->slug : $name;
            }
            $events = array_filter(array_map('eventora_event', $q->posts));
        } else {
            $event = eventora_event((int) $which);
            if (!$event || 'publish' !== $event->post->post_status || post_password_required($event->post)) {
                return;
            }
            $events = [$event];
            $name   = $event->post->post_name;
        }

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Eventora//' . self::ics_text(get_bloginfo('name')) . '//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:' . self::ics_text(get_bloginfo('name') . ($term ? ' – ' . $term->name : '')),
        ];
        if ('feed' === $which) {
            // Ask calendar apps to check for new events a few times a day.
            $lines[] = 'REFRESH-INTERVAL;VALUE=DURATION:PT6H';
            $lines[] = 'X-PUBLISHED-TTL:PT6H';
        }
        foreach ($events as $event) {
            $lines = array_merge($lines, self::ics_event($event));
        }
        $lines[] = 'END:VCALENDAR';

        $out = '';
        foreach ($lines as $line) {
            $out .= self::ics_fold($line) . "\r\n";
        }

        nocache_headers();
        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: ' . ('feed' === $which ? 'inline' : 'attachment') . '; filename="' . sanitize_file_name($name) . '.ics"');
        echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCalendar text, escaped by ics_text().
        exit;
    }

    /**
     * VEVENT lines.
     *
     * @param Eventora_Event $event Event.
     * @return array
     */
    private static function ics_event($event)
    {
        $start = $event->start();
        if (!$start) {
            return [];
        }
        $end   = $event->end() ? $event->end() : $start;
        $utc   = new DateTimeZone('UTC');
        $lines = [
            'BEGIN:VEVENT',
            'UID:eventora-' . $event->id . '@' . wp_parse_url(home_url(), PHP_URL_HOST),
            'DTSTAMP:' . gmdate('Ymd\THis\Z'),
            'LAST-MODIFIED:' . get_post_modified_time('Ymd\THis\Z', true, $event->post),
        ];
        if ($event->is_all_day()) {
            $lines[] = 'DTSTART;VALUE=DATE:' . $start->format('Ymd');
            $lines[] = 'DTEND;VALUE=DATE:' . $end->modify('+1 day')->format('Ymd');
        } else {
            $lines[] = 'DTSTART:' . $start->setTimezone($utc)->format('Ymd\THis\Z');
            $lines[] = 'DTEND:' . $end->setTimezone($utc)->format('Ymd\THis\Z');
        }
        $lines[] = 'SUMMARY:' . self::ics_text(wp_strip_all_tags(get_the_title($event->post)));
        $desc    = wp_trim_words(wp_strip_all_tags(strip_shortcodes($event->post->post_content)), 80);
        $lines[] = 'DESCRIPTION:' . self::ics_text(trim($desc . "\n\n" . get_permalink($event->post)));
        $lines[] = 'URL:' . get_permalink($event->post);
        $location = 'online' === $event->attendance() ? ($event->online_url_public() ? $event->online_url_public() : __('Online', 'eventora')) : trim(($event->venue() ? $event->venue()->post_title . ', ' : '') . $event->address_text(), ', ');
        if ($location) {
            $lines[] = 'LOCATION:' . self::ics_text($location);
        }
        if ('cancelled' === $event->status()) {
            $lines[] = 'STATUS:CANCELLED';
        } else {
            $lines[] = 'STATUS:CONFIRMED';
        }
        $lines[] = 'END:VEVENT';
        return $lines;
    }

    /**
     * Escape iCalendar text.
     *
     * @param string $text Text.
     * @return string
     */
    private static function ics_text($text)
    {
        $text = html_entity_decode((string) $text, ENT_QUOTES, 'UTF-8');
        $text = str_replace(['\\', ';', ',', "\r\n", "\r", "\n"], ['\\\\', '\;', '\,', '\n', '\n', '\n'], $text);
        return $text;
    }

    /**
     * Fold long lines at 75 octets (RFC 5545).
     *
     * @param string $line Line.
     * @return string
     */
    private static function ics_fold($line)
    {
        if (strlen($line) <= 75) {
            return $line;
        }
        $out   = '';
        $chunk = '';
        $len   = 0;
        $limit = 75;
        $chars = preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY);
        foreach ($chars as $char) {
            $bytes = strlen($char);
            if ($len + $bytes > $limit) {
                $out  .= $chunk . "\r\n ";
                $chunk = '';
                $len   = 0;
                $limit = 74;
            }
            $chunk .= $char;
            $len   += $bytes;
        }
        return $out . $chunk;
    }
}
