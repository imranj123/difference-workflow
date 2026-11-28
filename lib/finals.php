<?php
declare(strict_types=1);

// Monthly "finals" folders: once a client approves, the final files move into
// Brand / Finals / 2026-11 November (15 Nov – 14 Dec) in Google Drive.
// Each brand has its own month start day (1st, 15th, ...).

// The brand month that a date falls in. $day = the day the brand's month starts (1-28).
function period_for(string $date, int $day): array {
    $day = max(1, min(28, $day));
    $t = strtotime($date);
    $y = (int)date('Y', $t); $m = (int)date('n', $t);
    if ((int)date('j', $t) < $day) { $m--; if ($m < 1) { $m = 12; $y--; } }
    $start = sprintf('%04d-%02d-%02d', $y, $m, $day);
    $end = date('Y-m-d', strtotime($start . ' +1 month -1 day'));
    $label = date('Y-m F', strtotime($start)) . ($day === 1 ? '' : ' (' . date('j M', strtotime($start)) . ' – ' . date('j M', strtotime($end)) . ')');
    return ['start' => $start, 'end' => $end, 'label' => $label];
}

function finals_period_row(array $brand, string $date): array {
    $p = period_for($date, (int)($brand['cycle_day'] ?? 1));
    $row = row('SELECT * FROM finals_periods WHERE brand_id = ? AND period_start = ?', [$brand['id'], $p['start']]);
    if ($row) return $row;
    q('INSERT INTO finals_periods (brand_id, period_start, period_end, label) VALUES (?, ?, ?, ?)', [$brand['id'], $p['start'], $p['end'], $p['label']]);
    return row('SELECT * FROM finals_periods WHERE id = ?', [db()->lastInsertId()]);
}

function finals_drive_folder(array $brand, array $period): string {
    if ($period['drive_folder_id']) return $period['drive_folder_id'];
    $brand = brand_get((int)$brand['id']);
    if (!$brand['finals_folder_id']) {
        if (!$brand['drive_folder_id']) {
            $bid = drive_create_folder(clean_name($brand['name']), drive_root_folder());
            q('UPDATE brands SET drive_folder_id = ? WHERE id = ?', [$bid, $brand['id']]);
            $brand['drive_folder_id'] = $bid;
        }
        $fid = drive_create_folder('Finals', $brand['drive_folder_id']);
        q('UPDATE brands SET finals_folder_id = ? WHERE id = ?', [$fid, $brand['id']]);
        $brand['finals_folder_id'] = $fid;
    }
    $id = drive_create_folder(clean_name($period['label']), $brand['finals_folder_id']);
    q('UPDATE finals_periods SET drive_folder_id = ? WHERE id = ?', [$id, $period['id']]);
    return $id;
}

// Move a job's final files into its month folder. Returns [moved, problems].
// Social posts and reels: the approved artwork. Print jobs: the approved artwork, then the print files once delivered.
function collect_finals(array $t): array {
    if (!drive_connected()) return [0, ['Google Drive is not connected.']];
    $t = task_get((int)$t['id']);
    $brand = brand_get((int)$t['brand_id']);
    $when = $t['approved_at'] ?: ($t['posted_at'] ?: date('Y-m-d H:i:s'));
    $kinds = "'art'" . ($t['stage'] === 'posted' && (int)$t['is_print'] === 1 ? ",'print'" : '');
    $files = rows("SELECT * FROM task_files WHERE task_id = ? AND kind IN ($kinds) AND final_period_id IS NULL AND (kind = 'print' OR version = ?) AND drive_file_id NOT LIKE 'local:%'", [$t['id'], $t['version']]);
    if (!$files) return [0, []];
    $period = finals_period_row($brand, $when);
    $moved = 0; $problems = [];
    try { $folder = finals_drive_folder($brand, $period); }
    catch (Throwable $e) { return [0, ['Could not create the month folder: ' . $e->getMessage()]]; }
    // An earlier approved version of this job that is already in a month folder is now replaced: say so in its name.
    foreach (rows("SELECT * FROM task_files WHERE task_id = ? AND kind = 'art' AND final_period_id IS NOT NULL AND version < ? AND name NOT LIKE 'Replaced - %'", [$t['id'], $t['version']]) as $old) {
        try { if (drive_rename($old['drive_file_id'], 'Replaced - ' . $old['name'])) q('UPDATE task_files SET name = ? WHERE id = ?', ['Replaced - ' . $old['name'], $old['id']]); } catch (Throwable $e) { /* not important */ }
    }
    foreach ($files as $f) {
        $base = preg_replace('/^(v\d+ - |PRINT v\d+ - )/', '', $f['name']);
        $slide = ($f['kind'] === 'art' && is_carousel($t)) ? sprintf('Slide %02d - ', array_search((int)$f['id'], array_map(fn($x) => (int)$x['id'], current_files($t)), true) + 1) : '';
        $name = clean_name(mb_substr($t['title'], 0, 80)) . ($f['kind'] === 'print' ? ' - PRINT - ' : ' - ') . $slide . $base;
        try {
            if (drive_move($f['drive_file_id'], $folder, $name)) {
                q('UPDATE task_files SET final_period_id = ?, name = ? WHERE id = ?', [$period['id'], $name, $f['id']]);
                $moved++;
            } else $problems[] = $f['name'];
        } catch (Throwable $e) { $problems[] = $f['name'] . ' (' . $e->getMessage() . ')'; }
    }
    if ($moved) log_event((int)$t['id'], null, "moved $moved final file" . ($moved > 1 ? 's' : '') . ' to the ' . $period['label'] . ' finals folder', 'log', 'System');
    if ($problems) log_event((int)$t['id'], null, 'could not move to the finals folder: ' . implode(', ', $problems), 'log', 'System');
    return [$moved, $problems];
}

// Catch up: jobs approved earlier (e.g. before Drive was connected) whose finals were never moved.
function collect_missing_finals(int $brandId): array {
    $total = 0; $problems = [];
    foreach (rows("SELECT * FROM tasks WHERE brand_id = ? AND stage IN ('printfile','ready','posted')", [$brandId]) as $t) {
        [$n, $p] = collect_finals($t);
        $total += $n; $problems = array_merge($problems, $p);
    }
    return [$total, $problems];
}
