<?php
declare(strict_types=1);
// Campaigns: pitch an idea → client confirms → plan the content → account lead approves the brief →
// one job per post/reel goes to the team → results from Meta once it's live.

const CAMPAIGN_GOALS = ['awareness' => 'Awareness', 'launch' => 'Launch a product', 'engagement' => 'Engagement', 'sales' => 'Sales / leads', 'event' => 'Event'];
const CAMPAIGN_ITEM_TYPES = ['post' => 'Post', 'carousel' => 'Carousel', 'reel' => 'Reel'];
const CAMPAIGN_STAGES = [
    'pitched' => ['Pitched', '#EFF6FF', '#1D4ED8'], 'planning' => ['Planning', '#FFF7ED', '#C2410C'], 'approval' => ['Brief approval', '#FEF3C7', '#92400E'],
    'production' => ['In production', '#F0FDFA', '#115E59'], 'live' => ['Live', '#F0FDF4', '#15803D'], 'done' => ['Done', '#F1F5F9', '#334155'], 'declined' => ['Declined', '#FEF2F2', '#B91C1C'],
];
const CAMPAIGN_PLATFORMS = ['Instagram', 'Facebook', 'TikTok', 'YouTube', 'LinkedIn'];

function campaign_get(int $id): ?array {
    return row('SELECT c.*, b.name brand_name, b.color brand_color, m.name manager_name FROM campaigns c JOIN brands b ON b.id = c.brand_id LEFT JOIN users m ON m.id = c.manager_id WHERE c.id = ?', [$id]);
}
function campaign_items(int $cid): array {
    return rows('SELECT i.*, u.name assignee_name, t.stage task_stage, t.title task_title, t.posted_at task_posted_at, t.late_changes task_late_changes
        FROM campaign_items i LEFT JOIN users u ON u.id = i.assignee_id LEFT JOIN tasks t ON t.id = i.task_id WHERE i.campaign_id = ? ORDER BY i.live_at, i.id', [$cid]);
}
function campaign_dates(int $cid): array { return rows('SELECT * FROM campaign_dates WHERE campaign_id = ? ORDER BY d, id', [$cid]); }

// The stage people see: production becomes Live once something is posted, and Done after the end date when nothing is left.
function campaign_stage(array $c, ?array $items = null): string {
    if ($c['status'] !== 'production') return $c['status'];
    $items ??= campaign_items((int)$c['id']);
    $jobs = array_filter($items, fn($i) => $i['task_id'] && $i['task_stage'] !== null);
    $posted = array_filter($jobs, fn($i) => $i['task_stage'] === 'posted');
    if ($jobs && count($posted) === count($jobs) && $c['end_date'] && $c['end_date'] < date('Y-m-d')) return 'done';
    return $posted ? 'live' : 'production';
}
function campaign_counts(array $items): array {
    $n = ['post' => 0, 'carousel' => 0, 'reel' => 0, 'story' => 0];
    foreach ($items as $i) { $n[$i['type']]++; if ($i['with_story']) $n['story']++; }
    return $n;
}
function campaign_count_text(array $n): string {
    $p = $n['post'] + $n['carousel'];
    return $p . ' post' . ($p === 1 ? '' : 's') . ', ' . $n['reel'] . ' reel' . ($n['reel'] === 1 ? '' : 's') . ', ' . $n['story'] . ' stor' . ($n['story'] === 1 ? 'y' : 'ies');
}
function campaign_can_edit(array $u): bool { return in_array($u['role'], ['admin', 'manager'], true); }

function campaign_save(array $u, array $in, ?array $c): int {
    $brand = (int)($in['brand_id'] ?? 0);
    if (!$brand || !row('SELECT id FROM brands WHERE id = ?', [$brand])) throw new RuntimeException('Pick the brand.');
    $name = mb_substr(trim((string)($in['name'] ?? '')), 0, 200);
    if ($name === '') throw new RuntimeException('Give the campaign a name.');
    $date = fn($k) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($in[$k] ?? '')) ? $in[$k] : null;
    $start = $date('start_date'); $end = $date('end_date');
    if ($start && $end && $end < $start) throw new RuntimeException('The campaign ends before it starts.');
    $pf = $date('post_from') ?: $start; $pt = $date('post_to') ?: $end;
    if ($pf && $pt && $pt < $pf) throw new RuntimeException('The last post date is before the first.');
    $decision = in_array($in['decision'] ?? '', ['waiting', 'confirmed', 'declined'], true) ? $in['decision'] : 'waiting';
    $plats = array_values(array_intersect(CAMPAIGN_PLATFORMS, (array)($in['plat'] ?? [])));
    $person = function ($k) use ($in) { $id = (int)($in[$k] ?? 0); return $id && val("SELECT id FROM users WHERE id = ? AND active = 1 AND role IN ('admin','manager','designer')", [$id]) ? $id : null; };
    $f = [
        'brand_id' => $brand, 'name' => $name, 'goal' => isset(CAMPAIGN_GOALS[$in['goal'] ?? '']) ? $in['goal'] : 'awareness',
        'idea' => trim((string)($in['idea'] ?? '')) ?: null, 'deck_link' => mb_substr(trim((string)($in['deck_link'] ?? '')), 0, 500) ?: null,
        'pitched_on' => $date('pitched_on'), 'decision' => $decision, 'decided_on' => $decision !== 'waiting' ? ($date('decided_on') ?: date('Y-m-d')) : null,
        'start_date' => $start, 'end_date' => $end, 'post_from' => $pf, 'post_to' => $pt, 'platforms' => implode(', ', $plats) ?: null,
        'budget' => trim((string)($in['budget'] ?? '')) !== '' ? (float)str_replace(',', '', (string)$in['budget']) : null,
        'audience' => trim((string)($in['audience'] ?? '')) ?: null, 'message' => trim((string)($in['message'] ?? '')) ?: null,
        'tone' => trim((string)($in['tone'] ?? '')) ?: null, 'must' => trim((string)($in['must'] ?? '')) ?: null, 'donts' => trim((string)($in['donts'] ?? '')) ?: null,
        'refs' => trim((string)($in['refs'] ?? '')) ?: null,
        'manager_id' => $person('manager_id'), 'designer_id' => $person('designer_id'), 'editor_id' => $person('editor_id'),
    ];
    if (!$c) {
        $f['status'] = $decision === 'confirmed' ? 'planning' : ($decision === 'declined' ? 'declined' : 'pitched');
        $f['created_by'] = $u['id'];
        q('INSERT INTO campaigns (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')', array_values($f));
        $id = (int)db()->lastInsertId();
    } else {
        $id = (int)$c['id'];
        // The client's answer moves the campaign along (only before the plan is approved)
        if (in_array($c['status'], ['pitched', 'planning', 'declined'], true)) $f['status'] = $decision === 'confirmed' ? 'planning' : ($decision === 'declined' ? 'declined' : 'pitched');
        q('UPDATE campaigns SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($f))) . ' WHERE id = ?', [...array_values($f), $id]);
    }
    // Key dates
    q('DELETE FROM campaign_dates WHERE campaign_id = ? AND event_id IS NULL', [$id]);
    $kd = (array)($in['kd_date'] ?? []); $kw = (array)($in['kd_what'] ?? []);
    foreach ($kd as $i => $d) {
        $d = (string)$d; $w = mb_substr(trim((string)($kw[$i] ?? '')), 0, 200);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && $w !== '') q('INSERT INTO campaign_dates (campaign_id, d, what) VALUES (?, ?, ?)', [$id, $d, $w]);
    }
    if ($c && $c['status'] === 'pitched' && ($f['status'] ?? '') === 'planning') campaign_log($id, $u, 'Client confirmed the campaign. Content planning is open.');
    return $id;
}
function campaign_log(int $cid, ?array $u, string $text): void { q('INSERT INTO campaign_log (campaign_id, user_id, actor, text) VALUES (?, ?, ?, ?)', [$cid, $u['id'] ?? null, $u['name'] ?? 'System', mb_substr($text, 0, 500)]); }

