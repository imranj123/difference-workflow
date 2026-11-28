<?php
$u = require_role('admin', 'manager', 'designer');
$all = rows('SELECT t.*, b.name brand_name, b.color brand_color, b.approval_rule brand_rule, d.name designer_name FROM tasks t JOIN brands b ON b.id = t.brand_id LEFT JOIN users d ON d.id = t.designer_id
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
$card = function (array $t) use ($lastNote): string {
    [$due, $dk] = due_info($t['due_date'], $t['stage']); $note = $t['version'] > 1 || in_array($t['stage'], ['design', 'printfile'], true) ? $lastNote($t) : null;
    ob_start(); ?>
    <a class="card qcard <?= $t['version'] > 1 && $t['stage'] === 'design' ? 'changes' : '' ?><?= (int)$t['urgent'] ? ' urgent' : '' ?>" href="<?= h(url('task', ['id' => $t['id']])) ?>">
      <?php if ((int)$t['urgent']): ?><span class="urgent-tag">Urgent<?= $t['urgent_note'] ? ': ' . h($t['urgent_note']) : '' ?></span><?php endif; ?>
      <div class="tc-top"><?= brand_tag($t) ?><span class="ver"><?= is_internal($t) ? '<span class="mini int">Internal</span> ' : '' ?><?= is_reel($t) ? '<span class="mini reel">Reel</span> ' : '' ?><?= is_blog($t) ? '<span class="mini blog">Blog</span> ' : '' ?><?= is_carousel($t) ? '<span class="mini fmt">Carousel' . ((int)$t['slide_count'] ? ' · ' . (int)$t['slide_count'] : '') . '</span> ' : '' ?><?= (int)$t['is_print'] ? '<span class="mini print">Print</span> ' : '' ?>v<?= (int)$t['version'] ?></span></div>
      <strong><?= h($t['title']) ?></strong>
      <?php if ($note): ?><p class="quote small"><b><?= h($note['actor']) ?>:</b> <?= h(mb_strimwidth($note['text'], 0, 160, '…')) ?></p><?php endif; ?>
      <?= due_bar($t) ?>
      <div class="tc-meta"><span class="due <?= $dk ?>"><?= h($due) ?></span><span class="muted"><?= h($t['platform'] ?? '') ?></span></div>
    </a>
<?php return (string)ob_get_clean();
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
  <div class="queue"><?php foreach ($later as $t): ?>
    <a class="card qcard quiet" href="<?= h(url('task', ['id' => $t['id']])) ?>"><div class="tc-top"><?= brand_tag($t) ?><span class="ver"><?= is_internal($t) ? '<span class="mini int">Internal</span> ' : '' ?><?= is_reel($t) ? '<span class="mini reel">Reel</span> ' : '' ?><?= is_blog($t) ? '<span class="mini blog">Blog</span> ' : '' ?><?= is_carousel($t) ? '<span class="mini fmt">Carousel' . ((int)$t['slide_count'] ? ' · ' . (int)$t['slide_count'] : '') . '</span> ' : '' ?><?= h(stage_label($t['stage'], (int)$t['is_print'] === 1, job_kind($t))) ?></span></div><strong><?= h($t['title']) ?></strong></a>
  <?php endforeach; ?></div>
<?php endif; page_end();
