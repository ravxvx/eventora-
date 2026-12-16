<?php
/**
 * Dashboard frame with tabs.
 *
 * Override: yourtheme/eventora/dashboard.php
 *
 * @package Eventora
 * @var array $args tab, notice, inner (HTML).
 */

if (!defined('ABSPATH')) {
    exit;
}

$eventora_tabs = [
    'events'     => __('My events', 'eventora'),
    'organizers' => __('My organizers', 'eventora'),
    'venues'     => __('My venues', 'eventora'),
    'tickets'    => __('My tickets', 'eventora'),
];
$eventora_base = remove_query_arg(['eventora_tab', 'eventora_new', 'eventora_edit', 'eventora_done', 'eventora_what', 'eventora_msg', 'eventora_p', 'eventora_attendees']);
?>
<div class="eventora eventora-dashboard">
    <nav class="eventora-tabs" aria-label="<?php esc_attr_e('Dashboard', 'eventora'); ?>">
        <?php foreach ($eventora_tabs as $eventora_key => $eventora_label) : ?>
            <a href="<?php echo esc_url(add_query_arg('eventora_tab', $eventora_key, $eventora_base)); ?>" class="eventora-tab<?php echo $args['tab'] === $eventora_key ? ' is-active' : ''; ?>"<?php echo $args['tab'] === $eventora_key ? ' aria-current="page"' : ''; ?>><?php echo esc_html($eventora_label); ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if ($args['notice']) : ?>
        <p class="eventora-message eventora-message--info" role="status"><?php echo esc_html($args['notice']); ?></p>
    <?php endif; ?>
    <?php echo $args['inner']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template HTML escaped inside. ?>
</div>
