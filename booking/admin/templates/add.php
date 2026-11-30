<?php
if (!defined('INCLUDED')) {
    http_response_code(403);
    exit;
}

$csrf = bk_generate_csrf();
$msg = $_GET['msg'] ?? '';
$settings = bk_load_settings();

$form = $_SESSION['bk_add_form'] ?? [];
unset($_SESSION['bk_add_form']);
$form = array_merge([
    'type' => '', 'date' => date('Y-m-d'), 'start_time' => '', 'first_name' => '', 'last_name' => '',
    'email' => '', 'phone' => '', 'notes' => '', 'send_email' => true,
], $form);

$errorMap = [
    'invalid' => bk_t('bk_create_error_invalid', 'Please fill in the type, date, time, a name and a valid email address.', 'admin'),
    'overlap' => bk_t('bk_create_error_overlap', 'This time slot overlaps an existing pending or confirmed appointment.', 'admin'),
    'error'   => bk_t('bk_create_error_generic', 'The appointment could not be saved.', 'admin'),
];
?>
<?php if (isset($errorMap[$msg])): ?>
    <div class="message error"><?php echo hsc($errorMap[$msg]); ?></div>
<?php endif; ?>

<form method="post" action="<?php echo hsc(bk_admin_actions_url()); ?>" class="bk-settings-form">
    <input type="hidden" name="_csrf" value="<?php echo hsc($csrf); ?>">
    <input type="hidden" name="return_url" value="<?php echo hsc(bk_admin_page_url('add')); ?>">
    <input type="hidden" name="action" value="create_appointment">

    <section class="bk-settings-section">
        <h2><?php echo hsc(bk_t('bk_add_title', 'New appointment', 'admin')); ?></h2>
        <p class="bk-field-help"><?php echo hsc(bk_t('bk_add_help', 'The appointment is created as confirmed. Opening hours and minimum notice are not enforced, but it cannot overlap another appointment.', 'admin')); ?></p>

        <div class="bk-field">
            <label for="bk-add-type"><?php echo hsc(bk_t('bk_add_type', 'Appointment type', 'admin')); ?></label>
            <select id="bk-add-type" name="type" required>
                <?php foreach ($settings['appointment_types'] as $key => $t): ?>
                    <option value="<?php echo hsc($key); ?>" <?php echo $form['type'] === $key ? 'selected' : ''; ?>><?php echo hsc($t['label'] . ' (' . (int)$t['duration'] . ' min)'); ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="bk-field">
            <label for="bk-add-date"><?php echo hsc(bk_t('bk_add_date', 'Date', 'admin')); ?></label>
            <input type="date" id="bk-add-date" name="date" value="<?php echo hsc($form['date']); ?>" required>
        </div>

        <div class="bk-field">
            <label for="bk-add-time"><?php echo hsc(bk_t('bk_add_time', 'Start time', 'admin')); ?></label>
            <input type="time" id="bk-add-time" name="start_time" value="<?php echo hsc($form['start_time']); ?>" required>
        </div>

        <div class="bk-field">
            <label for="bk-add-first"><?php echo hsc(bk_t('bk_add_first_name', 'First name', 'admin')); ?></label>
            <input type="text" id="bk-add-first" name="first_name" maxlength="100" value="<?php echo hsc($form['first_name']); ?>">
        </div>

        <div class="bk-field">
            <label for="bk-add-last"><?php echo hsc(bk_t('bk_add_last_name', 'Last name', 'admin')); ?></label>
            <input type="text" id="bk-add-last" name="last_name" maxlength="100" value="<?php echo hsc($form['last_name']); ?>">
        </div>

        <div class="bk-field">
            <label for="bk-add-email"><?php echo hsc(bk_t('bk_add_email', 'Email', 'admin')); ?></label>
            <input type="email" id="bk-add-email" name="email" maxlength="254" value="<?php echo hsc($form['email']); ?>">
        </div>

        <div class="bk-field">
            <label for="bk-add-phone"><?php echo hsc(bk_t('bk_add_phone', 'Phone', 'admin')); ?></label>
            <input type="text" id="bk-add-phone" name="phone" maxlength="30" value="<?php echo hsc($form['phone']); ?>">
        </div>

        <div class="bk-field">
            <label for="bk-add-notes"><?php echo hsc(bk_t('bk_add_notes', 'Notes', 'admin')); ?></label>
            <textarea id="bk-add-notes" name="notes" rows="3" maxlength="2000"><?php echo hsc($form['notes']); ?></textarea>
        </div>

        <div class="bk-field bk-field--checkbox">
            <label>
                <input type="checkbox" name="send_email" <?php echo !empty($form['send_email']) ? 'checked' : ''; ?>>
                <?php echo hsc(bk_t('bk_add_send_email', 'Send a confirmation email to the client', 'admin')); ?>
            </label>
            <p class="bk-field-help"><?php echo hsc(bk_t('bk_add_send_email_help', 'Only sent when an email address is provided. Uses the Confirmed email template and includes the calendar invitation.', 'admin')); ?></p>
        </div>
    </section>

    <div class="bk-form-actions">
        <button type="submit" class="bk-btn bk-btn--primary"><?php echo hsc(bk_t('bk_add_submit', 'Create appointment', 'admin')); ?></button>
        <a href="<?php echo hsc(bk_admin_page_url('requests')); ?>" class="bk-btn"><?php echo hsc(bk_t('bk_add_cancel', 'Back', 'admin')); ?></a>
    </div>
</form>
