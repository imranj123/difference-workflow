<?php
declare(strict_types=1);
// Team calendar: shoots, events and meetings. Admin and managers add them; the whole team can see them.
const EVENT_KINDS = ['shoot' => ['Shoot', '#EA580C'], 'event' => ['Event', '#7C3AED'], 'meeting' => ['Meeting', '#2563EB'], 'other' => ['Other', '#64748B']];

function can_edit_events(array $u): bool { return in_array($u['role'], ['admin', 'manager'], true); }

function events_between(string $from, string $to): array {
    $ev = rows('SELECT e.*, u.name created_name FROM team_events e LEFT JOIN users u ON u.id = e.created_by WHERE e.start_at < ? AND COALESCE(e.end_at, e.start_at) >= ? ORDER BY e.start_at', [$to, $from]);
    return events_fill($ev);
}
function events_fill(array $ev): array {
    if (!$ev) return [];
    $ids = implode(',', array_map(fn($e) => (int)$e['id'], $ev));
    $br = []; foreach (rows("SELECT eb.event_id, b.id, b.name, b.color FROM team_event_brands eb JOIN brands b ON b.id = eb.brand_id WHERE eb.event_id IN ($ids) ORDER BY b.name") as $r) $br[$r['event_id']][] = $r;
    $pp = []; foreach (rows("SELECT ep.event_id, u.id, u.name FROM team_event_people ep JOIN users u ON u.id = ep.user_id WHERE ep.event_id IN ($ids) ORDER BY u.name") as $r) $pp[$r['event_id']][] = $r;
    foreach ($ev as &$e) { $e['brands'] = $br[$e['id']] ?? []; $e['people'] = $pp[$e['id']] ?? []; }
    return $ev;
}
function event_get(int $id): ?array { $e = row('SELECT * FROM team_events WHERE id = ?', [$id]); return $e ? events_fill([$e])[0] : null; }

function event_when(array $e, bool $long = true): string {
    $s = strtotime($e['start_at']); $en = $e['end_at'] ? strtotime($e['end_at']) : null;
    $day = date($long ? 'D j M' : 'j M', $s);
    if ($e['all_day']) return $day . ($en && date('Y-m-d', $en) !== date('Y-m-d', $s) ? ' – ' . date($long ? 'D j M' : 'j M', $en) : '') . ' · all day';
    return $day . ', ' . date('g:i a', $s) . ($en ? ' – ' . (date('Y-m-d', $en) === date('Y-m-d', $s) ? date('g:i a', $en) : date('D j M g:i a', $en)) : '');
}
function event_title(array $e): string {
    if (trim((string)$e['title']) !== '') return (string)$e['title'];
    return EVENT_KINDS[$e['kind']][0] . ($e['brands'] ? ' · ' . implode(', ', array_column($e['brands'], 'name')) : '');
}

// Tell the people who are coming (WhatsApp, phone and a pop-up).
function event_notify(array $e, array $userIds, string $what, ?array $by): void {
    $text = $what . ': ' . event_title($e) . ' — ' . event_when($e) . ($e['location'] ? ' at ' . $e['location'] : '') . '. ' . url('events', ['m' => substr($e['start_at'], 0, 7), 'ev' => $e['id']]);
    foreach (array_unique($userIds) as $uid) {
        if ($by && (int)$uid === (int)$by['id']) continue;
        alert_user(user_get((int)$uid), $text);
    }
}

// A reminder to everyone coming, the day before (or on the day if it was added late). Runs on normal page loads.
function event_reminders(): void {
    static $done = false; if ($done) return; $done = true;
    try {
        foreach (rows('SELECT * FROM team_events WHERE reminded = 0 AND start_at > NOW() AND start_at < NOW() + INTERVAL 24 HOUR') as $e) {
            q('UPDATE team_events SET reminded = 1 WHERE id = ? AND reminded = 0', [$e['id']]);
            $e = event_get((int)$e['id']);
            $when = date('Y-m-d', strtotime($e['start_at'])) === date('Y-m-d') ? 'Today' : 'Tomorrow';
            event_notify($e, array_column($e['people'], 'id'), "Reminder ($when)", null);
        }
    } catch (Throwable $e) { error_log('[event reminders] ' . $e->getMessage()); }
}

