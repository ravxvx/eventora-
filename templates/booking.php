<?php
/**
 * A visitor's booking with ticket QR codes, shown on the event page.
 *
 * Override: yourtheme/eventora/booking.php
 *
 * @package Eventora
 * @var array $args event, rows (attendees), new, cancelled, can_cancel.
 */

if (!defined('ABSPATH')) {
    exit;
}

/** @var Eventora_Event $eventora_e */
$eventora_e     = $args['event'];
$eventora_rows  = $args['rows'];
$eventora_first = $eventora_rows[0];
$eventora_state = 'confirmed';
$eventora_due   = 0.0;
foreach ($eventora_rows as $eventora_r) {
    if ('pending' === $eventora_r->status) {
        $eventora_state = 'pending';
        $eventora_due  += (float) $eventora_r->price;
    }
}
$eventora_all_cancelled = !array_filter(
    $eventora_rows,
    static function ($r) {
        return 'cancelled' !== $r->status;
    }
);
if ($eventora_all_cancelled) {
    $eventora_state = 'cancelled';
}
?>
<section class="eventora eventora-booking" id="eventora-booking" aria-labelledby="eventora-booking-title">
    <h2 class="eventora-section-title" id="eventora-booking-title"><?php esc_html_e('Your booking', 'eventora'); ?></h2>

    <?php if ($args['cancelled']) : ?>
        <p class="eventora-message eventora-message--info" role="status"><?php esc_html_e('Your booking was cancelled.', 'eventora'); ?></p>
    <?php elseif ('cancelled' === $eventora_state) : ?>
        <p class="eventora-message eventora-message--info"><?php esc_html_e('This booking was cancelled.', 'eventora'); ?></p>
    <?php elseif ('pending' === $eventora_state) : ?>
        <div class="eventora-message eventora-message--info" role="status">
            <p><strong>
                <?php
                /* translators: %s: amount */
                printf(esc_html__('Your places are reserved. Amount to pay: %s', 'eventora'), esc_html(Eventora_Attendees::money($eventora_due, $eventora_first->currency)));
                ?>
            </strong></p>
            <?php if ('woocommerce' === $eventora_first->payment) : ?>
                <p><?php esc_html_e('We are waiting for your payment. Your tickets appear here as soon as it is confirmed.', 'eventora'); ?></p>
            <?php else : ?>
                <?php echo wp_kses_post(wpautop((string) eventora_setting('reg_offline_text'))); ?>
            <?php endif; ?>
        </div>
    <?php elseif ($args['new']) : ?>
        <p class="eventora-message eventora-message--success" role="status">
            <?php
            /* translators: %s: email address */
            printf(esc_html__('You are registered! We sent your tickets to %s.', 'eventora'), esc_html($eventora_first->email));
            ?>
        </p>
    <?php endif; ?>

    <p class="eventora-muted">
        <?php
        /* translators: 1: name, 2: email */
        printf(esc_html__('Booked by %1$s (%2$s)', 'eventora'), esc_html($eventora_first->name), esc_html($eventora_first->email));
        ?>
    </p>

    <?php
    $eventora_has_confirmed = in_array('confirmed', wp_list_pluck($args['rows'], 'status'), true);
    $eventora_join          = $eventora_has_confirmed ? Eventora_Notifications::join_url($eventora_e->id) : '';
    ?>
    <?php if ($eventora_join && !$eventora_e->has_ended() && 'cancelled' !== $eventora_e->status()) : ?>
        <div class="eventora-join">
            <span class="eventora-icon eventora-icon--link" aria-hidden="true"></span>
            <div>
                <strong><?php esc_html_e('Join online', 'eventora'); ?></strong>
                <span class="eventora-muted"><?php esc_html_e('Your personal access to the online event. Please do not share it.', 'eventora'); ?></span>
            </div>
            <a class="eventora-button eventora-button--primary" href="<?php echo esc_url($eventora_join); ?>" target="_blank" rel="noopener nofollow"><?php esc_html_e('Open the meeting', 'eventora'); ?></a>
        </div>
    <?php endif; ?>

    <?php echo Eventora_Tickets_PDF::booking_buttons_html($args['rows'], $eventora_e); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
    <?php echo Eventora_Feedback::booking_html($args['rows'], $eventora_e); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>

    <div class="eventora-ticket-cards">
        <?php foreach ($eventora_rows as $eventora_i => $eventora_r) : ?>
            <article class="eventora-ticket-card eventora-ticket-card--<?php echo esc_attr($eventora_r->status); ?>">
                <div class="eventora-ticket-card__qr">
                    <?php if ('confirmed' === $eventora_r->status) : ?>
                        <?php
                        $eventora_qr = Eventora_QR::svg(
                            Eventora_Attendees::checkin_url($eventora_r->code),
                            168,
                            /* translators: %s: ticket code */
                            sprintf(__('QR code of ticket %s', 'eventora'), Eventora_Attendees::pretty_code($eventora_r->code))
                        );
                        echo $eventora_qr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built from escaped parts.
                        ?>
                    <?php else : ?>
                        <span class="eventora-ticket-card__placeholder"><?php echo 'pending' === $eventora_r->status ? esc_html__('Awaiting payment', 'eventora') : esc_html__('Cancelled', 'eventora'); ?></span>
                    <?php endif; ?>
                </div>
                <div class="eventora-ticket-card__body">
                    <p class="eventora-strong"><?php echo esc_html(get_the_title($eventora_e->post)); ?></p>
                    <p><?php echo esc_html($eventora_e->date_text()); ?></p>
                    <?php if ($eventora_e->place_text()) : ?>
                        <p class="eventora-muted"><?php echo esc_html($eventora_e->place_text()); ?></p>
                    <?php endif; ?>
                    <p>
                        <?php echo esc_html($eventora_r->ticket_name); ?>
                        <?php if (count($eventora_rows) > 1) : ?>
                            <span class="eventora-muted">
                                <?php
                                /* translators: 1: ticket number, 2: number of tickets */
                                printf(esc_html__('(%1$d of %2$d)', 'eventora'), (int) $eventora_i + 1, count($eventora_rows));
                                ?>
                            </span>
                        <?php endif; ?>
                    </p>
                    <?php if (!empty($eventora_r->seat)) : ?>
                        <p class="eventora-ticket-seat">
                            <?php
                            /* translators: %s: seat, e.g. B7 */
                            echo esc_html(sprintf(__('Seat %s', 'eventora'), $eventora_r->seat));
                            ?>
                        </p>
                    <?php endif; ?>
                    <p><?php echo esc_html($eventora_r->name); ?></p>
                    <p class="eventora-ticket-code"><?php echo esc_html(Eventora_Attendees::pretty_code($eventora_r->code)); ?></p>
                    <?php if ($eventora_r->checked_in) : ?>
                        <p class="eventora-muted">
                            <?php
                            /* translators: %s: time */
                            printf(esc_html__('Checked in at %s', 'eventora'), esc_html(Eventora_Attendees::local_time($eventora_r->checked_in)));
                            ?>
                        </p>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>

    <?php if ('cancelled' !== $eventora_state) : ?>
        <p class="eventora-booking__actions">
            <?php if ('confirmed' === $eventora_state) : ?>
                <button type="button" class="eventora-button eventora-print"><?php esc_html_e('Print tickets', 'eventora'); ?></button>
            <?php endif; ?>
            <a class="eventora-button" href="<?php echo esc_url($eventora_e->google_calendar_url()); ?>" target="_blank" rel="noopener"><?php esc_html_e('Google Calendar', 'eventora'); ?></a>
            <a class="eventora-button" href="<?php echo esc_url($eventora_e->ics_url()); ?>"><?php esc_html_e('Add to calendar (.ics)', 'eventora'); ?></a>
        </p>
        <?php if ($args['can_cancel']) : ?>
            <form method="post" class="eventora-cancel-booking" action="<?php echo esc_url(Eventora_Attendees::booking_url($eventora_first->booking, $eventora_e->id)); ?>">
                <?php wp_nonce_field('eventora_cancel_' . $eventora_first->booking, '_eventora_cancel_nonce'); ?>
                <input type="hidden" name="eventora_cancel_booking" value="<?php echo esc_attr($eventora_first->booking); ?>">
                <button type="submit" class="eventora-button eventora-button--link eventora-confirm"><?php esc_html_e('Cancel my booking', 'eventora'); ?></button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</section>
