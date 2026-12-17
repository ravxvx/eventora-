<?php
/**
 * Registration / ticket booking form on the event page.
 *
 * Override: yourtheme/eventora/registration-form.php
 *
 * @package Eventora
 * @var array $args event, tickets (with "left"), errors, name, email, phone, optin, qty,
 *                  phone_mode, show_optin, terms_url, max, open, sold_out, method,
 *                  code, codes (bool), seats.
 */

if (!defined('ABSPATH')) {
    exit;
}

/** @var Eventora_Event $eventora_e */
$eventora_e      = $args['event'];
$eventora_paid   = false;
foreach ($args['tickets'] as $eventora_t) {
    if ((float) $eventora_t['price'] > 0 || (float) ($eventora_t['list_price'] ?? 0) > 0) {
        $eventora_paid = true;
    }
}
$eventora_single = 1 === count($args['tickets']);
?>
<section class="eventora eventora-register" id="eventora-register">
    <h2 class="eventora-section-title"><?php echo $eventora_paid ? esc_html__('Tickets', 'eventora') : esc_html__('Register', 'eventora'); ?></h2>

    <?php if ('cancelled' === $eventora_e->status()) : ?>
        <p class="eventora-message eventora-message--info"><?php esc_html_e('This event was cancelled.', 'eventora'); ?></p>
    <?php elseif (!$args['open']) : ?>
        <p class="eventora-message eventora-message--info"><?php esc_html_e('Registration is closed.', 'eventora'); ?></p>
    <?php elseif ($args['sold_out']) : ?>
        <p class="eventora-message eventora-message--info"><?php esc_html_e('Sorry, this event is sold out.', 'eventora'); ?></p>
        <?php echo Eventora_Waitlist::form_html($eventora_e); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
    <?php else : ?>
        <?php if ($args['errors'] && $args['errors']->has_errors()) : ?>
            <div class="eventora-message eventora-message--error" role="alert" tabindex="-1">
                <ul>
                    <?php foreach ($args['errors']->get_error_messages() as $eventora_msg) : ?>
                        <li><?php echo esc_html($eventora_msg); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <form method="post" action="<?php echo esc_url(get_permalink($eventora_e->post)); ?>" class="eventora-register-form" data-currency="<?php echo esc_attr(Eventora_Attendees::money(0)); ?>">
            <?php wp_nonce_field('eventora_register_' . $eventora_e->id, '_eventora_reg_nonce'); ?>
            <input type="hidden" name="eventora_register" value="<?php echo esc_attr($eventora_e->id); ?>">

            <div class="eventora-ticket-list">
                <?php foreach ($args['tickets'] as $eventora_t) : ?>
                    <?php
                    $eventora_left = $eventora_t['left'];
                    $eventora_max  = null === $eventora_left ? $args['max'] : min($args['max'], $eventora_left);
                    $eventora_val  = isset($args['qty'][$eventora_t['id']]) ? (int) $args['qty'][$eventora_t['id']] : ($eventora_single ? 1 : 0);
                    $eventora_id   = 'eventora-qty-' . $eventora_t['id'];
                    ?>
                    <div class="eventora-ticket-option<?php echo $eventora_max < 1 ? ' is-soldout' : ''; ?>">
                        <div class="eventora-ticket-option__info">
                            <label class="eventora-strong" for="<?php echo esc_attr($eventora_id); ?>"><?php echo esc_html($eventora_t['name']); ?></label>
                            <?php if ($eventora_t['description']) : ?>
                                <span class="eventora-muted"><?php echo esc_html($eventora_t['description']); ?></span>
                            <?php endif; ?>
                            <?php if (!empty($eventora_t['early_ends'])) : ?>
                                <span class="eventora-badge eventora-badge--early">
                                    <?php
                                    /* translators: %s: date */
                                    echo esc_html(sprintf(__('Early bird until %s', 'eventora'), wp_date(get_option('date_format'), (int) $eventora_t['early_ends'], $eventora_e->timezone())));
                                    ?>
                                </span>
                            <?php endif; ?>
                            <?php if ($eventora_max < 1) : ?>
                                <span class="eventora-badge eventora-badge--soldout"><?php esc_html_e('Sold out', 'eventora'); ?></span>
                            <?php elseif (null !== $eventora_left && eventora_setting('reg_show_remaining')) : ?>
                                <span class="eventora-muted">
                                    <?php
                                    /* translators: %d: number */
                                    printf(esc_html(_n('%d left', '%d left', $eventora_left, 'eventora')), (int) $eventora_left);
                                    ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <span class="eventora-ticket-option__price">
                            <?php if (!empty($eventora_t['early_ends'])) : ?>
                                <del><?php echo esc_html(Eventora_Attendees::money($eventora_t['list_price'])); ?></del>
                            <?php endif; ?>
                            <?php echo (float) $eventora_t['price'] > 0 ? esc_html(Eventora_Attendees::money($eventora_t['price'])) : esc_html__('Free', 'eventora'); ?>
                        </span>
                        <select class="eventora-input eventora-qty" id="<?php echo esc_attr($eventora_id); ?>" name="eventora_qty[<?php echo esc_attr($eventora_t['id']); ?>]" data-price="<?php echo esc_attr((string) (float) $eventora_t['price']); ?>"<?php disabled($eventora_max < 1); ?>>
                            <?php for ($eventora_i = 0; $eventora_i <= max(0, $eventora_max); $eventora_i++) : ?>
                                <option value="<?php echo esc_attr($eventora_i); ?>" <?php selected(min($eventora_val, max(0, $eventora_max)), $eventora_i); ?>><?php echo esc_html($eventora_i); ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php echo Eventora_Seating::picker_html($eventora_e, (array) $args['seats']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>

            <?php if ($eventora_paid && !empty($args['codes'])) : ?>
                <div class="eventora-coupon" data-nonce="<?php echo esc_attr(wp_create_nonce('eventora_coupon')); ?>" data-event="<?php echo esc_attr($eventora_e->id); ?>">
                    <label class="eventora-label" for="eventora-coupon"><?php esc_html_e('Discount code', 'eventora'); ?> <span class="eventora-optional"><?php esc_html_e('(optional)', 'eventora'); ?></span></label>
                    <div class="eventora-coupon__row">
                        <input type="text" class="eventora-input" id="eventora-coupon" name="eventora_coupon" value="<?php echo esc_attr($args['code']); ?>" autocomplete="off" spellcheck="false">
                        <button type="button" class="eventora-button eventora-coupon__apply"><?php esc_html_e('Apply', 'eventora'); ?></button>
                    </div>
                    <p class="eventora-coupon__msg" aria-live="polite"></p>
                </div>
            <?php endif; ?>

            <?php if ($eventora_paid) : ?>
                <p class="eventora-register-total"><?php esc_html_e('Total:', 'eventora'); ?> <strong class="eventora-total-value" aria-live="polite"></strong></p>
            <?php endif; ?>

            <div class="eventora-register-fields">
                <div class="eventora-field">
                    <label class="eventora-label" for="eventora-reg-name"><?php esc_html_e('Your name', 'eventora'); ?> <span class="eventora-required" aria-hidden="true">*</span></label>
                    <input type="text" class="eventora-input" id="eventora-reg-name" name="eventora_name" value="<?php echo esc_attr($args['name']); ?>" required autocomplete="name">
                </div>
                <div class="eventora-field">
                    <label class="eventora-label" for="eventora-reg-email"><?php esc_html_e('Email', 'eventora'); ?> <span class="eventora-required" aria-hidden="true">*</span></label>
                    <input type="email" class="eventora-input" id="eventora-reg-email" name="eventora_email" value="<?php echo esc_attr($args['email']); ?>" required autocomplete="email">
                </div>
                <?php if ('off' !== $args['phone_mode']) : ?>
                    <div class="eventora-field">
                        <label class="eventora-label" for="eventora-reg-phone"><?php esc_html_e('Phone', 'eventora'); ?>
                            <?php if ('required' === $args['phone_mode']) : ?>
                                <span class="eventora-required" aria-hidden="true">*</span>
                            <?php else : ?>
                                <span class="eventora-optional"><?php esc_html_e('(optional)', 'eventora'); ?></span>
                            <?php endif; ?>
                        </label>
                        <input type="tel" class="eventora-input" id="eventora-reg-phone" name="eventora_phone" value="<?php echo esc_attr($args['phone']); ?>" autocomplete="tel"<?php echo 'required' === $args['phone_mode'] ? ' required' : ''; ?>>
                    </div>
                <?php endif; ?>
            </div>
            <div class="eventora-hp" aria-hidden="true">
                <label for="eventora-reg-website"><?php esc_html_e('Leave this empty', 'eventora'); ?></label>
                <input type="text" id="eventora-reg-website" name="eventora_website" value="" tabindex="-1" autocomplete="off">
            </div>
            <?php if ($args['show_optin']) : ?>
                <label class="eventora-check"><input type="checkbox" name="eventora_optin" value="1" <?php checked($args['optin']); ?>> <?php esc_html_e('Send me news about future events', 'eventora'); ?></label>
            <?php endif; ?>
            <?php if ($args['terms_url']) : ?>
                <label class="eventora-check"><input type="checkbox" name="eventora_terms" value="1" required>
                    <?php
                    printf(
                        /* translators: %s: link to the terms page */
                        esc_html__('I accept the %s', 'eventora'),
                        '<a href="' . esc_url($args['terms_url']) . '" target="_blank">' . esc_html__('terms and conditions', 'eventora') . '</a>'
                    );
                    ?>
                </label>
            <?php endif; ?>

            <?php if ($eventora_paid && 'offline' === $args['method']) : ?>
                <p class="eventora-desc"><?php esc_html_e('Your places are reserved now; payment details follow by email.', 'eventora'); ?></p>
            <?php endif; ?>
            <p><button type="submit" class="eventora-button eventora-button--primary">
                <?php
                if ($eventora_paid && 'woocommerce' === $args['method']) {
                    esc_html_e('Continue to payment', 'eventora');
                } elseif ($eventora_paid) {
                    esc_html_e('Book tickets', 'eventora');
                } else {
                    esc_html_e('Register', 'eventora');
                }
                ?>
            </button></p>
        </form>
    <?php endif; ?>
</section>
