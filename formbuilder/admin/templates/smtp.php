<?php
if (!defined('INCLUDED')) {
    http_response_code(403);
    exit;
}

$settings    = fb_load_settings();
$smtp        = $settings['smtp'];
$hasPassword = fb_load_smtp_password() !== '';
$sources     = fb_smtp_sources();
$csrf        = fb_generate_csrf();
$msg         = $_GET['msg'] ?? '';
$actionUrl   = fb_admin_actions_url();
$returnUrl   = fb_admin_page_url('smtp');
$testError   = '';
if ($msg === 'test_failed' && !empty($_SESSION['fb_smtp_test_error'])) {
    $testError = (string)$_SESSION['fb_smtp_test_error'];
    unset($_SESSION['fb_smtp_test_error']);
}
$flash = [
    'saved'         => ['success', 'fb_smtp_saved', 'SMTP settings saved.'],
    'brevo_applied' => ['success', 'fb_smtp_brevo_applied', 'Brevo server settings applied. Enter your SMTP login and key, then save.'],
    'imported'      => ['success', 'fb_smtp_imported', 'SMTP settings imported. Send a test email to check them.'],
    'import_failed' => ['error', 'fb_smtp_import_failed', 'Nothing to import: that plugin has no SMTP server configured.'],
    'test_sent'     => ['success', 'fb_smtp_test_sent', 'Test email sent successfully.'],
    'test_failed'   => ['error', 'fb_smtp_test_failed', 'The test email could not be sent.'],
    'error'         => ['error', 'fb_smtp_error', 'The settings could not be saved.'],
];
?>
<?php if (isset($flash[$msg])): ?>
    <div class="message <?php echo hsc($flash[$msg][0]); ?>">
        <?php echo hsc(fb_t($flash[$msg][1], $flash[$msg][2], 'admin')); ?>
        <?php if ($testError !== ''): ?><br><code><?php echo hsc($testError); ?></code><?php endif; ?>
    </div>
<?php endif; ?>

<p class="fb-field-help">
    <?php echo hsc(fb_t('fb_smtp_intro', "By default, this plugin sends emails through your hosting provider's built-in mail server. Connecting a dedicated SMTP provider (Brevo, Mailjet, Amazon SES, or your email provider's own SMTP) generally improves delivery. Leave disabled if you're not sure: the plugin keeps working as before.", 'admin')); ?>
</p>

<?php if ($sources): ?>
<section class="fb-settings-section">
    <h2><?php echo hsc(fb_t('fb_smtp_import_title', 'Import from another plugin', 'admin')); ?></h2>
    <p class="fb-field-help"><?php echo hsc(fb_t('fb_smtp_import_hint', 'Copy the SMTP server, sender and password already configured in another plugin. The settings are copied once: later changes there do not affect this plugin.', 'admin')); ?></p>
    <form method="post" action="<?php echo hsc($actionUrl); ?>">
        <input type="hidden" name="_csrf" value="<?php echo hsc($csrf); ?>">
        <input type="hidden" name="return_url" value="<?php echo hsc($returnUrl); ?>">
        <input type="hidden" name="action" value="import_smtp">
        <?php foreach ($sources as $key => $source): ?>
        <button type="submit" name="source" value="<?php echo hsc($key); ?>" class="fb-btn"><?php echo hsc(fb_t('fb_smtp_import_from', 'Import from', 'admin') . ' ' . $source['label']); ?></button>
        <?php endforeach; ?>
    </form>
</section>
<?php endif; ?>

<section class="fb-settings-section">
    <h2><?php echo hsc(fb_t('fb_smtp_brevo_title', 'Brevo (free plan available)', 'admin')); ?></h2>
    <p class="fb-field-help"><?php echo hsc(fb_t('fb_smtp_brevo_hint', 'Fills in the Brevo server and turns SMTP on.', 'admin')); ?></p>
    <form method="post" action="<?php echo hsc($actionUrl); ?>" class="fb-settings-form">
        <input type="hidden" name="_csrf" value="<?php echo hsc($csrf); ?>">
        <input type="hidden" name="return_url" value="<?php echo hsc($returnUrl); ?>">
        <input type="hidden" name="action" value="smtp_preset_brevo">
        <div class="fb-form-actions">
            <button type="submit" class="fb-btn"><?php echo hsc(fb_t('fb_smtp_brevo_apply', 'Apply Brevo settings', 'admin')); ?></button>
        </div>
    </form>
</section>

