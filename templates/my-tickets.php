<?php
/**
 * Bookings of the logged-in user.
 *
 * Override: yourtheme/eventora/my-tickets.php
 *
 * @package Eventora
 * @var array $args upcoming, past (booking arrays from Eventora_Registration::my_bookings()); bookings (raw groups, kept for older overrides).
 */

if (!defined('ABSPATH')) {
    exit;
}

$eventora_up   = isset($args['upcoming']) ? $args['upcoming'] : [];
$eventora_past = isset($args['past']) ? $args['past'] : [];
$eventora_list = (int) eventora_setting('page_listings', 0);
?>
<div class="eventora eventora-my-tickets">
    <?php if (!$eventora_up && !$eventora_past) : ?>
        <div class="eventora-ov__empty">
            <span class="eventora-icon eventora-icon--ticket" aria-hidden="true"></span>
            <p><?php esc_html_e('You have no tickets yet.', 'eventora'); ?></p>
            <?php if ($eventora_list) : ?>
                <a class="eventora-button eventora-button--primary" href="<?php echo esc_url((string) get_permalink($eventora_list)); ?>"><?php esc_html_e('Browse events', 'eventora'); ?></a>
            <?php endif; ?>
        </div>
    <?php else : ?>
        <section class="eventora-ov__section">
            <div class="eventora-ov__head">
                <h3>
                    <?php esc_html_e('Upcoming', 'eventora'); ?>
                    <span class="eventora-ud__count"><?php echo esc_html(number_format_i18n(count($eventora_up))); ?></span>
                </h3>
            </div>
            <?php if (!$eventora_up) : ?>
                <div class="eventora-ov__empty is-small"><p><?php esc_html_e('No upcoming tickets.', 'eventora'); ?></p></div>
            <?php endif; ?>
            <?php foreach ($eventora_up as $eventora_b) : ?>
                <?php echo Eventora_Dashboard::booking_card_html($eventora_b, true); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template HTML escaped inside. ?>
            <?php endforeach; ?>
        </section>
        <?php if ($eventora_past) : ?>
            <section class="eventora-ov__section is-past">
                <div class="eventora-ov__head">
                    <h3>
                        <?php esc_html_e('Past and cancelled', 'eventora'); ?>
                        <span class="eventora-ud__count"><?php echo esc_html(number_format_i18n(count($eventora_past))); ?></span>
                    </h3>
                </div>
                <?php foreach ($eventora_past as $eventora_b) : ?>
                    <?php echo Eventora_Dashboard::booking_card_html($eventora_b, false); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template HTML escaped inside. ?>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    <?php endif; ?>
</div>
