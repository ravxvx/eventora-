<?php
/**
 * Preview of a submitted event before it is sent.
 *
 * Override: yourtheme/eventora/submit-preview.php
 *
 * @package Eventora
 * @var array $args event (Eventora_Event), nonce.
 */

if (!defined('ABSPATH')) {
    exit;
}

/** @var Eventora_Event $eventora_e */
$eventora_e = $args['event'];
if (!$eventora_e) {
    return;
}
?>
<div class="eventora eventora-preview">
    <form method="post" class="eventora-preview__bar">
        <p><strong><?php esc_html_e('Preview', 'eventora'); ?></strong> · <?php esc_html_e('This is how your event will look. Check it, then submit it.', 'eventora'); ?></p>
        <input type="hidden" name="eventora_form" value="event">
        <input type="hidden" name="eventora_post_id" value="<?php echo esc_attr($eventora_e->id); ?>">
        <input type="hidden" name="eventora_nonce" value="<?php echo esc_attr($args['nonce']); ?>">
        <button type="submit" name="eventora_step" value="edit" class="eventora-button"><?php esc_html_e('Edit event', 'eventora'); ?></button>
        <button type="submit" name="eventora_step" value="submit" class="eventora-button eventora-button--primary"><?php esc_html_e('Submit event', 'eventora'); ?></button>
    </form>

    <article class="eventora-preview__event">
        <?php if (has_post_thumbnail($eventora_e->post)) : ?>
            <div class="eventora-preview__image"><?php echo get_the_post_thumbnail($eventora_e->post, 'large', ['alt' => '']); ?></div>
        <?php endif; ?>
        <h2 class="eventora-preview__title"><?php echo esc_html(get_the_title($eventora_e->post)); ?></h2>
        <?php
        eventora_template(
            'event-details',
            [
                'event'  => $eventora_e,
                'custom' => Eventora_Frontend::custom_values($eventora_e->id),
            ]
        );
        ?>
        <div class="eventora-content"><?php echo wp_kses_post(wpautop($eventora_e->post->post_content)); ?></div>
        <?php
        $eventora_orgs = $eventora_e->organizers();
        if ($eventora_orgs) :
            ?>
            <p><strong><?php echo esc_html(_n('Organizer', 'Organizers', count($eventora_orgs), 'eventora')); ?>:</strong>
                <?php echo esc_html(implode(', ', wp_list_pluck($eventora_orgs, 'post_title'))); ?></p>
        <?php endif; ?>
    </article>
</div>
