<?php
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/layout.php';

if (!val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'users'")) redirect(rtrim((string)cfg('app_url'), '/') . '/install.php');

migrate();
after_response(function () { try { auto_submits(); } catch (Throwable $e) { error_log("[auto submit] " . $e->getMessage()); } });
after_response(function () { try { hold_reminders(); } catch (Throwable $e) { error_log("[hold remind] " . $e->getMessage()); } });
$page = preg_replace('/[^a-z_]/', '', get('p', ''));
$pages = ['login', 'logout', 'board', 'mine', 'task', 'new', 'chat', 'alerts', 'settings', 'approvals', 'archive', 'device', 'finals', 'announce', 'analytics', 'calendars', 'calendar', 'team', 'events', 'onboard', 'campaigns', 'campaign', 'files', 'ideas', 'reports'];
if ($page === '') {
    $u = me();
    $page = !$u ? 'login' : ($u['role'] === 'client' ? 'approvals' : ($u['role'] === 'designer' ? 'mine' : 'board'));
}
if (!in_array($page, $pages, true)) { http_response_code(404); $page = 'board'; }

try {
    require __DIR__ . '/pages/' . $page . '.php';
} catch (Throwable $e) {
    error_log('[workflow] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    echo '<!doctype html><meta name="viewport" content="width=device-width"><body style="font-family:sans-serif;padding:24px"><h1>Something went wrong</h1><p>' . h($e instanceof PDOException ? 'A database error happened. The details are in the server error log.' : $e->getMessage()) . '</p><p><a href="' . h(url('board')) . '">Back to the board</a></p>';
}
