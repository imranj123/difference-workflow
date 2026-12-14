<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

if (!is_file(APP_ROOT . '/config.php')) {
    http_response_code(500);
    exit('Setup needed: copy config.sample.php to config.php and fill it in, then open install.php.');
}
$CONFIG = require APP_ROOT . '/config.php';
date_default_timezone_set($CONFIG['timezone'] ?? 'Asia/Colombo');

function cfg(string $k, $default = null) {
    global $CONFIG;
    return $CONFIG[$k] ?? $default;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $dsn = 'mysql:host=' . cfg('db_host') . ';dbname=' . cfg('db_name') . ';charset=utf8mb4';
    $pdo = new PDO($dsn, cfg('db_user'), cfg('db_pass'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $off = (new DateTime())->format('P');
    $pdo->exec("SET time_zone = '$off'");
    return $pdo;
}

function q(string $sql, array $args = []): PDOStatement {
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st;
}
function row(string $sql, array $args = []): ?array {
    $r = q($sql, $args)->fetch();
    return $r ?: null;
}
function rows(string $sql, array $args = []): array {
    return q($sql, $args)->fetchAll();
}
function val(string $sql, array $args = []) {
    $v = q($sql, $args)->fetchColumn();
    return $v === false ? null : $v;
}

function setting(string $k, ?string $default = null): ?string {
    $v = val('SELECT v FROM settings WHERE k = ?', [$k]);
    return $v === null ? $default : (string)$v;
}
function set_setting(string $k, ?string $v): void {
    q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $v]);
}

$secure = (($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off') || str_starts_with((string)cfg('app_url'), 'https://');
session_name('dwsess');
session_set_cookie_params(['lifetime' => 60 * 60 * 24 * 30, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => $secure]);
// Slow-request log: if a page takes more than 6 seconds, note what it was waiting on (Settings › App connectors).
$GLOBALS['dw_t0'] = $_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true);
$GLOBALS['dw_http'] = [];
if (PHP_SAPI !== 'cli') {
    $sw = microtime(true); session_start(); $GLOBALS['dw_sess_wait'] = microtime(true) - $sw;
    register_shutdown_function(function () {
        $total = microtime(true) - $GLOBALS['dw_t0'];
        if ($total < 6 || in_array(basename((string)($_SERVER['SCRIPT_NAME'] ?? '')), ['file.php', 'media.php', 'chatimg.php', 'calfile.php', 'agfile.php', 'cron.php'], true)) return;
        $calls = $GLOBALS['dw_http'];
        usort($calls, fn($a, $b) => $b[1] <=> $a[1]);
        $line = json_encode(['at' => date('Y-m-d H:i:s'), 'secs' => round($total, 1), 'page' => mb_substr((string)($_SERVER['REQUEST_URI'] ?? ''), 0, 160),
            'do' => mb_substr((string)($_POST['do'] ?? $_POST['decision'] ?? ''), 0, 40), 'session_wait' => round((float)($GLOBALS['dw_sess_wait'] ?? 0), 1), 'early_finish' => function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'),
            'calls' => array_map(fn($c) => $c[0] . ' ' . round($c[1], 1) . 's' . ($c[2] ? ' (' . $c[2] . ')' : ''), array_slice($calls, 0, 6))], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $f = APP_ROOT . '/storage/slow.log';
        @file_put_contents($f, $line . "\n", FILE_APPEND | LOCK_EX);
        if (@filesize($f) > 200000) { $keep = array_slice(file($f) ?: [], -200); @file_put_contents($f, implode('', $keep)); }
    });
}

require __DIR__ . '/helpers.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/drive.php';
require __DIR__ . '/whatsapp.php';
require __DIR__ . '/push.php';
require __DIR__ . '/finals.php';
require __DIR__ . '/workflow.php';
require __DIR__ . '/analytics.php';
require __DIR__ . '/calendar.php';
require __DIR__ . '/teamchat.php';
require __DIR__ . '/brandlogo.php';
require __DIR__ . '/events.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/agreements.php';
require __DIR__ . '/postzen.php';
require __DIR__ . '/meta.php';
require __DIR__ . '/tiktok.php';
require __DIR__ . '/ai.php';
require_once __DIR__ . '/ai_plan.php';
require_once __DIR__ . '/ideas.php';
require_once __DIR__ . '/reports.php';
require __DIR__ . '/shares.php';
require __DIR__ . '/campaigns.php';
