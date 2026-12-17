<?php
/**
 * One event: dates, place, tickets and links.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Event
{
    /** @var WP_Post */
    public $post;

    /** @var int */
    public $id;

    /**
     * Constructor.
     *
     * @param WP_Post $post Event post.
     */
    public function __construct(WP_Post $post)
    {
        $this->post = $post;
        $this->id   = (int) $post->ID;
    }

    /**
     * Event statuses (schema.org EventStatusType).
     *
     * @return array
     */
    public static function statuses()
    {
        return [
            'scheduled'   => __('Scheduled', 'eventora'),
            'cancelled'   => __('Cancelled', 'eventora'),
            'postponed'   => __('Postponed', 'eventora'),
            'rescheduled' => __('Rescheduled', 'eventora'),
            'moved'       => __('Moved online', 'eventora'),
        ];
    }

    /**
     * Meta value.
     *
     * @param string $key Meta key without the _eventora_ prefix.
     * @return string
     */
    public function meta($key)
    {
        $value = get_post_meta($this->id, '_eventora_' . $key, true);
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * Time zone of the event.
     *
     * @return DateTimeZone
     */
    public function timezone()
    {
        return self::timezone_for($this->id);
    }

    /**
     * Time zone of an event by ID.
     *
     * @param int $post_id Post.
     * @return DateTimeZone
     */
    public static function timezone_for($post_id)
    {
        if ('event' === eventora_setting('timezone_mode')) {
            $tz = (string) get_post_meta($post_id, '_eventora_timezone', true);
            if ($tz && in_array($tz, timezone_identifiers_list(), true)) {
                return new DateTimeZone($tz);
            }
        }
        return wp_timezone();
    }

    /**
     * Recalculate the UTC timestamps used for sorting and filtering.
     *
     * @param int $post_id Post.
     * @return void
     */
    public static function refresh_timestamps($post_id)
    {
        $tz    = self::timezone_for($post_id);
        $start = (string) get_post_meta($post_id, '_eventora_start', true);
        $end   = (string) get_post_meta($post_id, '_eventora_end', true);
        if ('' === $start) {
            delete_post_meta($post_id, '_eventora_start_ts');
            delete_post_meta($post_id, '_eventora_end_ts');
            return;
        }
        try {
            $s = new DateTimeImmutable($start, $tz);
            $e = new DateTimeImmutable('' !== $end ? $end : $start, $tz);
        } catch (Exception $ex) {
            return;
        }
        update_post_meta($post_id, '_eventora_start_ts', $s->getTimestamp());
        update_post_meta($post_id, '_eventora_end_ts', max($s->getTimestamp(), $e->getTimestamp()));
    }

    /**
     * Keep a combined, searchable location string (own address + venue).
     *
     * @param int $post_id Event.
     * @return void
     */
    public static function refresh_search_location($post_id)
    {
        $parts = [];
        foreach (['location', 'city', 'postcode', 'country'] as $k) {
            $parts[] = (string) get_post_meta($post_id, '_eventora_' . $k, true);
        }
        $venue = (int) get_post_meta($post_id, '_eventora_venue_id', true);
        if ($venue && get_post($venue)) {
            $parts[] = get_the_title($venue);
            foreach (['address', 'city', 'postcode', 'country'] as $k) {
                $parts[] = (string) get_post_meta($venue, '_eventora_' . $k, true);
            }
        }
        if ('online' === get_post_meta($post_id, '_eventora_attendance', true)) {
            $parts[] = 'online';
        }
        update_post_meta($post_id, '_eventora_search_location', trim(implode(' ', array_filter($parts))));
    }

    /**
     * Start as DateTimeImmutable in the event's time zone.
     *
     * @return DateTimeImmutable|null
     */
    public function start()
    {
        return $this->date('start');
    }

    /**
     * End as DateTimeImmutable in the event's time zone.
     *
     * @return DateTimeImmutable|null
     */
    public function end()
    {
        return $this->date('end');
    }

    /**
     * Helper for start()/end().
     *
     * @param string $which start|end.
     * @return DateTimeImmutable|null
     */
    private function date($which)
    {
        $ts = (int) $this->meta($which . '_ts');
        if (!$ts) {
            return null;
        }
        return (new DateTimeImmutable('@' . $ts))->setTimezone($this->timezone());
    }

    /**
     * All-day (or no times given).
     *
     * @return bool
     */
    public function is_all_day()
    {
        return '1' === $this->meta('all_day') || ('1' === $this->meta('no_start_time') && '1' === $this->meta('no_end_time'));
    }

    /**
     * Has ended.
     *
     * @return bool
     */
    public function has_ended()
    {
        $end = (int) $this->meta('end_ts');
        return $end && $end < time();
    }

    /**
     * Is happening now.
     *
     * @return bool
     */
    public function is_live()
    {
        $start = (int) $this->meta('start_ts');
        $end   = (int) $this->meta('end_ts');
        return $start && $start <= time() && $end >= time();
    }

    /**
     * Event status key.
     *
     * @return string
     */
    public function status()
    {
        $status = $this->meta('event_status');
        return isset(self::statuses()[$status]) ? $status : 'scheduled';
    }

    /**
     * Status label (empty for scheduled).
     *
     * @return string
     */
    public function status_label()
    {
        $status = $this->status();
        return 'scheduled' === $status ? '' : self::statuses()[$status];
    }

    /**
     * Attendance mode.
     *
     * @return string offline|online|mixed
     */
    public function attendance()
    {
        $mode = $this->meta('attendance');
        return in_array($mode, ['offline', 'online', 'mixed'], true) ? $mode : 'offline';
    }

    /**
     * Human date range, e.g. "12 March 2027, 18:00 – 21:00".
     *
     * @param bool $short Short date format.
     * @return string
     */
    public function date_text($short = false)
    {
        $start = $this->start();
        if (!$start) {
            return '';
        }
        $end      = $this->end();
        $date_fmt = $short ? _x('j M Y', 'short event date format', 'eventora') : get_option('date_format');
        $time_fmt = get_option('time_format');
        $tz       = $this->timezone();
        $all_day  = $this->is_all_day();
        $no_end   = '1' === $this->meta('no_end_time');

        $text = wp_date($date_fmt, $start->getTimestamp(), $tz);
        if (!$all_day && '1' !== $this->meta('no_start_time')) {
            $text .= ', ' . wp_date($time_fmt, $start->getTimestamp(), $tz);
        }
        if ($end) {
            $same_day = $start->format('Y-m-d') === $end->format('Y-m-d');
            if ($same_day) {
                if (!$all_day && !$no_end) {
                    $text .= ' – ' . wp_date($time_fmt, $end->getTimestamp(), $tz);
                }
            } else {
                $text .= ' – ' . wp_date($date_fmt, $end->getTimestamp(), $tz);
                if (!$all_day && !$no_end) {
                    $text .= ', ' . wp_date($time_fmt, $end->getTimestamp(), $tz);
                }
            }
        }
        if ('event' === eventora_setting('timezone_mode') && $tz->getName() !== wp_timezone()->getName()) {
            $text .= ' (' . str_replace('_', ' ', $tz->getName()) . ')';
        }
        return $text;
    }

    /**
     * Venue post, if any.
     *
     * @return WP_Post|null
     */
    public function venue()
    {
        $id = (int) $this->meta('venue_id');
        if (!$id) {
            return null;
        }
        $venue = get_post($id);
        if (!$venue || Eventora_Post_Types::VENUE !== $venue->post_type) {
            return null;
        }
        return self::visible($venue) ? $venue : null;
    }

    /**
     * Published, or the current user's own (for previews).
     *
     * @param WP_Post $post Post.
     * @return bool
     */
    public static function visible($post)
    {
        if ('publish' === $post->post_status) {
            return true;
        }
        return 'trash' !== $post->post_status && is_user_logged_in() && (int) $post->post_author === get_current_user_id();
    }

    /**
     * Organizer posts.
     *
     * @return WP_Post[]
     */
    public function organizers()
    {
        $ids = array_filter(array_map('intval', (array) get_post_meta($this->id, '_eventora_organizer_ids', true)));
        if (!$ids) {
            return [];
        }
        $posts = get_posts(
            [
                'post_type'      => Eventora_Post_Types::ORGANIZER,
                'post__in'       => $ids,
                'orderby'        => 'post__in',
                'posts_per_page' => count($ids),
                'post_status'    => ['publish', 'pending', 'draft'],
                'no_found_rows'  => true,
            ]
        );
        return array_values(array_filter($posts, [__CLASS__, 'visible']));
    }

    /**
     * Address parts (event's own address wins over the venue's).
     *
     * @return array{street:string,city:string,postcode:string,country:string}
     */
    public function address()
    {
        $own = [
            'street'   => $this->meta('location'),
            'city'     => $this->meta('city'),
            'postcode' => $this->meta('postcode'),
            'country'  => $this->meta('country'),
        ];
        if (implode('', $own) !== '') {
            return $own;
        }
        $venue = $this->venue();
        if (!$venue) {
            return $own;
        }
        return [
            'street'   => (string) get_post_meta($venue->ID, '_eventora_address', true),
            'city'     => (string) get_post_meta($venue->ID, '_eventora_city', true),
            'postcode' => (string) get_post_meta($venue->ID, '_eventora_postcode', true),
            'country'  => (string) get_post_meta($venue->ID, '_eventora_country', true),
        ];
    }

    /**
     * One-line address.
     *
     * @return string
     */
    public function address_text()
    {
        $a = $this->address();
        $city = trim($a['postcode'] . ' ' . $a['city']);
        return implode(', ', array_filter([$a['street'], $city, $a['country']]));
    }

    /**
     * Short place for listings: "Venue, City" / "Online".
     *
     * @return string
     */
    public function place_text()
    {
        if ('online' === $this->attendance()) {
            return __('Online', 'eventora');
        }
        $a     = $this->address();
        $venue = $this->venue();
        $parts = array_filter([$venue ? $venue->post_title : $a['street'], $a['city']]);
        $text  = implode(', ', array_unique($parts));
        if ('mixed' === $this->attendance()) {
            $text = $text ? sprintf(
                /* translators: %s: place */
                __('%s + online', 'eventora'),
                $text
            ) : __('Online', 'eventora');
        }
        return $text;
    }

    /**
     * Price text: "Free", "€25.00" or "".
     *
     * @return string
     */
    public function price_text()
    {
        if ($this->takes_registrations()) {
            $prices = array_map('floatval', wp_list_pluck($this->tickets(), 'price'));
            $paid   = array_filter($prices);
            if (!$paid) {
                return __('Free', 'eventora');
            }
            $text = Eventora_Attendees::money(min($paid));
            if (count($paid) < count($prices)) {
                /* translators: %s: highest price */
                $text = sprintf(__('Free – %s', 'eventora'), Eventora_Attendees::money(max($paid)));
            } elseif (count(array_unique($paid)) > 1) {
                /* translators: %s: lowest price */
                $text = sprintf(__('From %s', 'eventora'), $text);
            }
            return apply_filters('eventora_price_text', $text, min($prices), eventora_setting('currency', 'EUR'), $this);
        }
        if ('paid' !== $this->meta('ticket_type')) {
            return __('Free', 'eventora');
        }
        $price = $this->meta('price');
        if ('' === $price) {
            return __('Paid', 'eventora');
        }
        $currency = (string) eventora_setting('currency', 'EUR');
        $symbols  = [
            'EUR' => '€',
            'USD' => '$',
            'GBP' => '£',
            'PLN' => 'zł',
            'CHF' => 'CHF',
            'SEK' => 'kr',
            'NOK' => 'kr',
            'DKK' => 'kr',
            'CZK' => 'Kč',
            'JPY' => '¥',
            'AUD' => 'A$',
            'CAD' => 'C$',
        ];
        $amount = number_format_i18n((float) $price, (floor((float) $price) == (float) $price) ? 0 : 2); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- float comparison.
        $symbol = $symbols[$currency] ?? $currency;
        $text   = in_array($currency, ['PLN', 'SEK', 'NOK', 'DKK', 'CZK', 'CHF'], true) ? $amount . ' ' . $symbol : $symbol . $amount;
        return apply_filters('eventora_price_text', $text, $price, $currency, $this);
    }

    /**
     * Does this event take registrations on the site?
     *
     * @return bool
     */
    public function takes_registrations()
    {
        return eventora_setting('reg_enabled') && '1' === (string) $this->meta('registration') && $this->tickets();
    }

    /**
     * Ticket types.
     *
     * @return array
     */
    public function tickets()
    {
        $tickets = get_post_meta($this->id, '_eventora_tickets', true);
        return is_array($tickets) ? array_values($tickets) : [];
    }

    /**
     * One ticket type.
     *
     * @param string $id Ticket ID.
     * @return array|null
     */
    public function ticket($id)
    {
        foreach ($this->tickets() as $ticket) {
            if ((string) $ticket['id'] === (string) $id) {
                return $ticket;
            }
        }
        return null;
    }

    /**
     * Places left overall (null = no limit).
     *
     * @return int|null
     */
    public function places_left()
    {
        $cap  = $this->meta('capacity');
        $left = null;
        if ('' !== $cap && null !== $cap) {
            $counts = Eventora_Attendees::counts($this->id);
            $left   = max(0, (int) $cap - $counts['taken']);
        }
        // With a seating plan, no more tickets than free seats.
        if (Eventora_Seating::enabled($this)) {
            $seats = Eventora_Seating::free_count($this);
            $left  = null === $left ? $seats : min($left, $seats);
        }
        return $left;
    }

    /**
     * Tickets of one type left (null = no limit).
     *
     * @param array $ticket Ticket.
     * @return int|null
     */
    public function ticket_left($ticket)
    {
        $left = $this->places_left();
        if ('' !== (string) $ticket['qty']) {
            $counts = Eventora_Attendees::counts($this->id);
            $own    = max(0, (int) $ticket['qty'] - ($counts['by_ticket'][$ticket['id']] ?? 0));
            $left   = null === $left ? $own : min($left, $own);
        }
        return $left;
    }

    /**
     * Sold out?
     *
     * @return bool
     */
    public function sold_out()
    {
        foreach ($this->tickets() as $ticket) {
            $left = $this->ticket_left($ticket);
            if (null === $left || $left > 0) {
                return false;
            }
        }
        return true;
    }

    /**
     * First event of a repeating series (or 0).
     *
     * @return int
     */
    public function series_parent()
    {
        return (int) get_post_meta($this->id, '_eventora_recur_parent', true);
    }

    /**
     * Is registration still open?
     *
     * @return bool
     */
    public function registration_open()
    {
        if ($this->has_ended() || 'cancelled' === $this->status()) {
            return false;
        }
        $deadline = $this->meta('deadline');
        if ($deadline) {
            try {
                $close = new DateTimeImmutable($deadline . ' 23:59:59', $this->timezone());
                if ($close->getTimestamp() < time()) {
                    return false;
                }
            } catch (Exception $e) {
                return true;
            }
        }
        return true;
    }

    /**
     * Google Maps search link for the address.
     *
     * @return string
     */
    public function map_url()
    {
        $address = $this->address_text();
        $venue   = $this->venue();
        $query   = trim(($venue ? $venue->post_title . ', ' : '') . $address, ', ');
        if ('' === $address) {
            return '';
        }
        return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($query);
    }

    /**
     * Is the online link only for ticket holders?
     *
     * @return bool
     */
    public function online_private()
    {
        return '1' === (string) $this->meta('online_private') && $this->takes_registrations();
    }

    /**
     * Online link that may be shown to everybody ('' when private).
     *
     * @return string
     */
    public function online_url_public()
    {
        return $this->online_private() ? '' : (string) $this->meta('online_url');
    }

    /**
     * Google Calendar "add event" link.
     *
     * @return string
     */
    public function google_calendar_url()
    {
        $start = $this->start();
        $end   = $this->end();
        if (!$start) {
            return '';
        }
        if ($this->is_all_day()) {
            $dates = $start->format('Ymd') . '/' . ($end ? $end : $start)->modify('+1 day')->format('Ymd');
        } else {
            $utc   = new DateTimeZone('UTC');
            $dates = $start->setTimezone($utc)->format('Ymd\THis\Z') . '/' . ($end ? $end : $start)->setTimezone($utc)->format('Ymd\THis\Z');
        }
        $args = [
            'action'   => 'TEMPLATE',
            'text'     => wp_strip_all_tags(get_the_title($this->post)),
            'dates'    => $dates,
            // esc_url() drops line breaks, so keep it on one line.
            'details'  => trim(wp_trim_words(wp_strip_all_tags(strip_shortcodes($this->post->post_content)), 40) . ' ' . get_permalink($this->post)),
            'location' => 'online' === $this->attendance() ? get_permalink($this->post) : $this->address_text(),
        ];
        return 'https://calendar.google.com/calendar/render?' . http_build_query($args, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * .ics download link.
     *
     * @return string
     */
    public function ics_url()
    {
        return add_query_arg('eventora_ics', $this->id, home_url('/'));
    }

    /**
     * Upcoming events query arguments for related lists.
     *
     * @param int $limit How many.
     * @return WP_Post[]
     */
    public function related($limit = 3)
    {
        $terms = wp_get_object_terms($this->id, [Eventora_Post_Types::CATEGORY, Eventora_Post_Types::TYPE], ['fields' => 'ids']);
        if (is_wp_error($terms) || !$terms) {
            return [];
        }
        $q = new WP_Query(
            [
                'post_type'      => Eventora_Post_Types::EVENT,
                'post_status'    => 'publish',
                'posts_per_page' => $limit,
                'post__not_in'   => [$this->id],
                'no_found_rows'  => true,
                'tax_query'      => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- small, limited query.
                    'relation' => 'OR',
                    [
                        'taxonomy' => Eventora_Post_Types::CATEGORY,
                        'terms'    => $terms,
                    ],
                    [
                        'taxonomy' => Eventora_Post_Types::TYPE,
                        'terms'    => $terms,
                    ],
                ],
                'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- indexed by post, limited.
                    'eventora_start' => [
                        'key'     => '_eventora_start_ts',
                        'type'    => 'NUMERIC',
                        'compare' => 'EXISTS',
                    ],
                    [
                        'key'     => '_eventora_end_ts',
                        'value'   => time(),
                        'type'    => 'NUMERIC',
                        'compare' => '>=',
                    ],
                ],
                'orderby'        => ['eventora_start' => 'ASC'],
            ]
        );
        return $q->posts;
    }

    /**
     * schema.org Event data.
     *
     * @return array
     */
    public function schema()
    {
        $start = $this->start();
        if (!$start) {
            return [];
        }
        $end    = $this->end();
        $format = $this->is_all_day() ? 'Y-m-d' : 'c';
        $mode   = [
            'offline' => 'https://schema.org/OfflineEventAttendanceMode',
            'online'  => 'https://schema.org/OnlineEventAttendanceMode',
            'mixed'   => 'https://schema.org/MixedEventAttendanceMode',
        ];
        $status = [
            'scheduled'   => 'https://schema.org/EventScheduled',
            'cancelled'   => 'https://schema.org/EventCancelled',
            'postponed'   => 'https://schema.org/EventPostponed',
            'rescheduled' => 'https://schema.org/EventRescheduled',
            'moved'       => 'https://schema.org/EventMovedOnline',
        ];
        $data = [
            '@context'            => 'https://schema.org',
            '@type'               => 'Event',
            'name'                => wp_strip_all_tags(get_the_title($this->post)),
            'url'                 => get_permalink($this->post),
            'startDate'           => $start->format($format),
            'eventAttendanceMode' => $mode[$this->attendance()],
            'eventStatus'         => $status[$this->status()],
        ];
        if ($end) {
            $data['endDate'] = $end->format($format);
        }
        $description = has_excerpt($this->post) ? $this->post->post_excerpt : $this->post->post_content;
        $description = wp_trim_words(wp_strip_all_tags(strip_shortcodes($description)), 60);
        if ($description) {
            $data['description'] = $description;
        }
        $image = get_the_post_thumbnail_url($this->post, 'full');
        if ($image) {
            $data['image'] = [$image];
        }

        $locations = [];
        if ('offline' !== $this->attendance()) {
            $locations[] = [
                '@type' => 'VirtualLocation',
                'url'   => $this->online_url_public() ? $this->online_url_public() : get_permalink($this->post),
            ];
        }
        if ('online' !== $this->attendance()) {
            $a     = $this->address();
            $venue = $this->venue();
            $place = [
                '@type'   => 'Place',
                'name'    => $venue ? wp_strip_all_tags($venue->post_title) : ($a['city'] ? $a['city'] : $a['street']),
                'address' => array_filter(
                    [
                        '@type'           => 'PostalAddress',
                        'streetAddress'   => $a['street'],
                        'addressLocality' => $a['city'],
                        'postalCode'      => $a['postcode'],
                        'addressCountry'  => $a['country'],
                    ]
                ),
            ];
            if ($place['name'] || count($place['address']) > 1) {
                $locations[] = $place;
            }
        }
        if ($locations) {
            $data['location'] = 1 === count($locations) ? $locations[0] : $locations;
        }

        $organizers = [];
        foreach ($this->organizers() as $org) {
            $item = [
                '@type' => 'Organization',
                'name'  => wp_strip_all_tags($org->post_title),
                'url'   => get_post_meta($org->ID, '_eventora_website', true) ? get_post_meta($org->ID, '_eventora_website', true) : get_permalink($org),
            ];
            $organizers[] = $item;
        }
        if ($organizers) {
            $data['organizer'] = 1 === count($organizers) ? $organizers[0] : $organizers;
        }

        $offer = [
            '@type'        => 'Offer',
            'url'          => $this->meta('ticket_url') ? $this->meta('ticket_url') : get_permalink($this->post),
            'availability' => $this->registration_open() ? 'https://schema.org/InStock' : 'https://schema.org/SoldOut',
        ];
        if ('paid' !== $this->meta('ticket_type')) {
            $offer['price']         = '0';
            $offer['priceCurrency'] = (string) eventora_setting('currency', 'EUR');
            $data['isAccessibleForFree'] = true;
        } elseif ('' !== $this->meta('price')) {
            $offer['price']         = $this->meta('price');
            $offer['priceCurrency'] = (string) eventora_setting('currency', 'EUR');
        }
        if (isset($offer['price'])) {
            $offer['validFrom'] = get_post_time('c', true, $this->post);
            $data['offers']     = $offer;
        }

        return apply_filters('eventora_schema', $data, $this);
    }
}
