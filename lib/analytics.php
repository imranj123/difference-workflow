<?php
declare(strict_types=1);

// Team analytics: who was given work, who delivered it, and whether it was on time.
// Every assignment, submission, change request and finished job is written to work_log.

function work_log(int $taskId, ?int $userId, string $kind, int $version, ?bool $onTime = null): void {
    try {
        q('INSERT INTO work_log (task_id, user_id, kind, version, on_time) VALUES (?, ?, ?, ?, ?)', [$taskId, $userId ?: null, $kind, $version, $onTime === null ? null : ($onTime ? 1 : 0)]);
    } catch (Throwable $e) { error_log('[analytics] ' . $e->getMessage()); }
}

// Was it in by the due time? Null when the job has no due date.
function on_time_now(?string $due): ?bool {
    if (!$due) return null;
    return time() <= strtotime($due . ' ' . cfg('due_time', '18:00'));
}

// Fill work_log from the activity history of jobs made before analytics existed.
function backfill_work_log(): void {
    if ((int)val('SELECT COUNT(*) FROM work_log')) return;
    $dt = (string)cfg('due_time', '18:00');
    $ot = "CASE WHEN t.due_date IS NULL THEN NULL WHEN e.created_at <= TIMESTAMP(t.due_date, ?) THEN 1 ELSE 0 END";
    q("INSERT INTO work_log (task_id, user_id, kind, version, on_time, at)
        SELECT e.task_id, u.id, 'assigned', t.version, NULL, e.created_at FROM events e JOIN tasks t ON t.id = e.task_id
        JOIN users u ON e.text = CONCAT('approved the brief and assigned ', u.name) WHERE e.kind = 'log'");
    q("INSERT INTO work_log (task_id, user_id, kind, version, on_time, at)
        SELECT e.task_id, COALESCE(t.designer_id, e.user_id), 'submitted', CAST(REGEXP_SUBSTR(e.text, '[0-9]+') AS UNSIGNED), $ot, e.created_at
        FROM events e JOIN tasks t ON t.id = e.task_id WHERE e.kind = 'log' AND e.text LIKE 'submitted version % for review'", [$dt]);
    q("INSERT INTO work_log (task_id, user_id, kind, version, on_time, at)
        SELECT e.task_id, t.designer_id, 'changes', t.version, NULL, e.created_at FROM events e JOIN tasks t ON t.id = e.task_id
        WHERE e.kind = 'log' AND e.text LIKE 'asked for changes%'");
    q("INSERT INTO work_log (task_id, user_id, kind, version, on_time, at)
        SELECT e.task_id, t.designer_id, 'done', t.version, $ot, e.created_at FROM events e JOIN tasks t ON t.id = e.task_id
        WHERE e.kind = 'log' AND (e.text LIKE 'marked it as posted%' OR e.text LIKE 'marked it as published%' OR e.text LIKE 'sent the print file to the client%' OR e.text LIKE 'marked the print file as final%')", [$dt]);
}

function month_bounds(string $ym): array {
    $s = $ym . '-01 00:00:00';
    return [$s, date('Y-m-d H:i:s', strtotime($s . ' +1 month'))];
}
function valid_month(?string $ym): string {
    return (is_string($ym) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ym) && $ym <= date('Y-m')) ? $ym : date('Y-m');
}

function analytics_data(string $ym): array {
    [$s, $e] = month_bounds($ym);
    $live = $ym === date('Y-m');
    $dueTime = (string)cfg('due_time', '18:00');

    // First submission of each job by each person; that's the one measured against the due date.
    $first = "SELECT w.* FROM work_log w WHERE w.kind = 'submitted' AND w.id = (SELECT MIN(x.id) FROM work_log x WHERE x.task_id = w.task_id AND x.kind = 'submitted' AND x.user_id <=> w.user_id)";

    $people = rows("SELECT id, name, role FROM users WHERE role IN ('designer','manager','admin') AND (active = 1 OR id IN (SELECT user_id FROM work_log WHERE at >= ? AND at < ?)) ORDER BY FIELD(role, 'designer', 'manager', 'admin'), name", [$s, $e]);
    $per = [];
    foreach ($people as $p) {
        $id = (int)$p['id'];
        $f = row("SELECT COUNT(*) n, SUM(f.on_time = 1) ontime, SUM(f.on_time = 0) late,
                AVG(TIMESTAMPDIFF(MINUTE, (SELECT MAX(a.at) FROM work_log a WHERE a.task_id = f.task_id AND a.kind = 'assigned' AND a.user_id = f.user_id AND a.at <= f.at), f.at)) mins
            FROM ($first) f WHERE f.user_id = ? AND f.at >= ? AND f.at < ?", [$id, $s, $e]);
        $r = [
            'id' => $id, 'name' => $p['name'], 'role' => $p['role'],
            'assigned' => (int)val("SELECT COUNT(DISTINCT task_id) FROM work_log WHERE kind = 'assigned' AND user_id = ? AND at >= ? AND at < ?", [$id, $s, $e]),
            'delivered' => (int)$f['n'],
            'versions' => (int)val("SELECT COUNT(*) FROM work_log WHERE kind = 'submitted' AND user_id = ? AND at >= ? AND at < ?", [$id, $s, $e]),
            'on_time' => (int)$f['ontime'], 'late' => (int)$f['late'],
            'avg_hours' => $f['mins'] !== null ? round((float)$f['mins'] / 60, 1) : null,
            'changes' => (int)val("SELECT COUNT(*) FROM work_log WHERE kind = 'changes' AND user_id = ? AND at >= ? AND at < ?", [$id, $s, $e]),
            'done' => (int)val("SELECT COUNT(DISTINCT task_id) FROM work_log WHERE kind = 'done' AND user_id = ? AND at >= ? AND at < ?", [$id, $s, $e]),
            'in_hand' => 0, 'overdue_now' => 0,
        ];
        if ($live) {
            $r['in_hand'] = (int)val("SELECT COUNT(*) FROM tasks WHERE designer_id = ? AND stage IN ('design','printfile')", [$id]);
            $r['overdue_now'] = (int)val("SELECT COUNT(*) FROM tasks WHERE designer_id = ? AND stage IN ('design','printfile') AND on_hold = 0 AND due_date IS NOT NULL AND TIMESTAMP(due_date, ?) < NOW()", [$id, $dueTime]);
        }
        $measured = $r['on_time'] + $r['late'];
        $r['rate'] = $measured ? (int)round($r['on_time'] * 100 / $measured) : null;
        $r['sent_any'] = (int)val('SELECT COUNT(*) FROM approvals WHERE sent_by = ? AND sent_at >= ? AND sent_at < ?', [$id, $s, $e]);
        if (array_sum([$r['assigned'], $r['delivered'], $r['changes'], $r['done'], $r['in_hand'], $r['sent_any']]) > 0 || in_array($p['role'], ['designer', 'manager'], true)) $per[] = $r;
    }

    $t = row("SELECT
        (SELECT COUNT(*) FROM tasks WHERE created_at >= ? AND created_at < ?) created,
        (SELECT COUNT(DISTINCT task_id) FROM work_log WHERE kind = 'done' AND at >= ? AND at < ?) done,
        (SELECT COUNT(DISTINCT task_id) FROM work_log WHERE kind = 'done' AND on_time = 1 AND at >= ? AND at < ?) done_on_time,
        (SELECT COUNT(DISTINCT task_id) FROM work_log WHERE kind = 'done' AND on_time = 0 AND at >= ? AND at < ?) done_late,
        (SELECT COUNT(*) FROM work_log WHERE kind = 'changes' AND at >= ? AND at < ?) changes", [$s, $e, $s, $e, $s, $e, $s, $e, $s, $e]);
    $ontime = array_sum(array_column($per, 'on_time')); $late = array_sum(array_column($per, 'late'));
    $hrs = array_filter(array_map(fn($r) => $r['avg_hours'] === null ? null : [$r['avg_hours'], $r['delivered']], $per));
    $w = array_sum(array_map(fn($x) => $x[1], $hrs));
    $team = [
        'created' => (int)$t['created'], 'done' => (int)$t['done'], 'done_on_time' => (int)$t['done_on_time'], 'done_late' => (int)$t['done_late'],
        'delivered' => array_sum(array_column($per, 'delivered')), 'on_time' => $ontime, 'late' => $late,
        'rate' => ($ontime + $late) ? (int)round($ontime * 100 / ($ontime + $late)) : null,
        'avg_hours' => $w ? round(array_sum(array_map(fn($x) => $x[0] * $x[1], $hrs)) / $w, 1) : null,
        'changes' => (int)$t['changes'],
        'in_hand' => $live ? (int)val("SELECT COUNT(*) FROM tasks WHERE stage IN ('design','printfile')") : null,
        'overdue_now' => $live ? (int)val("SELECT COUNT(*) FROM tasks WHERE stage NOT IN ('posted') AND on_hold = 0 AND due_date IS NOT NULL AND TIMESTAMP(due_date, ?) < NOW()", [$dueTime]) : null,
    ];

    // Work delivered (submitted for review) each day of the month
    $daily = array_fill(1, (int)date('t', strtotime($s)), 0);
    foreach (rows("SELECT DAY(at) d, COUNT(*) n FROM work_log WHERE kind = 'submitted' AND at >= ? AND at < ? GROUP BY DAY(at)", [$s, $e]) as $d) $daily[(int)$d['d']] = (int)$d['n'];

    $brands = rows("SELECT b.id, b.name, b.color, b.is_internal,
            (SELECT COUNT(*) FROM tasks t WHERE t.brand_id = b.id AND t.created_at >= ? AND t.created_at < ?) created,
            (SELECT COUNT(DISTINCT w.task_id) FROM work_log w JOIN tasks t ON t.id = w.task_id WHERE t.brand_id = b.id AND w.kind = 'done' AND w.at >= ? AND w.at < ?) done,
            (SELECT COUNT(*) FROM work_log w JOIN tasks t ON t.id = w.task_id WHERE t.brand_id = b.id AND w.kind = 'changes' AND w.at >= ? AND w.at < ?) changes
        FROM brands b ORDER BY b.name", [$s, $e, $s, $e, $s, $e]);
    $brands = array_values(array_filter($brands, fn($b) => $b['created'] + $b['done'] + $b['changes'] > 0));

    $types = [];
    foreach (rows("SELECT job_type, design_format, is_print, is_internal FROM tasks WHERE created_at >= ? AND created_at < ?", [$s, $e]) as $x) {
        $k = $x['job_type'] === 'reel' ? ($x['design_format'] === 'story' ? 'Story reels' : 'Reels') : ($x['job_type'] === 'blog' ? 'Blogs' : ((int)$x['is_print'] ? 'Print' : ($x['design_format'] === 'carousel' ? 'Carousels' : 'Static posts')));
        $types[$k] = ($types[$k] ?? 0) + 1;
        if ((int)$x['is_internal']) $types['Internal work (any type)'] = ($types['Internal work (any type)'] ?? 0) + 1;
    }

    $overdue = $live ? rows("SELECT t.id, t.title, t.due_date, t.stage, t.is_print, t.job_type, u.name worker FROM tasks t LEFT JOIN users u ON u.id = t.designer_id
        WHERE t.stage <> 'posted' AND t.on_hold = 0 AND t.due_date IS NOT NULL AND TIMESTAMP(t.due_date, ?) < NOW() ORDER BY t.due_date LIMIT 30", [$dueTime]) : [];

    // Sending approval links to the client, after the account lead approves internally.
    // One row per job version: when links were made, when the first one went out, who sent it, and when the client replied.
    $sends = rows("SELECT a.task_id, a.version, MIN(a.created_at) made, MIN(a.sent_at) sent, MIN(a.responded_at) replied,
            (SELECT b.sent_by FROM approvals b WHERE b.task_id = a.task_id AND b.version = a.version AND b.forwarded_from IS NULL AND b.sent_at IS NOT NULL ORDER BY b.sent_at, b.id LIMIT 1) sender,
            (SELECT b.sent_via FROM approvals b WHERE b.task_id = a.task_id AND b.version = a.version AND b.forwarded_from IS NULL AND b.sent_at IS NOT NULL ORDER BY b.sent_at, b.id LIMIT 1) via
        FROM approvals a WHERE a.forwarded_from IS NULL GROUP BY a.task_id, a.version HAVING (sent >= ? AND sent < ?) OR (made >= ? AND made < ?)", [$s, $e, $s, $e]);
    $mins = fn($x, $y) => max(0, (strtotime($y) - strtotime($x)) / 60);
    $bySender = []; $all = []; $reply = []; $untracked = 0; $within = 0;
    foreach ($sends as $x) {
        if (!$x['sent'] || $x['sent'] < $s || $x['sent'] >= $e) continue;
        $m = $mins($x['made'], $x['sent']);
        if (in_array($x['via'], ['opened'], true) || !$x['sender']) { $untracked++; continue; }
        $all[] = $m; if ($m <= 60) $within++;
        $bySender[(int)$x['sender']][] = $m;
        if ($x['replied']) $reply[] = $mins($x['sent'], $x['replied']);
    }
    $avg = fn(array $v) => $v ? round(array_sum($v) / count($v) / 60, 1) : null;
    $senders = [];
    foreach ($bySender as $sid => $v) {
        $p = row('SELECT name, role FROM users WHERE id = ?', [$sid]);
        $senders[] = ['name' => $p['name'] ?? 'Someone', 'role' => $p['role'] ?? '', 'sent' => count($v), 'avg_hours' => $avg($v), 'within' => count(array_filter($v, fn($m) => $m <= 60)), 'slowest' => round(max($v) / 60, 1)];
    }
    usort($senders, fn($x, $y) => $y['sent'] <=> $x['sent']);
    $client = [
        'sent' => count($all) + $untracked, 'tracked' => count($all), 'untracked' => $untracked,
        'avg_hours' => $avg($all), 'within_rate' => $all ? (int)round($within * 100 / count($all)) : null,
        'reply_hours' => $avg($reply), 'senders' => $senders,
        'waiting' => $live ? rows("SELECT t.id, t.title, b.name brand, MIN(a.created_at) made FROM approvals a JOIN tasks t ON t.id = a.task_id AND t.version = a.version JOIN brands b ON b.id = t.brand_id
            WHERE t.stage = 'client' AND a.status = 'pending' AND a.forwarded_from IS NULL AND a.sent_at IS NULL GROUP BY t.id, t.title, b.name ORDER BY made") : [],
    ];
    // Per person: how many client links they sent and how fast
    foreach ($per as &$r) { $v = $bySender[$r['id']] ?? []; $r['links_sent'] = count($v); $r['send_hours'] = $avg($v); }
    unset($r);

    // Managers and their brands: did they do the manager's part (send to client, post) on the brands they look after?
    $brandOf = [];
    foreach (rows('SELECT id, brand_id FROM tasks') as $x) $brandOf[(int)$x['id']] = (int)$x['brand_id'];
    $managers = [];
    foreach (rows("SELECT u.id, u.name, u.role FROM users u WHERE u.id IN (SELECT manager_id FROM brands WHERE manager_id IS NOT NULL AND active = 1) ORDER BY u.role = 'admin', u.name") as $m) {
        $mid = (int)$m['id'];
        $bl = rows('SELECT id, name, color FROM brands WHERE manager_id = ? AND active = 1 ORDER BY name', [$mid]);
        $ids = array_map('intval', array_column($bl, 'id'));
        $in = implode(',', $ids) ?: '0';
        $sent = 0; $byMe = 0; $byOther = 0; $unmarked = 0; $tm = [];
        foreach ($sends as $x) {
            if (!$x['sent'] || $x['sent'] < $s || $x['sent'] >= $e || !in_array($brandOf[(int)$x['task_id']] ?? 0, $ids, true)) continue;
            $sent++;
            if ($x['via'] === 'opened' || !$x['sender']) $unmarked++;
            elseif ((int)$x['sender'] === $mid) { $byMe++; $tm[] = $mins($x['made'], $x['sent']); }
            else $byOther++;
        }
        $posted = row("SELECT COUNT(DISTINCT e.task_id) n, COUNT(DISTINCT CASE WHEN e.user_id = ? THEN e.task_id END) mine FROM events e JOIN tasks t ON t.id = e.task_id
            WHERE t.brand_id IN ($in) AND e.kind = 'log' AND e.created_at >= ? AND e.created_at < ?
            AND (e.text LIKE 'marked it as posted%' OR e.text LIKE 'marked it as published%' OR e.text LIKE 'sent the print file to the client%')", [$mid, $s, $e]);
        $mine = $byMe + (int)$posted['mine']; $all = $sent - $unmarked + (int)$posted['n'];
        $managers[] = [
            'name' => $m['name'], 'role' => $m['role'], 'brands' => $bl,
            'requests' => (int)val("SELECT COUNT(*) FROM tasks WHERE brand_id IN ($in) AND created_at >= ? AND created_at < ?", [$s, $e]),
            'requests_mine' => (int)val("SELECT COUNT(*) FROM tasks WHERE brand_id IN ($in) AND created_by = ? AND created_at >= ? AND created_at < ?", [$mid, $s, $e]),
            'sent' => $sent, 'sent_mine' => $byMe, 'sent_other' => $byOther, 'unmarked' => $unmarked, 'send_hours' => $avg($tm),
            'posted' => (int)$posted['n'], 'posted_mine' => (int)$posted['mine'],
            'own_rate' => $all ? (int)round($mine * 100 / $all) : null,
            'to_send_now' => $live ? (int)val("SELECT COUNT(DISTINCT t.id) FROM tasks t JOIN approvals a ON a.task_id = t.id AND a.version = t.version WHERE t.brand_id IN ($in) AND t.stage = 'client' AND a.status = 'pending' AND a.forwarded_from IS NULL AND a.sent_at IS NULL") : 0,
            'to_post_now' => $live ? (int)val("SELECT COUNT(*) FROM tasks WHERE brand_id IN ($in) AND stage = 'ready'") : 0,
            'overdue_now' => $live ? (int)val("SELECT COUNT(*) FROM tasks WHERE brand_id IN ($in) AND stage <> 'posted' AND on_hold = 0 AND due_date IS NOT NULL AND TIMESTAMP(due_date, ?) < NOW()", [$dueTime]) : 0,
        ];
    }
    $noManager = array_column(rows('SELECT name FROM brands WHERE manager_id IS NULL AND active = 1 AND is_internal = 0 ORDER BY name'), 'name');

    return compact('ym', 'live', 'per', 'team', 'daily', 'brands', 'types', 'overdue', 'client', 'managers', 'noManager');
}

function hours_text(?float $h): string {
    if ($h === null) return '–';
    if ($h < 1) return 'under 1 h';
    return $h < 24 ? rtrim(rtrim(number_format($h, 1), '0'), '.') . ' h' : rtrim(rtrim(number_format($h / 24, 1), '0'), '.') . ' days';
}

// At the start of each month, tell the account lead(s) last month's report is ready.
function maybe_monthly_report(): void {
    $last = date('Y-m', strtotime(date('Y-m-01') . ' -1 month'));
    $sent = setting('report_sent_for', '');
    if ($sent === '') { set_setting('report_sent_for', $last); return; } // new install: start from next month
    if ($sent >= $last) return;
    set_setting('report_sent_for', $last);
    try {
        $d = analytics_data($last);
        $t = $d['team'];
        $label = date('F Y', strtotime($last . '-01'));
        $text = "$label team report is ready: {$t['created']} requests, {$t['done']} jobs finished, " . ($t['rate'] !== null ? "{$t['rate']}% delivered on time" : 'no deadlines measured') . ($t['late'] ? ", {$t['late']} late" : '') . ($d['client']['avg_hours'] !== null ? ', client links sent in ' . hours_text($d['client']['avg_hours']) . ' on average' : '') . '. ' . url('analytics', ['m' => $last]);
        foreach (rows("SELECT * FROM users WHERE role = 'admin' AND active = 1") as $a) alert_user($a, $text);
    } catch (Throwable $e) { error_log('[analytics report] ' . $e->getMessage()); }
}
