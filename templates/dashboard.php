<?php
/**
 * Dashboard frame: header, side navigation and the current view.
 *
 * Override: yourtheme/eventora/dashboard.php
 *
 * @package Eventora
 * @var array $args tab, tabs (key => [label, icon, count]), notice, inner (HTML), organizer (bool).
 */

if (!defined('ABSPATH')) {
    exit;
}

$eventora_user    = wp_get_current_user();
$eventora_name    = $eventora_user->display_name ? $eventora_user->display_name : $eventora_user->user_login;
$eventora_initial = function_exists('mb_substr') ? mb_strtoupper(mb_substr($eventora_name, 0, 1)) : strtoupper(substr($eventora_name, 0, 1));
$eventora_base    = remove_query_arg(['eventora_tab', 'eventora_new', 'eventora_edit', 'eventora_done', 'eventora_what', 'eventora_msg', 'eventora_p', 'eventora_attendees']);
$eventora_list    = (int) eventora_setting('page_listings', 0);
$eventora_tabs    = isset($args['tabs']) ? $args['tabs'] : [];
?>
<div class="eventora eventora-dashboard alignwide">
    <header class="eventora-ud-hero">
        <?php $eventora_photo = (int) get_user_meta($eventora_user->ID, 'eventora_avatar', true); ?>
        <?php if ($eventora_photo && wp_get_attachment_image_url($eventora_photo, 'thumbnail')) : ?>
            <img class="eventora-ud-hero__avatar" src="<?php echo esc_url((string) wp_get_attachment_image_url($eventora_photo, 'thumbnail')); ?>" alt="" width="58" height="58">
        <?php else : ?>
            <span class="eventora-ud-hero__avatar" style="--eventora-hue: <?php echo esc_attr((string) eventora_hue(crc32((string) $eventora_user->user_email))); ?>" aria-hidden="true"><?php echo esc_html($eventora_initial); ?></span>
        <?php endif; ?>
        <div class="eventora-ud-hero__text">
            <p class="eventora-ud-hero__eyebrow"><?php echo !empty($args['organizer']) ? esc_html__('Your events and tickets', 'eventora') : esc_html__('Your tickets', 'eventora'); ?></p>
            <h2 class="eventora-ud-hero__title">
                <?php
                /* translators: %s: user display name */
                echo esc_html(sprintf(__('Hi, %s', 'eventora'), $eventora_name));
                ?>
            </h2>
        </div>
        <div class="eventora-ud-hero__actions">
            <?php if (!empty($args['organizer']) && true === Eventora_Forms::can_submit()) : ?>
                <a class="eventora-ud-btn is-light" href="<?php echo esc_url(add_query_arg(['eventora_tab' => 'events', 'eventora_new' => 1], $eventora_base)); ?>"><span aria-hidden="true">+</span> <?php esc_html_e('Add event', 'eventora'); ?></a>
            <?php endif; ?>
            <?php if ($eventora_list) : ?>
                <a class="eventora-ud-btn" href="<?php echo esc_url((string) get_permalink($eventora_list)); ?>"><?php esc_html_e('Browse events', 'eventora'); ?></a>
            <?php endif; ?>
            <a class="eventora-ud-btn" href="<?php echo esc_url(wp_logout_url((string) get_permalink())); ?>"><?php esc_html_e('Log out', 'eventora'); ?></a>
        </div>
    </header>

    <div class="eventora-ud">
        <nav class="eventora-ud__nav eventora-tabs" aria-label="<?php esc_attr_e('Dashboard', 'eventora'); ?>">
            <?php foreach ($eventora_tabs as $eventora_key => $eventora_t) : ?>
                <?php $eventora_on = $args['tab'] === $eventora_key; ?>
                <a href="<?php echo esc_url(add_query_arg('eventora_tab', $eventora_key, $eventora_base)); ?>" class="eventora-tab<?php echo $eventora_on ? ' is-active' : ''; ?>"<?php echo $eventora_on ? ' aria-current="page"' : ''; ?>>
                    <span class="eventora-icon eventora-icon--<?php echo esc_attr($eventora_t[1]); ?>" aria-hidden="true"></span>
                    <span class="eventora-ud__label"><?php echo esc_html($eventora_t[0]); ?></span>
                    <?php if (!empty($eventora_t[2])) : ?>
                        <span class="eventora-ud__count"><?php echo esc_html(number_format_i18n((int) $eventora_t[2])); ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="eventora-ud__main">
            <?php if ($args['notice']) : ?>
                <p class="eventora-message eventora-message--info" role="status"><?php echo esc_html($args['notice']); ?></p>
            <?php endif; ?>
            <?php echo $args['inner']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template HTML escaped inside. ?>
        </div>
    </div>
</div>
