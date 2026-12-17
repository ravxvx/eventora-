<?php
/**
 * Compact header of a single event: image beside the date, place, price,
 * countdown and the ticket button.
 *
 * Override: yourtheme/eventora/event-hero.php
 *
 * @package Eventora
 * @var array $args event (Eventora_Event).
 */

if (!defined('ABSPATH')) {
    exit;
}

/** @var Eventora_Event $eventora_e */
$eventora_e     = $args['event'];
$eventora_start = (int) $eventora_e->meta('start_ts');
$eventora_tz    = $eventora_e->timezone();
$eventora_cats  = get_the_terms($eventora_e->id, Eventora_Post_Types::CATEGORY);
$eventora_hue   = eventora_hue($eventora_cats && !is_wp_error($eventora_cats) ? (int) $eventora_cats[0]->term_id : (int) $eventora_e->id);
$eventora_img   = Eventora_Frontend::hero_image($eventora_e);
$eventora_open  = $eventora_e->takes_registrations() && $eventora_e->registration_open() && !$eventora_e->sold_out();
$eventora_cta   = $eventora_e->takes_registrations() ? '#eventora-register' : (string) $eventora_e->meta('ticket_url');
$eventora_secs  = $eventora_start - time();
?>
<div class="eventora-hero-wrap"><section class="eventora eventora-hero<?php echo $eventora_img ? '' : ' eventora-hero--noimg'; ?>" style="--eventora-hue: <?php echo esc_attr((string) $eventora_hue); ?>">
    <div class="eventora-hero__media">
        <?php if ($eventora_img) : ?>
            <?php echo $eventora_img; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core image markup. ?>
        <?php endif; ?>
        <?php if ($eventora_start) : ?>
            <div class="eventora-hero__date" aria-hidden="true">
                <span><?php echo esc_html(wp_date('M', $eventora_start, $eventora_tz)); ?></span>
                <strong><?php echo esc_html(wp_date('j', $eventora_start, $eventora_tz)); ?></strong>
                <span><?php echo esc_html(wp_date('D', $eventora_start, $eventora_tz)); ?></span>
            </div>
        <?php endif; ?>
    </div>
    <div class="eventora-hero__body">
        <p class="eventora-hero__chips">
            <?php if ($eventora_cats && !is_wp_error($eventora_cats)) : ?>
                <?php foreach (array_slice($eventora_cats, 0, 2) as $eventora_cat) : ?>
                    <a class="eventora-hero__chip" href="<?php echo esc_url((string) get_term_link($eventora_cat)); ?>"><?php echo esc_html($eventora_cat->name); ?></a>
                <?php endforeach; ?>
            <?php endif; ?>
            <?php if ($eventora_e->is_live()) : ?>
                <span class="eventora-hero__chip is-live"><?php esc_html_e('Happening now', 'eventora'); ?></span>
            <?php elseif ('online' === $eventora_e->attendance()) : ?>
                <span class="eventora-hero__chip"><?php esc_html_e('Online', 'eventora'); ?></span>
            <?php endif; ?>
            <?php
            $eventora_early = null;
            if ($eventora_e->takes_registrations()) {
                foreach ($eventora_e->tickets() as $eventora_t) {
                    $eventora_p = Eventora_Pricing::ticket_price($eventora_e, $eventora_t);
                    if ($eventora_p['early'] && (null === $eventora_early || $eventora_p['price'] < $eventora_early['price'])) {
                        $eventora_early = $eventora_p;
                    }
                }
            }
            if ($eventora_early) :
                ?>
                <span class="eventora-hero__chip is-early">
                    <?php
                    /* translators: 1: price, 2: date */
                    echo esc_html(sprintf(__('Early bird from %1$s until %2$s', 'eventora'), Eventora_Attendees::money($eventora_early['price']), wp_date(get_option('date_format'), $eventora_early['until'], $eventora_e->timezone())));
                    ?>
                </span>
            <?php endif; ?>
        </p>
        <ul class="eventora-hero__facts">
            <li><span class="eventora-icon eventora-icon--calendar" aria-hidden="true"></span><?php echo esc_html($eventora_e->date_text()); ?></li>
            <?php if ($eventora_e->place_text()) : ?>
                <li><span class="eventora-icon eventora-icon--pin" aria-hidden="true"></span><?php echo esc_html($eventora_e->place_text()); ?></li>
            <?php endif; ?>
            <li><span class="eventora-icon eventora-icon--ticket" aria-hidden="true"></span><?php echo esc_html($eventora_e->price_text()); ?></li>
        </ul>
        <?php if ($eventora_secs > 0 && 'cancelled' !== $eventora_e->status()) : ?>
            <p class="eventora-hero__countdown" data-eventora-countdown="<?php echo esc_attr((string) $eventora_start); ?>">
                <span class="eventora-icon eventora-icon--clock" aria-hidden="true"></span>
                <span class="eventora-hero__countdown-text">
                    <?php
                    $eventora_days = (int) floor($eventora_secs / DAY_IN_SECONDS);
                    if ($eventora_days >= 1) {
                        /* translators: %d: days */
                        echo esc_html(sprintf(_n('Starts in %d day', 'Starts in %d days', $eventora_days, 'eventora'), $eventora_days));
                    } else {
                        /* translators: %s: hours and minutes */
                        echo esc_html(sprintf(__('Starts in %s', 'eventora'), sprintf('%d h %02d min', floor($eventora_secs / HOUR_IN_SECONDS), floor(($eventora_secs % HOUR_IN_SECONDS) / 60))));
                    }
                    ?>
                </span>
            </p>
        <?php endif; ?>
        <p class="eventora-hero__actions">
            <?php if ($eventora_open || (!$eventora_e->takes_registrations() && $eventora_cta && $eventora_e->registration_open())) : ?>
                <a class="eventora-button eventora-button--primary" href="<?php echo esc_url($eventora_cta); ?>"<?php echo 0 === strpos($eventora_cta, '#') ? '' : ' target="_blank" rel="noopener"'; ?>><?php echo 'paid' === $eventora_e->meta('ticket_type') ? esc_html__('Get tickets', 'eventora') : esc_html__('Register', 'eventora'); ?></a>
            <?php elseif ($eventora_e->takes_registrations() && $eventora_e->registration_open() && Eventora_Waitlist::enabled()) : ?>
                <a class="eventora-button eventora-button--primary" href="#eventora-register"><?php esc_html_e('Join the waiting list', 'eventora'); ?></a>
            <?php endif; ?>
            <?php if (!$eventora_e->has_ended() && 'cancelled' !== $eventora_e->status() && $eventora_e->google_calendar_url()) : ?>
                <a class="eventora-button" href="<?php echo esc_url($eventora_e->google_calendar_url()); ?>" target="_blank" rel="noopener nofollow"><?php esc_html_e('Add to calendar', 'eventora'); ?></a>
            <?php endif; ?>
        </p>
    </div>
</section></div>
