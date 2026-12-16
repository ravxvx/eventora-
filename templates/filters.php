<?php
/**
 * Listing search and filters.
 *
 * Override: yourtheme/eventora/filters.php
 *
 * @package Eventora
 * @var array $args active (list of filter keys), values (current filters).
 */

if (!defined('ABSPATH')) {
    exit;
}

$eventora_active = $args['active'];
$eventora_v      = $args['values'];
$eventora_uid    = wp_unique_id('eventora-f-');
?>
<form class="eventora-filters" method="get" action="" role="search">
    <?php
    // Keep other query arguments (e.g. page ID on plain permalinks).
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
    foreach ($_GET as $eventora_k => $eventora_val) :
        if (0 === strpos((string) $eventora_k, 'ev_') || is_array($eventora_val)) {
            continue;
        }
        ?>
        <input type="hidden" name="<?php echo esc_attr(sanitize_key($eventora_k)); ?>" value="<?php echo esc_attr(sanitize_text_field(wp_unslash($eventora_val))); ?>">
    <?php endforeach; ?>
    <div class="eventora-filters__main">
        <?php if (in_array('keywords', $eventora_active, true)) : ?>
            <div class="eventora-filter eventora-filter--keywords">
                <label for="<?php echo esc_attr($eventora_uid); ?>-k"><?php esc_html_e('Search events', 'eventora'); ?></label>
                <input type="search" id="<?php echo esc_attr($eventora_uid); ?>-k" name="ev_keywords" value="<?php echo esc_attr($eventora_v['keywords']); ?>" placeholder="<?php esc_attr_e('Event name or keyword', 'eventora'); ?>">
            </div>
        <?php endif; ?>
        <?php if (in_array('location', $eventora_active, true)) : ?>
            <div class="eventora-filter eventora-filter--location">
                <label for="<?php echo esc_attr($eventora_uid); ?>-l"><?php esc_html_e('Location', 'eventora'); ?></label>
                <input type="search" id="<?php echo esc_attr($eventora_uid); ?>-l" name="ev_location" value="<?php echo esc_attr($eventora_v['location']); ?>" placeholder="<?php esc_attr_e('City, venue or “online”', 'eventora'); ?>">
            </div>
        <?php endif; ?>
        <?php if (in_array('date', $eventora_active, true)) : ?>
            <div class="eventora-filter eventora-filter--date">
                <label for="<?php echo esc_attr($eventora_uid); ?>-d"><?php esc_html_e('When', 'eventora'); ?></label>
                <select id="<?php echo esc_attr($eventora_uid); ?>-d" name="ev_date">
                    <?php foreach (Eventora_Query::date_choices() as $eventora_key => $eventora_label) : ?>
                        <option value="<?php echo esc_attr($eventora_key); ?>" <?php selected($eventora_v['date'], $eventora_key); ?>><?php echo esc_html($eventora_label); ?></option>
                    <?php endforeach; ?>
                    <option value="custom" <?php selected($eventora_v['date'], 'custom'); ?>><?php esc_html_e('Choose dates…', 'eventora'); ?></option>
                </select>
            </div>
            <div class="eventora-filter eventora-filter--range"<?php echo 'custom' === $eventora_v['date'] ? '' : ' hidden'; ?>>
                <label for="<?php echo esc_attr($eventora_uid); ?>-from"><?php esc_html_e('From', 'eventora'); ?></label>
                <input type="date" id="<?php echo esc_attr($eventora_uid); ?>-from" name="ev_from" value="<?php echo esc_attr($eventora_v['from']); ?>">
                <label for="<?php echo esc_attr($eventora_uid); ?>-to"><?php esc_html_e('To', 'eventora'); ?></label>
                <input type="date" id="<?php echo esc_attr($eventora_uid); ?>-to" name="ev_to" value="<?php echo esc_attr($eventora_v['to']); ?>">
            </div>
        <?php endif; ?>
        <div class="eventora-filter eventora-filter--submit">
            <button type="submit" class="eventora-button"><?php esc_html_e('Search', 'eventora'); ?></button>
        </div>
    </div>
    <?php
    $eventora_taxes = [];
    if (in_array('category', $eventora_active, true)) {
        $eventora_taxes['category'] = [Eventora_Post_Types::CATEGORY, __('Categories', 'eventora')];
    }
    if (in_array('type', $eventora_active, true)) {
        $eventora_taxes['type'] = [Eventora_Post_Types::TYPE, __('Event types', 'eventora')];
    }
    $eventora_has_more = $eventora_taxes || in_array('price', $eventora_active, true) || in_array('online', $eventora_active, true);
    if ($eventora_has_more) :
        ?>
        <div class="eventora-filters__more">
            <?php
            foreach ($eventora_taxes as $eventora_key => $eventora_tax) :
                $eventora_terms = get_terms(
                    [
                        'taxonomy'   => $eventora_tax[0],
                        'hide_empty' => true,
                    ]
                );
                if (is_wp_error($eventora_terms) || !$eventora_terms) {
                    continue;
                }
                ?>
                <fieldset class="eventora-filter eventora-filter--terms">
                    <legend><?php echo esc_html($eventora_tax[1]); ?></legend>
                    <?php foreach ($eventora_terms as $eventora_term) : ?>
                        <label class="eventora-chip">
                            <input type="checkbox" name="ev_<?php echo esc_attr($eventora_key); ?>[]" value="<?php echo esc_attr($eventora_term->term_id); ?>" <?php checked(in_array((int) $eventora_term->term_id, $eventora_v[$eventora_key], true)); ?>>
                            <span><?php echo esc_html($eventora_term->name); ?></span>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
            <?php endforeach; ?>
            <?php if (in_array('price', $eventora_active, true) || in_array('online', $eventora_active, true)) : ?>
                <fieldset class="eventora-filter eventora-filter--flags">
                    <legend><?php esc_html_e('Show', 'eventora'); ?></legend>
                    <?php if (in_array('price', $eventora_active, true)) : ?>
                        <label class="eventora-chip"><input type="radio" name="ev_price" value="" <?php checked($eventora_v['price'], ''); ?>> <span><?php esc_html_e('All prices', 'eventora'); ?></span></label>
                        <label class="eventora-chip"><input type="radio" name="ev_price" value="free" <?php checked($eventora_v['price'], 'free'); ?>> <span><?php esc_html_e('Free', 'eventora'); ?></span></label>
                        <label class="eventora-chip"><input type="radio" name="ev_price" value="paid" <?php checked($eventora_v['price'], 'paid'); ?>> <span><?php esc_html_e('Paid', 'eventora'); ?></span></label>
                    <?php endif; ?>
                    <?php if (in_array('online', $eventora_active, true)) : ?>
                        <label class="eventora-chip"><input type="checkbox" name="ev_online" value="1" <?php checked($eventora_v['online'], 1); ?>> <span><?php esc_html_e('Online events', 'eventora'); ?></span></label>
                    <?php endif; ?>
                </fieldset>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <p class="eventora-filters__reset"><a href="<?php echo esc_url(remove_query_arg(['ev_keywords', 'ev_location', 'ev_date', 'ev_from', 'ev_to', 'ev_category', 'ev_type', 'ev_price', 'ev_online', 'ev_page'])); ?>" class="eventora-reset"><?php esc_html_e('Clear filters', 'eventora'); ?></a></p>
</form>
