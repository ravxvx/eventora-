<?php
/**
 * Blocks (server-rendered, same output as the shortcodes).
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Blocks
{
    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_action('init', [__CLASS__, 'register'], 20);
    }

    /**
     * Block definitions: name => [attributes, render method].
     *
     * @return array
     */
    public static function blocks()
    {
        $str  = static function ($default = '') {
            return [
                'type'    => 'string',
                'default' => $default,
            ];
        };
        $num  = static function ($default) {
            return [
                'type'    => 'number',
                'default' => $default,
            ];
        };
        $bool = static function ($default) {
            return [
                'type'    => 'boolean',
                'default' => $default,
            ];
        };
        return [
            'events'       => [
                [
                    'perPage'     => $num((int) eventora_setting('per_page', 10)),
                    'layout'      => $str((string) eventora_setting('default_layout', 'grid')),
                    'showFilters' => $bool(true),
                    'show'        => $str('upcoming'),
                    'category'    => $str(),
                    'type'        => $str(),
                    'pagination'  => $str('load_more'),
                ],
                static function ($a) {
                    return Eventora_Shortcodes::events(
                        [
                            'per_page'     => $a['perPage'],
                            'layout'       => $a['layout'],
                            'show_filters' => $a['showFilters'] ? 'yes' : 'no',
                            'show'         => $a['show'],
                            'category'     => $a['category'],
                            'type'         => $a['type'],
                            'pagination'   => $a['pagination'],
                        ]
                    );
                },
            ],
            'upcoming'     => [
                [
                    'limit'     => $num(5),
                    'category'  => $str(),
                    'showImage' => $bool(true),
                    'title'     => $str(),
                ],
                static function ($a) {
                    return Eventora_Shortcodes::upcoming_events(
                        [
                            'limit'      => $a['limit'],
                            'category'   => $a['category'],
                            'show_image' => $a['showImage'] ? 'yes' : 'no',
                            'title'      => $a['title'],
                        ]
                    );
                },
            ],
            'calendar'     => [
                ['category' => $str()],
                static function ($a) {
                    return Eventora_Shortcodes::calendar(['category' => $a['category']]);
                },
            ],
            'submit-event' => [
                [],
                static function () {
                    return Eventora_Shortcodes::submit_event();
                },
            ],
            'registration' => [
                [
                    'id' => $num(0),
                ],
                static function ($a) {
                    return Eventora_Shortcodes::registration(['id' => (int) $a['id']]);
                },
            ],
            'my-tickets'   => [
                [],
                static function () {
                    return Eventora_Shortcodes::my_tickets();
                },
            ],
            'dashboard'    => [
                [
                    'align' => [
                        'type'    => 'string',
                        'default' => 'wide',
                    ],
                ],
                static function () {
                    return Eventora_Shortcodes::dashboard();
                },
            ],
            'map'          => [
                [
                    'category' => $str(),
                    'limit'    => $num(100),
                    'height'   => $num(440),
                    'align'    => [
                        'type'    => 'string',
                        'default' => 'wide',
                    ],
                ],
                static function ($a) {
                    return Eventora_Shortcodes::map(
                        [
                            'category' => $a['category'],
                            'limit'    => (int) $a['limit'],
                            'height'   => (int) $a['height'],
                        ]
                    );
                },
            ],
            'subscribe'    => [
                [
                    'category' => $str(),
                    'title'    => $str(__('Never miss an event', 'eventora')),
                    'compact'  => $bool(false),
                ],
                static function ($a) {
                    return Eventora_Shortcodes::subscribe(
                        [
                            'category' => $a['category'],
                            'title'    => $a['title'],
                            'compact'  => $a['compact'] ? 'yes' : 'no',
                        ]
                    );
                },
            ],
            'google-calendar' => [
                [
                    'calendarId' => $str(),
                    'mode'       => $str('month'),
                    'height'     => $num(600),
                    'align'      => [
                        'type'    => 'string',
                        'default' => 'wide',
                    ],
                ],
                static function ($a) {
                    return Eventora_Shortcodes::google_calendar(
                        array_filter(
                            [
                                'id'     => $a['calendarId'],
                                'mode'   => $a['mode'],
                                'height' => (int) $a['height'],
                            ]
                        )
                    );
                },
            ],
            'organizers'   => [
                [],
                static function () {
                    return Eventora_Shortcodes::organizers([]);
                },
            ],
            'venues'       => [
                [],
                static function () {
                    return Eventora_Shortcodes::venues([]);
                },
            ],
        ];
    }

    /**
     * Register blocks and the editor script.
     *
     * @return void
     */
    public static function register()
    {
        wp_register_script(
            'eventora-blocks',
            EVENTORA_URL . 'assets/blocks.js',
            ['wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n'],
            EVENTORA_VERSION,
            true
        );
        wp_set_script_translations('eventora-blocks', 'eventora');
        $terms = get_terms(
            [
                'taxonomy'   => Eventora_Post_Types::CATEGORY,
                'hide_empty' => false,
                'number'     => 200,
            ]
        );
        $categories = [];
        if (!is_wp_error($terms)) {
            foreach ($terms as $term) {
                $categories[] = [
                    'value' => $term->slug,
                    'label' => $term->name,
                ];
            }
        }
        wp_add_inline_script('eventora-blocks', 'window.eventoraBlocks = ' . wp_json_encode(['categories' => $categories]) . ';', 'before');

        foreach (self::blocks() as $name => $def) {
            register_block_type(
                'eventora/' . $name,
                [
                    'api_version'     => 3,
                    'attributes'      => $def[0],
                    'render_callback' => static function ($attributes) use ($def) {
                        $html = (string) call_user_func($def[1], $attributes);
                        return '' === $html ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
                    },
                    'editor_script'   => 'eventora-blocks',
                    'style'           => 'eventora',
                    'supports'        => [
                        'html'  => false,
                        'align' => ['wide', 'full'],
                    ],
                ]
            );
        }
    }
}
