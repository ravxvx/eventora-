<?php
/**
 * Month calendar.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Calendar
{
    /**
     * Render a month.
     *
     * @param string $month Y-m (empty = this month).
     * @param array  $atts  category, type.
     * @return string
     */
    public static function render($month, $atts)
    {
        $tz = wp_timezone();
        if (!preg_match('/^(\d{4})-(\d{2})$/', (string) $month, $m) || (int) $m[2] < 1 || (int) $m[2] > 12) {
            $month = wp_date('Y-m');
        }
        $first = new DateTimeImmutable($month . '-01 00:00:00', $tz);
        $next  = $first->modify('first day of next month');
        $prev  = $first->modify('first day of previous month');

        $f = Eventora_Query::clean_filters(
            [
                'show'     => 'all',
                'per_page' => 100,
                'category' => $atts['category'] ?? '',
                'type'     => $atts['type'] ?? '',
                'from'     => $first->format('Y-m-d'),
                'to'       => $next->modify('-1 day')->format('Y-m-d'),
                'date'     => 'custom',
            ]
        );
        $args                   = Eventora_Query::args($f);
        $args['posts_per_page'] = 300;
        $args['no_found_rows']  = true;
        $query                  = new WP_Query($args);

        $days = [];
        foreach ($query->posts as $post) {
            $event = eventora_event($post);
            if (!$event || !$event->start()) {
                continue;
            }
            $s = $event->start()->setTimezone($tz);
            $e = ($event->end() ? $event->end() : $event->start())->setTimezone($tz);
            $d = max($s->setTime(0, 0), $first);
            $limit = 0;
            while ($d < $next && $d <= $e && $limit < 42) {
                $days[$d->format('Y-m-d')][] = $event;
                $d = $d->modify('+1 day');
                ++$limit;
            }
        }

        $week_start = (int) get_option('start_of_week', 1);
        $offset     = ((int) $first->format('w') - $week_start + 7) % 7;
        $in_month   = (int) $first->format('t');
        $today      = wp_date('Y-m-d');

        $weekdays = [];
        for ($i = 0; $i < 7; $i++) {
            $weekdays[] = ($week_start + $i) % 7;
        }

        return eventora_template_html(
            'calendar',
            [
                'first'    => $first,
                'prev'     => $prev->format('Y-m'),
                'next'     => $next->format('Y-m'),
                'days'     => $days,
                'offset'   => $offset,
                'in_month' => $in_month,
                'today'    => $today,
                'weekdays' => $weekdays,
                'config'   => [
                    'category' => (string) ($atts['category'] ?? ''),
                    'type'     => (string) ($atts['type'] ?? ''),
                ],
            ]
        );
    }
}
