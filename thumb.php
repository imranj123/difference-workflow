<?php
declare(strict_types=1);
// Small preview of an artwork file for the board cards. Made once (from Google Drive's own thumbnail,
// or by shrinking the image), then kept on the server so the board loads quickly.
require __DIR__ . '/lib/bootstrap.php';

$f = row('SELECT * FROM task_files WHERE id = ?', [(int)($_GET['id'] ?? 0)]);
$u = me();
session_write_close();
$t = $f ? task_get((int)$f['task_id']) : null;
if (!$f || !$u || !$t || $u['role'] === 'client' || !can_see_task($u, $t) || $f['kind'] !== 'art') { http_response_code(404); exit; }

$dir = APP_ROOT . '/storage/thumbs';
if (!is_dir($dir)) @mkdir($dir, 0750, true);
$path = $dir . '/' . (int)$f['id'] . '.jpg';
$miss = $dir . '/' . (int)$f['id'] . '.none';

$send = function (string $p): void {
    $etag = '"' . filemtime($p) . '-' . filesize($p) . '"';
    header('Cache-Control: private, max-age=2592000');
    header('ETag: ' . $etag);
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); exit; }
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . filesize($p));
    header('X-Content-Type-Options: nosniff');
    readfile($p);
    exit;
};
if (is_file($path)) $send($path);
// No preview possible last time: try again after an hour (videos get a Drive preview a little after upload).
if (is_file($miss) && filemtime($miss) > time() - 3600) { http_response_code(404); exit; }

// Shrink any image bytes to a 480 px wide JPEG.
$shrink = function (string $bytes) use ($path): bool {
    if (!function_exists('imagecreatefromstring')) return false;
    $im = @imagecreatefromstring($bytes);
    if (!$im) return false;
    $w = imagesx($im); $h = imagesy($im);
    $nw = min(480, $w); $nh = max(1, (int)round($h * $nw / max(1, $w)));
    if ($nh > 900) { $nh = 900; $nw = max(1, (int)round($w * $nh / max(1, $h))); }
    $out = imagecreatetruecolor($nw, $nh);
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresampled($out, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $ok = imagejpeg($out, $path . '.tmp', 78) && rename($path . '.tmp', $path);
    imagedestroy($im); imagedestroy($out);
    return $ok;
};

$done = false;
try {
    $mime = (string)$f['mime'];
    if (str_starts_with((string)$f['drive_file_id'], 'local:')) {
        $lp = APP_ROOT . '/storage/voice/' . basename(substr((string)$f['drive_file_id'], 6));
        if (str_starts_with($mime, 'image/') && is_file($lp) && filesize($lp) < 20000000) $done = $shrink((string)file_get_contents($lp));
    } elseif (drive_connected()) {
        $r = drive_api('GET', 'files/' . rawurlencode((string)$f['drive_file_id']), null, ['fields' => 'thumbnailLink,size,mimeType']);
        $link = (string)($r['json']['thumbnailLink'] ?? '');
        if ($link !== '') {
            $link = preg_replace('/=s\d+$/', '=s640', $link);
            $th = http_call('GET', $link, ['Authorization: Bearer ' . drive_token()], null, false, 20);
            if ($th['code'] === 200 && $th['body'] !== '') $done = $shrink($th['body']);
        }
        // No Drive thumbnail yet (new upload): shrink the image itself if it isn't huge.
        if (!$done && str_starts_with($mime, 'image/') && (int)($r['json']['size'] ?? $f['size']) < 20000000) {
            $tmp = tempnam(sys_get_temp_dir(), 'th');
            try { drive_download_to((string)$f['drive_file_id'], $tmp); $done = $shrink((string)file_get_contents($tmp)); } finally { @unlink($tmp); }
        }
    }
} catch (Throwable $e) {
    error_log('[thumb] ' . $e->getMessage());
}
if ($done) $send($path);
@touch($miss);
http_response_code(404);
