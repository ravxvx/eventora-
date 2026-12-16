<?php
/**
 * Elementor integration: an "Eventora" widget category with native widgets,
 * and styles inside the Elementor editor preview.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Elementor
{
    /**
     * Hooks (only does anything when Elementor is active).
     *
     * @return void
     */
    public static function init()
    {
        add_action('elementor/elements/categories_registered', [__CLASS__, 'category']);
        add_action('elementor/widgets/register', [__CLASS__, 'widgets']);
        add_action('elementor/preview/enqueue_styles', [__CLASS__, 'preview_assets']);
        add_action('elementor/preview/enqueue_scripts', [__CLASS__, 'preview_assets']);
        // The classic sidebar widget duplicates the native one in the panel.
        add_filter(
            'elementor/widgets/black_list',
            static function ($list) {
                $list[] = 'Eventora_Widget';
                return $list;
            }
        );
    }

    /**
     * Widget category.
     *
     * @param object $manager Elements manager.
     * @return void
     */
    public static function category($manager)
    {
        $manager->add_category(
            'eventora',
            [
                'title' => __('Eventora', 'eventora'),
                'icon'  => 'eicon-calendar',
            ]
        );
    }

    /**
     * Register widgets.
     *
     * @param object $manager Widgets manager.
     * @return void
     */
    public static function widgets($manager)
    {
        if (!class_exists('\Elementor\Widget_Base')) {
            return;
        }
        require_once EVENTORA_DIR . 'includes/elementor-widgets.php';
        foreach (
            [
                'Eventora_Elementor_Events',
                'Eventora_Elementor_Upcoming',
                'Eventora_Elementor_Calendar',
                'Eventora_Elementor_Submit',
                'Eventora_Elementor_Dashboard',
            ] as $class
        ) {
            $manager->register(new $class());
        }
    }

    /**
     * Styles and scripts in the editor preview, where widgets are rendered
     * after the page has loaded.
     *
     * @return void
     */
    public static function preview_assets()
    {
        wp_enqueue_style('eventora');
        wp_enqueue_script('eventora');
    }

    /**
     * Category options for widget controls.
     *
     * @return array slug => name.
     */
    public static function category_options()
    {
        $out   = ['' => __('All categories', 'eventora')];
        $terms = get_terms(
            [
                'taxonomy'   => Eventora_Post_Types::CATEGORY,
                'hide_empty' => false,
                'number'     => 200,
            ]
        );
        if (!is_wp_error($terms)) {
            foreach ($terms as $term) {
                $out[$term->slug] = $term->name;
            }
        }
        return $out;
    }
}
