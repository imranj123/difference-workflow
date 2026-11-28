<?php
declare(strict_types=1);
// Connect a TikTok account (TikTok's own login), one account at a time.
require __DIR__ . '/lib/bootstrap.php';
$u = require_role('admin');
$back = url('settings', ['tab' => 'integrations']) . '#tiktok';
if (isset($_GET['start'])) {
    if (!tt_configured()) { flash('Add the TikTok client key and secret to config.php first.', 'err'); redirect($back); }
    redirect(tt_auth_url());
}
if (isset($_GET['error'])) { flash('TikTok was not connected: ' . (string)($_GET['error_description'] ?? $_GET['error']), 'err'); redirect($back); }
$state = (string)($_GET['state'] ?? '');
if ($state === '' || !hash_equals((string)($_SESSION['tt_state'] ?? ''), $state)) { flash('That TikTok sign-in expired. Try connecting again.', 'err'); redirect($back); }
unset($_SESSION['tt_state']);
try {
    $a = tt_connect((string)($_GET['code'] ?? ''), $u);
    flash('TikTok ' . $a['name'] . ' connected. Link it to its brand in Brands and approvers.');
} catch (Throwable $e) { flash($e->getMessage(), 'err'); }
redirect($back);
