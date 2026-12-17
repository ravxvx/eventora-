<?php
/**
 * Plugin Name: Eventora
 * Description: Events for any WordPress site: listings with filters, a month calendar, repeating events, front-end submission, registrations and tickets with QR codes (paid through WooCommerce), phone check-in and attendee emails.
 * Version: 1.7.0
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

define('EVENTORA_VERSION', '1.7.0');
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
