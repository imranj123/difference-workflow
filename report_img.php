<?php
declare(strict_types=1);
// A story screenshot in a posting report: admins and managers only.
require __DIR__ . '/lib/bootstrap.php';
$u = me();
session_write_close();
$r = report_get((int)($_GET['r'] ?? 0));
$f = (string)($_GET['f'] ?? '');
if (!$u || !in_array($u['role'], ['admin', 'manager'], true) || !$r || !preg_match('/^story_[a-f0-9]{12}\.(jpg|png|gif|webp)$/', $f)) { http_response_code(404); exit; }
$p = report_dir((int)$r['id']) . '/' . $f;
if (!is_file($p)) { http_response_code(404); exit; }
header('Content-Type: ' . (string)(@getimagesize($p)['mime'] ?? 'image/jpeg'));
header('Content-Length: ' . filesize($p));
header('Cache-Control: private, max-age=2592000');
header('X-Content-Type-Options: nosniff');
readfile($p);
