<?php
declare(strict_types=1);

const STAGES = [
    'request' => ['New request', 'manager', 'New requests to check'],
    'brief'   => ['Brief approval', 'admin', 'Waiting for brief approval'],
    'design'  => ['In design / editing', 'designer', 'Designer or editor is working on it'],
    'review'  => ['Internal review', 'admin', 'Waiting for internal review'],
    'client'  => ['Client review', 'client', 'Approval link with the client'],
    'printfile' => ['Print file', 'designer', 'Print jobs: designer uploads the print PDF'],
    'ready'   => ['Ready to post / send', 'manager', 'Post it, or send the print file'],
    'posted'  => ['Posted / delivered', null, 'Done'],
];
const ARCHIVE_DAYS = 60; // posts leave the board this long after they're posted or delivered
const STEP_NAMES = ['request' => 'Request', 'brief' => 'Brief', 'design' => 'Design', 'review' => 'Review', 'client' => 'Client', 'printfile' => 'Print file', 'ready' => 'Ready', 'posted' => 'Posted'];
// Labels that depend on whether the job is for print or social.
function stage_label(string $stage, bool $print = false, bool|string $reel = false): string {
    $blog = $reel === 'blog'; $reel = $reel === true || $reel === 'reel';
    if ($stage === 'design') return $blog ? 'Writing' : ($reel ? 'In editing' : 'In design');
    if ($stage === 'ready') return $print ? 'Send to client' : ($blog ? 'Ready to publish' : 'Ready to post');
    if ($stage === 'posted') return $print ? 'Delivered' : ($blog ? 'Published' : 'Posted');
    return STAGES[$stage][0];
}
function task_steps(bool $print, bool $internal = false): array {
    $keys = array_keys(STAGES);
    if (!$print) $keys = array_values(array_diff($keys, ['printfile']));
    if ($internal) $keys = array_values(array_diff($keys, ['client']));
    return $keys;
}
const STAGE_COLORS = ['request' => '#94A3B8', 'brief' => '#C2410C', 'design' => '#4338CA', 'review' => '#C2410C', 'client' => '#0E7490', 'printfile' => '#7C3AED', 'ready' => '#15803D', 'posted' => '#64748B'];
const ROLES = ['admin' => 'Account lead (admin)', 'manager' => 'Manager', 'designer' => 'Designer / video editor', 'client' => 'Client'];
const JOB_TYPES = ['design' => 'Design', 'reel' => 'Reel', 'blog' => 'Blog'];
function is_blog(array $t): bool { return ($t['job_type'] ?? 'design') === 'blog'; }
// 'design', 'reel' or 'blog': passed to stage_label for the right words
function job_kind(array $t): string { return in_array($t['job_type'] ?? '', ['reel', 'blog'], true) ? $t['job_type'] : 'design'; }
function is_reel(array $t): bool { return ($t['job_type'] ?? 'design') === 'reel'; }
// Platforms the designer makes sizes for. Tick as many as needed.
const PLATFORMS = [
    'design' => [
        'Instagram feed' => '1080 × 1350 (4:5)', 'Instagram square' => '1080 × 1080 (1:1)', 'Instagram story' => '1080 × 1920 (9:16)',
        'Facebook post' => '1080 × 1350 (4:5)', 'Facebook story' => '1080 × 1920 (9:16)', 'LinkedIn post' => '1200 × 1200 (1:1)',
        'X (Twitter) post' => '1600 × 900 (16:9)', 'TikTok' => '1080 × 1920 (9:16)', 'WhatsApp status' => '1080 × 1920 (9:16)',
        'YouTube thumbnail' => '1280 × 720 (16:9)', 'Website banner' => 'size in brief',
    ],
    'reel' => [
        'Instagram reel' => '1080 × 1920 (9:16)', 'Instagram story (video)' => '1080 × 1920 (9:16), keep text out of the top and bottom 250 px', 'Facebook story (video)' => '1080 × 1920 (9:16)', 'WhatsApp status (video)' => '1080 × 1920 (9:16)', 'TikTok video' => '1080 × 1920 (9:16)', 'YouTube Short' => '1080 × 1920 (9:16)',
        'Facebook reel' => '1080 × 1920 (9:16)', 'YouTube video' => '1920 × 1080 (16:9)', 'Reel cover' => '1080 × 1920, safe area 1080 × 1350',
    ],
];
function platform_list(?string $s): array { return array_values(array_filter(array_map('trim', explode(',', (string)$s)), 'strlen')); }
function platform_size(string $p): string { foreach (PLATFORMS as $g) if (isset($g[$p])) return $g[$p]; return ''; }
// Ticked platforms + anything typed in "Other", saved as one comma-separated line.
function platforms_from_post(array $ticked, string $other): string {
    $all = array_merge(array_map('strval', $ticked), platform_list(str_replace([';', "\n"], ',', $other)));
    return mb_substr(implode(', ', array_unique(array_filter(array_map('trim', $all), 'strlen'))), 0, 500);
}
function platform_picker(string $current, string $idp = 'pf'): string {
    $sel = platform_list($current); $known = [];
    $o = '<div class="pf-pick" data-platforms>';
    foreach (PLATFORMS as $group => $items) {
        $o .= '<div class="pf-group" data-pf-group="' . $group . '">';
        foreach ($items as $name => $size) {
            $known[] = $name; $id = $idp . '_' . substr(md5($name), 0, 6);
            $o .= '<label class="pf-chip" for="' . $id . '"><input type="checkbox" id="' . $id . '" name="platforms[]" value="' . h($name) . '"' . (in_array($name, $sel, true) ? ' checked' : '') . '><span>' . h($name) . '<small>' . h($size) . '</small></span></label>';
        }
        $o .= '</div>';
    }
    $other = implode(', ', array_diff($sel, $known));
    return $o . '<input class="pf-other" name="platform_other" maxlength="200" placeholder="Other platform or custom size, e.g. Billboard 20 × 10 ft" aria-label="Other platform or size" value="' . h($other) . '"></div>';
}
// Platform tags with sizes, for the task page.
function platform_tags(?string $s): string {
    $o = '';
    foreach (platform_list($s) as $p) { $z = platform_size($p); $o .= '<span class="tag pf-tag">' . h($p) . ($z ? ' <small>' . h($z) . '</small>' : '') . '</span>'; }
    return $o;
}

