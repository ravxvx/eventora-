<?php
/**
 * Front-end submission and edit forms.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Forms
{
    /**
     * State of the form handled in this request.
     *
     * @var array
     */
    private static $state = [];

    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_action('template_redirect', [__CLASS__, 'handle'], 5);
    }

    /**
     * Can the current visitor submit? True, or a message explaining why not.
     *
     * @return true|string
     */
    public static function can_submit()
    {
        $access = eventora_setting('submission_access', 'register');
        if (current_user_can('edit_others_posts')) {
            return true;
        }
        if ('off' === $access) {
            return __('Event submission is closed.', 'eventora');
        }
        if ('register' === $access) {
            return true;
        }
        if (!is_user_logged_in()) {
            return 'login';
        }
        if ('roles' === $access) {
            $roles = (array) eventora_setting('submission_roles', []);
            $user  = wp_get_current_user();
            if (!array_intersect($roles, (array) $user->roles)) {
                return __('Your account cannot submit events.', 'eventora');
            }
        }
        return true;
    }

    /**
     * Can the current user edit this event, organizer or venue on the front end?
     *
     * @param WP_Post|int $post Post.
     * @return bool
     */
    public static function can_edit($post)
    {
        $post = get_post($post);
        if (!$post || !is_user_logged_in()) {
            return false;
        }
        if (!in_array($post->post_type, [Eventora_Post_Types::EVENT, Eventora_Post_Types::ORGANIZER, Eventora_Post_Types::VENUE], true)) {
            return false;
        }
        if (current_user_can('edit_post', $post->ID) && current_user_can('edit_others_posts')) {
            return true;
        }
        if ((int) $post->post_author !== get_current_user_id()) {
            return false;
        }
        switch ($post->post_status) {
            case 'publish':
                return 'no' !== eventora_setting('edit_published');
            case 'pending':
                return (bool) eventora_setting('edit_pending');
            case 'draft':
            case Eventora_Post_Types::PREVIEW:
                return true;
        }
        return false;
    }

    /**
     * Object name from a post type.
     *
     * @param string $post_type Post type.
     * @return string
     */
    private static function object_of($post_type)
    {
        $map = [
            Eventora_Post_Types::EVENT     => 'event',
            Eventora_Post_Types::ORGANIZER => 'organizer',
            Eventora_Post_Types::VENUE     => 'venue',
        ];
        return $map[$post_type] ?? '';
    }

    /**
     * Post type of an object.
     *
     * @param string $object Object.
     * @return string
     */
    private static function type_of($object)
    {
        $map = [
            'event'     => Eventora_Post_Types::EVENT,
            'organizer' => Eventora_Post_Types::ORGANIZER,
            'venue'     => Eventora_Post_Types::VENUE,
        ];
        return $map[$object] ?? '';
    }

    /**
     * Process a posted form before the page is output.
     *
     * @return void
     */
    public static function handle()
    {
        if (empty($_POST['eventora_form']) || empty($_POST['eventora_nonce'])) {
            return;
        }
        $object = sanitize_key(wp_unslash($_POST['eventora_form']));
        if (!in_array($object, ['event', 'organizer', 'venue'], true)) {
            return;
        }
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['eventora_nonce'])), 'eventora_form_' . $object)) {
            self::$state = [
                'object' => $object,
                'errors' => new WP_Error('nonce', __('Your session expired. Please submit the form again.', 'eventora')),
            ];
            return;
        }

        $data  = wp_unslash($_POST);
        $files = $_FILES; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- files are checked in Eventora_Fields::check_image().
        $step  = isset($data['eventora_step']) ? sanitize_key($data['eventora_step']) : 'save';

        // Simple spam trap.
        if (!empty($data['eventora_website_hp'])) {
            self::$state = [
                'object' => $object,
                'errors' => new WP_Error('spam', __('Your submission could not be saved.', 'eventora')),
            ];
            return;
        }

        $post_id = isset($data['eventora_post_id']) ? absint($data['eventora_post_id']) : 0;
        if ($post_id) {
            $post = get_post($post_id);
            if (!$post || self::type_of($object) !== $post->post_type || !self::can_edit($post)) {
                self::$state = [
                    'object' => $object,
                    'errors' => new WP_Error('edit', __('You cannot edit this item.', 'eventora')),
                ];
                return;
            }
        } else {
            $allowed = self::can_submit();
            if (true !== $allowed) {
                self::$state = [
                    'object' => $object,
                    'errors' => new WP_Error('access', 'login' === $allowed ? __('Please log in to submit.', 'eventora') : $allowed),
                ];
                return;
            }
        }

        if ('event' === $object && 'edit' === $step) {
            // Back from the preview to the form.
            self::$state = [
                'object'  => 'event',
                'step'    => 'form',
                'post_id' => $post_id,
            ];
            return;
        }
        if ('event' === $object && 'submit' === $step) {
            self::finish_event($post_id);
            return;
        }

        self::save($object, $post_id, $data, $files, $step);
    }

    /**
     * Validate and save a form.
     *
     * @param string $object  event|organizer|venue.
     * @param int    $post_id Existing post or 0.
     * @param array  $data    Unslashed POST data.
     * @param array  $files   Uploaded files.
     * @param string $step    preview|save.
     * @return void
     */
    private static function save($object, $post_id, $data, $files, $step)
    {
        $fields  = Eventora_Fields::get($object);
        $current = Eventora_Fields::values($object, $post_id, $fields);
        list($values, $errors) = Eventora_Fields::collect($fields, $data, $files, $current);

        // Guests create an account while submitting.
        $creating_user = !is_user_logged_in();
        if ($creating_user) {
            $email = isset($data['eventora_account_email']) ? sanitize_email($data['eventora_account_email']) : '';
            if (!is_email($email)) {
                $errors->add('eventora_account_email', __('Please enter your email address so you can manage your event later.', 'eventora'));
            } elseif (email_exists($email)) {
                $errors->add('eventora_account_email', __('An account with this email already exists. Please log in first.', 'eventora'));
            }
        }

        if ('event' === $object) {
            $new_org = isset($data['event_organizer_new']) ? sanitize_text_field($data['event_organizer_new']) : '';
            $new_ven = isset($data['event_venue_new']) ? sanitize_text_field($data['event_venue_new']) : '';
            if (!empty($fields['event_organizers']['required']) && empty($values['event_organizers']) && '' === $new_org) {
                /* translators: %s: field label */
                $errors->add('event_organizers', sprintf(__('%s is required.', 'eventora'), $fields['event_organizers']['label']));
            }
            if (!empty($fields['event_venue']['required']) && empty($values['event_venue']) && '' === $new_ven && 'online' !== ($values['event_attendance'] ?? '')) {
                /* translators: %s: field label */
                $errors->add('event_venue', sprintf(__('%s is required.', 'eventora'), $fields['event_venue']['label']));
            }
        }

        if ($errors->has_errors()) {
            if (isset($values['event_banner']) && 'upload' === $values['event_banner']) {
                $values['event_banner'] = $current['event_banner'] ?? 0;
            }
            self::$state = [
                'object'  => $object,
                'step'    => 'form',
                'post_id' => $post_id,
                'values'  => $values + ['eventora_account_email' => $data['eventora_account_email'] ?? ''],
                'errors'  => $errors,
            ];
            return;
        }

        if ($creating_user) {
            $user_id = self::create_user(sanitize_email($data['eventora_account_email']));
            if (is_wp_error($user_id)) {
                self::$state = [
                    'object'  => $object,
                    'step'    => 'form',
                    'post_id' => $post_id,
                    'values'  => $values,
                    'errors'  => $user_id,
                ];
                return;
            }
        }

        $title_key   = $object . ('event' === $object ? '_title' : '_name');
        $content_key = $object . '_description';
        $postarr     = [
            'post_type'    => self::type_of($object),
            'post_title'   => $values[$title_key] ?? '',
            'post_content' => $values[$content_key] ?? '',
        ];

        $existing = $post_id ? get_post($post_id) : null;
        if ($existing) {
            $postarr['ID'] = $post_id;
            if ('publish' === $existing->post_status && 'pending' === eventora_setting('edit_published') && !current_user_can('publish_posts')) {
                $postarr['post_status'] = 'pending';
            }
            if ('event' === $object && Eventora_Post_Types::PREVIEW === $existing->post_status) {
                $postarr['post_status'] = Eventora_Post_Types::PREVIEW;
            }
            $saved = wp_update_post(wp_slash($postarr), true);
        } else {
            $postarr['post_author'] = get_current_user_id();
            $postarr['post_status'] = ('event' === $object) ? Eventora_Post_Types::PREVIEW : self::new_status();
            $saved                  = wp_insert_post(wp_slash($postarr), true);
        }
        if (is_wp_error($saved) || !$saved) {
            self::$state = [
                'object'  => $object,
                'step'    => 'form',
                'post_id' => $post_id,
                'values'  => $values,
                'errors'  => is_wp_error($saved) ? $saved : new WP_Error('save', __('Could not save. Please try again.', 'eventora')),
            ];
            return;
        }
        $post_id = (int) $saved;

        if ('event' === $object) {
            $values = self::attach_new_people($values, $data, $fields);
        }
        Eventora_Fields::save($post_id, $fields, $values, $files);

        if ('event' === $object && Eventora_Post_Types::PREVIEW === get_post_status($post_id)) {
            self::$state = [
                'object'  => 'event',
                'step'    => 'preview',
                'post_id' => $post_id,
            ];
            return;
        }

        if (!$existing) {
            Eventora_Emails::submitted($post_id);
        }
        do_action('eventora_frontend_saved', $post_id, $object, (bool) $existing);
        self::redirect_done($post_id, $existing ? 'updated' : 'submitted');
    }

    /**
     * Status of new items: pending (moderation) or publish.
     *
     * @return string
     */
    private static function new_status()
    {
        return (eventora_setting('requires_approval') && !current_user_can('publish_posts')) ? 'pending' : 'publish';
    }

    /**
     * Create organizer / venue posts typed into the event form.
     *
     * @param array $values Event values.
     * @param array $data   POST data.
     * @param array $fields Event fields.
     * @return array
     */
    private static function attach_new_people($values, $data, $fields)
    {
        $status = self::new_status();
        if (isset($fields['event_organizers']) && eventora_setting('allow_new_organizers')) {
            $name = isset($data['event_organizer_new']) ? sanitize_text_field($data['event_organizer_new']) : '';
            if ('' !== $name) {
                $org = wp_insert_post(
                    wp_slash(
                        [
                            'post_type'   => Eventora_Post_Types::ORGANIZER,
                            'post_title'  => $name,
                            'post_status' => $status,
                            'post_author' => get_current_user_id(),
                        ]
                    )
                );
                if ($org && !is_wp_error($org)) {
                    $email = isset($data['event_organizer_new_email']) ? sanitize_email($data['event_organizer_new_email']) : '';
                    $url   = isset($data['event_organizer_new_url']) ? esc_url_raw($data['event_organizer_new_url'], ['http', 'https']) : '';
                    if (is_email($email)) {
                        update_post_meta($org, '_eventora_email', $email);
                    }
                    if ($url) {
                        update_post_meta($org, '_eventora_website', $url);
                    }
                    $values['event_organizers']   = (array) ($values['event_organizers'] ?? []);
                    $values['event_organizers'][] = (int) $org;
                }
            }
        }
        if (isset($fields['event_venue']) && eventora_setting('allow_new_venues')) {
            $name = isset($data['event_venue_new']) ? sanitize_text_field($data['event_venue_new']) : '';
            if ('' !== $name) {
                $venue = wp_insert_post(
                    wp_slash(
                        [
                            'post_type'   => Eventora_Post_Types::VENUE,
                            'post_title'  => $name,
                            'post_status' => $status,
                            'post_author' => get_current_user_id(),
                        ]
                    )
                );
                if ($venue && !is_wp_error($venue)) {
                    $map = [
                        'event_location' => '_eventora_address',
                        'event_city'     => '_eventora_city',
                        'event_postcode' => '_eventora_postcode',
                        'event_country'  => '_eventora_country',
                    ];
                    foreach ($map as $key => $meta) {
                        if (!empty($values[$key])) {
                            update_post_meta($venue, $meta, $values[$key]);
                            // The address now lives on the venue.
                            $values[$key] = '';
                        }
                    }
                    $values['event_venue'] = (int) $venue;
                }
            }
        }
        return $values;
    }

    /**
     * Preview confirmed: submit for approval or publish.
     *
     * @param int $post_id Event in preview.
     * @return void
     */
    private static function finish_event($post_id)
    {
        $post = $post_id ? get_post($post_id) : null;
        if (!$post || Eventora_Post_Types::PREVIEW !== $post->post_status) {
            self::$state = [
                'object' => 'event',
                'errors' => new WP_Error('preview', __('This event was already submitted.', 'eventora')),
            ];
            return;
        }
        $status = self::new_status();
        wp_update_post(
            [
                'ID'          => $post_id,
                'post_status' => $status,
            ]
        );
        Eventora_Emails::submitted($post_id);
        do_action('eventora_frontend_saved', $post_id, 'event', false);
        self::redirect_done($post_id, 'submitted');
    }

    /**
     * Redirect after a successful save (so a refresh does not resubmit).
     *
     * @param int    $post_id Post.
     * @param string $what    submitted|updated.
     * @return void
     */
    private static function redirect_done($post_id, $what)
    {
        $url = remove_query_arg(['eventora_edit', 'eventora_done', 'eventora_what', 'eventora_new']);
        $url = add_query_arg(
            [
                'eventora_done' => $post_id,
                'eventora_what' => $what,
            ],
            $url
        );
        wp_safe_redirect($url);
        exit;
    }

    /**
     * Register a new account from the submission form.
     *
     * @param string $email Email.
     * @return int|WP_Error
     */
    private static function create_user($email)
    {
        if ('register' !== eventora_setting('submission_access')) {
            return new WP_Error('register', __('Please log in to submit.', 'eventora'));
        }
        $base     = sanitize_user(current(explode('@', $email)), true);
        $base     = $base ? $base : 'user';
        $username = $base;
        $i        = 1;
        while (username_exists($username)) {
            $username = $base . (++$i);
        }
        $user_id = wp_insert_user(
            [
                'user_login' => $username,
                'user_email' => $email,
                'user_pass'  => wp_generate_password(20, true, true),
                'role'       => (string) eventora_setting('new_user_role', 'subscriber'),
            ]
        );
        if (is_wp_error($user_id)) {
            return $user_id;
        }
        // Lets the user set a password from their inbox.
        wp_new_user_notification($user_id, null, 'both');
        // Make the new login cookie visible to this request too, so nonces
        // created on the preview page match the next request.
        add_action(
            'set_logged_in_cookie',
            static function ($cookie) {
                $_COOKIE[LOGGED_IN_COOKIE] = $cookie;
            }
        );
        wp_set_current_user($user_id);
        wp_set_auth_cookie($user_id, true, is_ssl());
        do_action('eventora_user_registered', $user_id);
        return $user_id;
    }

    /**
     * The event submission shortcode.
     *
     * @return string
     */
    public static function event_form()
    {
        $state = (isset(self::$state['object']) && 'event' === self::$state['object']) ? self::$state : [];

        $done = self::done_message(Eventora_Post_Types::EVENT);
        if ($done) {
            return $done;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only selects which form to show; saving checks a nonce.
        $edit_id = isset($_GET['eventora_edit']) ? absint($_GET['eventora_edit']) : 0;
        $post_id = isset($state['post_id']) ? (int) $state['post_id'] : $edit_id;

        if ($post_id) {
            $post = get_post($post_id);
            if (!$post || Eventora_Post_Types::EVENT !== $post->post_type || !self::can_edit($post)) {
                return self::notice(__('You cannot edit this event.', 'eventora'), 'error');
            }
        } else {
            $allowed = self::can_submit();
            if (true !== $allowed) {
                return 'login' === $allowed ? self::login_prompt(__('Please log in to submit an event.', 'eventora')) : self::notice($allowed, 'info');
            }
        }

        if (isset($state['step']) && 'preview' === $state['step']) {
            return eventora_template_html(
                'submit-preview',
                [
                    'event' => eventora_event($post_id),
                    'nonce' => wp_create_nonce('eventora_form_event'),
                ]
            );
        }

        return self::form_html('event', $post_id, $state);
    }

    /**
     * Organizer or venue form.
     *
     * @param string $object organizer|venue.
     * @return string
     */
    public static function simple_form($object)
    {
        $state = (isset(self::$state['object']) && $object === self::$state['object']) ? self::$state : [];
        $done  = self::done_message(self::type_of($object));
        if ($done) {
            return $done;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only selects which form to show.
        $edit_id = isset($_GET['eventora_edit']) ? absint($_GET['eventora_edit']) : 0;
        $post_id = isset($state['post_id']) ? (int) $state['post_id'] : $edit_id;
        if ($post_id && get_post_type($post_id) !== self::type_of($object)) {
            $post_id = 0;
        }
        if ($post_id) {
            if (!self::can_edit($post_id)) {
                return self::notice(__('You cannot edit this item.', 'eventora'), 'error');
            }
        } else {
            $allowed = self::can_submit();
            if (true !== $allowed) {
                return 'login' === $allowed ? self::login_prompt(__('Please log in first.', 'eventora')) : self::notice($allowed, 'info');
            }
        }
        return self::form_html($object, $post_id, $state);
    }

    /**
     * Form markup.
     *
     * @param string $object  Object.
     * @param int    $post_id Post being edited.
     * @param array  $state   Form state.
     * @return string
     */
    private static function form_html($object, $post_id, $state)
    {
        $fields = Eventora_Fields::get($object);
        $values = $state['values'] ?? Eventora_Fields::values($object, $post_id, $fields);
        $errors = $state['errors'] ?? null;

        $sections = [];
        if ('event' === $object) {
            foreach (Eventora_Fields::event_sections() as $key => $label) {
                $sections[$key] = [
                    'label'  => $label,
                    'fields' => [],
                ];
            }
            foreach ($fields as $key => $field) {
                $section = isset($sections[$field['section']]) ? $field['section'] : 'extra';
                $sections[$section]['fields'][$key] = $field;
            }
            $sections = array_filter(
                $sections,
                static function ($s) {
                    return !empty($s['fields']);
                }
            );
        } else {
            $sections['main'] = [
                'label'  => '',
                'fields' => $fields,
            ];
        }

        $is_preview = $post_id && Eventora_Post_Types::PREVIEW === get_post_status($post_id);
        if ('event' === $object && (!$post_id || $is_preview)) {
            $button = __('Preview event', 'eventora');
            $step   = 'preview';
        } elseif ($post_id) {
            $button = __('Save changes', 'eventora');
            $step   = 'save';
        } else {
            $button = 'organizer' === $object ? __('Add organizer', 'eventora') : __('Add venue', 'eventora');
            $step   = 'save';
        }

        return eventora_template_html(
            'submit-form',
            [
                'object'   => $object,
                'post_id'  => $post_id,
                'sections' => $sections,
                'values'   => $values,
                'errors'   => $errors,
                'button'   => $button,
                'step'     => $step,
                'guest'    => !is_user_logged_in(),
                'email'    => $values['eventora_account_email'] ?? '',
            ]
        );
    }

    /**
     * Message after a redirect from a successful save.
     *
     * @param string $post_type Expected post type.
     * @return string
     */
    private static function done_message($post_type)
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only; the post must belong to the user.
        if (empty($_GET['eventora_done'])) {
            return '';
        }
        $post = get_post(absint($_GET['eventora_done']));
        $what = isset($_GET['eventora_what']) ? sanitize_key(wp_unslash($_GET['eventora_what'])) : 'submitted';
        // phpcs:enable
        if (!$post || $post_type !== $post->post_type || (int) $post->post_author !== get_current_user_id()) {
            return '';
        }
        return eventora_template_html(
            'submit-done',
            [
                'post' => $post,
                'what' => $what,
            ]
        );
    }

    /**
     * Notice box.
     *
     * @param string $text Text.
     * @param string $type info|error|success.
     * @return string
     */
    public static function notice($text, $type = 'info')
    {
        return '<div class="eventora"><p class="eventora-message eventora-message--' . esc_attr($type) . '">' . esc_html($text) . '</p></div>';
    }

    /**
     * Login prompt.
     *
     * @param string $text Text.
     * @return string
     */
    public static function login_prompt($text)
    {
        $html  = '<div class="eventora eventora-login"><p class="eventora-message eventora-message--info">' . esc_html($text) . '</p>';
        $html .= '<p><a class="eventora-button eventora-button--primary" href="' . esc_url(wp_login_url(get_permalink())) . '">' . esc_html__('Log in', 'eventora') . '</a>';
        if (get_option('users_can_register')) {
            $html .= ' <a class="eventora-button" href="' . esc_url(wp_registration_url()) . '">' . esc_html__('Create an account', 'eventora') . '</a>';
        }
        $html .= '</p></div>';
        return $html;
    }
}
