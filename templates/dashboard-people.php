<?php
/**
 * Dashboard: the user's organizers or venues.
 *
 * Override: yourtheme/eventora/dashboard-people.php
 *
 * @package Eventora
 * @var array $args query (WP_Query), tab (organizers|venues), paged.
 */

if (!defined('ABSPATH')) {
    exit;
}

$eventora_q      = $args['query'];
$eventora_is_org = 'organizers' === $args['tab'];
$eventora_new    = add_query_arg('eventora_new', 1, remove_query_arg(['eventora_msg', 'eventora_p']));
?>
<div class="eventora-dash-head">
    <h2><?php echo $eventora_is_org ? esc_html__('My organizers', 'eventora') : esc_html__('My venues', 'eventora'); ?></h2>
    <?php if (true === Eventora_Forms::can_submit()) : ?>
        <a class="eventora-button eventora-button--primary" href="<?php echo esc_url($eventora_new); ?>"><?php echo $eventora_is_org ? esc_html__('Add organizer', 'eventora') : esc_html__('Add venue', 'eventora'); ?></a>
    <?php endif; ?>
</div>
<?php if (!$eventora_q->have_posts()) : ?>
    <p class="eventora-muted"><?php echo $eventora_is_org ? esc_html__('You have not added any organizers yet.', 'eventora') : esc_html__('You have not added any venues yet.', 'eventora'); ?></p>
<?php else : ?>
    <table class="eventora-table">
        <thead>
            <tr>
                <th scope="col"><?php esc_html_e('Name', 'eventora'); ?></th>
                <th scope="col"><?php esc_html_e('Status', 'eventora'); ?></th>
                <th scope="col"><span class="screen-reader-text"><?php esc_html_e('Actions', 'eventora'); ?></span></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($eventora_q->posts as $eventora_p) : ?>
                <tr>
                    <td data-label="<?php esc_attr_e('Name', 'eventora'); ?>">
                        <?php if ('publish' === $eventora_p->post_status) : ?>
                            <a class="eventora-strong" href="<?php echo esc_url(get_permalink($eventora_p)); ?>"><?php echo esc_html(get_the_title($eventora_p)); ?></a>
                        <?php else : ?>
                            <span class="eventora-strong"><?php echo esc_html(get_the_title($eventora_p)); ?></span>
                        <?php endif; ?>
                    </td>
                    <td data-label="<?php esc_attr_e('Status', 'eventora'); ?>"><?php echo esc_html(Eventora_Dashboard::status_label($eventora_p)); ?></td>
                    <td class="eventora-table__actions">
                        <?php if (Eventora_Forms::can_edit($eventora_p)) : ?>
                            <a href="<?php echo esc_url(add_query_arg('eventora_edit', $eventora_p->ID, remove_query_arg(['eventora_msg']))); ?>"><?php esc_html_e('Edit', 'eventora'); ?></a>
                        <?php endif; ?>
                        <a href="<?php echo esc_url(Eventora_Dashboard::action_url('delete', $eventora_p->ID)); ?>" class="eventora-confirm eventora-danger"><?php esc_html_e('Delete', 'eventora'); ?></a>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
