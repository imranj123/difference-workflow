<?php
declare(strict_types=1);

function page_start(string $title, string $active = ''): void {
    $u = me();
    $flash = flash();
    $nav = [];
    if ($u) {
        try { touch_presence($u); } catch (Throwable $e) { /* not migrated yet */ }
        $chatOn = client_chat_on();
        // [key, label, icon, url, count, group]
        if ($u['role'] === 'client') {
            $nav[] = ['approvals', 'My approvals', 'check', url('approvals'), 0, ''];
            if ($chatOn) $nav[] = ['chat', 'Chat', 'chat', url('chat'), 0, ''];
        } else {
            $isLead = in_array($u['role'], ['admin', 'manager'], true);
            $nav[] = ['board', 'Board', 'board', url('board'), 0, ''];
            $nav[] = ['mine', $u['role'] === 'designer' ? 'My work' : 'Waiting on me', 'check', url('mine'), count_waiting($u), ''];
            $nav[] = ['events', 'Team calendar', 'event', url('events'), 0, ''];
            $nav[] = ['team', 'Team chat', 'team', url('team'), (function () use ($u) { try { return team_unread_total($u); } catch (Throwable $e) { return 0; } })(), 'Messages'];
            if ($chatOn) $nav[] = ['chat', 'Client chat', 'chat', url('chat'), unread_total($u), 'Messages'];
            $nav[] = ['alerts', 'WhatsApp alerts', 'wa', url('alerts'), 0, 'Messages'];
            if ($isLead) $nav[] = ['campaigns', 'Campaigns', 'flag', url('campaigns'), (function () use ($u) { try { return (int)val($u['role'] === 'admin' ? "SELECT COUNT(*) FROM campaigns WHERE status = 'approval'" : "SELECT COUNT(*) FROM campaigns WHERE status = 'planning' AND approval_note IS NOT NULL AND manager_id = ?", $u['role'] === 'admin' ? [] : [$u['id']]); } catch (Throwable $e) { return 0; } })(), 'Clients'];
            $wanted = count(ideas_wanted($u));
            if ($isLead || $wanted || (function () use ($u) { try { return (bool)val('SELECT 1 FROM idea_people WHERE user_id = ? LIMIT 1', [$u['id']]); } catch (Throwable $e) { return false; } })()) $nav[] = ['ideas', 'Ideation', 'bulb', url('ideas'), $wanted, 'Clients'];
            if ($isLead) $nav[] = ['calendars', 'Content calendars', 'calendar', url('calendars'), 0, 'Clients'];
            if ($isLead) $nav[] = ['reports', 'Posting reports', 'chart', url('reports'), 0, 'Clients'];
            if ($u['role'] === 'admin') $nav[] = ['onboard', 'Client onboarding', 'sign', url('onboard'), (function () { try { return (int)val("SELECT COUNT(*) FROM agreements WHERE status = 'signed' AND brand_id IS NULL"); } catch (Throwable $e) { return 0; } })(), 'Clients'];
            if ($isLead && setting('files_page_on', '0') === '1') $nav[] = ['files', 'Send & request files', 'clip', url('files'), (function () use ($u) { try { return (int)val("SELECT COUNT(*) FROM file_shares WHERE created_by = ? AND kind = 'request' AND status = 'open' AND received_at IS NOT NULL AND received_at > COALESCE(seen_at, '2000-01-01')", [$u['id']]); } catch (Throwable $e) { return 0; } })(), 'Clients'];
            $nav[] = ['finals', 'Monthly finals', 'folder', url('finals'), 0, 'Clients'];
            $nav[] = ['archive', 'Archive', 'box', url('archive'), 0, 'Clients'];
            if ($u['role'] === 'admin') {
                $nav[] = ['analytics', 'Team analytics', 'chart', url('analytics'), 0, 'Admin'];
                $nav[] = ['announce', 'Announcements', 'megaphone', url('announce'), 0, 'Admin'];
                $nav[] = ['settings', 'Settings', 'settings', url('settings'), 0, 'Admin'];
            }
            maybe_monthly_report();
            event_reminders();
        }
    }
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0F172A">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Workflow">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<link rel="apple-touch-icon" href="<?= h(rtrim((string)cfg('app_url'), '/') . '/assets/icon-180.png') ?>">
<link rel="icon" type="image/png" sizes="128x128" href="<?= h(rtrim((string)cfg('app_url'), '/') . '/assets/logo-128.png') ?>">
<title><?= h($title) ?> · <?= h(cfg('app_name')) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= h(asset('app.css')) ?>">
<link rel="manifest" href="<?= h(rtrim((string)cfg('app_url'), '/') . '/manifest.json') ?>">
</head>
<body>
<?php if ($u): ?>
<div class="shell">
  <nav class="side" aria-label="Main">
    <div class="side-top">
      <a class="logo" href="<?= h(url($u['role'] === 'client' ? 'approvals' : 'board')) ?>"><img class="mark" src="<?= h(rtrim((string)cfg('app_url'), '/') . '/assets/logo-128.png') ?>" alt=""><span><?= h(cfg('app_name')) ?></span></a>
      <button class="menu-btn" type="button" aria-label="Menu" aria-expanded="false" data-menu><?= icon('menu', 22) ?></button>
    </div>
    <div class="side-links" id="sideLinks">
      <?php $grp = null; foreach ($nav as $n): if ($n[5] !== $grp): $grp = $n[5]; ?><?php if ($grp !== ''): ?><div class="side-label"><?= h($grp) ?></div><?php endif; ?><?php endif; ?>
        <a href="<?= h($n[3]) ?>" class="nav-a<?= $active === $n[0] ? ' on' : '' ?>"<?= $active === $n[0] ? ' aria-current="page"' : '' ?>><?= icon($n[2]) ?><span class="nl"><?= h($n[1]) ?></span><?php if (!empty($n[4])): ?><span class="count<?= $n[0] === 'mine' ? ' calm' : '' ?>"><?= (int)$n[4] ?></span><?php endif; ?></a>
      <?php endforeach; ?>
      <?php if ($u['role'] !== 'client'): $bs = rows("SELECT b.id, b.name, b.color, (SELECT COUNT(*) FROM tasks t WHERE t.brand_id = b.id AND t.stage <> 'posted') n FROM brands b WHERE b.active = 1 ORDER BY b.name"); if ($bs): ?>
        <details class="side-fold" data-fold="brands" open>
          <summary class="side-label">Brands <span class="side-n"><?= count($bs) ?></span><?= icon('chev', 14) ?></summary>
          <div class="side-brands">
          <?php foreach ($bs as $b): ?>
            <a href="<?= h(url('board', ['brand' => $b['id']])) ?>" class="nav-a nav-brand<?= ($active === 'board' && (int)get('brand') === (int)$b['id']) ? ' on' : '' ?>"><?= brand_mark((int)$b['id'], $b['color'], 20) ?><span class="nl"><?= h($b['name']) ?></span><?php if ($b['n']): ?><span class="muted-n" title="Open jobs"><?= (int)$b['n'] ?></span><?php endif; ?></a>
          <?php endforeach; ?>
          </div>
        </details>
      <?php endif; endif; ?>
      <?php if ($u['role'] === 'admin'): $team = team_presence(); $nOn = count(array_filter($team, fn($p) => $p['online'])); ?>
        <details class="side-fold" data-fold="team">
          <summary class="side-label">Team <span class="pres-count" id="presCount"><?= $nOn ?> online</span><?= icon('chev', 14) ?></summary>
          <ul class="presence" id="presence" aria-live="polite">
            <?php foreach ($team as $p): ?><li class="<?= $p['online'] ? 'on' : 'off' ?>" title="<?= h($p['name'] . ' · ' . $p['role'] . ' · ' . $p['text']) ?>"><i aria-hidden="true"></i><span class="pn"><?= h($p['name']) ?></span><small><?= h($p['online'] ? 'Online' : preg_replace('/^Away · (seen )?/', '', $p['text'])) ?></small></li><?php endforeach; ?>
          </ul>
        </details>
      <?php endif; ?>
      <div class="side-me">
        <span class="av" style="background:<?= h(avatar_color($u['name'])) ?>"><?= h(initials($u['name'])) ?></span>
        <div class="grow"><b><?= h($u['name']) ?></b><small><?= h(ROLES[$u['role']]) ?></small></div>
        <?php if ($u['role'] !== 'client'): ?><a class="icon-btn<?= $active === 'device' ? ' on' : '' ?>" href="<?= h(url('device')) ?>" aria-label="App and notifications" title="App and notifications"><?= icon('device') ?></a><?php endif; ?>
        <form method="post" action="<?= h(url('logout')) ?>"><?= csrf_field() ?><button class="icon-btn" aria-label="Sign out" title="Sign out"><?= icon('logout') ?></button></form>
      </div>
    </div>
  </nav>
  <main class="main">
<?php else: ?>
<main class="bare">
<?php endif; ?>
<?php if ($u && $u['role'] !== 'client'): $urg = my_urgent($u); ?>
  <div class="urgent-bar" id="urgentBar"<?= $urg ? '' : ' hidden' ?> role="alert">
    <b><?= count($urg) ?> urgent job<?= count($urg) === 1 ? '' : 's' ?> waiting on you:</b>
    <ul id="urgentList" class="bul-list"><?php foreach ($urg as $x): ?><li><a href="<?= h(url('task', ['id' => $x['id']])) ?>"><?= h($x['title']) ?></a></li><?php endforeach; ?></ul>
  </div>
<?php endif; ?>
<?php if ($u && $u['role'] !== 'client'): $qs = my_questions($u); $as = my_answers($u); ?>
  <div class="q-bar" id="qBar"<?= $qs || $as ? '' : ' hidden' ?> role="status">
    <span id="qList"><?php foreach ($qs as $x): ?><a href="<?= h(url('task', ['id' => $x['task_id']])) ?>#questions"><b><?= h($x['asker']) ?></b> asked about <?= h($x['title']) ?></a><?php endforeach; ?><?php foreach ($as as $x): ?><a href="<?= h(url('task', ['id' => $x['task_id']])) ?>#questions"><b><?= h($x['answerer'] ?? '') ?></b> answered your question on <?= h($x['title']) ?></a><?php endforeach; ?></span>
  </div>
<?php endif; ?>
<?php foreach ($flash as [$k, $m]): ?><div class="flash <?= h($k) ?>" role="status"><?= h($m) ?></div><?php endforeach; ?>
<?php
}

