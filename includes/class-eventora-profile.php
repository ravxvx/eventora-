<?php
/**
 * "My profile" tab in the user dashboard: photo, name, contact details,
 * short bio and password.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Profile
{
    /** @var WP_Error|null */
    private static $errors = null;

    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_action('template_redirect', [__CLASS__, 'save'], 6);
        add_filter('pre_get_avatar_data', [__CLASS__, 'avatar'], 10, 2);
    }

    /**
     * Use the uploaded photo as the avatar everywhere.
     *
     * @param array $args        Avatar args.
     * @param mixed $id_or_email User, ID, email, comment or post.
     * @return array
     */
    public static function avatar($args, $id_or_email)
    {
        $user_id = 0;
        if (is_numeric($id_or_email)) {
            $user_id = (int) $id_or_email;
        } elseif ($id_or_email instanceof WP_User) {
            $user_id = (int) $id_or_email->ID;
        } elseif ($id_or_email instanceof WP_Post) {
            $user_id = (int) $id_or_email->post_author;
        } elseif ($id_or_email instanceof WP_Comment) {
            $user_id = (int) $id_or_email->user_id;
        } elseif (is_string($id_or_email) && is_email($id_or_email)) {
            $user    = get_user_by('email', $id_or_email);
            $user_id = $user ? (int) $user->ID : 0;
        }
        $photo = $user_id ? (int) get_user_meta($user_id, 'eventora_avatar', true) : 0;
        if ($photo) {
            $size = isset($args['size']) ? (int) $args['size'] : 96;
            $src  = wp_get_attachment_image_src($photo, [$size * 2, $size * 2]);
            if ($src) {
                $args['url']          = $src[0];
                $args['found_avatar'] = true;
            }
        }
        return $args;
    }

    /**
     * Save the profile form.
     *
     * @return void
     */
    public static function save()
    {
        if (!is_user_logged_in() || !isset($_POST['eventora_profile'])) {
            return;
        }
        $nonce = isset($_POST['_eventora_profile_nonce']) ? sanitize_text_field(wp_unslash($_POST['_eventora_profile_nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'eventora_profile')) {
            return;
        }
        $user   = wp_get_current_user();
        $errors = new WP_Error();
        $email  = isset($_POST['eventora_p_email']) ? sanitize_email(wp_unslash($_POST['eventora_p_email'])) : $user->user_email;
        if (!is_email($email)) {
            $errors->add('email', __('Please enter a valid email address.', 'eventora'));
        } elseif (strtolower($email) !== strtolower($user->user_email) && email_exists($email)) {
            $errors->add('email', __('This email address is already used by another account.', 'eventora'));
        }
        $data = [
            'ID'           => $user->ID,
            'first_name'   => isset($_POST['eventora_p_first']) ? sanitize_text_field(wp_unslash($_POST['eventora_p_first'])) : '',
            'last_name'    => isset($_POST['eventora_p_last']) ? sanitize_text_field(wp_unslash($_POST['eventora_p_last'])) : '',
            'display_name' => isset($_POST['eventora_p_display']) ? sanitize_text_field(wp_unslash($_POST['eventora_p_display'])) : $user->display_name,
            'description'  => isset($_POST['eventora_p_bio']) ? sanitize_textarea_field(wp_unslash($_POST['eventora_p_bio'])) : '',
            'user_url'     => isset($_POST['eventora_p_url']) ? esc_url_raw(wp_unslash($_POST['eventora_p_url'])) : '',
            'user_email'   => $email,
        ];
        if ('' === trim($data['display_name'])) {
            $data['display_name'] = trim($data['first_name'] . ' ' . $data['last_name']);
            if ('' === $data['display_name']) {
                $data['display_name'] = $user->user_login;
            }
        }
        $new  = isset($_POST['eventora_p_pass1']) ? (string) wp_unslash($_POST['eventora_p_pass1']) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passwords are not sanitized.
        $new2 = isset($_POST['eventora_p_pass2']) ? (string) wp_unslash($_POST['eventora_p_pass2']) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passwords are not sanitized.
        $old  = isset($_POST['eventora_p_pass0']) ? (string) wp_unslash($_POST['eventora_p_pass0']) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passwords are not sanitized.
        if ('' !== $new) {
            if (!wp_check_password($old, $user->user_pass, $user->ID)) {
                $errors->add('pass', __('Your current password is not correct.', 'eventora'));
            } elseif ($new !== $new2) {
                $errors->add('pass', __('The new passwords do not match.', 'eventora'));
            } elseif (strlen($new) < 8) {
                $errors->add('pass', __('Please use at least 8 characters for the new password.', 'eventora'));
            } else {
                $data['user_pass'] = $new;
            }
        }
        // Photo.
        if (!empty($_FILES['eventora_p_avatar']['name'])) {
            $file = $_FILES['eventora_p_avatar']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked by media_handle_upload().
            $max  = max(1, (int) eventora_setting('max_upload_mb', 2)) * MB_IN_BYTES;
            $type = wp_check_filetype((string) ($file['name'] ?? ''));
            if ((int) ($file['size'] ?? 0) > $max) {
                $errors->add('avatar', __('The photo is too large.', 'eventora'));
            } elseif (!in_array($type['ext'], ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
                $errors->add('avatar', __('Please upload a JPG, PNG, WebP or GIF image.', 'eventora'));
            } else {
                require_once ABSPATH . 'wp-admin/includes/file.php';
                require_once ABSPATH . 'wp-admin/includes/media.php';
                require_once ABSPATH . 'wp-admin/includes/image.php';
                $id = media_handle_upload('eventora_p_avatar', 0, [], ['test_form' => false]);
                if (is_wp_error($id)) {
                    $errors->add('avatar', $id->get_error_message());
                } else {
                    $prev = (int) get_user_meta($user->ID, 'eventora_avatar', true);
                    update_user_meta($user->ID, 'eventora_avatar', (int) $id);
                    if ($prev && (int) get_post_field('post_author', $prev) === (int) $user->ID) {
                        wp_delete_attachment($prev, true);
                    }
                }
            }
        } elseif (!empty($_POST['eventora_p_avatar_remove'])) {
            $prev = (int) get_user_meta($user->ID, 'eventora_avatar', true);
            delete_user_meta($user->ID, 'eventora_avatar');
            if ($prev && (int) get_post_field('post_author', $prev) === (int) $user->ID) {
                wp_delete_attachment($prev, true);
            }
        }
        if ($errors->has_errors()) {
            self::$errors = $errors;
            return;
        }
        $result = wp_update_user($data);
        if (is_wp_error($result)) {
            self::$errors = $result;
            return;
        }
        update_user_meta($user->ID, 'eventora_phone', isset($_POST['eventora_p_phone']) ? sanitize_text_field(wp_unslash($_POST['eventora_p_phone'])) : '');
        update_user_meta($user->ID, 'eventora_city', isset($_POST['eventora_p_city']) ? sanitize_text_field(wp_unslash($_POST['eventora_p_city'])) : '');
        if (isset($data['user_pass'])) {
            wp_set_auth_cookie($user->ID, true);
        }
        wp_safe_redirect(add_query_arg(['eventora_tab' => 'profile', 'eventora_saved' => 1], remove_query_arg(['eventora_saved'])));
        exit;
    }

    /**
     * Numbers for the profile header.
     *
     * @param int $user_id User.
     * @return array attended, upcoming, events.
     */
    public static function stats($user_id)
    {
        $bookings = Eventora_Registration::my_bookings();
        $attended = 0;
        foreach ($bookings['past'] as $b) {
            if ($b['live']) {
                $attended++;
            }
        }
        $events = count_user_posts($user_id, Eventora_Post_Types::EVENT, true);
        return [
            'attended' => $attended,
            'upcoming' => count($bookings['upcoming']),
            'events'   => (int) $events,
        ];
    }

    /**
     * The profile tab.
     *
     * @return string
     */
    public static function html()
    {
        $user  = wp_get_current_user();
        $stats = self::stats($user->ID);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- status message only.
        $saved = !empty($_GET['eventora_saved']);
        $photo = (int) get_user_meta($user->ID, 'eventora_avatar', true);
        $orgs  = get_posts(
            [
                'post_type'      => Eventora_Post_Types::ORGANIZER,
                'post_status'    => 'publish',
                'author'         => $user->ID,
                'posts_per_page' => 5,
                'no_found_rows'  => true,
            ]
        );
        ob_start();
        ?>
        <div class="eventora-profile-tab">
            <?php if ($saved) : ?>
                <p class="eventora-message eventora-message--success" role="status"><?php esc_html_e('Your profile was saved.', 'eventora'); ?></p>
            <?php endif; ?>
            <?php if (self::$errors) : ?>
                <div class="eventora-message eventora-message--error" role="alert"><ul>
                    <?php foreach (self::$errors->get_error_messages() as $msg) : ?>
                        <li><?php echo esc_html($msg); ?></li>
                    <?php endforeach; ?>
                </ul></div>
            <?php endif; ?>
            <div class="eventora-pf-card">
                <?php echo get_avatar($user->ID, 96, '', '', ['class' => 'eventora-pf-card__avatar']); ?>
                <div>
                    <h3 class="eventora-pf-card__name"><?php echo esc_html($user->display_name); ?></h3>
                    <p class="eventora-muted">
                        <?php
                        /* translators: %s: date */
                        echo esc_html(sprintf(__('Member since %s', 'eventora'), wp_date('F Y', strtotime($user->user_registered . ' UTC'))));
                        if ($user->description) {
                            echo ' · ' . esc_html(wp_trim_words($user->description, 14));
                        }
                        ?>
                    </p>
                </div>
                <dl class="eventora-pf-card__stats">
                    <div><dt><?php esc_html_e('Upcoming', 'eventora'); ?></dt><dd><?php echo esc_html(number_format_i18n($stats['upcoming'])); ?></dd></div>
                    <div><dt><?php esc_html_e('Attended', 'eventora'); ?></dt><dd><?php echo esc_html(number_format_i18n($stats['attended'])); ?></dd></div>
                    <?php if ($stats['events']) : ?>
                        <div><dt><?php esc_html_e('Your events', 'eventora'); ?></dt><dd><?php echo esc_html(number_format_i18n($stats['events'])); ?></dd></div>
                    <?php endif; ?>
                </dl>
            </div>

            <form method="post" enctype="multipart/form-data" class="eventora-pf-form">
                <?php wp_nonce_field('eventora_profile', '_eventora_profile_nonce'); ?>
                <input type="hidden" name="eventora_profile" value="1">
                <fieldset class="eventora-pf-section">
                    <legend><?php esc_html_e('Photo', 'eventora'); ?></legend>
                    <div class="eventora-pf-photo">
                        <?php echo get_avatar($user->ID, 64); ?>
                        <div>
                            <input type="file" name="eventora_p_avatar" accept="image/jpeg,image/png,image/webp,image/gif">
                            <?php if ($photo) : ?>
                                <label class="eventora-check"><input type="checkbox" name="eventora_p_avatar_remove" value="1"> <?php esc_html_e('Remove my photo', 'eventora'); ?></label>
                            <?php endif; ?>
                        </div>
                    </div>
                </fieldset>
                <fieldset class="eventora-pf-section">
                    <legend><?php esc_html_e('About you', 'eventora'); ?></legend>
                    <div class="eventora-pf-grid">
                        <p class="eventora-field"><label class="eventora-label" for="eventora-p-first"><?php esc_html_e('First name', 'eventora'); ?></label><input class="eventora-input" id="eventora-p-first" name="eventora_p_first" value="<?php echo esc_attr($user->first_name); ?>" autocomplete="given-name"></p>
                        <p class="eventora-field"><label class="eventora-label" for="eventora-p-last"><?php esc_html_e('Last name', 'eventora'); ?></label><input class="eventora-input" id="eventora-p-last" name="eventora_p_last" value="<?php echo esc_attr($user->last_name); ?>" autocomplete="family-name"></p>
                        <p class="eventora-field"><label class="eventora-label" for="eventora-p-display"><?php esc_html_e('Name shown to others', 'eventora'); ?></label><input class="eventora-input" id="eventora-p-display" name="eventora_p_display" value="<?php echo esc_attr($user->display_name); ?>"></p>
                        <p class="eventora-field"><label class="eventora-label" for="eventora-p-city"><?php esc_html_e('City', 'eventora'); ?></label><input class="eventora-input" id="eventora-p-city" name="eventora_p_city" value="<?php echo esc_attr((string) get_user_meta($user->ID, 'eventora_city', true)); ?>" autocomplete="address-level2"></p>
                    </div>
                    <p class="eventora-field"><label class="eventora-label" for="eventora-p-bio"><?php esc_html_e('Short bio', 'eventora'); ?></label><textarea class="eventora-input" id="eventora-p-bio" name="eventora_p_bio" rows="3"><?php echo esc_textarea($user->description); ?></textarea></p>
                </fieldset>
                <fieldset class="eventora-pf-section">
                    <legend><?php esc_html_e('Contact', 'eventora'); ?></legend>
                    <div class="eventora-pf-grid">
                        <p class="eventora-field"><label class="eventora-label" for="eventora-p-email"><?php esc_html_e('Email', 'eventora'); ?></label><input type="email" class="eventora-input" id="eventora-p-email" name="eventora_p_email" value="<?php echo esc_attr($user->user_email); ?>" required autocomplete="email"></p>
                        <p class="eventora-field"><label class="eventora-label" for="eventora-p-phone"><?php esc_html_e('Phone', 'eventora'); ?></label><input type="tel" class="eventora-input" id="eventora-p-phone" name="eventora_p_phone" value="<?php echo esc_attr((string) get_user_meta($user->ID, 'eventora_phone', true)); ?>" autocomplete="tel"></p>
                        <p class="eventora-field"><label class="eventora-label" for="eventora-p-url"><?php esc_html_e('Website', 'eventora'); ?></label><input type="url" class="eventora-input" id="eventora-p-url" name="eventora_p_url" value="<?php echo esc_attr($user->user_url); ?>" autocomplete="url"></p>
                    </div>
                    <p class="eventora-muted"><?php esc_html_e('Your name, email and phone are filled in for you when you book tickets.', 'eventora'); ?></p>
                </fieldset>
                <fieldset class="eventora-pf-section">
                    <legend><?php esc_html_e('Password', 'eventora'); ?></legend>
                    <div class="eventora-pf-grid">
                        <p class="eventora-field"><label class="eventora-label" for="eventora-p-pass0"><?php esc_html_e('Current password', 'eventora'); ?></label><input type="password" class="eventora-input" id="eventora-p-pass0" name="eventora_p_pass0" autocomplete="current-password"></p>
                        <p class="eventora-field"><label class="eventora-label" for="eventora-p-pass1"><?php esc_html_e('New password', 'eventora'); ?></label><input type="password" class="eventora-input" id="eventora-p-pass1" name="eventora_p_pass1" autocomplete="new-password" minlength="8"></p>
                        <p class="eventora-field"><label class="eventora-label" for="eventora-p-pass2"><?php esc_html_e('Repeat the new password', 'eventora'); ?></label><input type="password" class="eventora-input" id="eventora-p-pass2" name="eventora_p_pass2" autocomplete="new-password" minlength="8"></p>
                    </div>
                    <p class="eventora-muted"><?php esc_html_e('Leave empty to keep your password.', 'eventora'); ?></p>
                </fieldset>
                <?php if ($orgs) : ?>
                    <p class="eventora-muted">
                        <?php esc_html_e('Your public organizer pages:', 'eventora'); ?>
                        <?php foreach ($orgs as $i => $org) : ?>
                            <?php echo $i ? ', ' : ''; ?><a href="<?php echo esc_url(get_permalink($org)); ?>"><?php echo esc_html(get_the_title($org)); ?></a>
                        <?php endforeach; ?>
                    </p>
                <?php endif; ?>
                <p><button type="submit" class="eventora-button eventora-button--primary"><?php esc_html_e('Save profile', 'eventora'); ?></button></p>
            </form>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
