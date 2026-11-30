<?php
if (!defined('INCLUDED')) {
    http_response_code(403);
    exit;
}
/**
 * Admin — Form editor view.
 * Name, recipient email override, success message, and the visual field
 * builder. The builder runs client-side (formbuilder-editor.js) from the
 * JSON data islands at the bottom of this template and submits its state
 * as a single "schema" JSON field.
 */

$editId = trim($_GET['id'] ?? '');
$form   = $editId !== '' ? fb_load_form($editId) : null;
$isNew  = $form === null;

if (!$isNew && $editId !== '' && $form === null) {
    // Stale/invalid id in the URL — fall back to a blank new-form state
    // rather than erroring, same forgiving behaviour as the rest of the admin.
    $isNew = true;
}

$form = $form ?? [
    'id'              => '',
    'name'            => '',
    'recipient_email' => '',
    'success_message' => '',
    'notify_by_email' => true,
    'fields'          => [],
];

$csrf = fb_generate_csrf();
?>
<form method="post" action="<?php echo hsc(fb_admin_actions_url()); ?>" class="fb-form-editor" id="fb-editor-form">
    <input type="hidden" name="_csrf" value="<?php echo hsc($csrf); ?>">
    <input type="hidden" name="return_url" value="<?php echo hsc(fb_admin_page_url('forms')); ?>">
    <input type="hidden" name="action" value="save_form">
    <input type="hidden" name="id" value="<?php echo hsc($form['id']); ?>">

    <section class="fb-settings-section">
        <div class="fb-field">
            <label for="fb-name"><?php echo hsc(fb_t('fb_form_name', 'Form name', 'admin')); ?></label>
            <input type="text" id="fb-name" name="name" value="<?php echo hsc($form['name']); ?>" required>
        </div>

        <div class="fb-field">
            <label for="fb-shortcode-id"><?php echo hsc(fb_t('fb_shortcode_id', 'Shortcode identifier', 'admin')); ?></label>
            <input type="text" id="fb-shortcode-id" name="shortcode_id" value="<?php echo hsc($form['id']); ?>" maxlength="64" pattern="[a-z0-9\-]*" placeholder="<?php echo hsc(fb_t('fb_shortcode_id_placeholder', 'Generated from the form name when left empty', 'admin')); ?>" data-fb-shortcode-id data-taken="<?php echo hsc(json_encode(array_values(array_diff(array_keys(fb_load_form_index()), [$form['id']])))); ?>" data-taken-message="<?php echo hsc(fb_t('fb_shortcode_id_taken', 'This identifier is already used by another form.', 'admin')); ?>">
            <p class="fb-field-help"><?php echo hsc(fb_t('fb_shortcode_id_help', 'Used in the shortcode [form id="identifier"]. Lowercase letters, numbers and hyphens. Changing it keeps the submissions but breaks the shortcode wherever you already pasted it: update those pages.', 'admin')); ?></p>
        </div>

        <div class="fb-field fb-field--checkbox">
            <label>
                <input type="checkbox" id="fb-notify-by-email" <?php echo (!isset($form['notify_by_email']) || !empty($form['notify_by_email'])) ? 'checked' : ''; ?> data-fb-notify-checkbox>
                <?php echo hsc(fb_t('fb_notify_by_email', 'Receive submissions by email', 'admin')); ?>
            </label>
            <input type="hidden" name="notify_by_email" value="<?php echo (!isset($form['notify_by_email']) || !empty($form['notify_by_email'])) ? '1' : '0'; ?>" data-fb-notify-flag>
            <p class="fb-field-help"><?php echo hsc(fb_t('fb_notify_by_email_help', 'Submissions are always saved and visible under Submissions. When unchecked, no notification email is sent.', 'admin')); ?></p>
        </div>

        <div class="fb-field">
            <label for="fb-recipient"><?php echo hsc(fb_t('fb_recipient_email', 'Recipient email', 'admin')); ?></label>
            <input type="email" id="fb-recipient" name="recipient_email" value="<?php echo hsc($form['recipient_email']); ?>" placeholder="<?php echo hsc(fb_t('fb_recipient_email_placeholder', 'Leave empty to use the site contact address', 'admin')); ?>">
            <p class="fb-field-help"><?php echo hsc(fb_t('fb_recipient_email_help', 'The PDF recap of each submission is sent to this address. Leave empty to use the site\'s default contact email.', 'admin')); ?></p>
        </div>

        <div class="fb-field">
            <label for="fb-success"><?php echo hsc(fb_t('fb_success_message', 'Success message', 'admin')); ?></label>
            <input type="text" id="fb-success" name="success_message" value="<?php echo hsc($form['success_message']); ?>" placeholder="<?php echo hsc(fb_t('fb_success_message_placeholder', 'Thank you, your submission has been received.', 'admin')); ?>">
        </div>
    </section>

    <input type="hidden" name="schema" id="fb-schema-input">

    <section class="fb-settings-section">
        <h2><?php echo hsc(fb_t('fb_fields_title', 'Fields', 'admin')); ?></h2>
        <p class="fb-field-help"><?php echo hsc(fb_t('fb_builder_hint', 'Click a field to edit it. Drag fields to reorder them, and pick a width to place several fields on the same line.', 'admin')); ?></p>
        <div id="fb-builder" class="fbb-wrap"></div>
        <button type="button" class="fb-btn" id="fb-add-section"><?php echo hsc(fb_t('fb_add_section', 'Add a section', 'admin')); ?></button>
    </section>

    <div class="fb-form-actions">
        <button type="submit" class="fb-btn fb-btn--primary"><?php echo hsc(fb_t('fb_save_form', 'Save form', 'admin')); ?></button>
        <a href="<?php echo hsc(fb_admin_page_url('forms')); ?>" class="fb-btn"><?php echo hsc(fb_t('fb_cancel', 'Cancel', 'admin')); ?></a>
        <?php if (!$isNew): ?>
        <a href="<?php echo hsc(fb_preview_url($form['id'])); ?>" class="fb-btn" target="_blank" rel="noopener" title="<?php echo hsc(fb_t('fb_preview_help', 'Opens your site with the saved version of this form. Save first to preview your latest changes.', 'admin')); ?>"><?php echo hsc(fb_t('fb_action_preview', 'Preview on the site', 'admin')); ?></a>
        <?php endif; ?>
    </div>
</form>

<script type="application/json" id="fb-schema-data"><?php echo json_encode(['sections' => fb_sections_from_fields($form['fields'])], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<script type="application/json" id="fb-schema-i18n"><?php echo json_encode(fb_builder_i18n(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
