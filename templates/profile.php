<?php
/**
 * Organizer or venue profile with their events.
 *
 * Override: yourtheme/eventora/profile.php
 *
 * @package Eventora
 * @var array $args post, kind (organizer|venue), upcoming, past, with_intro.
 */

if (!defined('ABSPATH')) {
    exit;
}

$eventora_p     = $args['post'];
$eventora_links = [];
foreach (
    [
        'website'   => __('Website', 'eventora'),
        'facebook'  => 'Facebook',
        'instagram' => 'Instagram',
        'x'         => 'X',
        'linkedin'  => 'LinkedIn',
        'youtube'   => 'YouTube',
    ] as $eventora_key => $eventora_label
) {
    $eventora_url = (string) get_post_meta($eventora_p->ID, '_eventora_' . $eventora_key, true);
    if ($eventora_url) {
        $eventora_links[$eventora_label] = $eventora_url;
    }
}
$eventora_email = (string) get_post_meta($eventora_p->ID, '_eventora_email', true);
$eventora_phone = (string) get_post_meta($eventora_p->ID, '_eventora_phone', true);
$eventora_addr  = '';
if ('venue' === $args['kind']) {
    $eventora_addr = implode(
        ', ',
        array_filter(
            [
                (string) get_post_meta($eventora_p->ID, '_eventora_address', true),
                trim(get_post_meta($eventora_p->ID, '_eventora_postcode', true) . ' ' . get_post_meta($eventora_p->ID, '_eventora_city', true)),
                (string) get_post_meta($eventora_p->ID, '_eventora_country', true),
            ]
        )
    );
}
?>
<div class="eventora eventora-profile eventora-profile--<?php echo esc_attr($args['kind']); ?>">
    <?php if ($args['with_intro']) : ?>
        <header class="eventora-profile__head">
            <?php if (has_post_thumbnail($eventora_p)) : ?>
                <?php echo get_the_post_thumbnail($eventora_p, 'medium', ['class' => 'eventora-profile__img', 'alt' => '']); ?>
            <?php endif; ?>
            <div>
                <h2 class="eventora-profile__title"><?php echo esc_html(get_the_title($eventora_p)); ?></h2>
                <?php if ($eventora_p->post_content) : ?>
                    <div class="eventora-profile__text"><?php echo wp_kses_post(wpautop($eventora_p->post_content)); ?></div>
                <?php endif; ?>
            </div>
        </header>
    <?php endif; ?>
    <?php if ($eventora_addr || $eventora_email || $eventora_phone || $eventora_links) : ?>
        <ul class="eventora-profile__contact">
            <?php if ($eventora_addr) : ?>
                <li><span class="eventora-icon eventora-icon--pin" aria-hidden="true"></span><?php echo esc_html($eventora_addr); ?>
                    <?php if (eventora_setting('show_map_link')) : ?>
                        · <a href="<?php echo esc_url('https://www.google.com/maps/search/?api=1&query=' . rawurlencode(get_the_title($eventora_p) . ', ' . $eventora_addr)); ?>" target="_blank" rel="noopener"><?php esc_html_e('Map', 'eventora'); ?></a>
                    <?php endif; ?>
                </li>
            <?php endif; ?>
            <?php if ($eventora_email) : ?>
                <li><span class="eventora-icon eventora-icon--mail" aria-hidden="true"></span><a href="<?php echo esc_url('mailto:' . antispambot($eventora_email)); ?>"><?php echo esc_html(antispambot($eventora_email)); ?></a></li>
            <?php endif; ?>
            <?php if ($eventora_phone) : ?>
                <li><span class="eventora-icon eventora-icon--phone" aria-hidden="true"></span><a href="<?php echo esc_url('tel:' . preg_replace('/[^0-9+]/', '', $eventora_phone)); ?>"><?php echo esc_html($eventora_phone); ?></a></li>
            <?php endif; ?>
            <?php foreach ($eventora_links as $eventora_label => $eventora_url) : ?>
                <li><span class="eventora-icon eventora-icon--link" aria-hidden="true"></span><a href="<?php echo esc_url($eventora_url); ?>" target="_blank" rel="noopener"><?php echo esc_html($eventora_label); ?></a></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <h3 class="eventora-section-title"><?php esc_html_e('Upcoming events', 'eventora'); ?></h3>
    <?php if ($args['upcoming']) : ?>
        <div class="eventora-items eventora-items--list">
            <?php
            foreach ($args['upcoming'] as $eventora_e) {
                eventora_template(
                    'event-card',
                    [
                        'event'  => $eventora_e,
                        'layout' => 'list',
                    ]
                );
            }
            ?>
        </div>
    <?php else : ?>
        <p class="eventora-muted"><?php esc_html_e('No upcoming events.', 'eventora'); ?></p>
    <?php endif; ?>

    <?php if ($args['past']) : ?>
        <details class="eventora-past">
            <summary><?php esc_html_e('Past events', 'eventora'); ?></summary>
            <div class="eventora-items eventora-items--list">
                <?php
                foreach ($args['past'] as $eventora_e) {
                    eventora_template(
                        'event-card',
                        [
                            'event'  => $eventora_e,
                            'layout' => 'list',
                        ]
                    );
                }
                ?>
            </div>
        </details>
    <?php endif; ?>
</div>
