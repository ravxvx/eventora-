<?php
/**
 * Seating plans: rows of seats, chosen by the visitor when booking.
 *
 * Plan format (one row per line): "A 12" or with aisles "C 4-8-4".
 * Seat IDs are the row label plus the seat number: "A7".
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Seating
{
    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        if (is_admin()) {
            add_action('add_meta_boxes_' . Eventora_Post_Types::EVENT, [__CLASS__, 'meta_box']);
            add_action('save_post_' . Eventora_Post_Types::EVENT, [__CLASS__, 'save'], 15, 2);
        }
    }

    /**
     * Stored plan.
     *
     * @param int $event_id Event.
     * @return array enabled, rows (text), blocked (text), stage (text).
     */
    public static function plan_data($event_id)
    {
        $plan = get_post_meta($event_id, '_eventora_seating', true);
        return wp_parse_args(
            is_array($plan) ? $plan : [],
            [
                'enabled' => 0,
                'rows'    => '',
                'blocked' => '',
                'stage'   => '',
            ]
        );
    }

    /**
     * Does this event use a seating plan?
     *
     * @param Eventora_Event $event Event.
     * @return bool
     */
    public static function enabled($event)
    {
        $plan = self::plan_data($event->id);
        return !empty($plan['enabled']) && '' !== trim($plan['rows']);
    }

    /**
     * Parse the plan into rows of seats.
     *
     * @param string $text Plan text.
     * @return array list of [label, [blocks of seat numbers]]
     */
    public static function rows($text)
    {
        $rows = [];
        foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $line) {
            if (!preg_match('/^\s*([A-Za-z0-9]{1,4})\s*[:\s]\s*([0-9]+(?:\s*-\s*[0-9]+)*)\s*$/', $line, $m)) {
                continue;
            }
            $label  = strtoupper($m[1]);
            $blocks = [];
            $n      = 0;
            foreach (preg_split('/\s*-\s*/', $m[2]) as $size) {
                $size  = min(100, absint($size));
                $block = [];
                for ($i = 0; $i < $size; $i++) {
                    $block[] = ++$n;
                }
                if ($block) {
                    $blocks[] = $block;
                }
            }
            if ($blocks) {
                $rows[] = [$label, $blocks];
            }
            if (count($rows) >= 60) {
                break;
            }
        }
        return $rows;
    }

    /**
     * All seat IDs of a plan.
     *
     * @param string $text Plan text.
     * @return string[]
     */
    public static function all_seats($text)
    {
        $out = [];
        foreach (self::rows($text) as $row) {
            foreach ($row[1] as $block) {
                foreach ($block as $n) {
                    $out[] = $row[0] . $n;
                }
            }
        }
        return $out;
    }

    /**
     * Turn "a1, A2 b3" into ["A1", "A2", "B3"].
     *
     * @param string $text Text.
     * @return string[]
     */
    public static function parse($text)
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', strtoupper((string) $text)) as $seat) {
            if (preg_match('/^[A-Z0-9]{1,4}[0-9]{1,3}$/', $seat)) {
                $out[$seat] = $seat;
            }
        }
        return array_values($out);
    }

    /**
     * Seats that cannot be booked (blocked or already booked).
     *
     * @param Eventora_Event $event Event.
     * @return array seat => 'blocked'|'taken'
     */
    public static function unavailable($event)
    {
        global $wpdb;
        $plan = self::plan_data($event->id);
        $out  = [];
        foreach (self::parse($plan['blocked']) as $seat) {
            $out[$seat] = 'blocked';
        }
        $table = Eventora_Attendees::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table, must be live.
        $taken = (array) $wpdb->get_col($wpdb->prepare("SELECT seat FROM {$table} WHERE event_id = %d AND seat <> '' AND status <> 'cancelled'", $event->id));
        foreach ($taken as $seat) {
            $out[$seat] = 'taken';
        }
        return $out;
    }

    /**
     * Seats that can still be booked.
     *
     * @param Eventora_Event $event Event.
     * @return int
     */
    public static function free_count($event)
    {
        $plan = self::plan_data($event->id);
        $all  = self::all_seats($plan['rows']);
        return count(array_diff($all, array_keys(self::unavailable($event))));
    }

    /**
     * Give each ticket of the booking one of the chosen seats.
     * Call while holding the booking lock.
     *
     * @param Eventora_Event $event Event.
     * @param array          $lines [ticket, qty].
     * @param string[]       $seats Chosen seats.
     * @return array|WP_Error Lines with ticket['seats'].
     */
    public static function assign($event, $lines, $seats)
    {
        $plan  = self::plan_data($event->id);
        $all   = array_flip(self::all_seats($plan['rows']));
        $gone  = self::unavailable($event);
        foreach ($seats as $seat) {
            if (!isset($all[$seat])) {
                /* translators: %s: seat */
                return new WP_Error('seat', sprintf(__('Seat %s does not exist.', 'eventora'), $seat));
            }
            if (isset($gone[$seat])) {
                /* translators: %s: seat */
                return new WP_Error('seat', sprintf(__('Sorry, seat %s was just taken. Please choose another one.', 'eventora'), $seat));
            }
        }
        $i = 0;
        foreach ($lines as $k => $line) {
            $lines[$k][0]['seats'] = array_slice($seats, $i, $line[1]);
            $i += $line[1];
        }
        return $lines;
    }

    /**
     * Seat picker in the booking form.
     *
     * @param Eventora_Event $event  Event.
     * @param string[]       $chosen Seats chosen before (form errors).
     * @return string
     */
    public static function picker_html($event, $chosen = [])
    {
        if (!self::enabled($event)) {
            return '';
        }
        wp_enqueue_style('eventora-seats', EVENTORA_URL . 'assets/eventora-seats.css', [], EVENTORA_VERSION);
        $plan   = self::plan_data($event->id);
        $gone   = self::unavailable($event);
        $chosen = array_flip(array_diff($chosen, array_keys($gone)));
        ob_start();
        ?>
        <div class="eventora-seats" data-eventora-seats>
            <div class="eventora-seats__head">
                <strong><?php esc_html_e('Choose your seats', 'eventora'); ?></strong>
                <span class="eventora-seats__count" aria-live="polite" data-template="<?php /* translators: 1: chosen, 2: needed */ esc_attr_e('%1$s of %2$s chosen', 'eventora'); ?>"></span>
            </div>
            <div class="eventora-seats__scroll">
                <div class="eventora-seats__plan">
                    <div class="eventora-seats__stage"><?php echo esc_html('' !== trim($plan['stage']) ? $plan['stage'] : __('Stage', 'eventora')); ?></div>
                    <?php foreach (self::rows($plan['rows']) as $row) : ?>
                        <div class="eventora-seats__row">
                            <span class="eventora-seats__label" aria-hidden="true"><?php echo esc_html($row[0]); ?></span>
                            <?php foreach ($row[1] as $b => $block) : ?>
                                <?php if ($b > 0) : ?>
                                    <span class="eventora-seats__aisle" aria-hidden="true"></span>
                                <?php endif; ?>
                                <?php foreach ($block as $n) : ?>
                                    <?php
                                    $seat  = $row[0] . $n;
                                    $state = $gone[$seat] ?? '';
                                    /* translators: 1: row, 2: seat number */
                                    $label = sprintf(__('Row %1$s, seat %2$d', 'eventora'), $row[0], $n);
                                    ?>
                                    <button type="button" class="eventora-seat<?php echo $state ? ' is-' . esc_attr($state) : ''; ?><?php echo isset($chosen[$seat]) ? ' is-chosen' : ''; ?>" data-seat="<?php echo esc_attr($seat); ?>" aria-pressed="<?php echo isset($chosen[$seat]) ? 'true' : 'false'; ?>" aria-label="<?php echo esc_attr($label . ($state ? ' – ' . ('taken' === $state ? __('taken', 'eventora') : __('not available', 'eventora')) : '')); ?>"<?php disabled((bool) $state); ?>><?php echo (int) $n; ?></button>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                            <span class="eventora-seats__label" aria-hidden="true"><?php echo esc_html($row[0]); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <p class="eventora-seats__legend">
                <span><i class="eventora-seat eventora-seat--key"></i><?php esc_html_e('Free', 'eventora'); ?></span>
                <span><i class="eventora-seat eventora-seat--key is-chosen"></i><?php esc_html_e('Your choice', 'eventora'); ?></span>
                <span><i class="eventora-seat eventora-seat--key is-taken"></i><?php esc_html_e('Taken', 'eventora'); ?></span>
            </p>
            <input type="hidden" name="eventora_seats" value="<?php echo esc_attr(implode(',', array_keys($chosen))); ?>">
        </div>
        <?php
        return (string) ob_get_clean();
    }

    /* ------------------------------------------------------------------
     * Admin
     * ------------------------------------------------------------------ */

    /**
     * Register the box.
     *
     * @return void
     */
    public static function meta_box()
    {
        add_meta_box('eventora-seating', __('Seating plan', 'eventora'), [__CLASS__, 'box'], Eventora_Post_Types::EVENT, 'normal', 'default');
    }

    /**
     * Box markup.
     *
     * @param WP_Post $post Event.
     * @return void
     */
    public static function box($post)
    {
        $plan  = self::plan_data($post->ID);
        $event = eventora_event($post);
        wp_nonce_field('eventora_seating_' . $post->ID, 'eventora_seating_nonce');
        ?>
        <div class="eventora-seating-admin">
            <p><label><input type="checkbox" name="eventora_seating[enabled]" value="1" <?php checked(!empty($plan['enabled'])); ?>> <?php esc_html_e('Visitors choose their seats when booking', 'eventora'); ?></label></p>
            <div class="eventora-seating-admin__grid">
                <p>
                    <label for="eventora-seating-rows"><strong><?php esc_html_e('Rows', 'eventora'); ?></strong></label><br>
                    <textarea id="eventora-seating-rows" name="eventora_seating[rows]" rows="8" class="large-text code" placeholder="A 10&#10;B 12&#10;C 4-8-4"><?php echo esc_textarea($plan['rows']); ?></textarea>
                    <span class="description"><?php esc_html_e('One row per line: the row name and the number of seats, e.g. “A 10”. Add aisles with dashes: “C 4-8-4” is 4 seats, an aisle, 8 seats, an aisle and 4 seats.', 'eventora'); ?></span>
                </p>
                <p>
                    <label for="eventora-seating-blocked"><strong><?php esc_html_e('Seats not for sale', 'eventora'); ?></strong></label><br>
                    <textarea id="eventora-seating-blocked" name="eventora_seating[blocked]" rows="3" class="large-text code" placeholder="A1, A2"><?php echo esc_textarea($plan['blocked']); ?></textarea>
                    <span class="description"><?php esc_html_e('For example seats kept for guests or sold elsewhere.', 'eventora'); ?></span>
                    <br><br>
                    <label for="eventora-seating-stage"><strong><?php esc_html_e('Stage label', 'eventora'); ?></strong></label><br>
                    <input type="text" id="eventora-seating-stage" name="eventora_seating[stage]" value="<?php echo esc_attr($plan['stage']); ?>" class="regular-text" placeholder="<?php esc_attr_e('Stage', 'eventora'); ?>">
                </p>
            </div>
            <?php $all = self::all_seats($plan['rows']); ?>
            <?php if ($all && $event) : ?>
                <p class="description">
                    <?php
                    /* translators: 1: seats in the plan, 2: seats that can still be booked */
                    echo esc_html(sprintf(__('%1$d seats in the plan, %2$d still free. The number of tickets sold is limited to the free seats.', 'eventora'), count($all), self::free_count($event)));
                    ?>
                </p>
                <div class="eventora eventora-seats-preview"><?php echo self::picker_html($event); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Save the box.
     *
     * @param int     $post_id Event.
     * @param WP_Post $post    Post.
     * @return void
     */
    public static function save($post_id, $post)
    {
        unset($post);
        if (!isset($_POST['eventora_seating_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['eventora_seating_nonce'])), 'eventora_seating_' . $post_id)) {
            return;
        }
        if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || !current_user_can('edit_post', $post_id)) {
            return;
        }
        $raw  = isset($_POST['eventora_seating']) && is_array($_POST['eventora_seating']) ? wp_unslash($_POST['eventora_seating']) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each key sanitized below.
        $rows = [];
        foreach (self::rows(sanitize_textarea_field((string) ($raw['rows'] ?? ''))) as $row) {
            $rows[] = $row[0] . ' ' . implode('-', array_map('count', $row[1]));
        }
        update_post_meta(
            $post_id,
            '_eventora_seating',
            [
                'enabled' => empty($raw['enabled']) ? 0 : 1,
                'rows'    => implode("\n", $rows),
                'blocked' => implode(', ', self::parse(sanitize_textarea_field((string) ($raw['blocked'] ?? '')))),
                'stage'   => sanitize_text_field((string) ($raw['stage'] ?? '')),
            ]
        );
    }
}
