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
if (PHP_SAPI !== 'cli') session_start();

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
require __DIR__ . '/campaigns.php';
