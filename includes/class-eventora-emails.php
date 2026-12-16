<?php
/**
 * Email notifications.
 *
 * @package Eventora
 */

if (!defined('ABSPATH')) {
    exit;
}

class Eventora_Emails
{
    /**
     * Hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_action('transition_post_status', [__CLASS__, 'transition'], 10, 3);
    }

    /**
     * A new item was submitted on the front end.
     *
     * @param int $post_id Post.
     * @return void
     */
    public static function submitted($post_id)
    {
        $post = get_post($post_id);
        if (!$post) {
            return;
        }
        $site   = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $author = get_userdata((int) $post->post_author);
        $kind   = self::kind($post);
        $date   = '';
        if (Eventora_Post_Types::EVENT === $post->post_type) {
            $event = eventora_event($post);
            $date  = $event ? $event->date_text() : '';
        }

        if (eventora_setting('email_admin_new') && !user_can((int) $post->post_author, 'edit_others_posts')) {
            $to = eventora_setting('email_admin_to') ? eventora_setting('email_admin_to') : get_option('admin_email');
            $subject = 'pending' === $post->post_status
                /* translators: 1: site name, 2: item kind (event/organizer/venue), 3: title */
                ? sprintf(__('[%1$s] New %2$s waiting for approval: %3$s', 'eventora'), $site, $kind, $post->post_title)
                /* translators: 1: site name, 2: item kind, 3: title */
                : sprintf(__('[%1$s] New %2$s published: %3$s', 'eventora'), $site, $kind, $post->post_title);
            $lines = [
                /* translators: %s: title */
                sprintf(__('Title: %s', 'eventora'), $post->post_title),
            ];
            if ($date) {
                /* translators: %s: date */
                $lines[] = sprintf(__('Date: %s', 'eventora'), $date);
            }
            if ($author) {
                /* translators: 1: name, 2: email */
                $lines[] = sprintf(__('Submitted by: %1$s (%2$s)', 'eventora'), $author->display_name, $author->user_email);
            }
            $lines[] = '';
            $lines[] = 'pending' === $post->post_status ? __('Review and approve it here:', 'eventora') : __('Edit it here:', 'eventora');
            $lines[] = admin_url('post.php?post=' . $post->ID . '&action=edit');
            self::send($to, $subject, $lines, $post);
        }

        if (eventora_setting('email_author_received') && $author && !user_can($author, 'edit_others_posts')) {
            $subject = sprintf(
                /* translators: 1: site name, 2: title */
                __('[%1$s] We received “%2$s”', 'eventora'),
                $site,
                $post->post_title
            );
            $lines = [
                /* translators: %s: name */
                sprintf(__('Hi %s,', 'eventora'), $author->display_name),
                '',
                'pending' === $post->post_status
                    /* translators: %s: title */
                    ? sprintf(__('Thank you for submitting “%s”. We will review it and let you know when it is published.', 'eventora'), $post->post_title)
                    /* translators: %s: title */
                    : sprintf(__('Thank you for submitting “%s”. It is now published:', 'eventora'), $post->post_title),
            ];
            if ('publish' === $post->post_status) {
                $lines[] = get_permalink($post);
            }
            if ($date) {
                $lines[] = '';
                /* translators: %s: date */
                $lines[] = sprintf(__('Date: %s', 'eventora'), $date);
            }
            $dash = eventora_page_url('dashboard');
            if ($dash) {
                $lines[] = '';
                $lines[] = __('You can manage your events here:', 'eventora');
                $lines[] = $dash;
            }
            self::send($author->user_email, $subject, $lines, $post);
        }
    }

    /**
     * Tell the author when a pending event gets approved.
     *
     * @param string  $new  New status.
     * @param string  $old  Old status.
     * @param WP_Post $post Post.
     * @return void
     */
    public static function transition($new, $old, $post)
    {
        if ('publish' !== $new || 'pending' !== $old || Eventora_Recurring::is_syncing()) {
            return;
        }
        if (!in_array($post->post_type, [Eventora_Post_Types::EVENT, Eventora_Post_Types::ORGANIZER, Eventora_Post_Types::VENUE], true)) {
            return;
        }

        // Approve the new organizers / venues that came with this event.
        if (Eventora_Post_Types::EVENT === $post->post_type) {
            $ids = array_map('intval', (array) get_post_meta($post->ID, '_eventora_organizer_ids', true));
            $ids[] = (int) get_post_meta($post->ID, '_eventora_venue_id', true);
            foreach (array_filter($ids) as $id) {
                $linked = get_post($id);
                if ($linked && 'pending' === $linked->post_status && (int) $linked->post_author === (int) $post->post_author) {
                    wp_update_post(
                        [
                            'ID'          => $id,
                            'post_status' => 'publish',
                        ]
                    );
                }
            }
        }

        if (Eventora_Post_Types::EVENT !== $post->post_type || !eventora_setting('email_author_published')) {
            return;
        }
        $author = get_userdata((int) $post->post_author);
        if (!$author || (int) $author->ID === get_current_user_id()) {
            return;
        }
        $site    = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $subject = sprintf(
            /* translators: 1: site name, 2: title */
            __('[%1$s] Your event “%2$s” is published', 'eventora'),
            $site,
            $post->post_title
        );
        $lines = [
            /* translators: %s: name */
            sprintf(__('Hi %s,', 'eventora'), $author->display_name),
            '',
            /* translators: %s: title */
            sprintf(__('Good news: “%s” has been approved and is now live:', 'eventora'), $post->post_title),
            get_permalink($post),
        ];
        self::send($author->user_email, $subject, $lines, $post);
    }

    /**
     * Item kind for subjects.
     *
     * @param WP_Post $post Post.
     * @return string
     */
    private static function kind($post)
    {
        if (Eventora_Post_Types::ORGANIZER === $post->post_type) {
            return __('organizer', 'eventora');
        }
        if (Eventora_Post_Types::VENUE === $post->post_type) {
            return __('venue', 'eventora');
        }
        return __('event', 'eventora');
    }

    /**
     * Send a plain-text email.
     *
     * @param string  $to      Recipient.
     * @param string  $subject Subject.
     * @param array   $lines   Body lines.
     * @param WP_Post $post    Related post.
     * @return void
     */
    private static function send($to, $subject, $lines, $post)
    {
        $lines[] = '';
        $lines[] = '— ' . wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES) . ' · ' . home_url('/');
        $email   = apply_filters(
            'eventora_email',
            [
                'to'      => $to,
                'subject' => $subject,
                'body'    => implode("\n", $lines),
            ],
            $post
        );
        if (!empty($email['to'])) {
            wp_mail($email['to'], $email['subject'], $email['body']);
        }
    }
}
