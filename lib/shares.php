<?php
declare(strict_types=1);
// Send files and ask for files. Each share has its own link; clients also need a 6-digit access code.
// Files live in Google Drive (folder "Shared files" › one folder per share) and are only shown through this app.

const SHARE_DAYS = [7 => '1 week', 30 => '1 month', 90 => '3 months', 365 => '1 year'];

function share_link(array $s): string {
    $base = rtrim((string)cfg('app_url'), '/');
    return cfg('pretty_links', true) ? "$base/f/{$s['token']}" : "$base/share.php?t={$s['token']}";
}
function share_get(int $id): ?array {
    return row('SELECT s.*, b.name brand_name, b.color brand_color, u.name creator, r.name internal_name FROM file_shares s LEFT JOIN brands b ON b.id = s.brand_id
        LEFT JOIN users u ON u.id = s.created_by LEFT JOIN users r ON r.id = s.internal_user_id WHERE s.id = ?', [$id]);
}
function share_by_token(string $tok): ?array {
    $id = (int)val('SELECT id FROM file_shares WHERE token = ?', [$tok]);
    return $id ? share_get($id) : null;
}
function share_code(array $s): string { try { return $s['code'] ? unseal((string)$s['code']) : ''; } catch (Throwable $e) { return ''; } }
function share_files(int $shareId, ?string $dir = null): array {
    return rows('SELECT * FROM file_share_files WHERE share_id = ?' . ($dir ? ' AND direction = ?' : '') . ' ORDER BY id', $dir ? [$shareId, $dir] : [$shareId]);
}
function share_links(array $s): array { $l = json_decode((string)$s['links'], true); return is_array($l) ? $l : []; }
function share_open(array $s): bool { return $s['status'] === 'open' && (!$s['expires_at'] || strtotime((string)$s['expires_at']) > time()); }
function share_who(array $s): string { return $s['internal_user_id'] ? (string)$s['internal_name'] : ((string)$s['recipient_name'] ?: 'the client'); }

// Drive folder for a share (created the first time a file goes in)
function share_folder(array $s): string {
    if ($s['folder_id']) return (string)$s['folder_id'];
    $root = setting('drive_shares_folder');
    if (!$root) { $root = drive_create_folder('Shared files', drive_root_folder()); set_setting('drive_shares_folder', $root); }
    $id = drive_create_folder(clean_name(date('Y-m-d') . ' - ' . ($s['kind'] === 'request' ? 'Received - ' : 'Sent - ') . $s['title'] . ($s['brand_name'] ? ' (' . $s['brand_name'] . ')' : '')), $root);
    q('UPDATE file_shares SET folder_id = ? WHERE id = ?', [$id, $s['id']]);
    return $id;
}

function share_create(array $u, array $in): int {
    $kind = ($in['kind'] ?? '') === 'request' ? 'request' : 'send';
    $title = mb_substr(trim((string)($in['title'] ?? '')), 0, 200);
    if ($title === '') throw new RuntimeException($kind === 'request' ? 'Say what files you need, e.g. "Logo files and product photos".' : 'Give it a name, e.g. "Final logo files".');
    $internal = ($in['who'] ?? '') === 'team';
    $uid = $internal ? (int)($in['user_id'] ?? 0) : 0;
    if ($internal && !row("SELECT id FROM users WHERE id = ? AND active = 1 AND role <> 'client'", [$uid])) throw new RuntimeException('Pick the team member.');
    $brandId = (int)($in['brand_id'] ?? 0) ?: null;
    $days = array_key_exists((int)($in['days'] ?? 0), SHARE_DAYS) ? (int)$in['days'] : 30;
    $useCode = !$internal && !empty($in['use_code']);
    $links = [];
    foreach ((array)($in['link_url'] ?? []) as $i => $url) {
        $url = trim((string)$url); if ($url === '') continue;
        if (!preg_match('#^https?://#i', $url)) $url = 'https://' . $url;
        if (!filter_var($url, FILTER_VALIDATE_URL)) throw new RuntimeException('This doesn\'t look like a web link: ' . $url);
        $links[] = ['url' => mb_substr($url, 0, 1000), 'label' => mb_substr(trim((string)(($in['link_label'] ?? [])[$i] ?? '')), 0, 120)];
    }
    q('INSERT INTO file_shares (kind, brand_id, title, message, token, code, expires_at, recipient_name, recipient_phone, internal_user_id, links, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
        $kind, $brandId, $title, mb_substr(trim((string)($in['message'] ?? '')), 0, 2000) ?: null, token(16),
        $useCode ? seal((string)random_int(100000, 999999)) : null, date('Y-m-d 23:59:59', strtotime("+$days days")),
        $internal ? null : (mb_substr(trim((string)($in['recipient_name'] ?? '')), 0, 120) ?: null), $internal ? null : (mb_substr(trim((string)($in['recipient_phone'] ?? '')), 0, 40) ?: null),
        $uid ?: null, $links ? json_encode($links, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null, $u['id'],
    ]);
    $id = (int)db()->lastInsertId();
    if ($internal) {
        $s = share_get($id);
        alert_user(user_get($uid), ($kind === 'request' ? $u['name'] . ' is asking you for files: "' . $title . '". Upload them here: ' : $u['name'] . ' sent you files: "' . $title . '". ') . share_link($s));
    }
    return $id;
}

// Record a file that is now in the share's Drive folder.
function share_add_file(array $s, array $meta, string $dir, string $by): void {
    q('INSERT INTO file_share_files (share_id, direction, drive_file_id, name, mime, size, added_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$s['id'], $dir, $meta['id'], mb_substr((string)$meta['name'], 0, 255), (string)($meta['mimeType'] ?? ''), (int)($meta['size'] ?? 0), mb_substr($by, 0, 120)]);
}

// Someone sent files in answer to a request: tell whoever asked.
function share_received(array $s, string $who, int $n, int $nLinks, string $note): void {
    q('UPDATE file_shares SET received_at = NOW(), received_by = ? WHERE id = ?', [mb_substr($who, 0, 120), $s['id']]);
    $what = trim(($n ? $n . ' file' . ($n > 1 ? 's' : '') : '') . ($n && $nLinks ? ' and ' : '') . ($nLinks ? $nLinks . ' link' . ($nLinks > 1 ? 's' : '') : ''));
    $text = "$who sent $what for \"" . short((string)$s['title']) . '"' . ($note !== '' ? ': ' . mb_strimwidth($note, 0, 150, '…') : '') . '. ' . url('files', ['id' => $s['id']]);
    alert_user(user_get((int)$s['created_by']), $text);
}
