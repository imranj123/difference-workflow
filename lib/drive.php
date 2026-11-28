<?php
declare(strict_types=1);

// Google Drive storage. Files live in the agency's Drive; the app keeps only file IDs.

function drive_base(): string { return rtrim((string)cfg('google_api_base', 'https://www.googleapis.com'), '/'); }
function drive_configured(): bool { return cfg('google_client_id') !== '' && cfg('google_client_secret') !== ''; }
function drive_connected(): bool { return drive_configured() && setting('google_refresh_token') !== null; }
function drive_redirect_uri(): string { return rtrim((string)cfg('app_url'), '/') . '/google_callback.php'; }
function drive_scope(): string { return 'https://www.googleapis.com/auth/' . (cfg('google_scope') === 'drive' ? 'drive' : 'drive.file'); }

function drive_auth_url(): string {
    $_SESSION['g_state'] = bin2hex(random_bytes(12));
    return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
        'client_id' => cfg('google_client_id'),
        'redirect_uri' => drive_redirect_uri(),
        'response_type' => 'code',
        'scope' => drive_scope() . ' openid email',
        'access_type' => 'offline',
        'prompt' => 'consent',
        'state' => $_SESSION['g_state'],
    ]);
}

function http_call(string $method, string $url, array $headers = [], $body = null, bool $wantHeaders = false, int $timeout = 60): array {
    session_pause(); // don't make the person's other tabs wait while we talk to another service
    $ch = curl_init($url);
    $respHeaders = [];
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HEADERFUNCTION => function ($c, $line) use (&$respHeaders) {
            $p = explode(':', $line, 2);
            if (count($p) === 2) $respHeaders[strtolower(trim($p[0]))] = trim($p[1]);
            return strlen($line);
        },
    ]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    $t0 = microtime(true);
    $out = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    $GLOBALS['dw_http'][] = [$method . ' ' . (parse_url($url, PHP_URL_HOST) ?: '?') . preg_replace('#\?.*$#', '', (string)parse_url($url, PHP_URL_PATH)), microtime(true) - $t0, $err ? mb_substr($err, 0, 80) : ($code >= 400 ? 'HTTP ' . $code : '')];
    curl_close($ch);
    return ['code' => $code, 'body' => $out === false ? '' : $out, 'json' => json_decode((string)$out, true), 'headers' => $respHeaders, 'error' => $err];
}

function drive_exchange_code(string $code): void {
    $r = http_call('POST', 'https://oauth2.googleapis.com/token', ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
        'code' => $code, 'client_id' => cfg('google_client_id'), 'client_secret' => cfg('google_client_secret'),
        'redirect_uri' => drive_redirect_uri(), 'grant_type' => 'authorization_code',
    ]));
    if ($r['code'] !== 200 || empty($r['json']['refresh_token'])) throw new RuntimeException('Google did not return a refresh token: ' . substr($r['body'], 0, 300));
    set_setting('google_refresh_token', $r['json']['refresh_token']);
    set_setting('google_access_token', $r['json']['access_token']);
    set_setting('google_token_expires', (string)(time() + (int)$r['json']['expires_in'] - 60));
    if (!empty($r['json']['id_token'])) {
        $parts = explode('.', $r['json']['id_token']);
        $claims = json_decode(base64_decode(strtr($parts[1] ?? '', '-_', '+/')), true);
        if (!empty($claims['email'])) set_setting('google_email', $claims['email']);
    }
}

function drive_token(): string {
    $exp = (int)setting('google_token_expires', '0');
    $tok = setting('google_access_token');
    if ($tok && $exp > time()) return $tok;
    $rt = setting('google_refresh_token');
    if (!$rt) throw new RuntimeException('Google Drive is not connected. An admin can connect it in Settings.');
    $r = http_call('POST', 'https://oauth2.googleapis.com/token', ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
        'client_id' => cfg('google_client_id'), 'client_secret' => cfg('google_client_secret'),
        'refresh_token' => $rt, 'grant_type' => 'refresh_token',
    ]), false, 20);
    if ($r['code'] !== 200) throw new RuntimeException('Google Drive sign-in expired. An admin needs to reconnect Drive in Settings.');
    set_setting('google_access_token', $r['json']['access_token']);
    set_setting('google_token_expires', (string)(time() + (int)$r['json']['expires_in'] - 60));
    return $r['json']['access_token'];
}

function drive_api(string $method, string $path, ?array $json = null, array $query = []): array {
    $query['supportsAllDrives'] = 'true';
    $url = drive_base() . '/drive/v3/' . $path . '?' . http_build_query($query);
    $h = ['Authorization: Bearer ' . drive_token()];
    if ($json !== null) $h[] = 'Content-Type: application/json';
    return http_call($method, $url, $h, $json !== null ? json_encode($json === [] ? new stdClass() : $json) : null);
}

