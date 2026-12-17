<?php
/**
 * Details box shown above the content of a single event.
 *
 * Override: yourtheme/eventora/event-details.php
 *
 * @package Eventora
 * @var array $args event (Eventora_Event), custom (label => value list).
 */

if (!defined('ABSPATH')) {
    exit;
}

/** @var Eventora_Event $eventora_e */
$eventora_e       = $args['event'];
$eventora_venue   = $eventora_e->venue();
$eventora_address = $eventora_e->address_text();
$eventora_mode    = $eventora_e->attendance();
$eventora_ticket  = $eventora_e->meta('ticket_url');
$eventora_email   = $eventora_e->meta('register_email');
$eventora_online  = $eventora_e->online_url_public();
$eventora_cats    = get_the_terms($eventora_e->id, Eventora_Post_Types::CATEGORY);
$eventora_types   = get_the_terms($eventora_e->id, Eventora_Post_Types::TYPE);
?>
<div class="eventora eventora-details">
    <?php if ($eventora_e->status_label()) : ?>
        <p class="eventora-notice eventora-notice--<?php echo esc_attr($eventora_e->status()); ?>" role="status">
            <?php
            $eventora_messages = [
                'cancelled'   => __('This event has been cancelled.', 'eventora'),
                'postponed'   => __('This event has been postponed. A new date will be announced.', 'eventora'),
                'rescheduled' => __('This event has a new date. Please check the details below.', 'eventora'),
                'moved'       => __('This event has moved online.', 'eventora'),
            ];
            echo esc_html($eventora_messages[$eventora_e->status()] ?? $eventora_e->status_label());
            ?>
        </p>
    <?php elseif ($eventora_e->has_ended()) : ?>
        <p class="eventora-notice eventora-notice--past" role="status"><?php esc_html_e('This event has ended.', 'eventora'); ?></p>
    <?php endif; ?>

    <dl class="eventora-details__grid">
        <div class="eventora-details__item">
            <dt><span class="eventora-icon eventora-icon--calendar" aria-hidden="true"></span><?php esc_html_e('Date and time', 'eventora'); ?></dt>
            <dd>
                <?php echo esc_html($eventora_e->date_text()); ?>
                <?php if (!$eventora_e->has_ended() && 'cancelled' !== $eventora_e->status()) : ?>
                    <span class="eventora-addcal">
                        <a href="<?php echo esc_url($eventora_e->google_calendar_url()); ?>" target="_blank" rel="noopener nofollow"><?php esc_html_e('Google Calendar', 'eventora'); ?></a>
                        <a href="<?php echo esc_url($eventora_e->ics_url()); ?>" rel="nofollow"><?php esc_html_e('Apple / Outlook (.ics)', 'eventora'); ?></a>
                    </span>
                <?php endif; ?>
            </dd>
        </div>

        <div class="eventora-details__item">
            <dt><span class="eventora-icon eventora-icon--pin" aria-hidden="true"></span><?php esc_html_e('Location', 'eventora'); ?></dt>
            <dd>
                <?php if ('online' !== $eventora_mode) : ?>
                    <?php if ($eventora_venue) : ?>
                        <a href="<?php echo esc_url(get_permalink($eventora_venue)); ?>" class="eventora-strong"><?php echo esc_html(get_the_title($eventora_venue)); ?></a><br>
                    <?php endif; ?>
                    <?php if ($eventora_address) : ?>
                        <?php echo esc_html($eventora_address); ?>
                        <?php if (eventora_setting('show_map_link') && $eventora_e->map_url()) : ?>
                            <br><a href="<?php echo esc_url($eventora_e->map_url()); ?>" target="_blank" rel="noopener"><?php esc_html_e('Get directions', 'eventora'); ?></a>
                        <?php endif; ?>
                    <?php elseif (!$eventora_venue) : ?>
                        <?php esc_html_e('To be announced', 'eventora'); ?>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if ('offline' !== $eventora_mode) : ?>
                    <?php if ('mixed' === $eventora_mode) : ?>
                        <br>
                    <?php endif; ?>
                    <span class="eventora-strong"><?php esc_html_e('Online', 'eventora'); ?></span>
                    <?php if (!$eventora_online && $eventora_e->online_private() && $eventora_e->meta('online_url')) : ?>
                        · <span class="eventora-muted"><?php esc_html_e('The link is sent with your ticket', 'eventora'); ?></span>
                    <?php endif; ?>
                    <?php if ($eventora_online && !$eventora_e->has_ended() && 'cancelled' !== $eventora_e->status()) : ?>
                        · <a href="<?php echo esc_url($eventora_online); ?>" target="_blank" rel="noopener nofollow"><?php esc_html_e('Join online', 'eventora'); ?></a>
                    <?php endif; ?>
                <?php endif; ?>
            </dd>
        </div>

        <div class="eventora-details__item">
            <dt><span class="eventora-icon eventora-icon--ticket" aria-hidden="true"></span><?php esc_html_e('Tickets', 'eventora'); ?></dt>
            <dd>
                <?php echo esc_html($eventora_e->price_text()); ?>
                <?php if ($eventora_e->meta('deadline')) : ?>
                    <br><span class="eventora-muted">
                        <?php
                        /* translators: %s: date */
                        printf(esc_html__('Registration closes on %s', 'eventora'), esc_html(wp_date(get_option('date_format'), strtotime($eventora_e->meta('deadline') . ' 12:00:00'))));
                        ?>
                    </span>
                <?php endif; ?>
            </dd>
        </div>

        <?php if (($eventora_cats && !is_wp_error($eventora_cats)) || ($eventora_types && !is_wp_error($eventora_types))) : ?>
            <div class="eventora-details__item">
                <dt><span class="eventora-icon eventora-icon--tag" aria-hidden="true"></span><?php esc_html_e('Category', 'eventora'); ?></dt>
                <dd>
                    <?php
                    $eventora_links = [];
                    foreach (array_merge($eventora_cats && !is_wp_error($eventora_cats) ? $eventora_cats : [], $eventora_types && !is_wp_error($eventora_types) ? $eventora_types : []) as $eventora_term) {
                        $eventora_url = get_term_link($eventora_term);
                        if (!is_wp_error($eventora_url)) {
                            $eventora_links[] = '<a href="' . esc_url($eventora_url) . '">' . esc_html($eventora_term->name) . '</a>';
                        }
                    }
                    echo wp_kses_post(implode(', ', $eventora_links));
                    ?>
                </dd>
            </div>
        <?php endif; ?>

        <?php foreach ($args['custom'] as $eventora_label => $eventora_value) : ?>
            <div class="eventora-details__item">
                <dt><?php echo esc_html($eventora_label); ?></dt>
                <dd><?php echo wp_kses_post($eventora_value); ?></dd>
            </div>
        <?php endforeach; ?>
    </dl>

    <?php if ($eventora_e->takes_registrations()) : ?>
        <?php $eventora_left = $eventora_e->places_left(); ?>
        <p class="eventora-details__actions">
            <?php if ($eventora_e->registration_open() && !$eventora_e->sold_out()) : ?>
                <a class="eventora-button eventora-button--primary" href="#eventora-register">
                    <?php echo 'paid' === $eventora_e->meta('ticket_type') ? esc_html__('Get tickets', 'eventora') : esc_html__('Register', 'eventora'); ?>
                </a>
                <?php if (null !== $eventora_left && eventora_setting('reg_show_remaining')) : ?>
                    <span class="eventora-muted">
                        <?php
                        /* translators: %d: number of places */
                        printf(esc_html(_n('%d place left', '%d places left', $eventora_left, 'eventora')), (int) $eventora_left);
                        ?>
                    </span>
                <?php endif; ?>
            <?php elseif ($eventora_e->registration_open()) : ?>
                <span class="eventora-badge eventora-badge--soldout"><?php esc_html_e('Sold out', 'eventora'); ?></span>
            <?php elseif (!$eventora_e->has_ended() && 'cancelled' !== $eventora_e->status()) : ?>
                <span class="eventora-muted"><?php esc_html_e('Registration is closed.', 'eventora'); ?></span>
            <?php endif; ?>
        </p>
    <?php elseif ($eventora_e->registration_open() && ($eventora_ticket || $eventora_email)) : ?>
        <p class="eventora-details__actions">
            <?php if ($eventora_ticket) : ?>
                <a class="eventora-button eventora-button--primary" href="<?php echo esc_url($eventora_ticket); ?>" target="_blank" rel="noopener">
                    <?php echo 'paid' === $eventora_e->meta('ticket_type') ? esc_html__('Get tickets', 'eventora') : esc_html__('Register', 'eventora'); ?>
                </a>
            <?php endif; ?>
            <?php if ($eventora_email) : ?>
                <a class="eventora-button" href="<?php echo esc_url('mailto:' . antispambot($eventora_email) . '?subject=' . rawurlencode(get_the_title($eventora_e->post))); ?>"><?php esc_html_e('Register by email', 'eventora'); ?></a>
            <?php endif; ?>
        </p>
    <?php elseif (!$eventora_e->registration_open() && ($eventora_ticket || $eventora_email) && !$eventora_e->has_ended() && 'cancelled' !== $eventora_e->status()) : ?>
        <p class="eventora-muted"><?php esc_html_e('Registration is closed.', 'eventora'); ?></p>
    <?php endif; ?>
</div>
