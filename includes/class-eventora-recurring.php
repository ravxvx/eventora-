<?php
/**
 * Repeating events: the first event holds the rule, each further date is
 * its own event post (so it has its own page, tickets and attendees).
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Recurring
{
    /** @var bool */
    private static $syncing = false;

    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_action('eventora_event_fields_saved', [__CLASS__, 'on_saved'], 20);
        add_action('transition_post_status', [__CLASS__, 'status'], 20, 3);
        add_action('before_delete_post', [__CLASS__, 'deleted']);
        add_filter('display_post_states', [__CLASS__, 'post_states'], 10, 2);
    }

    /**
     * Are we writing series dates right now?
     *
     * @return bool
     */
    public static function is_syncing()
    {
        return self::$syncing;
    }

    /**
     * Most dates a series may have (besides the first one).
     *
     * @return int
     */
    public static function max_dates()
    {
        return (int) apply_filters('eventora_max_repeat_dates', 100);
    }

    /**
     * Fields saved.
     *
     * @param int $post_id Event.
     * @return void
     */
    public static function on_saved($post_id)
    {
        if (self::$syncing) {
            return;
        }
        if (get_post_meta($post_id, '_eventora_recur_parent', true)) {
            // Edited on its own: later changes to the series leave it alone.
            update_post_meta($post_id, '_eventora_recur_detached', 1);
            return;
        }
        self::sync($post_id);
    }

    /**
     * Child events of a series.
     *
     * @param int $parent_id First event.
     * @return int[]
     */
    public static function children($parent_id)
    {
        return array_map(
            'intval',
            get_posts(
                [
                    'post_type'      => Eventora_Post_Types::EVENT,
                    'post_status'    => ['publish', 'pending', 'draft', 'future', 'private', Eventora_Post_Types::PREVIEW, 'trash'],
                    'posts_per_page' => -1,
                    'fields'         => 'ids',
                    'no_found_rows'  => true,
                    'meta_key'       => '_eventora_recur_parent', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- indexed meta key lookup.
                    'meta_value'     => (int) $parent_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- see above.
                ]
            )
        );
    }

    /**
     * Published dates of the series an event belongs to, soonest first.
     *
     * @param int $event_id Any event of the series.
     * @return WP_Post[]
     */
    public static function series($event_id)
    {
        $root = (int) get_post_meta($event_id, '_eventora_recur_parent', true);
        $root = $root ? $root : (int) $event_id;
        $ids  = self::children($root);
        if (!$ids) {
            return [];
        }
        $ids[] = $root;
        return get_posts(
            [
                'post_type'      => Eventora_Post_Types::EVENT,
                'post_status'    => 'publish',
                'post__in'       => $ids,
                'posts_per_page' => count($ids),
                'no_found_rows'  => true,
                'meta_key'       => '_eventora_start_ts', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- ordering a small set.
                'orderby'        => 'meta_value_num',
                'order'          => 'ASC',
            ]
        );
    }

    /**
     * The dates (Y-m-d) the rule produces after the first one.
     *
     * @param int $post_id First event.
     * @return string[]
     */
    public static function dates($post_id)
    {
        $freq  = (string) get_post_meta($post_id, '_eventora_repeat', true);
        $start = (string) get_post_meta($post_id, '_eventora_start', true);
        if (!in_array($freq, ['daily', 'weekly', 'monthly'], true) || !preg_match('/^\d{4}-\d{2}-\d{2}/', $start)) {
            return [];
        }
        $utc      = new DateTimeZone('UTC');
        $first    = new DateTimeImmutable(substr($start, 0, 10), $utc);
        $interval = max(1, min(365, (int) get_post_meta($post_id, '_eventora_repeat_interval', true)));
        $until_s  = (string) get_post_meta($post_id, '_eventora_repeat_until', true);
        $until    = preg_match('/^\d{4}-\d{2}-\d{2}$/', $until_s) ? new DateTimeImmutable($until_s, $utc) : $first->modify('+6 months');
        $limit    = $first->modify('+3 years');
        if ($until > $limit) {
            $until = $limit;
        }
        $max   = self::max_dates();
        $dates = [];

        if ('daily' === $freq) {
            for ($d = $first->modify('+' . $interval . ' days'); $d <= $until && count($dates) < $max; $d = $d->modify('+' . $interval . ' days')) {
                $dates[] = $d->format('Y-m-d');
            }
        } elseif ('weekly' === $freq) {
            $days = array_filter(array_map('intval', (array) get_post_meta($post_id, '_eventora_repeat_days', true)));
            $days = array_values(array_unique(array_filter($days, static function ($d) {
                return $d >= 1 && $d <= 7;
            })));
            if (!$days) {
                $days = [(int) $first->format('N')];
            }
            sort($days);
            $monday = $first->modify('-' . ((int) $first->format('N') - 1) . ' days');
            for ($w = 0; count($dates) < $max; $w += $interval) {
                $week = $monday->modify('+' . ($w * 7) . ' days');
                if ($week > $until) {
                    break;
                }
                foreach ($days as $day) {
                    $d = $week->modify('+' . ($day - 1) . ' days');
                    if ($d <= $first) {
                        continue;
                    }
                    if ($d > $until || count($dates) >= $max) {
                        break 2;
                    }
                    $dates[] = $d->format('Y-m-d');
                }
            }
        } else {
            $day   = (int) $first->format('j');
            $month = $first->modify('first day of this month');
            for ($k = $interval; count($dates) < $max; $k += $interval) {
                $m = $month->modify('+' . $k . ' months');
                if ($m > $until) {
                    break;
                }
                if (checkdate((int) $m->format('n'), $day, (int) $m->format('Y'))) {
                    $d = $m->setDate((int) $m->format('Y'), (int) $m->format('n'), $day);
                    if ($d > $until) {
                        break;
                    }
                    $dates[] = $d->format('Y-m-d');
                }
            }
        }
        return $dates;
    }

    /**
     * Create, update or remove the dates of a series.
     *
     * @param int $post_id First event.
     * @return void
     */
    public static function sync($post_id)
    {
        $parent = get_post($post_id);
        if (!$parent || Eventora_Post_Types::EVENT !== $parent->post_type) {
            return;
        }
        $wanted   = self::dates($post_id);
        $existing = [];
        foreach (self::children($post_id) as $child) {
            $date = (string) get_post_meta($child, '_eventora_recur_date', true);
            if ('' === $date || isset($existing[$date])) {
                self::drop_child($child);
                continue;
            }
            $existing[$date] = $child;
        }

        self::$syncing = true;
        $had_admin_save = has_action('save_post', ['Eventora_Admin', 'save']);
        if ($had_admin_save) {
            remove_action('save_post', ['Eventora_Admin', 'save'], 10);
        }

        foreach ($wanted as $date) {
            if (isset($existing[$date])) {
                if (!get_post_meta($existing[$date], '_eventora_recur_detached', true)) {
                    self::write_child($parent, $existing[$date], $date);
                }
                unset($existing[$date]);
            } else {
                self::write_child($parent, 0, $date);
            }
        }
        foreach ($existing as $child) {
            self::drop_child($child);
        }

        if ($had_admin_save) {
            add_action('save_post', ['Eventora_Admin', 'save'], 10, 2);
        }
        self::$syncing = false;
    }

    /**
     * Remove a date that is no longer in the series. Dates with attendees
     * or own changes are kept as separate events.
     *
     * @param int $child Event.
     * @return void
     */
    private static function drop_child($child)
    {
        if (Eventora_Attendees::event_has_any($child) || get_post_meta($child, '_eventora_recur_detached', true)) {
            delete_post_meta($child, '_eventora_recur_parent');
            delete_post_meta($child, '_eventora_recur_date');
            return;
        }
        $was = self::$syncing;
        self::$syncing = true;
        wp_delete_post($child, true);
        self::$syncing = $was;
    }

    /**
     * Copy the first event into one date.
     *
     * @param WP_Post $parent First event.
     * @param int     $child  Existing child or 0.
     * @param string  $date   Y-m-d.
     * @return int
     */
    private static function write_child($parent, $child, $date)
    {
        $data = [
            'post_type'      => Eventora_Post_Types::EVENT,
            'post_title'     => $parent->post_title,
            'post_content'   => $parent->post_content,
            'post_excerpt'   => $parent->post_excerpt,
            'post_status'    => 'trash' === $parent->post_status ? 'draft' : $parent->post_status,
            'post_author'    => $parent->post_author,
            'comment_status' => $parent->comment_status,
        ];
        if ($child) {
            $data['ID'] = $child;
            $result     = wp_update_post(wp_slash($data), true);
        } else {
            $data['post_name'] = sanitize_title($parent->post_title . '-' . $date);
            $result            = wp_insert_post(wp_slash($data), true);
        }
        if (is_wp_error($result) || !$result) {
            return 0;
        }
        $child = (int) $result;

        // Meta: start from a clean copy of the first event.
        $skip = ['_eventora_start', '_eventora_end', '_eventora_start_ts', '_eventora_end_ts', '_eventora_repeat', '_eventora_repeat_interval', '_eventora_repeat_days', '_eventora_repeat_until', '_eventora_recur_parent', '_eventora_recur_date', '_eventora_recur_detached'];
        foreach (array_keys(get_post_meta($child)) as $key) {
            if ((0 === strpos($key, '_eventora_') || '_thumbnail_id' === $key) && !in_array($key, $skip, true)) {
                delete_post_meta($child, $key);
            }
        }
        foreach (get_post_meta($parent->ID) as $key => $values) {
            if ((0 !== strpos($key, '_eventora_') && '_thumbnail_id' !== $key) || in_array($key, $skip, true)) {
                continue;
            }
            foreach ($values as $value) {
                add_post_meta($child, $key, maybe_unserialize($value));
            }
        }
        foreach ([Eventora_Post_Types::CATEGORY, Eventora_Post_Types::TYPE] as $tax) {
            $terms = wp_get_object_terms($parent->ID, $tax, ['fields' => 'ids']);
            if (!is_wp_error($terms)) {
                wp_set_object_terms($child, $terms, $tax);
            }
        }

        // Dates moved by the same number of days.
        $start  = (string) get_post_meta($parent->ID, '_eventora_start', true);
        $end    = (string) get_post_meta($parent->ID, '_eventora_end', true);
        $utc    = new DateTimeZone('UTC');
        $offset = (int) (new DateTimeImmutable(substr($start, 0, 10), $utc))->diff(new DateTimeImmutable($date, $utc))->format('%r%a');
        update_post_meta($child, '_eventora_start', self::shift($start, $offset));
        update_post_meta($child, '_eventora_end', self::shift($end ? $end : $start, $offset));
        $deadline = (string) get_post_meta($parent->ID, '_eventora_deadline', true);
        if ($deadline) {
            update_post_meta($child, '_eventora_deadline', substr(self::shift($deadline . ' 00:00:00', $offset), 0, 10));
        }
        update_post_meta($child, '_eventora_recur_parent', (int) $parent->ID);
        update_post_meta($child, '_eventora_recur_date', $date);
        Eventora_Event::refresh_timestamps($child);
        return $child;
    }

    /**
     * Move a "Y-m-d H:i:s" string by whole days.
     *
     * @param string $datetime Local date and time.
     * @param int    $days     Days.
     * @return string
     */
    private static function shift($datetime, $days)
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}/', $datetime)) {
            return $datetime;
        }
        $d = (new DateTimeImmutable(substr($datetime, 0, 10), new DateTimeZone('UTC')))->modify(($days >= 0 ? '+' : '') . $days . ' days');
        return $d->format('Y-m-d') . substr($datetime, 10);
    }

    /**
     * Keep the status of the dates in step with the first event.
     *
     * @param string  $new  New status.
     * @param string  $old  Old status.
     * @param WP_Post $post Post.
     * @return void
     */
    public static function status($new, $old, $post)
    {
        if (self::$syncing || $new === $old || Eventora_Post_Types::EVENT !== $post->post_type || in_array($new, ['auto-draft', 'inherit', 'new'], true)) {
            return;
        }
        if (get_post_meta($post->ID, '_eventora_recur_parent', true)) {
            return;
        }
        $children = self::children($post->ID);
        if (!$children) {
            return;
        }
        self::$syncing = true;
        $had_admin_save = has_action('save_post', ['Eventora_Admin', 'save']);
        if ($had_admin_save) {
            remove_action('save_post', ['Eventora_Admin', 'save'], 10);
        }
        foreach ($children as $child) {
            if (get_post_meta($child, '_eventora_recur_detached', true)) {
                continue;
            }
            if ('trash' === $new) {
                wp_trash_post($child);
                continue;
            }
            if ('trash' === get_post_status($child)) {
                wp_untrash_post($child);
            }
            if (get_post_status($child) !== $new) {
                wp_update_post(
                    [
                        'ID'          => $child,
                        'post_status' => $new,
                    ]
                );
            }
        }
        if ($had_admin_save) {
            add_action('save_post', ['Eventora_Admin', 'save'], 10, 2);
        }
        self::$syncing = false;
    }

    /**
     * First event deleted: remove its dates (those without attendees).
     *
     * @param int $post_id Post.
     * @return void
     */
    public static function deleted($post_id)
    {
        if (self::$syncing || Eventora_Post_Types::EVENT !== get_post_type($post_id) || get_post_meta($post_id, '_eventora_recur_parent', true)) {
            return;
        }
        foreach (self::children($post_id) as $child) {
            delete_post_meta($child, '_eventora_recur_detached');
            self::drop_child($child);
        }
    }

    /**
     * "Repeating" / "Part of a series" in the admin list.
     *
     * @param array   $states States.
     * @param WP_Post $post   Post.
     * @return array
     */
    public static function post_states($states, $post)
    {
        if (Eventora_Post_Types::EVENT !== $post->post_type) {
            return $states;
        }
        if (get_post_meta($post->ID, '_eventora_recur_parent', true)) {
            $states['eventora_series'] = get_post_meta($post->ID, '_eventora_recur_detached', true) ? __('Series date (edited)', 'eventora') : __('Series date', 'eventora');
        } elseif (in_array((string) get_post_meta($post->ID, '_eventora_repeat', true), ['daily', 'weekly', 'monthly'], true)) {
            $states['eventora_series'] = __('Repeating', 'eventora');
        }
        return $states;
    }
}