function is_internal(array $t): bool { return (int)($t['is_internal'] ?? 0) === 1; }
function is_story_reel(array $t): bool { return is_reel($t) && ($t['design_format'] ?? '') === 'story'; }
function is_carousel(array $t): bool { return !is_reel($t) && ($t['design_format'] ?? '') === 'carousel'; }
function format_label(array $t): string {
    if (is_reel($t)) return is_story_reel($t) ? 'Story reel' : 'Reel';
    if (is_carousel($t)) return 'Carousel' . ((int)($t['slide_count'] ?? 0) ? ' · ' . (int)$t['slide_count'] . ' slides' : '');
    return ($t['design_format'] ?? '') === 'static' ? 'Static post' : '';
}
// PHP lets only one request per person use the session at a time. Before slow work (Google Drive,
// WhatsApp, notifications, PostZen) we let go of it, so the person's other pages and tabs don't freeze.
function session_pause(): void { if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); }
// Run slow work (phone notifications, WhatsApp, posting) after the page has been sent, so nobody waits for it.
function after_response(callable $fn): void {
    if (PHP_SAPI === 'cli') { try { $fn(); } catch (Throwable $e) { error_log('[after] ' . $e->getMessage()); } return; }
    if (empty($GLOBALS['dw_after'])) {
        $GLOBALS['dw_after'] = [];
        register_shutdown_function(function () {
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); // save flash messages and free the session first
            if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
            elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
            ignore_user_abort(true); @set_time_limit(300);
            $t0 = microtime(true);
            foreach ($GLOBALS['dw_after'] as $f) { try { $f(); } catch (Throwable $e) { error_log('[after] ' . $e->getMessage()); } }
            if (microtime(true) - $t0 > 4) @file_put_contents(APP_ROOT . '/storage/slow.log', json_encode(['at' => date('Y-m-d H:i:s'), 'secs' => round(microtime(true) - $t0, 1), 'page' => 'background work after ' . mb_substr((string)($_SERVER['REQUEST_URI'] ?? ''), 0, 120), 'do' => (string)($_POST['do'] ?? ''), 'early_finish' => function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request')], JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
        });
    }
    $GLOBALS['dw_after'][] = $fn;
}
// Only one copy of a background job at a time (MySQL named lock, released when the request ends).
function job_lock(string $name): bool {
    try { return (int)val('SELECT GET_LOCK(?, 0)', ['dw_' . $name]) === 1; } catch (Throwable $e) { return true; }
}
function session_resume(): void { if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE && !headers_sent()) @session_start(); }

// Which board view (all, design or reels) this person last picked.
function view_type(): string {
    $g = $_GET['type'] ?? null;
    if (is_string($g) && in_array($g, ['all', 'design', 'reel', 'blog'], true)) { session_resume(); $_SESSION['view_type'] = $g; }
    return $_SESSION['view_type'] ?? 'all';
}
// Grid or list layout for job lists; remembered per person (this browser session).
function view_layout(): string {
    $g = $_GET['layout'] ?? null;
    if (is_string($g) && in_array($g, ['grid', 'list'], true)) { session_resume(); $_SESSION['view_layout'] = $g; }
    return $_SESSION['view_layout'] ?? 'grid';
}
function layout_switch(string $page, array $args = []): string {
    $cur = view_layout();
    $o = '<nav class="type-switch layout-switch" aria-label="Layout">';
    foreach (['grid' => ['Grid', 'grid'], 'list' => ['List', 'list']] as $k => [$label, $ic])
        $o .= '<a href="' . h(url($page, $args + ['layout' => $k])) . '" class="' . ($cur === $k ? 'on' : '') . '"' . ($cur === $k ? ' aria-current="true"' : '') . ' title="' . $label . ' view">' . icon($ic, 16) . '<span>' . $label . '</span></a>';
    return $o . '</nav>';
}
function type_switch(string $page, array $args = []): string {
    $cur = view_type();
    $o = '<nav class="type-switch" aria-label="Show">';
    foreach (['all' => 'All', 'design' => 'Design', 'reel' => 'Reels', 'blog' => 'Blogs'] as $k => $v) $o .= '<a href="' . h(url($page, $args + ['type' => $k])) . '" class="' . ($cur === $k ? 'on' : '') . '"' . ($cur === $k ? ' aria-current="page"' : '') . '>' . $v . '</a>';
    return $o . '</nav>';
}

function h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function url(string $page = 'board', array $args = []): string {
    $args = array_merge(['p' => $page], $args);
    return rtrim((string)cfg('app_url'), '/') . '/index.php?' . http_build_query($args);
}
function asset(string $path): string {
    $f = APP_ROOT . '/assets/' . $path;
    $v = is_file($f) ? filemtime($f) : 1;
    return rtrim((string)cfg('app_url'), '/') . '/assets/' . $path . '?v=' . $v;
}
function approval_link(string $token): string {
    $base = rtrim((string)cfg('app_url'), '/');
    return cfg('pretty_links', true) ? "$base/a/$token" : "$base/approve.php?t=$token";
}
function delivery_link(string $token): string {
    $base = rtrim((string)cfg('app_url'), '/');
    return cfg('pretty_links', true) ? "$base/d/$token" : "$base/deliver.php?t=$token";
}
function redirect(string $to): never { header('Location: ' . $to); exit; }

function flash(?string $msg = null, string $kind = 'ok') {
    session_resume();
    if ($msg !== null) { $_SESSION['flash'][] = [$kind, $msg]; return null; }
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) { session_resume(); $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">'; }
function check_csrf(): void {
    $t = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '';
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) { http_response_code(400); exit('Your session expired. Go back, refresh the page and try again.'); }
}
function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }
function post(string $k, string $default = ''): string { $v = $_POST[$k] ?? $default; return is_string($v) ? trim($v) : $default; }
function get(string $k, string $default = ''): string { $v = $_GET[$k] ?? $default; return is_string($v) ? trim($v) : $default; }

