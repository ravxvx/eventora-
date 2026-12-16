<?php
/**
 * Message after a form was saved.
 *
 * Override: yourtheme/eventora/submit-done.php
 *
 * @package Eventora
 * @var array $args post (WP_Post), what (submitted|updated).
 */

if (!defined('ABSPATH')) {
    exit;
}

$eventora_p    = $args['post'];
$eventora_dash = eventora_page_url('dashboard');
?>
<div class="eventora eventora-done">
    <div class="eventora-message eventora-message--success" role="status">
        <?php if ('publish' === $eventora_p->post_status) : ?>
            <p><strong><?php echo 'updated' === $args['what'] ? esc_html__('Your changes are live.', 'eventora') : esc_html__('Thank you! It is now published.', 'eventora'); ?></strong></p>
        <?php else : ?>
            <p><strong><?php echo 'updated' === $args['what'] ? esc_html__('Your changes were saved and are waiting for approval.', 'eventora') : esc_html__('Thank you! We will review it and publish it soon.', 'eventora'); ?></strong></p>
        <?php endif; ?>
    </div>
    <p>
        <?php if ('publish' === $eventora_p->post_status) : ?>
            <a class="eventora-button eventora-button--primary" href="<?php echo esc_url(get_permalink($eventora_p)); ?>"><?php esc_html_e('View it', 'eventora'); ?></a>
        <?php endif; ?>
        <?php if ($eventora_dash) : ?>
            <a class="eventora-button" href="<?php echo esc_url($eventora_dash); ?>"><?php esc_html_e('Go to your dashboard', 'eventora'); ?></a>
        <?php endif; ?>
        <?php if (Eventora_Post_Types::EVENT === $eventora_p->post_type) : ?>
            <a class="eventora-button" href="<?php echo esc_url(remove_query_arg(['eventora_done', 'eventora_what'])); ?>"><?php esc_html_e('Submit another event', 'eventora'); ?></a>
        <?php endif; ?>
    </p>
</div>
