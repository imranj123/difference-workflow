<?php
declare(strict_types=1);
// Posting reports: everything posted for a client in a period, plus stories the team types in, as a client PDF.

function reports_migrate(): void {
    db()->exec("CREATE TABLE IF NOT EXISTS reports (
  id INT AUTO_INCREMENT PRIMARY KEY,
  brand_id INT NOT NULL,
  date_from DATE NOT NULL,
  date_to DATE NOT NULL,
  title VARCHAR(200) NOT NULL,
  skip_json TEXT NULL,
  extra_json TEXT NULL,
  stories_json TEXT NULL,
  note TEXT NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  KEY brand_id (brand_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function report_get(int $id): ?array {
    return row('SELECT r.*, b.name brand_name, b.color brand_color FROM reports r JOIN brands b ON b.id = r.brand_id WHERE r.id = ?', [$id]);
}
function report_json(?string $s): array { $v = json_decode((string)$s, true); return is_array($v) ? $v : []; }

// The client's month that has just ended (or is running), from their start day in Settings.
function report_default_range(array $brand): array {
    $d = max(1, min(28, (int)($brand['cycle_day'] ?? 1)));
    $start = date('Y-m-') . sprintf('%02d', $d);
    if ($start > date('Y-m-d')) $start = date('Y-m-d', strtotime($start . ' -1 month'));
    $prev = date('Y-m-d', strtotime($start . ' -1 month'));
    // Early in a month, the last full month is what people report on
    if ((int)((strtotime(date('Y-m-d')) - strtotime($start)) / 86400) < 10) return [$prev, date('Y-m-d', strtotime($start . ' -1 day'))];
    return [$start, date('Y-m-d', strtotime($start . ' +1 month -1 day'))];
}

// Jobs that reached Posted in the period, oldest first, with the first artwork and any live link.
function report_posted(array $r): array {
    $list = rows("SELECT t.*, (SELECT CONCAT(f.id, '|', COALESCE(f.mime, '')) FROM task_files f WHERE f.task_id = t.id AND f.kind = 'art' AND f.version <= t.version ORDER BY f.version DESC, (f.mime LIKE 'image/%') DESC, COALESCE(f.sort, f.id), f.id LIMIT 1) thumb
        FROM tasks t WHERE t.brand_id = ? AND t.stage = 'posted' AND t.posted_at >= ? AND t.posted_at < DATE_ADD(?, INTERVAL 1 DAY) AND COALESCE(t.job_type, '') <> 'blog' ORDER BY t.posted_at, t.id", [$r['brand_id'], $r['date_from'], $r['date_to']]);
    foreach ($list as &$t) {
        $t['links'] = [];
        try { foreach (rows("SELECT target, permalink FROM social_posts WHERE task_id = ? AND status = 'published' AND permalink IS NOT NULL", [$t['id']]) as $sp) $t['links'][] = ['label' => $sp['target'] === 'ig' ? 'Instagram' : 'Facebook', 'url' => $sp['permalink']]; } catch (Throwable $e) { /* no posting table yet */ }
    }
    unset($t);
    return $list;
}
function report_type(array $t): string {
    $l = format_label($t);
    if ($l === '') return (int)($t['is_print'] ?? 0) ? 'Print' : 'Post';
    return preg_replace('/ · .*/', '', $l) === 'Static post' ? 'Post' : preg_replace('/ · .*/', '', $l);
}
// Everything in the report as one dated list: [date, type, title, thumb url|null, links[], kind]
function report_rows(array $r, bool $withSkipped = false): array {
    $skip = array_map('intval', report_json($r['skip_json']));
    $base = rtrim((string)cfg('app_url'), '/');
    $out = [];
    foreach (report_posted($r) as $t) {
        if (!$withSkipped && in_array((int)$t['id'], $skip, true)) continue;
        $th = null;
        if ($t['thumb']) { [$fid, $mime] = explode('|', $t['thumb']) + [1 => '']; $th = $base . '/thumb.php?id=' . (int)$fid; }
        $out[] = ['date' => substr((string)$t['posted_at'], 0, 10), 'type' => report_type($t), 'title' => $t['title'], 'thumb' => $th, 'links' => $t['links'], 'kind' => 'job', 'id' => (int)$t['id'], 'skipped' => in_array((int)$t['id'], $skip, true)];
    }
    foreach (report_json($r['extra_json']) as $x) $out[] = ['date' => (string)$x['date'], 'type' => (string)$x['type'], 'title' => (string)$x['title'], 'thumb' => null, 'links' => $x['url'] ? [['label' => 'Link', 'url' => $x['url']]] : [], 'kind' => 'extra', 'id' => 0, 'skipped' => false];
    foreach (report_json($r['stories_json']) as $x) $out[] = ['date' => (string)$x['date'], 'type' => 'Story', 'title' => (string)$x['title'], 'thumb' => null, 'links' => [], 'kind' => 'story', 'id' => 0, 'skipped' => false];
    usort($out, fn($a, $b) => [$a['date'], $a['kind'] === 'story'] <=> [$b['date'], $b['kind'] === 'story']);
    return $out;
}
// Rows typed in the form: date + type + text (+ link). Empty rows are dropped.
function report_rows_in(array $in, bool $story): array {
    $out = [];
    foreach ($in as $x) {
        $x = (array)$x;
        $d = trim((string)($x['date'] ?? '')); $t = mb_substr(trim((string)($x['title'] ?? '')), 0, 300);
        if ($d === '' && $t === '') continue;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) throw new RuntimeException('Each ' . ($story ? 'story' : 'extra item') . ' needs a date.');
        $row = ['date' => $d, 'title' => $t !== '' ? $t : ($story ? 'Story' : 'Post')];
        if (!$story) {
            $row['type'] = in_array($x['type'] ?? '', ['Post', 'Reel', 'Carousel', 'Story reel', 'Video', 'Other'], true) ? $x['type'] : 'Post';
            $u = trim((string)($x['url'] ?? ''));
            $row['url'] = $u !== '' && preg_match('~^https?://~i', $u) ? mb_substr($u, 0, 1000) : '';
        }
        $out[] = $row;
    }
    usort($out, fn($a, $b) => strcmp($a['date'], $b['date']));
    return array_slice($out, 0, 200);
}
function report_counts(array $rows): array {
    $c = [];
    foreach ($rows as $x) { $k = $x['type'] === 'Story reel' ? 'Story reel' : $x['type']; $c[$k] = ($c[$k] ?? 0) + 1; }
    $order = ['Post' => 1, 'Carousel' => 2, 'Reel' => 3, 'Story reel' => 4, 'Story' => 5];
    uksort($c, fn($a, $b) => ($order[$a] ?? 9) <=> ($order[$b] ?? 9));
    return $c;
}
function report_plural(string $type, int $n): string {
    return $n . ' ' . mb_strtolower($type) . ($n === 1 ? '' : (str_ends_with($type, 'y') ? '' : 's'));
}
