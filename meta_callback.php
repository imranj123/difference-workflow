<?php
declare(strict_types=1);
// Connect Facebook: sends you to Facebook's own login, then saves a posting key for each Page you manage.
require __DIR__ . '/lib/bootstrap.php';
$u = require_role('admin');
$back = url('settings', ['tab' => 'integrations']) . '#meta';
if (isset($_GET['start'])) {
    if (!meta_configured()) { flash('Add the Meta app ID and secret to config.php first.', 'err'); redirect($back); }
    redirect(meta_auth_url());
}
if (isset($_GET['error'])) { flash('Facebook was not connected: ' . (string)($_GET['error_description'] ?? $_GET['error']), 'err'); redirect($back); }
$state = (string)($_GET['state'] ?? '');
if ($state === '' || !hash_equals((string)($_SESSION['meta_state'] ?? ''), $state)) { flash('That Facebook sign-in expired. Try connecting again.', 'err'); redirect($back); }
unset($_SESSION['meta_state']);
try {
    $n = meta_connect((string)($_GET['code'] ?? ''), $u);
    flash($n ? "Facebook connected: $n Page" . ($n === 1 ? '' : 's') . ' found. Now link each brand to its Page in Brands and approvers.' : 'Facebook connected, but no Pages were shared. Connect again and tick the Pages (and Instagram accounts) for your brands.', $n ? 'ok' : 'err');
} catch (Throwable $e) { flash($e->getMessage(), 'err'); }
redirect($back);
