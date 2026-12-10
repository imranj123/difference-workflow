<?php
declare(strict_types=1);
// Shows an artwork file from Google Drive to a signed-in team member, or to a client holding a valid approval link.
require __DIR__ . '/lib/bootstrap.php';

$f = row('SELECT * FROM task_files WHERE id = ?', [(int)($_GET['id'] ?? 0)]);
if (!$f) { http_response_code(404); exit('Not found'); }
$t = task_get((int)$f['task_id']);
$ok = false;
$u = me();
session_write_close(); // don't block the user's other pages while a file streams
if ($u && $t && can_see_task($u, $t)) {
    // Clients only see versions that were sent to them for approval.
    $ok = $u['role'] !== 'client' || ($f['kind'] === 'art' && (bool)val('SELECT id FROM approvals WHERE task_id = ? AND version = ?', [$t['id'], $f['version']]));
}
$tok = (string)($_GET['t'] ?? '');
if (!$ok && $tok !== '') {
    $a = row('SELECT * FROM approvals WHERE token = ?', [$tok]);
    $ok = $a && $f['kind'] === 'art' && (int)$a['task_id'] === (int)$f['task_id'] && (int)$a['version'] === (int)$f['version'];
}
$dtok = preg_replace('/[^a-z0-9]/', '', (string)($_GET['d'] ?? ''));
if (!$ok && $dtok !== '' && in_array($f['kind'], ['print', 'art'], true)) {
    $dt = row('SELECT version FROM tasks WHERE id = ? AND delivery_token = ?', [$f['task_id'], $dtok]);
    $ok = $dt && ($f['kind'] === 'print' || (int)$f['version'] === (int)$dt['version']);
}
$vtok = preg_replace('/[^a-f0-9]/', '', (string)($_GET['v'] ?? ''));
if (!$ok && $vtok !== '' && $f['kind'] === 'art') {
    $ok = (bool)val('SELECT id FROM tasks WHERE id = ? AND view_token = ? AND version = ?', [$f['task_id'], $vtok, $f['version']]);
}
if (!$ok) { http_response_code(403); exit('No access'); }
try {
    if (str_starts_with($f['drive_file_id'], 'local:')) {
        local_stream(APP_ROOT . '/storage/voice/' . basename(substr($f['drive_file_id'], 6)), (string)$f['mime'], $f['name']);
        exit;
    }
    drive_stream($f['drive_file_id'], (string)$f['mime'], $f['name']);
} catch (Throwable $e) {
    http_response_code(502);
    echo 'Could not load the file from Google Drive.';
}
