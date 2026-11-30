<?php
/**
 * Form Builder Plugin — Admin Page Renderer
 *
 * Exposes formbuilder_render_admin_page($view): array, the contract
 * required by admin/index.php's plugin_page router. Mirrors the Booking
 * plugin's admin/admin-page.php.
 */

if (defined('FB_ADMIN_PAGE_LOADED')) return;
define('FB_ADMIN_PAGE_LOADED', true);

require_once __DIR__ . '/../formbuilder-functions.php';
require_once __DIR__ . '/../formbuilder-i18n.php';
require_once __DIR__ . '/../formbuilder-data-layer.php';

/**
 * Base URL for links within the plugin's admin page. Absolute path — see
 * the Booking plugin's bk_admin_page_url() for why a relative path would
 * break when linked from actions.php (which lives outside /admin/).
 */
function fb_admin_page_url(string $view, array $extraParams = []): string
{
    $params = array_merge(['action' => 'plugin_page', 'slug' => 'formbuilder', 'view' => $view], $extraParams);

    $settingsFile = dirname(__DIR__, 3) . '/config.json';
    $adminDir     = 'admin';
    if (file_exists($settingsFile)) {
        $decoded = json_decode(file_get_contents($settingsFile), true);
        if (is_array($decoded) && !empty($decoded['admin_dir'])) {
            $adminDir = $decoded['admin_dir'];
        }
    }

    return fb_site_base_url() . $adminDir . '/index.php?' . http_build_query($params);
}

function fb_preview_url(string $formId): string
{
    return fb_site_base_url() . '?' . http_build_query(['fb_preview' => $formId]);
}

function fb_admin_actions_url(): string
{
    return fb_plugin_base_url() . 'admin/actions.php';
}

function fb_builder_i18n(): array
{
    $t = fn(string $key, string $fallback) => fb_t($key, $fallback, 'admin');
    $i18n = [
        'types'            => fb_field_types(),
        'layout'           => ['note', 'divider', 'spacer'],
        'tones'            => fb_note_tones(),
        'widths'           => fb_field_widths(),
        'field_label'      => $t('fb_field_label', 'Label'),
        'field_type'       => $t('fb_field_type', 'Type'),
        'field_key'        => $t('fb_field_key', 'Key'),
        'field_width'      => $t('fb_field_width', 'Width'),
        'field_help'       => $t('fb_b_help', 'Help text'),
        'field_placeholder' => $t('fb_b_placeholder', 'Example text'),
        'field_options'    => $t('fb_dropdown_options', 'Dropdown options (one per line)'),
        'required'         => $t('fb_b_required', 'Required'),
        'optional'         => $t('fb_b_optional', 'Optional'),
        'field_required'   => $t('fb_field_required', 'Required'),
        'field_link_label' => $t('fb_field_link_label', 'Link text'),
        'field_link_label_hint' => $t('fb_field_link_label_hint', 'e.g. terms of use'),
        'field_link_url'   => $t('fb_field_link_url', 'Link URL'),
        'note_text'        => $t('fb_b_note_text', 'Note text'),
        'note_tone'        => $t('fb_b_note_tone', 'Note style'),
        'section_title'    => $t('fb_b_section_title', 'Section title'),
        'section_untitled' => $t('fb_b_section_untitled', 'Untitled section'),
        'fields_count'     => $t('fb_b_fields_count', 'fields'),
        'quick_add_ph'     => $t('fb_b_quick_add_ph', 'Type a field label and press Enter'),
        'paste_list'       => $t('fb_b_paste_list', 'Paste a list'),
        'paste_ph'         => $t('fb_b_paste_ph', 'One field label per line'),
        'paste_add'        => $t('fb_b_paste_add', 'Add these fields'),
        'paste_cancel'     => $t('fb_b_paste_cancel', 'Cancel'),
        'paste_limit'      => $t('fb_b_paste_limit', 'The maximum number of fields was reached.'),
        'drag'             => $t('fb_drag_to_reorder', 'Drag to reorder'),
        'move_up'          => $t('fb_b_move_up', 'Move up'),
        'move_down'        => $t('fb_b_move_down', 'Move down'),
        'remove'           => $t('fb_remove_field', 'Remove'),
        'duplicate'        => $t('fb_b_duplicate', 'Duplicate'),
        'copy_suffix'      => $t('fb_b_copy_suffix', '(copy)'),
        'confirm_remove'   => $t('fb_b_confirm_remove', 'Remove this item?'),
        'panel_hint'       => $t('fb_b_panel_hint', 'Select a field to edit its settings.'),
        'panel_title'      => $t('fb_b_panel_title', 'Field settings'),
        'key_warning'      => $t('fb_b_key_warning', 'Changing the key detaches this field from its past submissions.'),
        'add_term'         => $t('fb_add_field', 'Add field'),
        'add_option_hint'  => $t('fb_options_placeholder', 'One option per line'),
    ];
    foreach (array_merge(fb_field_types(), ['section', 'note', 'divider', 'spacer']) as $type) {
        $i18n['type_' . $type] = $t('fb_type_' . $type, $type);
    }
    foreach (fb_note_tones() as $tone) {
        $i18n['tone_' . $tone] = $t('fb_b_tone_' . $tone, $tone);
    }
    return $i18n;
}

