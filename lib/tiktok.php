<?php
declare(strict_types=1);
// TikTok posting through our own TikTok developer app (Login Kit + Content Posting API, Direct Post).
// Until TikTok audits the app, posts can only be private (SELF_ONLY) and the account must be private.

function tt_configured(): bool { return (string)cfg('tiktok_client_key', '') !== '' && (string)cfg('tiktok_client_secret', '') !== ''; }
function tt_api(): string { return rtrim((string)cfg('tiktok_api_base', 'https://open.tiktokapis.com'), '/'); }
function tt_redirect_uri(): string { return rtrim((string)cfg('app_url'), '/') . '/tt_callback.php'; }
const TT_SCOPES = 'user.info.basic,user.info.profile,video.publish,video.list';
const TT_PRIVACY = ['PUBLIC_TO_EVERYONE' => 'Everyone', 'MUTUAL_FOLLOW_FRIENDS' => 'Friends', 'FOLLOWER_OF_CREATOR' => 'Followers', 'SELF_ONLY' => 'Only me'];

function tt_auth_url(): string {
    session_resume();
    $_SESSION['tt_state'] = bin2hex(random_bytes(12));
    return rtrim((string)cfg('tiktok_auth_base', 'https://www.tiktok.com'), '/') . '/v2/auth/authorize/?' . http_build_query([
        'client_key' => cfg('tiktok_client_key'), 'scope' => TT_SCOPES, 'response_type' => 'code',
        'redirect_uri' => tt_redirect_uri(), 'state' => $_SESSION['tt_state'], 'disable_auto_auth' => 1,
    ]);
}
// TikTok's API answers with {data, error:{code,message}}; "ok" means success.
function tt_call(string $method, string $path, ?array $json, ?string $token, int $timeout = 60): array {
    $h = ['Content-Type: application/json; charset=UTF-8'];
    if ($token) $h[] = 'Authorization: Bearer ' . $token;
    $r = http_call($method, tt_api() . $path, $h, $json !== null ? json_encode($json ?: new stdClass(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null, false, $timeout);
    $j = $r['json'] ?? [];
    $code = (string)($j['error']['code'] ?? '');
    if ($r['code'] >= 200 && $r['code'] < 300 && ($code === '' || $code === 'ok')) return $j['data'] ?? [];
    $msg = (string)($j['error']['message'] ?? ($r['error'] ?: 'HTTP ' . $r['code']));
    $nice = match ($code) {
        'access_token_invalid', 'scope_not_authorized' => 'The TikTok connection expired or is missing a permission. Connect the TikTok account again in Settings.',
        'unaudited_client_can_only_post_to_private_accounts' => 'TikTok hasn\'t approved our app yet, so it can only post to private accounts (as "Only me"). Make the account private for testing, or wait for the audit.',
        'spam_risk_too_many_posts' => 'TikTok says this account has posted too many times today. Try again tomorrow.',
        'spam_risk_user_banned_from_posting' => 'TikTok has blocked this account from posting.',
        'reached_active_user_cap' => 'TikTok\'s daily limit for our app was reached. It resets within 24 hours.',
        'url_ownership_unverified' => 'TikTok needs app.thedifferencedigital.com verified in the TikTok developer app before it can take photos from it.',
        'privacy_level_option_mismatch' => 'That privacy option isn\'t allowed for this account.',
        default => '',
    };
    throw new RuntimeException($nice ?: 'TikTok: ' . $msg . ($code ? " ($code)" : ''));
}
function tt_token_request(array $form): array {
    $r = http_call('POST', tt_api() . '/v2/oauth/token/', ['Content-Type: application/x-www-form-urlencoded', 'Cache-Control: no-cache'],
        http_build_query($form + ['client_key' => cfg('tiktok_client_key'), 'client_secret' => cfg('tiktok_client_secret')]), false, 30);
    $j = $r['json'] ?? [];
    if (empty($j['access_token'])) throw new RuntimeException('TikTok did not connect: ' . ($j['error_description'] ?? $j['error'] ?? $j['message'] ?? ('HTTP ' . $r['code'])));
    return $j;
}
function tt_store_tokens(string $openId, array $j): void {
    q('UPDATE tiktok_accounts SET token = ?, expires_at = ?, refresh = ?, refresh_expires_at = ?, updated_at = NOW() WHERE open_id = ?',
        [seal((string)$j['access_token']), date('Y-m-d H:i:s', time() + (int)($j['expires_in'] ?? 86400) - 120), seal((string)$j['refresh_token']), date('Y-m-d H:i:s', time() + (int)($j['refresh_expires_in'] ?? 31536000)), $openId]);
}
function tt_connect(string $code, array $u): array {
    $j = tt_token_request(['code' => $code, 'grant_type' => 'authorization_code', 'redirect_uri' => tt_redirect_uri()]);
    $open = (string)($j['open_id'] ?? '');
    if ($open === '') throw new RuntimeException('TikTok did not say which account this is.');
    $info = [];
    try { $info = tt_call('GET', '/v2/user/info/?fields=open_id,display_name,username,avatar_url', null, (string)$j['access_token'])['user'] ?? []; } catch (Throwable $e) { /* name is optional */ }
    q('INSERT INTO tiktok_accounts (open_id, display_name, username, token, refresh, connected_by, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW())
       ON DUPLICATE KEY UPDATE display_name = VALUES(display_name), username = VALUES(username), connected_by = VALUES(connected_by), active = 1, updated_at = NOW()',
        [$open, mb_substr((string)($info['display_name'] ?? ''), 0, 120), mb_substr((string)($info['username'] ?? ''), 0, 120), '', '', $u['id']]);
    tt_store_tokens($open, $j);
    q('UPDATE tiktok_accounts SET creator_info = NULL WHERE open_id = ?', [$open]);
    return ['open_id' => $open, 'name' => (string)($info['display_name'] ?? $info['username'] ?? 'TikTok account')];
}
function tt_accounts(): array { return rows('SELECT * FROM tiktok_accounts WHERE active = 1 ORDER BY display_name'); }
function tt_account(string $openId): ?array { return row('SELECT * FROM tiktok_accounts WHERE open_id = ? AND active = 1', [$openId]); }
function tt_label(array $a): string { return ($a['display_name'] ?: 'TikTok') . ($a['username'] ? ' (@' . $a['username'] . ')' : ''); }
// A working key, renewed when it is about to run out (TikTok keys last 24 hours; the renewal key lasts a year).
function tt_token(array $a): string {
    if (strtotime((string)$a['expires_at']) > time() + 300) return unseal((string)$a['token']);
    $j = tt_token_request(['grant_type' => 'refresh_token', 'refresh_token' => unseal((string)$a['refresh'])]);
    tt_store_tokens((string)$a['open_id'], $j);
    return (string)$j['access_token'];
}
function tt_refresh_tokens(): void {
    foreach (rows('SELECT * FROM tiktok_accounts WHERE active = 1 AND expires_at < NOW() + INTERVAL 2 HOUR') as $a) {
        try { tt_token($a); }
        catch (Throwable $e) {
            error_log('[tt refresh] ' . $e->getMessage());
            if (strtotime((string)$a['refresh_expires_at']) < time() + 7 * 86400 && !$a['warned']) { alert_role('admin', 'The TikTok connection for ' . tt_label($a) . ' needs connecting again: ' . url('settings', ['tab' => 'integrations'])); q('UPDATE tiktok_accounts SET warned = 1 WHERE id = ?', [$a['id']]); }
        }
    }
}
// What this account may post: privacy choices and which interactions are off. TikTok asks apps to check this before each post.
function tt_creator_info(array $a, bool $fresh = false): array {
    $c = json_decode((string)(row('SELECT creator_info FROM tiktok_accounts WHERE id = ?', [$a['id']])['creator_info'] ?? ''), true);
    if (!$fresh && is_array($c) && ($c['_at'] ?? 0) > time() - 600) return $c;
    $c = tt_call('POST', '/v2/post/publish/creator_info/query/', [], tt_token($a), 12);
    $c['_at'] = time();
    q('UPDATE tiktok_accounts SET creator_info = ? WHERE id = ?', [json_encode($c), $a['id']]);
    return $c;
}

// Check the TikTok choices from the schedule form. TikTok requires the person to pick the privacy (no default) and
// shows a commercial-content disclosure; branded content can't be private.
function tt_options(array $a, array $in, bool $video): array {
    $ci = tt_creator_info($a);
    $allowed = (array)($ci['privacy_level_options'] ?? array_keys(TT_PRIVACY));
    $priv = (string)($in['privacy'] ?? '');
    if ($priv === '') throw new RuntimeException('Choose who can see the TikTok post.');
    if (!in_array($priv, $allowed, true)) throw new RuntimeException('That TikTok privacy option isn\'t allowed for this account.');
    $disclose = !empty($in['disclose']); $yours = !empty($in['your_brand']); $branded = !empty($in['branded']);
    if ($disclose && !$yours && !$branded) throw new RuntimeException('You turned on "Disclose commercial content": tick "Your brand", "Branded content" or both.');
    if ($branded && $priv === 'SELF_ONLY') throw new RuntimeException('Branded content can\'t be posted as "Only me" on TikTok. Choose another privacy option.');
    return [
        'privacy' => $priv, 'comments' => empty($ci['comment_disabled']) && !empty($in['comments']),
        'duet' => $video && empty($ci['duet_disabled']) && !empty($in['duet']), 'stitch' => $video && empty($ci['stitch_disabled']) && !empty($in['stitch']),
        'your_brand' => $disclose && $yours, 'branded' => $disclose && $branded,
    ];
}

// Start the post on TikTok (cron, at the chosen time). Video: we upload the file. Photos: TikTok fetches them from media.php.
function tt_start(array $p, array $a): string {
    $tok = tt_token($a);
    $media = json_decode((string)$p['media'], true) ?: [];
    $o = json_decode((string)$p['tt_options'], true) ?: [];
    $isVid = count($media) === 1 && $media[0]['video'];
    tt_creator_info($a, true); // TikTok asks apps to check this right before posting
    $info = ['title' => mb_substr((string)$p['caption'], 0, $isVid ? 2200 : 90), 'privacy_level' => $o['privacy'], 'disable_comment' => !$o['comments'],
        'brand_content_toggle' => !empty($o['branded']), 'brand_organic_toggle' => !empty($o['your_brand'])];
    if ($isVid) {
        $path = social_media_dir() . '/' . basename((string)$media[0]['file']); $size = filesize($path);
        $chunk = $size <= 64 * 1048576 ? $size : 10 * 1048576; $count = (int)max(1, floor($size / $chunk));
        $d = tt_call('POST', '/v2/post/publish/video/init/', ['post_info' => $info + ['disable_duet' => !$o['duet'], 'disable_stitch' => !$o['stitch']],
            'source_info' => ['source' => 'FILE_UPLOAD', 'video_size' => $size, 'chunk_size' => $chunk, 'total_chunk_count' => $count]], $tok);
        $up = (string)($d['upload_url'] ?? ''); $pid = (string)($d['publish_id'] ?? '');
        if ($up === '' || $pid === '') throw new RuntimeException('TikTok did not give an upload address.');
        $fh = fopen($path, 'rb');
        for ($i = 0; $i < $count; $i++) {
            $start = $i * $chunk; $len = $i === $count - 1 ? $size - $start : $chunk;
            fseek($fh, $start); $bytes = fread($fh, $len);
            $r = http_call('PUT', $up, ['Content-Type: video/mp4', 'Content-Length: ' . $len, 'Content-Range: bytes ' . $start . '-' . ($start + $len - 1) . '/' . $size], $bytes, false, 600);
            if ($r['code'] < 200 || $r['code'] >= 300) { fclose($fh); throw new RuntimeException('Uploading the video to TikTok failed (' . ($r['code'] ?: $r['error']) . ').'); }
        }
        fclose($fh);
        return $pid;
    }
    $urls = []; foreach ($media as $i => $m) $urls[] = social_media_url((string)$p['media_token'], $i);
    $d = tt_call('POST', '/v2/post/publish/content/init/', ['post_info' => $info + ['description' => mb_substr((string)$p['caption'], 0, 4000), 'auto_add_music' => true],
        'source_info' => ['source' => 'PULL_FROM_URL', 'photo_cover_index' => 0, 'photo_images' => $urls], 'post_mode' => 'DIRECT_POST', 'media_type' => 'PHOTO'], $tok);
    $pid = (string)($d['publish_id'] ?? '');
    if ($pid === '') throw new RuntimeException('TikTok did not confirm the post.');
    return $pid;
}
// null = still working; otherwise [post id or '', link]
function tt_check(array $p, array $a): ?array {
    $d = tt_call('POST', '/v2/post/publish/status/fetch/', ['publish_id' => $p['container_id']], tt_token($a), 30);
    $s = (string)($d['status'] ?? '');
    if ($s === 'FAILED') throw new RuntimeException('TikTok could not post it: ' . ($d['fail_reason'] ?? 'unknown reason'));
    if ($s !== 'PUBLISH_COMPLETE') return null;
    $vid = (string)(($d['publicaly_available_post_id'] ?? $d['publicly_available_post_id'] ?? [])[0] ?? '');
    $link = $vid !== '' && $a['username'] ? 'https://www.tiktok.com/@' . $a['username'] . '/video/' . $vid : ($a['username'] ? 'https://www.tiktok.com/@' . $a['username'] : null);
    return [$vid, $link];
}
function tt_post_metrics(array $p): array {
    $a = tt_account((string)$p['ig_id']); if (!$a) throw new RuntimeException('The TikTok account is no longer connected.');
    if (!$p['result_id']) throw new RuntimeException('TikTok shows numbers only for public posts.');
    $d = tt_call('POST', '/v2/video/query/?fields=id,view_count,like_count,comment_count,share_count', ['filters' => ['video_ids' => [(string)$p['result_id']]]], tt_token($a), 30);
    $v = $d['videos'][0] ?? null; if (!$v) throw new RuntimeException('TikTok gave no numbers for this post yet.');
    return ['views' => (int)($v['view_count'] ?? 0), 'likes' => (int)($v['like_count'] ?? 0), 'comments' => (int)($v['comment_count'] ?? 0), 'shares' => (int)($v['share_count'] ?? 0)];
}
