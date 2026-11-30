<?php
if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) { http_response_code(403); exit; }
/**
 * Form Builder Plugin — Shortcode Rendering
 *
 * Renders the [form id="x"] shortcode into a self-contained HTML <form>
 * built from the form's field schema. Assets are only injected on pages
 * that actually contain the shortcode — see formbuilder-init.php.
 */

if (defined('FB_SHORTCODE_LOADED')) return;
define('FB_SHORTCODE_LOADED', true);

require_once __DIR__ . '/formbuilder-functions.php';
require_once __DIR__ . '/formbuilder-data-layer.php';
require_once __DIR__ . '/formbuilder-i18n.php';
require_once __DIR__ . '/formbuilder-security.php';

function fb_width_class(string $width): string
{
    $map = ['quarter' => 'fb-w3', 'third' => 'fb-w4', 'half' => 'fb-w6', 'twothirds' => 'fb-w8', 'threequarters' => 'fb-w9'];
    return $map[$width] ?? 'fb-wfull';
}

function fb_render_field_html(array $field): string
{
    $type = $field['type'];

    if ($type === 'divider') {
        return '<hr class="fb-separator fb-separator--line fb-wfull">';
    }
    if ($type === 'spacer') {
        return '<div class="fb-separator fb-separator--space fb-wfull" aria-hidden="true"></div>';
    }
    if ($type === 'section') {
        return '<h3 class="fb-section fb-wfull">' . hsc($field['label']) . '</h3>';
    }
    if ($type === 'note') {
        return '<div class="fb-note fb-note--' . hsc($field['tone']) . ' fb-wfull">' . nl2br(hsc($field['label'])) . '</div>';
    }

    $key      = hsc($field['key']);
    $label    = hsc($field['label'] !== '' ? $field['label'] : $field['key']);
    $required = !empty($field['required']);
    $reqAttr  = $required ? ' required' : '';
    $reqMark  = $required ? ' *' : '';
    $id       = 'fb-' . $key;
    $cls      = 'fb-field ' . fb_width_class($field['width']);
    $phAttr   = $field['placeholder'] !== '' ? ' placeholder="' . hsc($field['placeholder']) . '"' : '';
    $help     = $field['help'] !== '' ? '<p class="fb-help" id="' . $id . '-help">' . hsc($field['help']) . '</p>' : '';
    $descAttr = $field['help'] !== '' ? ' aria-describedby="' . $id . '-help"' : '';

    switch ($type) {
        case 'textarea':
            return '<div class="' . $cls . '"><label for="' . $id . '">' . $label . $reqMark . '</label>'
                . '<textarea id="' . $id . '" name="' . $key . '" rows="4" maxlength="2000"' . $phAttr . $descAttr . $reqAttr . '></textarea>' . $help . '</div>';

        case 'dropdown':
            $options = '<option value="">' . hsc(fb_t('fb_select_placeholder', 'Select…')) . '</option>';
            foreach ($field['options'] as $option) {
                $optEsc = hsc($option);
                $options .= '<option value="' . $optEsc . '">' . $optEsc . '</option>';
            }
            return '<div class="' . $cls . '"><label for="' . $id . '">' . $label . $reqMark . '</label>'
                . '<span class="fb-select-wrap"><select id="' . $id . '" name="' . $key . '"' . $descAttr . $reqAttr . '>' . $options . '</select></span>' . $help . '</div>';

        case 'checkbox':
            $linkHtml = $field['link_url'] !== '' && $field['link_label'] !== ''
                ? ' <a href="' . hsc($field['link_url']) . '" target="_blank" rel="noopener noreferrer">' . hsc($field['link_label']) . '</a>'
                : '';
            return '<div class="' . $cls . ' fb-field--checkbox"><label><input type="checkbox" id="' . $id . '" name="' . $key . '" value="1"' . $descAttr . $reqAttr . '> ' . $label . $linkHtml . '</label>' . $help . '</div>';

        case 'email':
        case 'tel':
        case 'number':
        case 'url':
            return '<div class="' . $cls . '"><label for="' . $id . '">' . $label . $reqMark . '</label>'
                . '<input type="' . $type . '" id="' . $id . '" name="' . $key . '" maxlength="500"' . $phAttr . $descAttr . $reqAttr . '>' . $help . '</div>';

        case 'text':
        default:
            return '<div class="' . $cls . '"><label for="' . $id . '">' . $label . $reqMark . '</label>'
                . '<input type="text" id="' . $id . '" name="' . $key . '" maxlength="500"' . $phAttr . $descAttr . $reqAttr . '>' . $help . '</div>';
    }
}