function save_event(array $u, array $in, ?array $old): int {
    $kind = isset(EVENT_KINDS[$in['kind'] ?? '']) ? $in['kind'] : 'meeting';
    $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($in['date'] ?? '')) ? $in['date'] : null;
    if (!$date) throw new RuntimeException('Pick a date.');
    $allDay = !empty($in['all_day']);
    $t1 = preg_match('/^\d{2}:\d{2}$/', (string)($in['start'] ?? '')) ? $in['start'] : '09:00';
    $t2 = preg_match('/^\d{2}:\d{2}$/', (string)($in['end'] ?? '')) ? $in['end'] : '';
    $endDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($in['end_date'] ?? '')) ? $in['end_date'] : $date;
    if ($endDate < $date) $endDate = $date;
    $start = $date . ' ' . ($allDay ? '00:00' : $t1) . ':00';
    $end = $allDay ? ($endDate !== $date ? $endDate . ' 23:59:00' : null) : ($t2 ? $endDate . ' ' . $t2 . ':00' : null);
    if ($end && $end < $start) throw new RuntimeException('The end time is before the start.');
    $brands = array_values(array_unique(array_filter(array_map('intval', (array)($in['brands'] ?? [])))));
    $people = array_values(array_unique(array_filter(array_map('intval', (array)($in['people'] ?? [])))));
    $title = mb_substr(trim((string)($in['title'] ?? '')), 0, 200);
    $vals = [$title, $kind, $start, $end, $allDay ? 1 : 0, mb_substr(trim((string)($in['location'] ?? '')), 0, 255) ?: null, trim((string)($in['notes'] ?? '')) ?: null];
    if ($old) {
        q('UPDATE team_events SET title = ?, kind = ?, start_at = ?, end_at = ?, all_day = ?, location = ?, notes = ? WHERE id = ?', array_merge($vals, [$old['id']]));
        $id = (int)$old['id'];
        if ($start !== $old['start_at']) q('UPDATE team_events SET reminded = (start_at < NOW() + INTERVAL 24 HOUR) WHERE id = ?', [$id]);
    } else {
        q('INSERT INTO team_events (title, kind, start_at, end_at, all_day, location, notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', array_merge($vals, [$u['id']]));
        $id = (int)db()->lastInsertId();
        // Added at short notice: the 'new' alert is the reminder
        q('UPDATE team_events SET reminded = (start_at < NOW() + INTERVAL 24 HOUR) WHERE id = ?', [$id]);
    }
    q('DELETE FROM team_event_brands WHERE event_id = ?', [$id]);
    foreach ($brands as $b) q('INSERT IGNORE INTO team_event_brands (event_id, brand_id) SELECT ?, id FROM brands WHERE id = ?', [$id, $b]);
    q('DELETE FROM team_event_people WHERE event_id = ?', [$id]);
    foreach ($people as $p) q("INSERT IGNORE INTO team_event_people (event_id, user_id) SELECT ?, id FROM users WHERE id = ? AND role <> 'client'", [$id, $p]);
    $e = event_get($id);
    if (!$old) event_notify($e, $people, 'New ' . strtolower(EVENT_KINDS[$kind][0]), $u);
    else {
        $before = array_map('intval', array_column($old['people'], 'id'));
        $added = array_diff($people, $before);
        if ($added) event_notify($e, $added, "You're added to a " . strtolower(EVENT_KINDS[$kind][0]), $u);
        $moved = $start !== $old['start_at'] || $end !== $old['end_at'] || (string)$vals[5] !== (string)$old['location'];
        if ($moved) event_notify($e, array_intersect($people, $before), 'Changed', $u);
    }
    return $id;
}
