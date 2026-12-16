<?php
/**
 * Plugin Name: Eventora
 * Description: Event listings for any WordPress site: events, organizers and venues, front-end event submission with moderation, a user dashboard, searchable listings with filters, a month calendar, add-to-calendar links and schema.org markup.
 * Version: 1.0.0
 * Author: SmartSite.ie
 * Author URI: https://smartsite.ie/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: eventora
 * Domain Path: /languages
 * Requires at least: 6.2
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

define('EVENTORA_VERSION', '1.0.0');
define('EVENTORA_FILE', __FILE__);
define('EVENTORA_DIR', plugin_dir_path(__FILE__));
define('EVENTORA_URL', plugin_dir_url(__FILE__));

spl_autoload_register(static function ($class) {
    if (strpos($class, 'Eventora_') !== 0) {
        return;
    }
    $file = EVENTORA_DIR . 'includes/class-' . strtolower(str_replace('_', '-', $class)) . '.php';
    if (is_readable($file)) {
        require_once $file;
    }
});

require_once EVENTORA_DIR . 'includes/functions.php';

register_activation_hook(__FILE__, ['Eventora_Install', 'activate']);
register_deactivation_hook(__FILE__, ['Eventora_Install', 'deactivate']);

add_action('plugins_loaded', static function () {
    Eventora_Plugin::instance();
});
