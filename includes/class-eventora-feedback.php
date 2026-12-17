<?php
/**
 * Survey after the event: star rating, comment and an optional own
 * question. Shown on the booking page once the event has ended and linked
 * from the follow-up email.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Feedback
{
    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_action('template_redirect', [__CLASS__, 'handle'], 6);
        if (is_admin()) {
            add_action('add_meta_boxes_' . Eventora_Post_Types::EVENT, [__CLASS__, 'meta_box']);
        }
    }

    /**
     * Is the survey on?
     *
     * @return bool
     */
    public static function enabled()
    {
        return (bool) eventora_setting('survey', 1);
    }

    /**
     * Can this booking answer the survey?
     *
     * @param array          $rows  Attendees.
     * @param Eventora_Event $event Event.
     * @return bool
     */
    public static function can_answer($rows, $event)
    {
        if (!self::enabled() || !$rows || !$event->has_ended() || 'cancelled' === $event->status()) {
            return false;
        }
        foreach ($rows as $row) {
            if ('confirmed' === $row->status && (!eventora_setting('survey_checkin', 0) || $row->checked_in)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Survey link (booking page, survey section).
     *
     * @param string $booking  Token.
     * @param int    $event_id Event.
     * @return string
     */
    public static function survey_url($booking, $event_id)
    {
        return Eventora_Attendees::booking_url($booking, $event_id) . '#eventora-survey';
    }

    /**
     * The answer stored on the first ticket of the booking.
     *
     * @param array $rows Attendees.
     * @return object|null
     */
    private static function answer_row($rows)
    {
        $first = null;
        foreach ($rows as $row) {
            if (null === $first || (int) $row->id < (int) $first->id) {
                $first = $row;
            }
        }
        return $first;
    }

    /**
     * Save the survey.
     *
     * @return void
     */
    public static function handle()
    {
        if (!isset($_SERVER['REQUEST_METHOD']) || 'POST' !== sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) || !isset($_POST['eventora_feedback'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified below.
            return;
        }
        $booking = sanitize_text_field(wp_unslash($_POST['eventora_feedback'])); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified below.
        $nonce   = isset($_POST['_eventora_fb_nonce']) ? sanitize_text_field(wp_unslash($_POST['_eventora_fb_nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'eventora_feedback_' . $booking)) {
            return;
        }
        $rows  = Eventora_Attendees::by_booking($booking);
        $event = $rows ? eventora_event((int) $rows[0]->event_id) : null;
        if (!$event || !self::can_answer($rows, $event)) {
            return;
        }
        $rating  = isset($_POST['eventora_rating']) ? max(0, min(5, absint($_POST['eventora_rating']))) : 0;
        $comment = isset($_POST['eventora_comment']) ? sanitize_textarea_field(wp_unslash($_POST['eventora_comment'])) : '';
        $extra   = isset($_POST['eventora_extra']) ? sanitize_textarea_field(wp_unslash($_POST['eventora_extra'])) : '';
        $data    = [
            'comment' => substr($comment, 0, 3000),
            'extra'   => substr($extra, 0, 3000),
            'time'    => current_time('mysql', true),
        ];
        $row = self::answer_row($rows);
        Eventora_Attendees::update(
            [(int) $row->id],
            [
                'rating'   => $rating,
                'feedback' => (string) wp_json_encode($data),
            ]
        );
        do_action('eventora_feedback_saved', $booking, $event->id, $rating, $data);
        wp_safe_redirect(add_query_arg('eventora_thanks', 1, Eventora_Attendees::booking_url($booking, $event->id)) . '#eventora-survey');
        exit;
    }

    /**
     * Decode a stored answer.
     *
     * @param object $row Attendee.
     * @return array comment, extra, time.
     */
    public static function decode($row)
    {
        $data = json_decode((string) ($row->feedback ?? ''), true);
        return wp_parse_args(
            is_array($data) ? $data : [],
            [
                'comment' => '',
                'extra'   => '',
                'time'    => '',
            ]
        );
    }

    /**
     * Survey on the booking page.
     *
     * @param array          $rows  Attendees.
     * @param Eventora_Event $event Event.
     * @return string
     */
    public static function booking_html($rows, $event)
    {
        if (!self::can_answer($rows, $event)) {
            return '';
        }
        $row      = self::answer_row($rows);
        $answer   = self::decode($row);
        $rating   = (int) $row->rating;
        $question = trim((string) eventora_setting('survey_question', ''));
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- status message only.
        $thanks   = !empty($_GET['eventora_thanks']);
        ob_start();
        ?>
        <section class="eventora-survey" id="eventora-survey">
            <?php if ($thanks) : ?>
                <p class="eventora-message eventora-message--success" role="status"><?php esc_html_e('Thank you for your feedback!', 'eventora'); ?></p>
            <?php endif; ?>
            <h3 class="eventora-survey__title"><?php echo $rating ? esc_html__('Your feedback', 'eventora') : esc_html__('How was the event?', 'eventora'); ?></h3>
            <form method="post" action="<?php echo esc_url(Eventora_Attendees::booking_url($row->booking, $event->id)); ?>">
                <?php wp_nonce_field('eventora_feedback_' . $row->booking, '_eventora_fb_nonce'); ?>
                <input type="hidden" name="eventora_feedback" value="<?php echo esc_attr($row->booking); ?>">
                <fieldset class="eventora-stars">
                    <legend class="screen-reader-text"><?php esc_html_e('Your rating', 'eventora'); ?></legend>
                    <?php for ($i = 5; $i >= 1; $i--) : ?>
                        <input type="radio" id="eventora-star-<?php echo esc_attr((string) $i); ?>" name="eventora_rating" value="<?php echo esc_attr((string) $i); ?>" <?php checked($rating, $i); ?> required>
                        <label for="eventora-star-<?php echo esc_attr((string) $i); ?>" title="<?php echo esc_attr(sprintf(/* translators: %d: stars */ _n('%d star', '%d stars', $i, 'eventora'), $i)); ?>"><span class="screen-reader-text"><?php echo esc_html(sprintf(/* translators: %d: stars */ _n('%d star', '%d stars', $i, 'eventora'), $i)); ?></span></label>
                    <?php endfor; ?>
                </fieldset>
                <div class="eventora-field">
                    <label class="eventora-label" for="eventora-comment"><?php esc_html_e('What did you like, and what could be better?', 'eventora'); ?></label>
                    <textarea class="eventora-input" id="eventora-comment" name="eventora_comment" rows="3"><?php echo esc_textarea($answer['comment']); ?></textarea>
                </div>
                <?php if ('' !== $question) : ?>
                    <div class="eventora-field">
                        <label class="eventora-label" for="eventora-extra"><?php echo esc_html($question); ?></label>
                        <textarea class="eventora-input" id="eventora-extra" name="eventora_extra" rows="2"><?php echo esc_textarea($answer['extra']); ?></textarea>
                    </div>
                <?php endif; ?>
                <p><button type="submit" class="eventora-button eventora-button--primary"><?php echo $rating ? esc_html__('Update feedback', 'eventora') : esc_html__('Send feedback', 'eventora'); ?></button></p>
            </form>
        </section>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * Answers of an event.
     *
     * @param int $event_id Event.
     * @return array rows (with rating > 0), average, count, by_star.
     */
    public static function summary($event_id)
    {
        global $wpdb;
        $table = Eventora_Attendees::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT id, booking, name, email, rating, feedback FROM {$table} WHERE event_id = %d AND rating > 0 ORDER BY id DESC", $event_id));
        $by   = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
        $sum  = 0;
        foreach ($rows as $row) {
            $by[(int) $row->rating]++;
            $sum += (int) $row->rating;
        }
        return [
            'rows'    => $rows,
            'count'   => count($rows),
            'average' => $rows ? round($sum / count($rows), 1) : 0,
            'by_star' => $by,
        ];
    }

    /**
     * Results box on the event screen.
     *
     * @param WP_Post $post Event.
     * @return void
     */
    public static function meta_box($post)
    {
        if (self::summary($post->ID)['count']) {
            add_meta_box('eventora-feedback', __('Feedback', 'eventora'), [__CLASS__, 'box'], Eventora_Post_Types::EVENT, 'normal', 'default');
        }
    }

    /**
     * Results markup.
     *
     * @param WP_Post $post Event.
     * @return void
     */
    public static function box($post)
    {
        $s = self::summary($post->ID);
        $q = trim((string) eventora_setting('survey_question', ''));
        ?>
        <div class="eventora-fb">
            <div class="eventora-fb__score">
                <strong><?php echo esc_html(number_format_i18n($s['average'], 1)); ?></strong>
                <span class="eventora-fb__stars" aria-hidden="true"><?php echo esc_html(str_repeat('★', (int) round($s['average'])) . str_repeat('☆', 5 - (int) round($s['average']))); ?></span>
                <span><?php echo esc_html(sprintf(/* translators: %d: answers */ _n('%d answer', '%d answers', $s['count'], 'eventora'), $s['count'])); ?></span>
            </div>
            <div class="eventora-fb__bars">
                <?php foreach ($s['by_star'] as $star => $n) : ?>
                    <div class="eventora-fb__bar"><span><?php echo esc_html($star . ' ★'); ?></span><i style="--w:<?php echo esc_attr((string) ($s['count'] ? round(100 * $n / $s['count']) : 0)); ?>%"></i><span><?php echo esc_html((string) $n); ?></span></div>
                <?php endforeach; ?>
            </div>
        </div>
        <ul class="eventora-fb__list">
            <?php foreach ($s['rows'] as $row) : ?>
                <?php $a = self::decode($row); ?>
                <?php if ('' === $a['comment'] && '' === $a['extra']) : ?>
                    <?php continue; ?>
                <?php endif; ?>
                <li>
                    <span class="eventora-fb__stars"><?php echo esc_html(str_repeat('★', (int) $row->rating)); ?></span>
                    <strong><?php echo esc_html($row->name); ?></strong>
                    <?php if ('' !== $a['comment']) : ?>
                        <p><?php echo esc_html($a['comment']); ?></p>
                    <?php endif; ?>
                    <?php if ('' !== $a['extra']) : ?>
                        <p><em><?php echo esc_html('' !== $q ? $q : __('Answer', 'eventora')); ?>:</em> <?php echo esc_html($a['extra']); ?></p>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php
    }
}