<form method="post" action="<?php echo hsc($actionUrl); ?>" class="fb-settings-form">
    <input type="hidden" name="_csrf" value="<?php echo hsc($csrf); ?>">
    <input type="hidden" name="return_url" value="<?php echo hsc($returnUrl); ?>">
    <input type="hidden" name="action" value="save_smtp_settings">

    <section class="fb-settings-section">
        <h2><?php echo hsc(fb_t('fb_smtp_section_title', 'SMTP transport', 'admin')); ?></h2>

        <div class="fb-field fb-field--checkbox">
            <label>
                <input type="checkbox" name="smtp_enabled"<?php echo !empty($smtp['enabled']) ? ' checked' : ''; ?>>
                <?php echo hsc(fb_t('fb_smtp_enabled', "Send emails via SMTP instead of the server's default mail function", 'admin')); ?>
            </label>
        </div>

        <div class="fb-field">
            <label for="fb-smtp-host"><?php echo hsc(fb_t('fb_smtp_host', 'SMTP host', 'admin')); ?></label>
            <input type="text" id="fb-smtp-host" name="smtp_host" value="<?php echo hsc($smtp['host']); ?>" placeholder="smtp-relay.brevo.com">
        </div>

        <div class="fb-field">
            <label for="fb-smtp-port"><?php echo hsc(fb_t('fb_smtp_port', 'Port', 'admin')); ?></label>
            <input type="number" id="fb-smtp-port" name="smtp_port" min="1" max="65535" value="<?php echo (int)$smtp['port']; ?>">
            <p class="fb-field-help"><?php echo hsc(fb_t('fb_smtp_port_help', 'Common values: 587 (STARTTLS, recommended), 465 (SSL), 25 (unencrypted, not recommended).', 'admin')); ?></p>
        </div>

        <div class="fb-field">
            <label for="fb-smtp-encryption"><?php echo hsc(fb_t('fb_smtp_encryption', 'Encryption', 'admin')); ?></label>
            <select id="fb-smtp-encryption" name="smtp_encryption">
                <option value="tls"<?php echo $smtp['encryption'] === 'tls' ? ' selected' : ''; ?>><?php echo hsc(fb_t('fb_smtp_encryption_tls', 'STARTTLS (recommended, usually port 587)', 'admin')); ?></option>
                <option value="ssl"<?php echo $smtp['encryption'] === 'ssl' ? ' selected' : ''; ?>><?php echo hsc(fb_t('fb_smtp_encryption_ssl', 'SSL/TLS (usually port 465)', 'admin')); ?></option>
                <option value="none"<?php echo $smtp['encryption'] === 'none' ? ' selected' : ''; ?>><?php echo hsc(fb_t('fb_smtp_encryption_none', 'None (not recommended)', 'admin')); ?></option>
            </select>
        </div>

        <div class="fb-field fb-field--checkbox">
            <label>
                <input type="checkbox" name="smtp_auth"<?php echo !empty($smtp['auth']) ? ' checked' : ''; ?>>
                <?php echo hsc(fb_t('fb_smtp_auth', 'This server requires a username and password', 'admin')); ?>
            </label>
        </div>

        <div class="fb-field">
            <label for="fb-smtp-username"><?php echo hsc(fb_t('fb_smtp_username', 'Username', 'admin')); ?></label>
            <input type="text" id="fb-smtp-username" name="smtp_username" value="<?php echo hsc($smtp['username']); ?>" autocomplete="off">
        </div>

        <div class="fb-field">
            <label for="fb-smtp-password"><?php echo hsc(fb_t('fb_smtp_password', 'Password', 'admin')); ?></label>
            <input type="password" id="fb-smtp-password" name="smtp_password" value="" autocomplete="new-password" placeholder="<?php echo $hasPassword ? hsc(fb_t('fb_smtp_password_saved_placeholder', '•••••••• (saved, leave empty to keep it)', 'admin')) : ''; ?>">
            <p class="fb-field-help"><?php echo hsc(fb_t('fb_smtp_password_help', 'Leave empty when saving to keep the currently stored password unchanged. Type a new one to replace it.', 'admin')); ?></p>
        </div>

        <p class="fb-field-help"><?php echo hsc(fb_t('fb_smtp_sender_note', 'The sender address and name come from the Settings tab. Most SMTP servers only accept a sender address on a domain you have verified.', 'admin')); ?></p>
    </section>

    <div class="fb-form-actions">
        <button type="submit" class="fb-btn fb-btn--primary"><?php echo hsc(fb_t('fb_smtp_save', 'Save SMTP settings', 'admin')); ?></button>
    </div>
</form>

<section class="fb-settings-section">
    <h2><?php echo hsc(fb_t('fb_smtp_test_title', 'Test this configuration', 'admin')); ?></h2>
    <p class="fb-field-help"><?php echo hsc(fb_t('fb_smtp_test_help', "Sends a short test email using the saved settings (save your changes first). Uses SMTP if enabled, otherwise the server's default mail function.", 'admin')); ?></p>
    <form method="post" action="<?php echo hsc($actionUrl); ?>" class="fb-settings-form">
        <input type="hidden" name="_csrf" value="<?php echo hsc($csrf); ?>">
        <input type="hidden" name="return_url" value="<?php echo hsc($returnUrl); ?>">
        <input type="hidden" name="action" value="send_smtp_test">
        <div class="fb-field">
            <label for="fb-smtp-test-email"><?php echo hsc(fb_t('fb_smtp_test_email', 'Send test to', 'admin')); ?></label>
            <input type="email" id="fb-smtp-test-email" name="test_email" value="" required placeholder="you@example.com">
        </div>
        <div class="fb-form-actions">
            <button type="submit" class="fb-btn"><?php echo hsc(fb_t('fb_smtp_test_send', 'Send test email', 'admin')); ?></button>
        </div>
    </form>
</section>
