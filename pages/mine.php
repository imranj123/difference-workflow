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

// Calm layout: lanes by WHEN, not by how much. Catch up first → This week → Later (folded) → Done this week.
$today = strtotime('today');
$sunday = strtotime('sunday this week 23:59:59');
$monday = strtotime('monday this week');
$dueTs = fn(array $t) => $t['due_date'] ? strtotime((string)$t['due_date']) : null;
$lanes = ['catch' => [], 'week' => [], 'later' => []];
// Approvals (brief, internal review, client, posting) are shown apart from the work to make.
$apGroups = ['brief' => ['Brief approvals', []], 'review' => ['Internal review', []], 'request' => ['New requests to check', []], 'client' => ['With your clients', []], 'ready' => ['Ready to post', []]];
$work = []; $held = array_values(array_filter($mine, fn($t) => (int)$t['on_hold']));
$mine = array_values(array_filter($mine, fn($t) => !(int)$t['on_hold']));
// Jobs the client sent back for changes: their own lane so they're seen first
$chIds = array_map('intval', array_column(rows("SELECT DISTINCT a.task_id FROM approvals a JOIN tasks t ON t.id = a.task_id WHERE a.status = 'changes' AND a.version = t.version - 1 AND t.stage = 'design' AND t.on_hold = 0"), 'task_id'));
$changes = array_values(array_filter($all, fn($t) => in_array((int)$t['id'], $chIds, true) && ($u['role'] !== 'designer' || (int)$t['designer_id'] === (int)$u['id'])));
$mine = array_values(array_filter($mine, fn($t) => !in_array((int)$t['id'], $chIds, true)));
foreach ($mine as $t) { if (isset($apGroups[$t['stage']])) $apGroups[$t['stage']][1][] = $t; else $work[] = $t; }
foreach ($work as $t) {
    $d = $dueTs($t);
    if ((int)$t['urgent'] || ($d !== null && $d < $today)) $lanes['catch'][] = $t;
    elseif ($d === null || $d <= $sunday) $lanes['week'][] = $t;
    else $lanes['later'][] = $t;
}
// Jobs this person moved on this week (handed in, approved, sent…)
// Really finished: approved by the client (ready) or posted this week, on jobs this person worked on.
$done = rows("SELECT t.id, t.title, b.name brand_name FROM tasks t JOIN brands b ON b.id = t.brand_id
    WHERE t.stage IN ('ready','posted') AND t.stage_since >= ?
      AND (t.designer_id = ? OR t.created_by = ? OR EXISTS (SELECT 1 FROM events e WHERE e.task_id = t.id AND e.user_id = ?))
    ORDER BY t.stage_since DESC LIMIT 12", [date('Y-m-d H:i:s', $monday), $u['id'], $u['id'], $u['id']]);
$mineIds = array_column($mine, 'id');
$done = array_values(array_filter($done, fn($x) => !in_array($x['id'], $mineIds)));

$dayWord = function (?int $d) use ($today, $sunday): string {
    if ($d === null) return 'No due date';
    $days = (int)round(($d - $today) / 86400);
    if ($days === 0) return 'Today';
    if ($days === 1) return 'Tomorrow';
    if ($days < 0) return 'Was due ' . ($days >= -6 ? date('l', $d) : date('j M', $d));
    if ($days <= 6) return ($d > $sunday ? 'next ' : '') . date('l', $d);
    return 'in ' . $days . ' days';
};
$kindWord = fn(array $t) => is_reel($t) ? (is_story_reel($t) ? 'Story reel' : 'Reel') : (is_blog($t) ? 'Blog' : ((int)$t['is_print'] ? 'Print' : (is_carousel($t) ? 'Carousel' : 'Post')));
$what = function (array $t) use ($u): string {
    if (in_array($t['stage'], ['design', 'printfile'], true)) return '';
    return match ($t['stage']) { 'request' => 'New request to check', 'brief' => 'Brief to approve', 'review' => 'Ready for your review', 'client' => unsent_links($t) > 0 ? 'Send to the client' : 'With the client · follow up', 'ready' => 'Ready to post', default => '' };
};
$calm = function (array $t, bool $pic) use ($lastNote, $dayWord, $kindWord, $what, $dueTs): string {
    $note = $t['version'] > 1 || in_array($t['stage'], ['design', 'printfile'], true) ? $lastNote($t) : null;
    $th = $pic && $t['thumb'] ? explode('|', (string)$t['thumb'], 3) : null;
    $brief = trim(preg_replace('/\s+/u', ' ', preg_replace('/^From the .{3,40} content calendar: .*?, posting on [^.]*\.\s*/su', '', (string)($t['brief'] ?? ''))));
    $when = (int)$t['urgent'] ? 'Urgent' . ($t['due_date'] ? ' · ' . $dayWord($dueTs($t)) : '') : $dayWord($dueTs($t));
    ob_start(); ?>
      <a class="cj" href="<?= h(url('task', ['id' => $t['id']])) ?>">
        <?php if ($th): ?><span class="cj-pic"><img src="<?= h(rtrim((string)cfg('app_url'), '/') . '/thumb.php?id=' . (int)$th[0]) ?>" alt="" loading="lazy" onerror="this.parentNode.remove()"><?php if (is_reel($t)): ?><span class="tc-play" aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><path d="M7 5v14l12-7z"/></svg></span><?php endif; ?></span><?php endif; ?>
        <span class="cj-body">
          <span class="cj-when"><?= h($when) ?> · <?= h($kindWord($t)) ?><?= (int)$t['version'] > 1 ? ' v' . (int)$t['version'] : '' ?></span>
          <b class="cj-title"><?= h($t['title']) ?></b>
          <?php if ($w = $what($t)): ?><span class="cj-what"><?= h($w) ?></span><?php endif; ?>
          <?php if ($note): ?><span class="cj-note"><b><?= h($note['actor']) ?>:</b> <?= h(mb_strimwidth((string)$note['text'], 0, 110, '…')) ?></span>
          <?php elseif ($brief !== ''): ?><span class="cj-note"><?= h(mb_strimwidth($brief, 0, 110, '…')) ?></span><?php endif; ?>
          <span class="cj-brand"><?= brand_mark((int)$t['brand_id'], $t['brand_color'], 16) ?><?= h($t['brand_name']) ?></span>
        </span>
      </a>
    <?php return (string)ob_get_clean();
};
?>
<header class="top page-head"><div class="grow"><p class="muted">Hi <?= h(explode(' ', $u['name'])[0]) ?></p>
  <h1><?= $mine ? 'Your week' : 'You\'re all caught up' ?></h1></div><div class="top-switches"><?= type_switch('mine') ?></div></header>

<?php $apN = array_sum(array_map(fn($g) => count($g[1]), $apGroups)); ?>
<?php $want = ideas_wanted($u); if ($want): ?>
<div class="ideas-want"><?= icon('bulb', 18) ?><span><b>Ideas wanted:</b> <?php foreach ($want as $k => $x): ?><?= $k ? ', ' : '' ?><a href="<?= h(url('ideas', ['id' => $x['id']])) ?>"><?= h($x['title']) ?></a><?= $x['due_date'] ? ' <span class="muted">(by ' . h(date('D j M', strtotime($x['due_date']))) . ')</span>' : '' ?><?php endforeach; ?></span></div>
<?php endif; ?>
<div class="week-lanes<?= $apN ? ' has-ap' : '' ?>">
  <?php if ($apN): ?>
  <section class="lane lane-ap" aria-labelledby="l-ap">
    <div class="lane-h"><h2 id="l-ap">To approve</h2><span><?= $apN ?></span></div>
    <?php foreach ($apGroups as $k => [$title, $list]): if (!$list) continue; ?>
      <h3 class="ap-sub"><?= h($title) ?> <span><?= count($list) ?></span></h3><?php foreach ($list as $t) echo $calm($t, $k === 'review'); ?>
    <?php endforeach; ?>
  </section>
  <?php endif; ?>
  <section class="lane lane-catch" aria-labelledby="l-catch">
    <div class="lane-h"><h2 id="l-catch">Catch up first</h2><span><?= $lanes['catch'] ? 'a few days behind' : 'nothing behind' ?></span></div>
    <?php foreach ($lanes['catch'] as $t) echo $calm($t, true); ?>
    <?php if (!$lanes['catch']): ?><p class="lane-empty">All on time. Nice.</p><?php endif; ?>
  </section>
  <section class="lane lane-week" aria-labelledby="l-week">
    <div class="lane-h"><h2 id="l-week">This week</h2><span>by Sunday</span></div>
    <?php foreach ($lanes['week'] as $t) echo $calm($t, false); ?>
    <?php if (!$lanes['week']): ?><p class="lane-empty">Nothing else due this week.</p><?php endif; ?>
  </section>
  <section class="lane lane-later" aria-labelledby="l-later">
    <div class="lane-h"><h2 id="l-later">Later</h2><span>no rush</span></div>
    <?php if ($lanes['later']): ?>
      <ul class="later-names"><?php foreach (array_slice($lanes['later'], 0, 6) as $t): ?><li><a href="<?= h(url('task', ['id' => $t['id']])) ?>"><?= h($t['title']) ?></a><span><?= h($dayWord($dueTs($t))) ?></span></li><?php endforeach; ?></ul>
      <details class="later-more"><summary>Show these</summary><?php foreach ($lanes['later'] as $t) echo $calm($t, false); ?></details>
    <?php else: ?><p class="lane-empty">Nothing planned yet.</p><?php endif; ?>
  </section>
  <section class="lane lane-changes" aria-labelledby="l-ch">
    <div class="lane-h"><h2 id="l-ch">Client changes</h2><span><?= count($changes) ?: '' ?></span></div>
    <?php foreach ($changes as $t): $ca = row("SELECT approver_name, comment, responded_at FROM approvals WHERE task_id = ? AND version = ? AND status = 'changes' ORDER BY responded_at DESC LIMIT 1", [$t['id'], (int)$t['version'] - 1]); ?>
      <a class="calm-card ch-card" href="<?= h(url('task', ['id' => $t['id']])) ?>">
        <span class="ch-when"><?= h($ca['approver_name'] ?? 'Client') ?> · <?= h(nice_time((string)($ca['responded_at'] ?? ''))) ?> · v<?= (int)$t['version'] ?></span>
        <b><?= h($t['title']) ?></b>
        <?php if (!empty($ca['comment'])): ?><span class="ch-note">"<?= h(mb_strimwidth((string)$ca['comment'], 0, 120, '…')) ?>"</span><?php endif; ?>
        <span class="ch-meta"><?= brand_mark((int)$t['brand_id'], $t['brand_color'], 16) ?><?= h($t['brand_name']) ?><?= $t['designer_name'] && $u['role'] !== 'designer' ? ' · ' . h($t['designer_name']) : '' ?></span>
      </a>
    <?php endforeach; ?>
    <?php if (!$changes): ?><p class="lane-empty">No changes waiting from clients.</p><?php endif; ?>
  </section>
</div>

<?php if ($held): ?>
  <details class="card fold with-others"><summary><span><h2>On hold (<?= count($held) ?>)</h2><span class="muted small">Paused by a manager. No need to work on these until they're taken off hold.</span></span></summary>
    <div class="queue later-q"><?php foreach ($held as $t) echo $calm($t, false); ?></div></details>
<?php endif; ?>
<?php if ($later): ?>
  <details class="card fold with-others"><summary><span><h2>With someone else right now</h2><span class="muted small">Your jobs that are waiting on a review or the client. Nothing for you to do yet.</span></span></summary>
    <div class="queue later-q"><?php foreach ($later as $t) echo $calm($t, false); ?></div></details>
<?php endif; page_end();
