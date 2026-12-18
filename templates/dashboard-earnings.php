<?php
/**
 * Dashboard: organizer earnings and payout settings.
 *
 * Override: yourtheme/eventora/dashboard-earnings.php
 *
 * @package Eventora
 * @var array $args summary, history, methods, method, ready, stripe, paypal, bank, hold, auto, user_id.
 */

if (!defined('ABSPATH')) {
    exit;
}

$eventora_s   = $args['summary'];
$eventora_cur = (string) eventora_setting('currency', 'EUR');
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- messages only.
$eventora_saved = isset($_GET['eventora_saved']) ? sanitize_key(wp_unslash($_GET['eventora_saved'])) : '';
$eventora_error = isset($_GET['eventora_error']) ? sanitize_text_field(wp_unslash($_GET['eventora_error'])) : '';
// phpcs:enable
$eventora_msgs = [
    'payout'         => __('Your payout details were saved.', 'eventora'),
    'stripe'         => __('Your Stripe account is connected. Payouts will go there.', 'eventora'),
    'stripe_pending' => __('Stripe still needs some details from you. Click “Continue with Stripe” to finish.', 'eventora'),
];
?>
<div class="eventora-earn">
    <?php if (isset($eventora_msgs[$eventora_saved])) : ?>
        <p class="eventora-message eventora-message--<?php echo 'stripe_pending' === $eventora_saved ? 'error' : 'success'; ?>" role="status"><?php echo esc_html($eventora_msgs[$eventora_saved]); ?></p>
    <?php endif; ?>
    <?php if ('' !== $eventora_error) : ?>
        <p class="eventora-message eventora-message--error" role="alert"><?php echo esc_html($eventora_error); ?></p>
    <?php endif; ?>

    <div class="eventora-ov__stats">
        <div class="eventora-ov__stat is-green">
            <span class="eventora-ov__icon eventora-icon eventora-icon--money" aria-hidden="true"></span>
            <strong><?php echo esc_html(Eventora_Attendees::money(max(0, $eventora_s['available']), $eventora_cur)); ?></strong>
            <span><?php esc_html_e('Ready to pay out', 'eventora'); ?></span>
        </div>
        <div class="eventora-ov__stat is-amber">
            <span class="eventora-ov__icon eventora-icon eventora-icon--clock" aria-hidden="true"></span>
            <strong><?php echo esc_html(Eventora_Attendees::money($eventora_s['upcoming'], $eventora_cur)); ?></strong>
            <span><?php esc_html_e('From upcoming events', 'eventora'); ?></span>
        </div>
        <div class="eventora-ov__stat is-indigo">
            <span class="eventora-ov__icon eventora-icon eventora-icon--ticket" aria-hidden="true"></span>
            <strong><?php echo esc_html(Eventora_Attendees::money($eventora_s['paid'], $eventora_cur)); ?></strong>
            <span><?php esc_html_e('Paid out so far', 'eventora'); ?></span>
        </div>
    </div>

    <p class="eventora-earn__rule">
        <?php
        /* translators: %s: commission rule */
        echo esc_html(sprintf(__('Site commission: %s.', 'eventora'), Eventora_Payouts::rule_text($eventora_s['rule'])));
        echo ' ';
        echo esc_html(
            sprintf(
                /* translators: %d: days */
                _n('Earnings can be paid out %d day after the event ends.', 'Earnings can be paid out %d days after the event ends.', $args['hold'], 'eventora'),
                $args['hold']
            )
        );
        echo ' ';
        echo $args['auto'] ? esc_html__('Payouts are sent automatically.', 'eventora') : esc_html__('The site owner sends the payouts.', 'eventora');
        ?>
        <?php if ($eventora_s['deductions'] < 0) : ?>
            <br><?php echo esc_html(sprintf(/* translators: %s: amount */ __('Tickets refunded after an earlier payout: %s will be taken from the next payout.', 'eventora'), Eventora_Attendees::money(abs($eventora_s['deductions']), $eventora_cur))); ?>
        <?php endif; ?>
    </p>

    <form method="post" class="eventora-pf-form">
        <?php wp_nonce_field('eventora_payout_' . $args['user_id'], '_eventora_payout_nonce'); ?>
        <fieldset class="eventora-pf-section">
            <legend><?php esc_html_e('How do you want to be paid?', 'eventora'); ?></legend>
            <?php if (!$args['methods']) : ?>
                <p><?php esc_html_e('The site owner has not set up payouts yet.', 'eventora'); ?></p>
            <?php endif; ?>

            <?php if (isset($args['methods']['stripe'])) : ?>
                <div class="eventora-earn__method">
                    <label><input type="radio" name="eventora_payout_method" value="stripe" <?php checked($args['method'], 'stripe'); ?> <?php disabled('active' !== $args['stripe']); ?>> <strong><?php esc_html_e('Stripe', 'eventora'); ?></strong></label>
                    <?php if ('active' === $args['stripe']) : ?>
                        <span class="eventora-earn__ok"><?php esc_html_e('Connected', 'eventora'); ?></span>
                        <button type="submit" class="eventora-button" name="eventora_payout_action" value="stripe_dashboard" formnovalidate><?php esc_html_e('Open Stripe dashboard', 'eventora'); ?></button>
                    <?php else : ?>
                        <span class="eventora-muted"><?php esc_html_e('Money goes straight to your bank through Stripe. Stripe asks for your details once.', 'eventora'); ?></span>
                        <button type="submit" class="eventora-button eventora-button--primary" name="eventora_payout_action" value="stripe_connect" formnovalidate><?php echo 'pending' === $args['stripe'] ? esc_html__('Continue with Stripe', 'eventora') : esc_html__('Connect with Stripe', 'eventora'); ?></button>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if (isset($args['methods']['paypal'])) : ?>
                <div class="eventora-earn__method">
                    <label><input type="radio" name="eventora_payout_method" value="paypal" <?php checked($args['method'], 'paypal'); ?>> <strong><?php esc_html_e('PayPal', 'eventora'); ?></strong></label>
                    <label class="eventora-earn__field"><span class="eventora-label"><?php esc_html_e('PayPal email', 'eventora'); ?></span>
                        <input type="email" class="eventora-input" name="eventora_paypal_email" value="<?php echo esc_attr($args['paypal']); ?>" autocomplete="email"></label>
                </div>
            <?php endif; ?>

            <?php if (isset($args['methods']['manual'])) : ?>
                <div class="eventora-earn__method">
                    <label><input type="radio" name="eventora_payout_method" value="manual" <?php checked($args['method'], 'manual'); ?>> <strong><?php esc_html_e('Bank transfer', 'eventora'); ?></strong></label>
                    <label class="eventora-earn__field"><span class="eventora-label"><?php esc_html_e('Account holder, IBAN and bank (only the site owner sees this)', 'eventora'); ?></span>
                        <textarea class="eventora-input" name="eventora_bank_details" rows="3"><?php echo esc_textarea($args['bank']); ?></textarea></label>
                </div>
            <?php endif; ?>

            <?php if ($args['methods']) : ?>
                <button type="submit" class="eventora-button eventora-button--primary" name="eventora_payout_action" value="save"><?php esc_html_e('Save payout details', 'eventora'); ?></button>
                <?php if ('' === $args['ready']) : ?>
                    <p class="eventora-muted"><?php esc_html_e('Choose a method and fill in its details so that we can pay you.', 'eventora'); ?></p>
                <?php endif; ?>
            <?php endif; ?>
        </fieldset>
    </form>

    <h3><?php esc_html_e('Payouts', 'eventora'); ?></h3>
    <?php if (!$args['history']) : ?>
        <p class="eventora-muted"><?php esc_html_e('No payouts yet.', 'eventora'); ?></p>
    <?php else : ?>
        <div class="eventora-table-wrap">
            <table class="eventora-table">
                <thead><tr><th><?php esc_html_e('Date', 'eventora'); ?></th><th><?php esc_html_e('Tickets', 'eventora'); ?></th><th><?php esc_html_e('Sales', 'eventora'); ?></th><th><?php esc_html_e('Commission', 'eventora'); ?></th><th><?php esc_html_e('Paid to you', 'eventora'); ?></th><th><?php esc_html_e('Method', 'eventora'); ?></th><th><?php esc_html_e('Status', 'eventora'); ?></th></tr></thead>
                <tbody>
                    <?php foreach ($args['history'] as $eventora_p) : ?>
                        <tr>
                            <td><?php echo esc_html(Eventora_Attendees::local_time($eventora_p->created, get_option('date_format'))); ?></td>
                            <td><?php echo esc_html((string) (int) $eventora_p->tickets); ?></td>
                            <td><?php echo esc_html(Eventora_Attendees::money((float) $eventora_p->gross, $eventora_p->currency)); ?></td>
                            <td><?php echo esc_html(Eventora_Attendees::money((float) $eventora_p->fee, $eventora_p->currency)); ?></td>
                            <td><strong><?php echo esc_html(Eventora_Attendees::money((float) $eventora_p->amount, $eventora_p->currency)); ?></strong></td>
                            <td><?php echo esc_html($args['methods'][$eventora_p->method] ?? ucfirst($eventora_p->method)); ?></td>
                            <td><span class="eventora-earn__status is-<?php echo esc_attr($eventora_p->status); ?>"><?php echo esc_html(Eventora_Payouts::status_label($eventora_p->status)); ?></span><?php echo $eventora_p->note && 'failed' !== $eventora_p->status ? '<br><small class="eventora-muted">' . esc_html($eventora_p->note) . '</small>' : ''; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
