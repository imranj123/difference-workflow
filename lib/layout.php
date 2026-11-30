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
            if ($isLead) $nav[] = ['calendars', 'Content calendars', 'calendar', url('calendars'), 0, 'Clients'];
            if ($u['role'] === 'admin') $nav[] = ['onboard', 'Client onboarding', 'sign', url('onboard'), (function () { try { return (int)val("SELECT COUNT(*) FROM agreements WHERE status = 'signed' AND brand_id IS NULL"); } catch (Throwable $e) { return 0; } })(), 'Clients'];
            if ($isLead) $nav[] = ['files', 'Send & request files', 'clip', url('files'), (function () use ($u) { try { return (int)val("SELECT COUNT(*) FROM file_shares WHERE created_by = ? AND kind = 'request' AND status = 'open' AND received_at IS NOT NULL AND received_at > COALESCE(seen_at, '2000-01-01')", [$u['id']]); } catch (Throwable $e) { return 0; } })(), 'Clients'];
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
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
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
        <a href="<?= h($n[3]) ?>" class="nav-a<?= $active === $n[0] ? ' on' : '' ?>"<?= $active === $n[0] ? ' aria-current="page"' : '' ?>><?= icon($n[2]) ?><span class="nl"><?= h($n[1]) ?></span><?php if (!empty($n[4])): ?><span class="count"><?= (int)$n[4] ?></span><?php endif; ?></a>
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
    <span id="urgentList"><?php foreach ($urg as $i => $x): ?><?= $i ? ', ' : '' ?><a href="<?= h(url('task', ['id' => $x['id']])) ?>"><?= h($x['title']) ?></a><?php endforeach; ?></span>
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
<script>window.DW = <?= json_encode(['csrf' => csrf_token(), 'base' => rtrim((string)cfg('app_url'), '/')]) ?>;</script>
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
<div class="popup" id="popup" hidden role="alert"><button type="button" class="icon-btn pop-x" aria-label="Close">&times;</button><b id="popTitle"></b><p id="popText"></p><a class="btn pri sm" id="popGo" href="#">Open</a></div>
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
