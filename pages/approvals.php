<?php
$u = require_role('client');
$brand = brand_get((int)$u['brand_id']);
$rows = rows("SELECT a.*, t.title, t.platform, t.due_date FROM approvals a JOIN tasks t ON t.id = a.task_id
    WHERE t.brand_id = ? AND t.stage = 'client' AND a.version = t.version AND a.status = 'pending' ORDER BY t.due_date IS NULL, t.due_date", [(int)$u['brand_id']]);
$myPhone = wa_phone($u['phone']);
$mineFn = fn($a) => ($myPhone && wa_phone($a['approver_phone']) === $myPhone) || mb_strtolower(trim($a['approver_name'])) === mb_strtolower(trim($u['name']));
$mine = array_values(array_filter($rows, $mineFn));
$others = array_values(array_filter($rows, fn($a) => !$mineFn($a)));
$shared = rows('SELECT * FROM finals_periods WHERE brand_id = ? AND shared = 1 AND drive_folder_id IS NOT NULL ORDER BY period_start DESC LIMIT 12', [(int)$u['brand_id']]);
$done = rows("SELECT t.id, t.title, t.stage, t.posted_at, t.stage_since FROM tasks t WHERE t.brand_id = ? AND t.stage IN ('ready','posted') ORDER BY t.stage_since DESC LIMIT 8", [(int)$u['brand_id']]);
page_start('My approvals', 'approvals');
?>
<header class="top"><div class="grow"><p class="muted"><?= h($brand['name'] ?? '') ?></p><h1><?= $mine ? count($mine) . ' post' . (count($mine) > 1 ? 's' : '') . ' to approve' : 'All caught up' ?></h1></div></header>
<div class="queue">
  <?php foreach ($mine as $a): ?>
    <div class="card qcard"><strong><?= h($a['title']) ?></strong><div class="muted small">Version <?= (int)$a['version'] ?><?= $a['platform'] ? ' · ' . h($a['platform']) : '' ?><?= $a['due_date'] ? ' · due ' . h(date('j M', strtotime($a['due_date']))) : '' ?></div>
      <div class="actions"><a class="btn pri" href="<?= h(approval_link($a['token'])) ?>">Review and approve</a></div></div>
  <?php endforeach; ?>
  <?php if (!$mine): ?><div class="card"><p class="muted">Nothing needs your approval right now. New posts arrive here and as a link on WhatsApp.</p></div><?php endif; ?>
</div>
<?php if ($others): ?><h2 class="sec">Waiting for someone else</h2><div class="queue"><?php foreach ($others as $a): ?>
  <div class="card qcard quiet"><strong><?= h($a['title']) ?></strong><div class="muted small">Waiting for <?= h($a['approver_name']) ?></div></div>
<?php endforeach; ?></div><?php endif; ?>
<?php if ($shared): ?><h2 class="sec">Monthly finals folders</h2><div class="queue"><?php foreach ($shared as $p): ?>
  <a class="card qcard" href="<?= h(drive_folder_link($p['drive_folder_id'])) ?>" target="_blank" rel="noopener"><strong><?= icon('folder', 18) ?> <?= h($p['label']) ?></strong><div class="muted small">Open in Google Drive</div></a>
<?php endforeach; ?></div><?php endif; ?>
<?php if ($done): ?><h2 class="sec">Recently approved</h2><div class="queue"><?php foreach ($done as $t): ?>
  <div class="card qcard quiet"><strong><?= h($t['title']) ?></strong><div class="muted small"><?= $t['stage'] === 'posted' ? 'Posted ' . h(nice_time($t['posted_at'])) : 'Approved, being scheduled' ?></div></div>
<?php endforeach; ?></div><?php endif;
page_end();
