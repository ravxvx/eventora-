<?php
/**
 * Admin screen to change, hide, reorder and add form fields.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Field_Editor
{
    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_action('admin_post_eventora_fields', [__CLASS__, 'save']);
    }

    /**
     * Objects with editable fields.
     *
     * @return array
     */
    private static function objects()
    {
        return [
            'event'     => __('Event form', 'eventora'),
            'organizer' => __('Organizer form', 'eventora'),
            'venue'     => __('Venue form', 'eventora'),
        ];
    }

    /**
     * Render the screen.
     *
     * @return void
     */
    public static function render()
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- view only.
        $object = isset($_GET['object']) ? sanitize_key(wp_unslash($_GET['object'])) : 'event';
        $object = isset(self::objects()[$object]) ? $object : 'event';
        $saved  = isset($_GET['saved']) ? sanitize_key(wp_unslash($_GET['saved'])) : '';
        // phpcs:enable
        $fields = Eventora_Fields::get($object, false);
        $base   = admin_url('edit.php?post_type=' . Eventora_Post_Types::EVENT . '&page=eventora-fields');
        ?>
        <div class="wrap eventora-fields-editor">
            <h1><?php esc_html_e('Form fields', 'eventora'); ?></h1>
            <p><?php esc_html_e('Rename, reorder, hide or require the fields of the front-end forms, and add your own fields. Custom fields also appear in the admin and, if you want, on the event page.', 'eventora'); ?></p>
            <?php if ('1' === $saved) : ?>
                <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Fields saved.', 'eventora'); ?></p></div>
            <?php elseif ('reset' === $saved) : ?>
                <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Fields reset to the defaults.', 'eventora'); ?></p></div>
            <?php endif; ?>
            <nav class="nav-tab-wrapper">
                <?php foreach (self::objects() as $key => $label) : ?>
                    <a href="<?php echo esc_url(add_query_arg('object', $key, $base)); ?>" class="nav-tab<?php echo $object === $key ? ' nav-tab-active' : ''; ?>"><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </nav>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="eventora_fields">
                <input type="hidden" name="object" value="<?php echo esc_attr($object); ?>">
                <?php wp_nonce_field('eventora_fields'); ?>
                <table class="widefat striped eventora-fields-table">
                    <thead>
                        <tr>
                            <th class="col-order"><?php esc_html_e('Order', 'eventora'); ?></th>
                            <th><?php esc_html_e('Label', 'eventora'); ?></th>
                            <th><?php esc_html_e('Type', 'eventora'); ?></th>
                            <th><?php esc_html_e('Placeholder / help text', 'eventora'); ?></th>
                            <th class="col-check"><?php esc_html_e('Shown', 'eventora'); ?></th>
                            <th class="col-check"><?php esc_html_e('Required', 'eventora'); ?></th>
                            <th class="col-check"><?php esc_html_e('On event page', 'eventora'); ?></th>
                            <th class="col-check"><?php esc_html_e('Delete', 'eventora'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($fields as $key => $f) : ?>
                            <?php $n = 'fields[' . $key . ']'; ?>
                            <tr>
                                <td><input type="number" class="small-text" name="<?php echo esc_attr($n); ?>[priority]" value="<?php echo esc_attr((int) $f['priority']); ?>" aria-label="<?php esc_attr_e('Order', 'eventora'); ?>"></td>
                                <td>
                                    <input type="text" class="regular-text" name="<?php echo esc_attr($n); ?>[label]" value="<?php echo esc_attr($f['label']); ?>" aria-label="<?php esc_attr_e('Label', 'eventora'); ?>">
                                    <br><code><?php echo esc_html($key); ?></code>
                                </td>
                                <td>
                                    <?php echo esc_html(self::type_label($f['type'])); ?>
                                    <?php if (!empty($f['custom']) && in_array($f['type'], ['select', 'multiselect'], true)) : ?>
                                        <br><textarea name="<?php echo esc_attr($n); ?>[options]" rows="3" placeholder="<?php esc_attr_e('One option per line', 'eventora'); ?>" aria-label="<?php esc_attr_e('Options', 'eventora'); ?>"><?php echo esc_textarea(is_array($f['options']) ? implode("\n", $f['options']) : (string) $f['options']); ?></textarea>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <input type="text" name="<?php echo esc_attr($n); ?>[placeholder]" value="<?php echo esc_attr($f['placeholder']); ?>" placeholder="<?php esc_attr_e('Placeholder', 'eventora'); ?>" aria-label="<?php esc_attr_e('Placeholder', 'eventora'); ?>">
                                    <input type="text" name="<?php echo esc_attr($n); ?>[description]" value="<?php echo esc_attr($f['description']); ?>" placeholder="<?php esc_attr_e('Help text', 'eventora'); ?>" aria-label="<?php esc_attr_e('Help text', 'eventora'); ?>">
                                </td>
                                <td class="col-check"><input type="checkbox" name="<?php echo esc_attr($n); ?>[enabled]" value="1" <?php checked(!empty($f['enabled'])); ?> <?php disabled(!empty($f['locked'])); ?> aria-label="<?php esc_attr_e('Shown', 'eventora'); ?>"></td>
                                <td class="col-check"><input type="checkbox" name="<?php echo esc_attr($n); ?>[required]" value="1" <?php checked(!empty($f['required'])); ?> <?php disabled(!empty($f['locked']) || in_array($f['type'], ['checkbox'], true)); ?> aria-label="<?php esc_attr_e('Required', 'eventora'); ?>"></td>
                                <td class="col-check">
                                    <?php if (!empty($f['custom']) && 'event' === $object) : ?>
                                        <input type="checkbox" name="<?php echo esc_attr($n); ?>[public]" value="1" <?php checked(!empty($f['public'])); ?> aria-label="<?php esc_attr_e('On event page', 'eventora'); ?>">
                                    <?php else : ?>
                                        —
                                    <?php endif; ?>
                                </td>
                                <td class="col-check">
                                    <?php if (!empty($f['custom'])) : ?>
                                        <input type="checkbox" class="eventora-delete-field" name="<?php echo esc_attr($n); ?>[delete]" value="1" aria-label="<?php esc_attr_e('Delete', 'eventora'); ?>">
                                    <?php else : ?>
                                        —
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <h2><?php esc_html_e('Add a field', 'eventora'); ?></h2>
                <table class="form-table eventora-new-field" role="presentation">
                    <tr>
                        <th scope="row"><label for="eventora-new-label"><?php esc_html_e('Label', 'eventora'); ?></label></th>
                        <td><input type="text" id="eventora-new-label" name="new[label]" class="regular-text" placeholder="<?php esc_attr_e('e.g. Dress code', 'eventora'); ?>"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="eventora-new-type"><?php esc_html_e('Type', 'eventora'); ?></label></th>
                        <td>
                            <select id="eventora-new-type" name="new[type]">
                                <?php foreach (Eventora_Fields::custom_types() as $type => $label) : ?>
                                    <option value="<?php echo esc_attr($type); ?>"><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="eventora-new-options"><?php esc_html_e('Options', 'eventora'); ?></label></th>
                        <td><textarea id="eventora-new-options" name="new[options]" rows="3" class="regular-text" placeholder="<?php esc_attr_e('For drop-downs and multiple choice: one option per line', 'eventora'); ?>"></textarea></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Settings', 'eventora'); ?></th>
                        <td>
                            <label><input type="checkbox" name="new[required]" value="1"> <?php esc_html_e('Required', 'eventora'); ?></label><br>
                            <?php if ('event' === $object) : ?>
                                <label><input type="checkbox" name="new[public]" value="1" checked> <?php esc_html_e('Show on the event page', 'eventora'); ?></label>
                            <?php endif; ?>
                        </td>
                    </tr>
                </table>

                <p class="submit">
                    <?php submit_button(__('Save fields', 'eventora'), 'primary', 'submit', false); ?>
                    <button type="submit" name="reset" value="1" class="button eventora-reset-fields"><?php esc_html_e('Reset this form to the defaults', 'eventora'); ?></button>
                </p>
            </form>
        </div>
        <?php
    }

    /**
     * Readable field type.
     *
     * @param string $type Type.
     * @return string
     */
    private static function type_label($type)
    {
        $types = Eventora_Fields::custom_types() + [
            'wysiwyg'          => __('Rich text', 'eventora'),
            'image'            => __('Image upload', 'eventora'),
            'time'             => __('Time', 'eventora'),
            'timezone'         => __('Time zone', 'eventora'),
            'term-select'      => __('Type list', 'eventora'),
            'term-multiselect' => __('Category list', 'eventora'),
            'venue'            => __('Venue picker', 'eventora'),
            'organizers'       => __('Organizer picker', 'eventora'),
        ];
        return $types[$type] ?? $type;
    }

    /**
     * Save the field editor.
     *
     * @return void
     */
    public static function save()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You cannot change form fields.', 'eventora'));
        }
        check_admin_referer('eventora_fields');
        $object = isset($_POST['object']) ? sanitize_key(wp_unslash($_POST['object'])) : 'event';
        if (!isset(self::objects()[$object])) {
            wp_die(esc_html__('Unknown form.', 'eventora'));
        }
        $all = get_option(Eventora_Fields::OPTION, []);
        $all = is_array($all) ? $all : [];
        $url = admin_url('edit.php?post_type=' . Eventora_Post_Types::EVENT . '&page=eventora-fields&object=' . $object);

        if (!empty($_POST['reset'])) {
            unset($all[$object]);
            update_option(Eventora_Fields::OPTION, $all, false);
            wp_safe_redirect(add_query_arg('saved', 'reset', $url));
            exit;
        }

        $defaults = Eventora_Fields::defaults($object);
        $current  = Eventora_Fields::get($object, false);
        $posted   = isset($_POST['fields']) && is_array($_POST['fields']) ? wp_unslash($_POST['fields']) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per value below.
        $out      = [];

        foreach ($current as $key => $field) {
            $in = isset($posted[$key]) && is_array($posted[$key]) ? $posted[$key] : [];
            if (!empty($field['custom']) && !empty($in['delete'])) {
                continue;
            }
            $row = [
                'label'       => isset($in['label']) && '' !== trim($in['label']) ? sanitize_text_field($in['label']) : $field['label'],
                'placeholder' => isset($in['placeholder']) ? sanitize_text_field($in['placeholder']) : '',
                'description' => isset($in['description']) ? sanitize_text_field($in['description']) : '',
                'priority'    => isset($in['priority']) ? (int) $in['priority'] : (int) $field['priority'],
                'required'    => !empty($in['required']),
                'enabled'     => !empty($in['enabled']),
            ];
            if (!empty($field['custom'])) {
                $row['custom'] = true;
                $row['type']   = $field['type'];
                $row['public'] = !empty($in['public']);
                $row['options'] = isset($in['options']) ? sanitize_textarea_field($in['options']) : (is_array($field['options']) ? implode("\n", $field['options']) : (string) $field['options']);
                $out[$key]     = $row;
                continue;
            }
            // Only store what differs from the defaults.
            $diff = [];
            foreach ($row as $prop => $value) {
                if (!array_key_exists($prop, $defaults[$key] ?? []) || $defaults[$key][$prop] !== $value) {
                    $diff[$prop] = $value;
                }
            }
            if ($diff) {
                $out[$key] = $diff;
            }
        }

        $new = isset($_POST['new']) && is_array($_POST['new']) ? wp_unslash($_POST['new']) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
        $label = isset($new['label']) ? sanitize_text_field($new['label']) : '';
        $type  = isset($new['type']) ? sanitize_key($new['type']) : 'text';
        if ('' !== $label && isset(Eventora_Fields::custom_types()[$type])) {
            $base = 'cf_' . substr(sanitize_key(str_replace('-', '_', sanitize_title($label))), 0, 40);
            $base = 'cf_' === $base ? 'cf_field' : $base;
            $key  = $base;
            $i    = 2;
            while (isset($current[$key]) || isset($out[$key])) {
                $key = $base . '_' . $i++;
            }
            $max = 0;
            foreach ($current as $f) {
                $max = max($max, (int) $f['priority']);
            }
            $out[$key] = [
                'custom'      => true,
                'label'       => $label,
                'type'        => $type,
                'options'     => isset($new['options']) ? sanitize_textarea_field($new['options']) : '',
                'required'    => !empty($new['required']) && 'checkbox' !== $type,
                'enabled'     => true,
                'public'      => !empty($new['public']),
                'priority'    => $max + 10,
                'placeholder' => '',
                'description' => '',
            ];
        }

        $all[$object] = $out;
        update_option(Eventora_Fields::OPTION, $all, false);
        wp_safe_redirect(add_query_arg('saved', '1', $url));
        exit;
    }
}
