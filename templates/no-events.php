<?php
/**
 * Shown when a listing has no events.
 *
 * Override: yourtheme/eventora/no-events.php
 *
 * @package Eventora
 * @var array $args filters.
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="eventora-empty">
    <p><strong><?php esc_html_e('No events found.', 'eventora'); ?></strong></p>
    <p><?php esc_html_e('Try another date or fewer filters.', 'eventora'); ?></p>
</div>
