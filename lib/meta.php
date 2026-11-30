<?php
declare(strict_types=1);
// Our own Facebook + Instagram posting (no third-party service).
// You connect once with Facebook; the app keeps a posting key for each Page you manage (encrypted).
// Each brand is linked to its Facebook Page and Instagram account. Approved posts are scheduled here,
// and the cron job (cron.php) publishes them at the chosen time.

function meta_configured(): bool { return (string)cfg('meta_app_id', '') !== '' && (string)cfg('meta_app_secret', '') !== ''; }
function meta_ver(): string { return (string)cfg('meta_graph_version', 'v23.0'); }
function meta_graph(): string { return rtrim((string)cfg('meta_graph_base', 'https://graph.facebook.com'), '/') . '/' . meta_ver(); }
function meta_graph_video(): string { return rtrim((string)cfg('meta_graph_video_base', 'https://graph-video.facebook.com'), '/') . '/' . meta_ver(); }
function meta_redirect_uri(): string { return rtrim((string)cfg('app_url'), '/') . '/meta_callback.php'; }
const META_SCOPES = 'pages_show_list,pages_read_engagement,pages_manage_posts,instagram_basic,instagram_content_publish,business_management';

// ---- Encryption for the stored Page keys. The key lives in config.php ('app_key') or in storage/keys (never in the database).
function app_secret_key(): string {
    $k = (string)cfg('app_key', '');
    if ($k !== '') return hash('sha256', $k, true);
    $dir = APP_ROOT . '/storage/keys'; $f = $dir . '/app.key';
    if (!is_file($f)) {
        if (!is_dir($dir)) mkdir($dir, 0700, true);
        file_put_contents($f, bin2hex(random_bytes(32))); @chmod($f, 0600);
    }
    return hash('sha256', trim((string)file_get_contents($f)), true);
}
function seal(string $plain): string {
    $iv = random_bytes(12);
    $c = openssl_encrypt($plain, 'aes-256-gcm', app_secret_key(), OPENSSL_RAW_DATA, $iv, $tag);
    return 'v1:' . base64_encode($iv . $tag . $c);
}
function unseal(string $sealed): string {
    if (!str_starts_with($sealed, 'v1:')) throw new RuntimeException('Stored key is in an unknown format.');
    $b = base64_decode(substr($sealed, 3), true);
    $p = $b === false ? false : openssl_decrypt(substr($b, 28), 'aes-256-gcm', app_secret_key(), OPENSSL_RAW_DATA, substr($b, 0, 12), substr($b, 12, 16));
    if ($p === false) throw new RuntimeException('The saved Facebook connection can\'t be read (the app key changed). Connect Facebook again in Settings.');
    return $p;
}

