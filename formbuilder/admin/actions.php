<?php
/**
 * Form Builder Plugin — Admin Actions
 *
 * Handles all state-changing admin operations. Every action requires the
 * core admin session and a valid CSRF token, then redirects back to the
 * page the form was submitted from (return_url), with a status flag
 * appended. Never renders HTML itself — POST-only endpoint.
 */

require_once __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__) . '/formbuilder-mail.php';
require_once dirname(__DIR__) . '/formbuilder-smtp.php';
fb_admin_require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . fb_admin_page_url('forms'));
    exit;
}

if (!fb_verify_csrf(trim($_POST['_csrf'] ?? ''))) {
    http_response_code(403);
    exit('Invalid CSRF token.');
}

/**
 * Resolves a safe redirect target from the submitted return_url, appending
 * a status flag. Only accepts a same-host URL pointing at admin/index.php —
 * anything else falls back to the default view, closing off open-redirect
 * abuse via a tampered return_url field. Mirrors the Booking plugin's
 * bk_safe_redirect().
 */
function fb_safe_redirect(string $defaultView, array $params = []): void
{
    $fallback = fb_admin_page_url($defaultView, $params);
    $return   = $_POST['return_url'] ?? '';

    if ($return !== '') {
        $parsed      = parse_url($return);
        $currentHost = $_SERVER['HTTP_HOST'] ?? '';

        $isSameHost = $parsed !== false
            && isset($parsed['path'])
            && (empty($parsed['host']) || strcasecmp($parsed['host'], $currentHost) === 0)
            && basename($parsed['path']) === 'index.php';

        if ($isSameHost) {
            parse_str($parsed['query'] ?? '', $query);
            $query = array_merge($query, $params);

            $scheme = $parsed['scheme'] ?? ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http');
            $host   = $parsed['host'] ?? $currentHost;

            $fallback = (!empty($parsed['host']) ? $scheme . '://' . $host : '') . $parsed['path'] . '?' . http_build_query($query);
        }
    }

    header('Location: ' . $fallback);
    exit;
}

$action = $_POST['action'] ?? '';

switch ($action) {

    case 'save_form':
        $schema = json_decode((string)($_POST['schema'] ?? ''), true);
        $fields = fb_fields_from_schema($schema);

        $currentId = trim($_POST['id'] ?? '');
        $wantedId  = fb_sanitize_form_id((string)($_POST['shortcode_id'] ?? ''));
        if ($currentId !== '' && fb_load_form($currentId) !== null) {
            if ($wantedId !== '' && $wantedId !== $currentId) {
                if (!fb_rename_form($currentId, $wantedId)) {
                    fb_safe_redirect('forms', ['msg' => 'id_taken']);
                }
                $currentId = $wantedId;
            }
        } elseif ($wantedId !== '') {
            if (fb_load_form($wantedId) !== null) {
                fb_safe_redirect('forms', ['msg' => 'id_taken']);
            }
            $currentId = $wantedId;
        }

        $savedId = fb_save_form([
            'id'              => $currentId,
            'name'            => $_POST['name'] ?? '',
            'recipient_email' => $_POST['recipient_email'] ?? '',
            'success_message' => $_POST['success_message'] ?? '',
            'notify_by_email' => ($_POST['notify_by_email'] ?? '1') === '1',
            'fields'          => $fields,
        ]);

        if ($savedId === null) {
            fb_safe_redirect('forms', ['msg' => 'error']);
        }
        fb_safe_redirect('forms', ['msg' => 'saved']);

    case 'delete_form':
        $id = trim($_POST['id'] ?? '');
        fb_delete_form($id);
        fb_safe_redirect('forms', ['msg' => 'deleted']);

    case 'delete_submission':
        $formId = trim($_POST['form_id'] ?? '');
        $file   = trim($_POST['file'] ?? '');
        fb_delete_submission($formId, $file);
        fb_safe_redirect('submissions', ['msg' => 'deleted']);

    case 'save_settings':
        $settings = fb_load_settings();

        $fromEmail = trim($_POST['from_email'] ?? '');
        $settings['from_email'] = ($fromEmail !== '' && filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) ? $fromEmail : '';
        $settings['from_name']  = trim(strip_tags($_POST['from_name'] ?? ''));

        $buttonColor = (string)($_POST['button_color'] ?? '');
        $settings['button_color'] = (empty($_POST['button_color_default']) && preg_match('/^#[0-9a-fA-F]{6}$/', $buttonColor)) ? strtolower($buttonColor) : '';

        $highlightColor = (string)($_POST['highlight_color'] ?? '');
        $settings['highlight_color'] = (empty($_POST['highlight_color_default']) && preg_match('/^#[0-9a-fA-F]{6}$/', $highlightColor)) ? strtolower($highlightColor) : '';

        fb_save_settings($settings);
        fb_safe_redirect('settings', ['msg' => 'saved']);

    case 'save_smtp_settings':
        $settings   = fb_load_settings();
        $smtp       = $settings['smtp'];
        $encryption = (string)($_POST['smtp_encryption'] ?? 'tls');

        $smtp['enabled']    = !empty($_POST['smtp_enabled']);
        $smtp['host']       = trim(strip_tags((string)($_POST['smtp_host'] ?? '')));
        $smtp['port']       = max(1, min(65535, (int)($_POST['smtp_port'] ?? 587)));
        $smtp['encryption'] = in_array($encryption, ['tls', 'ssl', 'none'], true) ? $encryption : 'tls';
        $smtp['auth']       = !empty($_POST['smtp_auth']);
        $smtp['username']   = trim(strip_tags((string)($_POST['smtp_username'] ?? '')));
        $settings['smtp']   = $smtp;

        $password = (string)($_POST['smtp_password'] ?? '');
        $ok = fb_save_settings($settings) && ($password === '' || fb_save_smtp_password($password));
        fb_safe_redirect('smtp', ['msg' => $ok ? 'saved' : 'error']);

    case 'smtp_preset_brevo':
        $settings = fb_load_settings();
        $settings['smtp'] = array_merge($settings['smtp'], [
            'enabled'    => true,
            'host'       => 'smtp-relay.brevo.com',
            'port'       => 587,
            'encryption' => 'tls',
            'auth'       => true,
        ]);
        fb_safe_redirect('smtp', ['msg' => fb_save_settings($settings) ? 'brevo_applied' : 'error']);

    case 'import_smtp':
        fb_safe_redirect('smtp', ['msg' => fb_smtp_import(trim((string)($_POST['source'] ?? ''))) ? 'imported' : 'import_failed']);

    case 'send_smtp_test':
        $testEmail = trim((string)($_POST['test_email'] ?? ''));
        if (!filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
            fb_safe_redirect('smtp', ['msg' => 'test_failed']);
        }
        $sent = fb_send_mail(
            $testEmail,
            $testEmail,
            fb_t('fb_smtp_test_subject', 'Synaptik CMS Form Builder — test email', 'admin'),
            fb_t('fb_smtp_test_body', 'This is a test email from the Form Builder plugin’s SMTP settings. If you received this, your configuration is working.', 'admin')
        );
        if (!$sent) {
            $_SESSION['fb_smtp_test_error'] = fb_mail_last_error();
        }
        fb_safe_redirect('smtp', ['msg' => $sent ? 'test_sent' : 'test_failed']);

    default:
        fb_safe_redirect('forms');
}
