<?php
/**
 * Builds event listing queries from filters.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Query
{
    /**
     * Date filter choices.
     *
     * @return array
     */
    public static function date_choices()
    {
        return [
            ''             => __('Any date', 'eventora'),
            'today'        => __('Today', 'eventora'),
            'tomorrow'     => __('Tomorrow', 'eventora'),
            'this_week'    => __('This week', 'eventora'),
            'this_weekend' => __('This weekend', 'eventora'),
            'next_week'    => __('Next week', 'eventora'),
            'this_month'   => __('This month', 'eventora'),
            'next_month'   => __('Next month', 'eventora'),
        ];
    }

    /**
     * Normalise filter input (from shortcode attributes or the request).
     *
     * @param array $raw Raw values.
     * @return array
     */
    public static function clean_filters($raw)
    {
        $f = [
            'keywords'  => isset($raw['keywords']) ? sanitize_text_field((string) $raw['keywords']) : '',
            'location'  => isset($raw['location']) ? sanitize_text_field((string) $raw['location']) : '',
            'date'      => isset($raw['date']) ? sanitize_key((string) $raw['date']) : '',
            'from'      => (isset($raw['from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $raw['from'])) ? (string) $raw['from'] : '',
            'to'        => (isset($raw['to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $raw['to'])) ? (string) $raw['to'] : '',
            'category'  => self::id_list($raw['category'] ?? '', Eventora_Post_Types::CATEGORY),
            'type'      => self::id_list($raw['type'] ?? '', Eventora_Post_Types::TYPE),
            'price'     => (isset($raw['price']) && in_array($raw['price'], ['free', 'paid'], true)) ? (string) $raw['price'] : '',
            'online'    => !empty($raw['online']) ? 1 : 0,
            'venue'     => isset($raw['venue']) ? absint($raw['venue']) : 0,
            'organizer' => isset($raw['organizer']) ? absint($raw['organizer']) : 0,
            'show'      => (isset($raw['show']) && in_array($raw['show'], ['upcoming', 'past', 'all'], true)) ? (string) $raw['show'] : '',
            'order'     => (isset($raw['order']) && 'DESC' === strtoupper((string) $raw['order'])) ? 'DESC' : 'ASC',
            'orderby'   => (isset($raw['orderby']) && in_array($raw['orderby'], ['start', 'title', 'date'], true)) ? (string) $raw['orderby'] : 'start',
            'per_page'  => isset($raw['per_page']) ? max(1, min(100, absint($raw['per_page']))) : (int) eventora_setting('per_page', 10),
            'page'      => isset($raw['page']) ? max(1, absint($raw['page'])) : 1,
            'cancelled' => isset($raw['cancelled']) ? (string) $raw['cancelled'] : '',
        ];
        if (!isset(self::date_choices()[$f['date']]) && 'custom' !== $f['date']) {
            $f['date'] = '';
        }
        if ('' === $f['show']) {
            $f['show'] = eventora_setting('hide_past') ? 'upcoming' : 'all';
        }
        return $f;
    }

    /**
     * Accepts "1,2", "music,theatre" or an array; returns term IDs.
     *
     * @param mixed  $value    Raw.
     * @param string $taxonomy Taxonomy.
     * @return int[]
     */
    private static function id_list($value, $taxonomy)
    {
        if (is_string($value)) {
            $value = explode(',', $value);
        }
        $ids = [];
        foreach ((array) $value as $item) {
            $item = trim((string) $item);
            if ('' === $item) {
                continue;
            }
            if (ctype_digit($item)) {
                $ids[] = (int) $item;
                continue;
            }
            $term = get_term_by('slug', sanitize_title($item), $taxonomy);
            if ($term) {
                $ids[] = (int) $term->term_id;
            }
        }
        return array_values(array_unique($ids));
    }

    /**
     * Start/end timestamps of a named date range.
     *
     * @param array $f Filters.
     * @return array{0:int,1:int}|null
     */
    public static function date_range($f)
    {
        $tz  = wp_timezone();
        $now = new DateTimeImmutable('now', $tz);
        $day = $now->setTime(0, 0);
        // ISO weeks start on Monday unless the site says otherwise.
        $week_start = (int) get_option('start_of_week', 1);
        $diff       = ((int) $day->format('w') - $week_start + 7) % 7;
        $week       = $day->modify('-' . $diff . ' days');

        switch ($f['date']) {
            case 'today':
                return [$day->getTimestamp(), $day->modify('+1 day')->getTimestamp() - 1];
            case 'tomorrow':
                $t = $day->modify('+1 day');
                return [$t->getTimestamp(), $t->modify('+1 day')->getTimestamp() - 1];
            case 'this_week':
                return [$day->getTimestamp(), $week->modify('+7 days')->getTimestamp() - 1];
            case 'next_week':
                $n = $week->modify('+7 days');
                return [$n->getTimestamp(), $n->modify('+7 days')->getTimestamp() - 1];
            case 'this_weekend':
                $dow = (int) $day->format('N');
                $sat = $dow >= 6 ? $day->modify('-' . ($dow - 6) . ' days') : $day->modify('+' . (6 - $dow) . ' days');
                $from = $dow >= 6 ? $day : $sat;
                return [$from->getTimestamp(), $sat->modify('+2 days')->getTimestamp() - 1];
            case 'this_month':
                $m = $day->modify('first day of this month');
                return [$day->getTimestamp(), $m->modify('+1 month')->getTimestamp() - 1];
            case 'next_month':
                $m = $day->modify('first day of next month');
                return [$m->getTimestamp(), $m->modify('+1 month')->getTimestamp() - 1];
            case 'custom':
                if (!$f['from'] && !$f['to']) {
                    return null;
                }
                $from = $f['from'] ? new DateTimeImmutable($f['from'] . ' 00:00:00', $tz) : $day->modify('-50 years');
                $to   = $f['to'] ? new DateTimeImmutable($f['to'] . ' 23:59:59', $tz) : $day->modify('+50 years');
                return [$from->getTimestamp(), $to->getTimestamp()];
        }
        if ($f['from'] || $f['to']) {
            $f['date'] = 'custom';
            return self::date_range($f);
        }
        return null;
    }

    /**
     * WP_Query arguments.
     *
     * @param array $f Clean filters.
     * @return array
     */
    public static function args($f)
    {
        $meta = [
            'relation'       => 'AND',
            'eventora_start' => [
                'key'     => '_eventora_start_ts',
                'compare' => 'EXISTS',
                'type'    => 'NUMERIC',
            ],
        ];
        $now = time();

        if ('upcoming' === $f['show']) {
            $meta[] = [
                'key'     => '_eventora_end_ts',
                'value'   => $now,
                'compare' => '>=',
                'type'    => 'NUMERIC',
            ];
        } elseif ('past' === $f['show']) {
            $meta[] = [
                'key'     => '_eventora_end_ts',
                'value'   => $now,
                'compare' => '<',
                'type'    => 'NUMERIC',
            ];
        }

        $range = self::date_range($f);
        if ($range) {
            // Overlap: starts before the range ends and ends after it starts.
            $meta[] = [
                'key'     => '_eventora_start_ts',
                'value'   => $range[1],
                'compare' => '<=',
                'type'    => 'NUMERIC',
            ];
            $meta[] = [
                'key'     => '_eventora_end_ts',
                'value'   => $range[0],
                'compare' => '>=',
                'type'    => 'NUMERIC',
            ];
        }

        if ('' !== $f['location']) {
            $meta[] = [
                'key'     => '_eventora_search_location',
                'value'   => $f['location'],
                'compare' => 'LIKE',
            ];
        }
        if ('free' === $f['price']) {
            $meta[] = [
                'relation' => 'OR',
                [
                    'key'     => '_eventora_ticket_type',
                    'compare' => 'NOT EXISTS',
                ],
                [
                    'key'     => '_eventora_ticket_type',
                    'value'   => 'paid',
                    'compare' => '!=',
                ],
            ];
        } elseif ('paid' === $f['price']) {
            $meta[] = [
                'key'   => '_eventora_ticket_type',
                'value' => 'paid',
            ];
        }
        if ($f['online']) {
            $meta[] = [
                'key'     => '_eventora_attendance',
                'value'   => ['online', 'mixed'],
                'compare' => 'IN',
            ];
        }
        if ($f['venue']) {
            $meta[] = [
                'key'   => '_eventora_venue_id',
                'value' => $f['venue'],
                'type'  => 'NUMERIC',
            ];
        }
        if ($f['organizer']) {
            // Serialized array of IDs: match the exact integer entry.
            $meta[] = [
                'key'     => '_eventora_organizer_ids',
                'value'   => 'i:' . (int) $f['organizer'] . ';',
                'compare' => 'LIKE',
            ];
        }
        $hide_cancelled = ('' === $f['cancelled']) ? (bool) eventora_setting('hide_cancelled') : ('no' === $f['cancelled'] || '0' === $f['cancelled']);
        if ($hide_cancelled) {
            $meta[] = [
                'relation' => 'OR',
                [
                    'key'     => '_eventora_event_status',
                    'compare' => 'NOT EXISTS',
                ],
                [
                    'key'     => '_eventora_event_status',
                    'value'   => 'cancelled',
                    'compare' => '!=',
                ],
            ];
        }

        $tax = [];
        if ($f['category']) {
            $tax[] = [
                'taxonomy' => Eventora_Post_Types::CATEGORY,
                'terms'    => $f['category'],
            ];
        }
        if ($f['type']) {
            $tax[] = [
                'taxonomy' => Eventora_Post_Types::TYPE,
                'terms'    => $f['type'],
            ];
        }

        $args = [
            'post_type'           => Eventora_Post_Types::EVENT,
            'post_status'         => 'publish',
            'posts_per_page'      => $f['per_page'],
            'paged'               => $f['page'],
            'ignore_sticky_posts' => true,
            'meta_query'          => $meta, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- needed to filter by date.
        ];
        if ($tax) {
            $args['tax_query'] = $tax; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- category filter.
        }
        if ('' !== $f['keywords']) {
            $args['s'] = $f['keywords'];
        }

        $order = $f['order'];
        if ('title' === $f['orderby']) {
            $args['orderby'] = ['title' => $order];
        } elseif ('date' === $f['orderby']) {
            $args['orderby'] = ['date' => $order];
        } else {
            $args['orderby'] = ['eventora_start' => $order];
        }

        return apply_filters('eventora_query_args', $args, $f);
    }

    /**
     * Run a listing query.
     *
     * @param array $f Clean filters.
     * @return WP_Query
     */
    public static function run($f)
    {
        return new WP_Query(self::args($f));
    }
}
