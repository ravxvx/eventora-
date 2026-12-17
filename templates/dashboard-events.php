<?php
/**
 * Dashboard: the user's events.
 *
 * Override: yourtheme/eventora/dashboard-events.php
 *
 * @package Eventora
 * @var array $args query (WP_Query), tab, paged.
 */

if (!defined('ABSPATH')) {
    exit;
}

$eventora_q   = $args['query'];
$eventora_new = add_query_arg('eventora_new', 1, remove_query_arg(['eventora_msg', 'eventora_p']));
?>
<div class="eventora-dash-head">
    <h2><?php esc_html_e('My events', 'eventora'); ?></h2>
    <?php if (true === Eventora_Forms::can_submit()) : ?>
        <a class="eventora-button eventora-button--primary" href="<?php echo esc_url($eventora_new); ?>"><?php esc_html_e('Add event', 'eventora'); ?></a>
    <?php endif; ?>
</div>
<?php if (!$eventora_q->have_posts()) : ?>
    <div class="eventora-ov__empty">
        <span class="eventora-icon eventora-icon--calendar" aria-hidden="true"></span>
        <p><?php esc_html_e('You have not added any events yet.', 'eventora'); ?></p>
        <?php if (true === Eventora_Forms::can_submit()) : ?>
            <a class="eventora-button eventora-button--primary" href="<?php echo esc_url($eventora_new); ?>"><?php esc_html_e('Add your first event', 'eventora'); ?></a>
        <?php endif; ?>
    </div>