/**
 * Plugin contract entry point — see admin/index.php's plugin_page router.
 */
function formbuilder_render_admin_page(string $view): array
{
    require_once __DIR__ . '/../formbuilder-security.php';

    $validViews = ['forms', 'edit', 'submissions', 'settings', 'smtp'];
    if (!in_array($view, $validViews, true)) {
        $view = 'forms';
    }

    ob_start();
    ?>
    <div class="tabs fb-subnav">
        <a href="<?php echo htmlspecialchars(fb_admin_page_url('forms')); ?>" class="tab <?php echo in_array($view, ['forms', 'edit'], true) ? 'active' : ''; ?>"><?php echo htmlspecialchars(fb_t('fb_nav_forms', 'Forms', 'admin')); ?></a>
        <a href="<?php echo htmlspecialchars(fb_admin_page_url('submissions')); ?>" class="tab <?php echo $view === 'submissions' ? 'active' : ''; ?>"><?php echo htmlspecialchars(fb_t('fb_nav_submissions', 'Submissions', 'admin')); ?></a>
        <a href="<?php echo htmlspecialchars(fb_admin_page_url('settings')); ?>" class="tab <?php echo $view === 'settings' ? 'active' : ''; ?>"><?php echo htmlspecialchars(fb_t('fb_nav_settings', 'Settings', 'admin')); ?></a>
        <a href="<?php echo htmlspecialchars(fb_admin_page_url('smtp')); ?>" class="tab <?php echo $view === 'smtp' ? 'active' : ''; ?>"><?php echo htmlspecialchars(fb_t('fb_nav_smtp', 'SMTP', 'admin')); ?></a>
    </div>
    <?php

    switch ($view) {
        case 'edit':
            require __DIR__ . '/templates/edit.php';
            break;
        case 'submissions':
            require __DIR__ . '/templates/submissions.php';
            break;
        case 'settings':
            require __DIR__ . '/templates/settings.php';
            break;
        case 'smtp':
            require_once __DIR__ . '/../formbuilder-mail.php';
            require_once __DIR__ . '/../formbuilder-smtp.php';
            require __DIR__ . '/templates/smtp.php';
            break;
        case 'forms':
        default:
            require __DIR__ . '/templates/forms.php';
            break;
    }

    $html = ob_get_clean();

    ob_start();
    ?>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(fb_plugin_base_url() . 'assets/css/formbuilder-admin-embed.css'); ?>?v=<?php echo @filemtime(__DIR__ . '/../assets/css/formbuilder-admin-embed.css'); ?>">
    <?php if ($view === 'edit'): ?>
    <script src="<?php echo htmlspecialchars(fb_plugin_base_url() . 'assets/js/formbuilder-editor.js'); ?>?v=<?php echo @filemtime(__DIR__ . '/../assets/js/formbuilder-editor.js'); ?>" defer></script>
    <?php endif; ?>
    <?php
    $extraHead = ob_get_clean();

    return [
        'title'      => fb_t('fb_admin_title', 'Form Builder', 'admin'),
        'html'       => $html,
        'extra_head' => $extraHead,
    ];
}
