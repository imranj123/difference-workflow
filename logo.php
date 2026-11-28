<?php
declare(strict_types=1);
// A brand's logo (logos aren't secret: they show on client approval pages too).
require __DIR__ . '/lib/bootstrap.php';
session_write_close();
$f = val('SELECT logo FROM brands WHERE id = ?', [(int)($_GET['b'] ?? 0)]);
$path = $f ? logo_dir() . '/' . basename((string)$f) : '';
if (!$f || !is_file($path)) { http_response_code(404); exit; }
header('Content-Type: image/png');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=2592000');
header('Content-Length: ' . filesize($path));
readfile($path);