// ---- Graph API
function meta_call(string $method, string $url, array $params = [], int $timeout = 60): array {
    if ($method === 'GET') { $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($params); $body = null; }
    else $body = http_build_query($params);
    $r = http_call($method, $url, $method === 'GET' ? [] : ['Content-Type: application/x-www-form-urlencoded'], $body, false, $timeout);
    $j = $r['json'] ?? null;
    if ($r['code'] >= 200 && $r['code'] < 300 && is_array($j) && !isset($j['error'])) return $j;
    $e = $j['error'] ?? [];
    $msg = (string)($e['error_user_msg'] ?? $e['message'] ?? ($r['error'] ?: 'HTTP ' . $r['code']));
    $code = (int)($e['code'] ?? 0);
    if (in_array($code, [190, 102], true)) $msg = 'The Facebook connection expired or was removed. Connect Facebook again in Settings. (' . $msg . ')';
    elseif (in_array($code, [10, 200], true) || ($code >= 200 && $code < 300)) $msg = 'Facebook didn\'t allow this (permission): ' . $msg;
    throw new RuntimeException($msg);
}
function meta_auth_url(): string {
    session_resume();
    $_SESSION['meta_state'] = bin2hex(random_bytes(12));
    // Business apps use a "Facebook Login for Business" configuration (meta_config_id); otherwise ask for the permissions directly.
    $cid = (string)cfg('meta_config_id', '');
    return 'https://www.facebook.com/' . meta_ver() . '/dialog/oauth?' . http_build_query([
        'client_id' => cfg('meta_app_id'), 'redirect_uri' => meta_redirect_uri(), 'state' => $_SESSION['meta_state'], 'response_type' => 'code',
    ] + ($cid !== '' ? ['config_id' => $cid] : ['scope' => META_SCOPES]));
}
// After Facebook sends you back: swap the code for a long-lived key, then save each Page's own key.
function meta_connect(string $code, array $u): int {
    $short = meta_call('GET', meta_graph() . '/oauth/access_token', ['client_id' => cfg('meta_app_id'), 'client_secret' => cfg('meta_app_secret'), 'redirect_uri' => meta_redirect_uri(), 'code' => $code]);
    $long = meta_call('GET', meta_graph() . '/oauth/access_token', ['grant_type' => 'fb_exchange_token', 'client_id' => cfg('meta_app_id'), 'client_secret' => cfg('meta_app_secret'), 'fb_exchange_token' => $short['access_token'] ?? '']);
    $tok = (string)($long['access_token'] ?? '');
    if ($tok === '') throw new RuntimeException('Facebook did not return a key.');
    $me = meta_call('GET', meta_graph() . '/me', ['fields' => 'id,name', 'access_token' => $tok]);
    $pages = []; $url = meta_graph() . '/me/accounts'; $params = ['fields' => 'id,name,access_token,instagram_business_account{id,username}', 'limit' => 100, 'access_token' => $tok];
    for ($i = 0; $i < 20 && $url; $i++) {
        $r = meta_call('GET', $url, $params);
        foreach ($r['data'] ?? [] as $p) if (!empty($p['access_token'])) $pages[] = $p;
        $url = $r['paging']['next'] ?? null; $params = [];
    }
    $seen = [];
    foreach ($pages as $p) {
        $ig = $p['instagram_business_account'] ?? null;
        q('INSERT INTO meta_pages (page_id, name, token, ig_id, ig_username, connected_by, fb_user, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
           ON DUPLICATE KEY UPDATE name = VALUES(name), token = VALUES(token), ig_id = VALUES(ig_id), ig_username = VALUES(ig_username), connected_by = VALUES(connected_by), fb_user = VALUES(fb_user), updated_at = NOW(), active = 1',
            [(string)$p['id'], mb_substr((string)$p['name'], 0, 200), seal((string)$p['access_token']), $ig['id'] ?? null, $ig['username'] ?? null, $u['id'], mb_substr((string)($me['name'] ?? ''), 0, 120)]);
        $seen[] = (string)$p['id'];
    }
    set_setting('meta_connected_as', (string)($me['name'] ?? ''));
    return count($seen);
}
function meta_pages(): array { return rows('SELECT * FROM meta_pages WHERE active = 1 ORDER BY name'); }
function meta_page(string $id): ?array { return row('SELECT * FROM meta_pages WHERE page_id = ? AND active = 1', [$id]); }
function meta_brand_page(int $brandId): ?array {
    $pid = (string)val('SELECT meta_page_id FROM brands WHERE id = ?', [$brandId]);
    return $pid !== '' ? meta_page($pid) : null;
}

// ---- Scheduling
function social_media_dir(): string { $d = APP_ROOT . '/storage/social'; if (!is_dir($d)) mkdir($d, 0750, true); return $d; }
function social_media_url(string $token, int $i): string { return rtrim((string)cfg('app_url'), '/') . '/media.php?t=' . $token . '&i=' . $i; }

// Copy the approved files onto the server now, so posting at the chosen time is quick and doesn't depend on Drive.
// Instagram only takes JPEG photos, so other image types are converted.
function social_prepare_files(array $t, array $files): array {
    $out = [];
    foreach ($files as $n => $f) {
        $mime = (string)$f['mime'];
        $isVid = str_starts_with($mime, 'video/');
        if (!$isVid && !str_starts_with($mime, 'image/')) throw new RuntimeException($f['name'] . ' is not an image or video.');
        $tmp = tempnam(sys_get_temp_dir(), 'sm');
        $id = (string)$f['drive_file_id'];
        if (str_starts_with($id, 'local:')) { if (!copy(APP_ROOT . '/storage/voice/' . basename(substr($id, 6)), $tmp)) throw new RuntimeException('Could not read ' . $f['name'] . '.'); }
        else drive_download_to($id, $tmp);
        if ($isVid) { $ext = 'mp4'; $final = $tmp; $mimeOut = 'video/mp4'; }
        else {
            $info = @getimagesize($tmp); $load = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp', IMAGETYPE_GIF => 'imagecreatefromgif'];
            if (!$info || !isset($load[$info[2]])) { @unlink($tmp); throw new RuntimeException($f['name'] . ' could not be read as an image.'); }
            $r = $info[0] / max(1, $info[1]);
            if ($r < 0.79 || $r > 1.92) $GLOBALS['social_ratio_warn'][] = $f['name'];
            if ($info[2] === IMAGETYPE_JPEG) { $final = $tmp; }
            else {
                $src = $load[$info[2]]($tmp); $w = imagesx($src); $h = imagesy($src);
                $dst = imagecreatetruecolor($w, $h); imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255)); imagecopy($dst, $src, 0, 0, 0, 0, $w, $h);
                $final = $tmp . '.jpg'; imagejpeg($dst, $final, 92); @unlink($tmp);
            }
            $ext = 'jpg'; $mimeOut = 'image/jpeg';
        }
        $name = 't' . $t['id'] . '-' . bin2hex(random_bytes(8)) . '.' . $ext;
        rename($final, social_media_dir() . '/' . $name);
        $out[] = ['file' => $name, 'mime' => $mimeOut, 'video' => $isVid];
    }
    return $out;
}

