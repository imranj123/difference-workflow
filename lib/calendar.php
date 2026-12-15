<?php
declare(strict_types=1);

// Content calendars: a monthly plan per brand that managers build, the client approves item by item,
// and that turns approved posts, carousels, reels and blogs into jobs. Stories stay on the calendar only.

const CAL_KINDS = [
    'post' => ['Post', 'Static post', '#4285F4'],
    'carousel' => ['Post', 'Carousel', '#4285F4'],
    'reel' => ['Reel', 'Reel', '#6AA84F'],
    'story' => ['Story', 'Story', '#FF0000'],
    'blog' => ['Blog', 'Blog', '#8E44AD'],
];
const CAL_LEAD_DAYS = 3; // job due date = post date minus this

function cal_get(int $id): ?array {
    return row('SELECT c.*, b.name brand_name, b.color brand_color, b.manager_id brand_manager, b.cycle_day FROM calendars c JOIN brands b ON b.id = c.brand_id WHERE c.id = ?', [$id]);
}
// A brand's month can start mid-month (Settings › Brands › month starts on day N), e.g. 15 Dec – 14 Jan.
function cal_range(array $c): array {
    if (!empty($c['date_from']) && !empty($c['date_to'])) return ['start' => $c['date_from'], 'end' => $c['date_to'], 'day' => (int)date('j', strtotime($c['date_from']))];
    $d = max(1, min(28, (int)($c['cycle_day'] ?? 1)));
    $start = $c['month'] . '-' . sprintf('%02d', $d);
    $end = date('Y-m-d', strtotime($start . ' +1 month -1 day'));
    return ['start' => $start, 'end' => $end, 'day' => $d];
}
// The days the grid shows: the brand's month, stretched to cover any item planned outside it.
function cal_grid_range(array $c, array $items): array {
    $r = cal_range($c);
    foreach ($items as $it) if ($it['item_date']) { if ($it['item_date'] < $r['start']) $r['start'] = $it['item_date']; if ($it['item_date'] > $r['end']) $r['end'] = $it['item_date']; }
    return $r;
}
function cal_label(array $c): string {
    $r = cal_range($c);
    if ($r['day'] === 1 && $r['end'] === date('Y-m-t', strtotime($r['start']))) return date('F Y', strtotime($r['start']));
    $s = strtotime($r['start']); $e = strtotime($r['end']);
    return date('j M', $s) . ' – ' . date('j M Y', $e);
}
function cal_link(string $token): string {
    $base = rtrim((string)cfg('app_url'), '/');
    return cfg('pretty_links', true) ? "$base/c/$token" : "$base/calendar_view.php?t=$token";
}
function cal_needs_approval(array $it): bool { return $it['kind'] !== 'story' && $it['item_date'] !== null; }

// All items, numbered the way the client sees them: Post 1, Post 2… (carousels count as posts), Reel 1…, Story 1…
function cal_items(int $calId): array {
    $items = rows('SELECT i.*, t.stage task_stage, t.is_print task_print, t.job_type task_type FROM calendar_items i LEFT JOIN tasks t ON t.id = i.task_id WHERE i.calendar_id = ? ORDER BY i.item_date IS NULL, i.item_date, i.sort, i.id', [$calId]);
    $n = [];
    foreach ($items as &$it) {
        $word = CAL_KINDS[$it['kind']][0];
        if ($it['item_date'] !== null) { $n[$word] = ($n[$word] ?? 0) + 1; $it['label'] = $word . ' ' . $n[$word]; }
        else $it['label'] = 'Idea';
        $it['heading'] = $it['label'] . ($it['title'] !== '' && $it['title'] !== null ? ' (' . $it['title'] . ')' : '');
        $it['slides_list'] = json_decode((string)$it['slides'], true) ?: [];
        $it['links_list'] = json_decode((string)$it['links'], true) ?: [];
        $it['color'] = CAL_KINDS[$it['kind']][2];
    }
    unset($it);
    return $items;
}
function cal_item(int $id): ?array {
    $r = row('SELECT calendar_id FROM calendar_items WHERE id = ?', [$id]);
    if (!$r) return null;
    foreach (cal_items((int)$r['calendar_id']) as $it) if ((int)$it['id'] === $id) return $it;
    return null;
}
function cal_files(int $itemId): array { return rows('SELECT * FROM calendar_files WHERE item_id = ? ORDER BY sort, id', [$itemId]); }

