<?php
declare(strict_types=1);
// The signed agreement PDF: for the team (?id=) or for the client holding their signing link (?t=).
require __DIR__ . '/lib/bootstrap.php';
$u = me();
session_write_close();
$a = null;
if (isset($_GET['id']) && $u && in_array($u['role'], ['admin', 'manager'], true)) $a = agreement_get((int)$_GET['id']);
$tok = preg_replace('/[^a-z0-9]/', '', (string)($_GET['t'] ?? ''));
if (!$a && $tok !== '') $a = row("SELECT * FROM agreements WHERE token = ? AND status = 'signed'", [$tok]);
if (!$a || !$a['pdf_file'] || !is_file($p = agreement_dir() . '/' . basename($a['pdf_file']))) { http_response_code(404); exit('Not found'); }
header('Content-Type: application/pdf');
header('Content-Length: ' . filesize($p));
header('Content-Disposition: ' . (isset($_GET['dl']) ? 'attachment' : 'inline') . '; filename="' . str_replace('"', '', agreement_pdf_name($a)) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex');
readfile($p);
