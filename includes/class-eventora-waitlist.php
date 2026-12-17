<?php
/**
 * Waiting list for sold-out events, with automatic emails when places
 * become free.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Waitlist
{
    /** @var WP_Error|null */
    private static $errors = null;

    /** @var array Form values after an error. */
    private static $old = [];

    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_action('template_redirect', [__CLASS__, 'handle'], 6);
        add_action('eventora_booking_status', [__CLASS__, 'status_changed'], 20, 2);
        add_action('eventora_booking_created', [__CLASS__, 'booked'], 10, 2);
        add_action('eventora_event_fields_saved', [__CLASS__, 'process'], 30);
        add_action('eventora_hourly', [__CLASS__, 'hourly']);
        if (is_admin()) {
            add_action('add_meta_boxes_' . Eventora_Post_Types::EVENT, [__CLASS__, 'meta_box']);
            add_action('admin_post_eventora_waitlist_remove', [__CLASS__, 'admin_remove']);
        }
    }

    /**
     * Table name.
     *
     * @return string
     */
    public static function table()
    {
        global $wpdb;
        return $wpdb->prefix . 'eventora_waitlist';
    }

    /**
     * Create the table (called by Eventora_Attendees::install()).
     *
     * @return void
     */
    public static function install()
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table   = self::table();
        $charset = $wpdb->get_charset_collate();
        dbDelta(
            "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            event_id bigint(20) unsigned NOT NULL DEFAULT 0,
            name varchar(191) NOT NULL DEFAULT '',
            email varchar(191) NOT NULL DEFAULT '',
            user_id bigint(20) unsigned NOT NULL DEFAULT 0,
            qty smallint(5) unsigned NOT NULL DEFAULT 1,
            token varchar(40) NOT NULL DEFAULT '',
            status varchar(20) NOT NULL DEFAULT 'waiting',
            notified datetime DEFAULT NULL,
            created datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY  (id),
            KEY event_status (event_id,status),
            KEY email (email),
            KEY token (token)
            ) {$charset};"
        );
    }

    /**
     * Is the waiting list switched on?
     *
     * @return bool
     */
    public static function enabled()
    {
        return (bool) eventora_setting('waitlist', 1);
    }

    /**
     * Entries of an event.
     *
     * @param int    $event_id Event.
     * @param string $status   Status or '' for all but removed.
     * @return array
     */
    public static function entries($event_id, $status = '')
    {
        global $wpdb;
        $table = self::table();
        if ('' === $status) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
            return (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE event_id = %d AND status <> 'removed' ORDER BY id ASC", $event_id));
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
        return (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE event_id = %d AND status = %s ORDER BY id ASC", $event_id, $status));
    }

    /**
     * Handle the join and leave forms.
     *
     * @return void
     */
    public static function handle()
    {
        // phpcs:disable WordPress.Security.NonceVerification -- verified below / token is the key.
        if (isset($_GET['eventora_waitlist_leave'])) {
            self::leave(sanitize_text_field(wp_unslash($_GET['eventora_waitlist_leave'])));
            return;
        }
        if (!isset($_SERVER['REQUEST_METHOD']) || 'POST' !== sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) || !isset($_POST['eventora_waitlist'])) {
            return;
        }
        $event_id = absint($_POST['eventora_waitlist']);
        // phpcs:enable
        $errors = new WP_Error();
        $nonce  = isset($_POST['_eventora_wl_nonce']) ? sanitize_text_field(wp_unslash($_POST['_eventora_wl_nonce'])) : '';
        $post   = get_post($event_id);
        $event  = ($post && 'publish' === $post->post_status) ? eventora_event($post) : null;
        if (!wp_verify_nonce($nonce, 'eventora_waitlist_' . $event_id) || !$event || !self::enabled() || !$event->takes_registrations() || !$event->registration_open()) {
            return;
        }
        if (!empty($_POST['eventora_website'])) {
            return;
        }
        $name  = isset($_POST['eventora_wl_name']) ? sanitize_text_field(wp_unslash($_POST['eventora_wl_name'])) : '';
        $email = isset($_POST['eventora_wl_email']) ? sanitize_email(wp_unslash($_POST['eventora_wl_email'])) : '';
        $qty   = isset($_POST['eventora_wl_qty']) ? max(1, min(Eventora_Registration::max_per_order(), absint($_POST['eventora_wl_qty']))) : 1;
        self::$old = [
            'event' => $event_id,
            'name'  => $name,
            'email' => $email,
            'qty'   => $qty,
        ];
        if ('' === $name) {
            $errors->add('name', __('Please enter your name.', 'eventora'));
        }
        if (!is_email($email)) {
            $errors->add('email', __('Please enter a valid email address.', 'eventora'));
        }
        if ($errors->has_errors()) {
            self::$errors = $errors;
            return;
        }
        $token = self::join($event_id, $name, $email, $qty, get_current_user_id());
        wp_safe_redirect(add_query_arg('eventora_waitlisted', rawurlencode($token ? 'yes' : 'no'), get_permalink($event_id)) . '#eventora-register');
        exit;
    }

    /**
     * Add (or update) someone on the list.
     *
     * @param int    $event_id Event.
     * @param string $name     Name.
     * @param string $email    Email.
     * @param int    $qty      Places wanted.
     * @param int    $user_id  User.
     * @return string Token.
     */
    public static function join($event_id, $name, $email, $qty, $user_id = 0)
    {
        global $wpdb;
        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE event_id = %d AND email = %s AND status IN ('waiting','notified') LIMIT 1", $event_id, $email));
        if ($row) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
            $wpdb->update($table, ['name' => $name, 'qty' => $qty], ['id' => (int) $row->id]);
            return (string) $row->token;
        }
        $token = wp_generate_password(32, false, false);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table.
        $wpdb->insert(
            $table,
            [
                'event_id' => (int) $event_id,
                'name'     => $name,
                'email'    => $email,
                'user_id'  => (int) $user_id,
                'qty'      => (int) $qty,
                'token'    => $token,
                'status'   => 'waiting',
                'created'  => current_time('mysql', true),
            ]
        );
        $event = eventora_event((int) $event_id);
        if ($event) {
            $position = count(self::entries($event_id, 'waiting'));
            /* translators: %s: event title */
            $subject = sprintf(__('You are on the waiting list for %s', 'eventora'), wp_specialchars_decode(get_the_title($event->post), ENT_QUOTES));
            $html    = '<p>' . sprintf(/* translators: %s: name */ esc_html__('Hi %s,', 'eventora'), esc_html($name)) . '</p>'
                . '<p>' . esc_html(sprintf(/* translators: 1: places, 2: position */ _n('The event is sold out, so we put you on the waiting list for %1$d place (number %2$d in line).', 'The event is sold out, so we put you on the waiting list for %1$d places (number %2$d in line).', $qty, 'eventora'), $qty, $position)) . '</p>'
                . '<p>' . esc_html__('We will email you as soon as places become free. Places go to whoever books first, so be quick when you hear from us.', 'eventora') . '</p>'
                . '<p><a href="' . esc_url(get_permalink($event->post)) . '">' . esc_html(get_the_title($event->post)) . '</a> · ' . esc_html($event->date_text()) . '</p>'
                . '<p style="font-size:13px;color:#777"><a href="' . esc_url(self::leave_url($token)) . '">' . esc_html__('Leave the waiting list', 'eventora') . '</a></p>';
            Eventora_Notifications::send_html($email, $subject, $html);
        }
        do_action('eventora_waitlist_joined', $event_id, $email, $qty);
        return $token;
    }

    /**
     * "Leave the waiting list" link.
     *
     * @param string $token Token.
     * @return string
     */
    public static function leave_url($token)
    {
        return add_query_arg('eventora_waitlist_leave', $token, home_url('/'));
    }

    /**
     * Remove by token.
     *
     * @param string $token Token.
     * @return void
     */
    private static function leave($token)
    {
        global $wpdb;
        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
        $row = '' !== $token ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE token = %s LIMIT 1", $token)) : null;
        if (!$row) {
            return;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
        $wpdb->update($table, ['status' => 'removed'], ['id' => (int) $row->id]);
        wp_safe_redirect(add_query_arg('eventora_waitlisted', 'left', get_permalink((int) $row->event_id)) . '#eventora-register');
        exit;
    }

    /**
     * Someone booked: take them off the list.
     *
     * @param string $booking  Token.
     * @param int    $event_id Event.
     * @return void
     */
    public static function booked($booking, $event_id)
    {
        global $wpdb;
        $rows = Eventora_Attendees::by_booking($booking);
        if (!$rows) {
            return;
        }
        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
        $wpdb->query($wpdb->prepare("UPDATE {$table} SET status = 'booked' WHERE event_id = %d AND email = %s AND status IN ('waiting','notified')", $event_id, $rows[0]->email));
    }

    /**
     * Cancelled tickets free places.
     *
     * @param string $booking Token.
     * @param string $status  New status.
     * @return void
     */
    public static function status_changed($booking, $status)
    {
        if ('cancelled' !== $status) {
            return;
        }
        $rows = Eventora_Attendees::by_booking($booking);
        if ($rows) {
            self::process((int) $rows[0]->event_id);
        }
    }

    /**
     * Hourly: events with people waiting.
     *
     * @return void
     */
    public static function hourly()
    {
        global $wpdb;
        if (!self::enabled()) {
            return;
        }
        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table, hourly.
        $ids = (array) $wpdb->get_col("SELECT DISTINCT event_id FROM {$table} WHERE status = 'waiting' LIMIT 200");
        foreach ($ids as $id) {
            self::process((int) $id);
        }
    }

    /**
     * Email the next people in line when places are free.
     *
     * @param int $event_id Event.
     * @return int People notified.
     */
    public static function process($event_id)
    {
        global $wpdb;
        if (!self::enabled()) {
            return 0;
        }
        $post  = get_post((int) $event_id);
        $event = ($post && 'publish' === $post->post_status) ? eventora_event($post) : null;
        if (!$event || !$event->takes_registrations() || !$event->registration_open()) {
            return 0;
        }
        wp_cache_delete('counts_' . $event->id, 'eventora');
        $free = 0;
        foreach ($event->tickets() as $ticket) {
            $left = $event->ticket_left($ticket);
            if (null === $left) {
                $free = PHP_INT_MAX;
                break;
            }
            $free = max($free, $left);
        }
        $overall = $event->places_left();
        if (null !== $overall) {
            $free = min($free, $overall);
        }
        // Places already offered in the last day are kept for those people.
        $hours = max(1, (int) eventora_setting('waitlist_hours', 24));
        foreach (self::entries($event->id, 'notified') as $row) {
            if (strtotime($row->notified . ' UTC') > time() - $hours * HOUR_IN_SECONDS) {
                $free -= (int) $row->qty;
            }
        }
        if ($free <= 0) {
            return 0;
        }
        $sent  = 0;
        $table = self::table();
        foreach (self::entries($event->id, 'waiting') as $row) {
            if ((int) $row->qty > $free) {
                continue;
            }
            $free -= (int) $row->qty;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
            $wpdb->update($table, ['status' => 'notified', 'notified' => current_time('mysql', true)], ['id' => (int) $row->id]);
            self::notify($event, $row);
            $sent++;
            if ($free <= 0) {
                break;
            }
        }
        return $sent;
    }

    /**
     * "Places are free" email.
     *
     * @param Eventora_Event $event Event.
     * @param object         $row   Entry.
     * @return void
     */
    private static function notify($event, $row)
    {
        $title = wp_specialchars_decode(get_the_title($event->post), ENT_QUOTES);
        /* translators: %s: event title */
        $subject = sprintf(__('Places are free for %s', 'eventora'), $title);
        $url     = get_permalink($event->post) . '#eventora-register';
        $html    = '<p>' . sprintf(/* translators: %s: name */ esc_html__('Hi %s,', 'eventora'), esc_html($row->name)) . '</p>'
            . '<p>' . esc_html__('Good news: places have become free for an event on your waiting list.', 'eventora') . '</p>'
            . '<p><strong>' . esc_html($title) . '</strong><br>' . esc_html($event->date_text()) . '</p>'
            . '<p><a href="' . esc_url($url) . '" style="display:inline-block;padding:10px 18px;border-radius:6px;background:' . esc_attr(Eventora_Appearance::email_accent()) . ';color:#fff;text-decoration:none;font-weight:bold">' . esc_html__('Book now', 'eventora') . '</a></p>'
            . '<p style="color:#666">' . esc_html__('Places go to whoever books first.', 'eventora') . '</p>'
            . '<p style="font-size:13px;color:#777"><a href="' . esc_url(self::leave_url($row->token)) . '">' . esc_html__('Leave the waiting list', 'eventora') . '</a></p>';
        Eventora_Notifications::send_html($row->email, $subject, $html);
        do_action('eventora_waitlist_notified', $event->id, $row);
    }

    /**
     * Join form for a sold-out event.
     *
     * @param Eventora_Event $event Event.
     * @return string
     */
    public static function form_html($event)
    {
        if (!self::enabled()) {
            return '';
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- status message only.
        $done = isset($_GET['eventora_waitlisted']) ? sanitize_key(wp_unslash($_GET['eventora_waitlisted'])) : '';
        $old  = (isset(self::$old['event']) && (int) self::$old['event'] === (int) $event->id) ? self::$old : [];
        $user = wp_get_current_user();
        ob_start();
        ?>
        <div class="eventora-waitlist">
            <?php if ('yes' === $done) : ?>
                <p class="eventora-message eventora-message--success" role="status"><?php esc_html_e('You are on the waiting list. We sent you an email and will write again as soon as places are free.', 'eventora'); ?></p>
            <?php elseif ('left' === $done) : ?>
                <p class="eventora-message eventora-message--info" role="status"><?php esc_html_e('You have left the waiting list.', 'eventora'); ?></p>
            <?php else : ?>
                <h3 class="eventora-waitlist__title"><?php esc_html_e('Join the waiting list', 'eventora'); ?></h3>
                <p class="eventora-muted"><?php esc_html_e('We will email you as soon as places become free.', 'eventora'); ?></p>
                <?php if (self::$errors && $old) : ?>
                    <div class="eventora-message eventora-message--error" role="alert"><ul>
                        <?php foreach (self::$errors->get_error_messages() as $msg) : ?>
                            <li><?php echo esc_html($msg); ?></li>
                        <?php endforeach; ?>
                    </ul></div>
                <?php endif; ?>
                <form method="post" action="<?php echo esc_url(get_permalink($event->post)); ?>" class="eventora-waitlist__form">
                    <?php wp_nonce_field('eventora_waitlist_' . $event->id, '_eventora_wl_nonce'); ?>
                    <input type="hidden" name="eventora_waitlist" value="<?php echo esc_attr($event->id); ?>">
                    <div class="eventora-register-fields">
                        <div class="eventora-field">
                            <label class="eventora-label" for="eventora-wl-name"><?php esc_html_e('Your name', 'eventora'); ?></label>
                            <input type="text" class="eventora-input" id="eventora-wl-name" name="eventora_wl_name" required autocomplete="name" value="<?php echo esc_attr($old['name'] ?? ($user->exists() ? $user->display_name : '')); ?>">
                        </div>
                        <div class="eventora-field">
                            <label class="eventora-label" for="eventora-wl-email"><?php esc_html_e('Email', 'eventora'); ?></label>
                            <input type="email" class="eventora-input" id="eventora-wl-email" name="eventora_wl_email" required autocomplete="email" value="<?php echo esc_attr($old['email'] ?? ($user->exists() ? $user->user_email : '')); ?>">
                        </div>
                        <div class="eventora-field">
                            <label class="eventora-label" for="eventora-wl-qty"><?php esc_html_e('Places', 'eventora'); ?></label>
                            <select class="eventora-input" id="eventora-wl-qty" name="eventora_wl_qty">
                                <?php for ($i = 1; $i <= min(10, Eventora_Registration::max_per_order()); $i++) : ?>
                                    <option value="<?php echo esc_attr((string) $i); ?>" <?php selected((int) ($old['qty'] ?? 1), $i); ?>><?php echo esc_html((string) $i); ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>
                    <div class="eventora-hp" aria-hidden="true"><input type="text" name="eventora_website" value="" tabindex="-1" autocomplete="off"></div>
                    <p><button type="submit" class="eventora-button eventora-button--primary"><?php esc_html_e('Notify me', 'eventora'); ?></button></p>
                </form>
            <?php endif; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    /* ------------------------------------------------------------------
     * Admin
     * ------------------------------------------------------------------ */

    /**
     * Box on the event screen (only when someone is waiting).
     *
     * @param WP_Post $post Event.
     * @return void
     */
    public static function meta_box($post)
    {
        if (self::entries($post->ID)) {
            add_meta_box('eventora-waitlist', __('Waiting list', 'eventora'), [__CLASS__, 'box'], Eventora_Post_Types::EVENT, 'normal', 'default');
        }
    }

    /**
     * Box markup.
     *
     * @param WP_Post $post Event.
     * @return void
     */
    public static function box($post)
    {
        $labels = [
            'waiting'  => __('Waiting', 'eventora'),
            'notified' => __('Emailed: places free', 'eventora'),
            'booked'   => __('Booked', 'eventora'),
        ];
        ?>
        <table class="widefat striped">
            <thead><tr><th>#</th><th><?php esc_html_e('Name', 'eventora'); ?></th><th><?php esc_html_e('Email', 'eventora'); ?></th><th><?php esc_html_e('Places', 'eventora'); ?></th><th><?php esc_html_e('Status', 'eventora'); ?></th><th><?php esc_html_e('Joined', 'eventora'); ?></th><th></th></tr></thead>
            <tbody>
                <?php foreach (self::entries($post->ID) as $i => $row) : ?>
                    <tr>
                        <td><?php echo esc_html((string) ($i + 1)); ?></td>
                        <td><?php echo esc_html($row->name); ?></td>
                        <td><a href="<?php echo esc_url('mailto:' . $row->email); ?>"><?php echo esc_html($row->email); ?></a></td>
                        <td><?php echo esc_html((string) $row->qty); ?></td>
                        <td><?php echo esc_html($labels[$row->status] ?? $row->status); ?></td>
                        <td><?php echo esc_html(Eventora_Attendees::local_time($row->created)); ?></td>
                        <td><a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=eventora_waitlist_remove&id=' . (int) $row->id), 'eventora_waitlist_remove_' . (int) $row->id)); ?>"><?php esc_html_e('Remove', 'eventora'); ?></a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <p class="description"><?php esc_html_e('When tickets are cancelled or you add places, the next people in line get an email automatically.', 'eventora'); ?></p>
        <?php
    }

    /**
     * Remove an entry from the admin box.
     *
     * @return void
     */
    public static function admin_remove()
    {
        global $wpdb;
        $id = isset($_GET['id']) ? absint($_GET['id']) : 0;
        check_admin_referer('eventora_waitlist_remove_' . $id);
        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id));
        if (!$row || !current_user_can('edit_post', (int) $row->event_id)) {
            wp_die(esc_html__('Sorry, you are not allowed to do that.', 'eventora'));
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
        $wpdb->update($table, ['status' => 'removed'], ['id' => $id]);
        wp_safe_redirect(get_edit_post_link((int) $row->event_id, 'url') . '#eventora-waitlist');
        exit;
    }

    /**
     * Rows for the privacy exporter / eraser.
     *
     * @param string $email Email.
     * @return array
     */
    public static function by_email($email)
    {
        global $wpdb;
        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
        return (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE email = %s", $email));
    }

    /**
     * Erase by email.
     *
     * @param string $email Email.
     * @return int Rows removed.
     */
    public static function erase($email)
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
        return (int) $wpdb->delete(self::table(), ['email' => $email]);
    }
}