function social_schedule(array $t, array $u, string $when, array $targets, string $caption, array $ttIn = []): string {
    $st = social_targets((int)$t['brand_id']); $page = $st['fb']; $igt = $st['ig']; $tta = $st['tt'];
    if (!$page && !$igt && !$tta) throw new RuntimeException('This brand isn\'t linked to any social account yet (Settings › Brands).');
    $at = DateTime::createFromFormat('Y-m-d\TH:i', $when, new DateTimeZone('Asia/Colombo'));
    if (!$at) throw new RuntimeException('Pick the date and time to post.');
    if ($at->getTimestamp() < time() + 60) throw new RuntimeException('Pick a time at least a minute from now.');
    if ($at->getTimestamp() > time() + 180 * 86400) throw new RuntimeException('Pick a time within the next 6 months.');
    $targets = array_values(array_intersect(['fb', 'ig', 'tt'], $targets));
    if (!$targets) throw new RuntimeException('Tick where to post it.');
    if (in_array('tt', $targets, true) && !$tta) throw new RuntimeException('This brand has no TikTok account connected.');
    if (in_array('ig', $targets, true) && !$igt) throw new RuntimeException('This brand has no Instagram account connected.');
    if (in_array('fb', $targets, true) && !$page) throw new RuntimeException('This brand has no Facebook Page connected.');
    if (is_story_reel($t) && in_array('fb', $targets, true)) throw new RuntimeException('Facebook stories can\'t be posted from the app. Untick Facebook and post the story there by hand.');
    $files = current_files($t);
    if (!$files) throw new RuntimeException('There is no approved artwork to post.');
    if (count($files) > 10) throw new RuntimeException('Up to 10 files can go in one post.');
    $vids = array_filter($files, fn($f) => str_starts_with((string)$f['mime'], 'video/'));
    if ($vids && count($files) > 1 && in_array('fb', $targets, true)) throw new RuntimeException('Facebook can\'t post several videos, or a video with photos, in one post. Untick Facebook or post it by hand.');
    if (rows("SELECT id FROM social_posts WHERE task_id = ? AND status IN ('scheduled','processing')", [$t['id']])) throw new RuntimeException('It\'s already scheduled. Cancel the schedule first to change it.');
    $ttOpt = null;
    if (in_array('tt', $targets, true)) {
        if ($vids && count($files) > 1) throw new RuntimeException('TikTok takes one video, or photos only. Untick TikTok for this post.');
        if (!$vids && count($files) > 35) throw new RuntimeException('TikTok takes up to 35 photos.');
        $ttOpt = tt_options($tta, $ttIn, (bool)$vids);
    }
    $GLOBALS['social_ratio_warn'] = [];
    $media = social_prepare_files($t, $files);
    $tok = bin2hex(random_bytes(16));
    foreach ($targets as $tg) {
        q("INSERT INTO social_posts (task_id, target, via, page_id, ig_id, scheduled_for, caption, media, media_token, status, created_by, tt_options) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'scheduled', ?, ?)",
            [$t['id'], $tg, $tg === 'ig' ? $igt['via'] : 'fb', $tg === 'fb' ? $page['page_id'] : ($tg === 'ig' && $igt['via'] === 'fb' ? $page['page_id'] : ''), $tg === 'ig' ? $igt['id'] : ($tg === 'tt' ? $tta['open_id'] : null), $at->format('Y-m-d H:i:s'), $caption, json_encode($media), $tok, $u['id'], $tg === 'tt' ? json_encode($ttOpt) : null]);
    }
    q('UPDATE tasks SET caption = ? WHERE id = ?', [$caption, $t['id']]);
    $where = implode(' and ', array_map(fn($x) => $x === 'fb' ? 'Facebook (' . $page['name'] . ')' : ($x === 'ig' ? 'Instagram (@' . $igt['username'] . ')' : 'TikTok (' . tt_label($tta) . ')'), $targets));
    log_event((int)$t['id'], $u, 'scheduled it for ' . $at->format('D j M, g:i a') . ' on ' . $where);
    $warn = $GLOBALS['social_ratio_warn'] && in_array('ig', $targets, true) ? ' Note: Instagram only accepts photos between 4:5 (portrait) and 1.91:1 (landscape), so ' . implode(', ', $GLOBALS['social_ratio_warn']) . ' may be refused there.' : '';
    return 'Scheduled for ' . $at->format('D j M, g:i a') . ' on ' . $where . '.' . $warn;
}
function social_posts_for(int $taskId): array { return rows('SELECT * FROM social_posts WHERE task_id = ? ORDER BY id DESC', [$taskId]); }
function social_cancel(array $t, array $u): string {
    $n = q("UPDATE social_posts SET status = 'canceled', updated_at = NOW() WHERE task_id = ? AND status = 'scheduled'", [$t['id']])->rowCount();
    if (!$n) throw new RuntimeException(rows("SELECT id FROM social_posts WHERE task_id = ? AND status = 'processing'", [$t['id']]) ? 'It\'s being posted right now, so it can\'t be cancelled.' : 'There is nothing scheduled to cancel.');
    log_event((int)$t['id'], $u, 'cancelled the scheduled post');
    social_cleanup_files((int)$t['id']);
    return 'Cancelled. It won\'t be posted. You can schedule it again.';
}
function social_retry(array $t, array $u): string {
    if (rows("SELECT id FROM social_posts WHERE task_id = ? AND status = 'failed' AND media IS NULL", [$t['id']])) throw new RuntimeException('The files for that try were cleared. Schedule it again instead.');
    $n = q("UPDATE social_posts SET status = 'scheduled', scheduled_for = NOW(), error = NULL, container_id = NULL, attempts = 0, updated_at = NOW() WHERE task_id = ? AND status = 'failed'", [$t['id']])->rowCount();
    if (!$n) throw new RuntimeException('Nothing failed to retry.');
    log_event((int)$t['id'], $u, 'tried posting again');
    social_run(true);
    return 'Trying again now. Refresh in a minute to see the result.';
}

