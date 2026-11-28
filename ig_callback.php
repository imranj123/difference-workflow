<?php
declare(strict_types=1);
// Connect an Instagram professional account that has no Facebook Page (Instagram's own login).
require __DIR__ . '/lib/bootstrap.php';
$u = require_role('admin');
$back = url('settings', ['tab' => 'integrations']) . '#meta';
if (isset($_GET['start'])) {
    if (!ig_configured()) { flash('Add the Instagram app ID and secret to config.php first.', 'err'); redirect($back); }
    redirect(ig_auth_url());
}
if (isset($_GET['error'])) { flash('Instagram was not connected: ' . (string)($_GET['error_description'] ?? $_GET['error']), 'err'); redirect($back); }
$state = (string)($_GET['state'] ?? '');
if ($state === '' || !hash_equals((string)($_SESSION['ig_state'] ?? ''), $state)) { flash('That Instagram sign-in expired. Try connecting again.', 'err'); redirect($back); }
unset($_SESSION['ig_state']);
try {
    $a = ig_connect((string)($_GET['code'] ?? ''), $u);
    flash('Instagram @' . $a['username'] . ' connected. Link it to its brand in Brands and approvers.');
} catch (Throwable $e) { flash($e->getMessage(), 'err'); }
redirect($back);