function drive_create_folder(string $name, ?string $parent): string {
    $meta = ['name' => $name, 'mimeType' => 'application/vnd.google-apps.folder'];
    if ($parent) $meta['parents'] = [$parent];
    $r = drive_api('POST', 'files', $meta, ['fields' => 'id']);
    if ($r['code'] !== 200) throw new RuntimeException('Could not create a Drive folder: ' . substr($r['body'], 0, 300));
    return $r['json']['id'];
}

function drive_root_folder(): string {
    $id = setting('drive_root_folder');
    if ($id) return $id;
    $parent = setting('drive_parent_folder') ?: null;
    $id = drive_create_folder((string)cfg('app_name', 'Difference Workflow'), $parent);
    set_setting('drive_root_folder', $id);
    return $id;
}

function clean_name(string $s): string { return trim(preg_replace('/[\\\\\/:*?"<>|]+/', '-', $s)) ?: 'Untitled'; }

function drive_task_folder(array $task): string {
    if ($task['drive_folder_id']) return $task['drive_folder_id'];
    $brand = row('SELECT * FROM brands WHERE id = ?', [$task['brand_id']]);
    if (!$brand['drive_folder_id']) {
        $bid = drive_create_folder(clean_name($brand['name']), drive_root_folder());
        q('UPDATE brands SET drive_folder_id = ? WHERE id = ?', [$bid, $brand['id']]);
        $brand['drive_folder_id'] = $bid;
    }
    $fid = drive_create_folder(clean_name('#' . $task['id'] . ' ' . $task['title']), $brand['drive_folder_id']);
    q('UPDATE tasks SET drive_folder_id = ? WHERE id = ?', [$fid, $task['id']]);
    return $fid;
}

// Sub-folders inside a post's folder: References and Print.
function drive_sub_folder(array $task, string $kind): string {
    $col = $kind === 'print' ? 'print_folder_id' : 'ref_folder_id';
    $cur = val("SELECT $col FROM tasks WHERE id = ?", [$task['id']]);
    if ($cur) return (string)$cur;
    $id = drive_create_folder($kind === 'print' ? 'Print' : 'References', drive_task_folder($task));
    q("UPDATE tasks SET $col = ? WHERE id = ?", [$id, $task['id']]);
    return $id;
}
function drive_folder_for(array $task, string $kind): string {
    return in_array($kind, ['ref', 'print'], true) ? drive_sub_folder($task, $kind) : drive_task_folder($task);
}

// Let anyone with the link view a file (used for print files sent to the client). Returns false if Drive refuses,
// for example when the company's Google settings block link sharing.
function drive_share_anyone(string $fileId): bool {
    $r = drive_api('POST', 'files/' . rawurlencode($fileId) . '/permissions', ['role' => 'reader', 'type' => 'anyone'], ['fields' => 'id']);
    return $r['code'] === 200;
}

// Client video previews: the browser downloads the whole video first (with a progress bar), then it plays
// without stopping to buffer. If the download fails it falls back to normal streaming.
function video_player_html(array $f, string $src): string {
    $mb = (int)$f['size'] > 0 ? number_format((int)$f['size'] / 1048576, 1) . ' MB' : '';
    return '<div class="vload" data-full-video="' . h($src) . '" data-size="' . (int)$f['size'] . '">'
        . '<video controls playsinline preload="none"></video>'
        . '<div class="vload-bar" role="status" aria-live="polite"><span class="vload-t">Loading the video' . ($mb ? ' (' . $mb . ')' : '') . '…</span><span class="vload-track"><i></i></span>'
        . '<button type="button" class="link vload-now">Play now while it loads</button></div></div>';
}

function upload_name(array $task, string $original, string $kind = 'art'): string {
    if ($kind === 'ref' || $kind === 'voice') return clean_name($original);
    if ($kind === 'print') return 'PRINT v' . $task['version'] . ' - ' . clean_name($original);
    $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    $base = clean_name(pathinfo($original, PATHINFO_FILENAME));
    return 'v' . $task['version'] . ' - ' . $base . ($ext ? '.' . $ext : '');
}