function campaign_item_save(array $c, array $u, array $in, ?array $it): void {
    if (!in_array($c['status'], ['planning', 'approval', 'production'], true)) throw new RuntimeException('Content can be planned once the client has confirmed the campaign.');
    $type = isset(CAMPAIGN_ITEM_TYPES[$in['type'] ?? '']) ? $in['type'] : 'post';
    $d = (string)($in['live_date'] ?? ''); $tm = preg_match('/^\d{2}:\d{2}$/', (string)($in['live_time'] ?? '')) ? $in['live_time'] : '18:00';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) throw new RuntimeException('Pick the date it goes live.');
    $what = trim((string)($in['what'] ?? ''));
    if ($what === '') throw new RuntimeException('Say what the ' . strtolower(CAMPAIGN_ITEM_TYPES[$type]) . ' shows.');
    $due = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($in['due'] ?? '')) ? $in['due'] : date('Y-m-d', strtotime($d . ' -3 days'));
    if ($due > $d) $due = $d;
    $plats = array_values(array_intersect(CAMPAIGN_PLATFORMS, (array)($in['plat'] ?? [])));
    $who = (int)($in['assignee_id'] ?? 0);
    if ($who && !val("SELECT id FROM users WHERE id = ? AND active = 1 AND role IN ('admin','manager','designer')", [$who])) $who = 0;
    $f = [
        'type' => $type, 'slides' => $type === 'carousel' ? (max(2, min(20, (int)($in['slides'] ?? 0))) ?: null) : null,
        'with_story' => !empty($in['with_story']) ? 1 : 0, 'live_at' => $d . ' ' . $tm . ':00', 'platforms' => implode(', ', $plats) ?: ($c['platforms'] ?: null),
        'what' => $what, 'caption' => trim((string)($in['caption'] ?? '')) ?: null, 'format' => mb_substr(trim((string)($in['format'] ?? '')), 0, 120) ?: null,
        'needs_shoot' => !empty($in['needs_shoot']) ? 1 : 0, 'assignee_id' => $who ?: null, 'design_due' => $due,
    ];
    if ($it) {
        if ($it['task_id']) {
            // Already a job: keep the job in step with the plan
            q('UPDATE campaign_items SET live_at = ?, caption = ?, design_due = ? WHERE id = ?', [$f['live_at'], $f['caption'], $f['design_due'], $it['id']]);
            q("UPDATE tasks SET due_date = ? WHERE id = ? AND stage NOT IN ('posted')", [$f['design_due'], $it['task_id']]);
            return;
        }
        q('UPDATE campaign_items SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($f))) . ' WHERE id = ?', [...array_values($f), $it['id']]);
        $iid = (int)$it['id'];
    } else {
        $f['campaign_id'] = $c['id'];
        q('INSERT INTO campaign_items (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')', array_values($f));
        $iid = (int)db()->lastInsertId();
    }
    // Added after the plan was approved: it becomes a job straight away
    if ($c['status'] === 'production') {
        $item = row('SELECT * FROM campaign_items WHERE id = ?', [$iid]);
        $tid = campaign_make_job($c, $item, $u);
        $d2 = user_get((int)$item['assignee_id']);
        if ($d2) alert_user($d2, 'New ' . strtolower(CAMPAIGN_ITEM_TYPES[$item['type']]) . ' for the ' . $c['name'] . ' campaign, due ' . date('j M', strtotime($item['design_due'])) . '. ' . url('task', ['id' => $tid]), $tid);
    }
}
function campaign_item_title(array $c, array $it): string {
    return mb_substr($c['name'] . ' · ' . CAMPAIGN_ITEM_TYPES[$it['type']] . ($it['with_story'] ? ' + story' : '') . ' ' . date('j M', strtotime($it['live_at'])), 0, 200);
}
function campaign_job_brief(array $c, array $it): string {
    $l = [];
    $l[] = 'Campaign: ' . $c['name'] . ' (' . ($c['start_date'] ? date('j M', strtotime($c['start_date'])) . ' – ' . date('j M Y', strtotime((string)$c['end_date'])) : 'dates TBC') . ')';
    $l[] = 'Goes live: ' . date('D j M, g:i a', strtotime($it['live_at'])) . ($it['platforms'] ? ' on ' . $it['platforms'] : '');
    $l[] = '';
    $l[] = 'What it shows: ' . $it['what'];
    if ($it['format']) $l[] = 'Format: ' . $it['format'];
    if ($it['with_story']) $l[] = 'ALSO MAKE A STORY VERSION (1080 × 1920, 9:16) of this ' . strtolower(CAMPAIGN_ITEM_TYPES[$it['type']]) . '.';
    if ($it['needs_shoot']) $l[] = 'Needs a shoot.';
    $l[] = '';
    foreach (['message' => 'Key message', 'audience' => 'Audience', 'tone' => 'Tone and look', 'must' => 'Must include', 'donts' => 'Do not'] as $k => $lab) if ($c[$k]) $l[] = $lab . ': ' . $c[$k];
    if ($c['refs']) $l[] = 'References: ' . $c['refs'];
    return implode("\n", $l);
}
function campaign_make_job(array $c, array $it, array $by): int {
    if ($it['task_id']) return (int)$it['task_id'];
    $plat = [];
    foreach (platform_list((string)$it['platforms']) as $p) {
        if ($it['type'] === 'reel') $plat[] = ['Instagram' => 'Instagram reel', 'Facebook' => 'Facebook reel', 'TikTok' => 'TikTok video', 'YouTube' => 'YouTube Short'][$p] ?? $p;
        else $plat[] = ['Instagram' => 'Instagram feed', 'Facebook' => 'Facebook post', 'LinkedIn' => 'LinkedIn post', 'TikTok' => 'TikTok'][$p] ?? $p;
    }
    if ($it['with_story']) { $plat[] = 'Instagram story'; if (str_contains((string)$it['platforms'], 'Facebook')) $plat[] = 'Facebook story'; }
    $assignee = (int)$it['assignee_id'] ?: (int)($it['type'] === 'reel' ? ($c['editor_id'] ?: $c['designer_id']) : ($c['designer_id'] ?: $c['editor_id']));
    $d = [
        'brand_id' => (int)$c['brand_id'], 'title' => campaign_item_title($c, $it), 'brief' => campaign_job_brief($c, $it), 'caption' => (string)$it['caption'],
        'platform' => implode(', ', array_unique($plat)), 'due_date' => max(date('Y-m-d'), (string)$it['design_due']), 'designer_id' => $assignee ?: 0,
        'job_type' => $it['type'] === 'reel' ? 'reel' : 'design', 'design_format' => $it['type'] === 'carousel' ? 'carousel' : 'static', 'slide_count' => (int)$it['slides'],
        'is_print' => false, 'print_specs' => '', 'source_message_id' => 0, 'send' => false,
    ];
    $tid = create_task($by, $d);
    q('UPDATE tasks SET campaign_id = ?, campaign_item_id = ? WHERE id = ?', [$c['id'], $it['id'], $tid]);
    q('UPDATE campaign_items SET task_id = ? WHERE id = ?', [$tid, $it['id']]);
    if ($assignee) {
        q('UPDATE tasks SET designer_id = ? WHERE id = ?', [$assignee, $tid]);
        set_stage($tid, 'design');
        work_log($tid, $assignee, 'assigned', 1);
        log_event($tid, $by, 'approved the brief as part of the ' . $c['name'] . ' campaign');
    } else log_event($tid, $by, 'made from the ' . $c['name'] . ' campaign. Pick a designer to start it.');
    return $tid;
}

