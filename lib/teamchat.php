<?php
declare(strict_types=1);

// Team chat: one room for everyone on the team, plus one-to-one chats. Clients never see it.
const STICKERS = [
    'on-it' => 'On it!', 'done' => 'Done!', 'approved' => 'Approved', 'thanks' => 'Thank you', 'lol' => 'LOL', 'coffee' => 'Coffee?',
    'brb' => 'BRB', 'great' => 'Great work', 'deadline' => 'Deadline!', 'client-yes' => 'Client said yes', 'hmm' => 'Hmm…', 'yay' => 'Yay!',
    'sorry' => 'Sorry', 'lets-go' => "Let's go", 'lunch' => 'Lunch?', 'morning' => 'Good morning', 'revisions' => 'Revisions again?', 'ok' => 'OK',
];
const BIG_EMOJI = ['😂', '❤️', '👍', '🔥', '🙏', '🎉', '😅', '👀', '😍', '😭', '💯', '🤝', '✅', '😴', '🤯', '🥳'];

function team_member(?array $u): bool { return $u && in_array($u['role'], ['admin', 'manager', 'designer'], true); }
function dm_room(int $a, int $b): string { return 'dm:' . min($a, $b) . ':' . max($a, $b); }
// Can this person read and write in this room?
function team_room_ok(string $room, array $u): bool {
    if ($room === 'all') return true;
    if (!preg_match('/^dm:(\d+):(\d+)$/', $room, $m) || $m[1] === $m[2]) return false;
    if ((int)$m[1] !== (int)$u['id'] && (int)$m[2] !== (int)$u['id']) return false;
    $other = (int)$m[1] === (int)$u['id'] ? (int)$m[2] : (int)$m[1];
    return (bool)val("SELECT id FROM users WHERE id = ? AND role IN ('admin','manager','designer')", [$other]);
}
function sticker_url(string $slug): string {
    if (str_starts_with($slug, 'c:')) return rtrim((string)cfg('app_url'), '/') . '/sticker.php?id=' . (int)substr($slug, 2);
    return rtrim((string)cfg('app_url'), '/') . '/assets/stickers/' . rawurlencode($slug) . '.svg';
}
// Stickers the team added themselves (PNG, JPG, GIF or WebP, kept on the server so chat loads fast).
const STICKER_MAX_BYTES = 3 * 1048576;
function custom_stickers(): array { return rows('SELECT s.*, u.name added_name FROM team_stickers s LEFT JOIN users u ON u.id = s.added_by ORDER BY s.id DESC'); }
function sticker_label(string $slug): ?string {
    if (str_starts_with($slug, 'c:')) { $n = val('SELECT name FROM team_stickers WHERE id = ?', [(int)substr($slug, 2)]); return $n === null ? null : (string)$n; }
    return STICKERS[$slug] ?? null;
}
function sticker_dir(): string {
    $d = APP_ROOT . '/storage/stickers';
    if (!is_dir($d)) mkdir($d, 0775, true);
    return $d;
}
function add_sticker(array $u, array $file, string $name): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new RuntimeException('The file did not arrive (it may be too big for the server).');
    if ($file['size'] > STICKER_MAX_BYTES) throw new RuntimeException('Stickers can be up to 3 MB.');
    $info = @getimagesize($file['tmp_name']);
    $types = [IMAGETYPE_PNG => ['image/png', 'png'], IMAGETYPE_JPEG => ['image/jpeg', 'jpg'], IMAGETYPE_GIF => ['image/gif', 'gif'], IMAGETYPE_WEBP => ['image/webp', 'webp']];
    if (!$info || !isset($types[$info[2]])) throw new RuntimeException('Use a PNG, JPG, GIF or WebP image.');
    if ($info[0] < 32 || $info[1] < 32 || $info[0] > 2000 || $info[1] > 2000) throw new RuntimeException('The image should be between 32 and 2000 pixels wide and tall.');
    [$mime, $ext] = $types[$info[2]];
    $fn = bin2hex(random_bytes(10)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], sticker_dir() . '/' . $fn)) throw new RuntimeException('Could not save the sticker.');
    $name = mb_substr(trim($name) ?: trim(pathinfo((string)$file['name'], PATHINFO_FILENAME)) ?: 'Sticker', 0, 80);
    q('INSERT INTO team_stickers (name, file, mime, added_by) VALUES (?, ?, ?, ?)', [$name, $fn, $mime, $u['id']]);
    return ['id' => (int)db()->lastInsertId(), 'name' => $name];
}
// Photos and GIFs shared in team chat (kept on the server so they load quickly).
const CHAT_IMAGE_MAX_BYTES = 10 * 1048576;
function chat_image_dir(): string {
    $d = APP_ROOT . '/storage/teamchat';
    if (!is_dir($d)) mkdir($d, 0775, true);
    return $d;
}
function save_chat_image(array $file): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new RuntimeException('The image did not arrive (it may be too big for the server).');
    if ($file['size'] > CHAT_IMAGE_MAX_BYTES) throw new RuntimeException('Images and GIFs can be up to 10 MB.');
    $info = @getimagesize($file['tmp_name']);
    $types = [IMAGETYPE_PNG => ['image/png', 'png'], IMAGETYPE_JPEG => ['image/jpeg', 'jpg'], IMAGETYPE_GIF => ['image/gif', 'gif'], IMAGETYPE_WEBP => ['image/webp', 'webp']];
    if (!$info || !isset($types[$info[2]])) throw new RuntimeException('Share a PNG, JPG, GIF or WebP image.');
    [$mime, $ext] = $types[$info[2]];
    $fn = bin2hex(random_bytes(12)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], chat_image_dir() . '/' . $fn)) throw new RuntimeException('Could not save the image.');
    return ['file' => $fn, 'mime' => $mime, 'w' => (int)$info[0], 'h' => (int)$info[1]];
}

