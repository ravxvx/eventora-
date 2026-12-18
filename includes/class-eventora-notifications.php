<?php
/**
 * Attendee emails: tickets, payment reminders, event reminders,
 * follow-ups and messages to all attendees.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Notifications
{
    const CRON = 'eventora_hourly';

    /** @var array cid => PNG data for the next email. */
    private static $embeds = [];

    /** @var array File name => bytes attached to the next email. */
    private static $attachments = [];

    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_action('eventora_booking_status', [__CLASS__, 'status_changed'], 10, 2);
        add_action(self::CRON, [__CLASS__, 'hourly']);
        add_action('init', [__CLASS__, 'schedule']);
    }

    /**
     * Make sure the hourly job exists.
     *
     * @return void
     */
    public static function schedule()
    {
        if (!wp_next_scheduled(self::CRON)) {
            wp_schedule_event(time() + 300, 'hourly', self::CRON);
        }
    }

    /**
     * Default texts (site owners change them in the settings).
     *
     * @return array
     */
    public static function default_texts()
    {
        return [
            'mk_reminder_subject' => __('Reminder: {event} starts soon', 'eventora'),
            'mk_reminder_text'    => __("Hi {name},\n\nThis is a friendly reminder that {event} starts on {date}.\n\nWhere: {place}\n\nYour tickets: {tickets_url}\n\nSee you there!", 'eventora'),
            'mk_followup_subject' => __('Thank you for coming to {event}', 'eventora'),
            'mk_followup_text'    => __("Hi {name},\n\nThank you for joining us at {event}. We hope you enjoyed it!\n\nSee what is coming up next: {events_url}", 'eventora'),
        ];
    }

    /**
     * Fill placeholders.
     *
     * @param string $text Text.
     * @param object $row  Attendee.
     * @return string
     */
    public static function fill($text, $row)
    {
        $post  = get_post((int) $row->event_id);
        $event = $post ? eventora_event($post) : null;
        $list  = (int) eventora_setting('page_listings');
        $map   = [
            '{name}'        => $row->name,
            '{event}'       => $post ? wp_specialchars_decode(get_the_title($post), ENT_QUOTES) : '',
            '{date}'        => $event ? $event->date_text() : '',
            '{place}'       => ($event && '' !== $event->place_text()) ? $event->place_text() : __('see the event page', 'eventora'),
            '{event_url}'   => $post ? get_permalink($post) : '',
            '{tickets_url}' => Eventora_Attendees::booking_url($row->booking, (int) $row->event_id),
            '{events_url}'  => $list ? get_permalink($list) : home_url('/'),
            '{site}'        => wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES),
            '{join_url}'    => 'confirmed' === $row->status ? self::join_url((int) $row->event_id) : '',
            '{survey_url}'  => Eventora_Feedback::survey_url($row->booking, (int) $row->event_id),
            '{certificate_url}' => ($event && Eventora_Tickets_PDF::can_certify($row, $event)) ? Eventora_Tickets_PDF::certificate_url($row) : '',
        ];
        return strtr((string) $text, $map);
    }

    /**
     * Booking status changed (admin, payment, cancellation).
     *
     * @param string $booking Token.
     * @param string $status  New status.
     * @return void
     */
    public static function status_changed($booking, $status)
    {
        if ('confirmed' === $status) {
            self::booking_confirmed($booking);
            $rows = Eventora_Attendees::by_booking($booking);
            // Paid online: the organizer hears about it once the money is in.
            if ($rows && 'woocommerce' === $rows[0]->payment) {
                self::organizer_new_booking($booking);
            }
        } elseif ('cancelled' === $status) {
            self::booking_cancelled($booking);
        }
    }

    /**
     * Tickets with QR codes.
     *
     * @param string $booking Token.
     * @return void
     */
    public static function booking_confirmed($booking)
    {
        $rows = array_values(
            array_filter(
                Eventora_Attendees::by_booking($booking),
                static function ($r) {
                    return 'confirmed' === $r->status;
                }
            )
        );
        if (!$rows || !eventora_setting('mk_tickets_email', 1)) {
            return;
        }
        // WooCommerce's own order email carries the tickets when the owner prefers one email.
        if ('woocommerce' === $rows[0]->payment && (int) $rows[0]->order_id && !eventora_setting('woo_own_email', 0) && eventora_setting('woo_email_tickets', 1) && Eventora_Woo::available()) {
            return;
        }
        $first = $rows[0];
        $post  = get_post((int) $first->event_id);
        $event = $post ? eventora_event($post) : null;
        if (!$event) {
            return;
        }
        $title = wp_specialchars_decode(get_the_title($post), ENT_QUOTES);
        /* translators: %s: event title */
        $subject = sprintf(__('Your tickets for %s', 'eventora'), $title);

        $html  = '<p>' . sprintf(
            /* translators: %s: name */
            esc_html__('Hi %s,', 'eventora'),
            esc_html($first->name)
        ) . '</p>';
        $html .= '<p>' . esc_html__('You are registered. Show the QR code at the entrance (on your phone or printed).', 'eventora') . '</p>';
        $html .= self::event_block($event, true);
        foreach ($rows as $i => $row) {
            $cid  = 'eventora-qr-' . $row->code;
            $png  = Eventora_QR::png(Eventora_Attendees::checkin_url($row->code), 5);
            $html .= '<table role="presentation" cellpadding="0" cellspacing="0" style="border:1px solid #ddd;border-radius:8px;margin:12px 0;width:100%;max-width:520px"><tr>';
            if ($png) {
                self::$embeds[$cid] = $png;
                $html .= '<td style="padding:12px;width:170px"><img src="cid:' . esc_attr($cid) . '" width="160" height="160" alt="' . esc_attr__('Ticket QR code', 'eventora') . '"></td>';
            }
            $html .= '<td style="padding:12px;font-family:Arial,sans-serif;font-size:14px;vertical-align:top">';
            $html .= '<strong>' . esc_html($row->ticket_name) . '</strong>';
            if (count($rows) > 1) {
                /* translators: 1: number, 2: total */
                $html .= ' <span style="color:#666">' . esc_html(sprintf(__('(%1$d of %2$d)', 'eventora'), $i + 1, count($rows))) . '</span>';
            }
            if (!empty($row->seat)) {
                /* translators: %s: seat */
                $html .= '<br><strong>' . esc_html(sprintf(__('Seat %s', 'eventora'), $row->seat)) . '</strong>';
            }
            $html .= '<br>' . esc_html($row->name);
            $html .= '<br><span style="font-family:monospace;font-size:16px;letter-spacing:2px">' . esc_html(Eventora_Attendees::pretty_code($row->code)) . '</span>';
            $html .= '</td></tr></table>';
        }
        $gcal  = eventora_setting('gcal_email', 1) ? $event->google_calendar_url() : '';
        $html .= '<p><a href="' . esc_url(Eventora_Attendees::booking_url($booking, $event->id)) . '">' . esc_html__('View or print your tickets', 'eventora') . '</a>'
            . ($gcal ? ' · <a href="' . esc_url($gcal) . '">' . esc_html__('Add to Google Calendar', 'eventora') . '</a>' : '')
            . ' · <a href="' . esc_url($event->ics_url()) . '">' . esc_html($gcal ? __('Apple / Outlook (.ics)', 'eventora') : __('Add to calendar', 'eventora')) . '</a></p>';
        $wallet = Eventora_Wallet::buttons_html($rows, $event);
        if ('' !== $wallet) {
            $html .= '<p>' . str_replace('class="eventora-button', 'style="display:inline-block;margin:0 8px 8px 0;padding:8px 14px;border-radius:6px;background:#111;color:#fff;text-decoration:none" class="eventora-button', $wallet) . '</p>';
        }
        if (eventora_setting('pdf_tickets_email', 1)) {
            $pdf = Eventora_Tickets_PDF::tickets_pdf($rows, $event);
            if ('' !== $pdf) {
                self::$attachments[sanitize_file_name($post->post_name . '-tickets.pdf')] = $pdf;
                $html .= '<p style="color:#666;font-size:13px">' . esc_html__('Your tickets are also attached as a PDF.', 'eventora') . '</p>';
            }
        }
        self::send_html($first->email, $subject, $html);
    }

    /**
     * Places reserved, payment needed.
     *
     * @param string $booking Token.
     * @return void
     */
    public static function booking_pending($booking)
    {
        $rows = Eventora_Attendees::by_booking($booking);
        if (!$rows) {
            return;
        }
        $first = $rows[0];
        $post  = get_post((int) $first->event_id);
        $event = $post ? eventora_event($post) : null;
        if (!$event) {
            return;
        }
        $due = 0.0;
        foreach ($rows as $row) {
            $due += (float) $row->price;
        }
        $title = wp_specialchars_decode(get_the_title($post), ENT_QUOTES);
        /* translators: %s: event title */
        $subject = sprintf(__('Your booking for %s: payment needed', 'eventora'), $title);
        $html    = '<p>' . sprintf(
            /* translators: %s: name */
            esc_html__('Hi %s,', 'eventora'),
            esc_html($first->name)
        ) . '</p>';
        $html   .= '<p>' . sprintf(
            /* translators: 1: number of places, 2: amount */
            esc_html__('We reserved %1$d place(s) for you. Amount to pay: %2$s.', 'eventora'),
            count($rows),
            esc_html(Eventora_Attendees::money($due, $first->currency))
        ) . '</p>';
        $html   .= wpautop(wp_kses_post((string) eventora_setting('reg_offline_text')));
        $html   .= self::event_block($event, false);
        $html   .= '<p>' . esc_html__('Your tickets with QR codes will be sent as soon as the payment is confirmed.', 'eventora') . '</p>';
        $html   .= '<p><a href="' . esc_url(Eventora_Attendees::booking_url($booking, $event->id)) . '">' . esc_html__('View your booking', 'eventora') . '</a></p>';
        self::send_html($first->email, $subject, $html);
    }

    /**
     * Booking cancelled.
     *
     * @param string $booking Token.
     * @return void
     */
    public static function booking_cancelled($booking)
    {
        $rows = Eventora_Attendees::by_booking($booking);
        if (!$rows) {
            return;
        }
        $first = $rows[0];
        $post  = get_post((int) $first->event_id);
        if (!$post) {
            return;
        }
        $title = wp_specialchars_decode(get_the_title($post), ENT_QUOTES);
        /* translators: %s: event title */
        $subject = sprintf(__('Your booking for %s was cancelled', 'eventora'), $title);
        $html    = '<p>' . sprintf(
            /* translators: %s: name */
            esc_html__('Hi %s,', 'eventora'),
            esc_html($first->name)
        ) . '</p>';
        $html   .= '<p>' . sprintf(
            /* translators: %s: event title */
            esc_html__('Your booking for “%s” was cancelled. If this is a mistake, please contact us.', 'eventora'),
            esc_html($title)
        ) . '</p>';
        self::send_html($first->email, $subject, $html);

        $to = self::organizer_emails($post);
        if ($to && eventora_setting('reg_notify_organizer')) {
            /* translators: 1: name, 2: event title */
            $line = sprintf(__('%1$s cancelled their booking for “%2$s”.', 'eventora'), $first->name . ' <' . $first->email . '>', $title);
            /* translators: %s: event title */
            self::send_text($to, sprintf(__('Booking cancelled: %s', 'eventora'), $title), $line . "\n\n" . self::attendees_admin_url((int) $post->ID));
        }
    }

    /**
     * Tell the event's author (and the site owner) about a new booking.
     *
     * @param string $booking Token.
     * @return void
     */
    public static function organizer_new_booking($booking)
    {
        if (!eventora_setting('reg_notify_organizer')) {
            return;
        }
        $rows = Eventora_Attendees::by_booking($booking);
        if (!$rows) {
            return;
        }
        $first = $rows[0];
        $post  = get_post((int) $first->event_id);
        if (!$post) {
            return;
        }
        $to = self::organizer_emails($post);
        if (!$to) {
            return;
        }
        $title    = wp_specialchars_decode(get_the_title($post), ENT_QUOTES);
        $statuses = Eventora_Attendees::statuses();
        $tickets  = [];
        foreach ($rows as $row) {
            $tickets[$row->ticket_name] = ($tickets[$row->ticket_name] ?? 0) + 1;
        }
        $lines = [
            /* translators: %s: event title */
            sprintf(__('New booking for “%s”', 'eventora'), $title),
            '',
            /* translators: %s: name and email */
            sprintf(__('Name: %s', 'eventora'), $first->name . ' <' . $first->email . '>'),
        ];
        if ($first->phone) {
            /* translators: %s: phone */
            $lines[] = sprintf(__('Phone: %s', 'eventora'), $first->phone);
        }
        foreach ($tickets as $name => $n) {
            $lines[] = $n . ' × ' . $name;
        }
        /* translators: %s: status */
        $lines[] = sprintf(__('Status: %s', 'eventora'), $statuses[$first->status] ?? $first->status);
        $counts  = Eventora_Attendees::counts((int) $post->ID);
        /* translators: %d: number */
        $lines[] = sprintf(__('Places booked so far: %d', 'eventora'), $counts['taken']);
        $lines[] = '';
        $lines[] = self::attendees_admin_url((int) $post->ID);
        /* translators: %s: event title */
        self::send_text($to, sprintf(__('New booking: %s', 'eventora'), $title), implode("\n", $lines));
    }

    /**
     * Who gets organizer emails.
     *
     * @param WP_Post $post Event.
     * @return string[]
     */
    private static function organizer_emails($post)
    {
        $to     = [];
        $author = get_userdata((int) $post->post_author);
        if ($author) {
            $to[] = $author->user_email;
        }
        $admin = (string) eventora_setting('email_admin_to');
        $to[]  = $admin ? $admin : (string) get_option('admin_email');
        return array_values(array_unique(array_filter($to)));
    }

    /**
     * Where organizers see the attendees.
     *
     * @param int $event_id Event.
     * @return string
     */
    private static function attendees_admin_url($event_id)
    {
        return admin_url('edit.php?post_type=' . Eventora_Post_Types::EVENT . '&page=eventora-attendees&event_id=' . (int) $event_id);
    }

    /**
     * Event summary for emails.
     *
     * @param Eventora_Event $event Event.
     * @return string
     */
    private static function event_block($event, $with_link = false)
    {
        $html  = '<p style="font-family:Arial,sans-serif"><strong><a href="' . esc_url(get_permalink($event->post)) . '">' . esc_html(get_the_title($event->post)) . '</a></strong><br>';
        $html .= esc_html($event->date_text());
        if ($event->place_text()) {
            $html .= '<br>' . esc_html($event->place_text());
        }
        if ('offline' !== $event->attendance()) {
            $url = $with_link ? (string) $event->meta('online_url') : $event->online_url_public();
            if ($url) {
                $html .= '<br><a href="' . esc_url($url) . '">' . esc_html__('Join online', 'eventora') . '</a> <span style="color:#777;font-size:13px">' . esc_html($url) . '</span>';
            } elseif ($event->online_private()) {
                $html .= '<br><span style="color:#777">' . esc_html__('The link to join online comes with your tickets once the booking is confirmed.', 'eventora') . '</span>';
            }
        }
        return $html . '</p>';
    }

    /**
     * Meeting link of an online or hybrid event (for ticket holders).
     *
     * @param int $event_id Event.
     * @return string
     */
    public static function join_url($event_id)
    {
        $event = eventora_event($event_id);
        if (!$event || 'offline' === $event->attendance()) {
            return '';
        }
        return (string) $event->meta('online_url');
    }

    /**
     * Send an HTML email (with embedded QR images, if any).
     *
     * @param string $to      Recipient.
     * @param string $subject Subject.
     * @param string $inner   Body HTML.
     * @return bool
     */
    public static function send_html($to, $subject, $inner)
    {
        $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $body = '<!DOCTYPE html><html><body style="margin:0;padding:16px;background:#f6f6f6"><div style="max-width:600px;margin:0 auto;background:#fff;padding:24px;border-top:4px solid ' . esc_attr(Eventora_Appearance::email_accent()) . ';border-radius:8px;font-family:Arial,sans-serif;font-size:15px;line-height:1.5;color:#222">'
            . $inner
            . '<p style="color:#777;font-size:13px;border-top:1px solid #eee;padding-top:12px;margin-top:24px">' . esc_html($site) . ' · <a href="' . esc_url(home_url('/')) . '">' . esc_html(wp_parse_url(home_url('/'), PHP_URL_HOST)) . '</a></p>'
            . '</div></body></html>';
        $email = apply_filters(
            'eventora_attendee_email',
            [
                'to'      => $to,
                'subject' => $subject,
                'body'    => $body,
                'headers' => ['Content-Type: text/html; charset=UTF-8'],
            ]
        );
        add_action('phpmailer_init', [__CLASS__, 'embed']);
        $sent = !empty($email['to']) && wp_mail($email['to'], $email['subject'], $email['body'], $email['headers']);
        remove_action('phpmailer_init', [__CLASS__, 'embed']);
        self::$embeds      = [];
        self::$attachments = [];
        return $sent;
    }

    /**
     * Attach the QR images referenced by cid:.
     *
     * @param object $phpmailer PHPMailer.
     * @return void
     */
    public static function embed($phpmailer)
    {
        foreach (self::$embeds as $cid => $png) {
            $phpmailer->addStringEmbeddedImage($png, $cid, $cid . '.png', 'base64', 'image/png');
        }
        foreach (self::$attachments as $name => $bytes) {
            $phpmailer->addStringAttachment($bytes, $name, 'base64', 'application/pdf');
        }
    }

    /**
     * Plain-text email.
     *
     * @param string|array $to      Recipient(s).
     * @param string       $subject Subject.
     * @param string       $body    Body.
     * @return bool
     */
    public static function send_text($to, $subject, $body)
    {
        $body .= "\n\n— " . wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES) . ' · ' . home_url('/');
        return wp_mail($to, $subject, $body);
    }

    /**
     * Plain text turned into simple HTML (links clickable).
     *
     * @param string $text Text.
     * @return string
     */
    private static function text_to_html($text)
    {
        return wpautop(make_clickable(esc_html($text)));
    }

    /**
     * Hourly: reminders, follow-ups, expired online-payment holds.
     *
     * @return void
     */
    public static function hourly()
    {
        self::send_reminders();
        self::send_followups();
        Eventora_Woo::release_stale();
    }

    /**
     * Events whose start (or end) timestamp falls in a window.
     *
     * @param string $key  _eventora_start_ts|_eventora_end_ts.
     * @param int    $from From.
     * @param int    $to   To.
     * @return int[]
     */
    private static function events_between($key, $from, $to)
    {
        return array_map(
            'intval',
            get_posts(
                [
                    'post_type'      => Eventora_Post_Types::EVENT,
                    'post_status'    => 'publish',
                    'posts_per_page' => 200,
                    'fields'         => 'ids',
                    'no_found_rows'  => true,
                    'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- hourly cron.
                        [
                            'key'     => $key,
                            'value'   => [$from, $to],
                            'compare' => 'BETWEEN',
                            'type'    => 'NUMERIC',
                        ],
                    ],
                ]
            )
        );
    }

    /**
     * Group rows by booking.
     *
     * @param array $rows Attendees.
     * @return array token => rows
     */
    private static function by_booking($rows)
    {
        $out = [];
        foreach ($rows as $row) {
            $out[$row->booking][] = $row;
        }
        return $out;
    }

    /**
     * "Your event starts soon" emails.
     *
     * @return int Emails sent.
     */
    public static function send_reminders()
    {
        $hours = (int) eventora_setting('mk_reminder_hours', 24);
        if ($hours <= 0) {
            return 0;
        }
        $now    = time();
        $events = self::events_between('_eventora_start_ts', $now, $now + $hours * HOUR_IN_SECONDS);
        $sent   = 0;
        $texts  = self::default_texts();
        foreach ($events as $event_id) {
            if ('cancelled' === get_post_meta($event_id, '_eventora_event_status', true)) {
                continue;
            }
            $start  = (int) get_post_meta($event_id, '_eventora_start_ts', true);
            $result = Eventora_Attendees::query(
                [
                    'event_id' => $event_id,
                    'status'   => 'confirmed',
                    'limit'    => 2000,
                ]
            );
            $rows = array_filter(
                $result['rows'],
                static function ($r) {
                    return !(int) $r->reminder_sent;
                }
            );
            foreach (self::by_booking($rows) as $group) {
                $ids   = array_map('intval', wp_list_pluck($group, 'id'));
                $first = $group[0];
                // Booked inside the reminder window: they just got their tickets.
                if (strtotime($first->created . ' UTC') > $start - $hours * HOUR_IN_SECONDS) {
                    Eventora_Attendees::update($ids, ['reminder_sent' => 1]);
                    continue;
                }
                $subject = self::fill((string) eventora_setting('mk_reminder_subject', $texts['mk_reminder_subject']), $first);
                $body    = self::fill((string) eventora_setting('mk_reminder_text', $texts['mk_reminder_text']), $first);
                $join    = self::join_url((int) $event_id);
                if ($join && false === strpos($body, $join)) {
                    /* translators: %s: meeting link */
                    $body .= "\n\n" . sprintf(__('Join online: %s', 'eventora'), $join);
                }
                self::send_html($first->email, $subject, self::text_to_html($body));
                Eventora_Attendees::update($ids, ['reminder_sent' => 1]);
                $sent++;
                if ($sent >= 200) {
                    return $sent;
                }
            }
        }
        return $sent;
    }

    /**
     * "Thank you for coming" emails after the event.
     *
     * @return int Emails sent.
     */
    public static function send_followups()
    {
        $hours = (int) eventora_setting('mk_followup_hours', 0);
        if ($hours <= 0) {
            return 0;
        }
        $now    = time();
        $events = self::events_between('_eventora_end_ts', $now - $hours * HOUR_IN_SECONDS - 7 * DAY_IN_SECONDS, $now - $hours * HOUR_IN_SECONDS);
        $sent   = 0;
        $texts  = self::default_texts();
        $only   = (bool) eventora_setting('mk_followup_checked_in');
        foreach ($events as $event_id) {
            if ('cancelled' === get_post_meta($event_id, '_eventora_event_status', true)) {
                continue;
            }
            $result = Eventora_Attendees::query(
                [
                    'event_id' => $event_id,
                    'status'   => 'confirmed',
                    'limit'    => 2000,
                ]
            );
            $rows = array_filter(
                $result['rows'],
                static function ($r) {
                    return !(int) $r->followup_sent;
                }
            );
            foreach (self::by_booking($rows) as $group) {
                $ids     = array_map('intval', wp_list_pluck($group, 'id'));
                $first   = $group[0];
                $arrived = array_filter(wp_list_pluck($group, 'checked_in'));
                if ($only && !$arrived) {
                    Eventora_Attendees::update($ids, ['followup_sent' => 1]);
                    continue;
                }
                $subject = self::fill((string) eventora_setting('mk_followup_subject', $texts['mk_followup_subject']), $first);
                $body    = self::fill((string) eventora_setting('mk_followup_text', $texts['mk_followup_text']), $first);
                $event   = eventora_event((int) $event_id);
                if ($event && Eventora_Feedback::can_answer($group, $event) && false === strpos($body, '#eventora-survey')) {
                    /* translators: %s: link */
                    $body .= "\n\n" . sprintf(__('Tell us how it was (takes a minute): %s', 'eventora'), Eventora_Feedback::survey_url($first->booking, (int) $event_id));
                }
                foreach ($event ? $group : [] as $r) {
                    if (Eventora_Tickets_PDF::can_certify($r, $event) && false === strpos($body, Eventora_Tickets_PDF::certificate_url($r))) {
                        /* translators: 1: name, 2: link */
                        $body .= "\n\n" . sprintf(__('Certificate of attendance for %1$s: %2$s', 'eventora'), $r->name, Eventora_Tickets_PDF::certificate_url($r));
                    }
                }
                self::send_html($first->email, $subject, self::text_to_html($body));
                Eventora_Attendees::update($ids, ['followup_sent' => 1]);
                $sent++;
                if ($sent >= 200) {
                    return $sent;
                }
            }
        }
        return $sent;
    }

    /**
     * Message to the attendees of an event (one email per address).
     *
     * @param int    $event_id Event.
     * @param string $who      confirmed|all|checked_in|not_arrived.
     * @param string $subject  Subject with placeholders.
     * @param string $message  Message with placeholders.
     * @return int Emails sent.
     */
    public static function broadcast($event_id, $who, $subject, $message)
    {
        $result = Eventora_Attendees::query(
            [
                'event_id' => $event_id,
                'limit'    => 5000,
                'order'    => 'id ASC',
            ]
        );
        $seen = [];
        $sent = 0;
        foreach ($result['rows'] as $row) {
            if ('cancelled' === $row->status || isset($seen[strtolower($row->email)])) {
                continue;
            }
            if ('confirmed' === $who && 'confirmed' !== $row->status) {
                continue;
            }
            if ('checked_in' === $who && !$row->checked_in) {
                continue;
            }
            if ('not_arrived' === $who && ('confirmed' !== $row->status || $row->checked_in)) {
                continue;
            }
            $seen[strtolower($row->email)] = true;
            if (self::send_html($row->email, self::fill($subject, $row), self::text_to_html(self::fill($message, $row)))) {
                $sent++;
            }
        }
        return $sent;
    }
}
