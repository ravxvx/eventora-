<?php
/**
 * Admin: Events → Payouts.
 *
 * @package Eventora
 * @var int[]    $orgs      Organizer user IDs.
 * @var int|null $paid      Payouts just made.
 * @var string   $error     Error text.
 * @var float    $site_fees Commission earned.
 */

if (!defined('ABSPATH')) {
    exit;
}

$eventora_methods = Eventora_Payouts::methods();
$eventora_cur     = (string) eventora_setting('currency', 'EUR');
$eventora_total   = 0.0;
$eventora_list    = [];
foreach ($orgs as $eventora_uid) {
    $eventora_user = get_userdata($eventora_uid);
    if (!$eventora_user) {
        continue;
    }
    $eventora_sum            = Eventora_Payouts::summary($eventora_uid);
    $eventora_total         += max(0, $eventora_sum['available']);
    $eventora_list[]         = [$eventora_user, $eventora_sum, Eventora_Payouts::user_method($eventora_uid)];
}
?>
<div class="wrap eventora-payouts">
    <h1 class="wp-heading-inline"><?php esc_html_e('Payouts', 'eventora'); ?></h1>
    <a class="page-title-action" href="<?php echo esc_url(admin_url('edit.php?post_type=' . Eventora_Post_Types::EVENT . '&page=eventora-settings#eventora-tab-payouts')); ?>"><?php esc_html_e('Payout settings', 'eventora'); ?></a>
    <hr class="wp-header-end">

    <?php if (null !== $paid && '' === $error) : ?>
        <div class="notice notice-success is-dismissible"><p><?php echo esc_html(sprintf(/* translators: %d: number */ _n('%d payout made.', '%d payouts made.', $paid, 'eventora'), $paid)); ?></p></div>
    <?php endif; ?>
    <?php if ('' !== $error) : ?>
        <div class="notice notice-error is-dismissible"><p><?php echo esc_html($error); ?></p></div>
    <?php endif; ?>

    <div class="eventora-summary">
        <ul>
            <li><strong><?php echo esc_html(Eventora_Attendees::money($eventora_total, $eventora_cur)); ?></strong> <?php esc_html_e('ready to pay out', 'eventora'); ?></li>
            <li><strong><?php echo esc_html(Eventora_Attendees::money($site_fees, $eventora_cur)); ?></strong> <?php esc_html_e('commission kept', 'eventora'); ?></li>
            <li><strong><?php echo esc_html(Eventora_Payouts::rule_text(['mode' => eventora_setting('commission_mode', 'none'), 'percent' => eventora_setting('commission_percent', 0), 'fixed' => eventora_setting('commission_fixed', 0)])); ?></strong> <?php esc_html_e('site commission', 'eventora'); ?></li>
        </ul>
    </div>

    <h2><?php esc_html_e('Organizers', 'eventora'); ?></h2>
    <?php if (!$eventora_list) : ?>
        <p><?php esc_html_e('No organizer has sold paid tickets yet. Events created by administrators are not paid out.', 'eventora'); ?></p>
    <?php else : ?>
        <table class="widefat striped">
            <thead><tr>
                <th><?php esc_html_e('Organizer', 'eventora'); ?></th>
                <th><?php esc_html_e('Commission', 'eventora'); ?></th>
                <th><?php esc_html_e('Upcoming events', 'eventora'); ?></th>
                <th><?php esc_html_e('Ready to pay out', 'eventora'); ?></th>
                <th><?php esc_html_e('Paid out', 'eventora'); ?></th>
                <th><?php esc_html_e('Payout method', 'eventora'); ?></th>
                <th></th>
            </tr></thead>
            <tbody>
                <?php foreach ($eventora_list as $eventora_item) : ?>
                    <?php list($eventora_user, $eventora_sum, $eventora_method) = $eventora_item; ?>
                    <tr>
                        <td><a href="<?php echo esc_url(get_edit_user_link($eventora_user->ID)); ?>"><strong><?php echo esc_html($eventora_user->display_name); ?></strong></a><br><span class="description"><?php echo esc_html($eventora_user->user_email); ?></span></td>
                        <td><?php echo esc_html(Eventora_Payouts::rule_text($eventora_sum['rule'])); ?></td>
                        <td><?php echo esc_html(Eventora_Attendees::money($eventora_sum['upcoming'], $eventora_cur)); ?></td>
                        <td><strong><?php echo esc_html(Eventora_Attendees::money(max(0, $eventora_sum['available']), $eventora_cur)); ?></strong><?php echo $eventora_sum['tickets'] ? '<br><span class="description">' . esc_html(sprintf(/* translators: %d: tickets */ _n('%d ticket', '%d tickets', $eventora_sum['tickets'], 'eventora'), $eventora_sum['tickets'])) . '</span>' : ''; ?></td>
                        <td><?php echo esc_html(Eventora_Attendees::money($eventora_sum['paid'], $eventora_cur)); ?></td>
                        <td>
                            <?php if ('' === $eventora_method) : ?>
                                <span class="description"><?php esc_html_e('Not set up yet', 'eventora'); ?></span>
                            <?php else : ?>
                                <?php echo esc_html($eventora_methods[$eventora_method]); ?>
                                <?php if ('paypal' === $eventora_method) : ?>
                                    <br><span class="description"><?php echo esc_html((string) get_user_meta($eventora_user->ID, 'eventora_paypal_email', true)); ?></span>
                                <?php elseif ('manual' === $eventora_method) : ?>
                                    <br><span class="description" style="white-space:pre-line"><?php echo esc_html((string) get_user_meta($eventora_user->ID, 'eventora_bank_details', true)); ?></span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($eventora_sum['available'] > 0 && '' !== $eventora_method) : ?>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <?php wp_nonce_field('eventora_payout_admin'); ?>
                                    <input type="hidden" name="action" value="eventora_payout">
                                    <input type="hidden" name="user_id" value="<?php echo esc_attr((string) $eventora_user->ID); ?>">
                                    <input type="hidden" name="method" value="<?php echo esc_attr($eventora_method); ?>">
                                    <?php if ('manual' === $eventora_method) : ?>
                                        <input type="text" name="note" class="regular-text" style="max-width:12rem" placeholder="<?php esc_attr_e('Transfer reference', 'eventora'); ?>">
                                        <button type="submit" class="button button-primary"><?php esc_html_e('Mark as paid', 'eventora'); ?></button>
                                    <?php else : ?>
                                        <button type="submit" class="button button-primary" onclick="return confirm(<?php echo esc_attr(wp_json_encode(sprintf(/* translators: 1: amount, 2: name */ __('Send %1$s to %2$s now?', 'eventora'), Eventora_Attendees::money($eventora_sum['available'], $eventora_cur), $eventora_user->display_name))); ?>);"><?php echo esc_html(sprintf(/* translators: %s: method */ __('Pay now (%s)', 'eventora'), $eventora_methods[$eventora_method])); ?></button>
                                    <?php endif; ?>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <h2><?php esc_html_e('History', 'eventora'); ?></h2>
    <?php $eventora_hist = Eventora_Payouts::history(0, 100); ?>
    <?php if (!$eventora_hist) : ?>
        <p><?php esc_html_e('No payouts yet.', 'eventora'); ?></p>
    <?php else : ?>
        <table class="widefat striped">
            <thead><tr><th><?php esc_html_e('Date', 'eventora'); ?></th><th><?php esc_html_e('Organizer', 'eventora'); ?></th><th><?php esc_html_e('Tickets', 'eventora'); ?></th><th><?php esc_html_e('Sales', 'eventora'); ?></th><th><?php esc_html_e('Commission', 'eventora'); ?></th><th><?php esc_html_e('Paid out', 'eventora'); ?></th><th><?php esc_html_e('Method', 'eventora'); ?></th><th><?php esc_html_e('Status', 'eventora'); ?></th><th><?php esc_html_e('Reference', 'eventora'); ?></th></tr></thead>
            <tbody>
                <?php foreach ($eventora_hist as $eventora_p) : ?>
                    <?php $eventora_u = get_userdata((int) $eventora_p->user_id); ?>
                    <tr>
                        <td><?php echo esc_html(Eventora_Attendees::local_time($eventora_p->created, 'Y-m-d H:i')); ?></td>
                        <td><?php echo esc_html($eventora_u ? $eventora_u->display_name : '#' . $eventora_p->user_id); ?></td>
                        <td><?php echo esc_html((string) (int) $eventora_p->tickets); ?></td>
                        <td><?php echo esc_html(Eventora_Attendees::money((float) $eventora_p->gross, $eventora_p->currency)); ?></td>
                        <td><?php echo esc_html(Eventora_Attendees::money((float) $eventora_p->fee, $eventora_p->currency)); ?></td>
                        <td><strong><?php echo esc_html(Eventora_Attendees::money((float) $eventora_p->amount, $eventora_p->currency)); ?></strong></td>
                        <td><?php echo esc_html($eventora_methods[$eventora_p->method] ?? ucfirst($eventora_p->method)); ?></td>
                        <td><span class="eventora-status eventora-status--<?php echo esc_attr('paid' === $eventora_p->status ? 'confirmed' : ('failed' === $eventora_p->status ? 'cancelled' : 'pending')); ?>"><?php echo esc_html(Eventora_Payouts::status_label($eventora_p->status)); ?></span><?php echo 'failed' === $eventora_p->status && $eventora_p->note ? '<br><span class="description">' . esc_html($eventora_p->note) . '</span>' : ''; ?></td>
                        <td><?php echo $eventora_p->reference ? '<code>' . esc_html($eventora_p->reference) . '</code>' : ''; ?><?php echo 'failed' !== $eventora_p->status && $eventora_p->note ? ($eventora_p->reference ? '<br>' : '') . '<span class="description">' . esc_html($eventora_p->note) . '</span>' : ''; ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
