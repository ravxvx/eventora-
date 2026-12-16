<?php
/**
 * Bookings of the logged-in user.
 *
 * Override: yourtheme/eventora/my-tickets.php
 *
 * @package Eventora
 * @var array $args bookings: token => {event_id, rows}.
 */

if (!defined('ABSPATH')) {
    exit;
}

$eventora_statuses = Eventora_Attendees::statuses();
?>
<div class="eventora eventora-my-tickets">
    <?php if (!$args['bookings']) : ?>
        <p class="eventora-muted"><?php esc_html_e('You have no tickets yet.', 'eventora'); ?></p>
    <?php else : ?>
        <table class="eventora-table">
            <thead>
                <tr>
                    <th scope="col"><?php esc_html_e('Event', 'eventora'); ?></th>
                    <th scope="col"><?php esc_html_e('Date', 'eventora'); ?></th>
                    <th scope="col"><?php esc_html_e('Tickets', 'eventora'); ?></th>
                    <th scope="col"><?php esc_html_e('Status', 'eventora'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($args['bookings'] as $eventora_token => $eventora_b) : ?>
                    <?php
                    $eventora_post = get_post($eventora_b['event_id']);
                    if (!$eventora_post) {
                        continue;
                    }
                    $eventora_ev     = eventora_event($eventora_post);
                    $eventora_status = $eventora_b['rows'][0]->status;
                    ?>
                    <tr>
                        <td><a href="<?php echo esc_url(Eventora_Attendees::booking_url((string) $eventora_token, $eventora_post->ID) . '#eventora-booking'); ?>"><?php echo esc_html(get_the_title($eventora_post)); ?></a></td>
                        <td><?php echo esc_html($eventora_ev ? $eventora_ev->date_text(true) : ''); ?></td>
                        <td><?php echo esc_html(count($eventora_b['rows'])); ?></td>
                        <td><?php echo esc_html($eventora_statuses[$eventora_status] ?? $eventora_status); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
