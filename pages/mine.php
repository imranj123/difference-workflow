<?php
$u = require_role('admin', 'manager', 'designer');
$all = rows('SELECT t.*, b.name brand_name, b.color brand_color, b.approval_rule brand_rule, d.name designer_name, ' . job_card_sql() . ' FROM tasks t JOIN brands b ON b.id = t.brand_id LEFT JOIN users d ON d.id = t.designer_id
    WHERE t.stage <> \'posted\' ORDER BY t.urgent DESC, (t.due_date IS NULL), t.due_date, t.id');
$vt = view_type();
if ($vt !== 'all') $all = array_values(array_filter($all, fn($t) => $t['job_type'] === $vt));
$mine = array_values(array_filter($all, fn($t) => waiting_on_me($t, $u)));
$later = $u['role'] === 'designer' ? array_values(array_filter($all, fn($t) => (int)$t['designer_id'] === (int)$u['id'] && !waiting_on_me($t, $u))) : [];
$lastNote = function (array $t) {
    return row("SELECT actor, text FROM events WHERE task_id = ? AND kind = 'note' ORDER BY id DESC LIMIT 1", [$t['id']]);
};
page_start($u['role'] === 'designer' ? 'My work' : 'Waiting on me', 'mine');
$n = count($mine);
?>
<header class="top page-head"><div class="grow"><p class="muted">Hi <?= h(explode(' ', $u['name'])[0]) ?></p>
  <h1><?= $n ? $n . ' post' . ($n > 1 ? 's' : '') . ($u['role'] === 'designer' ? ' to design' : ' waiting on you') : 'You\'re all caught up' ?></h1></div><div class="top-switches"><?= layout_switch('mine') ?><?= type_switch('mine') ?></div></header>
<div class="layout-<?= view_layout() ?>">
<?php
// Group into sections in workflow order, so you can see what kind of work is waiting.
$sections = [
    'request' => ['New requests to check', 'request'], 'brief' => ['Waiting for brief approval', 'brief'],
    'design' => ['In design', 'design'], 'reel' => ['In editing', 'design'], 'blog' => ['Writing', 'design'],
    'review' => ['Waiting for your review', 'review'], 'client' => ['Send to the client', 'client'],
    'printfile' => ['Print files to prepare', 'printfile'], 'ready' => ['Ready to post', 'ready'],
];
$groups = [];
foreach ($mine as $t) $groups[$t['stage'] === 'design' ? job_kind($t) : $t['stage']][] = $t;
$card = function (array $t) use ($lastNote, $u): string {
    $note = $t['version'] > 1 || in_array($t['stage'], ['design', 'printfile'], true) ? $lastNote($t) : null;
    return job_card($t, $t['stage'], $u, $note, true, true);
};
?>
<?php if (!$mine): ?><div class="card"><p class="muted">Nothing needs you right now. New work shows up here and on WhatsApp.</p></div><?php endif; ?>
<?php if (count($groups) > 1): ?>
  <nav class="sec-jump" aria-label="Jump to section"><?php foreach ($sections as $k => [$title, $st]): if (empty($groups[$k])) continue; ?><a href="#sec-<?= $k ?>"><span class="dot" style="background:<?= STAGE_COLORS[$st] ?>"></span><?= h($title) ?> <b><?= count($groups[$k]) ?></b></a><?php endforeach; ?></nav>
<?php endif; ?>
<?php foreach ($sections as $k => [$title, $st]): if (empty($groups[$k])) continue; ?>
  <section class="mine-sec" id="sec-<?= $k ?>" aria-labelledby="h-<?= $k ?>">
    <h2 class="sec" id="h-<?= $k ?>"><span class="dot" style="background:<?= STAGE_COLORS[$st] ?>"></span><?= h($title) ?><span class="n"><?= count($groups[$k]) ?></span></h2>
    <div class="queue"><?php foreach ($groups[$k] as $t) echo $card($t); ?></div>
  </section>
<?php endforeach; ?>
</div>
<?php if ($later): ?>
  <h2 class="sec">Assigned to you, with someone else now</h2>
  <div class="queue later-q"><?php foreach ($later as $t) echo job_card($t, $t['stage'], $u); ?></div>
<?php endif; page_end();
