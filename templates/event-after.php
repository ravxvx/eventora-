<?php
/**
 * Shown below the content of a single event: video, map, organizers,
 * share links and related events.
 *
 * Override: yourtheme/eventora/event-after.php
 *
 * @package Eventora
 * @var array $args event (Eventora_Event).
 */

if (!defined('ABSPATH')) {
    exit;
}

/** @var Eventora_Event $eventora_e */
$eventora_e          = $args['event'];
$eventora_video      = $eventora_e->meta('video_url');
$eventora_organizers = $eventora_e->organizers();
$eventora_address    = $eventora_e->address_text();
?>
<div class="eventora eventora-after">
    <?php if ($eventora_video) : ?>
        <?php $eventora_embed = wp_oembed_get($eventora_video); ?>
        <?php if ($eventora_embed) : ?>
            <div class="eventora-video"><?php echo $eventora_embed; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- oEmbed HTML from a trusted provider. ?></div>
        <?php else : ?>
            <p><a href="<?php echo esc_url($eventora_video); ?>" target="_blank" rel="noopener"><?php esc_html_e('Watch the video', 'eventora'); ?></a></p>
        <?php endif; ?>
    <?php endif; ?>

    <?php if (eventora_setting('embed_map') && $eventora_address && 'online' !== $eventora_e->attendance()) : ?>
        <div class="eventora-map">
            <iframe title="<?php esc_attr_e('Map', 'eventora'); ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade" src="<?php echo esc_url('https://maps.google.com/maps?q=' . rawurlencode($eventora_address) . '&z=15&output=embed'); ?>"></iframe>
        </div>
    <?php endif; ?>

    <?php if ($eventora_organizers) : ?>
        <section class="eventora-organizers">
            <h2 class="eventora-section-title"><?php echo esc_html(_n('Organizer', 'Organizers', count($eventora_organizers), 'eventora')); ?></h2>
            <div class="eventora-organizer-cards">
                <?php foreach ($eventora_organizers as $eventora_org) : ?>
                    <div class="eventora-organizer-card">
                        <?php if (has_post_thumbnail($eventora_org)) : ?>
                            <?php echo get_the_post_thumbnail($eventora_org, 'thumbnail', ['alt' => '', 'loading' => 'lazy']); ?>
                        <?php endif; ?>
                        <div>
                            <a class="eventora-strong" href="<?php echo esc_url(get_permalink($eventora_org)); ?>"><?php echo esc_html(get_the_title($eventora_org)); ?></a>
                            <?php if ($eventora_org->post_content) : ?>
                                <p><?php echo esc_html(wp_trim_words(wp_strip_all_tags($eventora_org->post_content), 25)); ?></p>
                            <?php endif; ?>
                            <?php $eventora_site = (string) get_post_meta($eventora_org->ID, '_eventora_website', true); ?>
                            <?php if ($eventora_site) : ?>
                                <a href="<?php echo esc_url($eventora_site); ?>" target="_blank" rel="noopener"><?php esc_html_e('Website', 'eventora'); ?></a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if (eventora_setting('show_share')) : ?>
        <?php
        $eventora_url   = rawurlencode(get_permalink($eventora_e->post));
        $eventora_title = rawurlencode(wp_strip_all_tags(get_the_title($eventora_e->post)));
        $eventora_share = [
            'Facebook' => 'https://www.facebook.com/sharer/sharer.php?u=' . $eventora_url,
            'X'        => 'https://x.com/intent/post?url=' . $eventora_url . '&text=' . $eventora_title,
            'LinkedIn' => 'https://www.linkedin.com/sharing/share-offsite/?url=' . $eventora_url,
            'WhatsApp' => 'https://wa.me/?text=' . $eventora_title . '%20' . $eventora_url,
            __('Email', 'eventora') => 'mailto:?subject=' . $eventora_title . '&body=' . $eventora_url,
        ];
        ?>
        <p class="eventora-share">
            <span><?php esc_html_e('Share:', 'eventora'); ?></span>
            <?php foreach ($eventora_share as $eventora_label => $eventora_link) : ?>
                <a href="<?php echo esc_url($eventora_link); ?>" target="_blank" rel="noopener nofollow"><?php echo esc_html($eventora_label); ?></a>
            <?php endforeach; ?>
        </p>
    <?php endif; ?>

    <?php if (eventora_setting('show_related')) : ?>
        <?php $eventora_related = array_filter(array_map('eventora_event', $eventora_e->related(3))); ?>
        <?php if ($eventora_related) : ?>
            <section class="eventora-related">
                <h2 class="eventora-section-title"><?php esc_html_e('You might also like', 'eventora'); ?></h2>
                <div class="eventora-items eventora-items--grid">
                    <?php
                    foreach ($eventora_related as $eventora_r) {
                        eventora_template(
                            'event-card',
                            [
                                'event'  => $eventora_r,
                                'layout' => 'grid',
                            ]
                        );
                    }
                    ?>
                </div>
            </section>
        <?php endif; ?>
    <?php endif; ?>
</div>
