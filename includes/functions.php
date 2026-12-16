<?php
/**
 * Public helper functions (usable in theme template overrides).
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Read one Eventora setting.
 *
 * @param string $key     Setting key.
 * @param mixed  $default Fallback when the key is unknown.
 * @return mixed
 */
function eventora_setting($key, $default = null)
{
    return Eventora_Settings::get($key, $default);
}

/**
 * Render a template. Themes can override any file by copying it to
 * yourtheme/eventora/{name}.php.
 *
 * @param string $name Template name without .php.
 * @param array  $args Variables passed to the template.
 * @return void
 */
function eventora_template($name, $args = [])
{
    $name = sanitize_file_name($name);
    $file = locate_template(['eventora/' . $name . '.php']);
    if (!$file) {
        $file = EVENTORA_DIR . 'templates/' . $name . '.php';
    }
    $file = apply_filters('eventora_template_file', $file, $name, $args);
    if (!is_readable($file)) {
        return;
    }
    // Templates read their variables from $args.
    include $file;
}

/**
 * Render a template into a string.
 *
 * @param string $name Template name.
 * @param array  $args Variables.
 * @return string
 */
function eventora_template_html($name, $args = [])
{
    ob_start();
    eventora_template($name, $args);
    return (string) ob_get_clean();
}

/**
 * Event helper object for a post.
 *
 * @param int|WP_Post|null $post Post.
 * @return Eventora_Event|null
 */
function eventora_event($post = null)
{
    $post = get_post($post);
    if (!$post || Eventora_Post_Types::EVENT !== $post->post_type) {
        return null;
    }
    return new Eventora_Event($post);
}

/**
 * URL of a page chosen in Eventora settings.
 *
 * @param string $which listings|submit|dashboard.
 * @return string
 */
function eventora_page_url($which)
{
    $id = (int) eventora_setting('page_' . $which, 0);
    if ($id && 'publish' === get_post_status($id)) {
        return (string) get_permalink($id);
    }
    return '';
}

/**
 * A stable color hue (0–359) for a number, used for image-less cards and
 * calendar entries so each category keeps its own color.
 *
 * @param int $seed Term or post ID.
 * @return int
 */
function eventora_hue($seed)
{
    $hues = [250, 330, 160, 20, 200, 280, 45, 0, 185, 300, 120, 220];
    return (int) apply_filters('eventora_hue', $hues[absint($seed) % count($hues)], $seed);
}