function token(int $len = 10): string {
    $chars = 'abcdefghijkmnpqrstuvwxyz23456789';
    $s = '';
    for ($i = 0; $i < $len; $i++) $s .= $chars[random_int(0, strlen($chars) - 1)];
    return $s;
}

function ago(?string $ts): string {
    if (!$ts) return '';
    $d = time() - strtotime($ts);
    if ($d < 60) return 'just now';
    if ($d < 3600) return floor($d / 60) . 'm ago';
    if ($d < 86400) return floor($d / 3600) . 'h ago';
    if ($d < 86400 * 7) return floor($d / 86400) . 'd ago';
    return date('j M', strtotime($ts));
}
function nice_time(?string $ts): string {
    if (!$ts) return '';
    $t = strtotime($ts);
    if (date('Y-m-d', $t) === date('Y-m-d')) return 'Today, ' . date('g.i a', $t);
    if (date('Y-m-d', $t) === date('Y-m-d', strtotime('-1 day'))) return 'Yesterday, ' . date('g.i a', $t);
    return date('j M, g.i a', $t);
}
function due_info(?string $date, string $stage): array {
    if (!$date) return ['No due date', 'ok'];
    if ($stage === 'posted') return ['Due ' . date('j M', strtotime($date)), 'ok'];
    $days = (int)floor((strtotime($date) - strtotime(date('Y-m-d'))) / 86400);
    if ($days < 0 || time() > strtotime($date . ' ' . cfg('due_time', '18:00'))) return ['Overdue ' . date('j M', strtotime($date)), 'late'];
    if ($days === 0) return ['Due today', 'soon'];
    if ($days <= 2) return ['Due ' . date('j M', strtotime($date)), 'soon'];
    return ['Due ' . date('j M', strtotime($date)), 'ok'];
}
// Deadline bar: fills from when the job was created to its due time (due date at the end of the working day).
function due_bar(array $t, bool $big = false): string {
    if (!$t['due_date'] || $t['stage'] === 'posted') return '';
    $start = strtotime((string)$t['created_at']);
    $due = strtotime($t['due_date'] . ' ' . cfg('due_time', '18:00'));
    if ($due <= $start) $start = $due - 3600;
    $now = time();
    $pct = max(0, min(100, ($now - $start) / ($due - $start) * 100));
    $left = $due - $now;
    $txt = due_left_text($left);
    $cls = $left < 0 ? 'over' : ($pct >= 90 ? 'red' : ($pct >= 66 ? 'amber' : 'green'));
    return '<div class="dbar ' . $cls . ($big ? ' big' : '') . '" data-start="' . $start . '" data-due="' . $due . '" title="Due ' . h(date('D j M, g.i a', $due)) . '">'
        . '<div class="dbar-track"><i style="width:' . round($pct, 1) . '%"></i></div><span class="dbar-txt">' . h($txt) . '</span></div>';
}
function due_left_text(int $s): string {
    $a = abs($s);
    $d = intdiv($a, 86400); $h = intdiv($a % 86400, 3600); $m = intdiv($a % 3600, 60);
    $t = $d ? $d . 'd ' . $h . 'h' : ($h ? $h . 'h ' . $m . 'm' : max(1, $m) . 'm');
    return $s < 0 ? 'Overdue by ' . $t : $t . ' left';
}

