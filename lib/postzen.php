<?php
declare(strict_types=1);
// PostZen (postzen.dev): schedules approved posts to the brand's social accounts at the date and time you choose.
// The API key is saved in Settings > App connectors > PostZen.

const PZ_TZ = 'Asia/Colombo';
function pz_key(): string { return (string)setting('postzen_key', ''); }
function pz_on(): bool { return pz_key() !== ''; }
function pz_base(): string { return rtrim((string)cfg('postzen_api_base', 'https://api.postzen.dev'), '/'); }

function pz_api(string $method, string $path, ?array $body = null, array $extraHeaders = []): array {
    $h = ['Authorization: Bearer ' . pz_key(), 'Accept: application/json'];
    if ($body !== null) $h[] = 'Content-Type: application/json';
    $r = http_call($method, pz_base() . '/v1/' . ltrim($path, '/'), array_merge($h, $extraHeaders), $body !== null ? json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null, false, 30);
    if ($r['code'] >= 200 && $r['code'] < 300) return $r['json'] ?? [];
    $e = $r['json']['error'] ?? null;
    $msg = is_array($e) ? ($e['message'] ?? json_encode($e)) : ($e ?: ($r['error'] ?: 'HTTP ' . $r['code']));
    $hint = match ($r['code']) {
        401 => 'The PostZen API key is wrong or was removed. Check it in Settings.',
        402 => 'PostZen says the plan limit is reached (accounts or monthly posts). ',
        403 => 'This PostZen key can\'t use that account or profile. ',
        429 => 'PostZen is busy (too many requests). Try again in a minute. ',
        0 => 'Could not reach PostZen. ',
        default => '',
    };
    throw new RuntimeException(trim($hint . ($r['code'] === 401 ? '' : 'PostZen: ' . $msg)));
}

// Connected social accounts (cached for 10 minutes).
function pz_accounts(bool $fresh = false): array {
    $c = json_decode((string)setting('postzen_accounts', ''), true);
    if (!$fresh && is_array($c) && ($c['at'] ?? 0) > time() - 600) return $c['list'];
    $list = [];
    foreach ((pz_api('GET', 'accounts')['accounts'] ?? []) as $a) {
        $list[] = ['id' => (string)$a['_id'], 'platform' => (string)$a['platform'], 'name' => (string)($a['displayName'] ?? '') ?: (string)($a['username'] ?? ''),
            'username' => (string)($a['username'] ?? ''), 'status' => (string)($a['status'] ?? ''), 'profile' => is_array($a['profileId'] ?? null) ? (string)($a['profileId']['name'] ?? '') : ''];
    }
    set_setting('postzen_accounts', json_encode(['at' => time(), 'list' => $list]));
    return $list;
}
function pz_platform_label(string $p): string {
    return ['instagram' => 'Instagram', 'facebook' => 'Facebook', 'tiktok' => 'TikTok', 'x' => 'X', 'twitter' => 'X', 'linkedin' => 'LinkedIn', 'youtube' => 'YouTube', 'threads' => 'Threads', 'pinterest' => 'Pinterest', 'bluesky' => 'Bluesky', 'telegram' => 'Telegram'][$p] ?? ucfirst($p);
}
// The accounts chosen for a brand: [{id, platform, name}]
function pz_brand_accounts(int $brandId): array {
    $j = json_decode((string)val('SELECT postzen_accounts FROM brands WHERE id = ?', [$brandId]), true);
    return is_array($j) ? $j : [];
}

