<?php
declare(strict_types=1);
// A picture pinned on an ideation board: only people on that board can see it.
require __DIR__ . '/lib/bootstrap.php';
$u = me();
session_write_close();
if (isset($_GET['b'])) {
    // A picture attached to the brief itself
    $b = idea_board((int)$_GET['b']);
    $f = (string)($_GET['f'] ?? '');
    if (!$u || !$b || !idea_can_see($b, $u) || !preg_match('/^brief_[a-f0-9]{12}\.(jpg|png|gif|webp)$/', $f) || !in_array($f, brief_refs($b)['pics'], true)) { http_response_code(404); exit; }
    $p = idea_dir((int)$b['id']) . '/' . $f;
} else {
    $i = row('SELECT * FROM ideas WHERE id = ?', [(int)($_GET['id'] ?? 0)]);
    $b = $i ? idea_board((int)$i['board_id']) : null;
    if (!$u || !$i || !$b || !$i['file'] || !idea_can_see($b, $u)) { http_response_code(404); exit; }
    $p = idea_dir((int)$b['id']) . '/' . basename((string)$i['file']);
}
if (!is_file($p)) { http_response_code(404); exit; }
$mime = (string)(@getimagesize($p)['mime'] ?? 'image/jpeg');
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($p));
header('Cache-Control: private, max-age=2592000');
header('X-Content-Type-Options: nosniff');
readfile($p);