// Same as below, for any folder (used by content calendars).
function drive_start_upload_to(string $folder, string $name, string $mime, int $size): string {
    $origin = preg_replace('#^(https?://[^/]+).*$#', '$1', (string)cfg('app_url'));
    $r = http_call('POST', drive_base() . '/upload/drive/v3/files?uploadType=resumable&supportsAllDrives=true&fields=id,name,mimeType,size,parents', [
        'Authorization: Bearer ' . drive_token(), 'Content-Type: application/json; charset=UTF-8',
        'X-Upload-Content-Type: ' . ($mime ?: 'application/octet-stream'), 'X-Upload-Content-Length: ' . $size, 'Origin: ' . $origin,
    ], json_encode(['name' => $name, 'parents' => [$folder]]));
    if ($r['code'] !== 200 || empty($r['headers']['location'])) throw new RuntimeException('Drive refused the upload: ' . substr($r['body'], 0, 300));
    return $r['headers']['location'];
}
function drive_upload_to(string $folder, string $path, string $name, string $mime): array {
    $boundary = 'dw' . bin2hex(random_bytes(8));
    $meta = json_encode(['name' => $name, 'parents' => [$folder]]);
    $body = "--$boundary\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n$meta\r\n--$boundary\r\nContent-Type: " . ($mime ?: 'application/octet-stream') . "\r\n\r\n" . file_get_contents($path) . "\r\n--$boundary--";
    $r = http_call('POST', drive_base() . '/upload/drive/v3/files?uploadType=multipart&supportsAllDrives=true&fields=id,name,mimeType,size,parents', [
        'Authorization: Bearer ' . drive_token(), 'Content-Type: multipart/related; boundary=' . $boundary,
    ], $body);
    if ($r['code'] !== 200) throw new RuntimeException('Drive upload failed: ' . substr($r['body'], 0, 300));
    return $r['json'];
}

// Start a resumable upload; the browser then sends the file straight to Google.
function drive_start_upload(array $task, string $name, string $mime, int $size, string $kind = 'art'): string {
    $folder = drive_folder_for($task, $kind);
    $origin = preg_replace('#^(https?://[^/]+).*$#', '$1', (string)cfg('app_url'));
    $url = drive_base() . '/upload/drive/v3/files?uploadType=resumable&supportsAllDrives=true&fields=id,name,mimeType,size,parents';
    $r = http_call('POST', $url, [
        'Authorization: Bearer ' . drive_token(),
        'Content-Type: application/json; charset=UTF-8',
        'X-Upload-Content-Type: ' . ($mime ?: 'application/octet-stream'),
        'X-Upload-Content-Length: ' . $size,
        'Origin: ' . $origin,
    ], json_encode(['name' => upload_name($task, $name, $kind), 'parents' => [$folder]]));
    if ($r['code'] !== 200 || empty($r['headers']['location'])) throw new RuntimeException('Drive refused the upload: ' . substr($r['body'], 0, 300));
    return $r['headers']['location'];
}

// Fallback: send the file through this server (used if the browser can't reach Google directly).
function drive_upload_via_server(array $task, string $path, string $name, string $mime, string $kind = 'art'): array {
    $folder = drive_folder_for($task, $kind);
    $boundary = 'dw' . bin2hex(random_bytes(8));
    $meta = json_encode(['name' => upload_name($task, $name, $kind), 'parents' => [$folder]]);
    $body = "--$boundary\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n$meta\r\n--$boundary\r\nContent-Type: " . ($mime ?: 'application/octet-stream') . "\r\n\r\n" . file_get_contents($path) . "\r\n--$boundary--";
    $r = http_call('POST', drive_base() . '/upload/drive/v3/files?uploadType=multipart&supportsAllDrives=true&fields=id,name,mimeType,size,parents', [
        'Authorization: Bearer ' . drive_token(), 'Content-Type: multipart/related; boundary=' . $boundary,
    ], $body);
    if ($r['code'] !== 200) throw new RuntimeException('Drive upload failed: ' . substr($r['body'], 0, 300));
    return $r['json'];
}

// Move a file the app uploaded to the Drive bin (it can be restored from there for 30 days).
function drive_trash(string $fileId): bool {
    $r = drive_api('PATCH', 'files/' . rawurlencode($fileId), ['trashed' => true], ['fields' => 'id']);
    return $r['code'] === 200;
}

// Move a file into another folder (the file keeps its ID, so the app still finds it), optionally renaming it.
function drive_move(string $fileId, string $toFolder, ?string $newName = null): bool {
    $meta = drive_file_meta($fileId);
    if (!$meta) return false;
    $q = ['addParents' => $toFolder, 'fields' => 'id,parents'];
    $from = array_values(array_diff($meta['parents'] ?? [], [$toFolder]));
    if ($from) $q['removeParents'] = implode(',', $from);
    $r = drive_api('PATCH', 'files/' . rawurlencode($fileId), $newName !== null ? ['name' => $newName] : [], $q);
    return $r['code'] === 200;
}
function drive_rename(string $fileId, string $name): bool {
    return drive_api('PATCH', 'files/' . rawurlencode($fileId), ['name' => $name], ['fields' => 'id'])['code'] === 200;
}

function drive_file_meta(string $fileId): ?array {
    $r = drive_api('GET', 'files/' . rawurlencode($fileId), null, ['fields' => 'id,name,mimeType,size,parents,webViewLink']);
    return $r['code'] === 200 ? $r['json'] : null;
}

