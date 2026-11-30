<?php
$u = require_role('admin', 'manager', 'designer');
$brand = (int)get('brand');
$search = get('q');
$filter = get('f');
$vt = view_type();
$where = ['1=1'];
$args = [];
if ($brand) { $where[] = 't.brand_id = ?'; $args[] = $brand; }
if ($vt !== 'all') { $where[] = 't.job_type = ?'; $args[] = $vt; }
if ($search !== '') { $where[] = '(t.title LIKE ? OR t.brief LIKE ? OR b.name LIKE ?)'; $s = '%' . $search . '%'; array_push($args, $s, $s, $s); }
if ($filter === 'week') $where[] = "t.due_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY) AND t.stage <> 'posted'";
if ($filter === 'late') $where[] = "(t.due_date < CURDATE() OR (t.due_date = CURDATE() AND CURTIME() > '" . preg_replace('/[^0-9:]/', '', (string)cfg('due_time', '18:00')) . "')) AND t.stage <> 'posted'";
$where[] = "(t.stage <> 'posted' OR t.posted_at > DATE_SUB(NOW(), INTERVAL " . ARCHIVE_DAYS . " DAY))";
$tasks = rows('SELECT t.*, b.name brand_name, b.color brand_color, b.approval_rule brand_rule, d.name designer_name,
    (SELECT COUNT(*) FROM approvals a WHERE a.task_id = t.id AND a.version = t.version AND a.status = \'approved\' AND a.forwarded_from IS NULL) appr_yes,
    (SELECT COUNT(*) FROM approvals a WHERE a.task_id = t.id AND a.version = t.version AND a.status IN (\'approved\',\'pending\') AND a.forwarded_from IS NULL AND a.role = \'approve\') appr_all,
    (SELECT CONCAT(f.id, \'|\', COALESCE(f.mime, \'\'), \'|\', f.version) FROM task_files f WHERE f.task_id = t.id AND f.kind = \'art\' AND f.version <= t.version ORDER BY f.version DESC, (f.mime LIKE \'image/%\') DESC, COALESCE(f.sort, f.id), f.id LIMIT 1) thumb,
    (SELECT COUNT(*) FROM task_files f WHERE f.task_id = t.id AND f.kind = \'art\' AND f.version = t.version) art_n
    FROM tasks t JOIN brands b ON b.id = t.brand_id LEFT JOIN users d ON d.id = t.designer_id
    WHERE ' . implode(' AND ', $where) . ' ORDER BY t.urgent DESC, (t.due_date IS NULL), t.due_date, t.id', $args);

$by = array_fill_keys(array_keys(STAGES), []);
foreach ($tasks as $t) $by[$t['stage']][] = $t;
$mine = array_filter($tasks, fn($t) => waiting_on_me($t, $u));
$late = array_filter($tasks, fn($t) => $t['stage'] !== 'posted' && $t['due_date'] && due_info($t['due_date'], $t['stage'])[1] === 'late');
$bname = $brand ? val('SELECT name FROM brands WHERE id = ?', [$brand]) : null;
$n = count($mine);

page_start('Board', 'board');
?>
<header class="top page-head">
  <div class="grow">
    <h1><?= $n ? $n . ' post' . ($n > 1 ? 's are' : ' is') . ' waiting on you' : 'Nothing is waiting on you' ?></h1>
    <p class="muted"><?= h(date('l j F')) ?>. <?php $live = count(array_filter($tasks, fn($t) => $t['stage'] !== 'posted')); ?><?= $live ?> post<?= $live === 1 ? '' : 's' ?> in production<?= $bname ? ' for ' . h($bname) : '' ?>.</p>
  </div>
  <?php if ($u['role'] !== 'designer'): ?><a class="btn pri" href="<?= h(url('new', $brand ? ['brand' => $brand] : [])) ?>"><?= icon('plus', 16) ?>New <?= $vt === 'reel' ? 'reel' : ($vt === 'blog' ? 'blog' : 'request') ?></a><?php endif; ?>
</header>

<section class="stats sum-strip" aria-label="Who has what">
  <a class="stat hot" href="<?= h(url('mine')) ?>"><span>Waiting on you</span><b><?= $n ?></b></a>
  <div class="stat"><span><?= $vt === 'reel' ? 'In editing' : ($vt === 'design' ? 'In design' : 'In design / editing') ?></span><b><?= count($by['design']) ?></b></div>
  <div class="stat"><span>With clients</span><b><?= count($by['client']) ?></b></div>
  <div class="stat good"><span>Ready to post</span><b><?= count($by['ready']) ?></b></div>
  <a class="stat <?= $late ? 'bad' : '' ?>" href="<?= h(url('board', array_filter(['brand' => $brand ?: null, 'f' => 'late']))) ?>"><span>Overdue</span><b><?= count($late) ?></b></a>
</section>

<div class="toolbar">
  <form class="search" method="get" action="<?= h(rtrim((string)cfg('app_url'), '/') . '/index.php') ?>" role="search">
    <input type="hidden" name="p" value="board"><?php if ($brand): ?><input type="hidden" name="brand" value="<?= $brand ?>"><?php endif; ?>
    <?= icon('search', 16) ?><input name="q" value="<?= h($search) ?>" placeholder="Search posts, brands" aria-label="Search posts">
  </form>
  <div class="chips seg" role="group" aria-label="Due">
    <?php $base = array_filter(['brand' => $brand ?: null, 'q' => $search ?: null]); ?>
    <a class="chip <?= $filter === '' ? 'on' : '' ?>" href="<?= h(url('board', $base)) ?>">All</a>
    <a class="chip <?= $filter === 'week' ? 'on' : '' ?>" href="<?= h(url('board', $base + ['f' => 'week'])) ?>">Due this week</a>
    <a class="chip <?= $filter === 'late' ? 'on' : '' ?>" href="<?= h(url('board', $base + ['f' => 'late'])) ?>">Overdue</a>
  </div>
  <?php if ($brand || $search): ?><a class="link small" href="<?= h(url('board')) ?>">Clear filters</a><?php endif; ?>
  <span class="grow"></span>
  <div class="top-switches"><?= layout_switch('board', array_filter(['brand' => $brand ?: null, 'q' => $search ?: null, 'f' => $filter ?: null])) ?><?= type_switch('board', array_filter(['brand' => $brand ?: null, 'q' => $search ?: null, 'f' => $filter ?: null])) ?></div>
</div>

<?php
// One job card; the board columns (grid) and the list rows use the same markup.
$card = function (array $t, string $key) use ($u): string {
    [$due, $dk] = due_info($t['due_date'], $t['stage']);
    $live = $t['stage'] !== 'posted';
    $urgent = (int)$t['urgent'] && $live;
    $mine = waiting_on_me($t, $u);
    $dueAt = $t['due_date'] ? strtotime($t['due_date'] . ' ' . cfg('due_time', '18:00')) : null;
    $left = $dueAt && $live ? $dueAt - time() : null;
    $short = function (int $s): string { $a = abs($s); $d = intdiv($a, 86400); $h = intdiv($a % 86400, 3600); $m = intdiv($a % 3600, 60); return $d ? $d . ($d === 1 ? ' day' : ' days') : ($h ? $h . 'h' . ($h < 6 && $m ? ' ' . $m . 'm' : '') : max(1, $m) . 'm'); };
    $when = $left === null ? '' : ($left < 0 ? $short($left) . ' late' : $short($left) . ' left');
    $label = stage_label($t['stage'], (int)$t['is_print'] === 1, job_kind($t));
    if ($urgent) { $st = 'Urgent' . ($when ? ' · ' . $when : ''); $tone = 'bad'; }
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
            <?php if ($showThumb): ?>
              <span class="tc-thumb<?= is_reel($t) ? ' tall' : '' ?>"><img src="<?= h(rtrim((string)cfg('app_url'), '/') . '/thumb.php?id=' . (int)$th[0]) ?>" alt="" loading="lazy" decoding="async" onerror="this.parentNode.classList.add('none')">
                <?php if ($isVid || is_reel($t)): ?><span class="tc-play" aria-hidden="true"><svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M7 5v14l12-7z"/></svg></span><?php endif; ?>
                <?php if (is_carousel($t) && $artN > 1): ?><span class="tc-badge">1 / <?= $artN ?></span><?php endif; ?>
                <?php if ((int)$th[2] !== (int)$t['version']): ?><span class="tc-badge old">v<?= (int)$th[2] ?></span><?php endif; ?>
              </span>
            <?php endif; ?>
            <span class="tc-body">
              <span class="tc-st"><span class="tc-dot"><?php if ($urgent): ?><i class="tc-ping"></i><?php endif; ?></span><span class="tc-stt"><?= h($st) ?></span><span class="tc-kind"><?= is_internal($t) ? 'Internal · ' : '' ?><?= $kind !== 'Post' ? h($kind) . ' ' : '' ?>v<?= (int)$t['version'] ?></span></span>
              <strong><?= h($t['title']) ?></strong>
              <?php if ($urgent && $t['urgent_note']): ?><span class="tc-note"><?= h(mb_strimwidth((string)$t['urgent_note'], 0, 60, '…')) ?></span><?php endif; ?>
              <?php if ((int)$t['late_changes'] > 0): ?><span class="appr-mini late">Changed after approval ×<?= (int)$t['late_changes'] ?></span><?php endif; ?>
              <span class="tc-meta2"><?= brand_mark((int)$t['brand_id'], $t['brand_color'], 18) ?><span class="tc-brand"><?= h($t['brand_name']) ?></span>
                <?php if ($t['designer_name']): ?><?= avatar($t['designer_name'], 22) ?><?php endif; ?></span>
            </span>
            <span class="tc-prog" aria-hidden="true"><i style="width:<?= $pct ?>%"></i></span>
          </a>
<?php return (string)ob_get_clean();
};
?>
<?php if (view_layout() === 'list'): ?>
<div class="layout-list board-list">
  <?php $shown = 0; foreach (STAGES as $key => [$label, $owner, $hint]): if (!$by[$key]) continue; $shown++; ?>
    <section class="mine-sec" aria-labelledby="bl-<?= $key ?>">
      <h2 class="sec" id="bl-<?= $key ?>"><span class="dot" style="background:<?= STAGE_COLORS[$key] ?>"></span><?= h($key === 'design' ? ($vt === 'reel' ? 'In editing' : ($vt === 'design' ? 'In design' : ($vt === 'blog' ? 'Writing' : $label))) : $label) ?><span class="n"><?= count($by[$key]) ?></span><?php if ($key === 'posted'): ?><span class="muted small">last 2 months · older in <a href="<?= h(url('archive')) ?>">Archive</a></span><?php endif; ?></h2>
      <div class="queue"><?php foreach ($by[$key] as $t) echo $card($t, $key); ?></div>
    </section>
  <?php endforeach; if (!$shown): ?><div class="card"><p class="muted">Nothing matches.</p></div><?php endif; ?>
</div>
<?php else: ?>
<div class="board-wrap">
  <div class="board">
    <?php foreach (STAGES as $key => [$label, $owner, $hint]): ?>
      <section class="col" aria-label="<?= h($label) ?>">
        <div class="col-head"><span class="dot" style="background:<?= STAGE_COLORS[$key] ?>"></span><h2><?= h($key === 'design' ? ($vt === 'reel' ? 'In editing' : ($vt === 'design' ? 'In design' : ($vt === 'blog' ? 'Writing' : $label))) : $label) ?></h2><span class="n"><?= count($by[$key]) ?></span></div>
        <div class="col-hint"><?= $key === 'posted' ? 'Last 2 months · older ones are in <a href="' . h(url('archive')) . '">Archive</a>' : h($hint) ?></div>
        <?php foreach ($by[$key] as $t): ?>
          <?= $card($t, $key) ?>
        <?php endforeach; ?>
        <?php if (!$by[$key]): ?><div class="empty">Clear</div><?php endif; ?>
      </section>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>
<?php page_end();
