<?php
/**
 * One event in a listing.
 *
 * Override: yourtheme/eventora/event-card.php
 *
 * @package Eventora
 * @var array $args event (Eventora_Event), layout (grid|list).
 */

if (!defined('ABSPATH')) {
    exit;
}

/** @var Eventora_Event $eventora_e */
$eventora_e      = $args['event'];
$eventora_start  = $eventora_e->start();
$eventora_status = $eventora_e->status_label();
$eventora_terms  = get_the_terms($eventora_e->id, Eventora_Post_Types::TYPE);
$eventora_link   = get_permalink($eventora_e->post);
$eventora_class  = 'eventora-card';
$eventora_cats   = get_the_terms($eventora_e->id, Eventora_Post_Types::CATEGORY);
$eventora_hue    = eventora_hue($eventora_cats && !is_wp_error($eventora_cats) ? (int) $eventora_cats[0]->term_id : (int) $eventora_e->id);
if ($eventora_e->has_ended()) {
    $eventora_class .= ' is-past';
}
if ('cancelled' === $eventora_e->status()) {
    $eventora_class .= ' is-cancelled';
}
?>
<article class="<?php echo esc_attr($eventora_class); ?>" style="--eventora-hue: <?php echo (int) $eventora_hue; ?>">
    <a class="eventora-card__media" href="<?php echo esc_url($eventora_link); ?>" tabindex="-1" aria-hidden="true">
        <?php if (has_post_thumbnail($eventora_e->post)) : ?>
            <?php echo get_the_post_thumbnail($eventora_e->post, 'medium_large', ['loading' => 'lazy', 'alt' => '']); ?>
        <?php else : ?>
            <span class="eventora-card__placeholder">
                <?php if ($eventora_cats && !is_wp_error($eventora_cats)) : ?>
                    <span class="eventora-card__placeholder-label"><?php echo esc_html($eventora_cats[0]->name); ?></span>
                <?php endif; ?>
            </span>
        <?php endif; ?>
        <?php if ($eventora_start) : ?>
            <span class="eventora-card__badge">
                <span class="eventora-card__weekday"><?php echo esc_html(wp_date('D', $eventora_start->getTimestamp(), $eventora_e->timezone())); ?></span>
                <span class="eventora-card__day"><?php echo esc_html(wp_date('j', $eventora_start->getTimestamp(), $eventora_e->timezone())); ?></span>
                <span class="eventora-card__month"><?php echo esc_html(wp_date('M', $eventora_start->getTimestamp(), $eventora_e->timezone())); ?></span>
            </span>
        <?php endif; ?>
    </a>
    <div class="eventora-card__body">
        <?php if ($eventora_status || $eventora_e->is_live()) : ?>
            <p class="eventora-card__flags">
                <?php if ($eventora_status) : ?>
                    <span class="eventora-status eventora-status--<?php echo esc_attr($eventora_e->status()); ?>"><?php echo esc_html($eventora_status); ?></span>
                <?php endif; ?>
                <?php if ($eventora_e->is_live() && 'cancelled' !== $eventora_e->status()) : ?>
                    <span class="eventora-status eventora-status--live"><?php esc_html_e('Happening now', 'eventora'); ?></span>
                <?php endif; ?>
            </p>
        <?php endif; ?>
        <h3 class="eventora-card__title"><a href="<?php echo esc_url($eventora_link); ?>"><?php echo esc_html(get_the_title($eventora_e->post)); ?></a></h3>
        <ul class="eventora-card__meta">
            <li class="eventora-meta eventora-meta--date"><span class="eventora-icon eventora-icon--calendar" aria-hidden="true"></span><?php echo esc_html($eventora_e->date_text(true)); ?></li>
            <?php if ($eventora_e->place_text()) : ?>
                <li class="eventora-meta eventora-meta--place"><span class="eventora-icon eventora-icon--pin" aria-hidden="true"></span><?php echo esc_html($eventora_e->place_text()); ?></li>
            <?php endif; ?>
        </ul>
        <?php if ('list' === $args['layout'] && has_excerpt($eventora_e->post)) : ?>
            <p class="eventora-card__excerpt"><?php echo esc_html(wp_trim_words(get_the_excerpt($eventora_e->post), 28)); ?></p>
        <?php endif; ?>
        <p class="eventora-card__tags">
            <span class="eventora-tag eventora-tag--price"><?php echo esc_html($eventora_e->price_text()); ?></span>
            <?php if ($eventora_terms && !is_wp_error($eventora_terms)) : ?>
                <?php foreach (array_slice($eventora_terms, 0, 2) as $eventora_term) : ?>
                    <span class="eventora-tag"><?php echo esc_html($eventora_term->name); ?></span>
                <?php endforeach; ?>
            <?php endif; ?>
        </p>
    </div>
</article>
