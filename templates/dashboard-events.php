<?php
/**
 * Dashboard: the user's events.
 *
 * Override: yourtheme/eventora/dashboard-events.php
 *
 * @package Eventora
 * @var array $args query (WP_Query), tab, paged.
 */

if (!defined('ABSPATH')) {
    exit;
}

$eventora_q   = $args['query'];
$eventora_new = add_query_arg('eventora_new', 1, remove_query_arg(['eventora_msg', 'eventora_p']));
?>
<div class="eventora-dash-head">
    <h2><?php esc_html_e('My events', 'eventora'); ?></h2>
    <?php if (true === Eventora_Forms::can_submit()) : ?>
        <a class="eventora-button eventora-button--primary" href="<?php echo esc_url($eventora_new); ?>"><?php esc_html_e('Add event', 'eventora'); ?></a>
    <?php endif; ?>
</div>
<?php if (!$eventora_q->have_posts()) : ?>
    <p class="eventora-muted"><?php esc_html_e('You have not added any events yet.', 'eventora'); ?></p>
<?php else : ?>
    <table class="eventora-table">
        <thead>
            <tr>
                <th scope="col"><?php esc_html_e('Event', 'eventora'); ?></th>
                <th scope="col"><?php esc_html_e('Date', 'eventora'); ?></th>
                <th scope="col"><?php esc_html_e('Status', 'eventora'); ?></th>
                <th scope="col"><span class="screen-reader-text"><?php esc_html_e('Actions', 'eventora'); ?></span></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($eventora_q->posts as $eventora_p) : ?>
                <?php $eventora_e = eventora_event($eventora_p); ?>
                <tr>
                    <td data-label="<?php esc_attr_e('Event', 'eventora'); ?>">
                        <?php if ('publish' === $eventora_p->post_status) : ?>
                            <a class="eventora-strong" href="<?php echo esc_url(get_permalink($eventora_p)); ?>"><?php echo esc_html(get_the_title($eventora_p)); ?></a>
                        <?php else : ?>
                            <span class="eventora-strong"><?php echo esc_html(get_the_title($eventora_p) ? get_the_title($eventora_p) : __('(no title)', 'eventora')); ?></span>
                        <?php endif; ?>
                        <?php if ($eventora_e && $eventora_e->status_label()) : ?>
                            <span class="eventora-status eventora-status--<?php echo esc_attr($eventora_e->status()); ?>"><?php echo esc_html($eventora_e->status_label()); ?></span>
                        <?php endif; ?>
                        <br><span class="eventora-muted"><?php echo esc_html($eventora_e ? $eventora_e->place_text() : ''); ?></span>
                        <?php $eventora_dates = count(Eventora_Recurring::children($eventora_p->ID)); ?>
                        <?php if ($eventora_dates) : ?>
                            <br><span class="eventora-muted">
                                <?php
                                /* translators: %d: number of dates */
                                printf(esc_html(_n('Repeats: %d more date', 'Repeats: %d more dates', $eventora_dates, 'eventora')), (int) $eventora_dates);
                                ?>
                            </span>
                        <?php endif; ?>
                    </td>
                    <td data-label="<?php esc_attr_e('Date', 'eventora'); ?>"><?php echo esc_html($eventora_e ? $eventora_e->date_text(true) : ''); ?></td>
                    <td data-label="<?php esc_attr_e('Status', 'eventora'); ?>">
                        <?php echo esc_html(Eventora_Dashboard::status_label($eventora_p)); ?>
                        <?php if ($eventora_e && $eventora_e->has_ended()) : ?>
                            <br><span class="eventora-muted"><?php esc_html_e('Ended', 'eventora'); ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="eventora-table__actions">
                        <?php if (Eventora_Forms::can_edit($eventora_p)) : ?>
                            <a href="<?php echo esc_url(add_query_arg('eventora_edit', $eventora_p->ID, remove_query_arg(['eventora_msg']))); ?>"><?php esc_html_e('Edit', 'eventora'); ?></a>
                        <?php endif; ?>
                        <?php if ('1' === (string) get_post_meta($eventora_p->ID, '_eventora_registration', true)) : ?>
                            <?php $eventora_c = Eventora_Attendees::counts($eventora_p->ID); ?>
                            <a href="<?php echo esc_url(add_query_arg('eventora_attendees', $eventora_p->ID, remove_query_arg(['eventora_msg', 'eventora_p']))); ?>">
                                <?php
                                /* translators: %d: number of attendees */
                                printf(esc_html__('Attendees (%d)', 'eventora'), (int) $eventora_c['taken']);
                                ?>
                            </a>
                        <?php endif; ?>
                        <?php if (true === Eventora_Forms::can_submit()) : ?>
                            <a href="<?php echo esc_url(Eventora_Dashboard::action_url('duplicate', $eventora_p->ID)); ?>"><?php esc_html_e('Duplicate', 'eventora'); ?></a>
                        <?php endif; ?>
                        <?php if ($eventora_e && 'publish' === $eventora_p->post_status && !$eventora_e->has_ended()) : ?>
                            <?php if ('cancelled' === $eventora_e->status()) : ?>
                                <a href="<?php echo esc_url(Eventora_Dashboard::action_url('restore', $eventora_p->ID)); ?>"><?php esc_html_e('Un-cancel', 'eventora'); ?></a>
                            <?php else : ?>
                                <a href="<?php echo esc_url(Eventora_Dashboard::action_url('cancel', $eventora_p->ID)); ?>" class="eventora-confirm"><?php esc_html_e('Mark cancelled', 'eventora'); ?></a>
                            <?php endif; ?>
                        <?php endif; ?>
                        <a href="<?php echo esc_url(Eventora_Dashboard::action_url('delete', $eventora_p->ID)); ?>" class="eventora-confirm eventora-danger"><?php esc_html_e('Delete', 'eventora'); ?></a>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php if ($eventora_q->max_num_pages > 1) : ?>
        <nav class="eventora-pagination" aria-label="<?php esc_attr_e('Pages', 'eventora'); ?>">
            <?php
            echo wp_kses_post(
                paginate_links(
                    [
                        'base'    => esc_url_raw(add_query_arg('eventora_p', '%#%')),
                        'format'  => '',
                        'current' => (int) $args['paged'],
                        'total'   => (int) $eventora_q->max_num_pages,
                        'type'    => 'list',
                    ]
                )
            );
            ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>
