<?php
/**
 * Organizer or venue directory.
 *
 * Override: yourtheme/eventora/directory.php
 *
 * @package Eventora
 * @var array $args posts (WP_Post[]), type, show_events.
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="eventora eventora-directory">
    <?php if (!$args['posts']) : ?>
        <p class="eventora-muted"><?php echo Eventora_Post_Types::VENUE === $args['type'] ? esc_html__('No venues yet.', 'eventora') : esc_html__('No organizers yet.', 'eventora'); ?></p>
    <?php else : ?>
        <?php
        $eventora_groups = [];
        foreach ($args['posts'] as $eventora_p) {
            $eventora_letter = function_exists('mb_substr') ? mb_strtoupper(mb_substr($eventora_p->post_title, 0, 1)) : strtoupper(substr($eventora_p->post_title, 0, 1));
            $eventora_groups[$eventora_letter][] = $eventora_p;
        }
        ?>
        <nav class="eventora-directory__letters" aria-label="<?php esc_attr_e('Jump to letter', 'eventora'); ?>">
            <?php foreach (array_keys($eventora_groups) as $eventora_letter) : ?>
                <a href="#eventora-letter-<?php echo esc_attr(rawurlencode($eventora_letter)); ?>"><?php echo esc_html($eventora_letter); ?></a>
            <?php endforeach; ?>
        </nav>
        <?php foreach ($eventora_groups as $eventora_letter => $eventora_items) : ?>
            <section class="eventora-directory__group" id="eventora-letter-<?php echo esc_attr(rawurlencode($eventora_letter)); ?>">
                <h3><?php echo esc_html($eventora_letter); ?></h3>
                <ul class="eventora-directory__list">
                    <?php foreach ($eventora_items as $eventora_p) : ?>
                        <li class="eventora-directory__item">
                            <?php if (has_post_thumbnail($eventora_p)) : ?>
                                <?php echo get_the_post_thumbnail($eventora_p, 'thumbnail', ['alt' => '', 'loading' => 'lazy', 'class' => 'eventora-directory__img']); ?>
                            <?php endif; ?>
                            <span>
                                <a href="<?php echo esc_url(get_permalink($eventora_p)); ?>"><?php echo esc_html($eventora_p->post_title); ?></a>
                                <?php if ($args['show_events']) : ?>
                                    <?php
                                    $eventora_count = Eventora_Query::run(
                                        Eventora_Query::clean_filters(
                                            [
                                                (Eventora_Post_Types::VENUE === $args['type'] ? 'venue' : 'organizer') => $eventora_p->ID,
                                                'show'     => 'upcoming',
                                                'per_page' => 1,
                                            ]
                                        )
                                    )->found_posts;
                                    ?>
                                    <span class="eventora-muted">
                                        <?php
                                        /* translators: %s: number */
                                        echo esc_html(sprintf(_n('%s upcoming event', '%s upcoming events', (int) $eventora_count, 'eventora'), number_format_i18n((int) $eventora_count)));
                                        ?>
                                    </span>
                                <?php endif; ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
