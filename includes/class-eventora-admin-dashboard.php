<?php
/**
 * Admin: Eventora dashboard (overview of events, tickets, revenue, check-ins)
 * and a small widget on the WordPress dashboard.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Admin_Dashboard
{
    const SLUG = 'eventora-dashboard';

    /**
     * Hook suffix of the screen.
     *
     * @var string
     */
    private static $hook = '';

    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_action('admin_menu', [__CLASS__, 'menu'], 5);
        add_action('admin_enqueue_scripts', [__CLASS__, 'assets']);
        add_action('wp_dashboard_setup', [__CLASS__, 'widget']);
    }

    /**
     * Menu entry, first under Events.
     *
     * @return void
     */
    public static function menu()
    {
        self::$hook = (string) add_submenu_page(
            'edit.php?post_type=' . Eventora_Post_Types::EVENT,
            __('Eventora dashboard', 'eventora'),
            __('Dashboard', 'eventora'),
            'edit_posts',
            self::SLUG,
            [__CLASS__, 'render'],
            0
        );
    }

    /**
     * Screen URL.
     *
     * @param array $args Query args.
     * @return string
     */
    public static function url($args = [])
    {
        return add_query_arg(
            array_merge(
                [
                    'post_type' => Eventora_Post_Types::EVENT,
                    'page'      => self::SLUG,
                ],
                $args
            ),
            admin_url('edit.php')
        );
    }

    /**
     * Styles for the screen and the WordPress dashboard widget.
     *
     * @param string $hook Hook suffix.
     * @return void
     */
    public static function assets($hook)
    {
        if ('index.php' !== $hook && (!self::$hook || self::$hook !== $hook)) {
            return;
        }
        wp_enqueue_style('eventora-admin-dashboard', EVENTORA_URL . 'assets/admin-dashboard.css', [], EVENTORA_VERSION);
    }

    /**
     * Widget on the WordPress dashboard.
     *
     * @return void
     */
    public static function widget()
    {
        if (!current_user_can('edit_posts')) {
            return;
        }
        wp_add_dashboard_widget('eventora_glance', __('Eventora at a glance', 'eventora'), [__CLASS__, 'render_widget']);
    }

    /*
     * ------------------------------------------------------------------
     * Data
     * ------------------------------------------------------------------
     */

    /**
     * IDs of events the current user may see, or null for all.
     *
     * @return int[]|null
     */
    private static function scope_ids()
    {
        static $ids = false;
        if (false !== $ids) {
            return $ids;
        }
        if (current_user_can('edit_others_posts')) {
            $ids = null;
            return $ids;
        }
        $ids = array_map(
            'absint',
            get_posts(
                [
                    'post_type'      => Eventora_Post_Types::EVENT,
                    'post_status'    => 'any',
                    'author'         => get_current_user_id(),
                    'posts_per_page' => 1000,
                    'fields'         => 'ids',
                    'no_found_rows'  => true,
                ]
            )
        );
        if (!$ids) {
            $ids = [0];
        }
        return $ids;
    }

    /**
     * SQL fragment limiting rows to the user's events (ints only).
     *
     * @param string $column Column name.
     * @return string
     */
    private static function scope_sql($column = 'event_id')
    {
        $ids = self::scope_ids();
        if (null === $ids) {
            return '';
        }
        return ' AND ' . $column . ' IN (' . implode(',', array_map('absint', $ids)) . ')';
    }

    /**
     * Selected period in days.
     *
     * @return int
     */
    private static function range()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view switch.
        $range = isset($_GET['range']) ? absint($_GET['range']) : 30;
        return in_array($range, [7, 30, 90, 365], true) ? $range : 30;
    }

    /**
     * Totals for a period: tickets by status, revenue by currency.
     *
     * @param int $from Unix time.
     * @param int $to   Unix time.
     * @return array
     */
    private static function totals($from, $to)
    {
        global $wpdb;
        $table = Eventora_Attendees::table();
        $scope = self::scope_sql();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; $scope holds integers only.
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT status, currency, COUNT(*) AS n, SUM(price) AS total FROM {$table} WHERE created >= %s AND created < %s{$scope} GROUP BY status, currency", gmdate('Y-m-d H:i:s', $from), gmdate('Y-m-d H:i:s', $to)));
        $out  = [
            'confirmed' => 0,
            'pending'   => 0,
            'cancelled' => 0,
            'sold'      => 0,
            'revenue'   => [],
        ];
        foreach ($rows as $row) {
            $status = isset($out[$row->status]) ? $row->status : 'pending';
            $out[$status] += (int) $row->n;
            if ('cancelled' !== $status) {
                $out['sold'] += (int) $row->n;
            }
            if ('confirmed' === $status && (float) $row->total > 0) {
                $cur                  = $row->currency ? $row->currency : (string) eventora_setting('currency', 'EUR');
                $out['revenue'][$cur] = ($out['revenue'][$cur] ?? 0) + (float) $row->total;
            }
        }
        return $out;
    }

    /**
     * Tickets and revenue per day (or month) in the site time zone.
     *
     * @param int  $from    Unix time.
     * @param int  $to      Unix time.
     * @param bool $monthly Group by month.
     * @return array key => [tickets, revenue]
     */
    private static function series($from, $to, $monthly)
    {
        global $wpdb;
        $table    = Eventora_Attendees::table();
        $scope    = self::scope_sql();
        $offset   = (int) round((float) get_option('gmt_offset') * HOUR_IN_SECONDS);
        $len      = $monthly ? 7 : 10;
        $currency = (string) eventora_setting('currency', 'EUR');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; $scope holds integers only.
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT LEFT(DATE_ADD(created, INTERVAL %d SECOND), %d) AS k, COUNT(*) AS n, SUM(CASE WHEN status = 'confirmed' AND (currency = %s OR currency = '') THEN price ELSE 0 END) AS rev FROM {$table} WHERE status <> 'cancelled' AND created >= %s AND created < %s{$scope} GROUP BY k", $offset, $len, $currency, gmdate('Y-m-d H:i:s', $from), gmdate('Y-m-d H:i:s', $to)));
        $data = [];
        foreach ($rows as $row) {
            $data[$row->k] = [(int) $row->n, (float) $row->rev];
        }
        $out = [];
        if ($monthly) {
            $cursor = (new DateTimeImmutable('@' . $from))->setTimezone(wp_timezone())->modify('first day of this month');
            $end    = (new DateTimeImmutable('@' . $to))->setTimezone(wp_timezone());
            while ($cursor <= $end) {
                $key       = $cursor->format('Y-m');
                $out[$key] = $data[$key] ?? [0, 0.0];
                $cursor    = $cursor->modify('+1 month');
            }
        } else {
            for ($t = $from; $t < $to; $t += DAY_IN_SECONDS) {
                $key       = wp_date('Y-m-d', $t);
                $out[$key] = $data[$key] ?? [0, 0.0];
            }
            $last = wp_date('Y-m-d', $to - 1);
            if (!isset($out[$last])) {
                $out[$last] = $data[$last] ?? [0, 0.0];
            }
        }
        return $out;
    }

    /**
     * Check-in rate for events that ended in the period.
     *
     * @param int $from Unix time.
     * @param int $to   Unix time.
     * @return array [checked, total]
     */
    private static function checkin_rate($from, $to)
    {
        global $wpdb;
        $table = Eventora_Attendees::table();
        $scope = self::scope_sql('a.event_id');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; $scope holds integers only.
        $row = $wpdb->get_row($wpdb->prepare("SELECT COUNT(*) AS total, SUM(a.checked_in IS NOT NULL) AS checked FROM {$table} a INNER JOIN {$wpdb->postmeta} m ON m.post_id = a.event_id AND m.meta_key = '_eventora_end_ts' WHERE a.status = 'confirmed' AND CAST(m.meta_value AS UNSIGNED) BETWEEN %d AND %d{$scope}", $from, $to));
        return [$row ? (int) $row->checked : 0, $row ? (int) $row->total : 0];
    }

    /**
     * Bookings waiting for payment or approval (all time).
     *
     * @return int
     */
    private static function pending_count()
    {
        global $wpdb;
        $table = Eventora_Attendees::table();
        $scope = self::scope_sql();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- custom table, no user input; $scope holds integers only.
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE status = 'pending'{$scope}");
    }

    /**
     * Latest bookings.
     *
     * @param int $limit Rows.
     * @return array
     */
    private static function recent($limit = 8)
    {
        global $wpdb;
        $table = Eventora_Attendees::table();
        $scope = self::scope_sql();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; $scope holds integers only.
        return (array) $wpdb->get_results($wpdb->prepare("SELECT booking, event_id, MAX(name) AS name, MAX(email) AS email, MAX(status) AS status, MAX(payment) AS payment, MAX(currency) AS currency, COUNT(*) AS n, SUM(price) AS total, MAX(created) AS created FROM {$table} WHERE 1 = 1{$scope} GROUP BY booking, event_id ORDER BY created DESC LIMIT %d", $limit));
    }

    /**
     * Best selling events in the period.
     *
     * @param int $from  Unix time.
     * @param int $to    Unix time.
     * @param int $limit Rows.
     * @return array
     */
    private static function top_events($from, $to, $limit = 5)
    {
        global $wpdb;
        $table = Eventora_Attendees::table();
        $scope = self::scope_sql();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; $scope holds integers only.
        return (array) $wpdb->get_results($wpdb->prepare("SELECT event_id, COUNT(*) AS n FROM {$table} WHERE status <> 'cancelled' AND created >= %s AND created < %s{$scope} GROUP BY event_id ORDER BY n DESC LIMIT %d", gmdate('Y-m-d H:i:s', $from), gmdate('Y-m-d H:i:s', $to), $limit));
    }

    /**
     * Upcoming (or running) events.
     *
     * @param int $limit Rows; -1 = count only.
     * @return WP_Post[]|int
     */
    private static function upcoming($limit = 6)
    {
        $args = [
            'post_type'      => Eventora_Post_Types::EVENT,
            'post_status'    => ['publish', 'future', 'private'],
            'posts_per_page' => $limit > 0 ? $limit : 1,
            'meta_key'       => '_eventora_start_ts', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin overview.
            'orderby'        => 'meta_value_num',
            'order'          => 'ASC',
            'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin overview.
                [
                    'key'     => '_eventora_end_ts',
                    'value'   => time(),
                    'compare' => '>=',
                    'type'    => 'NUMERIC',
                ],
            ],
        ];
        if (!current_user_can('edit_others_posts')) {
            $args['author'] = get_current_user_id();
        }
        $query = new WP_Query($args);
        return $limit > 0 ? $query->posts : (int) $query->found_posts;
    }

    /**
     * Capacity of an event: the capacity field, or the sum of limited tickets.
     *
     * @param Eventora_Event $event Event.
     * @return int|null
     */
    private static function capacity($event)
    {
        $cap = $event->meta('capacity');
        if ('' !== $cap && null !== $cap) {
            return (int) $cap;
        }
        $sum = 0;
        foreach ($event->tickets() as $ticket) {
            if (!isset($ticket['qty']) || '' === $ticket['qty']) {
                return null;
            }
            $sum += (int) $ticket['qty'];
        }
        return $sum > 0 ? $sum : null;
    }

    /**
     * Revenue in the main currency plus a note for other currencies.
     *
     * @param array $revenue currency => amount.
     * @return array [main text, other text]
     */
    private static function revenue_text($revenue)
    {
        $main  = (string) eventora_setting('currency', 'EUR');
        $other = [];
        foreach ($revenue as $cur => $amount) {
            if ($cur !== $main) {
                $other[] = Eventora_Attendees::money($amount, $cur);
            }
        }
        return [Eventora_Attendees::money($revenue[$main] ?? 0, $main), implode(' + ', $other)];
    }

    /**
     * Change against the previous period.
     *
     * @param float $now  This period.
     * @param float $prev Previous period.
     * @return string HTML.
     */
    private static function delta($now, $prev)
    {
        if ($prev <= 0 && $now <= 0) {
            return '<span class="eventora-delta">' . esc_html__('No change', 'eventora') . '</span>';
        }
        if ($prev <= 0) {
            return '<span class="eventora-delta is-up">' . esc_html__('New', 'eventora') . '</span>';
        }
        $pct = (int) round(($now - $prev) / $prev * 100);
        if (0 === $pct) {
            return '<span class="eventora-delta">' . esc_html__('No change', 'eventora') . '</span>';
        }
        $class = $pct > 0 ? 'is-up' : 'is-down';
        $arrow = $pct > 0 ? '▲' : '▼';
        /* translators: %s: percent change, e.g. 12% */
        $label = sprintf(__('%s vs previous period', 'eventora'), abs($pct) . '%');
        return '<span class="eventora-delta ' . esc_attr($class) . '" title="' . esc_attr($label) . '"><span aria-hidden="true">' . esc_html($arrow) . '</span> ' . esc_html(abs($pct) . '%') . '<span class="screen-reader-text"> ' . esc_html($label) . '</span></span>';
    }

    /*
     * ------------------------------------------------------------------
     * Charts (inline SVG, no external library)
     * ------------------------------------------------------------------
     */

    /**
     * Bar (tickets) and line (revenue) chart.
     *
     * @param array $series  key => [tickets, revenue].
     * @param bool  $monthly Monthly labels.
     * @return string SVG markup (escaped).
     */
    private static function chart($series, $monthly)
    {
        $w      = 760;
        $h      = 240;
        $left   = 34;
        $right  = 12;
        $top    = 14;
        $bottom = 28;
        $count  = max(1, count($series));
        $max_n  = 0;
        $max_r  = 0.0;
        foreach ($series as $point) {
            $max_n = max($max_n, $point[0]);
            $max_r = max($max_r, $point[1]);
        }
        $nice  = max(4, (int) (ceil($max_n / 4) * 4));
        $plotw = $w - $left - $right;
        $ploth = $h - $top - $bottom;
        $step  = $plotw / $count;
        $barw  = max(2, min(28, $step * 0.62));
        $svg   = '<svg class="eventora-chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . esc_attr__('Tickets and revenue over time', 'eventora') . '">';
        $svg  .= '<defs><linearGradient id="eventora-bar" x1="0" y1="0" x2="0" y2="1"><stop class="eventora-chart__stop1" offset="0" stop-color="#6366f1"/><stop class="eventora-chart__stop2" offset="1" stop-color="#a855f7"/></linearGradient></defs>';
        for ($i = 0; $i <= 4; $i++) {
            $y    = $top + $ploth - ($ploth * $i / 4);
            $svg .= '<line class="eventora-chart__grid" x1="' . $left . '" x2="' . ($w - $right) . '" y1="' . round($y, 1) . '" y2="' . round($y, 1) . '"/>';
            $svg .= '<text class="eventora-chart__axis" x="' . ($left - 6) . '" y="' . round($y + 4, 1) . '" text-anchor="end">' . esc_html(number_format_i18n($nice * $i / 4)) . '</text>';
        }
        $label_every = (int) max(1, ceil($count / 10));
        $points      = [];
        $i           = 0;
        $currency    = (string) eventora_setting('currency', 'EUR');
        foreach ($series as $key => $point) {
            $x     = $left + $step * $i + $step / 2;
            $bh    = $nice ? $ploth * $point[0] / $nice : 0;
            $ts    = strtotime($monthly ? $key . '-01 12:00:00' : $key . ' 12:00:00');
            $label = $monthly ? wp_date('M', $ts) : wp_date('j M', $ts);
            $full  = $monthly ? wp_date('F Y', $ts) : wp_date(get_option('date_format'), $ts);
            /* translators: 1: date, 2: number of tickets, 3: revenue */
            $tip   = sprintf(_n('%1$s: %2$s ticket, %3$s', '%1$s: %2$s tickets, %3$s', $point[0], 'eventora'), $full, number_format_i18n($point[0]), Eventora_Attendees::money($point[1], $currency));
            $svg  .= '<g class="eventora-chart__col"><title>' . esc_html($tip) . '</title>';
            $svg  .= '<rect class="eventora-chart__hit" x="' . round($left + $step * $i, 1) . '" y="' . $top . '" width="' . round($step, 1) . '" height="' . $ploth . '"/>';
            if ($point[0] > 0) {
                $svg .= '<rect class="eventora-chart__bar" x="' . round($x - $barw / 2, 1) . '" y="' . round($top + $ploth - $bh, 1) . '" width="' . round($barw, 1) . '" height="' . round(max(1, $bh), 1) . '" rx="' . round(min(5, $barw / 3), 1) . '"/>';
            }
            $svg .= '</g>';
            if (0 === $i % $label_every) {
                $svg .= '<text class="eventora-chart__axis" x="' . round($x, 1) . '" y="' . ($h - 8) . '" text-anchor="middle">' . esc_html($label) . '</text>';
            }
            if ($max_r > 0) {
                $points[] = round($x, 1) . ',' . round($top + $ploth - ($ploth * 0.92 * $point[1] / $max_r), 1);
            }
            $i++;
        }
        if (count($points) > 1) {
            $svg .= '<polyline class="eventora-chart__line" points="' . esc_attr(implode(' ', $points)) . '"/>';
        }
        $svg .= '</svg>';
        return $svg;
    }

    /**
     * Donut chart of ticket statuses.
     *
     * @param array $parts [label, value, class].
     * @return string SVG markup (escaped).
     */
    private static function donut($parts)
    {
        $total = 0;
        foreach ($parts as $part) {
            $total += $part[1];
        }
        $r      = 15.915; // Circumference 100.
        $offset = 25;
        $svg    = '<svg class="eventora-donut" viewBox="0 0 42 42" role="img" aria-label="' . esc_attr__('Tickets by status', 'eventora') . '">';
        $svg   .= '<circle class="eventora-donut__track" cx="21" cy="21" r="' . $r . '"/>';
        if ($total > 0) {
            foreach ($parts as $part) {
                if ($part[1] <= 0) {
                    continue;
                }
                $len     = 100 * $part[1] / $total;
                $svg    .= '<circle class="eventora-donut__seg ' . esc_attr($part[2]) . '" cx="21" cy="21" r="' . $r . '" stroke-dasharray="' . round($len, 2) . ' ' . round(100 - $len, 2) . '" stroke-dashoffset="' . round($offset, 2) . '"><title>' . esc_html($part[0] . ': ' . number_format_i18n($part[1])) . '</title></circle>';
                $offset -= $len;
            }
        }
        $svg .= '<text class="eventora-donut__num" x="21" y="21.5" text-anchor="middle">' . esc_html(number_format_i18n($total)) . '</text>';
        $svg .= '<text class="eventora-donut__label" x="21" y="27" text-anchor="middle">' . esc_html__('tickets', 'eventora') . '</text>';
        $svg .= '</svg>';
        return $svg;
    }

    /*
     * ------------------------------------------------------------------
     * Screens
     * ------------------------------------------------------------------
     */

    /**
     * Allowed SVG tags for wp_kses.
     *
     * @return array
     */
    private static function svg_kses()
    {
        $common = [
            'class'             => true,
            'x'                 => true,
            'y'                 => true,
            'x1'                => true,
            'x2'                => true,
            'y1'                => true,
            'y2'                => true,
            'width'             => true,
            'height'            => true,
            'rx'                => true,
            'cx'                => true,
            'cy'                => true,
            'r'                 => true,
            'points'            => true,
            'text-anchor'       => true,
            'stroke-dasharray'  => true,
            'stroke-dashoffset' => true,
            'offset'            => true,
            'stop-color'        => true,
            'id'                => true,
        ];
        return [
            'svg'            => [
                'class'               => true,
                'viewbox'             => true,
                'role'                => true,
                'aria-label'          => true,
                'preserveaspectratio' => true,
            ],
            'defs'           => [],
            'lineargradient' => $common,
            'stop'           => $common,
            'g'              => $common,
            'title'          => [],
            'rect'           => $common,
            'line'           => $common,
            'circle'         => $common,
            'polyline'       => $common,
            'text'           => $common,
        ];
    }

    /**
     * Dashboard screen.
     *
     * @return void
     */
    public static function render()
    {
        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('Sorry, you are not allowed to view this page.', 'eventora'));
        }
        $range   = self::range();
        $now     = time();
        $from    = $now - $range * DAY_IN_SECONDS;
        $prev    = $from - $range * DAY_IN_SECONDS;
        $monthly = $range > 90;

        $totals      = self::totals($from, $now);
        $before      = self::totals($prev, $from);
        $series      = self::series($from, $now, $monthly);
        $rate        = self::checkin_rate($from, $now);
        $rate_prev   = self::checkin_rate($prev, $from);
        $pending     = self::pending_count();
        $upcoming    = self::upcoming(6);
        $up_count    = self::upcoming(-1);
        $recent      = self::recent(8);
        $top         = self::top_events($from, $now, 5);
        $counts      = wp_count_posts(Eventora_Post_Types::EVENT);
        $main_cur    = (string) eventora_setting('currency', 'EUR');
        $rev         = self::revenue_text($totals['revenue']);
        $rev_now     = (float) ($totals['revenue'][$main_cur] ?? 0);
        $rev_prev    = (float) ($before['revenue'][$main_cur] ?? 0);
        $rate_pct    = $rate[1] ? (int) round($rate[0] / $rate[1] * 100) : null;
        $rate_prev_p = $rate_prev[1] ? (int) round($rate_prev[0] / $rate_prev[1] * 100) : 0;
        $user        = wp_get_current_user();
        $hour        = (int) wp_date('G');
        if ($hour < 12) {
            /* translators: %s: user display name */
            $hello = __('Good morning, %s', 'eventora');
        } elseif ($hour < 18) {
            /* translators: %s: user display name */
            $hello = __('Good afternoon, %s', 'eventora');
        } else {
            /* translators: %s: user display name */
            $hello = __('Good evening, %s', 'eventora');
        }
        $ranges = [
            7   => __('7 days', 'eventora'),
            30  => __('30 days', 'eventora'),
            90  => __('90 days', 'eventora'),
            365 => __('12 months', 'eventora'),
        ];
        $kses   = self::svg_kses();
        ?>
        <div class="wrap eventora-dash">
            <h1 class="screen-reader-text"><?php esc_html_e('Eventora dashboard', 'eventora'); ?></h1>
            <div class="eventora-dash__hero">
                <div>
                    <p class="eventora-dash__date"><?php echo esc_html(wp_date('l, j F Y')); ?></p>
                    <h2 class="eventora-dash__hello"><?php echo esc_html(sprintf($hello, $user->display_name)); ?></h2>
                    <p class="eventora-dash__sub">
                        <?php
                        /* translators: %s: number of upcoming events */
                        echo esc_html(sprintf(_n('You have %s upcoming event.', 'You have %s upcoming events.', $up_count, 'eventora'), number_format_i18n($up_count)));
                        ?>
                    </p>
                </div>
                <div class="eventora-dash__actions">
                    <?php if (current_user_can('edit_posts')) : ?>
                        <a class="eventora-dash__btn is-primary" href="<?php echo esc_url(admin_url('post-new.php?post_type=' . Eventora_Post_Types::EVENT)); ?>"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e('New event', 'eventora'); ?></a>
                    <?php endif; ?>
                    <a class="eventora-dash__btn" href="<?php echo esc_url(Eventora_Admin_Attendees::url()); ?>"><span class="dashicons dashicons-groups" aria-hidden="true"></span><?php esc_html_e('Attendees', 'eventora'); ?></a>
                    <a class="eventora-dash__btn" href="<?php echo esc_url(home_url('/?eventora_checkin=app')); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-smartphone" aria-hidden="true"></span><?php esc_html_e('Check-in app', 'eventora'); ?></a>
                    <?php if (current_user_can('manage_options')) : ?>
                        <a class="eventora-dash__btn" href="<?php echo esc_url(admin_url('edit.php?post_type=' . Eventora_Post_Types::EVENT . '&page=eventora-settings')); ?>"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span><?php esc_html_e('Settings', 'eventora'); ?></a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="eventora-dash__toolbar">
                <nav class="eventora-dash__range" aria-label="<?php esc_attr_e('Period', 'eventora'); ?>">
                    <?php foreach ($ranges as $days => $label) : ?>
                        <a href="<?php echo esc_url(self::url(['range' => $days])); ?>" class="<?php echo $days === $range ? 'is-active' : ''; ?>"<?php echo $days === $range ? ' aria-current="page"' : ''; ?>><?php echo esc_html($label); ?></a>
                    <?php endforeach; ?>
                </nav>
                <span class="eventora-dash__note"><?php esc_html_e('Compared with the previous period of the same length.', 'eventora'); ?></span>
            </div>

            <div class="eventora-kpis">
                <div class="eventora-kpi is-indigo">
                    <span class="eventora-kpi__icon dashicons dashicons-tickets-alt" aria-hidden="true"></span>
                    <span class="eventora-kpi__label"><?php esc_html_e('Tickets booked', 'eventora'); ?></span>
                    <strong class="eventora-kpi__value"><?php echo esc_html(number_format_i18n($totals['sold'])); ?></strong>
                    <?php echo wp_kses_post(self::delta($totals['sold'], $before['sold'])); ?>
                </div>
                <div class="eventora-kpi is-green">
                    <span class="eventora-kpi__icon dashicons dashicons-money-alt" aria-hidden="true"></span>
                    <span class="eventora-kpi__label"><?php esc_html_e('Revenue (paid)', 'eventora'); ?></span>
                    <strong class="eventora-kpi__value"><?php echo esc_html($rev[0]); ?></strong>
                    <?php echo wp_kses_post(self::delta($rev_now, $rev_prev)); ?>
                    <?php if ($rev[1]) : ?>
                        <span class="eventora-kpi__extra">+ <?php echo esc_html($rev[1]); ?></span>
                    <?php endif; ?>
                </div>
                <div class="eventora-kpi is-sky">
                    <span class="eventora-kpi__icon dashicons dashicons-yes-alt" aria-hidden="true"></span>
                    <span class="eventora-kpi__label"><?php esc_html_e('Check-in rate', 'eventora'); ?></span>
                    <strong class="eventora-kpi__value"><?php echo null === $rate_pct ? '–' : esc_html($rate_pct . '%'); ?></strong>
                    <?php if (null === $rate_pct) : ?>
                        <span class="eventora-delta"><?php esc_html_e('No finished events yet', 'eventora'); ?></span>
                    <?php else : ?>
                        <span class="eventora-kpi__extra">
                            <?php
                            /* translators: 1: checked-in attendees, 2: confirmed attendees */
                            echo esc_html(sprintf(__('%1$s of %2$s attendees', 'eventora'), number_format_i18n($rate[0]), number_format_i18n($rate[1])));
                            ?>
                        </span>
                        <?php echo wp_kses_post(self::delta($rate_pct, $rate_prev_p)); ?>
                    <?php endif; ?>
                </div>
                <div class="eventora-kpi is-amber">
                    <span class="eventora-kpi__icon dashicons dashicons-clock" aria-hidden="true"></span>
                    <span class="eventora-kpi__label"><?php esc_html_e('Awaiting payment', 'eventora'); ?></span>
                    <strong class="eventora-kpi__value"><?php echo esc_html(number_format_i18n($pending)); ?></strong>
                    <?php if ($pending) : ?>
                        <a class="eventora-kpi__link" href="<?php echo esc_url(Eventora_Admin_Attendees::url(['status' => 'pending'])); ?>"><?php esc_html_e('Review', 'eventora'); ?> →</a>
                    <?php else : ?>
                        <span class="eventora-delta"><?php esc_html_e('All settled', 'eventora'); ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="eventora-dash__row is-wide-left">
                <section class="eventora-card">
                    <header class="eventora-card__head">
                        <h2><?php esc_html_e('Bookings over time', 'eventora'); ?></h2>
                        <ul class="eventora-legend">
                            <li><span class="eventora-legend__bar"></span><?php esc_html_e('Tickets', 'eventora'); ?></li>
                            <li><span class="eventora-legend__line"></span>
                                <?php
                                /* translators: %s: currency code */
                                echo esc_html(sprintf(__('Revenue (%s)', 'eventora'), $main_cur));
                                ?>
                            </li>
                        </ul>
                    </header>
                    <div class="eventora-chart-wrap">
                        <?php echo wp_kses(self::chart($series, $monthly), $kses); ?>
                    </div>
                </section>
                <section class="eventora-card">
                    <header class="eventora-card__head"><h2><?php esc_html_e('Ticket status', 'eventora'); ?></h2></header>
                    <div class="eventora-donut-wrap">
                        <?php
                        $parts = [
                            [__('Confirmed', 'eventora'), $totals['confirmed'], 'is-confirmed'],
                            [__('Pending', 'eventora'), $totals['pending'], 'is-pending'],
                            [__('Cancelled', 'eventora'), $totals['cancelled'], 'is-cancelled'],
                        ];
                        echo wp_kses(self::donut($parts), $kses);
                        ?>
                        <ul class="eventora-donut-legend">
                            <?php foreach ($parts as $part) : ?>
                                <li><span class="eventora-dot <?php echo esc_attr($part[2]); ?>"></span><?php echo esc_html($part[0]); ?><strong><?php echo esc_html(number_format_i18n($part[1])); ?></strong></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </section>
            </div>

            <div class="eventora-dash__row is-wide-left">
                <section class="eventora-card">
                    <header class="eventora-card__head">
                        <h2><?php esc_html_e('Upcoming events', 'eventora'); ?></h2>
                        <a href="<?php echo esc_url(admin_url('edit.php?post_type=' . Eventora_Post_Types::EVENT)); ?>"><?php esc_html_e('All events', 'eventora'); ?> →</a>
                    </header>
                    <?php if (!$upcoming) : ?>
                        <div class="eventora-empty">
                            <span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>
                            <p><?php esc_html_e('No upcoming events yet.', 'eventora'); ?></p>
                            <a class="eventora-dash__btn is-primary" href="<?php echo esc_url(admin_url('post-new.php?post_type=' . Eventora_Post_Types::EVENT)); ?>"><?php esc_html_e('Create your first event', 'eventora'); ?></a>
                        </div>
                    <?php else : ?>
                        <ul class="eventora-up">
                            <?php foreach ($upcoming as $post) : ?>
                                <?php
                                $event  = eventora_event($post);
                                $start  = $event->start();
                                $reg    = $event->takes_registrations();
                                $cnt    = $reg ? Eventora_Attendees::counts($event->id) : null;
                                $cap    = $reg ? self::capacity($event) : null;
                                $pct    = ($cap && $cnt) ? min(100, (int) round($cnt['taken'] / $cap * 100)) : 0;
                                $status = $event->status();
                                ?>
                                <li class="eventora-up__item">
                                    <span class="eventora-up__date">
                                        <?php if ($start) : ?>
                                            <span><?php echo esc_html(wp_date('M', $start->getTimestamp(), $start->getTimezone())); ?></span>
                                            <strong><?php echo esc_html(wp_date('j', $start->getTimestamp(), $start->getTimezone())); ?></strong>
                                        <?php else : ?>
                                            <strong>?</strong>
                                        <?php endif; ?>
                                    </span>
                                    <span class="eventora-up__main">
                                        <a class="eventora-up__title" href="<?php echo esc_url((string) get_edit_post_link($post->ID)); ?>"><?php echo esc_html(get_the_title($post)); ?></a>
                                        <span class="eventora-up__meta">
                                            <?php echo esc_html($event->date_text(true)); ?>
                                            <?php if ($event->place_text()) : ?>
                                                · <?php echo esc_html($event->place_text()); ?>
                                            <?php endif; ?>
                                        </span>
                                        <?php if ($event->is_live()) : ?>
                                            <span class="eventora-tag is-live"><?php esc_html_e('Happening now', 'eventora'); ?></span>
                                        <?php elseif ('scheduled' !== $status && '' !== $status) : ?>
                                            <span class="eventora-tag is-<?php echo esc_attr($status); ?>"><?php echo esc_html($event->status_label()); ?></span>
                                        <?php endif; ?>
                                        <?php if ('publish' !== $post->post_status) : ?>
                                            <span class="eventora-tag"><?php echo esc_html((string) get_post_status_object($post->post_status)->label); ?></span>
                                        <?php endif; ?>
                                    </span>
                                    <span class="eventora-up__sales">
                                        <?php if ($reg && $cnt) : ?>
                                            <span class="eventora-up__count">
                                                <?php
                                                if ($cap) {
                                                    /* translators: 1: booked, 2: capacity */
                                                    echo esc_html(sprintf(__('%1$s / %2$s booked', 'eventora'), number_format_i18n($cnt['taken']), number_format_i18n($cap)));
                                                } else {
                                                    /* translators: %s: booked tickets */
                                                    echo esc_html(sprintf(__('%s booked', 'eventora'), number_format_i18n($cnt['taken'])));
                                                }
                                                ?>
                                            </span>
                                            <?php if ($cap) : ?>
                                                <span class="eventora-progress<?php echo $pct >= 90 ? ' is-hot' : ''; ?>"><span style="width: <?php echo esc_attr((string) $pct); ?>%"></span></span>
                                            <?php endif; ?>
                                        <?php else : ?>
                                            <span class="eventora-up__count is-muted"><?php esc_html_e('No registration', 'eventora'); ?></span>
                                        <?php endif; ?>
                                    </span>
                                    <span class="eventora-up__links">
                                        <?php if ($reg) : ?>
                                            <a href="<?php echo esc_url(Eventora_Admin_Attendees::url(['event_id' => $post->ID])); ?>" title="<?php esc_attr_e('Attendees', 'eventora'); ?>"><span class="dashicons dashicons-groups" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e('Attendees', 'eventora'); ?></span></a>
                                            <a href="<?php echo esc_url(add_query_arg(['eventora_checkin' => 'app', 'event' => $post->ID], home_url('/'))); ?>" target="_blank" rel="noopener" title="<?php esc_attr_e('Check-in app', 'eventora'); ?>"><span class="dashicons dashicons-smartphone" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e('Check-in app', 'eventora'); ?></span></a>
                                        <?php endif; ?>
                                        <a href="<?php echo esc_url((string) get_permalink($post)); ?>" target="_blank" rel="noopener" title="<?php esc_attr_e('View', 'eventora'); ?>"><span class="dashicons dashicons-external" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e('View', 'eventora'); ?></span></a>
                                    </span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>

                <div class="eventora-dash__stack">
                    <section class="eventora-card">
                        <header class="eventora-card__head"><h2><?php esc_html_e('Needs attention', 'eventora'); ?></h2></header>
                        <ul class="eventora-todo">
                            <?php
                            $todo = [];
                            if (!empty($counts->pending) && current_user_can('edit_others_posts')) {
                                $todo[] = [
                                    'dashicons-visibility',
                                    /* translators: %s: number of events */
                                    sprintf(_n('%s submitted event to review', '%s submitted events to review', (int) $counts->pending, 'eventora'), number_format_i18n((int) $counts->pending)),
                                    admin_url('edit.php?post_status=pending&post_type=' . Eventora_Post_Types::EVENT),
                                ];
                            }
                            if ($pending) {
                                $todo[] = [
                                    'dashicons-clock',
                                    /* translators: %s: number of tickets */
                                    sprintf(_n('%s ticket awaiting payment', '%s tickets awaiting payment', $pending, 'eventora'), number_format_i18n($pending)),
                                    Eventora_Admin_Attendees::url(['status' => 'pending']),
                                ];
                            }
                            foreach ($upcoming as $post) {
                                $event = eventora_event($post);
                                if ($event->takes_registrations() && $event->sold_out()) {
                                    $todo[] = [
                                        'dashicons-star-filled',
                                        /* translators: %s: event title */
                                        sprintf(__('%s is sold out', 'eventora'), get_the_title($post)),
                                        (string) get_edit_post_link($post->ID, 'url'),
                                    ];
                                }
                            }
                            if (!empty($counts->draft)) {
                                $todo[] = [
                                    'dashicons-edit',
                                    /* translators: %s: number of drafts */
                                    sprintf(_n('%s draft event', '%s draft events', (int) $counts->draft, 'eventora'), number_format_i18n((int) $counts->draft)),
                                    admin_url('edit.php?post_status=draft&post_type=' . Eventora_Post_Types::EVENT),
                                ];
                            }
                            ?>
                            <?php if (!$todo) : ?>
                                <li class="is-done"><span class="dashicons dashicons-yes" aria-hidden="true"></span><?php esc_html_e('All caught up. Nothing needs your attention.', 'eventora'); ?></li>
                            <?php endif; ?>
                            <?php foreach ($todo as $item) : ?>
                                <li><a href="<?php echo esc_url($item[2]); ?>"><span class="dashicons <?php echo esc_attr($item[0]); ?>" aria-hidden="true"></span><?php echo esc_html($item[1]); ?></a></li>
                            <?php endforeach; ?>
                        </ul>
                    </section>

                    <section class="eventora-card">
                        <header class="eventora-card__head"><h2><?php esc_html_e('Top events', 'eventora'); ?></h2></header>
                        <?php if (!$top) : ?>
                            <p class="eventora-card__empty"><?php esc_html_e('No bookings in this period.', 'eventora'); ?></p>
                        <?php else : ?>
                            <ol class="eventora-top">
                                <?php $top_max = max(1, (int) $top[0]->n); ?>
                                <?php foreach ($top as $row) : ?>
                                    <li>
                                        <span class="eventora-top__name"><?php echo esc_html(get_the_title((int) $row->event_id) ? get_the_title((int) $row->event_id) : __('(deleted event)', 'eventora')); ?></span>
                                        <span class="eventora-top__n"><?php echo esc_html(number_format_i18n((int) $row->n)); ?></span>
                                        <span class="eventora-progress"><span style="width: <?php echo esc_attr((string) round((int) $row->n / $top_max * 100)); ?>%"></span></span>
                                    </li>
                                <?php endforeach; ?>
                            </ol>
                        <?php endif; ?>
                    </section>
                </div>
            </div>

            <section class="eventora-card">
                <header class="eventora-card__head">
                    <h2><?php esc_html_e('Latest bookings', 'eventora'); ?></h2>
                    <a href="<?php echo esc_url(Eventora_Admin_Attendees::url()); ?>"><?php esc_html_e('All attendees', 'eventora'); ?> →</a>
                </header>
                <?php if (!$recent) : ?>
                    <p class="eventora-card__empty"><?php esc_html_e('No bookings yet. They appear here as soon as someone registers.', 'eventora'); ?></p>
                <?php else : ?>
                    <table class="eventora-table">
                        <thead>
                            <tr>
                                <th scope="col"><?php esc_html_e('Attendee', 'eventora'); ?></th>
                                <th scope="col"><?php esc_html_e('Event', 'eventora'); ?></th>
                                <th scope="col"><?php esc_html_e('Tickets', 'eventora'); ?></th>
                                <th scope="col"><?php esc_html_e('Total', 'eventora'); ?></th>
                                <th scope="col"><?php esc_html_e('Status', 'eventora'); ?></th>
                                <th scope="col"><?php esc_html_e('When', 'eventora'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $statuses = Eventora_Attendees::statuses(); ?>
                            <?php foreach ($recent as $row) : ?>
                                <?php
                                $created = strtotime($row->created . ' UTC');
                                $initial = function_exists('mb_substr') ? mb_strtoupper(mb_substr((string) $row->name, 0, 1)) : strtoupper(substr((string) $row->name, 0, 1));
                                ?>
                                <tr>
                                    <td>
                                        <span class="eventora-avatar" style="--eventora-hue: <?php echo esc_attr((string) eventora_hue(crc32((string) $row->email))); ?>" aria-hidden="true"><?php echo esc_html($initial); ?></span>
                                        <span class="eventora-table__who"><strong><?php echo esc_html($row->name); ?></strong><span><?php echo esc_html($row->email); ?></span></span>
                                    </td>
                                    <td><a href="<?php echo esc_url(Eventora_Admin_Attendees::url(['event_id' => (int) $row->event_id])); ?>"><?php echo esc_html(get_the_title((int) $row->event_id)); ?></a></td>
                                    <td><?php echo esc_html(number_format_i18n((int) $row->n)); ?></td>
                                    <td><?php echo (float) $row->total > 0 ? esc_html(Eventora_Attendees::money($row->total, $row->currency)) : esc_html__('Free', 'eventora'); ?></td>
                                    <td><span class="eventora-tag is-<?php echo esc_attr($row->status); ?>"><?php echo esc_html($statuses[$row->status] ?? $row->status); ?></span></td>
                                    <td class="eventora-table__time" title="<?php echo esc_attr(wp_date(get_option('date_format') . ' ' . get_option('time_format'), $created)); ?>">
                                        <?php
                                        /* translators: %s: time difference, e.g. 5 mins */
                                        echo esc_html(sprintf(__('%s ago', 'eventora'), human_time_diff($created, $now)));
                                        ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

            <p class="eventora-dash__foot">
                <?php
                /* translators: %s: number of published events */
                echo esc_html(sprintf(__('%s published events in total. Figures include only events you can manage.', 'eventora'), number_format_i18n((int) ($counts->publish ?? 0))));
                ?>
            </p>
        </div>
        <?php
    }

    /**
     * WordPress dashboard widget.
     *
     * @return void
     */
    public static function render_widget()
    {
        $now    = time();
        $totals = self::totals($now - 30 * DAY_IN_SECONDS, $now);
        $rev    = self::revenue_text($totals['revenue']);
        $next   = self::upcoming(3);
        ?>
        <div class="eventora-glance">
            <div class="eventora-glance__stats">
                <div><strong><?php echo esc_html(number_format_i18n($totals['sold'])); ?></strong><span><?php esc_html_e('Tickets, 30 days', 'eventora'); ?></span></div>
                <div><strong><?php echo esc_html($rev[0]); ?></strong><span><?php esc_html_e('Revenue, 30 days', 'eventora'); ?></span></div>
                <div><strong><?php echo esc_html(number_format_i18n(self::upcoming(-1))); ?></strong><span><?php esc_html_e('Upcoming events', 'eventora'); ?></span></div>
            </div>
            <?php if ($next) : ?>
                <ul class="eventora-glance__list">
                    <?php foreach ($next as $post) : ?>
                        <?php $event = eventora_event($post); ?>
                        <li><a href="<?php echo esc_url((string) get_edit_post_link($post->ID)); ?>"><?php echo esc_html(get_the_title($post)); ?></a><span><?php echo esc_html($event->date_text(true)); ?></span></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <p class="eventora-glance__foot"><a class="button button-primary" href="<?php echo esc_url(self::url()); ?>"><?php esc_html_e('Open Eventora dashboard', 'eventora'); ?></a></p>
        </div>
        <?php
    }
}
