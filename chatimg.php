<?php
declare(strict_types=1);
// Serves a photo or GIF shared in team chat, only to people in that chat.
require __DIR__ . '/lib/bootstrap.php';
$u = me();
session_write_close();
$m = row('SELECT * FROM team_messages WHERE id = ?', [(int)($_GET['id'] ?? 0)]);
if (!$m || !$m['image'] || !team_member($u) || !team_room_ok((string)$m['room'], $u)) { http_response_code(403); exit('No access'); }
$path = chat_image_dir() . '/' . basename($m['image']);
if (!is_file($path)) { http_response_code(404); exit('Not found'); }
header('Content-Type: ' . (in_array($m['image_mime'], ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true) ? $m['image_mime'] : 'application/octet-stream'));
header('X-Content-Type-Options: nosniff');
header('Content-Security-Policy: default-src \'none\'');
header('Cache-Control: private, max-age=604800');
header('Content-Length: ' . filesize($path));
if (isset($_GET['dl'])) header('Content-Disposition: attachment; filename="team-chat-' . (int)$m['id'] . '.' . pathinfo($path, PATHINFO_EXTENSION) . '"');
readfile($path);