function campaign_send_for_approval(array $c, array $u): string {
    if ($c['status'] !== 'planning') throw new RuntimeException('Only a campaign in planning can be sent for approval.');
    $items = campaign_items((int)$c['id']);
    if (!$items) throw new RuntimeException('Add the posts and reels first.');
    if (!$c['start_date'] || !$c['end_date']) throw new RuntimeException('Add the campaign dates first.');
    q("UPDATE campaigns SET status = 'approval', sent_at = NOW(), approval_note = NULL WHERE id = ?", [$c['id']]);
    campaign_log((int)$c['id'], $u, 'sent the brief and content plan for approval');
    $n = campaign_counts($items);
    $txt = $u['name'] . ' sent the ' . $c['brand_name'] . ' "' . $c['name'] . '" campaign for brief approval (' . campaign_count_text($n) . '). ' . url('campaign', ['id' => $c['id'], 'tab' => 'approval']);
    foreach (rows("SELECT * FROM users WHERE role = 'admin' AND active = 1") as $ad) if ((int)$ad['id'] !== (int)$u['id']) alert_user($ad, $txt);
    return 'Sent to the account lead for approval.';
}
function campaign_approve(array $c, array $u, string $note): string {
    if ($u['role'] !== 'admin') throw new RuntimeException('Only the account lead approves campaign briefs.');
    if (!in_array($c['status'], ['approval', 'planning'], true)) throw new RuntimeException('This campaign isn\'t waiting for approval.');
    $items = campaign_items((int)$c['id']);
    if (!$items) throw new RuntimeException('There is nothing in the content plan yet.');
    q("UPDATE campaigns SET status = 'production', approved_by = ?, approved_at = NOW(), approval_note = ? WHERE id = ?", [$u['id'], $note ?: null, $c['id']]);
    $made = 0; $per = [];
    foreach ($items as $it) {
        if ($it['task_id']) continue;
        $tid = campaign_make_job($c, $it, $u); $made++;
        $a = (int)(row('SELECT designer_id FROM tasks WHERE id = ?', [$tid])['designer_id'] ?? 0);
        if ($a) $per[$a][] = $tid;
    }
    foreach ($per as $uid => $tids) {
        $p = user_get($uid);
        if ($p && $uid !== (int)$u['id']) alert_user($p, count($tids) . ' new job' . (count($tids) === 1 ? '' : 's') . ' for the ' . $c['brand_name'] . ' "' . $c['name'] . '" campaign. ' . url('mine'));
    }
    // Key dates go on the team calendar
    $team = array_values(array_unique(array_filter(array_merge([(int)$c['manager_id']], array_keys($per)))));
    foreach (rows('SELECT * FROM campaign_dates WHERE campaign_id = ? AND event_id IS NULL', [$c['id']]) as $kd) {
        try {
            $eid = save_event($u, ['title' => $c['name'] . ': ' . $kd['what'], 'kind' => stripos($kd['what'], 'shoot') !== false ? 'shoot' : 'event', 'date' => $kd['d'], 'all_day' => 1, 'brands' => [$c['brand_id']], 'people' => $team, 'notes' => 'From the ' . $c['name'] . ' campaign.'], null);
            q('UPDATE campaign_dates SET event_id = ? WHERE id = ?', [$eid, $kd['id']]);
        } catch (Throwable $e) { error_log('[campaign dates] ' . $e->getMessage()); }
    }
    campaign_log((int)$c['id'], $u, 'approved the brief and content plan' . ($note ? ': ' . $note : '') . " ($made jobs made)");
    if ($c['manager_id'] && (int)$c['manager_id'] !== (int)$u['id']) alert_user(user_get((int)$c['manager_id']), 'Approved: the ' . $c['name'] . " campaign. $made jobs are with the team. " . url('campaign', ['id' => $c['id'], 'tab' => 'approval']));
    return "Approved. $made job" . ($made === 1 ? '' : 's') . ' made and sent to the team.';
}
function campaign_send_back(array $c, array $u, string $note): string {
    if ($u['role'] !== 'admin') throw new RuntimeException('Only the account lead approves campaign briefs.');
    if ($c['status'] !== 'approval') throw new RuntimeException('This campaign isn\'t waiting for approval.');
    if ($note === '') throw new RuntimeException('Write what should change.');
    q("UPDATE campaigns SET status = 'planning', approval_note = ? WHERE id = ?", [$note, $c['id']]);
    campaign_log((int)$c['id'], $u, 'asked for changes: ' . $note);
    if ($c['manager_id']) alert_user(user_get((int)$c['manager_id']), 'Changes needed on the ' . $c['name'] . ' campaign plan: ' . $note . '. ' . url('campaign', ['id' => $c['id'], 'tab' => 'plan']));
    return 'Sent back to the manager with your note.';
}
function campaign_delete(array $c, array $u): void {
    foreach (campaign_items((int)$c['id']) as $it) if ($it['task_id']) { q('UPDATE messages SET task_id = NULL WHERE task_id = ?', [$it['task_id']]); q('DELETE FROM tasks WHERE id = ?', [$it['task_id']]); }
    q('DELETE FROM team_events WHERE id IN (SELECT event_id FROM campaign_dates WHERE campaign_id = ? AND event_id IS NOT NULL)', [$c['id']]);
    q('DELETE FROM campaigns WHERE id = ?', [$c['id']]);
}

