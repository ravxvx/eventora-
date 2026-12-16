<?php
/**
 * Attendees of one event in the front-end dashboard.
 *
 * Override: yourtheme/eventora/dashboard-attendees.php
 *
 * @package Eventora
 * @var array $args event_id, rows.
 */

if (!defined('ABSPATH')) {
    exit;
}

$eventora_id       = (int) $args['event_id'];
$eventora_counts   = Eventora_Attendees::counts($eventora_id);
$eventora_statuses = Eventora_Attendees::statuses();
$eventora_csv      = wp_nonce_url(
    add_query_arg(
        [
            'action'   => 'eventora_export',
            'event_id' => $eventora_id,
        ],
        admin_url('admin-post.php')
    ),
    'eventora_export'
);
?>
<div class="eventora-dash-attendees">
    <h2 class="eventora-section-title"><?php echo esc_html(get_the_title($eventora_id)); ?></h2>
    <p>
        <?php
        /* translators: 1: confirmed, 2: awaiting payment, 3: checked in */
        printf(esc_html__('%1$d confirmed · %2$d awaiting payment · %3$d checked in', 'eventora'), (int) $eventora_counts['confirmed'], (int) $eventora_counts['pending'], (int) $eventora_counts['checked_in']);
        ?>
    </p>
    <p class="eventora-dash-attendees__actions">
        <a class="eventora-button eventora-button--primary" href="<?php echo esc_url(Eventora_Checkin::url($eventora_id)); ?>"><?php esc_html_e('Open check-in app', 'eventora'); ?></a>
        <a class="eventora-button" href="<?php echo esc_url($eventora_csv); ?>"><?php esc_html_e('Download CSV', 'eventora'); ?></a>
    </p>
    <?php if (!$args['rows']) : ?>
        <p class="eventora-muted"><?php esc_html_e('No bookings yet.', 'eventora'); ?></p>
    <?php else : ?>
        <table class="eventora-table">
            <thead>
                <tr>
                    <th scope="col"><?php esc_html_e('Name', 'eventora'); ?></th>
                    <th scope="col"><?php esc_html_e('Ticket', 'eventora'); ?></th>
                    <th scope="col"><?php esc_html_e('Status', 'eventora'); ?></th>
                    <th scope="col"><?php esc_html_e('Check-in', 'eventora'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($args['rows'] as $eventora_r) : ?>
                    <tr>
                        <td data-label="<?php esc_attr_e('Name', 'eventora'); ?>"><?php echo esc_html($eventora_r->name); ?><br><span class="eventora-muted"><?php echo esc_html($eventora_r->email); ?></span></td>
                        <td data-label="<?php esc_attr_e('Ticket', 'eventora'); ?>"><?php echo esc_html($eventora_r->ticket_name); ?><br><code><?php echo esc_html(Eventora_Attendees::pretty_code($eventora_r->code)); ?></code></td>
                        <td data-label="<?php esc_attr_e('Status', 'eventora'); ?>"><?php echo esc_html($eventora_statuses[$eventora_r->status] ?? $eventora_r->status); ?></td>
                        <td data-label="<?php esc_attr_e('Check-in', 'eventora'); ?>">
                            <?php
                            $eventora_presence = Eventora_Attendees::presence($eventora_r);
                            if ('in' === $eventora_presence) {
                                echo esc_html(Eventora_Attendees::local_time($eventora_r->checked_in));
                            } elseif ('out' === $eventora_presence) {
                                echo esc_html(Eventora_Attendees::local_time($eventora_r->checked_in) . ' – ' . Eventora_Attendees::local_time($eventora_r->checked_out));
                            } else {
                                echo '—';
                            }
                            ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