// Copy a job file to PostZen's media storage; returns its public URL.
function pz_upload_file(array $f): string {
    @set_time_limit(900);
    $mime = (string)$f['mime'];
    $tmp = tempnam(sys_get_temp_dir(), 'pz');
    try {
        $id = (string)$f['drive_file_id'];
        if (str_starts_with($id, 'local:')) { if (!copy(APP_ROOT . '/storage/voice/' . basename(substr($id, 6)), $tmp)) throw new RuntimeException('Could not read ' . $f['name'] . '.'); }
        else drive_download_to($id, $tmp);
        $size = filesize($tmp);
        $pre = pz_api('POST', 'media/presign', ['filename' => preg_replace('/[^\w.\- ]+/', '', (string)$f['name']) ?: 'file', 'contentType' => $mime === 'image/jpg' ? 'image/jpeg' : $mime, 'size' => $size]);
        if (empty($pre['uploadUrl']) || empty($pre['publicUrl'])) throw new RuntimeException('PostZen did not give an upload address.');
        $fh = fopen($tmp, 'rb');
        $ch = curl_init($pre['uploadUrl']);
        curl_setopt_array($ch, [CURLOPT_PUT => true, CURLOPT_INFILE => $fh, CURLOPT_INFILESIZE => $size, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: ' . $mime], CURLOPT_TIMEOUT => 900]);
        curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch); fclose($fh);
        if ($code < 200 || $code >= 300) throw new RuntimeException('Uploading ' . $f['name'] . ' to PostZen failed (' . ($code ?: $err) . ').');
        return (string)$pre['publicUrl'];
    } finally { @unlink($tmp); }
}

// Schedule a job. $when is a local Sri Lanka date-time ("2026-12-01T18:30"); $accountIds from the brand's accounts.
function pz_schedule(array $t, array $u, string $when, array $accountIds, string $caption): string {
    if (!pz_on()) throw new RuntimeException('PostZen isn\'t connected. Add the API key in Settings.');
    $at = DateTime::createFromFormat('Y-m-d\TH:i', $when, new DateTimeZone(PZ_TZ));
    if (!$at) throw new RuntimeException('Pick the date and time to post.');
    if ($at->getTimestamp() < time() + 120) throw new RuntimeException('Pick a time at least 2 minutes from now.');
    $all = pz_brand_accounts((int)$t['brand_id']);
    $targets = array_values(array_filter($all, fn($a) => in_array($a['id'], $accountIds, true)));
    if (!$targets) throw new RuntimeException('Tick at least one account to post to.');
    $files = current_files($t);
    if (!$files) throw new RuntimeException('There is no approved artwork to post.');
    if (count($files) > 10) throw new RuntimeException('PostZen can post up to 10 files at once.');
    $videos = array_filter($files, fn($f) => str_starts_with((string)$f['mime'], 'video/'));
    $isVideo = count($files) === 1 && $videos;
    foreach ($targets as $a) {
        if ($a['platform'] === 'tiktok' && !$isVideo) throw new RuntimeException('TikTok needs a single video. Untick TikTok for this post.');
        if (in_array($a['platform'], ['youtube'], true) && !$isVideo) throw new RuntimeException('YouTube needs a video. Untick YouTube for this post.');
        if ($a['platform'] === 'instagram' && $videos && count($files) > 1) throw new RuntimeException('Instagram can\'t mix several videos in one post here. Post the video on its own.');
    }
    $media = [];
    foreach ($files as $f) $media[] = ['url' => pz_upload_file($f), 'title' => (string)$t['title']];
    $platforms = [];
    foreach ($targets as $a) {
        $p = ['platform' => $a['platform'], 'accountId' => $a['id']];
        if ($a['platform'] === 'instagram') $p['settings'] = ['postType' => $isVideo ? 'reel' : (count($files) > 1 ? 'carousel' : 'feed')] + ($isVideo ? ['shareToFeed' => true] : []);
        if ($a['platform'] === 'tiktok') $p['settings'] = ['privacyLevel' => 'publicToEveryone'];
        $platforms[] = $p;
    }
    $utc = (clone $at)->setTimezone(new DateTimeZone('UTC'));
    $r = pz_api('POST', 'posts', [
        'title' => mb_substr((string)$t['title'], 0, 200), 'content' => $caption, 'mediaItems' => $media, 'platforms' => $platforms,
        'scheduledFor' => $utc->format('Y-m-d\TH:i:s\Z'), 'timezone' => PZ_TZ, 'tags' => [(string)$t['brand_name']],
    ], ['x-request-id: dw-' . $t['id'] . '-v' . $t['version'] . '-' . $at->getTimestamp() . '-' . md5(implode(',', $accountIds) . $caption)]);
    $post = $r['post'] ?? $r['existingPost'] ?? null;
    if (!$post || empty($post['_id'])) throw new RuntimeException('PostZen did not confirm the post.');
    q('UPDATE tasks SET caption = ?, pz_post_id = ?, pz_scheduled_for = ?, pz_status = ?, pz_error = NULL, pz_targets = ?, pz_checked_at = NOW() WHERE id = ?',
        [$caption, (string)$post['_id'], $at->format('Y-m-d H:i:s'), 'scheduled', json_encode($targets), $t['id']]);
    $where = implode(', ', array_map(fn($a) => pz_platform_label($a['platform']) . ($a['name'] ? ' (' . $a['name'] . ')' : ''), $targets));
    log_event((int)$t['id'], $u, 'scheduled it with PostZen for ' . $at->format('D j M, g:i a') . ' on ' . $where);
    return 'Scheduled for ' . $at->format('D j M, g:i a') . ' on ' . $where . '.';
}

function pz_cancel(array $t, array $u): string {
    if (!$t['pz_post_id']) throw new RuntimeException('This isn\'t scheduled with PostZen.');
    try { pz_api('DELETE', 'posts/' . rawurlencode((string)$t['pz_post_id'])); }
    catch (RuntimeException $e) { if (!str_contains($e->getMessage(), '404') && !str_contains(strtolower($e->getMessage()), 'not found')) throw $e; }
    q('UPDATE tasks SET pz_post_id = NULL, pz_scheduled_for = NULL, pz_status = NULL, pz_error = NULL, pz_targets = NULL WHERE id = ?', [$t['id']]);
    log_event((int)$t['id'], $u, 'cancelled the PostZen schedule');
    return 'Cancelled. It won\'t be posted. You can schedule it again.';
}

// Check what happened to scheduled posts that are due (runs at most every 5 minutes, while anyone uses the app).
function pz_sync(bool $force = false): void {
    if (!pz_on()) return;
    if (!$force && (int)setting('postzen_synced', '0') > time() - 300) return;
    if (!job_lock('postzen')) return;
    set_setting('postzen_synced', (string)time());
    foreach (rows("SELECT t.*, b.name brand_name FROM tasks t JOIN brands b ON b.id = t.brand_id WHERE t.pz_post_id IS NOT NULL AND t.pz_status IN ('scheduled','publishing') AND t.pz_scheduled_for <= NOW() + INTERVAL 1 MINUTE LIMIT 5") as $t) pz_check($t);
}
function pz_check(array $t): void {
    try { $p = pz_api('GET', 'posts/' . rawurlencode((string)$t['pz_post_id']))['post'] ?? null; }
    catch (Throwable $e) { error_log('[postzen] ' . $e->getMessage()); q('UPDATE tasks SET pz_checked_at = NOW() WHERE id = ?', [$t['id']]); return; }
    if (!$p) return;
    $res = $p['platforms'] ?? [];
    $ok = array_filter($res, fn($x) => ($x['status'] ?? '') === 'published');
    $bad = array_filter($res, fn($x) => ($x['status'] ?? '') === 'failed');
    $pending = array_filter($res, fn($x) => in_array($x['status'] ?? '', ['scheduled', 'pending', 'publishing'], true));
    $title = '"' . short($t['title']) . '"'; $link = url('task', ['id' => $t['id']]);
    if ($pending) { q("UPDATE tasks SET pz_status = 'publishing', pz_checked_at = NOW() WHERE id = ?", [$t['id']]); return; }
    $links = array_filter(array_map(fn($x) => pz_platform_label((string)($x['platform'] ?? '')) . ': ' . ($x['platformPostUrl'] ?? ''), $ok), fn($s) => !str_ends_with($s, ': '));
    $errs = array_map(fn($x) => pz_platform_label((string)($x['platform'] ?? '')) . ': ' . ($x['error'] ?? 'failed'), $bad);
    q('UPDATE tasks SET pz_status = ?, pz_error = ?, pz_links = ?, pz_checked_at = NOW() WHERE id = ?', [$bad ? ($ok ? 'partial' : 'failed') : 'published', $errs ? mb_substr(implode(' | ', $errs), 0, 500) : null, $links ? implode("\n", $links) : null, $t['id']]);
    if ($ok && $t['stage'] === 'ready') {
        set_stage((int)$t['id'], 'posted');
        log_event((int)$t['id'], null, 'Posted by PostZen' . ($links ? ': ' . implode(' · ', $links) : ''), 'log', 'PostZen');
        work_log((int)$t['id'], (int)$t['designer_id'], 'done', (int)$t['version'], null);
    }
    if ($bad) {
        log_event((int)$t['id'], null, 'PostZen could not post to ' . implode('; ', $errs), 'log', 'PostZen');
        $who = brand_manager_id((int)$t['brand_id']);
        $msg = "PostZen could not post $title (" . implode('; ', $errs) . ($ok ? '. The other platforms worked.' : '') . "). Post it by hand or schedule it again. $link";
        alert_role('admin', $msg, (int)$t['id']);
        if ($who) { $m = user_get($who); if ($m && $m['role'] !== 'admin') alert_user($m, $msg, (int)$t['id']); }
    }
}