// ---- Results
function campaign_results(array $c): array {
    $items = campaign_items((int)$c['id']);
    $rows = []; $tot = ['reach' => 0, 'likes' => 0, 'comments' => 0, 'shares' => 0, 'saves' => 0, 'views' => 0, 'has' => false, 'ig_reach' => 0, 'fb_reach' => 0, 'tt_views' => 0];
    $onTime = 0; $late = 0; $changes = 0; $posted = 0;
    foreach ($items as $it) {
        $sp = $it['task_id'] ? rows("SELECT * FROM social_posts WHERE task_id = ? AND status = 'published' ORDER BY id", [$it['task_id']]) : [];
        $m = ['reach' => null, 'likes' => null, 'comments' => null, 'shares' => null, 'saves' => null, 'views' => null];
        foreach ($sp as $p) {
            $x = json_decode((string)$p['metrics'], true) ?: [];
            foreach ($m as $k => $v) if (isset($x[$k])) { $m[$k] = ($m[$k] ?? 0) + (int)$x[$k]; $tot[$k] += (int)$x[$k]; $tot['has'] = true; }
            if (isset($x['reach']) && $p['target'] !== 'tt') $tot[$p['target'] === 'ig' ? 'ig_reach' : 'fb_reach'] += (int)$x['reach'];
            if ($p['target'] === 'tt' && isset($x['views'])) $tot['tt_views'] += (int)$x['views'];
        }
        $tt = json_decode((string)$it['tt_metrics'], true) ?: [];
        foreach (['views', 'likes', 'comments', 'shares'] as $k) if (isset($tt[$k]) && $tt[$k] !== '') { $m[$k] = ($m[$k] ?? 0) + (int)$tt[$k]; $tot[$k] += (int)$tt[$k]; $tot['has'] = true; }
        if (isset($tt['views']) && $tt['views'] !== '') $tot['tt_views'] += (int)$tt['views'];
        if ($it['task_stage'] === 'posted') {
            $posted++;
            $when = $sp ? min(array_map(fn($p) => (string)$p['published_at'], $sp)) : (string)$it['task_posted_at'];
            if ($when && strtotime($when) <= strtotime($it['live_at']) + 3600) $onTime++; else $late++;
        }
        $changes += (int)$it['task_late_changes'];
        if ($it['task_id']) $changes += (int)val("SELECT COUNT(*) FROM work_log WHERE task_id = ? AND kind = 'changes'", [$it['task_id']]);
        $eng = array_sum(array_map(fn($k) => (int)($m[$k] ?? 0), ['likes', 'comments', 'shares', 'saves']));
        $rows[] = $it + ['m' => $m, 'eng' => $eng, 'rate' => $m['reach'] ? $eng / $m['reach'] : null, 'links' => array_values(array_filter(array_map(fn($p) => $p['permalink'] ? [$p['target'], $p['permalink']] : null, $sp))), 'tt' => $tt];
    }
    $eng = $tot['likes'] + $tot['comments'] + $tot['shares'] + $tot['saves'];
    return ['items' => $rows, 'tot' => $tot + ['eng' => $eng, 'rate' => $tot['reach'] ? $eng / $tot['reach'] : null], 'planned' => count($items), 'posted' => $posted, 'on_time' => $onTime, 'late' => $late, 'changes' => $changes,
        'fetched_at' => val('SELECT MAX(s.metrics_at) FROM social_posts s JOIN campaign_items i ON i.task_id = s.task_id WHERE i.campaign_id = ?', [$c['id']])];
}
function campaign_refresh_metrics(array $c): array {
    $ok = 0; $err = [];
    foreach (rows("SELECT s.* FROM social_posts s JOIN campaign_items i ON i.task_id = s.task_id WHERE i.campaign_id = ? AND s.status = 'published' AND s.result_id IS NOT NULL", [$c['id']]) as $p) {
        try { $m = meta_post_metrics($p); q('UPDATE social_posts SET metrics = ?, metrics_at = NOW() WHERE id = ?', [json_encode($m), $p['id']]); $ok++; }
        catch (Throwable $e) { $err[] = social_target_name((string)$p['target']) . ': ' . $e->getMessage(); }
    }
    return [$ok, $err];
}
function nf($n): string { return $n === null ? '—' : number_format((float)$n); }
function pct($r): string { return $r === null ? '—' : number_format($r * 100, 1) . '%'; }