// Months the grid needs: the calendar's month plus any month an item falls in.
function cal_months(array $c, array $items): array {
    $r = cal_range($c);
    $m = [substr($r['start'], 0, 7) => true, substr($r['end'], 0, 7) => true];
    foreach ($items as $it) if ($it['item_date']) $m[substr($it['item_date'], 0, 7)] = true;
    $m = array_keys($m); sort($m);
    return $m;
}

function cal_progress(array $items): array {
    $need = array_filter($items, 'cal_needs_approval');
    $ok = array_filter($need, fn($i) => $i['client_status'] === 'approved');
    $ch = array_filter($need, fn($i) => $i['client_status'] === 'changes');
    return ['need' => count($need), 'approved' => count($ok), 'changes' => count($ch)];
}

// Who looks after the brand: the brand's manager, or every manager if none is set.
function cal_alert_managers(array $c, string $text, ?int $taskId = null, ?string $popTitle = null, string $popBody = ''): void {
    $mgr = (int)($c['brand_manager'] ?? 0);
    if ($mgr) {
        alert_user(user_get($mgr), $text, $taskId);
    } else alert_role('manager', $text, $taskId);
}

// The brief for the job made from a calendar item.
function cal_brief(array $it, array $c): string {
    $p = [];
    $p[] = 'From the ' . cal_label($c) . ' content calendar: ' . $it['heading'] . ', posting on ' . date('D j M Y', strtotime($it['item_date'])) . '.';
    if (trim((string)$it['concept']) !== '') $p[] = trim((string)$it['concept']);
    foreach ($it['slides_list'] as $k => $s) if (trim((string)$s) !== '') $p[] = 'Slide ' . ($k + 1) . ":\n" . trim((string)$s);
    if ($it['client_comment']) $p[] = 'Client note: ' . $it['client_comment'];
    return implode("\n\n", $p);
}

// Approved posts, carousels, reels and blogs become jobs, due 3 days before they go out.
function cal_make_job(array $it, array $c, ?array $by = null): ?int {
    if (!cal_needs_approval($it) || $it['task_id']) return $it['task_id'] ? (int)$it['task_id'] : null;
    $creator = $by ?: user_get((int)$c['created_by']) ?: row("SELECT * FROM users WHERE role = 'admin' AND active = 1 ORDER BY id LIMIT 1");
    $due = date('Y-m-d', strtotime($it['item_date'] . ' -' . CAL_LEAD_DAYS . ' days'));
    if ($due < date('Y-m-d')) $due = date('Y-m-d');
    $type = ['post' => 'design', 'carousel' => 'design', 'reel' => 'reel', 'blog' => 'blog'][$it['kind']];
    $d = [
        'brand_id' => (int)$c['brand_id'], 'title' => mb_substr(date('M', strtotime($it['item_date'])) . ' ' . $it['heading'], 0, 200), 'brief' => cal_brief($it, $c),
        'caption' => (string)$it['caption'], 'platform' => $it['kind'] === 'blog' ? 'Website blog' : (string)$it['platforms'], 'due_date' => $due, 'designer_id' => 0,
        'job_type' => $type, 'design_format' => $it['kind'] === 'carousel' ? 'carousel' : 'static', 'slide_count' => $it['kind'] === 'carousel' ? count(array_filter($it['slides_list'], fn($s) => trim((string)$s) !== '')) : 0,
        'is_print' => false, 'print_specs' => '', 'source_message_id' => 0, 'send' => true,
    ];
    $tid = create_task($creator, $d);
    q('UPDATE calendar_items SET task_id = ? WHERE id = ?', [$tid, $it['id']]);
    q('UPDATE tasks SET calendar_item_id = ? WHERE id = ?', [$it['id'], $tid]);
    if ($it['links_list']) add_links($tid, $creator, array_column($it['links_list'], 'url'), array_column($it['links_list'], 'label'));
    // Reference images: copy them into the job's References folder in Drive
    foreach (cal_files((int)$it['id']) as $f) {
        try {
            if (str_starts_with($f['drive_file_id'], 'local:') || !drive_connected()) {
                q("INSERT INTO task_files (task_id, version, kind, drive_file_id, name, mime, size, uploaded_by) VALUES (?, 1, 'ref', ?, ?, ?, ?, ?)", [$tid, $f['drive_file_id'], ($f['label'] ? $f['label'] . ' - ' : '') . $f['name'], $f['mime'], $f['size'], $f['uploaded_by']]);
                continue;
            }
            $t = task_get($tid);
            $r = drive_api('POST', 'files/' . rawurlencode($f['drive_file_id']) . '/copy', ['name' => clean_name(($f['label'] ? $f['label'] . ' - ' : '') . $f['name']), 'parents' => [drive_sub_folder($t, 'ref')]], ['fields' => 'id,name,mimeType,size', 'supportsAllDrives' => 'true']);
            if ($r['code'] === 200) q("INSERT INTO task_files (task_id, version, kind, drive_file_id, name, mime, size, uploaded_by) VALUES (?, 1, 'ref', ?, ?, ?, ?, ?)", [$tid, $r['json']['id'], $r['json']['name'], $r['json']['mimeType'] ?? $f['mime'], isset($r['json']['size']) ? (int)$r['json']['size'] : null, $f['uploaded_by']]);
        } catch (Throwable $e) { error_log('[calendar copy] ' . $e->getMessage()); }
    }
    log_event($tid, null, 'made from the ' . cal_label($c) . ' content calendar (' . $it['heading'] . ', posting ' . date('j M', strtotime($it['item_date'])) . ')', 'log', 'Content calendar');
    return $tid;
}

