<?php
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';
require_role('admin');

if (isset($_GET['start'])) {
    if (!drive_configured()) { flash('Add the Google client ID and secret to config.php first.', 'err'); redirect(url('settings', ['tab' => 'integrations'])); }
    redirect(drive_auth_url());
}
if (isset($_GET['error'])) { flash('Google Drive was not connected: ' . (string)$_GET['error'], 'err'); redirect(url('settings', ['tab' => 'integrations'])); }
$state = (string)($_GET['state'] ?? '');
if ($state === '' || !hash_equals((string)($_SESSION['g_state'] ?? ''), $state)) { flash('That sign-in link expired. Try connecting again.', 'err'); redirect(url('settings', ['tab' => 'integrations'])); }
unset($_SESSION['g_state']);
try {
    drive_exchange_code((string)($_GET['code'] ?? ''));
    drive_root_folder();
    flash('Google Drive connected. A "' . cfg('app_name') . '" folder was created for the artwork.');
} catch (Throwable $e) {
    flash($e->getMessage(), 'err');
}
redirect(url('settings', ['tab' => 'integrations']));