<?php else : ?>
    <ul class="eventora-evlist">
        <?php foreach ($eventora_q->posts as $eventora_p) : ?>
            <?php
            $eventora_e     = eventora_event($eventora_p);
            $eventora_start = $eventora_e ? $eventora_e->start() : null;
            $eventora_reg   = '1' === (string) get_post_meta($eventora_p->ID, '_eventora_registration', true);
            $eventora_c     = $eventora_reg ? Eventora_Attendees::counts($eventora_p->ID) : null;
            $eventora_cap   = ($eventora_reg && $eventora_e) ? Eventora_Dashboard::capacity($eventora_e) : null;
            $eventora_pct   = ($eventora_cap && $eventora_c) ? min(100, (int) round($eventora_c['taken'] / $eventora_cap * 100)) : 0;
            $eventora_ended = $eventora_e && $eventora_e->has_ended();
            $eventora_dates = count(Eventora_Recurring::children($eventora_p->ID));
            $eventora_hue   = eventora_hue($eventora_p->ID);
            $eventora_terms = get_the_terms($eventora_p, Eventora_Post_Types::CATEGORY);
            if ($eventora_terms && !is_wp_error($eventora_terms)) {
                $eventora_hue = eventora_hue($eventora_terms[0]->term_id);
            }
            ?>
            <li class="eventora-evlist__item<?php echo $eventora_ended ? ' is-ended' : ''; ?>" style="--eventora-hue: <?php echo esc_attr((string) $eventora_hue); ?>">
                <span class="eventora-bk__date" aria-hidden="true">
                    <?php if ($eventora_start) : ?>
                        <span><?php echo esc_html(wp_date('M', $eventora_start->getTimestamp(), $eventora_start->getTimezone())); ?></span>
                        <strong><?php echo esc_html(wp_date('j', $eventora_start->getTimestamp(), $eventora_start->getTimezone())); ?></strong>
                        <span><?php echo esc_html(wp_date('Y', $eventora_start->getTimestamp(), $eventora_start->getTimezone())); ?></span>
                    <?php else : ?>
                        <strong>?</strong>
                    <?php endif; ?>
                </span>
                <div class="eventora-evlist__main">
                    <h3 class="eventora-bk__title">
                        <?php if ('publish' === $eventora_p->post_status) : ?>
                            <a href="<?php echo esc_url(get_permalink($eventora_p)); ?>"><?php echo esc_html(get_the_title($eventora_p)); ?></a>
                        <?php else : ?>
                            <?php echo esc_html(get_the_title($eventora_p) ? get_the_title($eventora_p) : __('(no title)', 'eventora')); ?>
                        <?php endif; ?>
                    </h3>
                    <p class="eventora-bk__meta">
                        <span><span class="eventora-icon eventora-icon--calendar" aria-hidden="true"></span><?php echo esc_html($eventora_e ? $eventora_e->date_text(true) : ''); ?></span>
                        <?php if ($eventora_e && $eventora_e->place_text()) : ?>
                            <span><span class="eventora-icon eventora-icon--pin" aria-hidden="true"></span><?php echo esc_html($eventora_e->place_text()); ?></span>
                        <?php endif; ?>
                    </p>
                    <p class="eventora-bk__tags">
                        <span class="eventora-bk__status is-post-<?php echo esc_attr($eventora_p->post_status); ?>"><?php echo esc_html(Eventora_Dashboard::status_label($eventora_p)); ?></span>
                        <?php if ($eventora_e && $eventora_e->status_label()) : ?>
                            <span class="eventora-bk__status is-<?php echo esc_attr($eventora_e->status()); ?>"><?php echo esc_html($eventora_e->status_label()); ?></span>
                        <?php endif; ?>
                        <?php if ($eventora_ended) : ?>
                            <span class="eventora-bk__chip"><?php esc_html_e('Ended', 'eventora'); ?></span>
                        <?php endif; ?>
                        <?php if ($eventora_dates) : ?>
                            <span class="eventora-bk__chip">
                                <?php
                                /* translators: %d: number of dates */
                                printf(esc_html(_n('Repeats: %d more date', 'Repeats: %d more dates', $eventora_dates, 'eventora')), (int) $eventora_dates);
                                ?>
                            </span>
                        <?php endif; ?>
                    </p>
                </div>
                <div class="eventora-evlist__sales">
                    <?php if ($eventora_reg && $eventora_c) : ?>
                        <span class="eventora-evlist__num">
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
                        <?php if ($eventora_c['checked_in'] || $eventora_c['checked_out']) : ?>
                            <span class="eventora-muted">
                                <?php
                                /* translators: %s: number of people */
                                echo esc_html(sprintf(__('%s checked in', 'eventora'), number_format_i18n($eventora_c['checked_in'] + $eventora_c['checked_out'])));
                                ?>
                            </span>
                        <?php endif; ?>
                    <?php else : ?>
                        <span class="eventora-muted"><?php esc_html_e('No registration', 'eventora'); ?></span>
                    <?php endif; ?>
                </div>
                <div class="eventora-evlist__actions">
                    <?php if (Eventora_Forms::can_edit($eventora_p)) : ?>
                        <a class="eventora-ud-act" href="<?php echo esc_url(add_query_arg('eventora_edit', $eventora_p->ID, remove_query_arg(['eventora_msg']))); ?>"><?php esc_html_e('Edit', 'eventora'); ?></a>
                    <?php endif; ?>
                    <?php if ($eventora_reg) : ?>
                        <a class="eventora-ud-act is-primary" href="<?php echo esc_url(add_query_arg('eventora_attendees', $eventora_p->ID, remove_query_arg(['eventora_msg', 'eventora_p']))); ?>">
                            <?php
                            /* translators: %d: number of attendees */
                            printf(esc_html__('Attendees (%d)', 'eventora'), (int) ($eventora_c ? $eventora_c['taken'] : 0));
                            ?>
                        </a>
                    <?php endif; ?>
                    <details class="eventora-ud-more">
                        <summary><span class="screen-reader-text"><?php esc_html_e('More actions', 'eventora'); ?></span><span aria-hidden="true">•••</span></summary>
                        <div class="eventora-ud-more__menu">
                            <?php if ($eventora_reg) : ?>
                                <a href="<?php echo esc_url(Eventora_Checkin::url($eventora_p->ID)); ?>"><?php esc_html_e('Open check-in app', 'eventora'); ?></a>
                            <?php endif; ?>
                            <?php if (true === Eventora_Forms::can_submit()) : ?>
                                <a href="<?php echo esc_url(Eventora_Dashboard::action_url('duplicate', $eventora_p->ID)); ?>"><?php esc_html_e('Duplicate', 'eventora'); ?></a>
                            <?php endif; ?>
                            <?php if ($eventora_e && 'publish' === $eventora_p->post_status && !$eventora_ended) : ?>
                                <?php if ('cancelled' === $eventora_e->status()) : ?>
                                    <a href="<?php echo esc_url(Eventora_Dashboard::action_url('restore', $eventora_p->ID)); ?>"><?php esc_html_e('Un-cancel', 'eventora'); ?></a>
                                <?php else : ?>
                                    <a href="<?php echo esc_url(Eventora_Dashboard::action_url('cancel', $eventora_p->ID)); ?>" class="eventora-confirm"><?php esc_html_e('Mark cancelled', 'eventora'); ?></a>
                                <?php endif; ?>
                            <?php endif; ?>
                            <a href="<?php echo esc_url(Eventora_Dashboard::action_url('delete', $eventora_p->ID)); ?>" class="eventora-confirm eventora-danger"><?php esc_html_e('Delete', 'eventora'); ?></a>
                        </div>
                    </details>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php if ($eventora_q->max_num_pages > 1) : ?>
        <nav class="eventora-pagination" aria-label="<?php esc_attr_e('Pages', 'eventora'); ?>">
            <?php
            echo wp_kses_post(
                paginate_links(
                    [
                        'base'    => esc_url_raw(add_query_arg('eventora_p', '%#%')),
                        'format'  => '',
                        'current' => (int) $args['paged'],
                        'total'   => (int) $eventora_q->max_num_pages,
                        'type'    => 'list',
                    ]
                )
            );
            ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>