// Jobs made from a calendar that still exist.
function cal_jobs(int $calId): array {
    return rows('SELECT t.* FROM calendar_items i JOIN tasks t ON t.id = i.task_id WHERE i.calendar_id = ? ORDER BY t.due_date', [$calId]);
}
// Delete a calendar and the jobs made from it (designers working on them are told to stop).
function cal_delete(array $c, array $u): int {
    $n = 0; $titles = [];
    foreach (cal_jobs((int)$c['id']) as $t) {
        if ((int)$t['designer_id'] && (int)$t['designer_id'] !== (int)$u['id'] && in_array($t['stage'], ['design', 'review', 'printfile'], true))
            alert_user(user_get((int)$t['designer_id']), $u['name'] . ' deleted the job "' . short($t['title']) . '" (its content calendar was removed). You can stop working on it.');
        q('UPDATE messages SET task_id = NULL WHERE task_id = ?', [$t['id']]);
        q('DELETE FROM tasks WHERE id = ?', [$t['id']]);
        $titles[] = $t['title']; $n++;
    }
    if ($u['role'] !== 'admin') alert_role('admin', $u['name'] . ' deleted the ' . cal_label($c) . ' content calendar for ' . $c['brand_name'] . ($n ? " and its $n job" . ($n === 1 ? '' : 's') . ': ' . implode(', ', $titles) : '') . '.', null, (int)$u['id']);
    foreach (rows('SELECT f.drive_file_id FROM calendar_files f JOIN calendar_items i ON i.id = f.item_id WHERE i.calendar_id = ?', [$c['id']]) as $f)
        if (!str_starts_with($f['drive_file_id'], 'local:')) { try { drive_trash($f['drive_file_id']); } catch (Throwable $e) { /* files stay in Drive */ } }
    q('DELETE FROM calendars WHERE id = ?', [$c['id']]);
    return $n;
}
// The warning shown before deleting.
function cal_delete_warning(array $c): string {
    $jobs = cal_jobs((int)$c['id']);
    $w = 'Delete the ' . cal_label($c) . ' calendar for ' . $c['brand_name'] . '? This can\'t be undone.';
    if ($jobs) {
        $started = array_filter($jobs, fn($t) => !in_array($t['stage'], ['request', 'brief'], true));
        $w .= "\n\n" . count($jobs) . ' job' . (count($jobs) === 1 ? '' : 's') . ' made from it will be deleted too' . ($started ? ' (' . count($started) . ' already in progress or done; the designers will be told to stop)' : '') . ':';
        foreach (array_slice($jobs, 0, 8) as $t) $w .= "\n• " . $t['title'] . ' (' . stage_label($t['stage'], (int)$t['is_print'] === 1, job_kind($t)) . ')';
        if (count($jobs) > 8) $w .= "\n• and " . (count($jobs) - 8) . ' more';
        $w .= "\n\nFiles already in Google Drive stay there.";
    }
    return $w;
}

