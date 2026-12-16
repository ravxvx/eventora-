<?php
/**
 * Month calendar.
 *
 * Override: yourtheme/eventora/calendar.php
 *
 * @package Eventora
 * @var array $args first, prev, next, days, offset, in_month, today, weekdays, config.
 */

if (!defined('ABSPATH')) {
    exit;
}

global $wp_locale;
$eventora_first = $args['first'];
$eventora_title = wp_date('F Y', $eventora_first->getTimestamp());
$eventora_cells = (int) ceil(($args['offset'] + $args['in_month']) / 7) * 7;
?>
<div class="eventora eventora-calendar" data-config="<?php echo esc_attr(wp_json_encode($args['config'])); ?>">
    <div class="eventora-calendar__nav">
        <a class="eventora-button eventora-cal-nav" href="<?php echo esc_url(add_query_arg('ev_month', $args['prev'])); ?>" data-month="<?php echo esc_attr($args['prev']); ?>">
            <span aria-hidden="true">&larr;</span><span class="screen-reader-text"><?php esc_html_e('Previous month', 'eventora'); ?></span>
        </a>
        <h2 class="eventora-calendar__title" aria-live="polite"><?php echo esc_html($eventora_title); ?></h2>
        <a class="eventora-button eventora-cal-nav" href="<?php echo esc_url(add_query_arg('ev_month', $args['next'])); ?>" data-month="<?php echo esc_attr($args['next']); ?>">
            <span class="screen-reader-text"><?php esc_html_e('Next month', 'eventora'); ?></span><span aria-hidden="true">&rarr;</span>
        </a>
    </div>
    <table class="eventora-calendar__table">
        <caption class="screen-reader-text"><?php echo esc_html($eventora_title); ?></caption>
        <thead>
            <tr>
                <?php foreach ($args['weekdays'] as $eventora_wd) : ?>
                    <th scope="col"><abbr title="<?php echo esc_attr($wp_locale->get_weekday($eventora_wd)); ?>"><?php echo esc_html($wp_locale->get_weekday_abbrev($wp_locale->get_weekday($eventora_wd))); ?></abbr></th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
            <?php for ($eventora_i = 0; $eventora_i < $eventora_cells; $eventora_i++) : ?>
                <?php if (0 === $eventora_i % 7) : ?>
                    <tr>
                <?php endif; ?>
                <?php
                $eventora_day = $eventora_i - $args['offset'] + 1;
                if ($eventora_day < 1 || $eventora_day > $args['in_month']) :
                    ?>
                    <td class="is-empty"></td>
                <?php else : ?>
                    <?php
                    $eventora_date   = $eventora_first->format('Y-m-') . str_pad((string) $eventora_day, 2, '0', STR_PAD_LEFT);
                    $eventora_events = $args['days'][$eventora_date] ?? [];
                    $eventora_class  = [];
                    if ($eventora_date === $args['today']) {
                        $eventora_class[] = 'is-today';
                    }
                    if ($eventora_events) {
                        $eventora_class[] = 'has-events';
                    }
                    if ($eventora_date < $args['today']) {
                        $eventora_class[] = 'is-past';
                    }
                    ?>
                    <td class="<?php echo esc_attr(implode(' ', $eventora_class)); ?>">
                        <span class="eventora-calendar__day"<?php echo $eventora_date === $args['today'] ? ' aria-current="date"' : ''; ?>>
                            <span class="eventora-calendar__weekday"><?php echo esc_html(wp_date('D', strtotime($eventora_date . ' 12:00:00'))); ?></span>
                            <?php echo esc_html($eventora_day); ?>
                        </span>
                        <?php if ($eventora_events) : ?>
                            <ul>
                                <?php foreach (array_slice($eventora_events, 0, 3) as $eventora_e) : ?>
                                    <?php
                                    $eventora_cats = get_the_terms($eventora_e->id, Eventora_Post_Types::CATEGORY);
                                    $eventora_hue  = eventora_hue($eventora_cats && !is_wp_error($eventora_cats) ? (int) $eventora_cats[0]->term_id : (int) $eventora_e->id);
                                    ?>
                                    <li class="<?php echo 'cancelled' === $eventora_e->status() ? 'is-cancelled' : ''; ?>" style="--eventora-hue: <?php echo (int) $eventora_hue; ?>">
                                        <a href="<?php echo esc_url(get_permalink($eventora_e->post)); ?>" title="<?php echo esc_attr(wp_strip_all_tags(get_the_title($eventora_e->post))); ?>">
                                            <?php if (!$eventora_e->is_all_day() && '1' !== $eventora_e->meta('no_start_time') && $eventora_e->start()->format('Y-m-d') === $eventora_date) : ?>
                                                <span class="eventora-calendar__time"><?php echo esc_html(wp_date(get_option('time_format'), $eventora_e->start()->getTimestamp(), $eventora_e->timezone())); ?></span>
                                            <?php endif; ?>
                                            <?php echo esc_html(get_the_title($eventora_e->post)); ?>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                                <?php if (count($eventora_events) > 3) : ?>
                                    <li class="eventora-calendar__more">
                                        <?php
                                        /* translators: %d: number of more events */
                                        $eventora_more = sprintf(__('+%d more', 'eventora'), count($eventora_events) - 3);
                                        $eventora_page = eventora_page_url('listings');
                                        if ($eventora_page) {
                                            $eventora_page = add_query_arg(
                                                [
                                                    'ev_date' => 'custom',
                                                    'ev_from' => $eventora_date,
                                                    'ev_to'   => $eventora_date,
                                                ],
                                                $eventora_page
                                            );
                                            echo '<a href="' . esc_url($eventora_page) . '">' . esc_html($eventora_more) . '</a>';
                                        } else {
                                            echo esc_html($eventora_more);
                                        }
                                        ?>
                                    </li>
                                <?php endif; ?>
                            </ul>
                        <?php endif; ?>
                    </td>
                <?php endif; ?>
                <?php if (6 === $eventora_i % 7) : ?>
                    </tr>
                <?php endif; ?>
            <?php endfor; ?>
        </tbody>
    </table>
</div>