function fb_group_fields_html(array $fields): string
{
    $html = '';
    foreach ($fields as $field) {
        $html .= fb_render_field_html($field);
    }
    return '<div class="fb-grid">' . $html . '</div>';
}

/**
 * Returns the full HTML for a [form id="x"] shortcode instance. Returns an
 * empty string if the form does not exist — fails silently rather than
 * showing a broken block on a live page.
 */
function fb_render_form_html(string $formId): string
{
    $form = fb_load_form($formId);
    if ($form === null) return '';

    $csrf   = fb_generate_csrf();
    $now    = time();
    $action = hsc(fb_plugin_base_url() . 'formbuilder-submit.php');
    $idEsc  = hsc($formId);

    $fieldsHtml = fb_group_fields_html($form['fields']);

    $tSubmit  = hsc(fb_t('fb_submit', 'Send'));
    $tSending = hsc(fb_t('fb_sending', 'Sending…'));
    $successMessage = $form['success_message'] !== ''
        ? hsc($form['success_message'])
        : hsc(fb_t('fb_default_success', 'Thank you, your submission has been received.'));

    $buttonColor    = fb_button_color();
    $highlightColor = fb_highlight_color();
    $vars = [];
    if ($buttonColor !== '') {
        $vars[] = '--fb-btn-bg:' . $buttonColor;
        $vars[] = '--fb-btn-fg:' . fb_button_text_color($buttonColor);
    }
    if ($highlightColor !== '') {
        $vars[] = '--fb-highlight:' . $highlightColor;
    }
    $styleAttr = $vars ? ' style="' . hsc(implode(';', $vars)) . '"' : '';

    return <<<HTML
    <form class="fb-form" method="post" action="{$action}" novalidate data-fb-form{$styleAttr}>
        <input type="hidden" name="form_id" value="{$idEsc}">
        <input type="hidden" name="_csrf" value="{$csrf}">
        <input type="hidden" name="_ft" value="{$now}">
        <div class="fb-honeypot" aria-hidden="true">
            <label for="fb-hp-{$idEsc}">Website</label>
            <input type="text" id="fb-hp-{$idEsc}" name="_hp" tabindex="-1" autocomplete="off">
        </div>

        {$fieldsHtml}

        <button type="submit" class="fb-submit" data-label-default="{$tSubmit}" data-label-sending="{$tSending}">{$tSubmit}</button>

        <div class="fb-message" role="status" hidden></div>
        <div class="fb-success" hidden>{$successMessage}</div>
    </form>
    HTML;
}

/**
 * Returns the <link>/<script> tags for the form widget. Injected once per
 * page by the output-buffer hook in formbuilder-init.php, only when at
 * least one [form ...] shortcode was found — keeps every other page
 * untouched and fast.
 */
function fb_render_assets(): string
{
    $pluginUrl = fb_plugin_base_url();
    $cssPath = __DIR__ . '/assets/css/formbuilder-form.css';
    $jsPath  = __DIR__ . '/assets/js/formbuilder-form.js';
    $cssV    = file_exists($cssPath) ? filemtime($cssPath) : time();
    $jsV     = file_exists($jsPath) ? filemtime($jsPath) : time();

    $html  = '<link rel="stylesheet" href="' . hsc($pluginUrl . 'assets/css/formbuilder-form.css?v=' . $cssV) . '">' . "\n";
    $html .= '<script src="' . hsc($pluginUrl . 'assets/js/formbuilder-form.js?v=' . $jsV) . '" defer></script>' . "\n";

    $jsStrings = [
        'error_generic'    => fb_t('fb_error_generic', 'An error occurred. Please try again.'),
        'error_validation' => fb_t('fb_error_validation', 'Please fill in all required fields.'),
        'error_rate'       => fb_t('fb_error_rate', 'Too many submissions. Please try again later.'),
    ];
    $html .= '<script type="application/json" data-window-var="FB_LANG">' . json_encode($jsStrings, JSON_UNESCAPED_UNICODE) . '</script>' . "\n";

    return $html;
}
