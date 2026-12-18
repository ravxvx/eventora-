<?php
/**
 * Plugin bootstrap.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Plugin
{
    /** @var Eventora_Plugin|null */
    private static $instance = null;

    /**
     * Singleton.
     *
     * @return Eventora_Plugin
     */
    public static function instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Wire everything up.
     */
    private function __construct()
    {
        Eventora_Post_Types::init();
        Eventora_Frontend::init();
        Eventora_Shortcodes::init();
        Eventora_Forms::init();
        Eventora_Dashboard::init();
        Eventora_Ajax::init();
        Eventora_Emails::init();
        Eventora_Cron::init();
        Eventora_Blocks::init();
        Eventora_Elementor::init();
        Eventora_Recurring::init();
        Eventora_Registration::init();
        Eventora_Notifications::init();
        Eventora_Checkin::init();
        Eventora_Woo::init();
        Eventora_Privacy::init();
        Eventora_Appearance::init();
        Eventora_Google::init();
        Eventora_Pricing::init();
        Eventora_Seating::init();
        Eventora_Waitlist::init();
        Eventora_Tickets_PDF::init();
        Eventora_Wallet::init();
        Eventora_Feedback::init();
        Eventora_Profile::init();
        Eventora_Payouts::init();
        add_action(
            'widgets_init',
            static function () {
                register_widget('Eventora_Widget');
            }
        );
        if (is_admin()) {
            Eventora_Admin::init();
            Eventora_Field_Editor::init();
            Eventora_Admin_Attendees::init();
            Eventora_Admin_Dashboard::init();
        }
        add_action('init', [$this, 'maybe_upgrade'], 20);
    }

    /**
     * Run after updates.
     *
     * @return void
     */
    public function maybe_upgrade()
    {
        Eventora_Attendees::maybe_install();
        if (get_option('eventora_version') !== EVENTORA_VERSION) {
            update_option('eventora_version', EVENTORA_VERSION);
            flush_rewrite_rules(false);
        }
    }
}
