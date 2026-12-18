<?php
/**
 * Settings storage and the settings screen.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Settings
{
    const OPTION = 'eventora_settings';

    /** @var array|null */
    private static $cache = null;

    /**
     * Default values.
     *
     * @return array
     */
    public static function defaults()
    {
        return [
            // Pages.
            'page_listings'          => 0,
            'page_submit'            => 0,
            'page_dashboard'         => 0,
            'page_tickets'           => 0,
            // Listings.
            'per_page'               => 10,
            'default_layout'         => 'grid',
            'hide_past'              => 1,
            'hide_cancelled'         => 0,
            'enable_categories'      => 1,
            'enable_types'           => 1,
            'enable_price_filter'    => 1,
            'currency'               => 'EUR',
            'timezone_mode'          => 'site',
            // Submission.
            'submission_access'      => 'register',
            'submission_roles'       => [],
            'new_user_role'          => 'subscriber',
            'requires_approval'      => 1,
            'edit_published'         => 'pending',
            'edit_pending'           => 1,
            'allow_new_organizers'   => 1,
            'allow_new_venues'       => 1,
            'max_upload_mb'          => 2,
            // Single event page.
            'single_details'         => 1,
            'show_map_link'          => 1,
            'embed_map'              => 1,
            'show_related'           => 1,
            'show_share'             => 1,
            'schema'                 => 1,
            'ics_feed'               => 1,
            // Emails.
            'email_admin_new'        => 1,
            'email_admin_to'         => '',
            'email_author_received'  => 1,
            'email_author_published' => 1,
            // Registrations and tickets.
            'reg_enabled'            => 1,
            'reg_payment'            => 'woocommerce',
            'reg_offline_text'       => __('Please pay at the entrance or contact the organizer for payment details.', 'eventora'),
            'reg_max_per_order'      => 10,
            'reg_phone'              => 'off',
            'reg_optin'              => 1,
            'reg_terms_page'         => 0,
            'reg_allow_cancel'       => 1,
            'reg_notify_organizer'   => 1,
            'reg_hold_hours'         => 2,
            'woo_account_tab'        => 1,
            'woo_email_tickets'      => 1,
            'woo_own_email'          => 0,
            'woo_autocomplete'       => 1,
            'woo_admin_box'          => 1,
            'payouts_enabled'        => 0,
            'commission_mode'        => 'none',
            'commission_percent'     => 0,
            'commission_fixed'       => 0,
            'payout_hold_days'       => 3,
            'payout_min'             => 0,
            'payout_auto'            => 0,
            'payout_manual'          => 1,
            'payout_stripe'          => 0,
            'payout_paypal'          => 0,
            'stripe_secret'          => '',
            'stripe_country'         => '',
            'paypal_client_id'       => '',
            'paypal_secret'          => '',
            'paypal_sandbox'         => 1,
            'reg_show_remaining'     => 1,
            // Attendee emails.
            'mk_tickets_email'       => 1,
            'mk_reminder_hours'      => 24,
            'mk_reminder_subject'    => '',
            'mk_reminder_text'       => '',
            'mk_followup_hours'      => 3,
            'mk_followup_subject'    => '',
            'mk_followup_text'       => '',
            'mk_followup_checked_in' => 0,
            // Appearance.
            'style_preset'           => 'theme',
            'style_accent'           => '#4f46e5',
            'style_accent2'          => '#a21caf',
            'style_scheme'           => 'light',
            'style_radius'           => 'round',
            'style_shadow'           => 'soft',
            'style_category_colors'  => 1,
            // Maps and calendars.
            'google_maps_key'        => '',
            'google_geocode_key'     => '',
            'google_geocode'         => 1,
            'google_map_id'          => '',
            'map_consent'            => 1,
            'map_on_venue'           => 1,
            'map_zoom'               => 15,
            'map_height'             => 360,
            'subscribe_listings'     => 0,
            'gcal_email'             => 1,
            // Tickets extras.
            'waitlist'               => 1,
            'waitlist_hours'         => 24,
            'pdf_tickets_email'      => 1,
            'survey'                 => 1,
            'survey_checkin'         => 0,
            'survey_question'        => '',
            'cert_checkin'           => 1,
            'cert_title'             => '',
            'cert_text'              => '',
            'cert_signer'            => '',
            'cert_role'              => '',
            'apple_pass_type'        => '',
            'apple_team_id'          => '',
            'apple_p12_path'         => '',
            'apple_p12_pass'         => '',
            'apple_wwdr_path'        => '',
            'gwallet_issuer'         => '',
            'gwallet_key'            => '',
            'event_hero'             => 1,
            'gcal_embed_id'          => '',
            // Housekeeping.
            'finished_action'        => 'none',
            'finished_after_days'    => 30,
            'delete_on_uninstall'    => 0,
        ];
    }

    /**
     * All settings merged with defaults.
     *
     * @return array
     */
    public static function all()
    {
        if (null === self::$cache) {
            $saved = get_option(self::OPTION, []);
            self::$cache = array_merge(self::defaults(), is_array($saved) ? $saved : []);
            foreach (Eventora_Notifications::default_texts() as $k => $text) {
                if ('' === trim((string) self::$cache[$k])) {
                    self::$cache[$k] = $text;
                }
            }
        }
        return self::$cache;
    }

    /**
     * One setting.
     *
     * @param string $key     Key.
     * @param mixed  $default Fallback.
     * @return mixed
     */
    public static function get($key, $default = null)
    {
        $all = self::all();
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    /**
     * Update several settings at once.
     *
     * @param array $values Key => value.
     * @return void
     */
    public static function update(array $values)
    {
        $saved = get_option(self::OPTION, []);
        $saved = array_merge(is_array($saved) ? $saved : [], $values);
        update_option(self::OPTION, $saved);
        self::$cache = null;
    }

    /**
     * Forget the cached copy (after the option changes elsewhere).
     *
     * @return void
     */
    public static function flush()
    {
        self::$cache = null;
    }

    /**
     * Sanitize the settings form.
     *
     * @param mixed $input Raw input.
     * @return array
     */
    public static function sanitize($input)
    {
        $input = is_array($input) ? $input : [];
        $d     = self::defaults();
        $out   = [];

        foreach (['page_listings', 'page_submit', 'page_dashboard', 'page_tickets'] as $k) {
            $out[$k] = isset($input[$k]) ? absint($input[$k]) : 0;
        }
        $out['per_page']            = isset($input['per_page']) ? max(1, min(100, absint($input['per_page']))) : $d['per_page'];
        $out['default_layout']      = (isset($input['default_layout']) && 'list' === $input['default_layout']) ? 'list' : 'grid';
        $out['currency']            = isset($input['currency']) ? strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string) $input['currency']), 0, 3)) : 'EUR';
        $out['timezone_mode']       = (isset($input['timezone_mode']) && 'event' === $input['timezone_mode']) ? 'event' : 'site';
        $access                     = isset($input['submission_access']) ? sanitize_key($input['submission_access']) : 'register';
        $out['submission_access']   = in_array($access, ['register', 'login', 'roles', 'off'], true) ? $access : 'register';
        $out['submission_roles']    = [];
        if (!empty($input['submission_roles']) && is_array($input['submission_roles'])) {
            $roles = array_keys(wp_roles()->roles);
            foreach ($input['submission_roles'] as $role) {
                $role = sanitize_key($role);
                if (in_array($role, $roles, true)) {
                    $out['submission_roles'][] = $role;
                }
            }
        }
        $new_role                   = isset($input['new_user_role']) ? sanitize_key($input['new_user_role']) : 'subscriber';
        $out['new_user_role']       = (get_role($new_role) && 'administrator' !== $new_role && 'editor' !== $new_role) ? $new_role : 'subscriber';
        $edit                       = isset($input['edit_published']) ? sanitize_key($input['edit_published']) : 'pending';
        $out['edit_published']      = in_array($edit, ['no', 'pending', 'yes'], true) ? $edit : 'pending';
        $out['max_upload_mb']       = isset($input['max_upload_mb']) ? max(1, min(50, absint($input['max_upload_mb']))) : 2;
        $out['email_admin_to']      = isset($input['email_admin_to']) ? sanitize_email($input['email_admin_to']) : '';
        $fin                        = isset($input['finished_action']) ? sanitize_key($input['finished_action']) : 'none';
        $out['finished_action']     = in_array($fin, ['none', 'draft', 'trash'], true) ? $fin : 'none';
        $out['finished_after_days'] = isset($input['finished_after_days']) ? max(0, min(3650, absint($input['finished_after_days']))) : 30;

        $pay                        = isset($input['reg_payment']) ? sanitize_key($input['reg_payment']) : 'woocommerce';
        $out['reg_payment']         = in_array($pay, ['offline', 'woocommerce'], true) ? $pay : 'woocommerce';
        $out['reg_offline_text']    = isset($input['reg_offline_text']) ? wp_kses_post((string) $input['reg_offline_text']) : $d['reg_offline_text'];
        $out['reg_max_per_order']   = isset($input['reg_max_per_order']) ? max(1, min(100, absint($input['reg_max_per_order']))) : 10;
        $phone                      = isset($input['reg_phone']) ? sanitize_key($input['reg_phone']) : 'off';
        $out['reg_phone']           = in_array($phone, ['off', 'optional', 'required'], true) ? $phone : 'off';
        $out['reg_terms_page']      = isset($input['reg_terms_page']) ? absint($input['reg_terms_page']) : 0;
        $out['reg_hold_hours']      = isset($input['reg_hold_hours']) ? max(1, min(72, absint($input['reg_hold_hours']))) : 2;
        $out['mk_reminder_hours']   = isset($input['mk_reminder_hours']) ? min(720, absint($input['mk_reminder_hours'])) : 24;
        $out['mk_followup_hours']   = isset($input['mk_followup_hours']) ? min(720, absint($input['mk_followup_hours'])) : 0;
        foreach (['mk_reminder_subject', 'mk_followup_subject'] as $k) {
            $out[$k] = isset($input[$k]) ? sanitize_text_field((string) $input[$k]) : '';
        }
        foreach (['mk_reminder_text', 'mk_followup_text'] as $k) {
            $out[$k] = isset($input[$k]) ? sanitize_textarea_field((string) $input[$k]) : '';
        }
        // Empty texts fall back to the defaults.
        foreach (Eventora_Notifications::default_texts() as $k => $text) {
            if ('' === trim($out[$k])) {
                unset($out[$k]);
            }
        }

        $preset                     = isset($input['style_preset']) ? sanitize_key($input['style_preset']) : 'theme';
        $out['style_preset']        = array_key_exists($preset, Eventora_Appearance::presets()) ? $preset : 'theme';
        foreach (['style_accent', 'style_accent2'] as $k) {
            $hex     = isset($input[$k]) ? Eventora_Appearance::hex((string) $input[$k]) : '';
            $out[$k] = '' !== $hex ? $hex : $d[$k];
        }
        $scheme                     = isset($input['style_scheme']) ? sanitize_key($input['style_scheme']) : 'light';
        $out['style_scheme']        = in_array($scheme, ['light', 'dark', 'auto'], true) ? $scheme : 'light';
        $radius                     = isset($input['style_radius']) ? sanitize_key($input['style_radius']) : 'round';
        $out['style_radius']        = array_key_exists($radius, Eventora_Appearance::radii()) ? $radius : 'round';
        $shadow                     = isset($input['style_shadow']) ? sanitize_key($input['style_shadow']) : 'soft';
        $out['style_shadow']        = in_array($shadow, ['none', 'soft', 'strong'], true) ? $shadow : 'soft';

        foreach (['google_maps_key', 'google_geocode_key', 'google_map_id'] as $k) {
            $out[$k] = isset($input[$k]) ? substr(preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $input[$k]), 0, 100) : '';
        }
        $out['map_zoom']            = isset($input['map_zoom']) ? max(3, min(20, absint($input['map_zoom']))) : 15;
        $out['map_height']          = isset($input['map_height']) ? max(200, min(800, absint($input['map_height']))) : 360;

        $out['waitlist_hours']      = isset($input['waitlist_hours']) ? max(1, min(168, absint($input['waitlist_hours']))) : 24;
        foreach (['survey_question', 'cert_title', 'cert_text', 'cert_signer', 'cert_role', 'apple_pass_type', 'apple_team_id', 'apple_p12_pass', 'gcal_embed_id'] as $k) {
            $out[$k] = isset($input[$k]) ? sanitize_text_field((string) $input[$k]) : '';
        }
        foreach (['apple_p12_path', 'apple_wwdr_path'] as $k) {
            $path    = isset($input[$k]) ? trim(sanitize_text_field((string) $input[$k])) : '';
            $out[$k] = ('' === $path || preg_match('/\.(p12|pfx|pem|cer|crt)$/i', $path)) ? $path : '';
        }
        $out['gwallet_issuer']      = isset($input['gwallet_issuer']) ? preg_replace('/[^0-9]/', '', (string) $input['gwallet_issuer']) : '';
        // Secrets are never printed back: an empty field keeps the saved value.
        $saved = (array) get_option(self::OPTION, []);
        $key   = isset($input['gwallet_key']) ? trim((string) $input['gwallet_key']) : '';
        $json  = json_decode($key, true);
        if (!empty($input['gwallet_key_remove'])) {
            $out['gwallet_key'] = '';
        } elseif ('' === $key) {
            $out['gwallet_key'] = isset($saved['gwallet_key']) ? (string) $saved['gwallet_key'] : '';
        } else {
            $out['gwallet_key'] = (is_array($json) && !empty($json['client_email']) && !empty($json['private_key'])) ? (string) wp_json_encode(
                [
                    'client_email' => sanitize_email($json['client_email']),
                    'private_key'  => (string) $json['private_key'],
                ]
            ) : '';
        }
        if ('' === $out['apple_p12_pass'] && empty($input['apple_p12_pass_remove'])) {
            $out['apple_p12_pass'] = isset($saved['apple_p12_pass']) ? (string) $saved['apple_p12_pass'] : '';
        }
        if (!empty($input['apple_p12_pass_remove'])) {
            $out['apple_p12_pass'] = '';
        }

        // Payouts.
        $mode                      = isset($input['commission_mode']) ? sanitize_key($input['commission_mode']) : 'none';
        $out['commission_mode']    = in_array($mode, ['none', 'percent', 'fixed', 'both'], true) ? $mode : 'none';
        $out['commission_percent'] = isset($input['commission_percent']) ? min(100, max(0, round((float) $input['commission_percent'], 2))) : 0;
        $out['commission_fixed']   = isset($input['commission_fixed']) ? max(0, round((float) $input['commission_fixed'], 2)) : 0;
        $out['payout_hold_days']   = isset($input['payout_hold_days']) ? min(90, absint($input['payout_hold_days'])) : 3;
        $out['payout_min']         = isset($input['payout_min']) ? max(0, round((float) $input['payout_min'], 2)) : 0;
        $country                   = isset($input['stripe_country']) ? strtoupper(sanitize_text_field((string) $input['stripe_country'])) : '';
        $out['stripe_country']     = preg_match('/^[A-Z]{2}$/', $country) ? $country : '';
        $out['paypal_client_id']   = isset($input['paypal_client_id']) ? sanitize_text_field((string) $input['paypal_client_id']) : '';
        foreach (['stripe_secret', 'paypal_secret'] as $k) {
            $val = isset($input[$k]) ? trim(sanitize_text_field((string) $input[$k])) : '';
            if (!empty($input[$k . '_remove'])) {
                $out[$k] = '';
            } elseif ('' === $val) {
                $out[$k] = isset($saved[$k]) ? (string) $saved[$k] : '';
            } else {
                $out[$k] = $val;
            }
        }
        if ('' !== $out['stripe_secret'] && !preg_match('/^(sk|rk)_(test|live)_[A-Za-z0-9]+$/', $out['stripe_secret'])) {
            $out['stripe_secret'] = isset($saved['stripe_secret']) ? (string) $saved['stripe_secret'] : '';
            add_settings_error(self::OPTION, 'stripe_secret', __('The Stripe key should start with sk_live_, sk_test_, rk_live_ or rk_test_.', 'eventora'));
        }

        $checkboxes = [
            'waitlist', 'pdf_tickets_email', 'survey', 'survey_checkin', 'cert_checkin', 'event_hero',
            'google_geocode', 'map_consent', 'map_on_venue', 'subscribe_listings', 'gcal_email',
            'style_category_colors', 'hide_past', 'hide_cancelled', 'enable_categories', 'enable_types', 'enable_price_filter',
            'requires_approval', 'edit_pending', 'allow_new_organizers', 'allow_new_venues',
            'single_details', 'show_map_link', 'embed_map', 'show_related', 'show_share', 'schema', 'ics_feed',
            'email_admin_new', 'email_author_received', 'email_author_published', 'delete_on_uninstall',
            'reg_enabled', 'reg_optin', 'reg_allow_cancel', 'reg_notify_organizer', 'reg_show_remaining',
            'mk_tickets_email', 'mk_followup_checked_in',
            'woo_account_tab', 'woo_email_tickets', 'woo_own_email', 'woo_autocomplete', 'woo_admin_box',
            'payouts_enabled', 'payout_auto', 'payout_manual', 'payout_stripe', 'payout_paypal', 'paypal_sandbox',
        ];
        foreach ($checkboxes as $k) {
            $out[$k] = empty($input[$k]) ? 0 : 1;
        }

        self::$cache = null;
        return $out;
    }

    /**
     * PDF tickets, Wallet, waiting list, survey and certificates.
     *
     * @param array  $s    Settings.
     * @param string $name Option name.
     * @return void
     */
    private static function extras_tab($s, $name)
    {
        $field = static function ($key, $label, $s, $name, $desc = '', $type = 'text', $placeholder = '') {
            printf(
                '<tr><th scope="row"><label for="eventora-%1$s">%2$s</label></th><td><input type="%5$s" id="eventora-%1$s" class="regular-text" name="%3$s[%1$s]" value="%4$s" placeholder="%7$s" autocomplete="off">%6$s</td></tr>',
                esc_attr($key),
                esc_html($label),
                esc_attr($name),
                esc_attr((string) $s[$key]),
                esc_attr($type),
                $desc ? '<p class="description">' . esc_html($desc) . '</p>' : '',
                esc_attr($placeholder)
            );
        };
        ?>
        <div class="eventora-tab" id="eventora-tab-extras">
            <h2><?php esc_html_e('Event page', 'eventora'); ?></h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e('Header', 'eventora'); ?></th>
                    <td><?php self::checkbox('event_hero', __('Show a compact header with the image beside the date, place and ticket button (hides the large theme image on event pages)', 'eventora'), $s); ?></td>
                </tr>
            </table>

            <h2><?php esc_html_e('Tickets', 'eventora'); ?></h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e('PDF tickets', 'eventora'); ?></th>
                    <td><?php self::checkbox('pdf_tickets_email', __('Attach the tickets as a PDF to the ticket email (they can always be downloaded from the booking page)', 'eventora'), $s); ?></td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('Waiting list', 'eventora'); ?></th>
                    <td>
                        <?php self::checkbox('waitlist', __('Sold-out events offer a waiting list; people get an email automatically when places become free', 'eventora'), $s); ?>
                        <label><?php esc_html_e('Keep freed places for the people emailed for', 'eventora'); ?> <input type="number" min="1" max="168" name="<?php echo esc_attr($name); ?>[waitlist_hours]" value="<?php echo esc_attr($s['waitlist_hours']); ?>" class="small-text"> <?php esc_html_e('hours, then email the next people', 'eventora'); ?></label>
                    </td>
                </tr>
            </table>

            <h2><?php esc_html_e('Survey after the event', 'eventora'); ?></h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e('Survey', 'eventora'); ?></th>
                    <td>
                        <?php
                        self::checkbox('survey', __('Ask attendees for a star rating and a comment after the event (on the booking page and in the follow-up email)', 'eventora'), $s);
                        self::checkbox('survey_checkin', __('Only attendees who checked in', 'eventora'), $s);
                        ?>
                        <p class="description"><?php esc_html_e('The follow-up email is set under Attendee emails. Results appear in the “Feedback” box of each event.', 'eventora'); ?></p>
                    </td>
                </tr>
                <?php $field('survey_question', __('Your own question (optional)', 'eventora'), $s, $name, '', 'text', __('e.g. Which topic would you like next time?', 'eventora')); ?>
            </table>

            <h2><?php esc_html_e('Certificates of attendance', 'eventora'); ?></h2>
            <p><?php esc_html_e('Switch certificates on per event (“Offer a PDF certificate of attendance” under Tickets). Attendees download them from the booking page and get a link in the follow-up email. Each certificate has a QR code to check it is real.', 'eventora'); ?></p>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e('Who gets one', 'eventora'); ?></th>
                    <td><?php self::checkbox('cert_checkin', __('Only attendees who checked in at the event', 'eventora'), $s); ?></td>
                </tr>
                <?php
                $field('cert_title', __('Heading', 'eventora'), $s, $name, '', 'text', __('Certificate of attendance', 'eventora'));
                $field('cert_text', __('Text before the event name', 'eventora'), $s, $name, '', 'text', __('took part in', 'eventora'));
                $field('cert_signer', __('Signed by', 'eventora'), $s, $name, '', 'text', get_bloginfo('name'));
                $field('cert_role', __('Role of the signer', 'eventora'), $s, $name, '', 'text', __('Organizer', 'eventora'));
                ?>
            </table>

            <h2><?php esc_html_e('Apple Wallet', 'eventora'); ?></h2>
            <p><?php esc_html_e('Needs an Apple Developer account: create a Pass Type ID, download its certificate (.p12, or .pem with the private key) and Apple’s WWDR certificate (.pem), and upload both to your server outside the public folder. The “Add to Apple Wallet” button appears once everything is filled in.', 'eventora'); ?></p>
            <table class="form-table" role="presentation">
                <?php
                $field('apple_pass_type', __('Pass Type ID', 'eventora'), $s, $name, '', 'text', 'pass.com.example.events');
                $field('apple_team_id', __('Team ID', 'eventora'), $s, $name, '', 'text', 'ABCDE12345');
                $field('apple_p12_path', __('Certificate file (.p12 or .pem with the key), full path', 'eventora'), $s, $name, is_readable((string) $s['apple_p12_path']) || '' === $s['apple_p12_path'] ? '' : __('This file cannot be read.', 'eventora'), 'text', '/home/site/private/pass.p12');
                ?>
                <tr>
                    <th scope="row"><label for="eventora-apple_p12_pass"><?php esc_html_e('Certificate password', 'eventora'); ?></label></th>
                    <td>
                        <input type="password" id="eventora-apple_p12_pass" class="regular-text" name="<?php echo esc_attr($name); ?>[apple_p12_pass]" value="" autocomplete="new-password" placeholder="<?php echo '' !== (string) $s['apple_p12_pass'] ? esc_attr__('Saved – type to replace', 'eventora') : ''; ?>">
                        <?php if ('' !== (string) $s['apple_p12_pass']) : ?>
                            <label><input type="checkbox" name="<?php echo esc_attr($name); ?>[apple_p12_pass_remove]" value="1"> <?php esc_html_e('Remove the saved password', 'eventora'); ?></label>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php
                $field('apple_wwdr_path', __('Apple WWDR certificate (.pem), full path', 'eventora'), $s, $name, is_readable((string) $s['apple_wwdr_path']) || '' === $s['apple_wwdr_path'] ? '' : __('This file cannot be read.', 'eventora'), 'text', '/home/site/private/AppleWWDRCAG4.pem');
                ?>
                <tr><th scope="row"><?php esc_html_e('Status', 'eventora'); ?></th><td><?php echo Eventora_Wallet::apple_ready() ? '<strong style="color:#15803d">' . esc_html__('Ready', 'eventora') . '</strong>' : esc_html__('Not set up', 'eventora'); ?></td></tr>
            </table>

            <h2><?php esc_html_e('Google Wallet', 'eventora'); ?></h2>
            <p><?php esc_html_e('Needs a Google Wallet issuer account (Google Pay & Wallet Console) and a Google Cloud service account with access to it. Paste the issuer ID and the service account key (JSON).', 'eventora'); ?></p>
            <table class="form-table" role="presentation">
                <?php $field('gwallet_issuer', __('Issuer ID', 'eventora'), $s, $name, '', 'text', '3388000000012345678'); ?>
                <tr>
                    <th scope="row"><label for="eventora-gwallet-key"><?php esc_html_e('Service account key (JSON)', 'eventora'); ?></label></th>
                    <td>
                        <textarea id="eventora-gwallet-key" class="large-text code" rows="4" name="<?php echo esc_attr($name); ?>[gwallet_key]" placeholder="{&quot;client_email&quot;: &quot;…&quot;, &quot;private_key&quot;: &quot;…&quot;}" autocomplete="off"></textarea>
                        <?php $eventora_account = Eventora_Wallet::google_account(); ?>
                        <?php if ($eventora_account) : ?>
                            <p class="description">
                                <?php
                                /* translators: %s: service account email */
                                echo esc_html(sprintf(__('A key is saved for %s. Paste a new key to replace it.', 'eventora'), $eventora_account['client_email']));
                                ?>
                                <br><label><input type="checkbox" name="<?php echo esc_attr($name); ?>[gwallet_key_remove]" value="1"> <?php esc_html_e('Remove the saved key', 'eventora'); ?></label>
                            </p>
                        <?php endif; ?>
                        <p class="description"><?php esc_html_e('Only the client email and the private key are kept. The key is never shown again.', 'eventora'); ?></p>
                    </td>
                </tr>
                <tr><th scope="row"><?php esc_html_e('Status', 'eventora'); ?></th><td><?php echo Eventora_Wallet::google_ready() ? '<strong style="color:#15803d">' . esc_html__('Ready', 'eventora') . '</strong>' : esc_html__('Not set up', 'eventora'); ?></td></tr>
            </table>
        </div>
        <?php
    }

    /**
     * "Organizer payouts" tab.
     *
     * @param array  $s    Settings.
     * @param string $name Option name.
     * @return void
     */
    private static function payouts_tab($s, $name)
    {
        $secret = static function ($key, $label, $s, $name, $placeholder, $desc) {
            ?>
            <tr>
                <th scope="row"><label for="eventora-<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th>
                <td>
                    <input type="password" id="eventora-<?php echo esc_attr($key); ?>" class="regular-text" name="<?php echo esc_attr($name); ?>[<?php echo esc_attr($key); ?>]" value="" autocomplete="new-password" placeholder="<?php echo '' !== (string) $s[$key] ? esc_attr__('Saved – type to replace', 'eventora') : esc_attr($placeholder); ?>">
                    <?php if ('' !== (string) $s[$key]) : ?>
                        <label><input type="checkbox" name="<?php echo esc_attr($name); ?>[<?php echo esc_attr($key); ?>_remove]" value="1"> <?php esc_html_e('Remove', 'eventora'); ?></label>
                    <?php endif; ?>
                    <?php if ($desc) : ?>
                        <p class="description"><?php echo esc_html($desc); ?></p>
                    <?php endif; ?>
                </td>
            </tr>
            <?php
        };
        $cur = (string) $s['currency'];
        ?>
        <div class="eventora-tab" id="eventora-tab-payouts">
            <p><?php esc_html_e('Let organizers who publish events on your site receive the money from their ticket sales. Customers pay you as before (WooCommerce or pay later); Eventora works out what each organizer earned, keeps your commission if you set one, and pays out after the event.', 'eventora'); ?></p>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e('Payouts', 'eventora'); ?></th>
                    <td><?php self::checkbox('payouts_enabled', __('Pay organizers for their ticket sales (adds an “Earnings” tab to their dashboard and Events → Payouts)', 'eventora'), $s); ?>
                        <p class="description"><?php esc_html_e('Events created by administrators are never paid out.', 'eventora'); ?></p></td>
                </tr>
                <tr>
                    <th scope="row"><label for="eventora-commission-mode"><?php esc_html_e('Your commission', 'eventora'); ?></label></th>
                    <td>
                        <select id="eventora-commission-mode" name="<?php echo esc_attr($name); ?>[commission_mode]">
                            <option value="none" <?php selected($s['commission_mode'], 'none'); ?>><?php esc_html_e('No commission – organizers get everything', 'eventora'); ?></option>
                            <option value="percent" <?php selected($s['commission_mode'], 'percent'); ?>><?php esc_html_e('Percent of each ticket', 'eventora'); ?></option>
                            <option value="fixed" <?php selected($s['commission_mode'], 'fixed'); ?>><?php esc_html_e('Fixed amount per ticket', 'eventora'); ?></option>
                            <option value="both" <?php selected($s['commission_mode'], 'both'); ?>><?php esc_html_e('Percent + fixed amount per ticket', 'eventora'); ?></option>
                        </select>
                        <label><input type="number" step="0.01" min="0" max="100" class="small-text" name="<?php echo esc_attr($name); ?>[commission_percent]" value="<?php echo esc_attr((string) $s['commission_percent']); ?>"> %</label>
                        <label><input type="number" step="0.01" min="0" class="small-text" name="<?php echo esc_attr($name); ?>[commission_fixed]" value="<?php echo esc_attr((string) $s['commission_fixed']); ?>"> <?php echo esc_html($cur); ?></label>
                        <p class="description"><?php esc_html_e('You can give single organizers their own commission (or none) on their user profile.', 'eventora'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('When', 'eventora'); ?></th>
                    <td>
                        <label><?php esc_html_e('Earnings can be paid out', 'eventora'); ?> <input type="number" min="0" max="90" class="small-text" name="<?php echo esc_attr($name); ?>[payout_hold_days]" value="<?php echo esc_attr((string) $s['payout_hold_days']); ?>"> <?php esc_html_e('days after the event ends (time for refunds)', 'eventora'); ?></label><br>
                        <label><?php esc_html_e('Smallest payout', 'eventora'); ?> <input type="number" step="0.01" min="0" class="small-text" name="<?php echo esc_attr($name); ?>[payout_min]" value="<?php echo esc_attr((string) $s['payout_min']); ?>"> <?php echo esc_html($cur); ?></label><br>
                        <?php self::checkbox('payout_auto', __('Send Stripe and PayPal payouts automatically once a day (otherwise you click “Pay now” in Events → Payouts)', 'eventora'), $s); ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('Payout methods', 'eventora'); ?></th>
                    <td>
                        <?php
                        self::checkbox('payout_stripe', __('Stripe Connect – organizers connect their own Stripe account', 'eventora'), $s);
                        self::checkbox('payout_paypal', __('PayPal – sent to the organizer’s PayPal email', 'eventora'), $s);
                        self::checkbox('payout_manual', __('Bank transfer – you pay by hand and mark the payout as paid', 'eventora'), $s);
                        ?>
                    </td>
                </tr>
            </table>

            <h2><?php esc_html_e('Stripe Connect', 'eventora'); ?></h2>
            <p><?php esc_html_e('Needs your Stripe account with Connect switched on (Stripe dashboard → Connect). Organizers create an Express account through Stripe; payouts are Stripe transfers from your Stripe balance, so the ticket money should reach your Stripe balance (for example with the WooCommerce Stripe payment method). Try it with a test key (sk_test_…) first.', 'eventora'); ?></p>
            <table class="form-table" role="presentation">
                <?php $secret('stripe_secret', __('Secret key', 'eventora'), $s, $name, 'sk_test_…', __('Use a restricted key if you like: it needs write access to Connect accounts, account links and transfers.', 'eventora')); ?>
                <tr>
                    <th scope="row"><label for="eventora-stripe-country"><?php esc_html_e('Organizers’ country', 'eventora'); ?></label></th>
                    <td><input type="text" id="eventora-stripe-country" class="small-text" maxlength="2" name="<?php echo esc_attr($name); ?>[stripe_country]" value="<?php echo esc_attr((string) $s['stripe_country']); ?>" placeholder="IE">
                        <p class="description"><?php esc_html_e('Two-letter code. Leave empty to let organizers choose on Stripe.', 'eventora'); ?></p></td>
                </tr>
            </table>

            <h2><?php esc_html_e('PayPal Payouts', 'eventora'); ?></h2>
            <p><?php esc_html_e('Needs a PayPal Business account with Payouts switched on, and a REST app (developer.paypal.com → Apps & Credentials). Paste its client ID and secret.', 'eventora'); ?></p>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="eventora-paypal-client"><?php esc_html_e('Client ID', 'eventora'); ?></label></th>
                    <td><input type="text" id="eventora-paypal-client" class="regular-text" name="<?php echo esc_attr($name); ?>[paypal_client_id]" value="<?php echo esc_attr((string) $s['paypal_client_id']); ?>" autocomplete="off"></td>
                </tr>
                <?php $secret('paypal_secret', __('Secret', 'eventora'), $s, $name, '', ''); ?>
                <tr>
                    <th scope="row"><?php esc_html_e('Mode', 'eventora'); ?></th>
                    <td><?php self::checkbox('paypal_sandbox', __('Sandbox (test money). Untick for real payouts.', 'eventora'), $s); ?></td>
                </tr>
            </table>
        </div>
        <?php
    }

    /**
     * Google Maps and Google Calendar tab.
     *
     * @param array  $s    Settings.
     * @param string $name Option name.
     * @return void
     */
    private static function maps_tab($s, $name)
    {
        $feed = Eventora_Google::feed_url();
        ?>
        <div class="eventora-tab" id="eventora-tab-maps">
            <h2><?php esc_html_e('Google Maps', 'eventora'); ?></h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e('Maps', 'eventora'); ?></th>
                    <td>
                        <?php
                        self::checkbox('embed_map', __('Show a map on event pages', 'eventora'), $s);
                        self::checkbox('map_on_venue', __('Show a map on venue pages', 'eventora'), $s);
                        self::checkbox('map_consent', __('Load maps only after the visitor clicks “Show the map” (recommended in the EU: nothing is sent to Google before that)', 'eventora'), $s);
                        ?>
                        <p class="description"><?php esc_html_e('Maps of one place work without an API key. With a key they use the official Maps Embed API, and you can also show a map of all events with [eventora_map] or the “Map of events” block.', 'eventora'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="eventora-map-zoom"><?php esc_html_e('Zoom and height', 'eventora'); ?></label></th>
                    <td>
                        <label><?php esc_html_e('Zoom', 'eventora'); ?> <input type="number" min="3" max="20" id="eventora-map-zoom" name="<?php echo esc_attr($name); ?>[map_zoom]" value="<?php echo esc_attr($s['map_zoom']); ?>" class="small-text"></label>
                        &nbsp;
                        <label><?php esc_html_e('Height (px)', 'eventora'); ?> <input type="number" min="200" max="800" step="10" name="<?php echo esc_attr($name); ?>[map_height]" value="<?php echo esc_attr($s['map_height']); ?>" class="small-text"></label>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="eventora-gkey"><?php esc_html_e('Google Maps API key', 'eventora'); ?></label></th>
                    <td>
                        <input type="text" id="eventora-gkey" class="regular-text code" autocomplete="off" spellcheck="false" name="<?php echo esc_attr($name); ?>[google_maps_key]" value="<?php echo esc_attr($s['google_maps_key']); ?>" placeholder="AIza…">
                        <p class="description">
                            <?php esc_html_e('Optional. In the Google Cloud console, create a key, turn on “Maps JavaScript API” and “Maps Embed API”, and restrict the key to your website address. The key is visible in your pages, which is normal for browser keys.', 'eventora'); ?>
                            <a href="https://developers.google.com/maps/documentation/javascript/get-api-key" target="_blank" rel="noopener"><?php esc_html_e('How to get a key', 'eventora'); ?></a>
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('Find places automatically', 'eventora'); ?></th>
                    <td>
                        <?php self::checkbox('google_geocode', __('Look up the map position of venues and events when they are saved (uses the Geocoding API)', 'eventora'), $s); ?>
                        <p>
                            <label for="eventora-gkey2"><?php esc_html_e('Server key for the Geocoding API (optional)', 'eventora'); ?></label><br>
                            <input type="text" id="eventora-gkey2" class="regular-text code" autocomplete="off" spellcheck="false" name="<?php echo esc_attr($name); ?>[google_geocode_key]" value="<?php echo esc_attr($s['google_geocode_key']); ?>">
                        </p>
                        <p class="description"><?php esc_html_e('A key restricted to your website does not work from the server. Add a second key restricted to the Geocoding API (and your server IP), or leave this empty to try the key above. You can always place the pin by hand in the “Map location” box.', 'eventora'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="eventora-mapid"><?php esc_html_e('Map ID', 'eventora'); ?></label></th>
                    <td>
                        <input type="text" id="eventora-mapid" class="regular-text code" name="<?php echo esc_attr($name); ?>[google_map_id]" value="<?php echo esc_attr($s['google_map_id']); ?>">
                        <p class="description"><?php esc_html_e('Optional. A Map ID from the Google Cloud console gives the map of events your own map style and modern markers.', 'eventora'); ?></p>
                    </td>
                </tr>
            </table>

            <h2><?php esc_html_e('Google Calendar', 'eventora'); ?></h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e('Add to calendar', 'eventora'); ?></th>
                    <td>
                        <?php self::checkbox('gcal_email', __('Add a “Google Calendar” link to ticket emails', 'eventora'), $s); ?>
                        <p class="description"><?php esc_html_e('Event pages, booking pages and ticket cards always offer “Google Calendar” and “Apple / Outlook (.ics)” buttons.', 'eventora'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="eventora-gcal-id"><?php esc_html_e('Show a Google Calendar', 'eventora'); ?></label></th>
                    <td>
                        <input type="text" id="eventora-gcal-id" class="regular-text code" name="<?php echo esc_attr($name); ?>[gcal_embed_id]" value="<?php echo esc_attr($s['gcal_embed_id']); ?>" placeholder="name@group.calendar.google.com">
                        <p class="description"><?php esc_html_e('ID of a public Google Calendar (Google Calendar → Settings → Integrate calendar). Show it with the “Google Calendar” block or [eventora_google_calendar]. The calendar must be shared publicly. With “Load maps only after a click” on, it also waits for a click.', 'eventora'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('Calendar subscription', 'eventora'); ?></th>
                    <td>
                        <?php self::checkbox('subscribe_listings', __('Show “Subscribe in Google Calendar / Apple / Outlook” buttons under event listings', 'eventora'), $s); ?>
                        <p class="description"><?php esc_html_e('Visitors who subscribe get every new event in their calendar by themselves. Google refreshes subscribed calendars every few hours. Needs the calendar feed (Event page tab). You can also place the buttons anywhere with [eventora_subscribe] or the “Calendar subscription” block.', 'eventora'); ?></p>
                        <p><a href="<?php echo esc_url(Eventora_Google::google_subscribe_url($feed)); ?>" target="_blank" rel="noopener"><?php esc_html_e('Try: subscribe in Google Calendar', 'eventora'); ?></a> · <code><?php echo esc_html($feed); ?></code></p>
                    </td>
                </tr>
            </table>
        </div>
        <?php
    }

    /**
     * Appearance tab with a live preview.
     *
     * @param array  $s    Settings.
     * @param string $name Option name.
     * @return void
     */
    private static function appearance_tab($s, $name)
    {
        $presets = Eventora_Appearance::presets();
        $radii   = Eventora_Appearance::radii();
        ?>
        <div class="eventora-tab" id="eventora-tab-appearance">
            <div class="eventora-look">
                <div class="eventora-look__form">
                    <h2 class="eventora-look__h"><?php esc_html_e('Colours', 'eventora'); ?></h2>
                    <p class="description"><?php esc_html_e('Used for buttons, links, badges, ticket cards, the user dashboard, the check-in app, the admin dashboard and the top line of emails.', 'eventora'); ?></p>
                    <div class="eventora-swatches" role="radiogroup" aria-label="<?php esc_attr_e('Colour set', 'eventora'); ?>">
                        <?php foreach ($presets as $key => $preset) : ?>
                            <?php
                            if ('theme' === $key) {
                                $bg = 'conic-gradient(from 45deg, #4f46e5, #0ea5e9, #10b981, #f59e0b, #ef4444, #4f46e5)';
                            } elseif ('custom' === $key) {
                                $bg = 'linear-gradient(135deg, ' . Eventora_Appearance::hex($s['style_accent']) . ', ' . Eventora_Appearance::hex($s['style_accent2']) . ')';
                            } else {
                                $bg = 'linear-gradient(135deg, ' . Eventora_Appearance::hex($preset[1]) . ', ' . Eventora_Appearance::hex($preset[2]) . ')';
                            }
                            ?>
                            <label class="eventora-swatch">
                                <input type="radio" name="<?php echo esc_attr($name); ?>[style_preset]" value="<?php echo esc_attr($key); ?>" data-accent="<?php echo esc_attr(Eventora_Appearance::hex($preset[1])); ?>" data-accent2="<?php echo esc_attr(Eventora_Appearance::hex($preset[2])); ?>" <?php checked($s['style_preset'], $key); ?>>
                                <span class="eventora-swatch__dot" style="background: <?php echo esc_attr($bg); ?>"></span>
                                <span class="eventora-swatch__name"><?php echo esc_html($preset[0]); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <p class="description eventora-look__theme-note"><?php esc_html_e('“Theme colours” uses the primary colour of your theme (from theme.json), or indigo when the theme has none.', 'eventora'); ?></p>
                    <div class="eventora-look__custom">
                        <label><input type="color" id="eventora-accent" name="<?php echo esc_attr($name); ?>[style_accent]" value="<?php echo esc_attr(Eventora_Appearance::hex($s['style_accent'])); ?>"> <?php esc_html_e('Main colour', 'eventora'); ?></label>
                        <label><input type="color" id="eventora-accent2" name="<?php echo esc_attr($name); ?>[style_accent2]" value="<?php echo esc_attr(Eventora_Appearance::hex($s['style_accent2'])); ?>"> <?php esc_html_e('Second colour (gradients)', 'eventora'); ?></label>
                    </div>

                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row"><label for="eventora-scheme"><?php esc_html_e('Light or dark', 'eventora'); ?></label></th>
                            <td>
                                <select id="eventora-scheme" name="<?php echo esc_attr($name); ?>[style_scheme]">
                                    <option value="light" <?php selected($s['style_scheme'], 'light'); ?>><?php esc_html_e('Light', 'eventora'); ?></option>
                                    <option value="dark" <?php selected($s['style_scheme'], 'dark'); ?>><?php esc_html_e('Dark (for themes with a dark background)', 'eventora'); ?></option>
                                    <option value="auto" <?php selected($s['style_scheme'], 'auto'); ?>><?php esc_html_e('Follow the visitor’s device setting', 'eventora'); ?></option>
                                </select>
                                <p class="description"><?php esc_html_e('Dark makes cards, forms and text dark-friendly. The page background itself comes from your theme.', 'eventora'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Corners', 'eventora'); ?></th>
                            <td class="eventora-look__pills">
                                <?php foreach ($radii as $key => $r) : ?>
                                    <label><input type="radio" name="<?php echo esc_attr($name); ?>[style_radius]" value="<?php echo esc_attr($key); ?>" data-r="<?php echo esc_attr((string) $r[1]); ?>" data-rs="<?php echo esc_attr((string) $r[2]); ?>" <?php checked($s['style_radius'], $key); ?>> <?php echo esc_html($r[0]); ?></label>
                                <?php endforeach; ?>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Shadows', 'eventora'); ?></th>
                            <td class="eventora-look__pills">
                                <label><input type="radio" name="<?php echo esc_attr($name); ?>[style_shadow]" value="none" <?php checked($s['style_shadow'], 'none'); ?>> <?php esc_html_e('None (flat)', 'eventora'); ?></label>
                                <label><input type="radio" name="<?php echo esc_attr($name); ?>[style_shadow]" value="soft" <?php checked($s['style_shadow'], 'soft'); ?>> <?php esc_html_e('Soft', 'eventora'); ?></label>
                                <label><input type="radio" name="<?php echo esc_attr($name); ?>[style_shadow]" value="strong" <?php checked($s['style_shadow'], 'strong'); ?>> <?php esc_html_e('Strong', 'eventora'); ?></label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Event cards', 'eventora'); ?></th>
                            <td><?php self::checkbox('style_category_colors', __('Give each category its own colour (off: all cards use the main colour)', 'eventora'), $s); ?></td>
                        </tr>
                    </table>
                </div>

                <div class="eventora-look__preview" aria-label="<?php esc_attr_e('Preview', 'eventora'); ?>">
                    <p class="eventora-look__h"><?php esc_html_e('Preview', 'eventora'); ?></p>
                    <div class="eventora-look__stage" id="eventora-look-stage">
                        <div class="eventora eventora-look__demo" id="eventora-look-demo">
                            <article class="eventora-card" id="eventora-look-card" style="--eventora-hue: 250">
                                <span class="eventora-card__media">
                                    <span class="eventora-card__placeholder"><span class="eventora-card__placeholder-label"><?php esc_html_e('Music', 'eventora'); ?></span></span>
                                    <span class="eventora-card__badge"><span class="eventora-card__weekday"><?php esc_html_e('Sat', 'eventora'); ?></span><span class="eventora-card__day">19</span><span class="eventora-card__month"><?php esc_html_e('Dec', 'eventora'); ?></span></span>
                                </span>
                                <div class="eventora-card__body">
                                    <p class="eventora-card__flags"><span class="eventora-status eventora-status--live"><?php esc_html_e('Happening now', 'eventora'); ?></span></p>
                                    <h3 class="eventora-card__title"><a href="#eventora-look-demo"><?php esc_html_e('Jazz by the harbour', 'eventora'); ?></a></h3>
                                    <ul class="eventora-card__meta">
                                        <li class="eventora-meta"><span class="eventora-icon eventora-icon--calendar" aria-hidden="true"></span><?php esc_html_e('19 Dec, 8:00 pm', 'eventora'); ?></li>
                                        <li class="eventora-meta"><span class="eventora-icon eventora-icon--pin" aria-hidden="true"></span><?php esc_html_e('Harbour Hall', 'eventora'); ?></li>
                                    </ul>
                                    <p class="eventora-card__tags"><span class="eventora-tag eventora-tag--price"><?php echo esc_html(Eventora_Attendees::money(25)); ?></span><span class="eventora-tag"><?php esc_html_e('Concert', 'eventora'); ?></span></p>
                                </div>
                            </article>
                            <div class="eventora-look__row">
                                <a class="eventora-button eventora-button--primary" href="#eventora-look-demo"><?php esc_html_e('Get tickets', 'eventora'); ?></a>
                                <a class="eventora-button" href="#eventora-look-demo"><?php esc_html_e('Add to calendar', 'eventora'); ?></a>
                            </div>
                            <div class="eventora-ud-hero eventora-look__hero">
                                <span class="eventora-ud-hero__avatar" style="--eventora-hue: 20" aria-hidden="true">A</span>
                                <div class="eventora-ud-hero__text">
                                    <p class="eventora-ud-hero__eyebrow"><?php esc_html_e('Your tickets', 'eventora'); ?></p>
                                    <p class="eventora-ud-hero__title"><?php esc_html_e('Hi, Anna', 'eventora'); ?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <p class="description"><?php esc_html_e('The preview updates as you choose. Fonts and the page background come from your theme. Save to apply the changes to the site.', 'eventora'); ?></p>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Register the option.
     *
     * @return void
     */
    public static function register()
    {
        register_setting(
            'eventora_settings_group',
            self::OPTION,
            [
                'type'              => 'array',
                'sanitize_callback' => [__CLASS__, 'sanitize'],
                'default'           => [],
            ]
        );
        add_action('update_option_' . self::OPTION, [__CLASS__, 'flush']);
    }

    /**
     * Settings screen.
     *
     * @return void
     */
    public static function render_page()
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        $s     = self::all();
        $name  = self::OPTION;
        $pages = get_pages(['post_status' => 'publish', 'sort_column' => 'post_title']);
        $roles = wp_roles()->get_names();
        $tabs  = [
            'general'    => __('Listings', 'eventora'),
            'submission' => __('Submission', 'eventora'),
            'single'     => __('Event page', 'eventora'),
            'tickets'    => __('Registrations and tickets', 'eventora'),
            'attendees'  => __('Attendee emails', 'eventora'),
            'emails'     => __('Emails', 'eventora'),
            'appearance' => __('Appearance', 'eventora'),
            'maps'       => __('Maps and calendars', 'eventora'),
            'extras'     => __('PDF, Wallet, survey', 'eventora'),
            'payouts'    => __('Organizer payouts', 'eventora'),
            'cleanup'    => __('Housekeeping', 'eventora'),
        ];
        ?>
        <div class="wrap eventora-settings">
            <h1><?php esc_html_e('Eventora settings', 'eventora'); ?></h1>
            <nav class="nav-tab-wrapper eventora-tabs">
                <?php foreach ($tabs as $id => $label) : ?>
                    <a href="#eventora-tab-<?php echo esc_attr($id); ?>" class="nav-tab" data-tab="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </nav>
            <form method="post" action="options.php">
                <?php settings_fields('eventora_settings_group'); ?>

                <div class="eventora-tab" id="eventora-tab-general">
                    <table class="form-table" role="presentation">
                        <?php
                        $page_fields = [
                            'page_listings'  => [__('Events page', 'eventora'), '[eventora_events]'],
                            'page_submit'    => [__('Submit event page', 'eventora'), '[eventora_submit_event]'],
                            'page_dashboard' => [__('Event dashboard page', 'eventora'), '[eventora_dashboard]'],
                            'page_tickets'   => [__('My tickets page', 'eventora'), '[eventora_my_tickets]'],
                        ];
                        foreach ($page_fields as $key => $info) :
                            ?>
                            <tr>
                                <th scope="row"><label for="eventora-<?php echo esc_attr($key); ?>"><?php echo esc_html($info[0]); ?></label></th>
                                <td>
                                    <select id="eventora-<?php echo esc_attr($key); ?>" name="<?php echo esc_attr($name . '[' . $key . ']'); ?>">
                                        <option value="0"><?php esc_html_e('— Select a page —', 'eventora'); ?></option>
                                        <?php foreach ($pages as $page) : ?>
                                            <option value="<?php echo esc_attr($page->ID); ?>" <?php selected((int) $s[$key], $page->ID); ?>><?php echo esc_html($page->post_title ? $page->post_title : '#' . $page->ID); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <p class="description">
                                        <?php
                                        /* translators: %s: shortcode */
                                        printf(esc_html__('The page should contain %s or the matching block.', 'eventora'), '<code>' . esc_html($info[1]) . '</code>');
                                        ?>
                                    </p>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr>
                            <th scope="row"><label for="eventora-per-page"><?php esc_html_e('Events per page', 'eventora'); ?></label></th>
                            <td><input type="number" min="1" max="100" id="eventora-per-page" name="<?php echo esc_attr($name); ?>[per_page]" value="<?php echo esc_attr($s['per_page']); ?>" class="small-text"></td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Default layout', 'eventora'); ?></th>
                            <td>
                                <label><input type="radio" name="<?php echo esc_attr($name); ?>[default_layout]" value="grid" <?php checked($s['default_layout'], 'grid'); ?>> <?php esc_html_e('Grid (cards)', 'eventora'); ?></label><br>
                                <label><input type="radio" name="<?php echo esc_attr($name); ?>[default_layout]" value="list" <?php checked($s['default_layout'], 'list'); ?>> <?php esc_html_e('List', 'eventora'); ?></label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Listings', 'eventora'); ?></th>
                            <td>
                                <?php
                                self::checkbox('hide_past', __('Hide events that have ended', 'eventora'), $s);
                                self::checkbox('hide_cancelled', __('Hide cancelled events', 'eventora'), $s);
                                self::checkbox('enable_categories', __('Use event categories', 'eventora'), $s);
                                self::checkbox('enable_types', __('Use event types', 'eventora'), $s);
                                self::checkbox('enable_price_filter', __('Show the Free / Paid filter', 'eventora'), $s);
                                ?>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="eventora-currency"><?php esc_html_e('Currency', 'eventora'); ?></label></th>
                            <td><input type="text" id="eventora-currency" name="<?php echo esc_attr($name); ?>[currency]" value="<?php echo esc_attr($s['currency']); ?>" class="small-text" maxlength="3">
                                <p class="description"><?php esc_html_e('Three-letter code (EUR, USD, PLN, GBP…) used for ticket prices.', 'eventora'); ?></p></td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Time zone', 'eventora'); ?></th>
                            <td>
                                <label><input type="radio" name="<?php echo esc_attr($name); ?>[timezone_mode]" value="site" <?php checked($s['timezone_mode'], 'site'); ?>> <?php esc_html_e('All events use the site time zone', 'eventora'); ?></label><br>
                                <label><input type="radio" name="<?php echo esc_attr($name); ?>[timezone_mode]" value="event" <?php checked($s['timezone_mode'], 'event'); ?>> <?php esc_html_e('Each event can have its own time zone', 'eventora'); ?></label>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="eventora-tab" id="eventora-tab-submission">
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row"><?php esc_html_e('Who can submit events', 'eventora'); ?></th>
                            <td>
                                <?php
                                $access = [
                                    'register' => __('Anyone: visitors can create an account while submitting', 'eventora'),
                                    'login'    => __('Logged-in users only', 'eventora'),
                                    'roles'    => __('Only users with the roles below', 'eventora'),
                                    'off'      => __('Nobody (front-end submission off)', 'eventora'),
                                ];
                                foreach ($access as $val => $label) :
                                    ?>
                                    <label><input type="radio" name="<?php echo esc_attr($name); ?>[submission_access]" value="<?php echo esc_attr($val); ?>" <?php checked($s['submission_access'], $val); ?>> <?php echo esc_html($label); ?></label><br>
                                <?php endforeach; ?>
                                <fieldset class="eventora-roles">
                                    <?php foreach ($roles as $role => $label) : ?>
                                        <label><input type="checkbox" name="<?php echo esc_attr($name); ?>[submission_roles][]" value="<?php echo esc_attr($role); ?>" <?php checked(in_array($role, (array) $s['submission_roles'], true)); ?>> <?php echo esc_html(translate_user_role($label)); ?></label>
                                    <?php endforeach; ?>
                                </fieldset>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="eventora-new-role"><?php esc_html_e('Role for new accounts', 'eventora'); ?></label></th>
                            <td>
                                <select id="eventora-new-role" name="<?php echo esc_attr($name); ?>[new_user_role]">
                                    <?php foreach ($roles as $role => $label) : ?>
                                        <?php
                                        if (in_array($role, ['administrator', 'editor'], true)) {
                                            continue;
                                        }
                                        ?>
                                        <option value="<?php echo esc_attr($role); ?>" <?php selected($s['new_user_role'], $role); ?>><?php echo esc_html(translate_user_role($label)); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Moderation', 'eventora'); ?></th>
                            <td>
                                <?php
                                self::checkbox('requires_approval', __('New events wait for approval before they are published', 'eventora'), $s);
                                self::checkbox('edit_pending', __('Users can edit events that are waiting for approval', 'eventora'), $s);
                                ?>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Editing published events', 'eventora'); ?></th>
                            <td>
                                <label><input type="radio" name="<?php echo esc_attr($name); ?>[edit_published]" value="no" <?php checked($s['edit_published'], 'no'); ?>> <?php esc_html_e('Not allowed', 'eventora'); ?></label><br>
                                <label><input type="radio" name="<?php echo esc_attr($name); ?>[edit_published]" value="pending" <?php checked($s['edit_published'], 'pending'); ?>> <?php esc_html_e('Allowed, the event goes back to approval', 'eventora'); ?></label><br>
                                <label><input type="radio" name="<?php echo esc_attr($name); ?>[edit_published]" value="yes" <?php checked($s['edit_published'], 'yes'); ?>> <?php esc_html_e('Allowed, changes are live straight away', 'eventora'); ?></label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Organizers and venues', 'eventora'); ?></th>
                            <td>
                                <?php
                                self::checkbox('allow_new_organizers', __('Users can add a new organizer from the event form', 'eventora'), $s);
                                self::checkbox('allow_new_venues', __('Users can add a new venue from the event form', 'eventora'), $s);
                                ?>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="eventora-max-upload"><?php esc_html_e('Largest image upload (MB)', 'eventora'); ?></label></th>
                            <td><input type="number" min="1" max="50" id="eventora-max-upload" name="<?php echo esc_attr($name); ?>[max_upload_mb]" value="<?php echo esc_attr($s['max_upload_mb']); ?>" class="small-text"></td>
                        </tr>
                    </table>
                </div>

                <div class="eventora-tab" id="eventora-tab-single">
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row"><?php esc_html_e('Event page', 'eventora'); ?></th>
                            <td>
                                <?php
                                self::checkbox('single_details', __('Add the event details box (date, place, tickets, organizer) to event pages', 'eventora'), $s);
                                self::checkbox('show_map_link', __('Show a “Get directions” link to the map', 'eventora'), $s);
                                self::checkbox('show_related', __('Show related events', 'eventora'), $s);
                                self::checkbox('show_share', __('Show share links', 'eventora'), $s);
                                ?>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Search engines and calendars', 'eventora'); ?></th>
                            <td>
                                <?php
                                self::checkbox('schema', __('Add schema.org Event markup (turn off if your SEO plugin already adds it)', 'eventora'), $s);
                                self::checkbox('ics_feed', __('Offer a calendar feed of upcoming events that visitors can subscribe to', 'eventora'), $s);
                                ?>
                                <p class="description"><?php echo esc_html(add_query_arg('eventora_ics', 'feed', home_url('/'))); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="eventora-tab" id="eventora-tab-tickets">
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row"><?php esc_html_e('Registrations', 'eventora'); ?></th>
                            <td>
                                <?php
                                self::checkbox('reg_enabled', __('Events can take registrations and sell tickets on this site', 'eventora'), $s);
                                self::checkbox('reg_show_remaining', __('Show how many places are left', 'eventora'), $s);
                                self::checkbox('reg_allow_cancel', __('Attendees can cancel their own booking before the event (not for tickets paid online)', 'eventora'), $s);
                                self::checkbox('reg_notify_organizer', __('Email the event author and the site owner about new and cancelled bookings', 'eventora'), $s);
                                ?>
                                <p class="description"><?php esc_html_e('Switch registrations on per event in “Tickets and registration”.', 'eventora'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Paid tickets', 'eventora'); ?></th>
                            <td>
                                <label><input type="radio" name="<?php echo esc_attr($name); ?>[reg_payment]" value="woocommerce" <?php checked($s['reg_payment'], 'woocommerce'); ?>> <?php esc_html_e('Pay online through WooCommerce (any payment method set up in WooCommerce)', 'eventora'); ?></label><br>
                                <label><input type="radio" name="<?php echo esc_attr($name); ?>[reg_payment]" value="offline" <?php checked($s['reg_payment'], 'offline'); ?>> <?php esc_html_e('Reserve now, pay later (bank transfer, at the door…); you confirm the payment in Attendees', 'eventora'); ?></label>
                                <?php if (!Eventora_Woo::available()) : ?>
                                    <p class="description"><?php esc_html_e('WooCommerce is not active, so paid tickets are reserved and paid later until you install it.', 'eventora'); ?></p>
                                <?php endif; ?>
                                <p>
                                    <label><?php esc_html_e('Hold places for an unfinished online payment for', 'eventora'); ?>
                                    <input type="number" min="1" max="72" name="<?php echo esc_attr($name); ?>[reg_hold_hours]" value="<?php echo esc_attr($s['reg_hold_hours']); ?>" class="small-text"> <?php esc_html_e('hours', 'eventora'); ?></label>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('WooCommerce', 'eventora'); ?></th>
                            <td>
                                <?php
                                self::checkbox('woo_account_tab', __('“Event tickets” tab in My account, with QR codes, PDF and Wallet', 'eventora'), $s);
                                echo '<br>';
                                self::checkbox('woo_email_tickets', __('Add the tickets (codes, seats, PDF attachment) to WooCommerce order emails', 'eventora'), $s);
                                echo '<br>';
                                self::checkbox('woo_own_email', __('Also send Eventora’s own ticket email for WooCommerce orders', 'eventora'), $s);
                                echo '<br>';
                                self::checkbox('woo_autocomplete', __('Mark paid orders with only tickets as Completed', 'eventora'), $s);
                                echo '<br>';
                                self::checkbox('woo_admin_box', __('Show the tickets and their check-in state on the order screen', 'eventora'), $s);
                                ?>
                                <p class="description"><?php esc_html_e('WooCommerce coupons work on tickets too: the discount is saved on each ticket. A partial refund of ticket lines cancels that many tickets.', 'eventora'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="eventora-offline-text"><?php esc_html_e('Payment instructions', 'eventora'); ?></label></th>
                            <td><textarea id="eventora-offline-text" name="<?php echo esc_attr($name); ?>[reg_offline_text]" rows="4" class="large-text"><?php echo esc_textarea($s['reg_offline_text']); ?></textarea>
                                <p class="description"><?php esc_html_e('Shown and emailed when tickets are reserved and paid later (for example your bank details).', 'eventora'); ?></p></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="eventora-max-order"><?php esc_html_e('Most tickets per booking', 'eventora'); ?></label></th>
                            <td><input type="number" min="1" max="100" id="eventora-max-order" name="<?php echo esc_attr($name); ?>[reg_max_per_order]" value="<?php echo esc_attr($s['reg_max_per_order']); ?>" class="small-text"></td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Booking form', 'eventora'); ?></th>
                            <td>
                                <label for="eventora-reg-phone"><?php esc_html_e('Phone number', 'eventora'); ?></label>
                                <select id="eventora-reg-phone" name="<?php echo esc_attr($name); ?>[reg_phone]">
                                    <option value="off" <?php selected($s['reg_phone'], 'off'); ?>><?php esc_html_e('Do not ask', 'eventora'); ?></option>
                                    <option value="optional" <?php selected($s['reg_phone'], 'optional'); ?>><?php esc_html_e('Optional', 'eventora'); ?></option>
                                    <option value="required" <?php selected($s['reg_phone'], 'required'); ?>><?php esc_html_e('Required', 'eventora'); ?></option>
                                </select><br><br>
                                <?php self::checkbox('reg_optin', __('Show a “Send me news about future events” checkbox (the answer is in the CSV export)', 'eventora'), $s); ?>
                                <label for="eventora-terms"><?php esc_html_e('Terms page to accept', 'eventora'); ?></label>
                                <select id="eventora-terms" name="<?php echo esc_attr($name); ?>[reg_terms_page]">
                                    <option value="0"><?php esc_html_e('— None —', 'eventora'); ?></option>
                                    <?php foreach ($pages as $page) : ?>
                                        <option value="<?php echo esc_attr($page->ID); ?>" <?php selected((int) $s['reg_terms_page'], $page->ID); ?>><?php echo esc_html($page->post_title ? $page->post_title : '#' . $page->ID); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Check-in app', 'eventora'); ?></th>
                            <td>
                                <a href="<?php echo esc_url(Eventora_Checkin::url()); ?>" target="_blank"><?php echo esc_html(Eventora_Checkin::url()); ?></a>
                                <p class="description"><?php esc_html_e('Open this address on a phone (logged in as the event author or an editor). Scanning a ticket QR code with any phone camera also opens it.', 'eventora'); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="eventora-tab" id="eventora-tab-attendees">
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row"><?php esc_html_e('Tickets', 'eventora'); ?></th>
                            <td><?php self::checkbox('mk_tickets_email', __('Email the tickets with QR codes when a booking is confirmed', 'eventora'), $s); ?></td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Reminder before the event', 'eventora'); ?></th>
                            <td>
                                <label><?php esc_html_e('Send', 'eventora'); ?> <input type="number" min="0" max="720" name="<?php echo esc_attr($name); ?>[mk_reminder_hours]" value="<?php echo esc_attr($s['mk_reminder_hours']); ?>" class="small-text"> <?php esc_html_e('hours before the start (0 = off)', 'eventora'); ?></label>
                                <p><input type="text" class="large-text" name="<?php echo esc_attr($name); ?>[mk_reminder_subject]" value="<?php echo esc_attr($s['mk_reminder_subject']); ?>" aria-label="<?php esc_attr_e('Reminder subject', 'eventora'); ?>"></p>
                                <textarea class="large-text" rows="7" name="<?php echo esc_attr($name); ?>[mk_reminder_text]" aria-label="<?php esc_attr_e('Reminder text', 'eventora'); ?>"><?php echo esc_textarea($s['mk_reminder_text']); ?></textarea>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Follow-up after the event', 'eventora'); ?></th>
                            <td>
                                <label><?php esc_html_e('Send', 'eventora'); ?> <input type="number" min="0" max="720" name="<?php echo esc_attr($name); ?>[mk_followup_hours]" value="<?php echo esc_attr($s['mk_followup_hours']); ?>" class="small-text"> <?php esc_html_e('hours after the end (0 = off)', 'eventora'); ?></label>
                                <?php self::checkbox('mk_followup_checked_in', __('Only to people who checked in', 'eventora'), $s); ?>
                                <p><input type="text" class="large-text" name="<?php echo esc_attr($name); ?>[mk_followup_subject]" value="<?php echo esc_attr($s['mk_followup_subject']); ?>" aria-label="<?php esc_attr_e('Follow-up subject', 'eventora'); ?>"></p>
                                <textarea class="large-text" rows="6" name="<?php echo esc_attr($name); ?>[mk_followup_text]" aria-label="<?php esc_attr_e('Follow-up text', 'eventora'); ?>"><?php echo esc_textarea($s['mk_followup_text']); ?></textarea>
                                <p class="description"><?php echo esc_html__('You can use:', 'eventora') . ' {name} {event} {date} {place} {event_url} {tickets_url} {events_url} {join_url} {survey_url} {certificate_url} {site}'; ?></p>
                                <p class="description"><?php esc_html_e('To email the attendees of one event right away, open Events → Attendees and pick the event.', 'eventora'); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="eventora-tab" id="eventora-tab-emails">
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row"><?php esc_html_e('Notify the site owner', 'eventora'); ?></th>
                            <td>
                                <?php self::checkbox('email_admin_new', __('Email me when a new event is submitted', 'eventora'), $s); ?>
                                <label for="eventora-admin-to"><?php esc_html_e('Send to', 'eventora'); ?></label>
                                <input type="email" id="eventora-admin-to" name="<?php echo esc_attr($name); ?>[email_admin_to]" value="<?php echo esc_attr($s['email_admin_to']); ?>" placeholder="<?php echo esc_attr(get_option('admin_email')); ?>" class="regular-text">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Notify the person who submitted', 'eventora'); ?></th>
                            <td>
                                <?php
                                self::checkbox('email_author_received', __('Confirmation that the event was received', 'eventora'), $s);
                                self::checkbox('email_author_published', __('Message when the event is approved and published', 'eventora'), $s);
                                ?>
                            </td>
                        </tr>
                    </table>
                </div>

                <?php self::appearance_tab($s, $name); ?>

                <?php self::maps_tab($s, $name); ?>

                <?php self::extras_tab($s, $name); ?>

                <?php self::payouts_tab($s, $name); ?>

                <div class="eventora-tab" id="eventora-tab-cleanup">
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row"><?php esc_html_e('Events that have ended', 'eventora'); ?></th>
                            <td>
                                <select name="<?php echo esc_attr($name); ?>[finished_action]">
                                    <option value="none" <?php selected($s['finished_action'], 'none'); ?>><?php esc_html_e('Keep them published', 'eventora'); ?></option>
                                    <option value="draft" <?php selected($s['finished_action'], 'draft'); ?>><?php esc_html_e('Move them to drafts', 'eventora'); ?></option>
                                    <option value="trash" <?php selected($s['finished_action'], 'trash'); ?>><?php esc_html_e('Move them to the trash', 'eventora'); ?></option>
                                </select>
                                <?php esc_html_e('after', 'eventora'); ?>
                                <input type="number" min="0" max="3650" name="<?php echo esc_attr($name); ?>[finished_after_days]" value="<?php echo esc_attr($s['finished_after_days']); ?>" class="small-text">
                                <?php esc_html_e('days', 'eventora'); ?>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Uninstall', 'eventora'); ?></th>
                            <td><?php self::checkbox('delete_on_uninstall', __('Delete all events, organizers, venues and settings when the plugin is deleted', 'eventora'), $s); ?></td>
                        </tr>
                    </table>
                </div>

                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }

    /**
     * Print a settings checkbox.
     *
     * @param string $key   Key.
     * @param string $label Label.
     * @param array  $s     Settings.
     * @return void
     */
    private static function checkbox($key, $label, $s)
    {
        printf(
            '<label><input type="checkbox" name="%1$s[%2$s]" value="1" %3$s> %4$s</label><br>',
            esc_attr(self::OPTION),
            esc_attr($key),
            checked(!empty($s[$key]), true, false),
            esc_html($label)
        );
    }
}
