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
if ($filter === 'hold') $where[] = 't.on_hold = 1';
if ($filter === 'late') $where[] = 't.on_hold = 0';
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
$hold = [];
foreach ($tasks as $t) { if (!empty($t['on_hold']) && $t['stage'] !== 'posted') $hold[] = $t; else $by[$t['stage']][] = $t; }
$mine = array_filter($tasks, fn($t) => empty($t['on_hold']) && waiting_on_me($t, $u));
$late = array_filter($tasks, fn($t) => empty($t['on_hold']) && $t['stage'] !== 'posted' && $t['due_date'] && due_info($t['due_date'], $t['stage'])[1] === 'late');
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
  <a class="stat hot s-wait" href="<?= h(url('mine')) ?>"><i class="st-ic" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 13h4l2 3h4l2-3h4M4 13V7a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2z"/></svg></i><span>Waiting on you</span><b><?= $n ?></b></a>
  <div class="stat s-design"><i class="st-ic" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20h4L19 9l-4-4L4 16zM14 6l4 4"/></svg></i><span><?= $vt === 'reel' ? 'In editing' : ($vt === 'design' ? 'In design' : 'In design / editing') ?></span><b><?= count($by['design']) ?></b></div>
  <div class="stat s-client"><i class="st-ic" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 19a4 4 0 0 0-8 0M12 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6M20 18a3 3 0 0 0-3-3M4 18a3 3 0 0 1 3-3"/></svg></i><span>With clients</span><b><?= count($by['client']) ?></b></div>
  <div class="stat good s-ready"><i class="st-ic" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 12l2 2 4-4M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18"/></svg></i><span>Ready to post</span><b><?= count($by['ready']) ?></b></div>
  <a class="stat s-late <?= $late ? 'bad' : '' ?>" href="<?= h(url('board', array_filter(['brand' => $brand ?: null, 'f' => 'late']))) ?>"><i class="st-ic" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 7v5l3 2M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18"/></svg></i><span>Overdue</span><b><?= count($late) ?></b></a>
  <a class="stat s-hold" href="<?= h(url('board', array_filter(['brand' => $brand ?: null, 'f' => 'hold']))) ?>"><i class="st-ic" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 9v6M14 9v6M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18"/></svg></i><span>On hold</span><b><?= count($hold) ?></b></a>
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
    <a class="chip <?= $filter === 'hold' ? 'on' : '' ?>" href="<?= h(url('board', $base + ['f' => 'hold'])) ?>">On hold</a>
  </div>
  <?php if ($brand || $search): ?><a class="link small" href="<?= h(url('board')) ?>">Clear filters</a><?php endif; ?>
  <span class="grow"></span>
  <div class="top-switches"><?= layout_switch('board', array_filter(['brand' => $brand ?: null, 'q' => $search ?: null, 'f' => $filter ?: null])) ?><?= type_switch('board', array_filter(['brand' => $brand ?: null, 'q' => $search ?: null, 'f' => $filter ?: null])) ?></div>
</div>

<?php
// One job card; the board columns (grid) and the list rows use the same markup.
$card = fn(array $t, string $key): string => job_card($t, $key, $u);
?>
<?php if (view_layout() === 'list'): ?>
<div class="layout-list board-list">
  <?php if ($hold): ?>
    <section class="mine-sec" aria-labelledby="bl-hold">
      <h2 class="sec" id="bl-hold"><span class="dot" style="background:#64748B"></span>On hold<span class="n"><?= count($hold) ?></span></h2>
      <div class="queue"><?php foreach ($hold as $t) echo $card($t, $t['stage']); ?></div>
    </section>
  <?php endif; ?>
  <?php $shown = $hold ? 1 : 0; foreach (STAGES as $key => [$label, $owner, $hint]): if (!$by[$key]) continue; $shown++; ?>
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
      <section class="col" data-stage="<?= h($key) ?>" aria-label="<?= h($label) ?>">
        <div class="col-head"><span class="dot" style="background:<?= STAGE_COLORS[$key] ?>"></span><h2><?= h($key === 'design' ? ($vt === 'reel' ? 'In editing' : ($vt === 'design' ? 'In design' : ($vt === 'blog' ? 'Writing' : $label))) : $label) ?></h2><span class="n"><?= count($by[$key]) ?></span></div>
        <div class="col-hint"><?= $key === 'posted' ? 'Last 2 months · older ones are in <a href="' . h(url('archive')) . '">Archive</a>' : h($hint) ?></div>
        <?php foreach ($by[$key] as $t): ?>
          <?= $card($t, $key) ?>
        <?php endforeach; ?>
        <?php if (!$by[$key]): ?><div class="empty">Clear</div><?php endif; ?>
      </section>
      <?php if ($key === 'design'): ?>
      <section class="col" data-stage="hold" aria-label="On hold">
        <div class="col-head"><span class="dot" style="background:#64748B"></span><h2>On hold</h2><span class="n"><?= count($hold) ?></span></div>
        <div class="col-hint">Paused until a manager takes them off hold</div>
        <?php foreach ($hold as $t) echo $card($t, $t['stage']); ?>
        <?php if (!$hold): ?><div class="empty">Nothing paused</div><?php endif; ?>
      </section>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>
<?php page_end();