function page_end(): void {
    $u = me();
    ?>
  </main>
<?php if ($u): ?></div><?php endif; ?>
<script>window.DW = <?= json_encode(['csrf' => csrf_token(), 'base' => rtrim((string)cfg('app_url'), '/'), 'uid' => (int)(me()['id'] ?? 0)]) ?>;</script>
<?php if ($u): $anns = pending_announcements($u); ?>
<div class="ann-modal" id="annModal"<?= $anns ? '' : ' hidden' ?> role="dialog" aria-modal="true" aria-labelledby="annTitle">
  <div class="ann-box">
    <div class="ann-kicker"><?= icon('bell', 18) ?>Announcement<span id="annCount"></span></div>
    <h2 id="annTitle"><?= h($anns[0]['title'] ?? '') ?></h2>
    <div class="ann-meta muted small" id="annMeta"><?= $anns ? h(($anns[0]['author'] ?? 'Admin') . ' · ' . nice_time($anns[0]['created_at'])) : '' ?></div>
    <div class="ann-body" id="annBody"><?= $anns ? nl2br(h($anns[0]['body'])) : '' ?></div>
    <button type="button" class="btn pri big" id="annAck" data-id="<?= (int)($anns[0]['id'] ?? 0) ?>"><?= icon('ok', 18) ?>Acknowledge</button>
  </div>
</div>
<?php endif; ?>
<div class="notif-ask" id="notifAsk" hidden role="dialog" aria-label="Desktop notifications"><b>Get desktop notifications?</b><p>See new jobs, approvals and client changes as a pop-up on your computer, even when the app isn't open.</p><div class="actions"><button type="button" class="btn pri sm" data-on>Turn on</button><button type="button" class="btn sm" data-later>Not now</button></div></div>
<div class="popup" id="popup" hidden role="alert"><button type="button" class="icon-btn pop-x" aria-label="Close">&times;</button><b id="popTitle"></b><div id="popText"></div><a class="btn pri sm" id="popGo" href="#">Open</a></div>
<script src="<?= h(asset('slider.js')) ?>"></script>
<script src="<?= h(asset('app.js')) ?>"></script>
</body>
</html>
<?php
}

