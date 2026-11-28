<?php
declare(strict_types=1);

// Email with attachments. Uses the SMTP account saved in Settings > Email; without one it falls back to PHP mail().
function mail_settings(): array {
    return [
        'host' => (string)setting('smtp_host', ''), 'port' => (int)setting('smtp_port', '465'),
        'secure' => (string)setting('smtp_secure', 'ssl'), 'user' => (string)setting('smtp_user', ''), 'pass' => (string)setting('smtp_pass', ''),
        'from' => (string)setting('mail_from', ''), 'from_name' => (string)setting('mail_from_name', 'The Difference Digital'),
    ];
}
function mail_ready(): bool { $m = mail_settings(); return $m['host'] !== '' && $m['from'] !== ''; }

function send_mail(string $to, string $subject, string $html, array $attachments = [], ?string $replyTo = null): void {
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) throw new RuntimeException("$to is not a valid email address.");
    $m = mail_settings();
    $from = $m['from'] ?: ('no-reply@' . (parse_url((string)cfg('app_url'), PHP_URL_HOST) ?: 'localhost'));
    $enc = fn(string $s) => preg_match('/[^\x20-\x7E]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
    $b = 'b' . bin2hex(random_bytes(12)); $alt = 'a' . bin2hex(random_bytes(12));
    $text = html_entity_decode(strip_tags(str_replace(['<br>', '</p>'], ["\n", "\n\n"], $html)), ENT_QUOTES, 'UTF-8');
    $headers = [
        'Date: ' . date('r'), 'From: ' . $enc($m['from_name']) . " <$from>", "To: <$to>", 'Subject: ' . $enc($subject),
        'Message-ID: <' . bin2hex(random_bytes(10)) . '@' . (explode('@', $from)[1] ?? 'localhost') . '>', 'MIME-Version: 1.0',
    ];
    if ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $headers[] = "Reply-To: <$replyTo>";
    $body = "--$b\r\nContent-Type: multipart/alternative; boundary=\"$alt\"\r\n\r\n"
        . "--$alt\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode(trim($text))) . "\r\n"
        . "--$alt\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode('<!doctype html><html><body style="font-family:Arial,sans-serif;font-size:14px;color:#111">' . $html . '</body></html>')) . "\r\n--$alt--\r\n";
    foreach ($attachments as $a) {
        $fn = str_replace(['"', "\r", "\n"], '', $a['name']);
        $body .= "--$b\r\nContent-Type: {$a['type']}; name=\"$fn\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"$fn\"\r\n\r\n" . chunk_split(base64_encode($a['data'])) . "\r\n";
    }
    $body .= "--$b--\r\n";
    $ctype = "Content-Type: multipart/mixed; boundary=\"$b\"";

    if ($m['host'] === '') {
        $hs = array_values(array_filter($headers, fn($h) => !str_starts_with($h, 'To:') && !str_starts_with($h, 'Subject:')));
        if (!@mail($to, $enc($subject), $body, implode("\r\n", array_merge($hs, [$ctype])), '-f' . $from)) throw new RuntimeException('The server could not send email. Add your email account in Settings > Email.');
        return;
    }
    smtp_send($m, $from, $to, implode("\r\n", array_merge($headers, [$ctype])) . "\r\n\r\n" . $body);
}

function smtp_send(array $m, string $from, string $to, string $data): void {
    $host = ($m['secure'] === 'ssl' ? 'ssl://' : 'tcp://') . $m['host'] . ':' . ($m['port'] ?: 465);
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true, 'peer_name' => $m['host']]]);
    $s = @stream_socket_client($host, $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $ctx);
    if (!$s) throw new RuntimeException("Could not connect to the mail server ({$m['host']}): $errstr");
    stream_set_timeout($s, 30);
    $read = function () use ($s): array {
        $all = ''; $code = 0;
        while (($line = fgets($s, 1024)) !== false) { $all .= $line; $code = (int)substr($line, 0, 3); if (strlen($line) < 4 || $line[3] !== '-') break; }
        return [$code, trim($all)];
    };
    $cmd = function (string $c, array $ok, string $step = '') use ($s, $read): string {
        if ($c !== '') fwrite($s, $c . "\r\n");
        [$code, $msg] = $read();
        if (!in_array($code, $ok, true)) throw new RuntimeException('Mail server said: ' . ($msg ?: 'no reply') . ($step ? " ($step)" : ''));
        return $msg;
    };
    try {
        $cmd('', [220]);
        $me = parse_url((string)cfg('app_url'), PHP_URL_HOST) ?: 'localhost';
        $ehlo = $cmd("EHLO $me", [250]);
        if ($m['secure'] === 'tls') {
            $cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) throw new RuntimeException('Could not start a secure connection with the mail server.');
            $ehlo = $cmd("EHLO $me", [250]);
        }
        if ($m['user'] !== '') {
            $cmd('AUTH LOGIN', [334], 'login'); $cmd(base64_encode($m['user']), [334], 'login'); $cmd(base64_encode($m['pass']), [235], 'login: check the email username and password');
        }
        $cmd("MAIL FROM:<$from>", [250], 'sender'); $cmd("RCPT TO:<$to>", [250, 251], "recipient $to"); $cmd('DATA', [354]);
        fwrite($s, preg_replace('/^\./m', '..', $data) . "\r\n.\r\n");
        $cmd('', [250]);
        fwrite($s, "QUIT\r\n");
    } finally { fclose($s); }
}
