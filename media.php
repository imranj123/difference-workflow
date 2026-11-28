<?php
declare(strict_types=1);
// Approved post files for Facebook and Instagram to fetch at posting time. Only works with the post's random token,
// only while the post is scheduled or being posted (and for 2 days after, then the copies are deleted).
require __DIR__ . '/lib/bootstrap.php';
session_write_close();
$tok = preg_replace('/[^a-f0-9]/', '', (string)($_GET['t'] ?? ''));
$i = (int)($_GET['i'] ?? 0);
$p = strlen($tok) === 32 ? row('SELECT media FROM social_posts WHERE media_token = ? AND media IS NOT NULL ORDER BY id DESC LIMIT 1', [$tok]) : null;
$m = $p ? (json_decode((string)$p['media'], true)[$i] ?? null) : null;
if (!$m) { http_response_code(404); exit('Not found'); }
header('X-Robots-Tag: noindex');
local_stream(social_media_dir() . '/' . basename((string)$m['file']), (string)$m['mime'], basename((string)$m['file']));
