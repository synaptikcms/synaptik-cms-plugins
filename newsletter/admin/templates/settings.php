<?php
if (!defined('INCLUDED')) {
    http_response_code(403);
    exit;
}
/**
 * Admin — Sender settings view.
 *
 * Sender identity used by every outgoing email (confirmation, welcome,
 * digest, custom newsletter) plus the admin dashboard widget toggle. The
 * transport itself — PHP mail() or SMTP — is configured on the separate
 * SMTP tab (templates/smtp.php).
 */

$settings = nl_load_settings();
$csrf     = nl_generate_csrf();
$msg      = $_GET['msg'] ?? '';
?>
<?php if ($msg === 'saved'): ?>
    <div class="message success"><?php echo hsc(nl_t('nl_settings_saved', 'Settings saved.', 'admin')); ?></div>
<?php endif; ?>

<form method="post" action="<?php echo hsc(nl_admin_actions_url()); ?>" class="nl-settings">
    <input type="hidden" name="_csrf" value="<?php echo hsc($csrf); ?>">
    <input type="hidden" name="action" value="save_settings">

    <div class="nl-panel">
        <h2><?php echo hsc(nl_t('nl_settings_signup_title', 'Signup form', 'admin')); ?></h2>
        <p class="nl-panel-hint"><?php echo hsc(nl_t('nl_settings_shortcode_hint', 'Paste this shortcode in any page, article or project to display the signup form.', 'admin')); ?></p>
        <code class="nl-shortcode">[newsletter_signup]</code>

        <div class="nl-cols nl-cols--3">
            <div class="nl-field">
                <label for="nl-name-field"><?php echo hsc(nl_t('nl_settings_name_field', 'Name field on the signup form', 'admin')); ?></label>
                <select id="nl-name-field" name="name_field">
                    <?php foreach (['off', 'optional', 'required'] as $nameOpt): ?>
                    <option value="<?php echo hsc($nameOpt); ?>"<?php echo ($settings['name_field'] ?? 'off') === $nameOpt ? ' selected' : ''; ?>><?php echo hsc(nl_t('nl_settings_name_field_' . $nameOpt, $nameOpt, 'admin')); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="nl-field">
                <label for="nl-name-fallback"><?php echo hsc(nl_t('nl_settings_name_fallback', 'Text used when a subscriber has no name', 'admin')); ?></label>
                <input type="text" id="nl-name-fallback" name="name_fallback" maxlength="100" value="<?php echo hsc($settings['name_fallback'] ?? ''); ?>" placeholder="<?php echo hsc(nl_t('nl_settings_name_fallback_placeholder', 'Leave empty to insert nothing', 'admin')); ?>">
            </div>
            <div class="nl-field">
                <label for="nl-button-color"><?php echo hsc(nl_t('nl_settings_button_color', 'Subscribe button color', 'admin')); ?></label>
                <div class="nl-color-row nl-field--checkbox">
                    <input type="color" id="nl-button-color" name="button_color" value="<?php echo hsc(nl_button_color() ?: '#2563eb'); ?>">
                    <label><input type="checkbox" id="nl-button-color-default" name="button_color_default"<?php echo nl_button_color() === '' ? ' checked' : ''; ?>> <?php echo hsc(nl_t('nl_settings_button_color_default', 'Use the theme\'s default button color', 'admin')); ?></label>
                </div>
            </div>
        </div>

        <div class="nl-field nl-field--checkbox nl-field--last">
            <label>
                <input type="checkbox" name="show_dashboard_widget" <?php echo !empty($settings['show_dashboard_widget']) ? 'checked' : ''; ?>>
                <?php echo hsc(nl_t('nl_settings_show_dashboard_widget', 'Show subscribers widget on the admin dashboard', 'admin')); ?>
            </label>
        </div>
    </div>

    <div class="nl-cols nl-cols--2 nl-cols--top">
        <div class="nl-panel">
            <h2><?php echo hsc(nl_t('nl_settings_confirm_section', 'Confirmation email', 'admin')); ?></h2>
            <p class="nl-panel-hint"><?php echo hsc(nl_t('nl_settings_confirm_hint', 'Leave a field empty to use the default text. {{name}}, {{email}} and {{site_name}} work in the message.', 'admin')); ?></p>

            <?php foreach ([
                'confirm_subject' => ['nl_settings_confirm_subject', 'Email subject', 'newsletter_confirm_subject', 'Please confirm your subscription', false],
                'confirm_title'   => ['nl_settings_confirm_title', 'Heading', 'newsletter_confirm_title', 'Confirm your subscription', false],
                'confirm_message' => ['nl_settings_confirm_message', 'Message', 'newsletter_confirm_message_default', 'One last step: confirm your email address to start receiving our newsletter.', true],
                'confirm_button'  => ['nl_settings_confirm_button', 'Button label', 'newsletter_confirm_button', 'Confirm my subscription', false],
            ] as $confirmKey => [$labelKey, $labelFallback, $defKey, $defFallback, $isLong]): ?>
            <div class="nl-field">
                <label for="nl-<?php echo hsc($confirmKey); ?>"><?php echo hsc(nl_t($labelKey, $labelFallback, 'admin')); ?></label>
                <?php if ($isLong): ?>
                <textarea id="nl-<?php echo hsc($confirmKey); ?>" name="<?php echo hsc($confirmKey); ?>" rows="3" maxlength="600" placeholder="<?php echo hsc(nl_t($defKey, $defFallback)); ?>"><?php echo hsc($settings[$confirmKey] ?? ''); ?></textarea>
                <?php else: ?>
                <input type="text" id="nl-<?php echo hsc($confirmKey); ?>" name="<?php echo hsc($confirmKey); ?>" maxlength="150" value="<?php echo hsc($settings[$confirmKey] ?? ''); ?>" placeholder="<?php echo hsc(nl_t($defKey, $defFallback)); ?>">
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>

        <div class="nl-stack">
            <div class="nl-panel">
                <h2><?php echo hsc(nl_t('nl_settings_title', 'Sender settings', 'admin')); ?></h2>
                <p class="nl-panel-hint"><?php echo hsc(nl_t('nl_settings_hint', 'The name and address your subscribers see in their inbox.', 'admin')); ?></p>
                <div class="nl-field">
                    <label for="nl-from-name"><?php echo hsc(nl_t('nl_settings_from_name', 'Sender name', 'admin')); ?></label>
                    <input type="text" id="nl-from-name" name="from_name" value="<?php echo hsc($settings['from_name']); ?>" placeholder="<?php echo hsc(nl_t('nl_settings_from_name_placeholder', 'Defaults to the site title', 'admin')); ?>">
                </div>
                <div class="nl-field nl-field--last">
                    <label for="nl-from-email"><?php echo hsc(nl_t('nl_settings_from_email', 'Sender email', 'admin')); ?></label>
                    <input type="email" id="nl-from-email" name="from_email" value="<?php echo hsc($settings['from_email']); ?>" placeholder="noreply@<?php echo hsc($_SERVER['HTTP_HOST'] ?? 'yourdomain.com'); ?>">
                </div>
            </div>

            <div class="nl-panel">
                <h2><?php echo hsc(nl_t('nl_settings_reminder_title', 'Reminder for unconfirmed sign-ups', 'admin')); ?></h2>
                <div class="nl-field">
                    <label for="nl-reminder-days"><?php echo hsc(nl_t('nl_settings_reminder_days', 'Automatic reminder for unconfirmed sign-ups', 'admin')); ?></label>
                    <select id="nl-reminder-days" name="reminder_days">
                        <option value="0"<?php echo nl_reminder_days() === 0 ? ' selected' : ''; ?>><?php echo hsc(nl_t('nl_settings_reminder_off', 'Off', 'admin')); ?></option>
                        <?php foreach ([3, 7, 14, 30] as $reminderOpt): ?>
                        <option value="<?php echo $reminderOpt; ?>"<?php echo nl_reminder_days() === $reminderOpt ? ' selected' : ''; ?>><?php echo hsc(sprintf(nl_t('nl_settings_reminder_after', 'After %d days', 'admin'), $reminderOpt)); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="nl-panel-hint"><?php echo hsc(nl_t('nl_settings_reminder_hint', 'One reminder email is sent once, this many days after sign-up, to people who have not confirmed. It requires the cron job described below.', 'admin')); ?></p>
                </div>
                <details class="nl-details">
                    <summary><?php echo hsc(nl_t('nl_cron_title', 'Reminder cron job', 'admin')); ?></summary>
                    <p class="nl-panel-hint"><?php echo hsc(nl_t('nl_cron_hint', 'Schedule one of these in your hosting control panel, once a day. Keep the key private.', 'admin')); ?></p>
                    <p><strong><?php echo hsc(nl_t('nl_cron_url_label', 'URL (web cron)', 'admin')); ?></strong></p>
                    <code class="nl-shortcode"><?php echo hsc(nl_plugin_base_url() . 'newsletter-cron.php?key=' . nl_cron_key()); ?></code>
                    <p><strong><?php echo hsc(nl_t('nl_cron_cli_label', 'Command line', 'admin')); ?></strong></p>
                    <code class="nl-shortcode">php <?php echo hsc(dirname(__DIR__, 2) . '/newsletter-cron.php'); ?></code>
                </details>
            </div>
        </div>
    </div>

    <div class="nl-form-actions">
        <button type="submit" class="nl-btn nl-btn--primary"><?php echo hsc(nl_t('nl_settings_save', 'Save settings', 'admin')); ?></button>
    </div>
</form>
<script src="<?php echo hsc(nl_plugin_base_url() . 'assets/js/settings.js'); ?>?v=<?php echo (int)@filemtime(dirname(__DIR__, 2) . '/assets/js/settings.js'); ?>"></script>