// ---- Publishing (cron.php every few minutes; also runs while anyone has the app open)
function social_run(bool $force = false): void {
    $last = (int)setting('social_run_at', '0');
    if (!$force && $last > time() - 50) return;
    if (!job_lock('social')) return; // another request is already posting
    set_setting('social_run_at', (string)time());
    @set_time_limit(600);
    // Instagram videos need time to process: create those containers up to 20 minutes early.
    $due = rows("SELECT * FROM social_posts WHERE (status = 'scheduled' AND scheduled_for <= NOW() + INTERVAL 20 MINUTE) OR status = 'processing' ORDER BY scheduled_for LIMIT 20");
    foreach ($due as $p) {
        try { social_step($p); }
        catch (Throwable $e) {
            $tries = (int)$p['attempts'] + 1;
            $temporary = $e instanceof RuntimeException && !str_contains($e->getMessage(), 'permission') && !str_contains($e->getMessage(), 'expired') && $tries < 3;
            q('UPDATE social_posts SET attempts = ?, error = ?, status = ?, updated_at = NOW() WHERE id = ?', [$tries, mb_substr($e->getMessage(), 0, 500), $temporary ? $p['status'] : 'failed', $p['id']]);
            if (!$temporary) social_after((int)$p['task_id']);
        }
    }
    // Remove copies of files from posts that finished more than 2 days ago
    foreach (rows("SELECT DISTINCT task_id FROM social_posts WHERE status IN ('published','failed','canceled') AND updated_at < NOW() - INTERVAL 2 DAY AND media IS NOT NULL LIMIT 20") as $r) social_cleanup_files((int)$r['task_id']);
}
// The key and API address for a scheduled post: a Page key, or an Instagram-login key for accounts without a Page.
function social_auth(array $p): array {
    if (($p['via'] ?? 'fb') === 'ig') {
        $a = ig_account((string)$p['ig_id']);
        if (!$a) throw new RuntimeException('The Instagram account is no longer connected. Connect it again in Settings.');
        return [unseal((string)$a['token']), ig_graph()];
    }
    $page = meta_page((string)$p['page_id']);
    if (!$page) throw new RuntimeException('The Facebook Page is no longer connected. Connect Facebook again in Settings.');
    return [unseal((string)$page['token']), meta_graph()];
}
function social_step(array $p): void {
    if ($p['target'] === 'tt') {
        if (strtotime((string)$p['scheduled_for']) > time()) return;
        $a = tt_account((string)$p['ig_id']);
        if (!$a) throw new RuntimeException('The TikTok account is no longer connected. Connect it again in Settings.');
        if (!$p['container_id']) {
            q("UPDATE social_posts SET status = 'processing', updated_at = NOW() WHERE id = ?", [$p['id']]);
            $pid = tt_start($p, $a);
            q('UPDATE social_posts SET container_id = ? WHERE id = ?', [$pid, $p['id']]);
            $p['container_id'] = $pid;
        }
        $done = tt_check($p, $a);
        if ($done === null) return;
        q("UPDATE social_posts SET status = 'published', result_id = ?, permalink = ?, error = NULL, published_at = NOW(), updated_at = NOW() WHERE id = ?", [$done[0] ?: null, $done[1], $p['id']]);
        social_after((int)$p['task_id']);
        return;
    }
    [$tok, $G] = social_auth($p);
    $media = json_decode((string)$p['media'], true) ?: [];
    $due = strtotime((string)$p['scheduled_for']) <= time();
    if ($p['target'] === 'fb') {
        if (!$due) return;
        q("UPDATE social_posts SET status = 'processing', updated_at = NOW() WHERE id = ?", [$p['id']]);
        $pg = meta_graph() . '/' . rawurlencode((string)$p['page_id']);
        if (count($media) === 1 && $media[0]['video']) {
            $r = meta_call('POST', meta_graph_video() . '/' . rawurlencode((string)$p['page_id']) . '/videos', ['file_url' => social_media_url($p['media_token'], 0), 'description' => $p['caption'], 'access_token' => $tok], 600);
            $postId = (string)$r['id'];
        } elseif (count($media) === 1) {
            $r = meta_call('POST', $pg . '/photos', ['url' => social_media_url($p['media_token'], 0), 'message' => $p['caption'], 'access_token' => $tok], 120);
            $postId = (string)($r['post_id'] ?? $r['id']);
        } else {
            $att = [];
            foreach ($media as $i => $m) { $r = meta_call('POST', $pg . '/photos', ['url' => social_media_url($p['media_token'], $i), 'published' => 'false', 'access_token' => $tok], 120); $att[] = json_encode(['media_fbid' => (string)$r['id']]); }
            $params = ['message' => $p['caption'], 'access_token' => $tok];
            foreach ($att as $i => $a) $params["attached_media[$i]"] = $a;
            $r = meta_call('POST', $pg . '/feed', $params, 120);
            $postId = (string)$r['id'];
        }
        $link = 'https://www.facebook.com/' . $postId;
        try { $pl = meta_call('GET', meta_graph() . '/' . rawurlencode($postId), ['fields' => 'permalink_url', 'access_token' => $tok]); $link = (string)($pl['permalink_url'] ?? $link); } catch (Throwable $e) { /* keep the simple link */ }
        q("UPDATE social_posts SET status = 'published', result_id = ?, permalink = ?, error = NULL, published_at = NOW(), updated_at = NOW() WHERE id = ?", [$postId, $link, $p['id']]);
        social_after((int)$p['task_id']);
        return;
    }
    // Instagram: make a container, wait until Instagram has processed it, then publish at the time.
    $ig = $G . '/' . rawurlencode((string)$p['ig_id']);
    if (!$p['container_id']) {
        q("UPDATE social_posts SET status = 'processing', updated_at = NOW() WHERE id = ?", [$p['id']]);
        if (count($media) === 1) {
            $m = $media[0];
            $story = ($fmt = val('SELECT design_format FROM tasks WHERE id = ?', [$p['task_id']])) === 'story';
            if ($story) $params = $m['video'] ? ['media_type' => 'STORIES', 'video_url' => social_media_url($p['media_token'], 0)] : ['media_type' => 'STORIES', 'image_url' => social_media_url($p['media_token'], 0)];
            else $params = ($m['video'] ? ['media_type' => 'REELS', 'video_url' => social_media_url($p['media_token'], 0), 'share_to_feed' => 'true'] : ['image_url' => social_media_url($p['media_token'], 0)]) + ['caption' => $p['caption']];
            $r = meta_call('POST', $ig . '/media', $params + ['access_token' => $tok], 120);
            $cid = (string)$r['id'];
        } else {
            $kids = [];
            foreach ($media as $i => $m) {
                $params = $m['video'] ? ['media_type' => 'VIDEO', 'video_url' => social_media_url($p['media_token'], $i)] : ['image_url' => social_media_url($p['media_token'], $i)];
                $kids[] = (string)meta_call('POST', $ig . '/media', $params + ['is_carousel_item' => 'true', 'access_token' => $tok], 120)['id'];
            }
            q('UPDATE social_posts SET children = ? WHERE id = ?', [implode(',', $kids), $p['id']]);
            $cid = ''; // the carousel itself is made once its items are ready
        }
        q('UPDATE social_posts SET container_id = ? WHERE id = ?', [$cid !== '' ? $cid : null, $p['id']]);
        $p = row('SELECT * FROM social_posts WHERE id = ?', [$p['id']]);
    }
    $ready = function (string $id) use ($tok, $G): string {
        $s = meta_call('GET', $G . '/' . rawurlencode($id), ['fields' => 'status_code,status', 'access_token' => $tok]);
        $c = (string)($s['status_code'] ?? '');
        if (in_array($c, ['ERROR', 'EXPIRED'], true)) throw new RuntimeException('Instagram could not process the media: ' . ($s['status'] ?? $c) . '. Check the size and shape (photos 4:5 to 1.91:1, JPG; reels 9:16 MP4).');
        return $c;
    };
    if (!$p['container_id'] && $p['children']) {
        foreach (explode(',', (string)$p['children']) as $k) if ($ready($k) !== 'FINISHED') return; // still processing; check next run
        $cid = (string)meta_call('POST', $ig . '/media', ['media_type' => 'CAROUSEL', 'children' => $p['children'], 'caption' => $p['caption'], 'access_token' => $tok], 120)['id'];
        q('UPDATE social_posts SET container_id = ? WHERE id = ?', [$cid, $p['id']]);
        $p['container_id'] = $cid;
    }
    if ($ready((string)$p['container_id']) !== 'FINISHED' || !$due) return;
    $r = meta_call('POST', $ig . '/media_publish', ['creation_id' => $p['container_id'], 'access_token' => $tok], 120);
    $mid = (string)$r['id'];
    $link = null;
    try { $link = (string)(meta_call('GET', $G . '/' . rawurlencode($mid), ['fields' => 'permalink', 'access_token' => $tok])['permalink'] ?? ''); } catch (Throwable $e) { /* fine */ }
    q("UPDATE social_posts SET status = 'published', result_id = ?, permalink = ?, error = NULL, published_at = NOW(), updated_at = NOW() WHERE id = ?", [$mid, $link ?: null, $p['id']]);
    social_after((int)$p['task_id']);
}
// When every target is finished: move the job to Posted, and tell people about failures.
function social_after(int $taskId): void {
    $ps = rows("SELECT * FROM social_posts WHERE task_id = ? AND status <> 'canceled' AND media_token = (SELECT media_token FROM social_posts WHERE task_id = ? AND status <> 'canceled' ORDER BY id DESC LIMIT 1)", [$taskId, $taskId]);
    if (!$ps || array_filter($ps, fn($p) => in_array($p['status'], ['scheduled', 'processing'], true))) return;
    $t = task_get($taskId); if (!$t) return;
    $ok = array_filter($ps, fn($p) => $p['status'] === 'published');
    $bad = array_filter($ps, fn($p) => $p['status'] === 'failed' && !$p['notified']);
    $name = fn($p) => social_target_name((string)$p['target']);
    if ($ok && $t['stage'] === 'ready') {
        set_stage($taskId, 'posted');
        log_event($taskId, null, 'Posted on ' . implode(' and ', array_map($name, $ok)), 'log', 'Auto-post');
        work_log($taskId, (int)$t['designer_id'], 'done', (int)$t['version'], null);
    }
    if ($bad) {
        $why = implode('; ', array_map(fn($p) => $name($p) . ': ' . $p['error'], $bad));
        log_event($taskId, null, 'Could not post. ' . $why, 'log', 'Auto-post');
        $msg = 'Could not post "' . short($t['title']) . '" (' . $why . ')' . ($ok ? '. The other platform worked.' : '') . '. Try again from the job or post it by hand. ' . url('task', ['id' => $taskId]);
        alert_role('admin', $msg, $taskId);
        $m = brand_manager_id((int)$t['brand_id']); if ($m) { $mu = user_get($m); if ($mu && $mu['role'] !== 'admin') alert_user($mu, $msg, $taskId); }
        q('UPDATE social_posts SET notified = 1 WHERE id IN (' . implode(',', array_map(fn($p) => (int)$p['id'], $bad)) . ')');
    }
}
function social_cleanup_files(int $taskId): void {
    if (rows("SELECT id FROM social_posts WHERE task_id = ? AND status IN ('scheduled','processing')", [$taskId])) return;
    foreach (rows('SELECT DISTINCT media FROM social_posts WHERE task_id = ? AND media IS NOT NULL', [$taskId]) as $r)
        foreach (json_decode((string)$r['media'], true) ?: [] as $m) @unlink(social_media_dir() . '/' . basename((string)$m['file']));
    q('UPDATE social_posts SET media = NULL WHERE task_id = ?', [$taskId]);
}

