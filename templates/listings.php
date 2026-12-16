<?php
/**
 * Event listings wrapper.
 *
 * Override: yourtheme/eventora/listings.php
 *
 * @package Eventora
 * @var array $args filters (HTML), results (HTML), layout, config, toggle.
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="eventora eventora-listings" data-config="<?php echo esc_attr(wp_json_encode($args['config'])); ?>" data-layout="<?php echo esc_attr($args['layout']); ?>">
    <?php echo $args['filters']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template HTML escaped inside. ?>
    <?php if (!empty($args['toggle'])) : ?>
        <div class="eventora-view-toggle" role="group" aria-label="<?php esc_attr_e('View', 'eventora'); ?>">
            <a href="<?php echo esc_url(add_query_arg('ev_layout', 'grid')); ?>" class="eventora-view<?php echo 'grid' === $args['layout'] ? ' is-active' : ''; ?>" data-layout="grid" aria-pressed="<?php echo 'grid' === $args['layout'] ? 'true' : 'false'; ?>">
                <span class="eventora-icon eventora-icon--grid" aria-hidden="true"></span><?php esc_html_e('Grid', 'eventora'); ?>
            </a>
            <a href="<?php echo esc_url(add_query_arg('ev_layout', 'list')); ?>" class="eventora-view<?php echo 'list' === $args['layout'] ? ' is-active' : ''; ?>" data-layout="list" aria-pressed="<?php echo 'list' === $args['layout'] ? 'true' : 'false'; ?>">
                <span class="eventora-icon eventora-icon--list" aria-hidden="true"></span><?php esc_html_e('List', 'eventora'); ?>
            </a>
        </div>
    <?php endif; ?>
    <div class="eventora-results" aria-live="polite" aria-busy="false">
        <?php echo $args['results']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template HTML escaped inside. ?>
    </div>
</div>
