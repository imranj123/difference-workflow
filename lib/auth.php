<?php
declare(strict_types=1);

function me(): ?array {
    static $u = false;
    if ($u !== false) return $u;
    $id = $_SESSION['uid'] ?? null;
    $u = $id ? row('SELECT * FROM users WHERE id = ? AND active = 1', [$id]) : null;
    return $u;
}
function require_login(): array {
    $u = me();
    if (!$u) redirect(url('login', ['next' => $_SERVER['REQUEST_URI'] ?? '']));
    return $u;
}
function is_role(string ...$roles): bool { $u = me(); return $u && in_array($u['role'], $roles, true); }
function require_role(string ...$roles): array {
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) { http_response_code(403); exit('You don\'t have access to this page.'); }
    return $u;
}
function is_staff(): bool { return is_role('admin', 'manager', 'designer'); }

function attempt_login(string $email, string $pass): bool {
    $_SESSION['tries'] = ($_SESSION['tries'] ?? 0);
    if ($_SESSION['tries'] >= 8 && time() - ($_SESSION['try_at'] ?? 0) < 600) return false;
    $u = row('SELECT * FROM users WHERE email = ? AND active = 1', [mb_strtolower($email)]);
    if ($u && $u['pass_hash'] && password_verify($pass, $u['pass_hash'])) {
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id'];
        $_SESSION['tries'] = 0;
        q('UPDATE users SET last_login = NOW() WHERE id = ?', [$u['id']]);
        return true;
    }
    $_SESSION['tries']++;
    $_SESSION['try_at'] = time();
    usleep(400000);
    return false;
}
function logout(): void {
    $_SESSION = [];
    session_destroy();
}

// Which brands can this user see?
function visible_brand_ids(array $u): ?array {
    if ($u['role'] === 'client') return $u['brand_id'] ? [(int)$u['brand_id']] : [];
    return null; // staff see all
}
function can_see_task(array $u, array $t): bool {
    $ids = visible_brand_ids($u);
    return $ids === null || in_array((int)$t['brand_id'], $ids, true);
}
