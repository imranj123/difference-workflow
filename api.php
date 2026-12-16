<?php
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';
header('Content-Type: application/json');

function out(array $d, int $code = 200): never { http_response_code($code); echo json_encode($d); exit; }

$u = me();
if (!$u) out(['error' => 'Please sign in again.'], 401);
if (!is_post()) out(['error' => 'Bad request'], 405);
check_csrf();
after_response(function () { try { auto_submits(); } catch (Throwable $e) { error_log('[auto submit] ' . $e->getMessage()); } });
session_write_close(); // API calls only read the session: don't make the person's page loads wait behind polls
$a = (string)($_GET['a'] ?? '');

try {
    switch ($a) {
        case 'upload_start':
        case 'upload_done':
        case 'upload_server': {
            $kind = in_array($_POST['kind'] ?? '', ['ref', 'print'], true) ? (string)$_POST['kind'] : 'art';
            $extra = ($_POST['kind'] ?? '') === 'extra';
            $t = task_get((int)($_POST['task_id'] ?? 0));
            if (!$t) out(['error' => 'Post not found.'], 404);
            if ($extra) {
                // More artwork for a version that's already with the client or approved
                if (!in_array($u['role'], ['admin', 'manager'], true) && !does_the_work($t, $u)) out(['error' => 'Only the team on this job can add files.'], 403);
                if (!in_array($t['stage'], ['client', 'ready', 'posted'], true)) out(['error' => 'This job has moved on. Refresh the page.'], 409);
            } elseif ($kind === 'art') {
                if (!does_the_work($t, $u)) out(['error' => 'Only the person doing this job or the account lead can upload artwork.'], 403);
                if ($t['stage'] !== 'design') out(['error' => 'This post is not in design any more. Refresh the page.'], 409);
            } elseif ($kind === 'print') {
                if (!does_the_work($t, $u)) out(['error' => 'Only the person doing this job or the account lead can upload print files.'], 403);
                if ($t['stage'] !== 'printfile') out(['error' => 'This post is not waiting for a print file. Refresh the page.'], 409);
            } elseif (!in_array($u['role'], ['admin', 'manager', 'designer'], true)) {
                out(['error' => 'Only the team can add reference files.'], 403);
            }
            if ($a === 'upload_start') {
                $name = mb_substr((string)($_POST['name'] ?? 'file'), 0, 200);
                $mime = preg_match('#^[\w.+-]+/[\w.+-]+$#', (string)($_POST['mime'] ?? '')) ? (string)$_POST['mime'] : 'application/octet-stream';
                $size = max(0, (int)($_POST['size'] ?? 0));
                out(['session' => drive_start_upload($t, $name, $mime, $size, $kind)]);
            }
            if ($a === 'upload_server') {
                $file = $_FILES['file'] ?? null;
                if (!$file || $file['error'] !== UPLOAD_ERR_OK) out(['error' => 'The file did not reach the server (it may be over your hosting\'s upload limit).'], 400);
                $mime = mime_content_type($file['tmp_name']) ?: 'application/octet-stream';
                $meta = drive_upload_via_server($t, $file['tmp_name'], $file['name'], $mime, $kind);
            } else {
                $meta = drive_file_meta((string)($_POST['file_id'] ?? ''));
                if (!$meta) out(['error' => 'Drive could not find the uploaded file.'], 400);
                if (!in_array(drive_folder_for($t, $kind), $meta['parents'] ?? [], true)) out(['error' => 'That file is not in this post\'s folder.'], 400);
            }
            save_file_record($t, $u, $meta, $kind);
            if ($kind === 'art' && !$extra) auto_submit_arm($t, $u);
            out(['ok' => true]);
        }

        // ---- Files to send (Files page): straight to Drive, or through this server
        case 'share_upload_start':
        case 'share_upload_done':
        case 'share_upload_server': {
            if (!in_array($u['role'], ['admin', 'manager', 'designer'], true)) out(['error' => 'Not allowed.'], 403);
            $sh = share_get((int)($_POST['share_id'] ?? 0));
            if (!$sh || $sh['kind'] !== 'send') out(['error' => 'That share is no longer there.'], 404);
            if ($a === 'share_upload_start') {
                $mime = preg_match('#^[\w.+-]+/[\w.+-]+$#', (string)($_POST['mime'] ?? '')) ? (string)$_POST['mime'] : 'application/octet-stream';
                out(['session' => drive_start_upload_to(share_folder($sh), mb_substr((string)($_POST['name'] ?? 'file'), 0, 200), $mime, max(0, (int)($_POST['size'] ?? 0)))]);
            }
            if ($a === 'share_upload_server') {
                $file = $_FILES['file'] ?? null;
                if (!$file || $file['error'] !== UPLOAD_ERR_OK) out(['error' => 'The file did not reach the server (it may be over your hosting\'s upload limit).'], 400);
                $meta = drive_upload_to(share_folder($sh), $file['tmp_name'], mb_substr((string)$file['name'], 0, 200), mime_content_type($file['tmp_name']) ?: 'application/octet-stream');
            } else {
                $meta = drive_file_meta((string)($_POST['file_id'] ?? ''));
                if (!$meta || !in_array(share_folder($sh), $meta['parents'] ?? [], true)) out(['error' => 'Drive could not find the uploaded file.'], 400);
            }
            share_add_file($sh, $meta, 'out', $u['name']);
            out(['ok' => true]);
        }

        case 'extra_done': {
            $t = task_get((int)($_POST['task_id'] ?? 0));
            if (!$t) out(['error' => 'Post not found.'], 404);
            if (!in_array($u['role'], ['admin', 'manager'], true) && !does_the_work($t, $u)) out(['error' => 'Not allowed.'], 403);
            out(['ok' => true, 'message' => extra_files_added($t, $u, max(1, (int)($_POST['count'] ?? 1)), (string)($_POST['mode'] ?? 'approval'))]);
        }

        case 'link_sent': {
            if (!in_array($u['role'], ['admin', 'manager'], true)) out(['error' => 'Not allowed.'], 403);
            $via = in_array($_POST['via'] ?? '', ['copy', 'whatsapp'], true) ? (string)$_POST['via'] : 'manual';
            if (($_POST['approval_id'] ?? '') === 'group') {
                $gt = task_get((int)($_POST['task_id'] ?? 0));
                if (!$gt) out(['error' => 'Post not found.'], 404);
                out(['ok' => true, 'new' => mark_group_sent($gt, $u, $via)]);
            }
            $ap = row('SELECT * FROM approvals WHERE id = ?', [(int)($_POST['approval_id'] ?? 0)]);
            if (!$ap) out(['error' => 'Link not found.'], 404);
            $new = mark_link_sent((int)$ap['id'], $u, $via);
            out(['ok' => true, 'new' => $new]);
        }
        // ---- Content calendars
        case 'cal_upload_start':
        case 'cal_upload_done':
        case 'cal_upload_server': {
            if (!in_array($u['role'], ['admin', 'manager'], true)) out(['error' => 'Only managers and the account lead can add calendar images.'], 403);
            $it = cal_item((int)($_POST['item_id'] ?? 0));
            if (!$it) out(['error' => 'Calendar item not found.'], 404);
            $c = cal_get((int)$it['calendar_id']);
            if (!drive_connected()) {
                if ($a !== 'cal_upload_server') out(['error' => 'server-only'], 409);
                $file = $_FILES['file'] ?? null;
                if (!$file || $file['error'] !== UPLOAD_ERR_OK) out(['error' => 'The file did not reach the server (it may be over your hosting\'s upload limit).'], 400);
                cal_save_local($it, $u, $file['tmp_name'], $file['name'], mime_content_type($file['tmp_name']) ?: 'application/octet-stream');
                out(['ok' => true]);
            }
            $folder = cal_drive_folder($c);
            $fname = clean_name($it['label'] . ' - ' . mb_substr((string)($_POST['name'] ?? ($_FILES['file']['name'] ?? 'image')), 0, 180));
            if ($a === 'cal_upload_start') {
                $mime = preg_match('#^[\w.+-]+/[\w.+-]+$#', (string)($_POST['mime'] ?? '')) ? (string)$_POST['mime'] : 'application/octet-stream';
                out(['session' => drive_start_upload_to($folder, $fname, $mime, max(0, (int)($_POST['size'] ?? 0)))]);
            }
            if ($a === 'cal_upload_server') {
                $file = $_FILES['file'] ?? null;
                if (!$file || $file['error'] !== UPLOAD_ERR_OK) out(['error' => 'The file did not reach the server (it may be over your hosting\'s upload limit).'], 400);
                $meta = drive_upload_to($folder, $file['tmp_name'], clean_name($it['label'] . ' - ' . $file['name']), mime_content_type($file['tmp_name']) ?: 'application/octet-stream');
            } else {
                $meta = drive_file_meta((string)($_POST['file_id'] ?? ''));
                if (!$meta || !in_array($folder, $meta['parents'] ?? [], true)) out(['error' => 'That file is not in this calendar\'s folder.'], 400);
            }
            cal_save_file($it, $u, $meta);
            out(['ok' => true]);
        }
        case 'cal_move': {
            if (!in_array($u['role'], ['admin', 'manager'], true)) out(['error' => 'Not allowed.'], 403);
            $it = row('SELECT * FROM calendar_items WHERE id = ?', [(int)($_POST['item_id'] ?? 0)]);
            if (!$it) out(['error' => 'Item not found.'], 404);
            $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['date'] ?? '')) ? (string)$_POST['date'] : null;
            q('UPDATE calendar_items SET item_date = ?, updated_at = NOW() WHERE id = ?', [$date, $it['id']]);
            if ($it['task_id'] && $date) q("UPDATE tasks SET due_date = ? WHERE id = ? AND stage <> 'posted'", [max(date('Y-m-d'), date('Y-m-d', strtotime($date . ' -' . CAL_LEAD_DAYS . ' days'))), $it['task_id']]);
            out(['ok' => true]);
        }
        case 'cal_sent': {
            if (!in_array($u['role'], ['admin', 'manager'], true)) out(['error' => 'Not allowed.'], 403);
            $via = in_array($_POST['via'] ?? '', ['copy', 'whatsapp'], true) ? (string)$_POST['via'] : 'manual';
            $n = q('UPDATE calendars SET sent_at = NOW(), sent_by = ?, sent_via = ? WHERE id = ? AND sent_at IS NULL', [$u['id'], $via, (int)($_POST['cal_id'] ?? 0)])->rowCount();
            out(['ok' => true, 'new' => $n > 0]);
        }
        // ---- Team chat
        case 'team_poll':
        case 'team_delete':
        case 'team_send': {
            if (!team_member($u)) out(['error' => 'Team chat is for the team only.'], 403);
            $room = (string)($_POST['room'] ?? 'all');
            if (!team_room_ok($room, $u)) out(['error' => 'No access to that chat.'], 403);
            if ($a === 'team_send') {
                $sticker = (string)($_POST['sticker'] ?? '');
                $body = mb_substr(trim((string)($_POST['body'] ?? '')), 0, 4000);
                if ($sticker !== '' && sticker_label($sticker) === null) out(['error' => 'That sticker was removed.'], 400);
                $img = null;
                if (isset($_FILES['image'])) { try { $img = save_chat_image($_FILES['image']); } catch (RuntimeException $e) { out(['error' => $e->getMessage()], 400); } }
                if ($sticker === '' && $body === '' && !$img) out(['error' => 'Empty message'], 400);
                $replyTo = (int)($_POST['reply_to'] ?? 0);
                if ($replyTo && !val('SELECT id FROM team_messages WHERE id = ? AND room = ?', [$replyTo, $room])) $replyTo = 0;
                q('INSERT INTO team_messages (room, user_id, body, sticker, image, image_mime, image_w, image_h, reply_to) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [$room, $u['id'], $sticker !== '' ? null : ($body !== '' ? $body : null), $sticker ?: null, $img['file'] ?? null, $img['mime'] ?? null, $img['w'] ?? null, $img['h'] ?? null, $replyTo ?: null]);
                // One-to-one: a phone notification for the other person (if they turned them on)
                if (str_starts_with($room, 'dm:')) {
                    [, $x, $y] = explode(':', $room);
                    $to = (int)$x === (int)$u['id'] ? (int)$y : (int)$x;
                    try { push_user($to, $u['name'], $sticker !== '' ? 'Sent a sticker: ' . sticker_label($sticker) : ($img ? ($img['mime'] === 'image/gif' ? 'Sent a GIF' : 'Sent a photo') . ($body !== '' ? ': ' . mb_strimwidth($body, 0, 100, '…') : '') : mb_strimwidth($body, 0, 120, '…')), url('team', ['room' => dm_room((int)$u['id'], $to)])); } catch (Throwable $e) { /* push is optional */ }
                }
            }
            if ($a === 'team_delete') {
                try { delete_team_message((int)($_POST['id'] ?? 0), $u); } catch (RuntimeException $e) { out(['error' => $e->getMessage()], 403); }
            }
            $after = (int)($_POST['after'] ?? 0);
            $msgs = rows('SELECT m.*, u.name FROM team_messages m JOIN users u ON u.id = m.user_id WHERE m.room = ? AND m.id > ? ORDER BY m.id DESC LIMIT 150', [$room, $after]);
            // Messages deleted recently, so open chats can update
            $deleted = array_map('intval', array_column(rows('SELECT id FROM team_messages WHERE room = ? AND deleted_at > NOW() - INTERVAL 2 DAY', [$room]), 'id'));
            $msgs = array_reverse($msgs);
            if ($msgs) q('INSERT INTO team_reads (user_id, room, last_id) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE last_id = GREATEST(last_id, VALUES(last_id))', [$u['id'], $room, (int)end($msgs)['id']]);
            $unread = [];
            foreach (team_rooms($u) as $r) if ($r['unread'] && $r['room'] !== $room) $unread[$r['room']] = $r['unread'];
            out(['messages' => array_map(fn($m) => team_msg_out($m, $u), $msgs), 'unread' => $unread, 'deleted' => $deleted]);
        }
        case 'sticker_add': {
            if (!team_member($u)) out(['error' => 'Team only.'], 403);
            $added = [];
            $f = $_FILES['file'] ?? null;
            if (!$f) out(['error' => 'Choose an image.'], 400);
            try { add_sticker($u, $f, (string)($_POST['name'] ?? '')); } catch (RuntimeException $e) { out(['error' => $e->getMessage()], 400); }
            out(['ok' => true, 'stickers' => array_map(fn($s) => sticker_json($s, $u), custom_stickers())]);
        }
        case 'sticker_delete': {
            if (!team_member($u)) out(['error' => 'Team only.'], 403);
            $s = row('SELECT * FROM team_stickers WHERE id = ?', [(int)($_POST['id'] ?? 0)]);
            if ($s) {
                if ($u['role'] !== 'admin' && (int)$s['added_by'] !== (int)$u['id']) out(['error' => 'Only the person who added it (or the account lead) can remove it.'], 403);
                @unlink(sticker_dir() . '/' . basename($s['file']));
                q('DELETE FROM team_stickers WHERE id = ?', [$s['id']]);
            }
            out(['ok' => true, 'stickers' => array_map(fn($s) => sticker_json($s, $u), custom_stickers())]);
        }
        case 'ai_request': {
            if (!in_array($u['role'], ['admin', 'manager'], true)) out(['error' => 'Only the account lead and managers can create jobs.'], 403);
            @set_time_limit(180);
            $imgs = [];
            foreach ((array)($_FILES['images']['tmp_name'] ?? []) as $i => $tmp) {
                if (($_FILES['images']['error'][$i] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) continue;
                $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
                if (!in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) continue;
                if (filesize($tmp) > 4.5 * 1048576) out(['error' => 'A screenshot is too big (over 4.5 MB). Crop it or take a smaller one.'], 400);
                $imgs[] = ['mime' => $mime, 'data' => (string)file_get_contents($tmp)];
            }
            $text = mb_substr(trim((string)($_POST['text'] ?? '')), 0, 12000);
            $res = ai_read_request($text, $imgs, (int)($_POST['brand_id'] ?? 0));
            if (!$res['jobs']) out(['question' => $res['question'] ?: 'I couldn\'t find any work to create in that message. Add a bit more detail and try again.', 'jobs' => []]);
            $made = ai_make_jobs($u, $res['jobs'], $text);
            if (!$made) out(['question' => 'I couldn\'t match that to an active brand. Pick the brand and try again.', 'jobs' => []]);
            out(['jobs' => $made]);
        }
        case 'notice_seen': {
            q('UPDATE notices SET seen_at = NOW() WHERE user_id = ? AND seen_at IS NULL' . (($_POST['id'] ?? '') === 'all' ? '' : ' AND id = ' . (int)($_POST['id'] ?? 0)), [$u['id']]);
            out(['ok' => true]);
        }
        case 'idea_list':
        case 'idea_add':
        case 'idea_move':
        case 'idea_like':
        case 'idea_short':
        case 'idea_edit':
        case 'idea_delete': {
            $b = idea_board((int)($_POST['board_id'] ?? 0));
            if (!$b || !idea_can_see($b, $u)) out(['error' => 'Board not found.'], 404);
            $lead = idea_lead($b, $u);
            $i = isset($_POST['id']) ? row('SELECT * FROM ideas WHERE id = ? AND board_id = ?', [(int)$_POST['id'], $b['id']]) : null;
            if ($a !== 'idea_list' && $a !== 'idea_add' && !$i) out(['error' => 'That idea was removed.'], 404);
            $closed = $b['status'] === 'closed';
            if ($a === 'idea_add') {
                if ($closed) out(['error' => 'This board is closed.'], 409);
                $kind = in_array($_POST['kind'] ?? '', ['note', 'link', 'image'], true) ? (string)$_POST['kind'] : 'note';
                $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 200);
                $body = mb_substr(trim((string)($_POST['body'] ?? '')), 0, 4000);
                $url = trim((string)($_POST['url'] ?? ''));
                if ($url !== '' && !preg_match('#^https?://#i', $url)) $url = 'https://' . $url;
                if ($url !== '' && !filter_var($url, FILTER_VALIDATE_URL)) out(['error' => 'That link doesn\'t look right.'], 422);
                $file = null;
                if ($kind === 'image') {
                    $f = $_FILES['file'] ?? null;
                    if (!$f || $f['error'] !== UPLOAD_ERR_OK) out(['error' => 'The picture did not upload. Try a smaller one.'], 422);
                    $info = @getimagesize($f['tmp_name']);
                    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) out(['error' => 'Use a JPG, PNG, WEBP or GIF picture.'], 422);
                    $file = bin2hex(random_bytes(10)) . image_type_to_extension($info[2]);
                    if (!move_uploaded_file($f['tmp_name'], idea_dir((int)$b['id']) . '/' . $file)) out(['error' => 'Could not save the picture.'], 500);
                } elseif ($kind === 'link' && $url === '') out(['error' => 'Paste a link.'], 422);
                elseif ($kind === 'note' && $title === '' && $body === '') out(['error' => 'Write your idea first.'], 422);
                $x = max(0, min(3600, (int)($_POST['x'] ?? 40))); $y = max(0, min(3000, (int)($_POST['y'] ?? 40)));
                $color = array_key_exists((string)($_POST['color'] ?? ''), IDEA_COLORS) ? (string)$_POST['color'] : ($kind === 'note' ? 'yellow' : 'white');
                q('INSERT INTO ideas (board_id, user_id, kind, title, body, url, file, color, x, y) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$b['id'], $u['id'], $kind, $title ?: null, $body ?: null, $url ?: null, $file, $color, $x, $y]);
                if ((int)$b['created_by'] !== (int)$u['id'] && !val('SELECT 1 FROM ideas WHERE board_id = ? AND user_id = ? AND id < ?', [$b['id'], $u['id'], (int)db()->lastInsertId()]))
                    alert_user(user_get((int)$b['created_by']), $u['name'] . ' added ideas to "' . short($b['title']) . '". ' . url('ideas', ['id' => $b['id']]));
            } elseif ($a === 'idea_move') {
                if ($i['user_id'] != $u['id'] && !$lead && $closed) out(['error' => 'This board is closed.'], 409);
                q('UPDATE ideas SET x = ?, y = ? WHERE id = ?', [max(0, min(3600, (int)$_POST['x'])), max(0, min(3000, (int)$_POST['y'])), $i['id']]);
            } elseif ($a === 'idea_like') {
                if (val('SELECT 1 FROM idea_likes WHERE idea_id = ? AND user_id = ?', [$i['id'], $u['id']])) q('DELETE FROM idea_likes WHERE idea_id = ? AND user_id = ?', [$i['id'], $u['id']]);
                else q('INSERT INTO idea_likes (idea_id, user_id) VALUES (?, ?)', [$i['id'], $u['id']]);
            } elseif ($a === 'idea_short') {
                if (!$lead) out(['error' => 'Only the person running this board can shortlist.'], 403);
                q('UPDATE ideas SET shortlisted = 1 - shortlisted, sort = ? WHERE id = ?', [(int)val('SELECT COALESCE(MAX(sort), 0) + 1 FROM ideas WHERE board_id = ?', [$b['id']]), $i['id']]);
            } elseif ($a === 'idea_edit') {
                if ((int)$i['user_id'] !== (int)$u['id'] && !$lead) out(['error' => 'You can only change your own ideas.'], 403);
                $color = array_key_exists((string)($_POST['color'] ?? ''), IDEA_COLORS) ? (string)$_POST['color'] : $i['color'];
                q('UPDATE ideas SET title = ?, body = ?, color = ? WHERE id = ?', [mb_substr(trim((string)($_POST['title'] ?? $i['title'])), 0, 200) ?: null, mb_substr(trim((string)($_POST['body'] ?? $i['body'])), 0, 4000) ?: null, $color, $i['id']]);
            } elseif ($a === 'idea_delete') {
                if ((int)$i['user_id'] !== (int)$u['id'] && !$lead) out(['error' => 'You can only remove your own ideas.'], 403);
                q('DELETE FROM idea_likes WHERE idea_id = ?', [$i['id']]); q('DELETE FROM ideas WHERE id = ?', [$i['id']]);
                if ($i['file']) @unlink(idea_dir((int)$b['id']) . '/' . basename((string)$i['file']));
            }
            out(['ok' => true, 'items' => array_map(fn($x) => idea_json($x, $u, $b), idea_items($b, $u)), 'lead' => $lead, 'closed' => $closed]);
        }

        case 'ping': {
            // Sent every 30 s while the tab is visible and the person has used it in the last 5 minutes.
            if (($_POST['active'] ?? '') === '1') touch_presence($u);
            out(['ok' => true, 'team' => $u['role'] === 'admin' ? team_presence() : null]);
        }
        case 'urgent': {
            // Background work runs after this reply is sent, so the poll stays quick.
            after_response(function () { try { pz_sync(); } catch (Throwable $e) { error_log('[postzen sync] ' . $e->getMessage()); } });
            // Backup for the cron job: publish due posts while someone has the app open
            if ((int)setting('cron_seen_at', '0') < time() - 600) after_response(function () { try { social_run(); } catch (Throwable $e) { error_log('[social] ' . $e->getMessage()); } });
            out([
                'dms' => team_member($u) ? array_map(fn($m) => ['key' => 'dm' . $m['id'], 'who' => $m['name'], 'text' => $m['sticker'] ? 'Sent a sticker: ' . (sticker_label($m['sticker']) ?? '') : ($m['image'] ? 'Sent ' . ($m['image_mime'] === 'image/gif' ? 'a GIF' : 'a photo') : mb_strimwidth((string)$m['body'], 0, 140, '…')), 'url' => url('team', ['room' => $m['room']])], team_unread_dms($u)) : [],
                'notices' => array_map(fn($n) => ['id' => (int)$n['id'], 'key' => 'n' . $n['id'], 'title' => $n['title'], 'text' => $n['body'], 'label' => notice_label((string)$n['title'], (string)$n['body']), 'url' => $n['url'] ?: ($n['task_id'] ? url('task', ['id' => $n['task_id']]) : url('mine'))], my_notices($u)),
                'jobs' => array_map(fn($t) => ['id' => (int)$t['id'], 'title' => $t['title'], 'url' => url('task', ['id' => $t['id']])], my_urgent($u)),
                'questions' => array_map(fn($x) => ['key' => 'q' . $x['id'], 'who' => $x['asker'], 'title' => $x['title'], 'text' => mb_strimwidth($x['question'], 0, 200, '…'), 'url' => url('task', ['id' => $x['task_id']]) . '#questions'], my_questions($u)),
                'answers' => array_map(fn($x) => ['key' => 'a' . $x['id'], 'who' => $x['answerer'], 'title' => $x['title'], 'text' => mb_strimwidth((string)$x['answer'], 0, 200, '…'), 'url' => url('task', ['id' => $x['task_id']]) . '#questions'], my_answers($u)),
            ]);
        }

        case 'ann': {
            out(['items' => array_map(fn($a) => ['id' => (int)$a['id'], 'title' => $a['title'], 'body' => $a['body'], 'by' => $a['author'] ?? 'Admin', 'when' => nice_time($a['created_at'])], pending_announcements($u))]);
        }
        case 'ann_ack':
            $aid = (int)($_POST['id'] ?? 0);
            $ok = (bool)array_filter(pending_announcements($u), fn($a) => (int)$a['id'] === $aid);
            if ($ok) q('INSERT IGNORE INTO announcement_acks (announcement_id, user_id) VALUES (?, ?)', [$aid, $u['id']]);
            out(['ok' => true]);

        case 'push_key':
            out(['key' => push_supported() ? vapid_keys()[1] : null]);

        case 'push_sub': {
            $sub = json_decode((string)($_POST['sub'] ?? ''), true);
            $ep = (string)($sub['endpoint'] ?? '');
            if (!preg_match('#^https://#', $ep) || empty($sub['keys']['p256dh']) || empty($sub['keys']['auth'])) out(['error' => 'This browser sent an incomplete subscription.'], 400);
            q('INSERT INTO push_subs (user_id, endpoint, p256dh, auth, device) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), p256dh = VALUES(p256dh), auth = VALUES(auth), device = VALUES(device)',
                [$u['id'], mb_substr($ep, 0, 700), (string)$sub['keys']['p256dh'], (string)$sub['keys']['auth'], mb_substr((string)($_POST['device'] ?? ''), 0, 120)]);
            out(['ok' => true]);
        }

        case 'push_unsub':
            q('DELETE FROM push_subs WHERE user_id = ? AND endpoint = ?', [$u['id'], (string)($_POST['endpoint'] ?? '')]);
            out(['ok' => true]);

        case 'push_test':
            if (!push_supported()) out(['error' => 'The web hosting is missing an OpenSSL feature needed for notifications.']);
            $n = push_user((int)$u['id'], 'Notifications are on', 'This is how job alerts will appear on this device.', url('device'), false, $res);
            if (!$res) out(['error' => 'No devices are set up for you yet. Tap "Turn on notifications".']);
            $bad = array_filter($res, fn($x) => !$x['ok']);
            out(['ok' => true, 'sent' => $n, 'message' => 'Sent to ' . $n . ' of ' . count($res) . ' device' . (count($res) === 1 ? '' : 's') . '.' . ($bad ? ' Failed: ' . implode('; ', array_map(fn($x) => $x['device'] . ' (' . ($x['code'] ?: 'no connection') . ($x['error'] ? ': ' . mb_strimwidth($x['error'], 0, 90, '…') : '') . ')', $bad)) : '')]);

        case 'chat_poll':
        case 'chat_send': {
            $brand = (int)($_POST['brand'] ?? 0);
            $ch = ($_POST['ch'] ?? '') === 'internal' ? 'internal' : 'client';
            if ($u['role'] === 'client' && ($ch !== 'client' || $brand !== (int)$u['brand_id'])) out(['error' => 'No access'], 403);
            if (!brand_get($brand)) out(['error' => 'No such brand'], 404);
            if ($a === 'chat_send') {
                $body = trim((string)($_POST['body'] ?? ''));
                if ($body === '') out(['error' => 'Empty message'], 400);
                q('INSERT INTO messages (brand_id, channel, user_id, author, body) VALUES (?, ?, ?, ?, ?)', [$brand, $ch, $u['id'], $u['name'], mb_substr($body, 0, 4000)]);
            }
            $after = (int)($_POST['after'] ?? 0);
            $msgs = rows('SELECT m.id, m.author, m.body, m.user_id, m.task_id, m.created_at, u.role FROM messages m LEFT JOIN users u ON u.id = m.user_id
                WHERE m.brand_id = ? AND m.channel = ? AND m.id > ? ORDER BY m.id LIMIT 200', [$brand, $ch, $after]);
            if ($msgs) {
                $last = (int)end($msgs)['id'];
                q('INSERT INTO chat_reads (user_id, brand_id, channel, last_id) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE last_id = GREATEST(last_id, VALUES(last_id))', [$u['id'], $brand, $ch, $last]);
            }
            out(['messages' => array_map(fn($m) => [
                'id' => (int)$m['id'], 'author' => $m['author'], 'body' => $m['body'], 'mine' => (int)$m['user_id'] === (int)$u['id'],
                'client' => $m['role'] === 'client', 'time' => nice_time($m['created_at']), 'task' => $m['task_id'] ? url('task', ['id' => $m['task_id']]) : null,
                'make' => ($u['role'] === 'admin' || $u['role'] === 'manager') && !$m['task_id'] ? url('new', ['msg' => $m['id']]) : null,
                'initials' => initials($m['author']), 'color' => avatar_color($m['author']),
            ], $msgs)]);
        }
    }
    out(['error' => 'Unknown action'], 404);
} catch (Throwable $e) {
    error_log('[workflow api] ' . $e->getMessage());
    out(['error' => $e instanceof RuntimeException ? $e->getMessage() : 'Something went wrong on the server.'], 500);
}
