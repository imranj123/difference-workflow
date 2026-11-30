<?php
declare(strict_types=1);
// Send files and ask for files. Each share has its own link; clients also need a 6-digit access code.
// Files live in Google Drive (folder "Shared files" › one folder per share) and are only shown through this app.

const SHARE_DAYS = [7 => '1 week', 30 => '1 month', 90 => '3 months', 365 => '1 year'];

function share_link(array $s): string {
    $base = rtrim((string)cfg('app_url'), '/');
    return "$base/share.php?t={$s['token']}"; // works on every host, no rewrite rule needed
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
    if ($s['task_id'] && $s['kind'] === 'request' && ($t = task_get((int)$s['task_id']))) { // a job's print file: straight into its Print folder
        $id = drive_folder_for($t, 'print'); q('UPDATE file_shares SET folder_id = ? WHERE id = ?', [$id, $s['id']]); return $id;
    }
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

// ---- Print jobs
// After the client approves a print job: an upload link for the designer (an internal "ask for files").
function print_upload_share(array $t): ?array {
    if (!(int)$t['designer_id']) return null;
    $old = (int)val("SELECT id FROM file_shares WHERE task_id = ? AND kind = 'request' AND status = 'open'", [$t['id']]);
    if ($old) return share_get($old);
    q("INSERT INTO file_shares (kind, brand_id, title, message, token, expires_at, internal_user_id, created_by, task_id) VALUES ('request', ?, ?, ?, ?, ?, ?, ?, ?)", [
        $t['brand_id'], mb_substr('Print-ready file: ' . $t['title'], 0, 200),
        'The client approved version ' . $t['version'] . '. Upload the print-ready PDF (CMYK, bleed, crop marks, fonts outlined, right size).' . ($t['print_specs'] ? "\nPrint specs: " . $t['print_specs'] : ''),
        token(16), date('Y-m-d 23:59:59', strtotime('+90 days')), (int)$t['designer_id'], (int)($t['created_by'] ?: $t['designer_id']), $t['id'],
    ]);
    return share_get((int)db()->lastInsertId());
}
// Files that arrive on a job's upload link become the job's print files.
function share_task_file(array $s, array $meta): void {
    if (!$s['task_id'] || $s['kind'] !== 'request') return;
    $t = task_get((int)$s['task_id']);
    if (!$t || val('SELECT id FROM task_files WHERE drive_file_id = ?', [$meta['id']])) return;
    q("INSERT INTO task_files (task_id, version, kind, drive_file_id, name, mime, size, uploaded_by) VALUES (?, ?, 'print', ?, ?, ?, ?, ?)",
        [$t['id'], $t['version'], $meta['id'], $meta['name'], $meta['mimeType'] ?? null, isset($meta['size']) ? (int)$meta['size'] : null, $s['internal_user_id'] ?: null]);
    log_event((int)$t['id'], null, 'uploaded print file ' . $meta['name'] . ' (upload link)', 'log', (string)($s['internal_name'] ?: 'Designer'));
}
// The designer finished uploading on the job's link: it's ready for the manager to send to the client.
function share_task_done(array $s): void {
    if (!$s['task_id'] || $s['kind'] !== 'request') return;
    $t = task_get((int)$s['task_id']);
    if (!$t || $t['stage'] !== 'printfile' || !rows("SELECT id FROM task_files WHERE task_id = ? AND kind = 'print'", [$t['id']])) return;
    set_stage((int)$t['id'], 'ready');
    q("UPDATE file_shares SET status = 'closed' WHERE id = ?", [$s['id']]);
    log_event((int)$t['id'], null, 'sent the print file using the upload link', 'log', (string)($s['internal_name'] ?: 'Designer'));
    alert_role('manager', 'Print file ready for "' . short((string)$t['title']) . '". Send it to the client. ' . url('task', ['id' => $t['id']]), (int)$t['id']);
    if (is_internal($t)) alert_role('admin', 'Print file ready for "' . short((string)$t['title']) . '". ' . url('task', ['id' => $t['id']]), (int)$t['id']);
}
// Sending the print files: a secure download link for the client, with a 6-digit code.
function print_client_share(array $t, array $u, array $files): array {
    $id = (int)val("SELECT id FROM file_shares WHERE task_id = ? AND kind = 'send'", [$t['id']]);
    if (!$id) {
        $ap = row("SELECT approver_name, approver_phone FROM approvals WHERE task_id = ? AND status = 'approved' AND role = 'approve' ORDER BY responded_at DESC LIMIT 1", [$t['id']]);
        q("INSERT INTO file_shares (kind, brand_id, title, message, token, code, expires_at, recipient_name, recipient_phone, created_by, task_id) VALUES ('send', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", [
            $t['brand_id'], mb_substr('Print-ready file: ' . $t['title'], 0, 200), $t['print_specs'] ? 'Print specs: ' . $t['print_specs'] : null, token(16),
            seal((string)random_int(100000, 999999)), date('Y-m-d 23:59:59', strtotime('+1 year')), $ap['approver_name'] ?? null, $ap['approver_phone'] ?? null, $u['id'], $t['id'],
        ]);
        $id = (int)db()->lastInsertId();
    } else q("UPDATE file_shares SET status = 'open', expires_at = GREATEST(expires_at, NOW() + INTERVAL 90 DAY) WHERE id = ?", [$id]);
    $s = share_get($id);
    foreach ($files as $f) if (!val('SELECT id FROM file_share_files WHERE share_id = ? AND drive_file_id = ?', [$id, $f['drive_file_id']]))
        share_add_file($s, ['id' => $f['drive_file_id'], 'name' => $f['name'], 'mimeType' => $f['mime'], 'size' => $f['size']], 'out', $u['name']);
    return $s;
}
