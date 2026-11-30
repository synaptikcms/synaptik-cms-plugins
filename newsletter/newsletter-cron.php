<?php
require_once __DIR__ . '/newsletter-functions.php';
require_once __DIR__ . '/newsletter-i18n.php';
require_once __DIR__ . '/newsletter-security.php';
require_once __DIR__ . '/newsletter-mail.php';

$isCli = PHP_SAPI === 'cli';

if (!$isCli) {
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');

    if (!hash_equals(nl_cron_key(), (string)($_GET['key'] ?? ''))) {
        http_response_code(403);
        exit('Forbidden');
    }
}

if (nl_reminder_days() === 0) {
    exit("reminders disabled\n");
}

$lock = fopen(nl_private_dir() . '/cron.lock', 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit("already running\n");
}

$result = nl_run_reminders(20);

flock($lock, LOCK_UN);
fclose($lock);

echo 'sent=' . $result['sent'] . ' failed=' . $result['failed'] . ' remaining=' . $result['remaining'] . "\n";