function count_waiting(array $u): int {
    return match ($u['role']) {
        'admin' => (int)val("SELECT COUNT(*) FROM tasks WHERE stage IN ('brief','review') OR (stage IN ('design','printfile') AND designer_id = ?)", [$u['id']]),
        'manager' => (int)val("SELECT COUNT(*) FROM tasks t WHERE t.stage IN ('request','ready') OR (t.stage IN ('design','printfile') AND t.designer_id = ?)
            OR (t.stage = 'review' AND t.brand_id IN (SELECT id FROM brands WHERE manager_id = " . (int)$u['id'] . "))
            OR (t.stage = 'client' AND EXISTS (SELECT 1 FROM approvals a WHERE a.task_id = t.id AND a.version = t.version AND a.status = 'pending' AND a.forwarded_from IS NULL AND a.sent_at IS NULL))", [$u['id']]),
        'designer' => (int)val("SELECT COUNT(*) FROM tasks WHERE stage IN ('design','printfile') AND designer_id = ?", [$u['id']]),
        default => 0,
    };
}

function client_chat_on(): bool { return setting('client_chat_on', '0') === '1'; }
function unread_total(array $u): int {
    $chans = $u['role'] === 'client' ? "m.channel = 'client' AND m.brand_id = " . (int)$u['brand_id'] : '1=1';
    return (int)val("SELECT COUNT(*) FROM messages m LEFT JOIN chat_reads r ON r.user_id = ? AND r.brand_id = m.brand_id AND r.channel = m.channel
        WHERE $chans AND m.id > COALESCE(r.last_id, 0) AND (m.user_id IS NULL OR m.user_id <> ?)", [$u['id'], $u['id']]);
}

function stage_pill(string $stage, bool $print = false, bool|string $reel = false): string {
    return '<span class="pill" style="--c:' . STAGE_COLORS[$stage] . '"><i></i>' . h(stage_label($stage, $print, $reel)) . '</span>';
}
function brand_tag(array $t): string {
    return '<span class="brand">' . brand_mark((int)$t['brand_id'], $t['brand_color'], 16) . h($t['brand_name']) . '</span>';
}

// Extra columns the job card needs, for a query on tasks t.
function job_card_sql(): string {
    return "(SELECT COUNT(*) FROM approvals a WHERE a.task_id = t.id AND a.version = t.version AND a.status = 'approved' AND a.forwarded_from IS NULL) appr_yes,
    (SELECT COUNT(*) FROM approvals a WHERE a.task_id = t.id AND a.version = t.version AND a.status IN ('approved','pending') AND a.forwarded_from IS NULL AND a.role = 'approve') appr_all,
    (SELECT CONCAT(f.id, '|', COALESCE(f.mime, ''), '|', f.version) FROM task_files f WHERE f.task_id = t.id AND f.kind = 'art' AND f.version <= t.version ORDER BY f.version DESC, (f.mime LIKE 'image/%') DESC, COALESCE(f.sort, f.id), f.id LIMIT 1) thumb,
    (SELECT COUNT(*) FROM task_files f WHERE f.task_id = t.id AND f.kind = 'art' AND f.version = t.version) art_n";
}

// One job card (board and Waiting on me). $t needs thumb, art_n, appr_yes and appr_all from job_card_sql().
function job_card(array $t, string $key, array $u, ?array $note = null, bool $platforms = false, bool $onMine = false): string {
    [$due, $dk] = due_info($t['due_date'], $t['stage']);
    $live = $t['stage'] !== 'posted';
    $urgent = (int)$t['urgent'] && $live;
    $mine = !$onMine && waiting_on_me($t, $u);
    $dueAt = $t['due_date'] ? strtotime($t['due_date'] . ' ' . cfg('due_time', '18:00')) : null;
    $left = $dueAt && $live ? $dueAt - time() : null;
    $short = function (int $s): string { $a = abs($s); $d = intdiv($a, 86400); $h = intdiv($a % 86400, 3600); $m = intdiv($a % 3600, 60); return $d ? $d . ($d === 1 ? ' day' : ' days') : ($h ? $h . 'h' . ($h < 6 && $m ? ' ' . $m . 'm' : '') : max(1, $m) . 'm'); };
    $when = $left === null ? '' : ($left < 0 ? $short($left) . ' late' : $short($left) . ' left');
    $label = stage_label($t['stage'], (int)$t['is_print'] === 1, job_kind($t));
    if ((int)($t['on_hold'] ?? 0) && $live) { $st = 'On hold' . ($t['hold_note'] ? ' · ' . $t['hold_note'] : ''); $tone = 'hold'; $urgent = false; $mine = false; }
    elseif ($urgent) { $st = 'Urgent' . ($when ? ' · ' . $when : ''); $tone = 'bad'; }
    elseif ($onMine) { $st = $when !== '' ? $when : 'No due date'; $tone = $left === null ? 'calm' : ($left < 0 ? 'bad' : ($left < 86400 ? 'hot' : 'calm')); }
    elseif ($mine) { $st = 'Your turn' . ($when ? ' · ' . $when : ''); $tone = $left !== null && $left < 0 ? 'bad' : 'hot'; }
    elseif ($left !== null && $left < 0) { $st = $label . ' · ' . $when; $tone = 'bad'; }
    elseif ($key === 'client' && $t['appr_all']) { $st = 'Client · ' . (int)$t['appr_yes'] . '/' . (task_rule($t) === 'any' ? '1' : (int)$t['appr_all']) . ' approved'; $tone = 'calm'; }
    elseif ($key === 'posted') { $st = $label . ($t['posted_at'] ? ' · ' . date('j M', strtotime((string)$t['posted_at'])) : ''); $tone = 'calm'; }
    else { $st = $label . ($when ? ' · ' . $when : ''); $tone = 'calm'; }
    $steps = task_steps((int)$t['is_print'] === 1, is_internal($t));
    $pi = array_search($t['stage'], $steps, true);
    $pct = $t['stage'] === 'posted' ? 100 : (int)round(((int)$pi + .5) / max(1, count($steps)) * 100);
    $kind = is_reel($t) ? (is_story_reel($t) ? 'Story reel' : 'Reel') : (is_blog($t) ? 'Blog' : ((int)$t['is_print'] ? 'Print' : (is_carousel($t) ? 'Carousel' : 'Post')));
    // Preview: the newest artwork (a reel's cover image comes before its video)
    $th = $t['thumb'] ? explode('|', (string)$t['thumb'], 3) : null;
    $showThumb = $th && view_layout() !== 'list';
    $isVid = $th && str_starts_with((string)$th[1], 'video/');
    $artN = (int)$t['art_n'];
    ob_start(); ?>
          <a class="tcard tc2 tone-<?= $tone ?><?= view_layout() === 'list' ? ' qcard' : '' ?><?= $mine ? ' mine' : '' ?><?= $urgent ? ' urgent' : '' ?>" href="<?= h(url('task', ['id' => $t['id']])) ?>" style="--sc:<?= h(STAGE_COLORS[$t['stage']] ?? '#64748B') ?>">
            <span class="tc-body">
              <span class="tc-meta2"><?= brand_mark((int)$t['brand_id'], $t['brand_color'], 20) ?><span class="tc-brand"><?= h($t['brand_name']) ?></span>
                <?php $owner = in_array($t['stage'], ['client', 'ready'], true) ? (brand_manager_name((int)$t['brand_id']) ?: $t['designer_name']) : $t['designer_name']; if ($owner): ?><?= avatar($owner, 22) ?><?php endif; ?></span>
              <?php if ($showThumb): ?>
              <span class="tc-thumb<?= is_reel($t) ? ' tall' : '' ?>"><img src="<?= h(rtrim((string)cfg('app_url'), '/') . '/thumb.php?id=' . (int)$th[0]) ?>" alt="" loading="lazy" decoding="async" onerror="this.parentNode.classList.add('none')">
                <?php if ($isVid || is_reel($t)): ?><span class="tc-play" aria-hidden="true"><svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M7 5v14l12-7z"/></svg></span><?php endif; ?>
                <?php if (is_carousel($t) && $artN > 1): ?><span class="tc-badge">1 / <?= $artN ?></span><?php endif; ?>
                <?php if ((int)$th[2] !== (int)$t['version']): ?><span class="tc-badge old">v<?= (int)$th[2] ?></span><?php endif; ?>
              </span>
            <?php endif; ?>
              <strong><?= h($t['title']) ?></strong>
              <span class="tc-pills"><span class="tc-type k-<?= strtolower(str_replace(' ', '', $kind)) ?>"><?= is_internal($t) ? 'Internal · ' : '' ?><?= h($kind) ?> v<?= (int)$t['version'] ?></span></span>
              <span class="tc-st"><span class="tc-dot"><?php if ($urgent): ?><i class="tc-ping"></i><?php endif; ?></span><span class="tc-stt"><?= h($st) ?></span></span>
              <?php $brief = trim(preg_replace('/\s+/u', ' ', preg_replace('/^From the .{3,40} content calendar: .*?, posting on [^.]*\.\s*/su', '', (string)($t['brief'] ?? '')))); if ($brief !== ''): ?><span class="tc-brief"><?= h(mb_strimwidth($brief, 0, 220, '…')) ?></span><?php endif; ?>
              <?php if ($urgent && $t['urgent_note']): ?><span class="tc-note"><?= h(mb_strimwidth((string)$t['urgent_note'], 0, 60, '…')) ?></span><?php endif; ?>
              <?php if ($note): ?><span class="tc-quote"><b><?= h($note['actor']) ?>:</b> <?= h(mb_strimwidth((string)$note['text'], 0, 140, '…')) ?></span><?php endif; ?>
              <?php if ($platforms && trim((string)$t['platform']) !== ''): ?><span class="tc-plat"><?= h((string)$t['platform']) ?></span><?php endif; ?>
              <?php if ((int)$t['late_changes'] > 0): ?><span class="appr-mini late">Changed after approval ×<?= (int)$t['late_changes'] ?></span><?php endif; ?>
              <span class="tc-progrow" aria-hidden="true"><span class="tc-prog"><i style="width:<?= $pct ?>%"></i></span><span class="tc-pct"><?= $pct ?>%</span></span>
            </span>
          </a>
<?php return (string)ob_get_clean();
}
