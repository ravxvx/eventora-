<?php
/**
 * Compact list of upcoming events.
 *
 * Override: yourtheme/eventora/upcoming.php
 *
 * @package Eventora
 * @var array $args events (Eventora_Event[]), show_image, title.
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="eventora eventora-upcoming">
    <?php if ('' !== (string) $args['title']) : ?>
        <h2 class="eventora-upcoming__title"><?php echo esc_html($args['title']); ?></h2>
    <?php endif; ?>
    <?php if (!$args['events']) : ?>
        <p class="eventora-muted"><?php esc_html_e('No upcoming events.', 'eventora'); ?></p>
    <?php else : ?>
        <ul class="eventora-mini-list">
            <?php foreach ($args['events'] as $eventora_e) : ?>
                <?php $eventora_start = $eventora_e->start(); ?>
                <li class="eventora-mini">
                    <?php if ($args['show_image'] && has_post_thumbnail($eventora_e->post)) : ?>
                        <a class="eventora-mini__img" href="<?php echo esc_url(get_permalink($eventora_e->post)); ?>" tabindex="-1" aria-hidden="true"><?php echo get_the_post_thumbnail($eventora_e->post, 'thumbnail', ['alt' => '', 'loading' => 'lazy']); ?></a>
                    <?php elseif ($eventora_start) : ?>
                        <span class="eventora-mini__date" aria-hidden="true">
                            <span><?php echo esc_html(wp_date('j', $eventora_start->getTimestamp(), $eventora_e->timezone())); ?></span>
                            <span><?php echo esc_html(wp_date('M', $eventora_start->getTimestamp(), $eventora_e->timezone())); ?></span>
                        </span>
                    <?php endif; ?>
                    <span class="eventora-mini__text">
                        <a href="<?php echo esc_url(get_permalink($eventora_e->post)); ?>"><?php echo esc_html(get_the_title($eventora_e->post)); ?></a>
                        <span class="eventora-muted"><?php echo esc_html($eventora_e->date_text(true)); ?></span>
                        <?php if ($eventora_e->status_label()) : ?>
                            <span class="eventora-status eventora-status--<?php echo esc_attr($eventora_e->status()); ?>"><?php echo esc_html($eventora_e->status_label()); ?></span>
                        <?php endif; ?>
                    </span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>