function delete_team_message(int $id, array $u): bool {
    $m = row('SELECT * FROM team_messages WHERE id = ?', [$id]);
    if (!$m || $m['deleted_at'] || !team_room_ok((string)$m['room'], $u)) return false;
    if ((int)$m['user_id'] !== (int)$u['id'] && $u['role'] !== 'admin') throw new RuntimeException('You can only delete your own messages.');
    if ($m['image']) @unlink(chat_image_dir() . '/' . basename($m['image']));
    q('UPDATE team_messages SET deleted_at = NOW(), body = NULL, sticker = NULL, image = NULL, image_mime = NULL WHERE id = ?', [$id]);
    return true;
}

function sticker_json(array $s, array $u): array {
    return ['slug' => 'c:' . $s['id'], 'url' => sticker_url('c:' . $s['id']), 'name' => $s['name'], 'by' => $s['added_name'] ?? '', 'canDelete' => $u['role'] === 'admin' || (int)$s['added_by'] === (int)$u['id']];
}

// Rooms with unread counts and the latest message, for the left-hand list.
function team_rooms(array $u): array {
    $me = (int)$u['id'];
    $last = array_column(rows('SELECT room, last_id FROM team_reads WHERE user_id = ?', [$me]), 'last_id', 'room');
    $unread = function (string $room) use ($last, $me): int {
        return (int)val('SELECT COUNT(*) FROM team_messages WHERE room = ? AND id > ? AND user_id <> ? AND deleted_at IS NULL', [$room, (int)($last[$room] ?? 0), $me]);
    };
    $latest = fn(string $room) => row('SELECT m.body, m.sticker, m.image, m.image_mime, m.created_at, u.name FROM team_messages m JOIN users u ON u.id = m.user_id WHERE m.room = ? AND m.deleted_at IS NULL ORDER BY m.id DESC LIMIT 1', [$room]);
    $rooms = [['room' => 'all', 'name' => 'Everyone', 'sub' => 'The whole team', 'unread' => $unread('all'), 'last' => $latest('all'), 'user' => null]];
    foreach (rows("SELECT id, name, role FROM users WHERE active = 1 AND role IN ('admin','manager','designer') AND id <> ? ORDER BY name", [$me]) as $p) {
        $r = dm_room($me, (int)$p['id']);
        $rooms[] = ['room' => $r, 'name' => $p['name'], 'sub' => ROLES[$p['role']] ?? $p['role'], 'unread' => $unread($r), 'last' => $latest($r), 'user' => $p];
    }
    // People you've talked to most recently first (after Everyone)
    $head = array_shift($rooms);
    usort($rooms, fn($a, $b) => strcmp((string)($b['last']['created_at'] ?? ''), (string)($a['last']['created_at'] ?? '')) ?: strcmp($a['name'], $b['name']));
    array_unshift($rooms, $head);
    return $rooms;
}
function team_unread_total(array $u): int {
    $me = (int)$u['id'];
    return (int)val("SELECT COUNT(*) FROM team_messages m LEFT JOIN team_reads r ON r.user_id = ? AND r.room = m.room
        WHERE m.user_id <> ? AND m.deleted_at IS NULL AND m.id > COALESCE(r.last_id, 0) AND (m.room = 'all' OR m.room LIKE ? OR m.room LIKE ?)", [$me, $me, "dm:$me:%", "dm:%:$me"]);
}
// Unread one-to-one messages, for the pop-up on other pages.
function team_unread_dms(array $u): array {
    $me = (int)$u['id'];
    return rows("SELECT m.id, m.room, m.body, m.sticker, m.image, m.image_mime, u.name FROM team_messages m JOIN users u ON u.id = m.user_id LEFT JOIN team_reads r ON r.user_id = ? AND r.room = m.room
        WHERE m.user_id <> ? AND m.deleted_at IS NULL AND m.id > COALESCE(r.last_id, 0) AND (m.room LIKE ? OR m.room LIKE ?) AND m.created_at > NOW() - INTERVAL 1 DAY ORDER BY m.id DESC LIMIT 5", [$me, $me, "dm:$me:%", "dm:%:$me"]);
}
// A short line describing a message, for replies and previews.
function team_msg_preview(array $m): string {
    if (!empty($m['deleted_at'])) return 'Message deleted';
    if (!empty($m['sticker'])) return 'Sticker: ' . (sticker_label($m['sticker']) ?? 'removed');
    if (!empty($m['image'])) return ($m['image_mime'] === 'image/gif' ? 'GIF' : 'Photo') . (!empty($m['body']) ? ': ' . mb_strimwidth((string)$m['body'], 0, 80, '…') : '');
    return mb_strimwidth((string)$m['body'], 0, 120, '…');
}
function team_msg_out(array $m, array $u): array {
    $rep = null;
    if (!empty($m['reply_to'])) {
        $o = row('SELECT m.*, u.name FROM team_messages m JOIN users u ON u.id = m.user_id WHERE m.id = ? AND m.room = ?', [$m['reply_to'], $m['room']]);
        $rep = $o ? ['id' => (int)$o['id'], 'who' => (int)$o['user_id'] === (int)$u['id'] ? 'You' : $o['name'], 'text' => team_msg_preview($o)] : ['id' => 0, 'who' => '', 'text' => 'Message no longer available'];
    }
    if (!empty($m['deleted_at'])) return ['id' => (int)$m['id'], 'deleted' => true, 'who' => $m['name'], 'mine' => (int)$m['user_id'] === (int)$u['id'], 'body' => '', 'sticker' => null, 'image' => null, 'reply' => null,
        'time' => date('g:i a', strtotime($m['created_at'])), 'day' => date('Y-m-d', strtotime($m['created_at'])),
        'dayLabel' => date('Y-m-d', strtotime($m['created_at'])) === date('Y-m-d') ? 'Today' : (date('Y-m-d', strtotime($m['created_at'])) === date('Y-m-d', strtotime('-1 day')) ? 'Yesterday' : date('l j F', strtotime($m['created_at']))),
        'initials' => initials($m['name']), 'color' => avatar_color($m['name']), 'canDelete' => false];
    return [
        'canDelete' => (int)$m['user_id'] === (int)$u['id'] || $u['role'] === 'admin',
        'reply' => $rep,
        'id' => (int)$m['id'], 'who' => $m['name'], 'mine' => (int)$m['user_id'] === (int)$u['id'], 'body' => (string)$m['body'],
        'sticker' => $m['sticker'] ? (($lab = sticker_label($m['sticker'])) === null ? ['gone' => true, 'label' => 'Sticker removed'] : ['url' => sticker_url($m['sticker']), 'label' => $lab]) : null,
        'image' => !empty($m['image']) ? ['url' => rtrim((string)cfg('app_url'), '/') . '/chatimg.php?id=' . (int)$m['id'], 'w' => (int)$m['image_w'], 'h' => (int)$m['image_h'], 'gif' => $m['image_mime'] === 'image/gif'] : null,
        'time' => date('g:i a', strtotime($m['created_at'])), 'day' => date('Y-m-d', strtotime($m['created_at'])),
        'dayLabel' => date('Y-m-d', strtotime($m['created_at'])) === date('Y-m-d') ? 'Today' : (date('Y-m-d', strtotime($m['created_at'])) === date('Y-m-d', strtotime('-1 day')) ? 'Yesterday' : date('l j F', strtotime($m['created_at']))),
        'initials' => initials($m['name']), 'color' => avatar_color($m['name']),
    ];
}