// One slide per file, shown as a swipeable carousel. $src gives each file's address.
function slider_html(array $files, callable $src, ?callable $extra = null): string {
    $o = '<div class="slider" data-slider><div class="slides">';
    foreach ($files as $i => $f) {
        $m = (string)$f['mime']; $u = h($src($f));
        $o .= '<figure class="slide" aria-label="Slide ' . ($i + 1) . ' of ' . count($files) . '">';
        if (str_starts_with($m, 'image/')) $o .= '<img src="' . $u . '" alt="Slide ' . ($i + 1) . '" loading="' . ($i ? 'lazy' : 'eager') . '">';
        elseif (str_starts_with($m, 'video/')) $o .= '<video src="' . $u . '" controls playsinline preload="metadata"></video>';
        else $o .= '<a class="file-chip" href="' . $u . '" target="_blank" rel="noopener">' . h($f['name']) . '</a>';
        if ($extra) $o .= $extra($f, $i, count($files));
        $o .= '</figure>';
    }
    return $o . '</div><button type="button" class="sl-prev" aria-label="Previous slide">&#8249;</button><button type="button" class="sl-next" aria-label="Next slide">&#8250;</button><div class="sl-foot"><div class="sl-dots"></div><span class="sl-count"></span></div></div>';
}

// "25 min", "3 h", "2 days" between two times
function gap_text(?string $from, ?string $to): string {
    if (!$from || !$to) return '';
    $m = max(0, (int)round((strtotime($to) - strtotime($from)) / 60));
    if ($m < 1) return 'right';
    if ($m < 60) return $m . ' min';
    if ($m < 60 * 24) return round($m / 60, 1) . ' h';
    return round($m / 1440, 1) . ' days';
}

function initials(string $name): string {
    $p = preg_split('/\s+/', trim(preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $name))) ?: [];
    $s = mb_substr($p[0] ?? '?', 0, 1) . (isset($p[1]) ? mb_substr($p[1], 0, 1) : mb_substr($p[0] ?? '', 1, 1));
    return mb_strtoupper($s);
}
function avatar_color(string $seed): string {
    $c = ['#C2410C', '#0F766E', '#4338CA', '#0E7490', '#A16207', '#BE185D', '#475569', '#15803D'];
    return $c[crc32($seed) % count($c)];
}
function avatar(string $name, int $size = 28): string {
    return '<span class="av" style="width:' . $size . 'px;height:' . $size . 'px;background:' . h(avatar_color($name)) . '" title="' . h($name) . '">' . h(initials($name)) . '</span>';
}
function safe_color(?string $c): string { return preg_match('/^#[0-9a-fA-F]{6}$/', (string)$c) ? (string)$c : '#0E7490'; }