// Numbers for one published post (Instagram insights, or Facebook reactions/comments/shares and reach).
// Meta renames metrics from time to time, so each is asked for separately and a missing one is skipped.
function meta_post_metrics(array $p): array {
    if ($p['target'] === 'tt') return tt_post_metrics($p);
    [$tok, $G] = social_auth($p); $id = rawurlencode((string)$p['result_id']); $m = [];
    if ($p['target'] === 'ig') {
        foreach (['reach' => 'reach', 'likes' => 'likes', 'comments' => 'comments', 'shares' => 'shares', 'saves' => 'saved', 'views' => 'views'] as $k => $metric) {
            try { $r = meta_call('GET', $G . "/$id/insights", ['metric' => $metric, 'access_token' => $tok], 30); $m[$k] = (int)($r['data'][0]['values'][0]['value'] ?? $r['data'][0]['total_value']['value'] ?? 0); }
            catch (Throwable $e) { if (str_contains($e->getMessage(), 'expired')) throw $e; }
        }
        if (!$m) throw new RuntimeException('Instagram gave no numbers for this post yet.');
        return $m;
    }
    try {
        $r = meta_call('GET', meta_graph() . "/$id", ['fields' => 'reactions.summary(total_count).limit(0),comments.summary(total_count).limit(0),shares', 'access_token' => $tok], 30);
        $m['likes'] = (int)($r['reactions']['summary']['total_count'] ?? 0); $m['comments'] = (int)($r['comments']['summary']['total_count'] ?? 0); $m['shares'] = (int)($r['shares']['count'] ?? 0);
    } catch (Throwable $e) { if (str_contains($e->getMessage(), 'expired')) throw $e; }
    foreach (['reach' => 'post_impressions_unique', 'views' => 'post_video_views'] as $k => $metric) {
        try { $r = meta_call('GET', meta_graph() . "/$id/insights", ['metric' => $metric, 'access_token' => $tok], 30); if (isset($r['data'][0]['values'][0]['value'])) $m[$k] = (int)$r['data'][0]['values'][0]['value']; }
        catch (Throwable $e) { /* not available for this post */ }
    }
    if (!$m) throw new RuntimeException('Facebook gave no numbers for this post yet.');
    return $m;
}

