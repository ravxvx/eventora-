<?php
/**
 * PDF tickets and certificates of attendance.
 *
 * Links (the booking token is the key, like the booking page):
 * ?eventora_pdf=tickets&booking=TOKEN
 * ?eventora_pdf=certificate&booking=TOKEN&code=CODE
 * ?eventora_verify=CODE (public check of a certificate)
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Tickets_PDF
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

    /**
     * Link to the PDF tickets of a booking.
     *
     * @param string $booking Token.
     * @return string
     */
    public static function tickets_url($booking)
    {
        return add_query_arg(
            [
                'eventora_pdf' => 'tickets',
                'booking'      => rawurlencode($booking),
            ],
            home_url('/')
        );
    }

    /**
     * Link to one certificate.
     *
     * @param object $row Attendee.
     * @return string
     */
    public static function certificate_url($row)
    {
        return add_query_arg(
            [
                'eventora_pdf' => 'certificate',
                'booking'      => rawurlencode($row->booking),
                'code'         => rawurlencode($row->code),
            ],
            home_url('/')
        );
    }

    /**
     * Public verification link printed on certificates.
     *
     * @param string $code Ticket code.
     * @return string
     */
    public static function verify_url($code)
    {
        return add_query_arg('eventora_verify', rawurlencode($code), home_url('/'));
    }

    /**
     * Does this event offer certificates?
     *
     * @param Eventora_Event $event Event.
     * @return bool
     */
    public static function event_has_certificates($event)
    {
        return '1' === (string) $event->meta('certificate');
    }

    /**
     * Can this attendee download a certificate now?
     *
     * @param object         $row   Attendee.
     * @param Eventora_Event $event Event.
     * @return bool
     */
    public static function can_certify($row, $event)
    {
        if (!self::event_has_certificates($event) || 'confirmed' !== $row->status || !$event->has_ended()) {
            return false;
        }
        return !eventora_setting('cert_checkin', 1) || !empty($row->checked_in);
    }

    /**
     * Buttons on the booking page.
     *
     * @param array          $rows  Attendees of the booking.
     * @param Eventora_Event $event Event.
     * @return string
     */
    public static function booking_buttons_html($rows, $event)
    {
        $confirmed = array_values(
            array_filter(
                $rows,
                static function ($r) {
                    return 'confirmed' === $r->status;
                }
            )
        );
        if (!$confirmed) {
            return '';
        }
        $out = '';
        if (!$event->has_ended()) {
            $out .= '<a class="eventora-button" href="' . esc_url(self::tickets_url($confirmed[0]->booking)) . '"><span class="eventora-icon eventora-icon--ticket" aria-hidden="true"></span>' . esc_html__('Download PDF tickets', 'eventora') . '</a>';
            $out .= Eventora_Wallet::buttons_html($confirmed, $event);
        }
        foreach ($confirmed as $row) {
            if (self::can_certify($row, $event)) {
                $label = count($confirmed) > 1
                    /* translators: %s: attendee name */
                    ? sprintf(__('Certificate: %s', 'eventora'), $row->name . (count(array_unique(wp_list_pluck($confirmed, 'name'))) < count($confirmed) ? ' (' . Eventora_Attendees::pretty_code($row->code) . ')' : ''))
                    : __('Download your certificate', 'eventora');
                $out  .= '<a class="eventora-button eventora-button--primary" href="' . esc_url(self::certificate_url($row)) . '"><span class="eventora-icon eventora-icon--award" aria-hidden="true"></span>' . esc_html($label) . '</a>';
            }
        }
        return '' !== $out ? '<div class="eventora-booking-actions">' . $out . '</div>' : '';
    }

    /**
     * Serve PDFs and the verification page.
     *
     * @return void
     */
    public static function serve()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- the booking token is the access key (as on the booking page); read-only.
        if (isset($_GET['eventora_verify'])) {
            self::verify_page(sanitize_text_field(wp_unslash($_GET['eventora_verify'])));
            return;
        }
        if (!isset($_GET['eventora_pdf'], $_GET['booking'])) {
            return;
        }
        $what    = sanitize_key(wp_unslash($_GET['eventora_pdf']));
        $booking = sanitize_text_field(wp_unslash($_GET['booking']));
        $code    = isset($_GET['code']) ? sanitize_text_field(wp_unslash($_GET['code'])) : '';
        // phpcs:enable
        $rows = Eventora_Attendees::by_booking($booking);
        if (!$rows) {
            wp_die(esc_html__('We could not find this booking.', 'eventora'), '', ['response' => 404]);
        }
        $event = eventora_event((int) $rows[0]->event_id);
        if (!$event) {
            wp_die(esc_html__('We could not find this event.', 'eventora'), '', ['response' => 404]);
        }
        if ('tickets' === $what) {
            $pdf  = self::tickets_pdf($rows, $event);
            $name = sanitize_file_name($event->post->post_name . '-tickets.pdf');
        } elseif ('certificate' === $what) {
            $row = null;
            foreach ($rows as $r) {
                if ($r->code === $code) {
                    $row = $r;
                }
            }
            if (!$row || !self::can_certify($row, $event)) {
                wp_die(esc_html__('The certificate is not available for this ticket.', 'eventora'), '', ['response' => 403]);
            }
            $pdf  = self::certificate_pdf($row, $event);
            $name = sanitize_file_name('certificate-' . $event->post->post_name . '-' . $row->code . '.pdf');
        } else {
            return;
        }
        if ('' === $pdf) {
            wp_die(esc_html__('There are no confirmed tickets in this booking yet.', 'eventora'), '', ['response' => 404]);
        }
        nocache_headers();
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $name . '"');
        header('Content-Length: ' . strlen($pdf));
        header('X-Robots-Tag: noindex');
        echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PDF.
        exit;
    }

    /**
     * Accent colour for PDFs.
     *
     * @return string
     */
    private static function accent()
    {
        return Eventora_Appearance::email_accent();
    }

    /**
     * Logo file of the site (custom logo or site icon), if any.
     *
     * @return string Path or ''.
     */
    private static function logo_file()
    {
        $id = (int) get_theme_mod('custom_logo');
        if (!$id) {
            $id = (int) get_option('site_icon');
        }
        $file = $id ? get_attached_file($id) : '';
        return ($file && is_readable($file) && preg_match('/\.(jpe?g|png)$/i', $file)) ? $file : '';
    }

    /**
     * PDF with one ticket per card, three per A4 page.
     *
     * @param array          $rows  Attendees.
     * @param Eventora_Event $event Event.
     * @return string PDF bytes or '' when nothing is confirmed.
     */
    public static function tickets_pdf($rows, $event)
    {
        $rows = array_values(
            array_filter(
                $rows,
                static function ($r) {
                    return 'confirmed' === $r->status;
                }
            )
        );
        if (!$rows) {
            return '';
        }
        $pdf    = new Eventora_PDF();
        $accent = self::accent();
        $title  = wp_specialchars_decode(get_the_title($event->post), ENT_QUOTES);
        $site   = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $tz     = $event->timezone();
        $start  = (int) $event->meta('start_ts');
        $pdf->set_info(sprintf(/* translators: %s: event */ __('Tickets – %s', 'eventora'), $title), $site);
        $logo   = self::logo_file();
        $place  = 'online' === $event->attendance() ? __('Online', 'eventora') : trim(($event->venue() ? get_the_title($event->venue()) . ', ' : '') . $event->address_text(), ', ');

        foreach ($rows as $i => $row) {
            $slot = $i % 3;
            if (0 === $slot) {
                $pdf->add_page();
                $pdf->text($site, 40, 34, 9, true, '#64748b');
                $pdf->text(__('Show the QR code at the entrance, printed or on your phone.', 'eventora'), 555, 34, 9, false, '#64748b', 'right');
            }
            $y = 52 + $slot * 262;
            $x = 40;
            $w = 515;
            $h = 236;
            $pdf->rect($x, $y, $w, $h, '#ffffff', '#d7dce4', 14, 1);
            // Date stub.
            $pdf->rect($x, $y, 92, $h, $accent, null, 14);
            $pdf->rect($x + 70, $y, 22, $h, $accent);
            if ($start) {
                $pdf->text(wp_date('M', $start, $tz), $x + 46, $y + 64, 15, true, '#ffffff', 'center', 1.5);
                $pdf->text(wp_date('j', $start, $tz), $x + 46, $y + 108, 44, true, '#ffffff', 'center');
                $pdf->text(wp_date('D', $start, $tz), $x + 46, $y + 132, 12, false, '#ffffff', 'center');
                $pdf->text(wp_date('Y', $start, $tz), $x + 46, $y + 200, 10, false, '#ffffff', 'center', 1);
            }
            // Body.
            $bx = $x + 112;
            $bw = 250;
            $ty = $pdf->paragraph($title, $bx, $y + 38, $bw, 17, true, '#0f172a', 'left', 1.2, 2);
            $ty = $pdf->paragraph($event->date_text(), $bx, $ty + 2, $bw, 10.5, false, '#334155', 'left', 1.3, 2);
            if ('' !== $place) {
                $ty = $pdf->paragraph($place, $bx, $ty, $bw, 10.5, false, '#334155', 'left', 1.3, 2);
            }
            $ty += 8;
            $pdf->text(strtoupper(__('Ticket', 'eventora')), $bx, $ty + 4, 7.5, true, '#64748b', 'left', 1);
            $pdf->paragraph($row->ticket_name . (count($rows) > 1 ? '  ·  ' . sprintf(/* translators: 1: number, 2: total */ __('%1$d of %2$d', 'eventora'), $i + 1, count($rows)) : ''), $bx, $ty + 17, $bw, 11, true, '#0f172a', 'left', 1.2, 1);
            $pdf->text(strtoupper(__('Name', 'eventora')), $bx, $ty + 38, 7.5, true, '#64748b', 'left', 1);
            $pdf->paragraph($row->name, $bx, $ty + 51, $bw - 70, 11, true, '#0f172a', 'left', 1.2, 1);
            if (!empty($row->seat)) {
                $pdf->text(strtoupper(__('Seat', 'eventora')), $bx + $bw - 60, $ty + 38, 7.5, true, '#64748b', 'left', 1);
                $pdf->text($row->seat, $bx + $bw - 60, $ty + 52, 13, true, $accent);
            }
            // Tear line and QR.
            $pdf->line($x + 380, $y + 14, $x + 380, $y + $h - 14, '#cbd5e1', 1, true);
            $pdf->qr(Eventora_Attendees::checkin_url($row->code), $x + 389, $y + 36, 120);
            $pdf->text(Eventora_Attendees::pretty_code($row->code), $x + 449, $y + 172, 11, true, '#0f172a', 'center', 1.2);
            if ($logo) {
                $pdf->image($logo, $x + 429, $y + 186, 40, 0);
            } else {
                $pdf->text($site, $x + 449, $y + 200, 8, false, '#64748b', 'center');
            }
        }
        return $pdf->output();
    }

    /**
     * Certificate of attendance (A4 landscape).
     *
     * @param object         $row   Attendee.
     * @param Eventora_Event $event Event.
     * @return string
     */
    public static function certificate_pdf($row, $event)
    {
        $pdf    = new Eventora_PDF(841.89, 595.28);
        $accent = self::accent();
        $site   = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $title  = wp_specialchars_decode(get_the_title($event->post), ENT_QUOTES);
        $pdf->set_info(sprintf(/* translators: %s: name */ __('Certificate of attendance – %s', 'eventora'), $row->name), $site);
        $pdf->add_page();
        $w  = $pdf->width();
        $cx = $w / 2;

        // Frame.
        $pdf->rect(0, 0, $w, 595.28, '#fbfaf7');
        $pdf->rect(24, 24, $w - 48, 547, null, $accent, 0, 3);
        $pdf->rect(34, 34, $w - 68, 527, null, $accent, 0, 0.75);
        foreach ([[34, 34], [$w - 34, 34], [34, 561], [$w - 34, 561]] as $c) {
            $pdf->circle($c[0], $c[1], 6, $accent);
        }
        $logo = self::logo_file();
        $top  = 92;
        if ($logo) {
            $pdf->image($logo, $cx - 28, 58, 56, 0);
            $top = 140;
        }
        $heading = (string) eventora_setting('cert_title', '');
        $heading = '' !== trim($heading) ? $heading : __('Certificate of attendance', 'eventora');
        $pdf->text(strtoupper($heading), $cx, $top, 26, true, '#0f172a', 'center', 3);
        $pdf->line($cx - 60, $top + 20, $cx + 60, $top + 20, $accent, 2);
        $pdf->text(__('This certifies that', 'eventora'), $cx, $top + 62, 13, false, '#475569', 'center');
        $pdf->paragraph($row->name, 80, $top + 112, $w - 160, 36, true, $accent, 'center', 1.1, 1);
        $pdf->line($cx - 190, $top + 128, $cx + 190, $top + 128, '#cbd5e1', 0.75);
        $text = (string) eventora_setting('cert_text', '');
        $text = '' !== trim($text) ? $text : __('took part in', 'eventora');
        $pdf->text($text, $cx, $top + 160, 13, false, '#475569', 'center');
        $y = $pdf->paragraph($title, 100, $top + 194, $w - 200, 22, true, '#0f172a', 'center', 1.2, 2);
        $meta = $event->date_text();
        if ($event->place_text()) {
            $meta .= '  ·  ' . $event->place_text();
        }
        $pdf->paragraph($meta, 100, $y + 4, $w - 200, 11.5, false, '#475569', 'center', 1.3, 2);
        $hours = (string) $event->meta('cert_hours');

        // Signature, verification.
        $sy     = 488;
        $signer = (string) eventora_setting('cert_signer', '');
        $role   = (string) eventora_setting('cert_role', '');
        $pdf->line(90, $sy, 300, $sy, '#94a3b8', 0.75);
        $pdf->text('' !== $signer ? $signer : $site, 195, $sy + 16, 11, true, '#0f172a', 'center');
        $pdf->text('' !== $role ? $role : __('Organizer', 'eventora'), 195, $sy + 30, 9, false, '#64748b', 'center');
        $end = (int) $event->meta('end_ts');
        $pdf->line($w - 300, $sy, $w - 90, $sy, '#94a3b8', 0.75);
        $pdf->text(wp_date(get_option('date_format'), $end ? $end : time(), $event->timezone()), $w - 195, $sy + 16, 11, true, '#0f172a', 'center');
        $pdf->text(__('Date', 'eventora'), $w - 195, $sy + 30, 9, false, '#64748b', 'center');
        if ('' !== trim($hours)) {
            /* translators: %s: number of hours */
            $pdf->text(sprintf(__('Duration: %s hours', 'eventora'), $hours), $cx, $sy - 26, 10, false, '#475569', 'center');
        }
        $pdf->qr(self::verify_url($row->code), $cx - 34, $sy - 18, 68);
        /* translators: %s: certificate number */
        $pdf->text(sprintf(__('No. %s', 'eventora'), Eventora_Attendees::pretty_code($row->code)), $cx, $sy + 58, 8, false, '#64748b', 'center', 0.5);
        return $pdf->output();
    }

    /**
     * Public "is this certificate real?" page.
     *
     * @param string $code Ticket code.
     * @return void
     */
    private static function verify_page($code)
    {
        $row   = Eventora_Attendees::by_code(strtoupper(str_replace('-', '', $code)));
        $event = $row ? eventora_event((int) $row->event_id) : null;
        $ok    = $row && $event && self::can_certify($row, $event);
        $site  = get_bloginfo('name');
        status_header($ok ? 200 : 404);
        nocache_headers();
        header('X-Robots-Tag: noindex');
        ?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head><meta charset="<?php bloginfo('charset'); ?>"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title><?php esc_html_e('Certificate check', 'eventora'); ?> – <?php echo esc_html($site); ?></title>
<style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f1f5f9;font:16px/1.5 system-ui,sans-serif;color:#0f172a}.b{max-width:30rem;margin:1rem;padding:2rem;border-radius:16px;background:#fff;box-shadow:0 10px 30px -10px rgba(15,23,42,.2);text-align:center}.i{width:56px;height:56px;margin:0 auto 1rem;border-radius:50%;display:grid;place-items:center;font-size:28px;color:#fff;background:<?php echo $ok ? '#16a34a' : '#dc2626'; ?>}h1{margin:0 0 .5rem;font-size:1.3rem}p{margin:.25rem 0;color:#475569}strong{color:#0f172a}</style></head>
<body><div class="b">
    <div class="i" aria-hidden="true"><?php echo $ok ? '&#10003;' : '&#10005;'; ?></div>
    <?php if ($ok) : ?>
        <h1><?php esc_html_e('This certificate is valid', 'eventora'); ?></h1>
        <p><strong><?php echo esc_html($row->name); ?></strong></p>
        <p><?php echo esc_html(get_the_title($event->post)); ?></p>
        <p><?php echo esc_html($event->date_text()); ?></p>
        <p><?php echo esc_html(sprintf(/* translators: %s: number */ __('No. %s', 'eventora'), Eventora_Attendees::pretty_code($row->code))); ?> · <?php echo esc_html($site); ?></p>
    <?php else : ?>
        <h1><?php esc_html_e('We could not confirm this certificate', 'eventora'); ?></h1>
        <p><?php esc_html_e('Check the number, or contact the organizer.', 'eventora'); ?></p>
    <?php endif; ?>
</div></body></html>
        <?php
        exit;
    }
}
