<?php
declare(strict_types=1);

// WhatsApp Cloud API alerts. Every alert is logged; if WhatsApp is off, it's logged as "skipped".

function wa_enabled(): bool {
    return (bool)cfg('whatsapp_enabled') && cfg('whatsapp_token') !== '' && cfg('whatsapp_phone_number_id') !== '';
}

function wa_phone(?string $p): ?string {
    $d = preg_replace('/\D+/', '', (string)$p);
    if ($d === '') return null;
    if (str_starts_with($d, '00')) $d = substr($d, 2);
    if (strlen($d) === 10 && $d[0] === '0') $d = '94' . substr($d, 1); // Sri Lankan 07X numbers
    if (strlen($d) === 9 && $d[0] === '7') $d = '94' . $d;
    return strlen($d) >= 10 ? $d : null;
}

function wa_send_template(string $phone, string $template, array $params): array {
    $url = 'https://graph.facebook.com/' . cfg('whatsapp_api_version', 'v21.0') . '/' . cfg('whatsapp_phone_number_id') . '/messages';
    $payload = [
        'messaging_product' => 'whatsapp',
        'to' => $phone,
        'type' => 'template',
        'template' => [
            'name' => $template,
            'language' => ['code' => cfg('whatsapp_template_lang', 'en')],
            'components' => [[
                'type' => 'body',
                'parameters' => array_map(fn($p) => ['type' => 'text', 'text' => mb_substr(preg_replace('/\s+/', ' ', (string)$p), 0, 900)], $params),
            ]],
        ],
    ];
    $r = http_call('POST', $url, ['Authorization: Bearer ' . cfg('whatsapp_token'), 'Content-Type: application/json'], json_encode($payload), false, 20);
    $ok = $r['code'] >= 200 && $r['code'] < 300;
    return [$ok, $ok ? ($r['json']['messages'][0]['id'] ?? '') : ($r['json']['error']['message'] ?? $r['body'] ?: $r['error'])];
}

function log_alert(?int $taskId, string $name, ?string $phone, string $text, string $status, string $detail = ''): void {
    q('INSERT INTO alerts (task_id, to_name, to_phone, text, status, detail) VALUES (?, ?, ?, ?, ?, ?)', [$taskId, $name, $phone, $text, $status, mb_substr($detail, 0, 1000)]);
}

// Team alert: "Hi {{1}}, {{2}}"
function alert_user(?array $user, string $text, ?int $taskId = null): void {
    if (!$user) return;
    // Phone notification (if they turned it on), with the link opening the right page when tapped.
    try {
        $url = preg_match('#(https?://\S+)\s*$#', $text, $m) ? $m[1] : ($taskId ? url('task', ['id' => $taskId]) : '');
        $body = trim(preg_replace('#\s*(?:Reply here:\s*)?https?://\S+\s*$#', '', $text));
        $urgent = str_starts_with($text, 'URGENT');
        $title = $urgent ? 'Urgent job' : (str_contains($text, 'question') ? 'Question' : (str_contains($text, 'answered') ? 'Answer' : cfg('app_name')));
        $uid = (int)$user['id'];
        after_response(function () use ($uid, $title, $body, $url, $urgent) { push_user($uid, (string)$title, $body, $url, $urgent); });
        // In-app pop-up for the team (questions and answers already have their own bar and pop-up)
        if (($user['role'] ?? '') !== 'client' && !in_array($title, ['Question', 'Answer'], true)) {
            $tt = $taskId ? (string)val('SELECT title FROM tasks WHERE id = ?', [$taskId]) : '';
            notify_popup((int)$user['id'], $taskId, $urgent ? 'Urgent job' . ($tt ? ': ' . $tt : '') : ($tt ?: 'New update'), $body, $url ?: null);
        }
    } catch (Throwable $e) { error_log('[workflow push] ' . $e->getMessage()); }
    $phone = wa_phone($user['phone'] ?? null);
    if (!wa_enabled()) { log_alert($taskId, $user['name'], $phone, $text, 'skipped', 'WhatsApp is off'); return; }
    if (!$phone) { log_alert($taskId, $user['name'], null, $text, 'skipped', 'No phone number on this person'); return; }
    $name = (string)$user['name'];
    after_response(function () use ($phone, $name, $text, $taskId) {
        try {
            [$ok, $detail] = wa_send_template($phone, (string)cfg('whatsapp_template_team'), [$name, $text]);
        } catch (Throwable $e) { $ok = false; $detail = $e->getMessage(); }
        log_alert($taskId, $name, $phone, $text, $ok ? 'sent' : 'failed', (string)$detail);
    });
}

function alert_role(string $role, string $text, ?int $taskId = null, ?int $exceptId = null): void {
    foreach (rows("SELECT * FROM users WHERE role = ? AND active = 1", [$role]) as $u) {
        if ($exceptId && (int)$u['id'] === $exceptId) continue;
        alert_user($u, $text, $taskId);
    }
}

// Client link: "Hi {{1}}, {{2}} is ready for your approval: {{3}}"
function send_approval_link(array $approval, array $task, array $brand, bool $reminder = false): bool {
    $link = approval_link($approval['token']);
    $what = ($reminder ? 'a reminder: ' : '') . $brand['name'] . ' post "' . $task['title'] . '" (version ' . $approval['version'] . ')';
    $text = "Approval link to {$approval['approver_name']}: $what $link";
    $phone = wa_phone($approval['approver_phone']);
    if (!wa_enabled()) { log_alert((int)$task['id'], $approval['approver_name'], $phone, $text, 'skipped', 'WhatsApp is off: copy the link instead'); return false; }
    if (!$phone) { log_alert((int)$task['id'], $approval['approver_name'], null, $text, 'skipped', 'No phone number for this approver'); return false; }
    try {
        [$ok, $detail] = wa_send_template($phone, (string)cfg('whatsapp_template_client'), [$approval['approver_name'], $what, $link]);
    } catch (Throwable $e) { $ok = false; $detail = $e->getMessage(); }
    log_alert((int)$task['id'], $approval['approver_name'], $phone, $text, $ok ? 'sent' : 'failed', (string)$detail);
    return $ok;
}
