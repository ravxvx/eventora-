<?php
/**
 * One booking as a compact ticket card.
 *
 * Override: yourtheme/eventora/dashboard-booking.php
 *
 * @package Eventora
 * @var array $args booking (see Eventora_Registration::my_bookings()), qr (bool).
 */

if (!defined('ABSPATH')) {
    exit;
}

$eventora_b      = $args['booking'];
$eventora_ev     = $eventora_b['event'];
$eventora_post   = $eventora_b['post'];
$eventora_st     = $eventora_b['status'];
$eventora_labels = Eventora_Attendees::statuses();
$eventora_count  = count($eventora_b['live'] ? $eventora_b['live'] : $eventora_b['rows']);
$eventora_first  = $eventora_b['live'] ? $eventora_b['live'][0] : null;
$eventora_hue    = eventora_hue($eventora_post->ID);
$eventora_cats   = get_the_terms($eventora_post, Eventora_Post_Types::CATEGORY);
if ($eventora_cats && !is_wp_error($eventora_cats)) {
    $eventora_hue = eventora_hue($eventora_cats[0]->term_id);
}
$eventora_tz    = $eventora_ev ? $eventora_ev->timezone() : wp_timezone();
$eventora_start = (int) $eventora_b['start'];
?>
<article class="eventora-bk is-<?php echo esc_attr($eventora_st); ?>" style="--eventora-hue: <?php echo esc_attr((string) $eventora_hue); ?>">
    <div class="eventora-bk__date" aria-hidden="true">
        <?php if ($eventora_start) : ?>
            <span><?php echo esc_html(wp_date('M', $eventora_start, $eventora_tz)); ?></span>
            <strong><?php echo esc_html(wp_date('j', $eventora_start, $eventora_tz)); ?></strong>
            <span><?php echo esc_html(wp_date('D', $eventora_start, $eventora_tz)); ?></span>
        <?php else : ?>
            <strong>?</strong>
        <?php endif; ?>
    </div>
    <div class="eventora-bk__body">
        <h3 class="eventora-bk__title"><a href="<?php echo esc_url((string) get_permalink($eventora_post)); ?>"><?php echo esc_html(get_the_title($eventora_post)); ?></a></h3>
        <p class="eventora-bk__meta">
            <span><span class="eventora-icon eventora-icon--calendar" aria-hidden="true"></span><?php echo esc_html($eventora_ev ? $eventora_ev->date_text(true) : ''); ?></span>
            <?php if ($eventora_ev && $eventora_ev->place_text()) : ?>
                <span><span class="eventora-icon eventora-icon--pin" aria-hidden="true"></span><?php echo esc_html($eventora_ev->place_text()); ?></span>
            <?php endif; ?>
        </p>
        <p class="eventora-bk__tags">
            <span class="eventora-bk__status is-<?php echo esc_attr($eventora_st); ?>"><?php echo esc_html($eventora_labels[$eventora_st] ?? $eventora_st); ?></span>
            <span class="eventora-bk__chip">
                <?php
                /* translators: %s: number of tickets */
                echo esc_html(sprintf(_n('%s ticket', '%s tickets', $eventora_count, 'eventora'), number_format_i18n($eventora_count)));
                ?>
            </span>
            <span class="eventora-bk__chip"><?php echo $eventora_b['total'] > 0 ? esc_html(Eventora_Attendees::money($eventora_b['total'], $eventora_b['currency'])) : esc_html__('Free', 'eventora'); ?></span>
            <?php if ($eventora_ev && 'cancelled' === $eventora_ev->status()) : ?>
                <span class="eventora-bk__status is-cancelled"><?php esc_html_e('Event cancelled', 'eventora'); ?></span>
            <?php endif; ?>
        </p>
        <?php if ('confirmed' === $eventora_st || 'pending' === $eventora_st) : ?>
            <?php echo Eventora_Google::add_links_html($eventora_ev); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
        <?php endif; ?>
        <a class="eventora-button eventora-button--primary eventora-bk__open" href="<?php echo esc_url($eventora_b['url']); ?>"><?php echo 'cancelled' === $eventora_st ? esc_html__('View booking', 'eventora') : esc_html__('Show tickets', 'eventora'); ?></a>
    </div>
    <?php if (!empty($args['qr']) && $eventora_first && 'confirmed' === $eventora_first->status) : ?>
        <a class="eventora-bk__qr" href="<?php echo esc_url($eventora_b['url']); ?>" aria-label="<?php esc_attr_e('Show tickets', 'eventora'); ?>">
            <?php
            $eventora_svg = Eventora_QR::svg(Eventora_Attendees::checkin_url($eventora_first->code), 108, __('Ticket QR code', 'eventora'));
            echo $eventora_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built from our own matrix, no user input.
            ?>
            <code><?php echo esc_html(Eventora_Attendees::pretty_code($eventora_first->code)); ?></code>
        </a>
    <?php endif; ?>
</article>
