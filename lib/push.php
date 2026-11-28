<?php
declare(strict_types=1);

// Phone notifications (Web Push). Works with the app added to the home screen on Android and iPhone (iOS 16.4+),
// and in desktop browsers. Uses only PHP's built-in OpenSSL: no extra libraries needed on the hosting.

function b64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function b64u_dec(string $s): string { return (string)base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4)); }

// The app's own key pair, created once and kept in settings.
function vapid_keys(): array {
    $priv = setting('vapid_private');
    $pub = setting('vapid_public');
    if ($priv && $pub) return [$priv, $pub];
    $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    if (!$key) throw new RuntimeException('This server can\'t create notification keys (OpenSSL with EC support is needed).');
    openssl_pkey_export($key, $pem);
    $d = openssl_pkey_get_details($key)['ec'];
    $pub = b64u("\x04" . str_pad($d['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['y'], 32, "\0", STR_PAD_LEFT));
    set_setting('vapid_private', $pem);
    set_setting('vapid_public', $pub);
    return [$pem, $pub];
}
function push_supported(): bool {
    return function_exists('openssl_pkey_derive') && function_exists('hash_hkdf') && in_array('aes-128-gcm', openssl_get_cipher_methods(), true);
}

function p256_public_pem(string $raw65): string {
    $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $raw65;
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

// openssl_sign gives a DER signature; JWT ES256 needs the raw 64-byte r||s.
function der_to_raw_sig(string $der): string {
    $pos = 2;
    if (ord($der[1]) & 0x80) $pos += ord($der[1]) & 0x7f;
    $out = '';
    for ($i = 0; $i < 2; $i++) {
        $pos++; // 0x02
        $len = ord($der[$pos++]);
        $int = substr($der, $pos, $len);
        $pos += $len;
        $out .= str_pad(ltrim($int, "\0"), 32, "\0", STR_PAD_LEFT);
    }
    return $out;
}

function vapid_header(string $endpoint): string {
    [$pem, $pub] = vapid_keys();
    $p = parse_url($endpoint);
    $aud = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    $sub = 'mailto:' . (setting('google_email') ?: 'admin@' . (parse_url((string)cfg('app_url'), PHP_URL_HOST) ?: 'example.com'));
    $data = b64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])) . '.' . b64u(json_encode(['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => $sub]));
    openssl_sign($data, $sig, $pem, OPENSSL_ALGO_SHA256);
    return 'vapid t=' . $data . '.' . b64u(der_to_raw_sig($sig)) . ', k=' . $pub;
}

// RFC 8291 message encryption (aes128gcm).
function push_encrypt(string $payload, string $uaPub, string $auth): string {
    $local = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    $d = openssl_pkey_get_details($local)['ec'];
    $asPub = "\x04" . str_pad($d['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['y'], 32, "\0", STR_PAD_LEFT);
    $shared = openssl_pkey_derive(openssl_pkey_get_public(p256_public_pem($uaPub)), $local, 32);
    if ($shared === false) throw new RuntimeException('Could not prepare the notification.');
    $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0" . $uaPub . $asPub, $auth);
    $salt = random_bytes(16);
    $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
    $cipher = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
    return $salt . pack('N', 4096) . chr(65) . $asPub . $cipher . $tag;
}

// Send one notification to every phone/browser this person turned notifications on for.
function push_user(int $userId, string $title, string $body, string $url = '', bool $urgent = false, ?array &$results = null): int {
    $results = [];
    if (!push_supported()) return 0;
    $subs = rows('SELECT * FROM push_subs WHERE user_id = ?', [$userId]);
    $sent = 0;
    $payload = json_encode(['title' => mb_substr($title, 0, 80), 'body' => mb_substr($body, 0, 300), 'url' => $url, 'urgent' => $urgent, 'tag' => $url ? md5($url) : null], JSON_UNESCAPED_UNICODE);
    foreach ($subs as $s) {
        try {
            $body64 = push_encrypt($payload, b64u_dec($s['p256dh']), b64u_dec($s['auth']));
            $r = http_call('POST', $s['endpoint'], [
                'Authorization: ' . vapid_header($s['endpoint']),
                'Content-Encoding: aes128gcm',
                'Content-Type: application/octet-stream',
                'TTL: 86400',
                'Urgency: ' . ($urgent ? 'high' : 'normal'),
            ], $body64, false, 15);
            $ok = $r['code'] >= 200 && $r['code'] < 300;
            $err = $ok ? null : mb_substr(trim(($r['error'] ?? '') . ' ' . strip_tags((string)$r['body'])), 0, 250);
            $results[] = ['device' => $s['device'] ?: 'Browser', 'ok' => $ok, 'code' => $r['code'], 'error' => $err];
            if ($ok) { $sent++; q('UPDATE push_subs SET last_ok = NOW(), last_try = NOW(), last_code = ?, last_error = NULL WHERE id = ?', [$r['code'], $s['id']]); }
            elseif (in_array($r['code'], [404, 410], true)) q('DELETE FROM push_subs WHERE id = ?', [$s['id']]); // phone unsubscribed or app removed
            else { q('UPDATE push_subs SET last_try = NOW(), last_code = ?, last_error = ? WHERE id = ?', [$r['code'], $err, $s['id']]); error_log('[workflow push] ' . $r['code'] . ' ' . $err); }
        } catch (Throwable $e) {
            $results[] = ['device' => $s['device'] ?: 'Browser', 'ok' => false, 'code' => 0, 'error' => $e->getMessage()];
            q('UPDATE push_subs SET last_try = NOW(), last_code = 0, last_error = ? WHERE id = ?', [mb_substr($e->getMessage(), 0, 250), $s['id']]);
            error_log('[workflow push] ' . $e->getMessage());
        }
    }
    return $sent;
}
