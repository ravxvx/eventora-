<?php
/**
 * Native Elementor widgets. Loaded only when Elementor registers widgets.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Shared base: icon, category and help link.
 */
abstract class Eventora_Elementor_Base extends \Elementor\Widget_Base
{
    /**
     * Category.
     *
     * @return array
     */
    public function get_categories()
    {
        return ['eventora'];
    }

    /**
     * Keywords.
     *
     * @return array
     */
    public function get_keywords()
    {
        return ['eventora', 'event', 'events', 'calendar'];
    }

    /**
     * Front-end style handle.
     *
     * @return array
     */
    public function get_style_depends()
    {
        return ['eventora'];
    }

    /**
     * Front-end script handle.
     *
     * @return array
     */
    public function get_script_depends()
    {
        return ['eventora'];
    }

    /**
     * Section with a note for widgets without settings.
     *
     * @param string $note Text.
     * @return void
     */
    protected function note_section($note)
    {
        $this->start_controls_section('content', ['label' => __('Content', 'eventora')]);
        $this->add_control(
            'note',
            [
                'type' => \Elementor\Controls_Manager::RAW_HTML,
                'raw'  => esc_html($note),
            ]
        );
        $this->end_controls_section();
    }
}

/**
 * Event listings.
 */
class Eventora_Elementor_Events extends Eventora_Elementor_Base
{
    /** @return string */
    public function get_name()
    {
        return 'eventora-events';
    }

    /** @return string */
    public function get_title()
    {
        return __('Event listings', 'eventora');
    }

    /** @return string */
    public function get_icon()
    {
        return 'eicon-posts-grid';
    }

    /**
     * Controls.
     *
     * @return void
     */
    protected function register_controls()
    {
        $this->start_controls_section('content', ['label' => __('Listing', 'eventora')]);
        $this->add_control(
            'per_page',
            [
                'label'   => __('Events per page', 'eventora'),
                'type'    => \Elementor\Controls_Manager::NUMBER,
                'min'     => 1,
                'max'     => 50,
                'default' => (int) eventora_setting('per_page', 10),
            ]
        );
        $this->add_control(
            'layout',
            [
                'label'   => __('Layout', 'eventora'),
                'type'    => \Elementor\Controls_Manager::SELECT,
                'default' => (string) eventora_setting('default_layout', 'grid'),
                'options' => [
                    'grid' => __('Grid', 'eventora'),
                    'list' => __('List', 'eventora'),
                ],
            ]
        );
        $this->add_control(
            'show',
            [
                'label'   => __('Which events', 'eventora'),
                'type'    => \Elementor\Controls_Manager::SELECT,
                'default' => 'upcoming',
                'options' => [
                    'upcoming' => __('Upcoming', 'eventora'),
                    'past'     => __('Past', 'eventora'),
                    'all'      => __('All', 'eventora'),
                ],
            ]
        );
        $this->add_control(
            'category',
            [
                'label'   => __('Category', 'eventora'),
                'type'    => \Elementor\Controls_Manager::SELECT,
                'default' => '',
                'options' => Eventora_Elementor::category_options(),
            ]
        );
        $this->add_control(
            'show_filters',
            [
                'label'        => __('Search and filters', 'eventora'),
                'type'         => \Elementor\Controls_Manager::SWITCHER,
                'default'      => 'yes',
                'return_value' => 'yes',
            ]
        );
        $this->add_control(
            'pagination',
            [
                'label'   => __('Pagination', 'eventora'),
                'type'    => \Elementor\Controls_Manager::SELECT,
                'default' => 'load_more',
                'options' => [
                    'load_more' => __('“Load more” button', 'eventora'),
                    'numbers'   => __('Page numbers', 'eventora'),
                    'none'      => __('None', 'eventora'),
                ],
            ]
        );
        $this->end_controls_section();

        $this->start_controls_section(
            'style',
            [
                'label' => __('Colors', 'eventora'),
                'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
            ]
        );
        $this->add_control(
            'accent',
            [
                'label'     => __('Accent color', 'eventora'),
                'type'      => \Elementor\Controls_Manager::COLOR,
                'selectors' => ['{{WRAPPER}} .eventora' => '--eventora-accent: {{VALUE}};'],
            ]
        );
        $this->end_controls_section();
    }

    /**
     * Output.
     *
     * @return void
     */
    protected function render()
    {
        $s = $this->get_settings_for_display();
        $html = Eventora_Shortcodes::events(
            [
                'per_page'     => isset($s['per_page']) ? (int) $s['per_page'] : 10,
                'layout'       => $s['layout'] ?? 'grid',
                'show'         => $s['show'] ?? 'upcoming',
                'category'     => $s['category'] ?? '',
                'show_filters' => ('yes' === ($s['show_filters'] ?? '')) ? 'yes' : 'no',
                'pagination'   => $s['pagination'] ?? 'load_more',
            ]
        );
        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the templates.
    }
}