// Client report PDF
function campaign_report_pdf(array $c): string {
    require_once __DIR__ . '/fpdf/fpdf.php';
    $R = campaign_results($c); $T = $R['tot'];
    $enc = fn(string $s) => (string)iconv('UTF-8', 'windows-1252//TRANSLIT', $s);
    $pdf = new FPDF('P', 'pt', 'A4'); $pdf->SetMargins(48, 48, 48); $pdf->SetAutoPageBreak(true, 56); $pdf->AddPage();
    $pdf->SetFont('Helvetica', '', 10); $pdf->SetTextColor(90, 90, 90); $pdf->Cell(0, 14, $enc((string)cfg('agency') . ' · Campaign report'), 0, 1);
    $pdf->SetTextColor(15, 23, 42); $pdf->SetFont('Helvetica', 'B', 22); $pdf->Cell(0, 30, $enc($c['brand_name'] . ': ' . $c['name']), 0, 1);
    $pdf->SetFont('Helvetica', '', 11); $pdf->Cell(0, 16, $enc(($c['start_date'] ? date('j M Y', strtotime($c['start_date'])) . ' – ' . date('j M Y', strtotime((string)$c['end_date'])) : '') . ($c['platforms'] ? ' · ' . $c['platforms'] : '')), 0, 1);
    $pdf->Ln(12);
    $tiles = [['Reach', nf($T['has'] ? $T['reach'] : null)], ['Engagement', nf($T['has'] ? $T['eng'] : null)], ['Engagement rate', pct($T['rate'])], ['Video views', nf($T['has'] ? $T['views'] : null)]];
    $w = ($pdf->GetPageWidth() - 96 - 30) / 4; $y = $pdf->GetY();
    foreach ($tiles as $i => [$l, $v]) {
        $x = 48 + $i * ($w + 10); $pdf->SetFillColor(241, 245, 249); $pdf->Rect($x, $y, $w, 58, 'F');
        $pdf->SetXY($x + 10, $y + 8); $pdf->SetFont('Helvetica', '', 9); $pdf->Cell($w - 20, 12, $enc($l));
        $pdf->SetXY($x + 10, $y + 24); $pdf->SetFont('Helvetica', 'B', 18); $pdf->Cell($w - 20, 22, $enc($v));
    }
    $pdf->SetXY(48, $y + 74);
    $pdf->SetFont('Helvetica', 'B', 12); $pdf->Cell(0, 18, 'Delivery', 0, 1); $pdf->SetFont('Helvetica', '', 10);
    $pdf->Cell(0, 14, $enc("Planned: {$R['planned']} · Posted: {$R['posted']} · On time: {$R['on_time']} · Late: {$R['late']}"), 0, 1);
    $pdf->Cell(0, 14, $enc('Likes ' . nf($T['likes']) . ' · Comments ' . nf($T['comments']) . ' · Shares ' . nf($T['shares']) . ' · Saves ' . nf($T['saves'])), 0, 1);
    $pdf->Ln(10); $pdf->SetFont('Helvetica', 'B', 12); $pdf->Cell(0, 18, 'Every post', 0, 1);
    $cols = [['Post', 170], ['Live', 70], ['Reach', 55], ['Likes', 45], ['Comm.', 45], ['Shares', 45], ['Saves', 45], ['Views', 45]];
    $pdf->SetFont('Helvetica', 'B', 8.5); $pdf->SetFillColor(241, 245, 249);
    foreach ($cols as [$h, $cw]) $pdf->Cell($cw, 18, $h, 0, 0, 'L', true); $pdf->Ln();
    $pdf->SetFont('Helvetica', '', 8.5);
    foreach ($R['items'] as $it) {
        $m = $it['m'];
        $vals = [mb_strimwidth(CAMPAIGN_ITEM_TYPES[$it['type']] . ': ' . $it['what'], 0, 44, '…'), date('j M', strtotime($it['live_at'])), nf($m['reach']), nf($m['likes']), nf($m['comments']), nf($m['shares']), nf($m['saves']), nf($m['views'])];
        foreach ($cols as $i => [$h, $cw]) $pdf->Cell($cw, 16, $enc($vals[$i]), 'B');
        $pdf->Ln();
    }
    $pdf->Ln(10); $pdf->SetFont('Helvetica', '', 8); $pdf->SetTextColor(100, 100, 100);
    $pdf->MultiCell(0, 11, $enc('Figures from Meta (Facebook and Instagram)' . ($R['fetched_at'] ? ', updated ' . date('j M Y, g:i a', strtotime((string)$R['fetched_at'])) : '') . '. TikTok figures entered by the team. "—" means not available.'));
    return $pdf->Output('S');
}