// The client answered one item.
function cal_respond(array $c, array $it, string $decision, string $name, string $comment): string {
    if (!cal_needs_approval($it)) return 'This one doesn\'t need approval.';
    if ($it['client_status'] === 'approved') return 'Already approved.';
    $name = mb_substr(trim($name), 0, 120) ?: 'The client';
    if ($decision === 'approve') {
        q("UPDATE calendar_items SET client_status = 'approved', client_name = ?, client_comment = NULL, responded_at = NOW() WHERE id = ?", [$name, $it['id']]);
        $it['client_status'] = 'approved';
        $tid = null;
        try { $tid = cal_make_job($it, $c); } catch (Throwable $e) { error_log('[calendar job] ' . $e->getMessage()); }
        cal_alert_managers($c, "$name approved {$it['heading']} on the {$c['brand_name']} " . cal_label($c) . ' calendar.' . ($tid ? ' A job was created: ' . url('task', ['id' => $tid]) : ''), $tid,
            'Calendar approved: ' . $it['heading'], "$name approved {$it['heading']} for {$c['brand_name']} (" . date('j M', strtotime($it['item_date'])) . ').' . ($tid ? ' The job is waiting for brief approval.' : ''));
        return 'approved';
    }
    $comment = mb_substr(trim($comment), 0, 2000);
    if ($comment === '') return 'Write what you\'d like changed.';
    q("UPDATE calendar_items SET client_status = 'changes', client_name = ?, client_comment = ?, responded_at = NOW(), updated_after = 0 WHERE id = ?", [$name, $comment, $it['id']]);
    cal_alert_managers($c, "$name asked for changes to {$it['heading']} on the {$c['brand_name']} " . cal_label($c) . " calendar: $comment " . url('calendar', ['id' => $c['id'], 'item' => $it['id']]), null,
        'Calendar changes: ' . $it['heading'], "$name: $comment");
    return 'changes';
}

// Drive: Brand / Content calendars / 2026-12 December
function cal_drive_folder(array $c): string {
    if ($c['drive_folder_id']) return $c['drive_folder_id'];
    $brand = row('SELECT * FROM brands WHERE id = ?', [$c['brand_id']]);
    if (!$brand['drive_folder_id']) {
        $bid = drive_create_folder(clean_name($brand['name']), drive_root_folder());
        q('UPDATE brands SET drive_folder_id = ? WHERE id = ?', [$bid, $brand['id']]);
        $brand['drive_folder_id'] = $bid;
    }
    $parent = setting('cal_folder_' . $brand['id']);
    if (!$parent) { $parent = drive_create_folder('Content calendars', $brand['drive_folder_id']); set_setting('cal_folder_' . $brand['id'], $parent); }
    $id = drive_create_folder(date('Y-m F', strtotime($c['month'] . '-01')), $parent);
    q('UPDATE calendars SET drive_folder_id = ? WHERE id = ?', [$id, $c['id']]);
    return $id;
}
function cal_save_file(array $it, array $u, array $meta, string $label = ''): void {
    if (val('SELECT id FROM calendar_files WHERE drive_file_id = ?', [$meta['id']])) return;
    q('INSERT INTO calendar_files (item_id, drive_file_id, name, mime, size, label, sort, uploaded_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [
        $it['id'], $meta['id'], $meta['name'], $meta['mimeType'] ?? null, isset($meta['size']) ? (int)$meta['size'] : null, $label ?: null,
        (int)val('SELECT COALESCE(MAX(sort), 0) + 1 FROM calendar_files WHERE item_id = ?', [$it['id']]), $u['id'],
    ]);
}
// No Google Drive yet: keep calendar images on the server so planning isn't blocked.
function cal_save_local(array $it, array $u, string $tmp, string $name, string $mime): void {
    $dir = APP_ROOT . '/storage/voice';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $fn = 'cal-' . bin2hex(random_bytes(8)) . ($ext && preg_match('/^[a-z0-9]{1,5}$/', $ext) ? '.' . $ext : '');
    if (!move_uploaded_file($tmp, "$dir/$fn") && !rename($tmp, "$dir/$fn")) throw new RuntimeException('Could not save the file.');
    cal_save_file($it, $u, ['id' => 'local:' . $fn, 'name' => clean_name($name), 'mimeType' => $mime, 'size' => filesize("$dir/$fn")]);
}
function cal_file_url(array $f, ?string $token = null): string {
    return rtrim((string)cfg('app_url'), '/') . '/calfile.php?id=' . $f['id'] . ($token ? '&t=' . rawurlencode($token) : '');
}