/**
 * Upcoming events list.
 */
class Eventora_Elementor_Upcoming extends Eventora_Elementor_Base
{
    /** @return string */
    public function get_name()
    {
        return 'eventora-upcoming';
    }

    /** @return string */
    public function get_title()
    {
        return __('Upcoming events', 'eventora');
    }

    /** @return string */
    public function get_icon()
    {
        return 'eicon-bullet-list';
    }

    /**
     * Controls.
     *
     * @return void
     */
    protected function register_controls()
    {
        $this->start_controls_section('content', ['label' => __('Upcoming events', 'eventora')]);
        $this->add_control(
            'title',
            [
                'label'   => __('Heading', 'eventora'),
                'type'    => \Elementor\Controls_Manager::TEXT,
                'default' => '',
            ]
        );
        $this->add_control(
            'limit',
            [
                'label'   => __('Number of events', 'eventora'),
                'type'    => \Elementor\Controls_Manager::NUMBER,
                'min'     => 1,
                'max'     => 20,
                'default' => 5,
            ]
        );
        $this->add_control(
            'category',
            [
                'label'   => __('Category', 'eventora'),
                'type'    => \Elementor\Controls_Manager::SELECT,
                'default' => '',
                'options' => Eventora_Elementor::category_options(),
            ]
        );
        $this->add_control(
            'show_image',
            [
                'label'        => __('Show images', 'eventora'),
                'type'         => \Elementor\Controls_Manager::SWITCHER,
                'default'      => 'yes',
                'return_value' => 'yes',
            ]
        );
        $this->end_controls_section();
    }

    /**
     * Output.
     *
     * @return void
     */
    protected function render()
    {
        $s = $this->get_settings_for_display();
        $html = Eventora_Shortcodes::upcoming_events(
            [
                'title'      => $s['title'] ?? '',
                'limit'      => isset($s['limit']) ? (int) $s['limit'] : 5,
                'category'   => $s['category'] ?? '',
                'show_image' => ('yes' === ($s['show_image'] ?? '')) ? 'yes' : 'no',
            ]
        );
        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the template.
    }
}

/**
 * Month calendar.
 */
class Eventora_Elementor_Calendar extends Eventora_Elementor_Base
{
    /** @return string */
    public function get_name()
    {
        return 'eventora-calendar';
    }

    /** @return string */
    public function get_title()
    {
        return __('Event calendar', 'eventora');
    }

    /** @return string */
    public function get_icon()
    {
        return 'eicon-calendar';
    }

    /**
     * Controls.
     *
     * @return void
     */
    protected function register_controls()
    {
        $this->start_controls_section('content', ['label' => __('Calendar', 'eventora')]);
        $this->add_control(
            'category',
            [
                'label'   => __('Category', 'eventora'),
                'type'    => \Elementor\Controls_Manager::SELECT,
                'default' => '',
                'options' => Eventora_Elementor::category_options(),
            ]
        );
        $this->end_controls_section();
    }

    /**
     * Output.
     *
     * @return void
     */
    protected function render()
    {
        $s = $this->get_settings_for_display();
        echo Eventora_Shortcodes::calendar(['category' => $s['category'] ?? '']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the template.
    }
}

/**
 * Submit event form.
 */
class Eventora_Elementor_Submit extends Eventora_Elementor_Base
{
    /** @return string */
    public function get_name()
    {
        return 'eventora-submit';
    }

    /** @return string */
    public function get_title()
    {
        return __('Submit event form', 'eventora');
    }

    /** @return string */
    public function get_icon()
    {
        return 'eicon-form-horizontal';
    }

    /**
     * Controls.
     *
     * @return void
     */
    protected function register_controls()
    {
        $this->note_section(__('Fields and who can submit are set under Eventora > Form fields and Eventora > Settings.', 'eventora'));
    }

    /**
     * Output.
     *
     * @return void
     */
    protected function render()
    {
        echo Eventora_Shortcodes::submit_event(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the template.
    }
}

/**
 * User dashboard.
 */
class Eventora_Elementor_Dashboard extends Eventora_Elementor_Base
{
    /** @return string */
    public function get_name()
    {
        return 'eventora-dashboard';
    }

    /** @return string */
    public function get_title()
    {
        return __('Event dashboard', 'eventora');
    }

    /** @return string */
    public function get_icon()
    {
        return 'eicon-user-preferences';
    }

    /**
     * Controls.
     *
     * @return void
     */
    protected function register_controls()
    {
        $this->note_section(__('Logged-in users see and manage their own events, organizers and venues here.', 'eventora'));
    }

    /**
     * Output.
     *
     * @return void
     */
    protected function render()
    {
        echo Eventora_Shortcodes::dashboard(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the template.
    }
}