function drive_stream(string $fileId, string $mime, string $name): void {
    $tok = drive_token();
    $h = ['Authorization: Bearer ' . $tok];
    session_pause();
    // Send each piece straight on to the viewer instead of letting PHP or the server hold it back
    while (ob_get_level()) ob_end_clean();
    @ini_set('zlib.output_compression', '0');
    if (function_exists('apache_setenv')) @apache_setenv('no-gzip', '1');
    header('X-Accel-Buffering: no');
    $range = (string)($_SERVER['HTTP_RANGE'] ?? '');
    if (preg_match('/^bytes=\d*-\d*$/', $range)) $h[] = 'Range: ' . $range; // lets phones seek in audio and video
    $sent = false;
    $ch = curl_init(drive_base() . '/drive/v3/files/' . rawurlencode($fileId) . '?alt=media&supportsAllDrives=true');
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => $h,
        CURLOPT_HEADERFUNCTION => function ($c, $line) {
            if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m)) http_response_code((int)$m[1] === 206 ? 206 : ((int)$m[1] >= 400 ? 502 : 200));
            elseif (preg_match('/^(content-length|content-range|accept-ranges):\s*(.+)$/i', trim($line), $m)) header($m[1] . ': ' . $m[2]);
            return strlen($line);
        },
        CURLOPT_WRITEFUNCTION => function ($c, $data) use (&$sent, $mime, $name) {
            if (!$sent) {
                header('Content-Type: ' . ($mime ?: 'application/octet-stream'));
                header('Content-Disposition: ' . (isset($_GET['dl']) ? 'attachment' : 'inline') . '; filename="' . str_replace('"', '', $name) . '"');
                header('Cache-Control: private, max-age=3600');
                header('X-Content-Type-Options: nosniff');
                $sent = true;
            }
            echo $data; flush(); return strlen($data);
        },
        CURLOPT_TIMEOUT => 300,
        CURLOPT_CONNECTTIMEOUT => 10,
        // Give up on a stalled download (under 1 KB/s for 20 s) instead of holding a server slot for minutes
        CURLOPT_LOW_SPEED_LIMIT => 1024, CURLOPT_LOW_SPEED_TIME => 20,
    ]);
    $t0 = microtime(true);
    curl_exec($ch);
    $GLOBALS['dw_http'][] = ['GET Drive file', microtime(true) - $t0, curl_error($ch) ? mb_substr(curl_error($ch), 0, 80) : ''];
    curl_close($ch);
}

// Save a Drive file to a local path (used to pass approved artwork on to PostZen).
function drive_download_to(string $fileId, string $path): void {
    session_pause();
    $fh = fopen($path, 'wb');
    $ch = curl_init(drive_base() . '/drive/v3/files/' . rawurlencode($fileId) . '?alt=media&supportsAllDrives=true');
    curl_setopt_array($ch, [CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . drive_token()], CURLOPT_FILE => $fh, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 900]);
    curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch); fclose($fh);
    if ($code !== 200) throw new RuntimeException('Could not get the file from Google Drive (' . ($code ?: $err) . ').');
}

// Files kept on this server (voice notes recorded before Drive was connected).
function local_stream(string $path, string $mime, string $name): void {
    if (!is_file($path)) { http_response_code(404); exit('Not found'); }
    $size = filesize($path); $start = 0; $end = $size - 1;
    header('Content-Type: ' . ($mime ?: 'application/octet-stream'));
    header('Content-Disposition: ' . (isset($_GET['dl']) ? 'attachment' : 'inline') . '; filename="' . str_replace('"', '', $name) . '"');
    header('Accept-Ranges: bytes');
    header('Cache-Control: private, max-age=3600');
    header('X-Content-Type-Options: nosniff');
    if (preg_match('/^bytes=(\d*)-(\d*)$/', (string)($_SERVER['HTTP_RANGE'] ?? ''), $m)) {
        if ($m[1] === '' && $m[2] !== '') { $start = max(0, $size - (int)$m[2]); }
        else { $start = (int)$m[1]; if ($m[2] !== '') $end = min($end, (int)$m[2]); }
        if ($start > $end) { http_response_code(416); header("Content-Range: bytes */$size"); exit; }
        http_response_code(206);
        header("Content-Range: bytes $start-$end/$size");
    }
    header('Content-Length: ' . ($end - $start + 1));
    $fp = fopen($path, 'rb'); fseek($fp, $start); $left = $end - $start + 1;
    while ($left > 0 && !feof($fp)) { $chunk = fread($fp, min(65536, $left)); echo $chunk; $left -= strlen($chunk); flush(); }
    fclose($fp);
}

function drive_folder_link(?string $id): ?string { return $id ? 'https://drive.google.com/drive/folders/' . $id : null; }
function drive_file_link(?string $id): ?string { return $id ? 'https://drive.google.com/file/d/' . $id . '/view' : null; }