// Month grid used by the editor, the client page and the PDF.
function cal_grid(string $ym, array $items, string $mode = 'app', ?int $calId = null, ?array $range = null): string {
    $first = strtotime($ym . '-01');
    $days = (int)date('t', $first); $lead = (int)date('w', $first);
    $by = [];
    foreach ($items as $it) if ($it['item_date'] && substr($it['item_date'], 0, 7) === $ym) $by[(int)substr($it['item_date'], 8, 2)][] = $it;
    $o = '<div class="calgrid ' . $mode . '"><div class="cg-head">';
    foreach (['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'] as $d) $o .= '<div>' . $d . '</div>';
    $o .= '</div><div class="cg-body">';
    $cells = (int)ceil(($lead + $days) / 7) * 7;
    for ($i = 0; $i < $cells; $i++) {
        $day = $i - $lead + 1;
        // Weeks that fall wholly outside the brand's month are left out
        if ($range && $i % 7 === 0) {
            $wS = sprintf('%s-%02d', $ym, max(1, $day)); $wE = sprintf('%s-%02d', $ym, min($days, $day + 6));
            if ($wE < $range['start'] || $wS > $range['end']) { $i += 6; continue; }
        }
        if ($day < 1 || $day > $days) { $o .= '<div class="cg-cell empty"></div>'; continue; }
        $date = $ym . '-' . sprintf('%02d', $day);
        $out = $range && ($date < $range['start'] || $date > $range['end']);
        $o .= '<div class="cg-cell' . ($out ? ' out' : '') . ($date === date('Y-m-d') && $mode === 'app' ? ' today' : '') . '" data-date="' . $date . '"><span class="cg-day">' . $day . '</span>';
        foreach ($by[$day] ?? [] as $it) {
            $cls = 'kchip k-' . $it['kind'] . ($mode !== 'pdf' && cal_needs_approval($it) ? ' st-' . $it['client_status'] : '');
            $mark = ($mode !== 'pdf' && cal_needs_approval($it)) ? ['approved' => ' ✓', 'changes' => ' !', 'pending' => ''][$it['client_status']] : '';
            $attrs = ' style="--k:' . $it['color'] . '" title="' . h($it['heading']) . '"';
            if ($mode === 'app') $o .= '<a class="' . $cls . '" draggable="true" data-item="' . (int)$it['id'] . '" href="' . h(url('calendar', ['id' => $calId, 'item' => $it['id']])) . '"' . $attrs . '>' . h($it['label']) . $mark . '</a>';
            elseif ($mode === 'client') $o .= '<a class="' . $cls . '" href="#it' . (int)$it['id'] . '"' . $attrs . '>' . h($it['label']) . $mark . '</a>';
            else $o .= '<span class="' . $cls . '"' . $attrs . '>' . h($it['label']) . '</span>';
        }
        if ($mode === 'app') $o .= '<a class="cg-add" href="' . h(url('calendar', ['id' => $calId, 'add' => $date])) . '" aria-label="Add to ' . date('j M', strtotime($date)) . '">+</a>';
        $o .= '</div>';
    }
    return $o . '</div></div>';
}
