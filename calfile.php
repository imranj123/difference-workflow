<?php
declare(strict_types=1);
// Shows a content-calendar image to the team, or to a client holding that calendar's link.
require __DIR__ . '/lib/bootstrap.php';

$f = row('SELECT f.*, i.calendar_id FROM calendar_files f JOIN calendar_items i ON i.id = f.item_id WHERE f.id = ?', [(int)($_GET['id'] ?? 0)]);
if (!$f) { http_response_code(404); exit('Not found'); }
$u = me();
session_write_close();
$ok = $u && in_array($u['role'], ['admin', 'manager', 'designer'], true);
$tok = preg_replace('/[^a-z0-9]/', '', (string)($_GET['t'] ?? ''));
if (!$ok && $tok !== '') $ok = (bool)val('SELECT id FROM calendars WHERE id = ? AND token = ?', [$f['calendar_id'], $tok]);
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
