<?php
/**
 * Google Maps and Google Calendar: venue and event maps, a map of all
 * events, map coordinates (with optional geocoding) and calendar
 * subscriptions.
 *
 * Nothing here contacts Google unless the site owner turns a map on,
 * adds an API key, or a visitor clicks a Google link.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Google
{
    /** Geocoding web service. */
    const GEOCODE_URL = 'https://maps.googleapis.com/maps/api/geocode/json';

    /** Maps JavaScript API loader. */
    const JS_URL = 'https://maps.googleapis.com/maps/api/js';

    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_action('init', [__CLASS__, 'register_assets']);
        add_action('eventora_geocode', [__CLASS__, 'geocode_post']);
        add_action('save_post_' . Eventora_Post_Types::EVENT, [__CLASS__, 'queue_geocode'], 50);
        add_action('save_post_' . Eventora_Post_Types::VENUE, [__CLASS__, 'queue_geocode'], 50);
        if (is_admin()) {
            add_action('add_meta_boxes', [__CLASS__, 'meta_boxes']);
            add_action('save_post', [__CLASS__, 'save_box'], 20, 2);
        }
    }

    /**
     * Browser API key (Maps JavaScript API and Maps Embed API).
     *
     * @return string
     */
    public static function key()
    {
        return trim((string) eventora_setting('google_maps_key', ''));
    }

    /**
     * Server key for the Geocoding API (falls back to the browser key).
     *
     * @return string
     */
    public static function server_key()
    {
        $key = trim((string) eventora_setting('google_geocode_key', ''));
        return '' !== $key ? $key : self::key();
    }

    /**
     * Should maps wait for a click before loading from Google?
     *
     * @return bool
     */
    public static function needs_consent()
    {
        return (bool) apply_filters('eventora_map_needs_consent', (bool) eventora_setting('map_consent', 1));
    }

    /**
     * Register the map script (enqueued only where a map is shown).
     *
     * @return void
     */
    public static function register_assets()
    {
        wp_register_script('eventora-maps', EVENTORA_URL . 'assets/eventora-maps.js', [], EVENTORA_VERSION, true);
        wp_localize_script(
            'eventora-maps',
            'eventoraMaps',
            [
                'key'      => self::key(),
                'mapId'    => (string) eventora_setting('google_map_id', ''),
                'api'      => self::JS_URL,
                'remember' => self::needs_consent() ? 1 : 0,
                'error'    => __('The map could not be loaded.', 'eventora'),
                'more'     => __('View event', 'eventora'),
                'title'    => __('Map', 'eventora'),
            ]
        );
    }

    /* ------------------------------------------------------------------
     * Coordinates
     * ------------------------------------------------------------------ */

    /**
     * Read stored coordinates of a post.
     *
     * @param int $post_id Post ID.
     * @return array|null [lat, lng]
     */
    public static function post_coords($post_id)
    {
        $lat = get_post_meta($post_id, '_eventora_lat', true);
        $lng = get_post_meta($post_id, '_eventora_lng', true);
        if ('' === $lat || '' === $lng || !is_numeric($lat) || !is_numeric($lng)) {
            return null;
        }
        return [(float) $lat, (float) $lng];
    }

    /**
     * Coordinates of an event: its own, else its venue's.
     *
     * @param Eventora_Event $event Event.
     * @return array|null
     */
    public static function event_coords($event)
    {
        $own = self::post_coords($event->id);
        if ($own) {
            return $own;
        }
        $venue = $event->venue();
        return $venue ? self::post_coords($venue->ID) : null;
    }

    /**
     * The address a post is placed by (own fields only).
     *
     * @param int $post_id Post ID.
     * @return string
     */
    public static function post_address($post_id)
    {
        $street = Eventora_Post_Types::VENUE === get_post_type($post_id) ? '_eventora_address' : '_eventora_location';
        $city   = trim(get_post_meta($post_id, '_eventora_postcode', true) . ' ' . get_post_meta($post_id, '_eventora_city', true));
        return implode(', ', array_filter([trim((string) get_post_meta($post_id, $street, true)), $city, trim((string) get_post_meta($post_id, '_eventora_country', true))]));
    }

    /**
     * Check a latitude / longitude pair.
     *
     * @param mixed $lat Latitude.
     * @param mixed $lng Longitude.
     * @return bool
     */
    public static function valid($lat, $lng)
    {
        return is_numeric($lat) && is_numeric($lng) && abs((float) $lat) <= 90 && abs((float) $lng) <= 180;
    }

    /**
     * Save coordinates with the address they belong to.
     *
     * @param int        $post_id Post ID.
     * @param float|null $lat     Latitude (null clears).
     * @param float|null $lng     Longitude.
     * @return void
     */
    public static function store($post_id, $lat, $lng)
    {
        if (null === $lat || null === $lng) {
            delete_post_meta($post_id, '_eventora_lat');
            delete_post_meta($post_id, '_eventora_lng');
        } else {
            update_post_meta($post_id, '_eventora_lat', (string) round((float) $lat, 7));
            update_post_meta($post_id, '_eventora_lng', (string) round((float) $lng, 7));
        }
        update_post_meta($post_id, '_eventora_geo_hash', md5(self::post_address($post_id)));
    }

    /**
     * After an event or venue is saved, look its address up in the
     * background (only with a key and when the address changed).
     *
     * @param int $post_id Post ID.
     * @return void
     */
    public static function queue_geocode($post_id)
    {
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
            return;
        }
        if (!wp_next_scheduled('eventora_geocode', [(int) $post_id])) {
            wp_schedule_single_event(time(), 'eventora_geocode', [(int) $post_id]);
        }
    }

    /**
     * Keep a post's coordinates in step with its address.
     *
     * @param int $post_id Post ID.
     * @return void
     */
    public static function geocode_post($post_id)
    {
        $post_id = (int) $post_id;
        if (!in_array(get_post_type($post_id), [Eventora_Post_Types::EVENT, Eventora_Post_Types::VENUE], true)) {
            return;
        }
        $address = self::post_address($post_id);
        if (md5($address) === (string) get_post_meta($post_id, '_eventora_geo_hash', true)) {
            return;
        }
        if ('' === $address) {
            // Events without their own address use the venue's place.
            self::store($post_id, null, null);
            return;
        }
        $found = (eventora_setting('google_geocode') && '' !== self::server_key()) ? self::geocode($address) : null;
        if (is_array($found)) {
            self::store($post_id, $found[0], $found[1]);
            return;
        }
        // The old pin belongs to the old address; maps fall back to it by name.
        self::store($post_id, null, null);
    }

    /**
     * Ask the Geocoding API for an address.
     *
     * @param string $address Address.
     * @return array|null|WP_Error [lat, lng], null when nothing was found.
     */
    public static function geocode($address)
    {
        $key = self::server_key();
        if ('' === $key || '' === trim($address)) {
            return null;
        }
        $url = add_query_arg(
            [
                'address' => rawurlencode($address),
                'key'     => rawurlencode($key),
            ],
            self::GEOCODE_URL
        );
        $res = wp_remote_get($url, ['timeout' => 8]);
        if (is_wp_error($res)) {
            return $res;
        }
        $body = json_decode((string) wp_remote_retrieve_body($res), true);
        if (!is_array($body)) {
            return new WP_Error('eventora_geocode', __('Google sent an empty answer.', 'eventora'));
        }
        if (isset($body['status']) && 'OK' !== $body['status']) {
            if ('ZERO_RESULTS' === $body['status']) {
                return null;
            }
            $msg = isset($body['error_message']) ? (string) $body['error_message'] : (string) $body['status'];
            return new WP_Error('eventora_geocode', $msg);
        }
        $loc = $body['results'][0]['geometry']['location'] ?? null;
        if (!is_array($loc) || !self::valid($loc['lat'] ?? null, $loc['lng'] ?? null)) {
            return null;
        }
        return [(float) $loc['lat'], (float) $loc['lng']];
    }

    /* ------------------------------------------------------------------
     * Admin: "Map location" box
     * ------------------------------------------------------------------ */

    /**
     * Register the box on events and venues.
     *
     * @return void
     */
    public static function meta_boxes()
    {
        foreach ([Eventora_Post_Types::EVENT, Eventora_Post_Types::VENUE] as $type) {
            add_meta_box('eventora-geo', __('Map location', 'eventora'), [__CLASS__, 'box'], $type, 'side', 'default');
        }
    }

    /**
     * Box markup.
     *
     * @param WP_Post $post Post.
     * @return void
     */
    public static function box($post)
    {
        wp_nonce_field('eventora_geo_' . $post->ID, 'eventora_geo_nonce');
        $coords  = self::post_coords($post->ID);
        $address = self::post_address($post->ID);
        $key     = self::key();
        ?>
        <div class="eventora-geo" data-key="<?php echo esc_attr($key); ?>" data-map-id="<?php echo esc_attr((string) eventora_setting('google_map_id', '')); ?>"
            data-empty="<?php esc_attr_e('Enter the address first.', 'eventora'); ?>"
            data-notfound="<?php esc_attr_e('Google could not find this address:', 'eventora'); ?>"
            data-error="<?php esc_attr_e('Google Maps could not be loaded. Check the API key and that the Maps JavaScript API is turned on.', 'eventora'); ?>">
            <p class="eventora-geo__row">
                <label><?php esc_html_e('Latitude', 'eventora'); ?><br>
                    <input type="text" inputmode="decimal" name="eventora_lat" class="widefat eventora-geo__lat" value="<?php echo esc_attr($coords ? (string) $coords[0] : ''); ?>" placeholder="53.3498"></label>
                <label><?php esc_html_e('Longitude', 'eventora'); ?><br>
                    <input type="text" inputmode="decimal" name="eventora_lng" class="widefat eventora-geo__lng" value="<?php echo esc_attr($coords ? (string) $coords[1] : ''); ?>" placeholder="-6.2603"></label>
            </p>
            <?php if ('' !== $key) : ?>
                <p><button type="button" class="button eventora-geo__find"><?php esc_html_e('Find from the address', 'eventora'); ?></button></p>
                <div class="eventora-geo__map" hidden></div>
                <p class="description eventora-geo__msg" aria-live="polite"><?php esc_html_e('Find the address, then drag the pin to the exact entrance if you like.', 'eventora'); ?></p>
            <?php else : ?>
                <p class="description">
                    <?php
                    printf(
                        /* translators: %s: link to the Maps and calendars settings */
                        esc_html__('Add a Google Maps API key in %s to find places automatically and show the map of all events. Without a key, maps are found by the address.', 'eventora'),
                        '<a href="' . esc_url(admin_url('edit.php?post_type=' . Eventora_Post_Types::EVENT . '&page=eventora-settings#eventora-tab-maps')) . '">' . esc_html__('Settings → Maps and calendars', 'eventora') . '</a>'
                    );
                    ?>
                </p>
                <?php if ('' !== $address) : ?>
                    <p><a href="<?php echo esc_url('https://www.google.com/maps/search/?api=1&query=' . rawurlencode($address)); ?>" target="_blank" rel="noopener"><?php esc_html_e('Look the address up on Google Maps', 'eventora'); ?></a></p>
                <?php endif; ?>
            <?php endif; ?>
            <?php if (Eventora_Post_Types::EVENT === $post->post_type) : ?>
                <p class="description"><?php esc_html_e('Leave empty when the event takes place at its venue: the venue’s location is used.', 'eventora'); ?></p>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Save the box. Runs after the address fields are saved.
     *
     * @param int     $post_id Post ID.
     * @param WP_Post $post    Post.
     * @return void
     */
    public static function save_box($post_id, $post)
    {
        if (!in_array($post->post_type, [Eventora_Post_Types::EVENT, Eventora_Post_Types::VENUE], true)) {
            return;
        }
        if (!isset($_POST['eventora_geo_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['eventora_geo_nonce'])), 'eventora_geo_' . $post_id)) {
            return;
        }
        if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || !current_user_can('edit_post', $post_id)) {
            return;
        }
        $lat = isset($_POST['eventora_lat']) ? str_replace(',', '.', trim(sanitize_text_field(wp_unslash($_POST['eventora_lat'])))) : '';
        $lng = isset($_POST['eventora_lng']) ? str_replace(',', '.', trim(sanitize_text_field(wp_unslash($_POST['eventora_lng'])))) : '';
        $old = self::post_coords($post_id);
        $same_address = md5(self::post_address($post_id)) === (string) get_post_meta($post_id, '_eventora_geo_hash', true);

        if ('' === $lat && '' === $lng) {
            if ($old) {
                self::store($post_id, null, null);
                // Look the address up again (with a key).
                delete_post_meta($post_id, '_eventora_geo_hash');
            }
            return;
        }
        if (!self::valid($lat, $lng)) {
            return;
        }
        $changed = !$old || abs($old[0] - (float) $lat) > 0.0000001 || abs($old[1] - (float) $lng) > 0.0000001;
        if ($changed || $same_address) {
            // A pin the editor set (or confirmed) for the address as it is now.
            self::store($post_id, (float) $lat, (float) $lng);
        }
    }

    /* ------------------------------------------------------------------
     * Embedded map of one place
     * ------------------------------------------------------------------ */

    /**
     * Embed URL of one place.
     *
     * @param string     $query  Name and address.
     * @param array|null $coords Coordinates when known.
     * @return string
     */
    public static function embed_url($query, $coords = null)
    {
        $zoom = max(3, min(20, (int) eventora_setting('map_zoom', 15)));
        $key  = self::key();
        if ('' !== $key) {
            $args = [
                'key'  => $key,
                'q'    => '' !== $query ? $query : implode(',', (array) $coords),
                'zoom' => $zoom,
            ];
            if ($coords) {
                $args['center'] = $coords[0] . ',' . $coords[1];
            }
            $url = 'https://www.google.com/maps/embed/v1/place?' . http_build_query($args, '', '&', PHP_QUERY_RFC3986);
        } else {
            $q   = $coords ? $coords[0] . ',' . $coords[1] . ' (' . $query . ')' : $query;
            $url = 'https://maps.google.com/maps?' . http_build_query(
                [
                    'q'      => $q,
                    'z'      => $zoom,
                    'output' => 'embed',
                ],
                '',
                '&',
                PHP_QUERY_RFC3986
            );
        }
        return (string) apply_filters('eventora_map_embed_url', $url, $query, $coords);
    }

    /**
     * Map of one place, with an optional "click to load" screen.
     *
     * @param string     $query  Name and address.
     * @param array|null $coords Coordinates.
     * @param string     $link   "Open in Google Maps" link.
     * @return string
     */
    public static function embed_html($query, $coords = null, $link = '')
    {
        if ('' === trim($query) && !$coords) {
            return '';
        }
        $src    = self::embed_url($query, $coords);
        $height = max(200, min(800, (int) eventora_setting('map_height', 360)));
        $title  = sprintf(
            /* translators: %s: place */
            __('Map: %s', 'eventora'),
            $query
        );
        $iframe = sprintf(
            '<iframe title="%1$s" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen src="%2$s"></iframe>',
            esc_attr($title),
            esc_url($src)
        );
        $out  = '<div class="eventora-gmap" style="--eventora-map-h:' . (int) $height . 'px">';
        if (self::needs_consent()) {
            wp_enqueue_script('eventora-maps');
            $out .= '<div class="eventora-gmap__consent" data-eventora-embed="' . esc_url($src) . '" data-title="' . esc_attr($title) . '">'
                . '<span class="eventora-icon eventora-icon--pin" aria-hidden="true"></span>'
                . '<p><strong>' . esc_html($query) . '</strong></p>'
                . '<button type="button" class="eventora-button eventora-button--primary eventora-gmap__load">' . esc_html__('Show the map', 'eventora') . '</button>'
                . '<p class="eventora-gmap__note">' . esc_html__('The map is loaded from Google, which may set cookies.', 'eventora') . ' '
                . '<a href="https://policies.google.com/privacy" target="_blank" rel="noopener">' . esc_html__('Google Privacy Policy', 'eventora') . '</a></p>'
                . '<noscript>' . $iframe . '</noscript>'
                . '</div>';
        } else {
            $out .= $iframe;
        }
        $out .= '</div>';
        if ($link) {
            $out .= '<p class="eventora-gmap__links"><a href="' . esc_url($link) . '" target="_blank" rel="noopener">' . esc_html__('Open in Google Maps', 'eventora') . '</a></p>';
        }
        return $out;
    }

    /**
     * Map on a single event page.
     *
     * @param Eventora_Event $event Event.
     * @return string
     */
    public static function event_map($event)
    {
        if (!eventora_setting('embed_map') || 'online' === $event->attendance()) {
            return '';
        }
        $address = $event->address_text();
        $venue   = $event->venue();
        $query   = trim(($venue ? get_the_title($venue) . ', ' : '') . $address, ', ');
        if ('' === $address) {
            return '';
        }
        return '<div class="eventora-map">' . self::embed_html($query, self::event_coords($event), $event->map_url()) . '</div>';
    }

    /**
     * Map on a venue page.
     *
     * @param WP_Post $venue Venue.
     * @return string
     */
    public static function venue_map($venue)
    {
        if (!eventora_setting('map_on_venue')) {
            return '';
        }
        $address = self::post_address($venue->ID);
        if ('' === $address) {
            return '';
        }
        $query = get_the_title($venue) . ', ' . $address;
        $link  = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($query);
        return '<div class="eventora eventora-map eventora-map--venue">' . self::embed_html($query, self::post_coords($venue->ID), $link) . '</div>';
    }

    /* ------------------------------------------------------------------
     * Map of all events
     * ------------------------------------------------------------------ */

    /**
     * Pins for upcoming in-person events.
     *
     * @param array $atts category, type, venue, limit.
     * @return array
     */
    public static function pins($atts)
    {
        $q = Eventora_Query::run(
            Eventora_Query::clean_filters(
                [
                    'show'     => 'upcoming',
                    'category' => $atts['category'] ?? '',
                    'type'     => $atts['type'] ?? '',
                    'per_page' => max(1, min(100, (int) ($atts['limit'] ?? 100))),
                ]
            )
        );
        $pins   = [];
        $places = [];
        foreach ($q->posts as $post) {
            $event = eventora_event($post);
            if (!$event || 'online' === $event->attendance() || 'cancelled' === $event->status()) {
                continue;
            }
            $coords  = self::event_coords($event);
            $address = $event->address_text();
            if (!$coords && '' === $address) {
                continue;
            }
            $thumb = get_the_post_thumbnail_url($post, 'medium');
            $cats  = get_the_terms($post, Eventora_Post_Types::CATEGORY);
            $key   = $coords ? $coords[0] . ',' . $coords[1] : $address;
            $pin   = [
                'title' => wp_strip_all_tags(get_the_title($post)),
                'url'   => (string) get_permalink($post),
                'date'  => $event->date_text(true),
                'place' => $event->place_text(),
                'img'   => $thumb ? (string) $thumb : '',
                'hue'   => eventora_hue($cats && !is_wp_error($cats) ? (int) $cats[0]->term_id : (int) $post->ID),
            ];
            // Several events at one place share one pin.
            if (isset($places[$key])) {
                $pins[$places[$key]]['events'][] = $pin;
                continue;
            }
            $places[$key] = count($pins);
            $pins[]       = [
                'lat'     => $coords ? $coords[0] : null,
                'lng'     => $coords ? $coords[1] : null,
                'address' => $coords ? '' : $address,
                'events'  => [$pin],
            ];
        }
        return (array) apply_filters('eventora_map_pins', $pins, $atts);
    }

    /**
     * [eventora_map] markup.
     *
     * @param array $atts Attributes.
     * @return string
     */
    public static function events_map_html($atts)
    {
        $atts = shortcode_atts(
            [
                'category' => '',
                'type'     => '',
                'limit'    => 100,
                'height'   => (int) eventora_setting('map_height', 360) + 80,
            ],
            $atts,
            'eventora_map'
        );
        if ('' === self::key()) {
            if (current_user_can('manage_options')) {
                return '<div class="eventora eventora-notice">' . sprintf(
                    /* translators: %s: settings link */
                    esc_html__('The map of events needs a Google Maps API key. Add it in %s. (Only administrators see this message.)', 'eventora'),
                    '<a href="' . esc_url(admin_url('edit.php?post_type=' . Eventora_Post_Types::EVENT . '&page=eventora-settings#eventora-tab-maps')) . '">' . esc_html__('Settings → Maps and calendars', 'eventora') . '</a>'
                ) . '</div>';
            }
            return '';
        }
        $pins = self::pins($atts);
        wp_enqueue_style('eventora');
        wp_enqueue_script('eventora-maps');
        $height = max(240, min(1000, (int) $atts['height']));
        $count  = 0;
        foreach ($pins as $p) {
            $count += count($p['events']);
        }
        ob_start();
        ?>
        <div class="eventora eventora-events-map" style="--eventora-map-h:<?php echo (int) $height; ?>px">
            <?php if (!$pins) : ?>
                <p class="eventora-notice"><?php esc_html_e('No upcoming events with a place to show on the map.', 'eventora'); ?></p>
            <?php else : ?>
                <div class="eventora-gmap eventora-gmap--multi" data-eventora-pins="<?php echo esc_attr((string) wp_json_encode($pins)); ?>">
                    <?php if (self::needs_consent()) : ?>
                        <div class="eventora-gmap__consent">
                            <span class="eventora-icon eventora-icon--pin" aria-hidden="true"></span>
                            <p><strong>
                                <?php
                                /* translators: %s: number of events */
                                echo esc_html(sprintf(_n('%s upcoming event on the map', '%s upcoming events on the map', $count, 'eventora'), number_format_i18n($count)));
                                ?>
                            </strong></p>
                            <button type="button" class="eventora-button eventora-button--primary eventora-gmap__load"><?php esc_html_e('Show the map', 'eventora'); ?></button>
                            <p class="eventora-gmap__note"><?php esc_html_e('The map is loaded from Google, which may set cookies.', 'eventora'); ?> <a href="https://policies.google.com/privacy" target="_blank" rel="noopener"><?php esc_html_e('Google Privacy Policy', 'eventora'); ?></a></p>
                        </div>
                    <?php endif; ?>
                    <div class="eventora-gmap__canvas" role="region" aria-label="<?php esc_attr_e('Map of upcoming events', 'eventora'); ?>"></div>
                </div>
                <ul class="eventora-events-map__list screen-reader-text">
                    <?php foreach ($pins as $eventora_pin) : ?>
                        <?php foreach ($eventora_pin['events'] as $eventora_ev) : ?>
                            <li><a href="<?php echo esc_url($eventora_ev['url']); ?>"><?php echo esc_html($eventora_ev['title']); ?></a> – <?php echo esc_html($eventora_ev['date'] . ', ' . $eventora_ev['place']); ?></li>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    /* ------------------------------------------------------------------
     * Calendar subscription
     * ------------------------------------------------------------------ */

    /**
     * Feed URL (optionally one category).
     *
     * @param string $category Category slug.
     * @return string
     */
    public static function feed_url($category = '')
    {
        $args = ['eventora_ics' => 'feed'];
        if ('' !== $category) {
            $args['category'] = sanitize_title($category);
        }
        return add_query_arg($args, home_url('/'));
    }

    /**
     * "Subscribe in Google Calendar" URL of a feed.
     *
     * @param string $feed Feed URL.
     * @return string
     */
    public static function google_subscribe_url($feed)
    {
        return 'https://calendar.google.com/calendar/render?cid=' . rawurlencode(self::webcal($feed));
    }

    /**
     * webcal:// version of a feed URL (opens Apple Calendar and Outlook).
     *
     * @param string $feed Feed URL.
     * @return string
     */
    public static function webcal($feed)
    {
        return (string) preg_replace('#^https?://#i', 'webcal://', $feed);
    }

    /**
     * [eventora_subscribe] buttons.
     *
     * @param array $atts category, title.
     * @return string
     */
    public static function subscribe_html($atts)
    {
        if (!eventora_setting('ics_feed')) {
            return current_user_can('manage_options') ? '<div class="eventora eventora-notice">' . esc_html__('Turn on the calendar feed in Settings → Event page to offer calendar subscriptions. (Only administrators see this message.)', 'eventora') . '</div>' : '';
        }
        $atts = shortcode_atts(
            [
                'category' => '',
                'title'    => __('Never miss an event', 'eventora'),
                'compact'  => 'no',
            ],
            $atts,
            'eventora_subscribe'
        );
        wp_enqueue_style('eventora');
        wp_enqueue_script('eventora-maps');
        $feed    = self::feed_url((string) $atts['category']);
        $compact = in_array(strtolower((string) $atts['compact']), ['yes', '1', 'true'], true);
        ob_start();
        ?>
        <div class="eventora eventora-subscribe<?php echo $compact ? ' eventora-subscribe--compact' : ''; ?>">
            <?php if (!$compact) : ?>
                <span class="eventora-subscribe__icon eventora-icon eventora-icon--calendar" aria-hidden="true"></span>
                <div class="eventora-subscribe__text">
                    <?php if ('' !== $atts['title']) : ?>
                        <strong><?php echo esc_html($atts['title']); ?></strong>
                    <?php endif; ?>
                    <span><?php esc_html_e('Add all upcoming events to your calendar. New events appear there by themselves.', 'eventora'); ?></span>
                </div>
            <?php endif; ?>
            <div class="eventora-subscribe__actions">
                <a class="eventora-button eventora-button--primary" href="<?php echo esc_url(self::google_subscribe_url($feed)); ?>" target="_blank" rel="noopener nofollow"><?php esc_html_e('Google Calendar', 'eventora'); ?></a>
                <a class="eventora-button" href="<?php echo esc_url(self::webcal($feed), ['webcal', 'https', 'http']); ?>" rel="nofollow"><?php esc_html_e('Apple / Outlook', 'eventora'); ?></a>
                <button type="button" class="eventora-button eventora-subscribe__copy" data-copy="<?php echo esc_attr($feed); ?>" data-done="<?php esc_attr_e('Link copied', 'eventora'); ?>"><?php esc_html_e('Copy link', 'eventora'); ?></button>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * [eventora_google_calendar]: a public Google Calendar shown on the page.
     *
     * @param array $atts id, mode, height, title.
     * @return string
     */
    public static function calendar_embed_html($atts)
    {
        $atts = shortcode_atts(
            [
                'id'     => (string) eventora_setting('gcal_embed_id', ''),
                'mode'   => 'month',
                'height' => 600,
                'title'  => '',
            ],
            $atts,
            'eventora_google_calendar'
        );
        $ids = array_filter(array_map('trim', explode(',', (string) $atts['id'])));
        $ids = array_filter(
            $ids,
            static function ($id) {
                return (bool) preg_match('/^[A-Za-z0-9._%+\-#]+@[A-Za-z0-9.\-]+$/', $id);
            }
        );
        if (!$ids) {
            return current_user_can('manage_options') ? '<div class="eventora eventora-notice">' . esc_html__('Add the ID of a public Google Calendar (Google Calendar → Settings → Integrate calendar → Calendar ID) in Settings → Maps and calendars, or as id="…" in the shortcode. (Only administrators see this message.)', 'eventora') . '</div>' : '';
        }
        $modes = [
            'month'  => 'MONTH',
            'week'   => 'WEEK',
            'agenda' => 'AGENDA',
        ];
        $query = 'ctz=' . rawurlencode(wp_timezone_string()) . '&mode=' . ($modes[$atts['mode']] ?? 'MONTH') . '&showPrint=0&showTitle=' . ('' !== $atts['title'] ? '1&title=' . rawurlencode($atts['title']) : '0') . '&hl=' . rawurlencode(substr(get_locale(), 0, 2));
        foreach ($ids as $id) {
            $query .= '&src=' . rawurlencode($id);
        }
        $src    = 'https://calendar.google.com/calendar/embed?' . $query;
        $height = max(300, min(1200, (int) $atts['height']));
        $title  = '' !== $atts['title'] ? $atts['title'] : __('Google Calendar', 'eventora');
        $iframe = sprintf('<iframe title="%1$s" loading="lazy" src="%2$s"></iframe>', esc_attr($title), esc_url($src));
        $out    = '<div class="eventora eventora-gcal"><div class="eventora-gmap eventora-gmap--calendar" style="--eventora-map-h:' . (int) $height . 'px">';
        if (self::needs_consent()) {
            wp_enqueue_script('eventora-maps');
            $out .= '<div class="eventora-gmap__consent" data-eventora-embed="' . esc_url($src) . '" data-title="' . esc_attr($title) . '">'
                . '<span class="eventora-icon eventora-icon--calendar" aria-hidden="true"></span>'
                . '<p><strong>' . esc_html($title) . '</strong></p>'
                . '<button type="button" class="eventora-button eventora-button--primary eventora-gmap__load">' . esc_html__('Show the calendar', 'eventora') . '</button>'
                . '<p class="eventora-gmap__note">' . esc_html__('The calendar is loaded from Google, which may set cookies.', 'eventora') . ' <a href="https://policies.google.com/privacy" target="_blank" rel="noopener">' . esc_html__('Google Privacy Policy', 'eventora') . '</a></p>'
                . '<noscript>' . $iframe . '</noscript></div>';
        } else {
            $out .= $iframe;
        }
        wp_enqueue_style('eventora');
        return $out . '</div></div>';
    }

    /**
     * "Google Calendar · .ics" links for a booking card.
     *
     * @param Eventora_Event $event Event.
     * @return string
     */
    public static function add_links_html($event)
    {
        if (!$event || $event->has_ended() || 'cancelled' === $event->status()) {
            return '';
        }
        $gcal = $event->google_calendar_url();
        if (!$gcal) {
            return '';
        }
        return '<span class="eventora-addcal eventora-addcal--small">'
            . '<a href="' . esc_url($gcal) . '" target="_blank" rel="noopener nofollow">' . esc_html__('Google Calendar', 'eventora') . '</a>'
            . '<a href="' . esc_url($event->ics_url()) . '" rel="nofollow">' . esc_html__('Apple / Outlook (.ics)', 'eventora') . '</a>'
            . '</span>';
    }
}
