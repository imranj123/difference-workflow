<?php
declare(strict_types=1);
// Serves a sticker the team added. Team members only.
require __DIR__ . '/lib/bootstrap.php';
$u = me();
session_write_close();
if (!team_member($u)) { http_response_code(403); exit('No access'); }
$s = row('SELECT * FROM team_stickers WHERE id = ?', [(int)($_GET['id'] ?? 0)]);
$path = $s ? sticker_dir() . '/' . basename($s['file']) : '';
if (!$s || !is_file($path)) { http_response_code(404); exit('Not found'); }
header('Content-Type: ' . (in_array($s['mime'], ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true) ? $s['mime'] : 'application/octet-stream'));
header('X-Content-Type-Options: nosniff');
header('Content-Security-Policy: default-src \'none\'');
header('Cache-Control: private, max-age=604800');
header('Content-Length: ' . filesize($path));
readfile($path);