// ---- Instagram accounts without a Facebook Page ("Instagram Login")
// Uses the Instagram app ID and secret from the same Meta app (Instagram use case › API setup with Instagram login).
function ig_configured(): bool { return (string)cfg('meta_ig_app_id', '') !== '' && (string)cfg('meta_ig_app_secret', '') !== ''; }
function ig_graph(): string { return rtrim((string)cfg('ig_graph_base', 'https://graph.instagram.com'), '/') . '/' . meta_ver(); }
function ig_graph_root(): string { return rtrim((string)cfg('ig_graph_base', 'https://graph.instagram.com'), '/'); }
function ig_redirect_uri(): string { return rtrim((string)cfg('app_url'), '/') . '/ig_callback.php'; }
function ig_auth_url(): string {
    session_resume();
    $_SESSION['ig_state'] = bin2hex(random_bytes(12));
    return rtrim((string)cfg('ig_auth_base', 'https://www.instagram.com'), '/') . '/oauth/authorize?' . http_build_query([
        'client_id' => cfg('meta_ig_app_id'), 'redirect_uri' => ig_redirect_uri(), 'response_type' => 'code', 'state' => $_SESSION['ig_state'],
        'scope' => 'instagram_business_basic,instagram_business_content_publish', 'force_reauth' => 'true', 'enable_fb_login' => '0',
    ]);
}
function ig_connect(string $code, array $u): array {
    $r = http_call('POST', rtrim((string)cfg('ig_api_base', 'https://api.instagram.com'), '/') . '/oauth/access_token', ['Content-Type: application/x-www-form-urlencoded'],
        http_build_query(['client_id' => cfg('meta_ig_app_id'), 'client_secret' => cfg('meta_ig_app_secret'), 'grant_type' => 'authorization_code', 'redirect_uri' => ig_redirect_uri(), 'code' => preg_replace('/#_$/', '', $code)]), false, 30);
    $j = $r['json'] ?? []; if (isset($j['data'][0])) $j = $j['data'][0];
    if ($r['code'] !== 200 || empty($j['access_token'])) throw new RuntimeException('Instagram did not connect: ' . ($j['error_message'] ?? $j['error']['message'] ?? ('HTTP ' . $r['code'])));
    $long = meta_call('GET', ig_graph_root() . '/access_token', ['grant_type' => 'ig_exchange_token', 'client_secret' => cfg('meta_ig_app_secret'), 'access_token' => $j['access_token']]);
    $tok = (string)($long['access_token'] ?? ''); if ($tok === '') throw new RuntimeException('Instagram did not return a long-lived key.');
    $me = meta_call('GET', ig_graph() . '/me', ['fields' => 'user_id,username,account_type', 'access_token' => $tok]);
    $id = (string)($me['user_id'] ?? $me['id'] ?? $j['user_id'] ?? '');
    if ($id === '') throw new RuntimeException('Instagram did not say which account this is.');
    q('INSERT INTO ig_accounts (ig_user_id, username, token, expires_at, connected_by, updated_at) VALUES (?, ?, ?, ?, ?, NOW())
       ON DUPLICATE KEY UPDATE username = VALUES(username), token = VALUES(token), expires_at = VALUES(expires_at), connected_by = VALUES(connected_by), updated_at = NOW(), active = 1',
        [$id, (string)($me['username'] ?? ''), seal($tok), date('Y-m-d H:i:s', time() + (int)($long['expires_in'] ?? 5184000)), $u['id']]);
    return ['id' => $id, 'username' => (string)($me['username'] ?? '')];
}
function ig_accounts(): array { return rows('SELECT * FROM ig_accounts WHERE active = 1 ORDER BY username'); }
function ig_account(string $id): ?array { return row('SELECT * FROM ig_accounts WHERE ig_user_id = ? AND active = 1', [$id]); }
// Instagram-login keys last 60 days: renew them (cron) when they are a day old and expire within 20 days.
function ig_refresh_tokens(): void {
    foreach (rows('SELECT * FROM ig_accounts WHERE active = 1 AND expires_at < NOW() + INTERVAL 20 DAY AND updated_at < NOW() - INTERVAL 1 DAY') as $a) {
        try {
            $r = meta_call('GET', ig_graph_root() . '/refresh_access_token', ['grant_type' => 'ig_refresh_token', 'access_token' => unseal((string)$a['token'])]);
            if (!empty($r['access_token'])) q('UPDATE ig_accounts SET token = ?, expires_at = ?, updated_at = NOW() WHERE id = ?', [seal((string)$r['access_token']), date('Y-m-d H:i:s', time() + (int)($r['expires_in'] ?? 5184000)), $a['id']]);
        } catch (Throwable $e) {
            error_log('[ig refresh] ' . $e->getMessage());
            if (strtotime((string)$a['expires_at']) < time() + 3 * 86400) alert_role('admin', 'The Instagram connection for @' . $a['username'] . ' expires soon and could not be renewed. Connect it again: ' . url('settings', ['tab' => 'integrations']));
        }
    }
}
// What a brand can post to: its Facebook Page (and the Instagram linked to it), or an Instagram account connected on its own.
function social_targets(int $brandId): array {
    $b = row('SELECT meta_page_id, ig_account_id, tiktok_open_id FROM brands WHERE id = ?', [$brandId]) ?? [];
    $page = meta_configured() && !empty($b['meta_page_id']) ? meta_page((string)$b['meta_page_id']) : null;
    $ig = null;
    if (!empty($b['ig_account_id']) && ($a = ig_account((string)$b['ig_account_id']))) $ig = ['id' => $a['ig_user_id'], 'username' => $a['username'], 'via' => 'ig'];
    elseif ($page && $page['ig_id']) $ig = ['id' => $page['ig_id'], 'username' => $page['ig_username'], 'via' => 'fb'];
    $tt = function_exists('tt_configured') && tt_configured() && !empty($b['tiktok_open_id']) ? tt_account((string)$b['tiktok_open_id']) : null;
    return ['fb' => $page, 'ig' => $ig, 'tt' => $tt];
}
function social_target_name(string $t): string { return ['fb' => 'Facebook', 'ig' => 'Instagram', 'tt' => 'TikTok'][$t] ?? $t; }
