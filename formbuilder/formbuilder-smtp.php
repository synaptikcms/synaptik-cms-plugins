<?php
if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) { http_response_code(403); exit; }

if (defined('FB_SMTP_LOADED')) return;
define('FB_SMTP_LOADED', true);

require_once __DIR__ . '/formbuilder-functions.php';
require_once __DIR__ . '/formbuilder-data-layer.php';
require_once __DIR__ . '/formbuilder-security.php';

function fb_smtp_sources(): array
{
    $sources = [
        'newsletter' => ['label' => 'Newsletter', 'file' => 'newsletter-functions.php', 'security' => 'newsletter-security.php', 'settings' => 'nl_load_settings', 'password' => 'nl_load_smtp_password', 'from' => 'nl_from_address'],
        'booking'    => ['label' => 'Booking', 'file' => 'booking-functions.php', 'security' => 'booking-security.php', 'settings' => 'bk_load_settings', 'password' => 'bk_load_smtp_password', 'from' => 'bk_from_address'],
        'booking-vp' => ['label' => 'Booking (Vitapraxis)', 'file' => 'booking-functions.php', 'security' => 'booking-security.php', 'settings' => 'bkp_load_settings', 'password' => 'bkp_load_smtp_password', 'from' => 'bkp_from_address'],
        'purchase'   => ['label' => 'Purchase', 'file' => 'purchase-functions.php', 'security' => 'purchase-security.php', 'settings' => 'pur_settings', 'password' => 'pur_smtp_password_load', 'from' => null],
    ];
    foreach ($sources as $key => $source) {
        if (!is_file(dirname(__DIR__) . '/' . $key . '/' . $source['file'])) unset($sources[$key]);
    }
    return $sources;
}

function fb_smtp_source_data(string $key): ?array
{
    $sources = fb_smtp_sources();
    if (!isset($sources[$key])) return null;
    $source = $sources[$key];

    $dir = dirname(__DIR__) . '/' . $key . '/';
    require_once $dir . $source['file'];
    if (is_file($dir . $source['security'])) require_once $dir . $source['security'];
    foreach (['settings', 'password', 'from'] as $fn) {
        if ($source[$fn] !== null && !function_exists($source[$fn])) return null;
    }

    $other = $source['settings']()['smtp'] ?? [];
    if (!is_array($other) || trim((string)($other['host'] ?? '')) === '') return null;

    $from = $source['from'] !== null
        ? (array)$source['from']()
        : ['email' => $other['from_email'] ?? '', 'name' => $other['from_name'] ?? ''];

    $encryption = (string)($other['encryption'] ?? 'tls');

    return [
        'smtp' => [
            'enabled'    => true,
            'host'       => trim((string)$other['host']),
            'port'       => max(1, min(65535, (int)($other['port'] ?? 587))),
            'encryption' => in_array($encryption, ['tls', 'ssl', 'none'], true) ? $encryption : 'tls',
            'auth'       => !empty($other['auth']),
            'username'   => trim((string)($other['username'] ?? '')),
        ],
        'password'   => (string)$source['password'](),
        'from_email' => filter_var($from['email'] ?? '', FILTER_VALIDATE_EMAIL) ? (string)$from['email'] : '',
        'from_name'  => trim(fb_sanitize_header(strip_tags((string)($from['name'] ?? '')))),
    ];
}

function fb_smtp_import(string $key): bool
{
    $data = fb_smtp_source_data($key);
    if ($data === null) return false;

    if (!fb_save_smtp_password($data['password'])) return false;

    $settings = fb_load_settings();
    $settings['smtp'] = $data['smtp'];
    if ($data['from_email'] !== '') $settings['from_email'] = $data['from_email'];
    if ($data['from_name'] !== '') $settings['from_name'] = $data['from_name'];

    return fb_save_settings($settings);
}
