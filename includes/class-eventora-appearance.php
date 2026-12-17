<?php
/**
 * Appearance settings: colour presets, custom colours, dark mode, corners,
 * shadows. Applied as CSS custom properties on the front end, in the
 * check-in app, the admin dashboard and the ticket emails.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Appearance
{
    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_action('wp_enqueue_scripts', [__CLASS__, 'front'], 20);
        add_action('enqueue_block_assets', [__CLASS__, 'front'], 20);
        add_action('admin_enqueue_scripts', [__CLASS__, 'admin'], 20);
        add_filter('eventora_hue', [__CLASS__, 'hue'], 5);
    }

    /**
     * Ready-made colour sets: key => [label, accent, second colour].
     *
     * @return array
     */
    public static function presets()
    {
        $presets = [
            'theme'    => [__('Theme colours', 'eventora'), '', ''],
            'indigo'   => [__('Indigo', 'eventora'), '#4f46e5', '#a21caf'],
            'ocean'    => [__('Ocean', 'eventora'), '#0369a1', '#06b6d4'],
            'emerald'  => [__('Emerald', 'eventora'), '#047857', '#14b8a6'],
            'sunset'   => [__('Sunset', 'eventora'), '#c2410c', '#db2777'],
            'rose'     => [__('Rose', 'eventora'), '#e11d48', '#9333ea'],
            'graphite' => [__('Graphite', 'eventora'), '#1f2937', '#64748b'],
            'custom'   => [__('Custom', 'eventora'), '', ''],
        ];
        /**
         * Filter the colour presets on Settings → Appearance.
         *
         * @param array $presets key => [label, accent hex, second colour hex].
         */
        return (array) apply_filters('eventora_color_presets', $presets);
    }

    /**
     * Corner styles: key => [label, radius px, small radius px].
     *
     * @return array
     */
    public static function radii()
    {
        return [
            'square' => [__('Square', 'eventora'), 4, 3],
            'soft'   => [__('Slightly rounded', 'eventora'), 10, 6],
            'round'  => [__('Rounded', 'eventora'), 16, 10],
            'extra'  => [__('Extra round', 'eventora'), 24, 14],
        ];
    }

    /**
     * Valid #rrggbb colour or ''.
     *
     * @param string $color Input.
     * @return string
     */
    public static function hex($color)
    {
        $color = (string) sanitize_hex_color((string) $color);
        if (4 === strlen($color)) {
            $color = '#' . $color[1] . $color[1] . $color[2] . $color[2] . $color[3] . $color[3];
        }
        return strtolower($color);
    }

    /**
     * Accent and second colour chosen in the settings, or null when the theme decides.
     *
     * @return array|null [accent, accent2]
     */
    public static function colors()
    {
        $preset  = (string) eventora_setting('style_preset', 'theme');
        $presets = self::presets();
        if ('custom' === $preset) {
            $accent = self::hex((string) eventora_setting('style_accent', '#4f46e5'));
            $second = self::hex((string) eventora_setting('style_accent2', '#a21caf'));
            if ('' === $accent) {
                return null;
            }
            return [$accent, '' !== $second ? $second : $accent];
        }
        if ('theme' === $preset || empty($presets[$preset][1])) {
            return null;
        }
        return [self::hex($presets[$preset][1]), self::hex($presets[$preset][2])];
    }

    /**
     * Black or white text, whichever reads better on the colour.
     *
     * @param string $hex #rrggbb.
     * @return string
     */
    public static function text_on($hex)
    {
        $hex = ltrim($hex, '#');
        if (6 !== strlen($hex)) {
            return '#ffffff';
        }
        $lum = 0;
        foreach ([0.2126, 0.7152, 0.0722] as $i => $weight) {
            $c    = hexdec(substr($hex, $i * 2, 2)) / 255;
            $c    = $c <= 0.03928 ? $c / 12.92 : pow(($c + 0.055) / 1.055, 2.4);
            $lum += $weight * $c;
        }
        // Contrast with white vs. with near-black (#111827, luminance ~0.012).
        return (1.05 / ($lum + 0.05)) >= (($lum + 0.05) / 0.062) ? '#ffffff' : '#111827';
    }

    /**
     * Hue (0-359) of a colour.
     *
     * @param string $hex #rrggbb.
     * @return int
     */
    public static function hue_of($hex)
    {
        $hex = ltrim($hex, '#');
        if (6 !== strlen($hex)) {
            return 250;
        }
        $r   = hexdec(substr($hex, 0, 2)) / 255;
        $g   = hexdec(substr($hex, 2, 2)) / 255;
        $b   = hexdec(substr($hex, 4, 2)) / 255;
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $d   = $max - $min;
        if ($d <= 0) {
            return 250;
        }
        if ($max === $r) {
            $h = fmod(($g - $b) / $d, 6);
        } elseif ($max === $g) {
            $h = ($b - $r) / $d + 2;
        } else {
            $h = ($r - $g) / $d + 4;
        }
        $h = (int) round($h * 60);
        return $h < 0 ? $h + 360 : $h;
    }

    /**
     * When category colours are off, every card uses the accent's hue.
     *
     * @param int $hue Hue.
     * @return int
     */
    public static function hue($hue)
    {
        if ((int) eventora_setting('style_category_colors', 1)) {
            return $hue;
        }
        $colors = self::colors();
        return $colors ? self::hue_of($colors[0]) : 250;
    }

    /**
     * CSS for the front end.
     *
     * @return string
     */
    public static function css()
    {
        $vars   = [];
        $colors = self::colors();
        if ($colors) {
            $vars['--eventora-accent']      = $colors[0];
            $vars['--eventora-accent-2']    = $colors[1];
            $vars['--eventora-accent-text'] = self::text_on($colors[0]);
        }
        $radii  = self::radii();
        $radius = (string) eventora_setting('style_radius', 'round');
        if ('round' !== $radius && isset($radii[$radius])) {
            $vars['--eventora-radius']    = $radii[$radius][1] . 'px';
            $vars['--eventora-radius-sm'] = $radii[$radius][2] . 'px';
        }
        $shadow = (string) eventora_setting('style_shadow', 'soft');
        if ('none' === $shadow) {
            $vars['--eventora-shadow']       = 'none';
            $vars['--eventora-shadow-hover'] = '0 0 0 1px color-mix(in srgb, currentColor 18%, transparent)';
        } elseif ('strong' === $shadow) {
            $vars['--eventora-shadow']       = '0 2px 4px rgba(15, 23, 42, .06), 0 14px 32px -8px rgba(15, 23, 42, .22)';
            $vars['--eventora-shadow-hover'] = '0 4px 8px rgba(15, 23, 42, .08), 0 26px 56px -12px rgba(15, 23, 42, .35)';
        }
        $css = '';
        if ($vars) {
            $css .= '.eventora{' . self::declarations($vars) . '}';
        }
        $dark   = '.eventora{--eventora-surface:#161b2e;--eventora-text:#e7e9f2;--eventora-soft:rgba(255,255,255,.05);--eventora-border:rgba(255,255,255,.12);--eventora-muted:rgba(231,233,242,.68);color-scheme:dark;}'
            . '.eventora input:not([type=checkbox]):not([type=radio]),.eventora select,.eventora textarea{background-color:#0f1424;color:#e7e9f2;border-color:rgba(255,255,255,.16);}'
            . '.eventora .eventora-filter input:not([type=checkbox]):not([type=radio]),.eventora .eventora-filter select{background-color:transparent;border-color:transparent;}'
            . '.eventora h2,.eventora h3,.eventora h4,.eventora h2 a,.eventora h3 a,.eventora h4 a{color:var(--eventora-text);}'
            . '.eventora .eventora-tag--price{color:hsl(var(--eventora-hue) 85% 78%);background:hsl(var(--eventora-hue) 80% 60% / .18);}';
        $scheme = (string) eventora_setting('style_scheme', 'light');
        if ('dark' === $scheme) {
            $css .= $dark;
        } elseif ('auto' === $scheme) {
            $css .= '@media (prefers-color-scheme: dark){' . $dark . '}';
        }
        /**
         * Filter the appearance CSS added after eventora.css.
         *
         * @param string $css CSS.
         */
        return (string) apply_filters('eventora_appearance_css', $css);
    }

    /**
     * Build "prop:value;" pairs (values are generated here, never user text, except sanitized hex colours).
     *
     * @param array $vars Property => value.
     * @return string
     */
    private static function declarations($vars)
    {
        $out = '';
        foreach ($vars as $prop => $value) {
            $out .= $prop . ':' . str_replace(['<', '>', '{', '}', ';'], '', (string) $value) . ';';
        }
        return $out;
    }

    /**
     * Attach the CSS to the front-end and check-in styles.
     *
     * @return void
     */
    public static function front()
    {
        static $done = false;
        if ($done) {
            return;
        }
        if (!wp_style_is('eventora', 'registered')) {
            return;
        }
        $done = true;
        $css  = self::css();
        if ('' !== $css) {
            wp_add_inline_style('eventora', $css);
        }
    }

    /**
     * CSS for the check-in app (its own stylesheet).
     *
     * @return string
     */
    public static function app_css()
    {
        $colors = self::colors();
        if (!$colors) {
            return '';
        }
        return '.eventora-app-body{' . self::declarations(
            [
                '--ea-accent'   => $colors[0],
                '--ea-accent-2' => $colors[1],
            ]
        ) . '}';
    }

    /**
     * Use the colours in the admin dashboard too.
     *
     * @return void
     */
    public static function admin()
    {
        $colors = self::colors();
        if ($colors && wp_style_is('eventora-admin-dashboard', 'enqueued')) {
            wp_add_inline_style(
                'eventora-admin-dashboard',
                '.eventora-dash{' . self::declarations(
                    [
                        '--ed-accent'   => $colors[0],
                        '--ed-accent-2' => $colors[1],
                    ]
                ) . '}'
            );
        }
    }

    /**
     * Accent colour for emails (themes' CSS colours cannot be read there).
     *
     * @return string
     */
    public static function email_accent()
    {
        $colors = self::colors();
        return $colors ? $colors[0] : '#4f46e5';
    }
}
