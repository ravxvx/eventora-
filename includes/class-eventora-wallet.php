<?php
/**
 * Apple Wallet passes and Google Wallet "Save" links for tickets.
 *
 * Both need the site owner's own credentials:
 * - Apple: a Pass Type ID certificate (.p12) and Apple's WWDR certificate
 *   from an Apple Developer account.
 * - Google: a Google Wallet issuer ID and a service account key (JSON).
 * Without them the buttons are not shown.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Wallet
{
    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_action('template_redirect', [__CLASS__, 'serve'], 3);
    }

    /* ------------------------------------------------------------------
     * Configuration
     * ------------------------------------------------------------------ */

    /**
     * Is Apple Wallet set up?
     *
     * @return bool
     */
    public static function apple_ready()
    {
        return '' !== trim((string) eventora_setting('apple_pass_type', ''))
            && '' !== trim((string) eventora_setting('apple_team_id', ''))
            && is_readable((string) eventora_setting('apple_p12_path', ''))
            && is_readable((string) eventora_setting('apple_wwdr_path', ''))
            && class_exists('ZipArchive')
            && function_exists('openssl_pkcs7_sign');
    }

    /**
     * Google service account (client_email, private_key) or null.
     *
     * @return array|null
     */
    public static function google_account()
    {
        $json = json_decode((string) eventora_setting('gwallet_key', ''), true);
        if (!is_array($json) || empty($json['client_email']) || empty($json['private_key'])) {
            return null;
        }
        return $json;
    }

    /**
     * Is Google Wallet set up?
     *
     * @return bool
     */
    public static function google_ready()
    {
        return '' !== trim((string) eventora_setting('gwallet_issuer', '')) && null !== self::google_account() && function_exists('openssl_sign');
    }

    /* ------------------------------------------------------------------
     * Buttons
     * ------------------------------------------------------------------ */

    /**
     * Apple Wallet download link (one pass, or a bundle for several tickets).
     *
     * @param string $booking Token.
     * @return string
     */
    public static function apple_url($booking)
    {
        return add_query_arg(
            [
                'eventora_wallet' => 'apple',
                'booking'         => rawurlencode($booking),
            ],
            home_url('/')
        );
    }

    /**
     * Wallet buttons for confirmed tickets.
     *
     * @param array          $rows  Confirmed attendees.
     * @param Eventora_Event $event Event.
     * @return string
     */
    public static function buttons_html($rows, $event)
    {
        if (!$rows) {
            return '';
        }
        $out = '';
        if (self::apple_ready()) {
            $out .= '<a class="eventora-button eventora-wallet eventora-wallet--apple" href="' . esc_url(self::apple_url($rows[0]->booking)) . '">' . esc_html__('Add to Apple Wallet', 'eventora') . '</a>';
        }
        if (self::google_ready()) {
            $url = self::google_url($rows, $event);
            if ($url) {
                $out .= '<a class="eventora-button eventora-wallet eventora-wallet--google" href="' . esc_url($url) . '" target="_blank" rel="noopener">' . esc_html__('Add to Google Wallet', 'eventora') . '</a>';
            }
        }
        return $out;
    }

    /* ------------------------------------------------------------------
     * Google Wallet
     * ------------------------------------------------------------------ */

    /**
     * Base64url.
     *
     * @param string $data Data.
     * @return string
     */
    private static function b64url($data)
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Localized string object.
     *
     * @param string $text Text.
     * @return array
     */
    private static function g_text($text)
    {
        return [
            'defaultValue' => [
                'language' => str_replace('_', '-', get_locale()),
                'value'    => (string) $text,
            ],
        ];
    }

    /**
     * Google Wallet class and objects for the tickets (also used by tests).
     *
     * @param array          $rows  Attendees.
     * @param Eventora_Event $event Event.
     * @return array claims payload.
     */
    public static function google_payload($rows, $event)
    {
        $issuer = preg_replace('/[^0-9]/', '', (string) eventora_setting('gwallet_issuer', ''));
        $site   = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $title  = wp_specialchars_decode(get_the_title($event->post), ENT_QUOTES);
        $host   = (string) wp_parse_url(home_url('/'), PHP_URL_HOST);
        $prefix = preg_replace('/[^A-Za-z0-9_\-]/', '_', $host);
        $class  = [
            'id'                 => $issuer . '.' . $prefix . '_event_' . $event->id,
            'issuerName'         => $site,
            'reviewStatus'       => 'UNDER_REVIEW',
            'eventName'          => self::g_text($title),
            'hexBackgroundColor' => Eventora_Appearance::email_accent(),
            'homepageUri'        => [
                'uri'         => (string) get_permalink($event->post),
                'description' => $title,
            ],
        ];
        $start = $event->start();
        $end   = $event->end();
        if ($start) {
            $class['dateTime'] = ['start' => $start->format('c')];
            if ($end) {
                $class['dateTime']['end'] = $end->format('c');
            }
        }
        if ('online' !== $event->attendance() && $event->address_text()) {
            $class['venue'] = [
                'name'    => self::g_text($event->venue() ? get_the_title($event->venue()) : $event->place_text()),
                'address' => self::g_text($event->address_text()),
            ];
        }
        $logo = (int) get_theme_mod('custom_logo') ? wp_get_attachment_image_url((int) get_theme_mod('custom_logo'), 'medium') : get_site_icon_url(256);
        if ($logo && 0 === strpos($logo, 'https://')) {
            $class['logo'] = ['sourceUri' => ['uri' => $logo]];
        }
        $objects = [];
        foreach ($rows as $row) {
            $obj = [
                'id'               => $issuer . '.' . $prefix . '_ticket_' . strtolower($row->code),
                'classId'          => $class['id'],
                'state'            => 'ACTIVE',
                'ticketHolderName' => $row->name,
                'ticketNumber'     => Eventora_Attendees::pretty_code($row->code),
                'ticketType'       => self::g_text($row->ticket_name),
                'barcode'          => [
                    'type'          => 'QR_CODE',
                    'value'         => Eventora_Attendees::checkin_url($row->code),
                    'alternateText' => Eventora_Attendees::pretty_code($row->code),
                ],
            ];
            if (!empty($row->seat)) {
                $obj['seatInfo'] = ['seat' => self::g_text($row->seat)];
            }
            $objects[] = $obj;
        }
        return [
            'eventTicketClasses' => [$class],
            'eventTicketObjects' => $objects,
        ];
    }

    /**
     * Signed JWT for "Save to Google Wallet".
     *
     * @param array          $rows  Attendees.
     * @param Eventora_Event $event Event.
     * @return string
     */
    public static function google_jwt($rows, $event)
    {
        $account = self::google_account();
        if (!$account) {
            return '';
        }
        $claims = [
            'iss'     => $account['client_email'],
            'aud'     => 'google',
            'typ'     => 'savetowallet',
            'iat'     => time(),
            'origins' => [home_url()],
            'payload' => self::google_payload($rows, $event),
        ];
        $head  = self::b64url((string) wp_json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $body  = self::b64url((string) wp_json_encode($claims));
        $key   = openssl_pkey_get_private((string) $account['private_key']);
        $sig   = '';
        if (!$key || !openssl_sign($head . '.' . $body, $sig, $key, OPENSSL_ALGO_SHA256)) {
            return '';
        }
        return $head . '.' . $body . '.' . self::b64url($sig);
    }

    /**
     * "Save to Google Wallet" URL.
     *
     * @param array          $rows  Attendees.
     * @param Eventora_Event $event Event.
     * @return string
     */
    public static function google_url($rows, $event)
    {
        $jwt = self::google_jwt($rows, $event);
        return '' !== $jwt ? 'https://pay.google.com/gp/v/save/' . $jwt : '';
    }

    /* ------------------------------------------------------------------
     * Apple Wallet
     * ------------------------------------------------------------------ */

    /**
     * Serve the .pkpass (or .pkpasses bundle).
     *
     * @return void
     */
    public static function serve()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- the booking token is the access key; read-only.
        if (!isset($_GET['eventora_wallet'], $_GET['booking']) || 'apple' !== $_GET['eventora_wallet']) {
            return;
        }
        $rows = Eventora_Attendees::by_booking(sanitize_text_field(wp_unslash($_GET['booking'])));
        // phpcs:enable
        $rows  = array_values(
            array_filter(
                $rows,
                static function ($r) {
                    return 'confirmed' === $r->status;
                }
            )
        );
        $event = $rows ? eventora_event((int) $rows[0]->event_id) : null;
        if (!$rows || !$event || !self::apple_ready()) {
            wp_die(esc_html__('This pass is not available.', 'eventora'), '', ['response' => 404]);
        }
        $passes = [];
        foreach ($rows as $row) {
            $pass = self::apple_pass($row, $event);
            if (is_wp_error($pass)) {
                wp_die(esc_html($pass->get_error_message()), '', ['response' => 500]);
            }
            $passes[$row->code] = $pass;
        }
        nocache_headers();
        if (1 === count($passes)) {
            header('Content-Type: application/vnd.apple.pkpass');
            header('Content-Disposition: attachment; filename="ticket-' . sanitize_file_name(key($passes)) . '.pkpass"');
            echo current($passes); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary file.
            exit;
        }
        $bundle = self::zip(
            array_combine(
                array_map(
                    static function ($code) {
                        return 'ticket-' . $code . '.pkpass';
                    },
                    array_keys($passes)
                ),
                array_values($passes)
            )
        );
        header('Content-Type: application/vnd.apple.pkpasses');
        header('Content-Disposition: attachment; filename="tickets.pkpasses"');
        echo $bundle; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary file.
        exit;
    }

    /**
     * pass.json content (also used by tests).
     *
     * @param object         $row   Attendee.
     * @param Eventora_Event $event Event.
     * @return array
     */
    public static function apple_pass_json($row, $event)
    {
        $site   = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $title  = wp_specialchars_decode(get_the_title($event->post), ENT_QUOTES);
        $accent = ltrim(Eventora_Appearance::email_accent(), '#');
        $rgb    = 'rgb(' . hexdec(substr($accent, 0, 2)) . ',' . hexdec(substr($accent, 2, 2)) . ',' . hexdec(substr($accent, 4, 2)) . ')';
        $start  = $event->start();
        $aux    = [
            [
                'key'   => 'ticket',
                'label' => __('Ticket', 'eventora'),
                'value' => $row->ticket_name,
            ],
            [
                'key'   => 'name',
                'label' => __('Name', 'eventora'),
                'value' => $row->name,
            ],
        ];
        if (!empty($row->seat)) {
            $aux[] = [
                'key'   => 'seat',
                'label' => __('Seat', 'eventora'),
                'value' => $row->seat,
            ];
        }
        $pass = [
            'formatVersion'      => 1,
            'passTypeIdentifier' => trim((string) eventora_setting('apple_pass_type', '')),
            'teamIdentifier'     => trim((string) eventora_setting('apple_team_id', '')),
            'serialNumber'       => $row->code,
            'organizationName'   => $site,
            /* translators: %s: event title */
            'description'        => sprintf(__('Ticket for %s', 'eventora'), $title),
            'logoText'           => $site,
            'backgroundColor'    => $rgb,
            'foregroundColor'    => 'rgb(255,255,255)',
            'labelColor'         => 'rgb(255,255,255)',
            'barcodes'           => [
                [
                    'format'          => 'PKBarcodeFormatQR',
                    'message'         => Eventora_Attendees::checkin_url($row->code),
                    'messageEncoding' => 'iso-8859-1',
                    'altText'         => Eventora_Attendees::pretty_code($row->code),
                ],
            ],
            'eventTicket'        => [
                'primaryFields'   => [
                    [
                        'key'   => 'event',
                        'label' => __('Event', 'eventora'),
                        'value' => $title,
                    ],
                ],
                'secondaryFields' => [
                    [
                        'key'   => 'date',
                        'label' => __('Date', 'eventora'),
                        'value' => $event->date_text(true),
                    ],
                    [
                        'key'   => 'place',
                        'label' => __('Place', 'eventora'),
                        'value' => $event->place_text(),
                    ],
                ],
                'auxiliaryFields' => $aux,
                'backFields'      => [
                    [
                        'key'   => 'details',
                        'label' => __('Details', 'eventora'),
                        'value' => $event->date_text() . "\n" . $event->address_text(),
                    ],
                    [
                        'key'   => 'link',
                        'label' => __('Your booking', 'eventora'),
                        'value' => Eventora_Attendees::booking_url($row->booking, $event->id),
                    ],
                ],
            ],
        ];
        if ($start) {
            $pass['relevantDate'] = $start->format('c');
        }
        $coords = Eventora_Google::event_coords($event);
        if ($coords) {
            $pass['locations'] = [
                [
                    'latitude'     => $coords[0],
                    'longitude'    => $coords[1],
                    'relevantText' => $title,
                ],
            ];
        }
        return (array) apply_filters('eventora_apple_pass', $pass, $row, $event);
    }

    /**
     * Square PNG in the accent colour with a ticket mark (icon / logo).
     *
     * @param int $size Pixels.
     * @return string PNG bytes.
     */
    private static function icon_png($size)
    {
        if (!function_exists('imagecreatetruecolor')) {
            return '';
        }
        $hex = ltrim(Eventora_Appearance::email_accent(), '#');
        $im  = imagecreatetruecolor($size, $size);
        imagesavealpha($im, true);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
        $bg = imagecolorallocate($im, hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
        $fg = imagecolorallocate($im, 255, 255, 255);
        imagefilledellipse($im, (int) ($size / 2), (int) ($size / 2), $size, $size, $bg);
        $m = (int) round($size * 0.27);
        imagefilledrectangle($im, $m, (int) round($size * 0.36), $size - $m, (int) round($size * 0.64), $fg);
        imagefilledellipse($im, $m, (int) ($size / 2), (int) round($size * 0.14), (int) round($size * 0.14), $bg);
        imagefilledellipse($im, $size - $m, (int) ($size / 2), (int) round($size * 0.14), (int) round($size * 0.14), $bg);
        ob_start();
        imagepng($im);
        return (string) ob_get_clean();
    }

    /**
     * Build a zip in memory.
     *
     * @param array $files name => bytes.
     * @return string
     */
    private static function zip($files)
    {
        if (!function_exists('wp_tempnam')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        $tmp = wp_tempnam('eventora-zip');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::OVERWRITE);
        foreach ($files as $name => $bytes) {
            $zip->addFromString($name, $bytes);
        }
        $zip->close();
        $out = (string) file_get_contents($tmp); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- temp file.
        wp_delete_file($tmp);
        return $out;
    }

    /**
     * Signed .pkpass for one ticket.
     *
     * @param object         $row   Attendee.
     * @param Eventora_Event $event Event.
     * @return string|WP_Error
     */
    public static function apple_pass($row, $event)
    {
        $files = [
            'pass.json'    => (string) wp_json_encode(self::apple_pass_json($row, $event), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'icon.png'     => self::icon_png(29),
            'icon@2x.png'  => self::icon_png(58),
            'icon@3x.png'  => self::icon_png(87),
            'logo.png'     => self::icon_png(50),
            'logo@2x.png'  => self::icon_png(100),
        ];
        $manifest = [];
        foreach ($files as $name => $bytes) {
            $manifest[$name] = sha1($bytes);
        }
        $files['manifest.json'] = (string) wp_json_encode($manifest, JSON_UNESCAPED_SLASHES);
        $signature = self::sign($files['manifest.json']);
        if (is_wp_error($signature)) {
            return $signature;
        }
        $files['signature'] = $signature;
        return self::zip($files);
    }

    /**
     * Detached PKCS#7 signature (DER) of the manifest.
     *
     * @param string $manifest manifest.json bytes.
     * @return string|WP_Error
     */
    private static function sign($manifest)
    {
        $path  = (string) eventora_setting('apple_p12_path', '');
        $pass  = (string) eventora_setting('apple_p12_pass', '');
        $data  = (string) file_get_contents($path); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local certificate file.
        $certs = [];
        if (false !== strpos($data, '-----BEGIN')) {
            // PEM file with the certificate and its private key.
            $cert = openssl_x509_read($data);
            $key  = openssl_pkey_get_private($data, $pass);
            if ($cert && $key) {
                $certs = [
                    'cert' => $cert,
                    'pkey' => $key,
                ];
            }
        } elseif (!openssl_pkcs12_read($data, $certs, $pass)) {
            $certs = [];
        }
        if (empty($certs['cert']) || empty($certs['pkey'])) {
            return new WP_Error('eventora_wallet', __('The Apple Wallet certificate could not be opened. Check the file and its password. Files exported from Keychain may use old encryption that new servers refuse: convert it to PEM (openssl pkcs12 -legacy -in pass.p12 -out pass.pem) and use the .pem file.', 'eventora'));
        }
        if (!function_exists('wp_tempnam')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        $in  = wp_tempnam('eventora-manifest');
        $out = wp_tempnam('eventora-signature');
        file_put_contents($in, $manifest); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- temp file.
        $ok = openssl_pkcs7_sign($in, $out, $certs['cert'], $certs['pkey'], [], PKCS7_BINARY | PKCS7_DETACHED, (string) eventora_setting('apple_wwdr_path', ''));
        $smime = $ok ? (string) file_get_contents($out) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- temp file.
        wp_delete_file($in);
        wp_delete_file($out);
        if (!$ok || !preg_match('/filename="?smime\.p7s"?\s*\r?\n\r?\n([A-Za-z0-9+\/=\r\n]+)/', $smime, $m)) {
            return new WP_Error('eventora_wallet', __('The Apple Wallet pass could not be signed.', 'eventora'));
        }
        return (string) base64_decode(preg_replace('/\s+/', '', $m[1])); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- S/MIME signature to DER.
    }
}
