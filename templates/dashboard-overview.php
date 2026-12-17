<?php
/**
 * Dashboard: overview (next ticket, stats for organizers, upcoming events, latest bookings).
 *
 * Override: yourtheme/eventora/dashboard-overview.php
 *
 * @package Eventora
 * @var array $args bookings (all, upcoming, past), organizer (bool), stats (array|null), upcoming (WP_Post[]).
 */

if (!defined('ABSPATH')) {
    exit;
}

$eventora_bk    = $args['bookings'];
$eventora_next  = $eventora_bk['upcoming'] ? $eventora_bk['upcoming'][0] : null;
$eventora_more  = array_slice($eventora_bk['upcoming'], 1, 3);
$eventora_stats = $args['stats'];
$eventora_base  = remove_query_arg(['eventora_tab', 'eventora_new', 'eventora_edit', 'eventora_done', 'eventora_what', 'eventora_msg', 'eventora_p', 'eventora_attendees']);
$eventora_list  = (int) eventora_setting('page_listings', 0);
$eventora_cur   = (string) eventora_setting('currency', 'EUR');
$eventora_tix   = 0;
foreach ($eventora_bk['upcoming'] as $eventora_b) {
    $eventora_tix += count($eventora_b['live']);
}
$eventora_attended = 0;
foreach ($eventora_bk['past'] as $eventora_b) {
    foreach ($eventora_b['rows'] as $eventora_r) {
        if ($eventora_r->checked_in) {
            ++$eventora_attended;
            break;
        }
    }
}
?>
<div class="eventora-ov">
    <div class="eventora-ov__stats">
        <div class="eventora-ov__stat is-indigo">
            <span class="eventora-ov__icon eventora-icon eventora-icon--ticket" aria-hidden="true"></span>
            <strong><?php echo esc_html(number_format_i18n($eventora_tix)); ?></strong>
            <span><?php esc_html_e('Upcoming tickets', 'eventora'); ?></span>
        </div>
        <div class="eventora-ov__stat is-green">
            <span class="eventora-ov__icon eventora-icon eventora-icon--calendar" aria-hidden="true"></span>
            <strong><?php echo esc_html(number_format_i18n($eventora_attended)); ?></strong>
            <span><?php esc_html_e('Events attended', 'eventora'); ?></span>
        </div>
        <?php if ($args['organizer'] && $eventora_stats) : ?>
            <?php
            $eventora_rev   = $eventora_stats['revenue'][$eventora_cur] ?? 0;
            $eventora_other = [];
            foreach ($eventora_stats['revenue'] as $eventora_c => $eventora_amount) {
                if ($eventora_c !== $eventora_cur) {
                    $eventora_other[] = Eventora_Attendees::money($eventora_amount, $eventora_c);
                }
            }
            ?>
            <div class="eventora-ov__stat is-sky">
                <span class="eventora-ov__icon eventora-icon eventora-icon--user" aria-hidden="true"></span>
                <strong><?php echo esc_html(number_format_i18n($eventora_stats['sold'])); ?></strong>
                <span><?php esc_html_e('Tickets sold for your events', 'eventora'); ?></span>
            </div>
            <div class="eventora-ov__stat is-amber">
                <span class="eventora-ov__icon eventora-icon eventora-icon--money" aria-hidden="true"></span>
                <strong><?php echo esc_html(Eventora_Attendees::money($eventora_rev, $eventora_cur)); ?></strong>
                <span>
                    <?php esc_html_e('Paid revenue', 'eventora'); ?>
                    <?php if ($eventora_other) : ?>
                        (+ <?php echo esc_html(implode(' + ', $eventora_other)); ?>)
                    <?php endif; ?>
                </span>
            </div>
        <?php endif; ?>
    </div>

    <section class="eventora-ov__section">
        <div class="eventora-ov__head">
            <h3><?php esc_html_e('Your next event', 'eventora'); ?></h3>
            <?php if ($eventora_bk['upcoming']) : ?>
                <a href="<?php echo esc_url(add_query_arg('eventora_tab', 'tickets', $eventora_base)); ?>"><?php esc_html_e('All tickets', 'eventora'); ?> →</a>
            <?php endif; ?>
        </div>
        <?php if ($eventora_next) : ?>
            <?php echo Eventora_Dashboard::booking_card_html($eventora_next, true); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template HTML escaped inside. ?>
            <?php foreach ($eventora_more as $eventora_b) : ?>
                <?php echo Eventora_Dashboard::booking_card_html($eventora_b, false); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template HTML escaped inside. ?>
            <?php endforeach; ?>
        <?php else : ?>
            <div class="eventora-ov__empty">
                <span class="eventora-icon eventora-icon--ticket" aria-hidden="true"></span>
                <p><?php esc_html_e('No upcoming tickets. Find something to go to!', 'eventora'); ?></p>
                <?php if ($eventora_list) : ?>
                    <a class="eventora-button eventora-button--primary" href="<?php echo esc_url((string) get_permalink($eventora_list)); ?>"><?php esc_html_e('Browse events', 'eventora'); ?></a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($args['organizer']) : ?>
        <div class="eventora-ov__cols">
            <section class="eventora-ov__section">
                <div class="eventora-ov__head">
                    <h3><?php esc_html_e('Your upcoming events', 'eventora'); ?></h3>
                    <a href="<?php echo esc_url(add_query_arg('eventora_tab', 'events', $eventora_base)); ?>"><?php esc_html_e('Manage', 'eventora'); ?> →</a>
                </div>
                <?php if (!$args['upcoming']) : ?>
                    <div class="eventora-ov__empty is-small">
                        <p><?php esc_html_e('You have no upcoming events.', 'eventora'); ?></p>
                        <?php if (true === Eventora_Forms::can_submit()) : ?>
                            <a class="eventora-button" href="<?php echo esc_url(add_query_arg(['eventora_tab' => 'events', 'eventora_new' => 1], $eventora_base)); ?>"><?php esc_html_e('Add event', 'eventora'); ?></a>
                        <?php endif; ?>
                    </div>
                <?php else : ?>
                    <ul class="eventora-ov__events">
                        <?php foreach ($args['upcoming'] as $eventora_p) : ?>
                            <?php
                            $eventora_e   = eventora_event($eventora_p);
                            $eventora_reg = $eventora_e && $eventora_e->takes_registrations();
                            $eventora_c   = $eventora_reg ? Eventora_Attendees::counts($eventora_p->ID) : null;
                            $eventora_cap = $eventora_reg ? Eventora_Dashboard::capacity($eventora_e) : null;
                            $eventora_pct = ($eventora_cap && $eventora_c) ? min(100, (int) round($eventora_c['taken'] / $eventora_cap * 100)) : 0;
                            ?>
                            <li>
                                <div class="eventora-ov__ev-main">
                                    <a class="eventora-ov__ev-title" href="<?php echo esc_url('publish' === $eventora_p->post_status ? (string) get_permalink($eventora_p) : add_query_arg(['eventora_tab' => 'events', 'eventora_edit' => $eventora_p->ID], $eventora_base)); ?>"><?php echo esc_html(get_the_title($eventora_p)); ?></a>
                                    <span class="eventora-muted"><?php echo esc_html($eventora_e ? $eventora_e->date_text(true) : ''); ?></span>
                                </div>
                                <?php if ($eventora_reg && $eventora_c) : ?>
                                    <div class="eventora-ov__ev-sales">
                                        <span>
                                            <?php
                                            if ($eventora_cap) {
                                                /* translators: 1: booked, 2: capacity */
                                                echo esc_html(sprintf(__('%1$s / %2$s booked', 'eventora'), number_format_i18n($eventora_c['taken']), number_format_i18n($eventora_cap)));
                                            } else {
                                                /* translators: %s: booked tickets */
                                                echo esc_html(sprintf(__('%s booked', 'eventora'), number_format_i18n($eventora_c['taken'])));
                                            }
                                            ?>
                                        </span>
                                        <?php if ($eventora_cap) : ?>
                                            <span class="eventora-ov__bar<?php echo $eventora_pct >= 90 ? ' is-hot' : ''; ?>"><span style="width: <?php echo esc_attr((string) $eventora_pct); ?>%"></span></span>
                                        <?php endif; ?>
                                        <a href="<?php echo esc_url(add_query_arg(['eventora_tab' => 'events', 'eventora_attendees' => $eventora_p->ID], $eventora_base)); ?>"><?php esc_html_e('Attendees', 'eventora'); ?></a>
                                    </div>
                                <?php elseif ('publish' !== $eventora_p->post_status) : ?>
                                    <span class="eventora-bk__chip"><?php echo esc_html(Eventora_Dashboard::status_label($eventora_p)); ?></span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>

            <section class="eventora-ov__section">
                <div class="eventora-ov__head"><h3><?php esc_html_e('Latest bookings', 'eventora'); ?></h3></div>
                <?php if (!$eventora_stats || !$eventora_stats['recent']) : ?>
                    <div class="eventora-ov__empty is-small"><p><?php esc_html_e('Bookings for your events will show up here.', 'eventora'); ?></p></div>
                <?php else : ?>
                    <ul class="eventora-ov__recent">
                        <?php $eventora_labels = Eventora_Attendees::statuses(); ?>
                        <?php foreach ($eventora_stats['recent'] as $eventora_r) : ?>
                            <?php
                            $eventora_n  = (string) $eventora_r->name;
                            $eventora_in = function_exists('mb_substr') ? mb_strtoupper(mb_substr($eventora_n, 0, 1)) : strtoupper(substr($eventora_n, 0, 1));
                            ?>
                            <li>
                                <span class="eventora-ov__avatar" style="--eventora-hue: <?php echo esc_attr((string) eventora_hue(crc32($eventora_n))); ?>" aria-hidden="true"><?php echo esc_html($eventora_in); ?></span>
                                <span class="eventora-ov__who">
                                    <strong><?php echo esc_html($eventora_n); ?></strong>
                                    <span>
                                        <?php
                                        /* translators: 1: event title, 2: number of tickets */
                                        echo esc_html(sprintf(_n('%1$s · %2$s ticket', '%1$s · %2$s tickets', (int) $eventora_r->n, 'eventora'), get_the_title((int) $eventora_r->event_id), number_format_i18n((int) $eventora_r->n)));
                                        ?>
                                    </span>
                                </span>
                                <span class="eventora-bk__status is-<?php echo esc_attr($eventora_r->status); ?>"><?php echo esc_html($eventora_labels[$eventora_r->status] ?? $eventora_r->status); ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        </div>
    <?php endif; ?>
</div>