function icon(string $name, int $size = 18): string {
    $p = [
        'board' => '<rect x="3" y="3" width="7" height="18" rx="1.5"/><rect x="14" y="3" width="7" height="11" rx="1.5"/>',
        'check' => '<path d="M9 11l3 3 8-8"/><path d="M20 12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h9"/>',
        'chat' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'folder' => '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
        'note' => '<path d="M5 3h14v12l-6 6H5z"/><path d="M13 21v-6h6"/>',
        'image' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 17-5-5-8 8"/>',
        'bulb' => '<path d="M9 18h6M10 21h4"/><path d="M12 3a6 6 0 0 0-4 10.5c.7.7 1 1.5 1 2.5h6c0-1 .3-1.8 1-2.5A6 6 0 0 0 12 3z"/>',
        'pause' => '<rect x="6" y="5" width="4" height="14" rx="1"/><rect x="14" y="5" width="4" height="14" rx="1"/>',
        'play' => '<path d="M7 5v14l12-7z"/>',
        'bell' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'back' => '<path d="M15 18l-6-6 6-6"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>',
        'ok' => '<path d="M20 6L9 17l-5-5"/>',
        'edit' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'upload' => '<path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/>',
        'download' => '<path d="M12 4v12M7 11l5 5 5-5"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/>',
        'trash' => '<path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14"/>',
        'link' => '<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>',
        'lock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'users' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        'menu' => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'chart' => '<path d="M4 20V10"/><path d="M10 20V4"/><path d="M16 20v-7"/><path d="M22 20H2"/>',
        'team' => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20.5l1.4-4.6A8 8 0 1 1 21 12z"/><circle cx="9" cy="12" r=".8" fill="currentColor"/><circle cx="13" cy="12" r=".8" fill="currentColor"/><circle cx="17" cy="12" r=".8" fill="currentColor"/>',
        'smile' => '<circle cx="12" cy="12" r="9"/><path d="M8.5 14.5a4.5 4.5 0 0 0 7 0"/><circle cx="9" cy="10" r=".9" fill="currentColor"/><circle cx="15" cy="10" r=".9" fill="currentColor"/>',
        'send' => '<path d="M4 12 20 4l-6 16-3-7-7-1z"/>',
        'event' => '<rect x="3" y="4.5" width="18" height="16.5" rx="2"/><path d="M3 9.5h18M8 2.5v4M16 2.5v4"/><circle cx="12" cy="15" r="2.2" fill="currentColor"/>',
        'pin' => '<path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
        'flag' => '<path d="M5 21V4"/><path d="M5 4h11l-2 4 2 4H5"/>',
        'sign' => '<path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z"/><path d="M14 3v5h5M8 17c1.5-2 2.5-2 3 0s1.5 1.5 3-1"/>',
        'calendar' => '<rect x="3" y="4.5" width="18" height="16.5" rx="2"/><path d="M3 9.5h18M8 2.5v4M16 2.5v4"/>',
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'list' => '<path d="M8 6h13M8 12h13M8 18h13"/><circle cx="3.5" cy="6" r="1"/><circle cx="3.5" cy="12" r="1"/><circle cx="3.5" cy="18" r="1"/>',
        'copy' => '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v1"/>',
        'wa' => '<path d="M3.5 20.5l1.3-4A8.5 8.5 0 1 1 8 19.6z"/><path d="M9 9.5c0 3 2.5 5.5 5.5 5.5l1-1.6-2-1-1 .9c-1-.4-1.9-1.3-2.3-2.3l.9-1-1-2z"/>',
        'megaphone' => '<path d="M3 11v2a1 1 0 0 0 1 1h3l6 4V6L7 10H4a1 1 0 0 0-1 1z"/><path d="M17 8.5a5 5 0 0 1 0 7"/><path d="M7 14l1.5 5h2.5l-1-4.3"/>',
        'device' => '<rect x="6" y="2.5" width="12" height="19" rx="2.5"/><path d="M11 18.5h2"/>',
        'box' => '<rect x="3" y="4" width="18" height="5" rx="1"/><path d="M5 9v9a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9"/><path d="M10 13h4"/>',
        'spark' => '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/>',
        'chev' => '<path d="M9 6l6 6-6 6"/>',
        'clip' => '<path d="M21 12.5l-8.5 8.5a5 5 0 0 1-7-7l9-9a3.5 3.5 0 0 1 5 5l-9 9a2 2 0 0 1-3-3l8.5-8.5"/>',
    ][$name] ?? '';
    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}
