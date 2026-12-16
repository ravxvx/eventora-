<?php
/**
 * Front-end form for events, organizers and venues.
 *
 * Override: yourtheme/eventora/submit-form.php
 *
 * @package Eventora
 * @var array $args object, post_id, sections, values, errors (WP_Error|null), button, step, guest, email.
 */

if (!defined('ABSPATH')) {
    exit;
}

$eventora_errors = $args['errors'];
?>
<div class="eventora eventora-submit eventora-submit--<?php echo esc_attr($args['object']); ?>">
    <?php if ($eventora_errors && $eventora_errors->has_errors()) : ?>
        <div class="eventora-message eventora-message--error" role="alert" tabindex="-1">
            <p><strong><?php esc_html_e('Please check the form:', 'eventora'); ?></strong></p>
            <ul>
                <?php foreach ($eventora_errors->get_error_messages() as $eventora_msg) : ?>
                    <li><?php echo esc_html($eventora_msg); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form class="eventora-form" method="post" enctype="multipart/form-data" novalidate>
        <?php if ($args['guest']) : ?>
            <fieldset class="eventora-section eventora-section--account">
                <legend><?php esc_html_e('Your account', 'eventora'); ?></legend>
                <p class="eventora-desc">
                    <?php esc_html_e('We will create an account so you can edit your event later. You will get an email to set your password.', 'eventora'); ?>
                    <a href="<?php echo esc_url(wp_login_url(get_permalink())); ?>"><?php esc_html_e('Already have an account? Log in.', 'eventora'); ?></a>
                </p>
                <div class="eventora-field eventora-field--email">
                    <label class="eventora-label" for="eventora-account-email"><?php esc_html_e('Your email', 'eventora'); ?> <span class="eventora-required" aria-hidden="true">*</span></label>
                    <input type="email" class="eventora-input" id="eventora-account-email" name="eventora_account_email" value="<?php echo esc_attr($args['email']); ?>" required autocomplete="email">
                </div>
            </fieldset>
        <?php endif; ?>

        <?php foreach ($args['sections'] as $eventora_key => $eventora_section) : ?>
            <fieldset class="eventora-section eventora-section--<?php echo esc_attr($eventora_key); ?>">
                <?php if ($eventora_section['label']) : ?>
                    <legend><?php echo esc_html($eventora_section['label']); ?></legend>
                <?php endif; ?>
                <div class="eventora-section__fields">
                    <?php
                    foreach ($eventora_section['fields'] as $eventora_fkey => $eventora_field) {
                        Eventora_Fields::render($eventora_field, $args['values'][$eventora_fkey] ?? '', 'front');
                    }
                    ?>
                </div>
            </fieldset>
        <?php endforeach; ?>

        <p class="eventora-hp" aria-hidden="true">
            <label for="eventora-website-hp"><?php esc_html_e('Leave this field empty', 'eventora'); ?></label>
            <input type="text" id="eventora-website-hp" name="eventora_website_hp" value="" tabindex="-1" autocomplete="off">
        </p>
        <input type="hidden" name="eventora_form" value="<?php echo esc_attr($args['object']); ?>">
        <input type="hidden" name="eventora_step" value="<?php echo esc_attr($args['step']); ?>">
        <input type="hidden" name="eventora_post_id" value="<?php echo esc_attr((int) $args['post_id']); ?>">
        <?php wp_nonce_field('eventora_form_' . $args['object'], 'eventora_nonce'); ?>
        <p class="eventora-form__actions">
            <button type="submit" class="eventora-button eventora-button--primary"><?php echo esc_html($args['button']); ?></button>
        </p>
    </form>
</div>
