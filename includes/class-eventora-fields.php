<?php
/**
 * Field definitions for events, organizers and venues, shared by the
 * front-end forms, the admin meta boxes and the field editor.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Fields
{
    const OPTION = 'eventora_fields';

    /**
     * Field types that a site owner can use for custom fields.
     *
     * @return array
     */
    public static function custom_types()
    {
        return [
            'text'        => __('Text', 'eventora'),
            'textarea'    => __('Text area', 'eventora'),
            'number'      => __('Number', 'eventora'),
            'email'       => __('Email', 'eventora'),
            'url'         => __('Web address', 'eventora'),
            'tel'         => __('Phone', 'eventora'),
            'date'        => __('Date', 'eventora'),
            'select'      => __('Drop-down', 'eventora'),
            'multiselect' => __('Multiple choice', 'eventora'),
            'checkbox'    => __('Checkbox', 'eventora'),
        ];
    }

    /**
     * Built-in fields.
     *
     * Keys: label, type, required, priority, section, meta (meta key) or
     * store (title|content|thumbnail|taxonomy|venue|organizers), locked
     * (cannot be switched off), admin (shown in the admin meta box).
     *
     * @param string $object event|organizer|venue.
     * @return array
     */
    public static function defaults($object)
    {
        if ('organizer' === $object) {
            $fields = [
                'organizer_name'        => ['label' => __('Organizer name', 'eventora'), 'type' => 'text', 'required' => true, 'store' => 'title', 'locked' => true],
                'organizer_description' => ['label' => __('About the organizer', 'eventora'), 'type' => 'wysiwyg', 'store' => 'content'],
                'organizer_logo'        => ['label' => __('Logo', 'eventora'), 'type' => 'image', 'store' => 'thumbnail'],
                'organizer_email'       => ['label' => __('Email', 'eventora'), 'type' => 'email', 'meta' => '_eventora_email', 'admin' => true],
                'organizer_phone'       => ['label' => __('Phone', 'eventora'), 'type' => 'tel', 'meta' => '_eventora_phone', 'admin' => true],
                'organizer_website'     => ['label' => __('Website', 'eventora'), 'type' => 'url', 'meta' => '_eventora_website', 'admin' => true],
                'organizer_facebook'    => ['label' => __('Facebook', 'eventora'), 'type' => 'url', 'meta' => '_eventora_facebook', 'admin' => true],
                'organizer_instagram'   => ['label' => __('Instagram', 'eventora'), 'type' => 'url', 'meta' => '_eventora_instagram', 'admin' => true],
                'organizer_x'           => ['label' => __('X (Twitter)', 'eventora'), 'type' => 'url', 'meta' => '_eventora_x', 'admin' => true],
                'organizer_linkedin'    => ['label' => __('LinkedIn', 'eventora'), 'type' => 'url', 'meta' => '_eventora_linkedin', 'admin' => true],
                'organizer_youtube'     => ['label' => __('YouTube', 'eventora'), 'type' => 'url', 'meta' => '_eventora_youtube', 'admin' => true],
            ];
        } elseif ('venue' === $object) {
            $fields = [
                'venue_name'        => ['label' => __('Venue name', 'eventora'), 'type' => 'text', 'required' => true, 'store' => 'title', 'locked' => true],
                'venue_description' => ['label' => __('About the venue', 'eventora'), 'type' => 'wysiwyg', 'store' => 'content'],
                'venue_image'       => ['label' => __('Photo', 'eventora'), 'type' => 'image', 'store' => 'thumbnail'],
                'venue_address'     => ['label' => __('Street address', 'eventora'), 'type' => 'text', 'meta' => '_eventora_address', 'admin' => true],
                'venue_city'        => ['label' => __('City', 'eventora'), 'type' => 'text', 'meta' => '_eventora_city', 'admin' => true],
                'venue_postcode'    => ['label' => __('Postcode', 'eventora'), 'type' => 'text', 'meta' => '_eventora_postcode', 'admin' => true],
                'venue_country'     => ['label' => __('Country', 'eventora'), 'type' => 'text', 'meta' => '_eventora_country', 'admin' => true],
                'venue_capacity'    => ['label' => __('Capacity', 'eventora'), 'type' => 'number', 'meta' => '_eventora_capacity', 'admin' => true],
                'venue_website'     => ['label' => __('Website', 'eventora'), 'type' => 'url', 'meta' => '_eventora_website', 'admin' => true],
                'venue_phone'       => ['label' => __('Phone', 'eventora'), 'type' => 'tel', 'meta' => '_eventora_phone', 'admin' => true],
                'venue_facebook'    => ['label' => __('Facebook', 'eventora'), 'type' => 'url', 'meta' => '_eventora_facebook', 'admin' => true],
                'venue_instagram'   => ['label' => __('Instagram', 'eventora'), 'type' => 'url', 'meta' => '_eventora_instagram', 'admin' => true],
            ];
        } else {
            $fields = [
                'event_title'        => ['label' => __('Event title', 'eventora'), 'type' => 'text', 'required' => true, 'store' => 'title', 'locked' => true, 'section' => 'basics'],
                'event_category'     => ['label' => __('Category', 'eventora'), 'type' => 'term-multiselect', 'taxonomy' => Eventora_Post_Types::CATEGORY, 'store' => 'taxonomy', 'section' => 'basics'],
                'event_type'         => ['label' => __('Event type', 'eventora'), 'type' => 'term-select', 'taxonomy' => Eventora_Post_Types::TYPE, 'store' => 'taxonomy', 'section' => 'basics'],
                'event_description'  => ['label' => __('Description', 'eventora'), 'type' => 'wysiwyg', 'required' => true, 'store' => 'content', 'section' => 'basics'],
                'event_banner'       => ['label' => __('Event image', 'eventora'), 'type' => 'image', 'store' => 'thumbnail', 'section' => 'basics', 'description' => __('A wide image works best (for example 1200 × 630 px).', 'eventora')],

                'event_start_date'   => ['label' => __('Start date', 'eventora'), 'type' => 'date', 'required' => true, 'store' => 'datetime', 'locked' => true, 'section' => 'when', 'admin' => true],
                'event_start_time'   => ['label' => __('Start time', 'eventora'), 'type' => 'time', 'store' => 'datetime', 'section' => 'when', 'admin' => true],
                'event_end_date'     => ['label' => __('End date', 'eventora'), 'type' => 'date', 'store' => 'datetime', 'section' => 'when', 'admin' => true, 'description' => __('Leave empty for a one-day event.', 'eventora')],
                'event_end_time'     => ['label' => __('End time', 'eventora'), 'type' => 'time', 'store' => 'datetime', 'section' => 'when', 'admin' => true],
                'event_all_day'      => ['label' => __('All-day event', 'eventora'), 'type' => 'checkbox', 'meta' => '_eventora_all_day', 'section' => 'when', 'admin' => true],
                'event_timezone'     => ['label' => __('Time zone', 'eventora'), 'type' => 'timezone', 'meta' => '_eventora_timezone', 'section' => 'when', 'admin' => true],
                'event_repeat'       => [
                    'label'   => __('Repeats', 'eventora'),
                    'type'    => 'select',
                    'meta'    => '_eventora_repeat',
                    'section' => 'when',
                    'admin'   => true,
                    'default' => 'none',
                    'options' => [
                        'none'    => __('Does not repeat', 'eventora'),
                        'daily'   => __('Daily', 'eventora'),
                        'weekly'  => __('Weekly', 'eventora'),
                        'monthly' => __('Monthly (same day of the month)', 'eventora'),
                    ],
                ],
                'event_repeat_interval' => ['label' => __('Repeat every', 'eventora'), 'type' => 'number', 'meta' => '_eventora_repeat_interval', 'section' => 'when', 'admin' => true, 'step' => '1', 'placeholder' => '1', 'description' => __('1 = every day / week / month, 2 = every other one, and so on.', 'eventora')],
                'event_repeat_days'  => [
                    'label'       => __('On these days', 'eventora'),
                    'type'        => 'multiselect',
                    'meta'        => '_eventora_repeat_days',
                    'section'     => 'when',
                    'admin'       => true,
                    'options'     => [
                        '1' => __('Mon', 'eventora'),
                        '2' => __('Tue', 'eventora'),
                        '3' => __('Wed', 'eventora'),
                        '4' => __('Thu', 'eventora'),
                        '5' => __('Fri', 'eventora'),
                        '6' => __('Sat', 'eventora'),
                        '7' => __('Sun', 'eventora'),
                    ],
                    'description' => __('Weekly only. Leave empty to use the weekday of the start date.', 'eventora'),
                ],
                'event_repeat_until' => ['label' => __('Repeat until', 'eventora'), 'type' => 'date', 'meta' => '_eventora_repeat_until', 'section' => 'when', 'admin' => true, 'description' => __('Last possible date. Leave empty for six months. Up to 100 dates are created.', 'eventora')],

                'event_attendance'   => [
                    'label'   => __('Where does it take place?', 'eventora'),
                    'type'    => 'select',
                    'meta'    => '_eventora_attendance',
                    'section' => 'where',
                    'admin'   => true,
                    'default' => 'offline',
                    'options' => [
                        'offline' => __('In person', 'eventora'),
                        'online'  => __('Online', 'eventora'),
                        'mixed'   => __('In person and online', 'eventora'),
                    ],
                ],
                'event_online_url'   => ['label' => __('Online event link', 'eventora'), 'type' => 'url', 'meta' => '_eventora_online_url', 'section' => 'where', 'admin' => true, 'description' => __('Zoom, Google Meet, Teams or stream address.', 'eventora')],
                'event_online_private' => ['label' => __('Send the link only to people with a ticket (not shown on the event page)', 'eventora'), 'type' => 'checkbox', 'meta' => '_eventora_online_private', 'section' => 'where', 'admin' => true],
                'event_venue'        => ['label' => __('Venue', 'eventora'), 'type' => 'venue', 'store' => 'venue', 'section' => 'where', 'admin' => true],
                'event_location'     => ['label' => __('Address', 'eventora'), 'type' => 'text', 'meta' => '_eventora_location', 'section' => 'where', 'admin' => true, 'description' => __('Only needed when the event is not at a saved venue.', 'eventora')],
                'event_city'         => ['label' => __('City', 'eventora'), 'type' => 'text', 'meta' => '_eventora_city', 'section' => 'where', 'admin' => true],
                'event_postcode'     => ['label' => __('Postcode', 'eventora'), 'type' => 'text', 'meta' => '_eventora_postcode', 'section' => 'where', 'admin' => true],
                'event_country'      => ['label' => __('Country', 'eventora'), 'type' => 'text', 'meta' => '_eventora_country', 'section' => 'where', 'admin' => true],

                'event_registration' => ['label' => __('Take registrations and sell tickets on this site', 'eventora'), 'type' => 'checkbox', 'meta' => '_eventora_registration', 'section' => 'tickets', 'admin' => true],
                'event_tickets'      => ['label' => __('Ticket types', 'eventora'), 'type' => 'tickets', 'meta' => '_eventora_tickets', 'section' => 'tickets', 'admin' => true, 'description' => __('Price 0 = free ticket. Leave the quantity empty for no limit.', 'eventora')],
                'event_certificate'  => ['label' => __('Offer a PDF certificate of attendance after the event', 'eventora'), 'type' => 'checkbox', 'meta' => '_eventora_certificate', 'section' => 'tickets', 'admin' => true],
                'event_cert_hours'   => ['label' => __('Hours on the certificate', 'eventora'), 'type' => 'text', 'meta' => '_eventora_cert_hours', 'section' => 'tickets', 'admin' => true, 'description' => __('Optional, e.g. 6 or 2.5 (training hours).', 'eventora')],
                'event_capacity'     => ['label' => __('Total places', 'eventora'), 'type' => 'number', 'meta' => '_eventora_capacity', 'section' => 'tickets', 'admin' => true, 'step' => '1', 'description' => __('Limit for all ticket types together. Leave empty for no limit.', 'eventora')],
                'event_ticket_type'  => [
                    'label'   => __('Tickets', 'eventora'),
                    'type'    => 'select',
                    'meta'    => '_eventora_ticket_type',
                    'section' => 'tickets',
                    'admin'   => true,
                    'default' => 'free',
                    'options' => [
                        'free' => __('Free', 'eventora'),
                        'paid' => __('Paid', 'eventora'),
                    ],
                ],
                'event_price'        => ['label' => __('Price', 'eventora'), 'type' => 'number', 'meta' => '_eventora_price', 'section' => 'tickets', 'admin' => true, 'step' => '0.01', 'description' => __('Lowest ticket price, without the currency sign.', 'eventora')],
                'event_ticket_url'   => ['label' => __('Ticket or registration link', 'eventora'), 'type' => 'url', 'meta' => '_eventora_ticket_url', 'section' => 'tickets', 'admin' => true],
                'event_register_email' => ['label' => __('Registration email', 'eventora'), 'type' => 'email', 'meta' => '_eventora_register_email', 'section' => 'tickets', 'admin' => true, 'description' => __('Visitors can email this address to sign up.', 'eventora')],
                'event_deadline'     => ['label' => __('Registration closes on', 'eventora'), 'type' => 'date', 'meta' => '_eventora_deadline', 'section' => 'tickets', 'admin' => true],

                'event_organizers'   => ['label' => __('Organizers', 'eventora'), 'type' => 'organizers', 'store' => 'organizers', 'section' => 'people', 'admin' => true],
                'event_video_url'    => ['label' => __('Video', 'eventora'), 'type' => 'url', 'meta' => '_eventora_video_url', 'section' => 'people', 'admin' => true, 'description' => __('YouTube or Vimeo link, shown on the event page.', 'eventora')],
                'event_status'       => [
                    'label'   => __('Event status', 'eventora'),
                    'type'    => 'select',
                    'meta'    => '_eventora_event_status',
                    'section' => 'people',
                    'admin'   => true,
                    'default' => 'scheduled',
                    'options' => Eventora_Event::statuses(),
                ],
            ];
        }

        $priority = 0;
        foreach ($fields as $key => &$field) {
            $priority += 10;
            $field = array_merge(
                [
                    'key'         => $key,
                    'label'       => $key,
                    'type'        => 'text',
                    'required'    => false,
                    'enabled'     => true,
                    'priority'    => $priority,
                    'placeholder' => '',
                    'description' => '',
                    'options'     => [],
                    'section'     => '',
                    'custom'      => false,
                    'locked'      => false,
                    'admin'       => false,
                    'public'      => false,
                ],
                $field
            );
        }
        unset($field);

        if ('event' === $object && 'event' !== eventora_setting('timezone_mode')) {
            $fields['event_timezone']['enabled'] = false;
            $fields['event_timezone']['locked']  = true;
            $fields['event_timezone']['admin']   = false;
        }
        if ('event' === $object && !eventora_setting('enable_categories')) {
            $fields['event_category']['enabled'] = false;
        }
        if ('event' === $object && !eventora_setting('enable_types')) {
            $fields['event_type']['enabled'] = false;
        }

        return $fields;
    }

    /**
     * Fields with the site owner's changes from the field editor.
     *
     * @param string $object  event|organizer|venue.
     * @param bool   $enabled Only fields that are switched on.
     * @return array
     */
    public static function get($object, $enabled = true)
    {
        $fields = self::defaults($object);
        $saved  = get_option(self::OPTION, []);
        $saved  = (is_array($saved) && isset($saved[$object]) && is_array($saved[$object])) ? $saved[$object] : [];

        foreach ($saved as $key => $override) {
            if (!is_array($override)) {
                continue;
            }
            if (isset($fields[$key])) {
                foreach (['label', 'placeholder', 'description', 'priority', 'required', 'enabled'] as $prop) {
                    if (!array_key_exists($prop, $override)) {
                        continue;
                    }
                    if ('enabled' === $prop && $fields[$key]['locked']) {
                        continue;
                    }
                    if ('required' === $prop && $fields[$key]['locked']) {
                        continue;
                    }
                    $fields[$key][$prop] = $override[$prop];
                }
            } elseif (!empty($override['custom']) && isset(self::custom_types()[$override['type'] ?? ''])) {
                $fields[$key] = array_merge(
                    [
                        'key'         => $key,
                        'label'       => $key,
                        'type'        => 'text',
                        'required'    => false,
                        'enabled'     => true,
                        'priority'    => 500,
                        'placeholder' => '',
                        'description' => '',
                        'options'     => [],
                        'section'     => 'extra',
                        'custom'      => true,
                        'locked'      => false,
                        'admin'       => true,
                        'public'      => true,
                    ],
                    $override,
                    ['key' => $key, 'meta' => '_eventora_cf_' . $key]
                );
            }
        }

        $fields = apply_filters('eventora_fields', $fields, $object);

        if ($enabled) {
            $fields = array_filter(
                $fields,
                static function ($f) {
                    return !empty($f['enabled']);
                }
            );
        }
        uasort(
            $fields,
            static function ($a, $b) {
                return (int) $a['priority'] <=> (int) $b['priority'];
            }
        );
        return $fields;
    }

    /**
     * Section headings of the event form.
     *
     * @return array
     */
    public static function event_sections()
    {
        return [
            'basics'  => __('About the event', 'eventora'),
            'when'    => __('Date and time', 'eventora'),
            'where'   => __('Location', 'eventora'),
            'tickets' => __('Tickets and registration', 'eventora'),
            'people'  => __('Organizers and more', 'eventora'),
            'extra'   => __('More details', 'eventora'),
        ];
    }

    /**
     * Current values of a post's fields.
     *
     * @param string $object Object.
     * @param int    $post_id Post ID (0 for a new one).
     * @param array  $fields Fields.
     * @return array
     */
    public static function values($object, $post_id, $fields)
    {
        $values = [];
        $post   = $post_id ? get_post($post_id) : null;
        foreach ($fields as $key => $field) {
            $store = $field['store'] ?? '';
            $value = $field['default'] ?? '';
            if (!$post) {
                $values[$key] = $value;
                continue;
            }
            switch ($store) {
                case 'title':
                    $value = $post->post_title;
                    break;
                case 'content':
                    $value = $post->post_content;
                    break;
                case 'thumbnail':
                    $value = (int) get_post_thumbnail_id($post);
                    break;
                case 'taxonomy':
                    $ids   = wp_get_object_terms($post_id, $field['taxonomy'], ['fields' => 'ids']);
                    $value = is_wp_error($ids) ? [] : array_map('intval', $ids);
                    break;
                case 'venue':
                    $value = (int) get_post_meta($post_id, '_eventora_venue_id', true);
                    break;
                case 'organizers':
                    $value = array_map('intval', (array) get_post_meta($post_id, '_eventora_organizer_ids', true));
                    $value = array_values(array_filter($value));
                    break;
                case 'datetime':
                    $value = self::datetime_part($post_id, $key);
                    break;
                default:
                    if (!empty($field['meta'])) {
                        $stored = get_post_meta($post_id, $field['meta'], true);
                        if ('' !== $stored && null !== $stored) {
                            $value = $stored;
                        }
                    }
            }
            $values[$key] = $value;
        }
        return $values;
    }

    /**
     * One part of a stored date (start/end date/time).
     *
     * @param int    $post_id Post.
     * @param string $key     Field key.
     * @return string
     */
    private static function datetime_part($post_id, $key)
    {
        $which = (false !== strpos($key, 'start')) ? '_eventora_start' : '_eventora_end';
        $raw   = (string) get_post_meta($post_id, $which, true);
        if ('' === $raw) {
            return '';
        }
        $date = substr($raw, 0, 10);
        $time = substr($raw, 11, 5);
        if (false !== strpos($key, '_date')) {
            return $date;
        }
        return get_post_meta($post_id, '_eventora_all_day', true) ? '' : $time;
    }

    /**
     * Read and validate submitted values.
     *
     * @param array $fields Fields.
     * @param array $source Raw request data (already unslashed).
     * @param array $files  Uploaded files ($_FILES).
     * @param array $current Values the post already has.
     * @return array{0: array, 1: WP_Error}
     */
    public static function collect($fields, $source, $files = [], $current = [])
    {
        $values = [];
        $errors = new WP_Error();

        foreach ($fields as $key => $field) {
            $raw = $source[$key] ?? null;
            switch ($field['type']) {
                case 'wysiwyg':
                    $value = wp_kses_post((string) $raw);
                    break;
                case 'textarea':
                    $value = sanitize_textarea_field((string) $raw);
                    break;
                case 'email':
                    $value = sanitize_email((string) $raw);
                    if ('' !== trim((string) $raw) && !is_email($value)) {
                        /* translators: %s: field label */
                        $errors->add($key, sprintf(__('%s is not a valid email address.', 'eventora'), $field['label']));
                    }
                    break;
                case 'url':
                    $value = esc_url_raw(trim((string) $raw), ['http', 'https']);
                    if ('' !== trim((string) $raw) && '' === $value) {
                        /* translators: %s: field label */
                        $errors->add($key, sprintf(__('%s must be a web address starting with http:// or https://.', 'eventora'), $field['label']));
                    }
                    break;
                case 'number':
                    $value = ('' === trim((string) $raw)) ? '' : (string) (0 + (float) str_replace(',', '.', (string) $raw));
                    break;
                case 'date':
                    $value = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $raw) ? (string) $raw : '';
                    if ('' !== trim((string) $raw) && '' === $value) {
                        /* translators: %s: field label */
                        $errors->add($key, sprintf(__('%s is not a valid date.', 'eventora'), $field['label']));
                    }
                    break;
                case 'time':
                    $value = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $raw) ? (string) $raw : '';
                    break;
                case 'checkbox':
                    $value = empty($raw) ? '' : '1';
                    break;
                case 'select':
                    $value = sanitize_text_field((string) $raw);
                    if ('' !== $value && !array_key_exists($value, self::options($field))) {
                        $value = '';
                    }
                    break;
                case 'multiselect':
                    $value = array_values(array_intersect(array_map('sanitize_text_field', (array) $raw), array_map('strval', array_keys(self::options($field)))));
                    break;
                case 'tickets':
                    $value = self::collect_tickets($raw);
                    break;
                case 'timezone':
                    $value = sanitize_text_field((string) $raw);
                    if (!in_array($value, timezone_identifiers_list(), true)) {
                        $value = '';
                    }
                    break;
                case 'term-select':
                case 'term-multiselect':
                    $ids   = array_filter(array_map('absint', (array) $raw));
                    $value = [];
                    foreach ($ids as $id) {
                        $term = get_term($id, $field['taxonomy']);
                        if ($term && !is_wp_error($term)) {
                            $value[] = (int) $term->term_id;
                        }
                    }
                    if ('term-select' === $field['type']) {
                        $value = array_slice($value, 0, 1);
                    }
                    break;
                case 'venue':
                    $value = absint($raw);
                    if ($value && !self::can_use_post($value, Eventora_Post_Types::VENUE)) {
                        $value = 0;
                    }
                    break;
                case 'organizers':
                    $value = [];
                    foreach (array_filter(array_map('absint', (array) $raw)) as $id) {
                        if (self::can_use_post($id, Eventora_Post_Types::ORGANIZER)) {
                            $value[] = $id;
                        }
                    }
                    break;
                case 'image':
                    $value = (int) ($current[$key] ?? 0);
                    if (!empty($source[$key . '_remove'])) {
                        $value = 0;
                    }
                    if (!empty($files[$key]['name']) && UPLOAD_ERR_NO_FILE !== (int) $files[$key]['error']) {
                        $check = self::check_image($files[$key], $field);
                        if (is_wp_error($check)) {
                            $errors->add($key, $check->get_error_message());
                        } else {
                            $value = 'upload';
                        }
                    }
                    break;
                default:
                    $value = sanitize_text_field((string) $raw);
            }

            $empty = is_array($value) ? empty($value) : ('' === (string) $value || ('image' === $field['type'] && !$value));
            if ($field['required'] && $empty && !in_array($field['type'], ['venue', 'organizers'], true)) {
                /* translators: %s: field label */
                $errors->add($key, sprintf(__('%s is required.', 'eventora'), $field['label']));
            }
            $values[$key] = $value;
        }

        // Event-specific checks.
        if (isset($values['event_start_date'], $values['event_end_date']) && '' !== $values['event_end_date'] && '' !== $values['event_start_date']) {
            $start_time = empty($values['event_start_time']) ? '00:00' : $values['event_start_time'];
            $end_time   = empty($values['event_end_time']) ? '23:59' : $values['event_end_time'];
            $start      = $values['event_start_date'] . ' ' . $start_time;
            $end        = $values['event_end_date'] . ' ' . $end_time;
            if (strcmp($end, $start) < 0) {
                $errors->add('event_end_date', __('The event cannot end before it starts.', 'eventora'));
            }
        }

        if (array_key_exists('event_tickets', $values) && !empty($values['event_registration']) && empty($values['event_tickets'])) {
            $values['event_tickets'] = [
                [
                    'id'          => strtolower(Eventora_Attendees::random_code(6)),
                    'name'        => __('General admission', 'eventora'),
                    'price'       => 0,
                    'qty'         => '',
                    'description' => '',
                ],
            ];
        }
        if (!empty($values['event_repeat']) && 'none' !== $values['event_repeat'] && !empty($values['event_repeat_until']) && !empty($values['event_start_date']) && strcmp($values['event_repeat_until'], $values['event_start_date']) < 0) {
            $errors->add('event_repeat_until', __('“Repeat until” must be after the start date.', 'eventora'));
        }

        return [$values, $errors];
    }

    /**
     * Clean the ticket type rows.
     *
     * @param mixed $raw Raw rows.
     * @return array
     */
    public static function collect_tickets($raw)
    {
        $out = [];
        $ids = [];
        foreach ((array) $raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $name = sanitize_text_field((string) ($row['name'] ?? ''));
            if ('' === $name) {
                continue;
            }
            $id = sanitize_key((string) ($row['id'] ?? ''));
            if ('' === $id || isset($ids[$id])) {
                $id = strtolower(Eventora_Attendees::random_code(6));
            }
            $ids[$id] = true;
            $price    = max(0, round((float) str_replace(',', '.', (string) ($row['price'] ?? '0')), 2));
            $qty      = trim((string) ($row['qty'] ?? ''));
            $out[]    = [
                'id'          => $id,
                'name'        => $name,
                'price'       => $price,
                'qty'         => '' === $qty ? '' : absint($qty),
                'description' => sanitize_text_field((string) ($row['description'] ?? '')),
                'early_price' => '',
                'early_until' => '',
            ];
            $early = trim((string) ($row['early_price'] ?? ''));
            $until = (string) ($row['early_until'] ?? '');
            if ('' !== $early && preg_match('/^\d{4}-\d{2}-\d{2}$/', $until)) {
                $early = max(0, round((float) str_replace(',', '.', $early), 2));
                if ($early < $price) {
                    $out[count($out) - 1]['early_price'] = $early;
                    $out[count($out) - 1]['early_until'] = $until;
                }
            }
            if (count($out) >= 20) {
                break;
            }
        }
        return $out;
    }

    /**
     * Can the current user attach this organizer or venue?
     *
     * @param int    $id   Post ID.
     * @param string $type Post type.
     * @return bool
     */
    public static function can_use_post($id, $type)
    {
        $post = get_post($id);
        if (!$post || $type !== $post->post_type) {
            return false;
        }
        if ('publish' === $post->post_status) {
            return true;
        }
        return is_user_logged_in() && ((int) $post->post_author === get_current_user_id() || current_user_can('edit_post', $id)) && 'trash' !== $post->post_status;
    }

    /**
     * Validate an uploaded image.
     *
     * @param array $file  One entry of $_FILES.
     * @param array $field Field.
     * @return true|WP_Error
     */
    public static function check_image($file, $field)
    {
        if (!empty($file['error'])) {
            /* translators: %s: field label */
            return new WP_Error('upload', sprintf(__('%s could not be uploaded. Please try again.', 'eventora'), $field['label']));
        }
        $max = (int) eventora_setting('max_upload_mb', 2) * MB_IN_BYTES;
        if ((int) $file['size'] > $max) {
            /* translators: 1: field label, 2: size in MB */
            return new WP_Error('upload', sprintf(__('%1$s is too large. The limit is %2$d MB.', 'eventora'), $field['label'], (int) eventora_setting('max_upload_mb', 2)));
        }
        $check = wp_check_filetype_and_ext($file['tmp_name'], $file['name'], self::image_mimes());
        if (empty($check['type']) || !in_array($check['type'], self::image_mimes(), true)) {
            /* translators: %s: field label */
            return new WP_Error('upload', sprintf(__('%s must be a JPG, PNG, GIF or WebP image.', 'eventora'), $field['label']));
        }
        return true;
    }

    /**
     * Allowed image types.
     *
     * @return array
     */
    public static function image_mimes()
    {
        return [
            'jpg|jpeg|jpe' => 'image/jpeg',
            'png'          => 'image/png',
            'gif'          => 'image/gif',
            'webp'         => 'image/webp',
        ];
    }

    /**
     * Options of a select field (custom fields keep them as text lines).
     *
     * @param array $field Field.
     * @return array
     */
    public static function options($field)
    {
        $options = $field['options'] ?? [];
        if (is_string($options)) {
            $lines   = array_filter(array_map('trim', explode("\n", $options)), 'strlen');
            $options = [];
            foreach ($lines as $line) {
                $options[$line] = $line;
            }
        }
        return (array) $options;
    }

    /**
     * Save meta-like values (not title/content, which the caller handles).
     *
     * @param int   $post_id Post.
     * @param array $fields  Fields.
     * @param array $values  Values from collect().
     * @param array $files   Uploaded files.
     * @return void
     */
    public static function save($post_id, $fields, $values, $files = [])
    {
        $dates = [];
        foreach ($fields as $key => $field) {
            if (!array_key_exists($key, $values)) {
                continue;
            }
            $value = $values[$key];
            $store = $field['store'] ?? '';
            switch ($store) {
                case 'title':
                case 'content':
                    break;
                case 'thumbnail':
                    if ('upload' === $value) {
                        $attachment = self::handle_upload($key, $post_id, $files);
                        if ($attachment) {
                            set_post_thumbnail($post_id, $attachment);
                        }
                    } elseif ($value) {
                        set_post_thumbnail($post_id, (int) $value);
                    } else {
                        delete_post_thumbnail($post_id);
                    }
                    break;
                case 'taxonomy':
                    wp_set_object_terms($post_id, array_map('intval', (array) $value), $field['taxonomy']);
                    break;
                case 'venue':
                    update_post_meta($post_id, '_eventora_venue_id', (int) $value);
                    break;
                case 'organizers':
                    update_post_meta($post_id, '_eventora_organizer_ids', array_map('intval', (array) $value));
                    break;
                case 'datetime':
                    $dates[$key] = $value;
                    break;
                default:
                    if (empty($field['meta'])) {
                        break;
                    }
                    if (is_array($value) ? empty($value) : '' === (string) $value) {
                        delete_post_meta($post_id, $field['meta']);
                    } else {
                        update_post_meta($post_id, $field['meta'], $value);
                    }
            }
        }

        if ($dates) {
            self::save_dates(
                $post_id,
                $dates + ['event_start_date' => '', 'event_start_time' => '', 'event_end_date' => '', 'event_end_time' => ''],
                !empty($values['event_all_day'])
            );
        }
        if (get_post_type($post_id) === Eventora_Post_Types::EVENT) {
            Eventora_Event::refresh_search_location($post_id);
            /**
             * An event's fields were saved (admin or front-end form).
             *
             * @param int   $post_id Event.
             * @param array $values  Saved values.
             */
            do_action('eventora_event_fields_saved', $post_id, $values);
        }
    }

    /**
     * Store local date strings and UTC timestamps.
     *
     * @param int   $post_id Post.
     * @param array $d       Date parts.
     * @param bool  $all_day All-day event.
     * @return void
     */
    public static function save_dates($post_id, $d, $all_day)
    {
        if ('' === $d['event_start_date']) {
            return;
        }
        $start_time = ($all_day || '' === $d['event_start_time']) ? '00:00' : $d['event_start_time'];
        $end_date   = '' !== $d['event_end_date'] ? $d['event_end_date'] : $d['event_start_date'];
        if ($all_day) {
            $end_time = '23:59';
        } elseif ('' !== $d['event_end_time']) {
            $end_time = $d['event_end_time'];
        } else {
            // No end time: the event lasts until the end of its last day.
            $end_time = '23:59';
        }

        $start = $d['event_start_date'] . ' ' . $start_time . ':00';
        $end   = $end_date . ' ' . $end_time . ':00';
        if (strcmp($end, $start) < 0) {
            $end = $start;
        }
        update_post_meta($post_id, '_eventora_start', $start);
        update_post_meta($post_id, '_eventora_end', $end);
        update_post_meta($post_id, '_eventora_no_start_time', ('' === $d['event_start_time'] || $all_day) ? '1' : '');
        update_post_meta($post_id, '_eventora_no_end_time', ('' === $d['event_end_time'] || $all_day) ? '1' : '');
        Eventora_Event::refresh_timestamps($post_id);
    }

    /**
     * Move an uploaded file into the media library.
     *
     * @param string $key     Field key in $_FILES.
     * @param int    $post_id Parent post.
     * @param array  $files   $_FILES.
     * @return int Attachment ID or 0.
     */
    private static function handle_upload($key, $post_id, $files)
    {
        if (empty($files[$key]['name'])) {
            return 0;
        }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        // media_handle_upload() reads from $_FILES directly.
        $_FILES[$key] = $files[$key]; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller verified the nonce.
        $id           = media_handle_upload(
            $key,
            $post_id,
            [],
            [
                'test_form' => false,
                'mimes'     => self::image_mimes(),
            ]
        );
        return is_wp_error($id) ? 0 : (int) $id;
    }

    /**
     * Print one form field.
     *
     * @param array  $field   Field.
     * @param mixed  $value   Current value.
     * @param string $context front|admin.
     * @return void
     */
    public static function render($field, $value, $context = 'front')
    {
        $key      = $field['key'];
        $id       = 'eventora-' . str_replace('_', '-', $key);
        $required = !empty($field['required']);
        $req_attr = ($required && 'front' === $context && !in_array($field['type'], ['wysiwyg', 'image', 'checkbox'], true)) ? ' required' : '';
        $classes  = 'eventora-field eventora-field--' . sanitize_html_class($field['type']) . ' eventora-field-' . sanitize_html_class($key);

        echo '<div class="' . esc_attr($classes) . '" data-field="' . esc_attr($key) . '">';
        if ('wysiwyg' === $field['type'] && 'front' === $context) {
            $id = 'eventora_' . $key;
        }
        if ('checkbox' !== $field['type']) {
            echo '<label class="eventora-label" for="' . esc_attr($id) . '">' . esc_html($field['label']);
            if ($required) {
                echo ' <span class="eventora-required" aria-hidden="true">*</span>';
            } elseif ('front' === $context) {
                echo ' <span class="eventora-optional">' . esc_html__('(optional)', 'eventora') . '</span>';
            }
            echo '</label>';
        }

        $ph = $field['placeholder'] ? ' placeholder="' . esc_attr($field['placeholder']) . '"' : '';
        $describedby = $field['description'] ? ' aria-describedby="' . esc_attr($id) . '-desc"' : '';

        switch ($field['type']) {
            case 'wysiwyg':
                if ('front' === $context) {
                    // TinyMCE IDs may only contain lowercase letters and underscores.
                    wp_editor(
                        (string) $value,
                        'eventora_' . $key,
                        [
                            'textarea_name' => $key,
                            'media_buttons' => false,
                            'textarea_rows' => 8,
                            'teeny'         => true,
                            'quicktags'     => false,
                            'editor_class'  => 'eventora-input',
                        ]
                    );
                } else {
                    echo '<textarea class="widefat" rows="5" id="' . esc_attr($id) . '" name="' . esc_attr($key) . '">' . esc_textarea((string) $value) . '</textarea>';
                }
                break;
            case 'textarea':
                echo '<textarea class="eventora-input" rows="4" id="' . esc_attr($id) . '" name="' . esc_attr($key) . '"' . $req_attr . $ph . $describedby . '>' . esc_textarea((string) $value) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes escaped above.
                break;
            case 'checkbox':
                echo '<label class="eventora-check" for="' . esc_attr($id) . '"><input type="checkbox" id="' . esc_attr($id) . '" name="' . esc_attr($key) . '" value="1"' . checked(!empty($value), true, false) . $describedby . '> ' . esc_html($field['label']) . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes escaped above.
                break;
            case 'select':
                echo '<select class="eventora-input" id="' . esc_attr($id) . '" name="' . esc_attr($key) . '"' . $req_attr . $describedby . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes escaped above.
                if (!isset($field['default'])) {
                    echo '<option value="">' . esc_html__('— Select —', 'eventora') . '</option>';
                }
                foreach (self::options($field) as $opt => $label) {
                    echo '<option value="' . esc_attr($opt) . '"' . selected((string) $value, (string) $opt, false) . '>' . esc_html($label) . '</option>';
                }
                echo '</select>';
                break;
            case 'multiselect':
                echo '<span class="eventora-checklist" id="' . esc_attr($id) . '">';
                foreach (self::options($field) as $opt => $label) {
                    echo '<label><input type="checkbox" name="' . esc_attr($key) . '[]" value="' . esc_attr($opt) . '"' . checked(in_array((string) $opt, array_map('strval', (array) $value), true), true, false) . '> ' . esc_html($label) . '</label>';
                }
                echo '</span>';
                break;
            case 'tickets':
                $rows = is_array($value) ? array_values($value) : [];
                if (!$rows) {
                    $rows[] = [
                        'id'          => '',
                        'name'        => '',
                        'price'       => '',
                        'qty'         => '',
                        'description' => '',
                    ];
                }
                echo '<div class="eventora-tickets-editor" id="' . esc_attr($id) . '">';
                echo '<div class="eventora-ticket-rows">';
                foreach ($rows as $i => $row) {
                    self::ticket_row($key, $i, $row);
                }
                echo '</div>';
                echo '<template class="eventora-ticket-template">';
                self::ticket_row($key, '__i__', []);
                echo '</template>';
                echo '<button type="button" class="eventora-button eventora-add-ticket button">' . esc_html__('Add ticket type', 'eventora') . '</button>';
                echo '</div>';
                break;
            case 'timezone':
                $current = $value ? (string) $value : wp_timezone_string();
                echo '<select class="eventora-input" id="' . esc_attr($id) . '" name="' . esc_attr($key) . '">';
                foreach (timezone_identifiers_list() as $tz) {
                    echo '<option value="' . esc_attr($tz) . '"' . selected($current, $tz, false) . '>' . esc_html(str_replace('_', ' ', $tz)) . '</option>';
                }
                echo '</select>';
                break;
            case 'term-select':
            case 'term-multiselect':
                $terms = get_terms(
                    [
                        'taxonomy'   => $field['taxonomy'],
                        'hide_empty' => false,
                    ]
                );
                $value = array_map('intval', (array) $value);
                if (is_wp_error($terms) || !$terms) {
                    echo '<p class="eventora-muted">' . esc_html__('No options have been added yet.', 'eventora') . '</p>';
                    break;
                }
                if ('term-select' === $field['type']) {
                    echo '<select class="eventora-input" id="' . esc_attr($id) . '" name="' . esc_attr($key) . '"' . $req_attr . $describedby . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes escaped above.
                    echo '<option value="">' . esc_html__('— Select —', 'eventora') . '</option>';
                    foreach ($terms as $term) {
                        echo '<option value="' . esc_attr($term->term_id) . '"' . selected(in_array((int) $term->term_id, $value, true), true, false) . '>' . esc_html($term->name) . '</option>';
                    }
                    echo '</select>';
                } else {
                    echo '<span class="eventora-checklist" id="' . esc_attr($id) . '">';
                    foreach ($terms as $term) {
                        echo '<label><input type="checkbox" name="' . esc_attr($key) . '[]" value="' . esc_attr($term->term_id) . '"' . checked(in_array((int) $term->term_id, $value, true), true, false) . '> ' . esc_html($term->name) . '</label>';
                    }
                    echo '</span>';
                }
                break;
            case 'venue':
                $posts = self::selectable_posts(Eventora_Post_Types::VENUE, $context);
                echo '<select class="eventora-input" id="' . esc_attr($id) . '" name="' . esc_attr($key) . '"' . $describedby . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attribute escaped above.
                echo '<option value="0">' . esc_html__('— No saved venue —', 'eventora') . '</option>';
                foreach ($posts as $p) {
                    echo '<option value="' . esc_attr($p->ID) . '"' . selected((int) $value, $p->ID, false) . '>' . esc_html($p->post_title) . '</option>';
                }
                echo '</select>';
                if ('front' === $context && eventora_setting('allow_new_venues')) {
                    echo '<details class="eventora-new"' . (empty($posts) ? ' open' : '') . '><summary>' . esc_html__('Add a new venue', 'eventora') . '</summary>';
                    echo '<label for="' . esc_attr($id) . '-new">' . esc_html__('Venue name', 'eventora') . '</label>';
                    echo '<input type="text" class="eventora-input" id="' . esc_attr($id) . '-new" name="event_venue_new" value="">';
                    echo '<p class="eventora-desc">' . esc_html__('The address below will be saved with the new venue.', 'eventora') . '</p></details>';
                }
                break;
            case 'organizers':
                $posts = self::selectable_posts(Eventora_Post_Types::ORGANIZER, $context);
                $value = array_map('intval', (array) $value);
                if ($posts) {
                    echo '<span class="eventora-checklist" id="' . esc_attr($id) . '">';
                    foreach ($posts as $p) {
                        echo '<label><input type="checkbox" name="' . esc_attr($key) . '[]" value="' . esc_attr($p->ID) . '"' . checked(in_array((int) $p->ID, $value, true), true, false) . '> ' . esc_html($p->post_title) . '</label>';
                    }
                    echo '</span>';
                } elseif ('admin' === $context) {
                    echo '<p class="eventora-muted">' . esc_html__('No organizers yet.', 'eventora') . '</p>';
                }
                if ('front' === $context && eventora_setting('allow_new_organizers')) {
                    echo '<details class="eventora-new"' . (empty($posts) ? ' open' : '') . '><summary>' . esc_html__('Add a new organizer', 'eventora') . '</summary>';
                    echo '<label for="' . esc_attr($id) . '-new">' . esc_html__('Organizer name', 'eventora') . '</label>';
                    echo '<input type="text" class="eventora-input" id="' . esc_attr($id) . '-new" name="event_organizer_new" value="">';
                    echo '<label for="' . esc_attr($id) . '-new-email">' . esc_html__('Organizer email', 'eventora') . ' <span class="eventora-optional">' . esc_html__('(optional)', 'eventora') . '</span></label>';
                    echo '<input type="email" class="eventora-input" id="' . esc_attr($id) . '-new-email" name="event_organizer_new_email" value="">';
                    echo '<label for="' . esc_attr($id) . '-new-url">' . esc_html__('Organizer website', 'eventora') . ' <span class="eventora-optional">' . esc_html__('(optional)', 'eventora') . '</span></label>';
                    echo '<input type="url" class="eventora-input" id="' . esc_attr($id) . '-new-url" name="event_organizer_new_url" value="">';
                    echo '</details>';
                }
                break;
            case 'image':
                $attachment = (int) $value;
                if ($attachment) {
                    echo '<span class="eventora-current-image">' . wp_get_attachment_image($attachment, 'thumbnail') . '<label><input type="checkbox" name="' . esc_attr($key) . '_remove" value="1"> ' . esc_html__('Remove this image', 'eventora') . '</label></span>';
                }
                echo '<input type="file" class="eventora-input" id="' . esc_attr($id) . '" name="' . esc_attr($key) . '" accept="image/jpeg,image/png,image/gif,image/webp"' . $describedby . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attribute escaped above.
                if (!$field['description']) {
                    /* translators: %d: megabytes */
                    $field['description'] = sprintf(__('JPG, PNG, GIF or WebP, up to %d MB.', 'eventora'), (int) eventora_setting('max_upload_mb', 2));
                    $describedby          = ' aria-describedby="' . esc_attr($id) . '-desc"';
                }
                break;
            default:
                $type  = in_array($field['type'], ['email', 'url', 'number', 'date', 'time', 'tel'], true) ? $field['type'] : 'text';
                $extra = '';
                if ('number' === $type) {
                    $extra = ' step="' . esc_attr($field['step'] ?? 'any') . '" min="0"';
                }
                echo '<input type="' . esc_attr($type) . '" class="eventora-input" id="' . esc_attr($id) . '" name="' . esc_attr($key) . '" value="' . esc_attr(is_array($value) ? '' : (string) $value) . '"' . $req_attr . $ph . $describedby . $extra . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes escaped above.
        }

        if ($field['description']) {
            echo '<p class="eventora-desc" id="' . esc_attr($id) . '-desc">' . esc_html($field['description']) . '</p>';
        }
        echo '</div>';
    }

    /**
     * One editable ticket row.
     *
     * @param string     $key Field key.
     * @param int|string $i   Row index.
     * @param array      $row Values.
     * @return void
     */
    private static function ticket_row($key, $i, $row)
    {
        $row  = wp_parse_args(
            $row,
            [
                'id'          => '',
                'name'        => '',
                'price'       => '',
                'qty'         => '',
                'description' => '',
                'early_price' => '',
                'early_until' => '',
            ]
        );
        $base = $key . '[' . $i . ']';
        echo '<div class="eventora-ticket-row">';
        echo '<input type="hidden" name="' . esc_attr($base . '[id]') . '" value="' . esc_attr($row['id']) . '">';
        echo '<label><span>' . esc_html__('Ticket name', 'eventora') . '</span><input type="text" class="eventora-input" name="' . esc_attr($base . '[name]') . '" value="' . esc_attr($row['name']) . '" placeholder="' . esc_attr__('General admission', 'eventora') . '"></label>';
        echo '<label><span>' . esc_html__('Price', 'eventora') . '</span><input type="number" class="eventora-input" min="0" step="0.01" name="' . esc_attr($base . '[price]') . '" value="' . esc_attr((string) $row['price']) . '" placeholder="0"></label>';
        echo '<label><span>' . esc_html__('Quantity', 'eventora') . '</span><input type="number" class="eventora-input" min="0" step="1" name="' . esc_attr($base . '[qty]') . '" value="' . esc_attr((string) $row['qty']) . '" placeholder="' . esc_attr__('No limit', 'eventora') . '"></label>';
        echo '<label><span>' . esc_html__('Early bird price', 'eventora') . '</span><input type="number" class="eventora-input" min="0" step="0.01" name="' . esc_attr($base . '[early_price]') . '" value="' . esc_attr((string) $row['early_price']) . '" placeholder="' . esc_attr__('Optional', 'eventora') . '"></label>';
        echo '<label><span>' . esc_html__('Early bird until', 'eventora') . '</span><input type="date" class="eventora-input" name="' . esc_attr($base . '[early_until]') . '" value="' . esc_attr((string) $row['early_until']) . '"></label>';
        echo '<label class="eventora-ticket-desc"><span>' . esc_html__('Short description', 'eventora') . '</span><input type="text" class="eventora-input" name="' . esc_attr($base . '[description]') . '" value="' . esc_attr($row['description']) . '"></label>';
        echo '<button type="button" class="eventora-remove-ticket button-link" aria-label="' . esc_attr__('Remove this ticket type', 'eventora') . '">&times;</button>';
        echo '</div>';
    }

    /**
     * Organizers or venues a user can pick.
     *
     * @param string $type    Post type.
     * @param string $context front|admin.
     * @return WP_Post[]
     */
    public static function selectable_posts($type, $context)
    {
        $args = [
            'post_type'      => $type,
            'post_status'    => 'publish',
            'posts_per_page' => 300,
            'orderby'        => 'title',
            'order'          => 'ASC',
            'no_found_rows'  => true,
        ];
        $posts = get_posts($args);
        if (is_user_logged_in()) {
            $own = get_posts(
                array_merge(
                    $args,
                    [
                        'post_status' => ['pending', 'draft'],
                        'author'      => ('admin' === $context && current_user_can('edit_others_posts')) ? '' : get_current_user_id(),
                    ]
                )
            );
            $posts = array_merge($posts, $own);
            usort(
                $posts,
                static function ($a, $b) {
                    return strcasecmp($a->post_title, $b->post_title);
                }
            );
        }
        return $posts;
    }
}
