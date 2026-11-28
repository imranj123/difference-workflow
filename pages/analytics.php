<?php
$u = require_role('admin');
$ym = valid_month(get('m'));
$d = analytics_data($ym);
$label = date('F Y', strtotime($ym . '-01'));

if (get('csv')) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="team-report-' . $ym . '.csv"');
    $o = fopen('php://output', 'w');
    fputcsv($o, ['Person', 'Role', 'Jobs given', 'Jobs delivered', 'Versions sent', 'On time', 'Late', 'On-time %', 'Avg time to deliver (hours)', 'Changes asked', 'Jobs finished']);
    foreach ($d['per'] as $r) fputcsv($o, [$r['name'], ROLES[$r['role']] ?? $r['role'], $r['assigned'], $r['delivered'], $r['versions'], $r['on_time'], $r['late'], $r['rate'] ?? '', $r['avg_hours'] ?? '', $r['changes'], $r['done']]);
    $t = $d['team'];
    fputcsv($o, []);
    fputcsv($o, ['Team', '', $t['created'] . ' requests', $t['delivered'], '', $t['on_time'], $t['late'], $t['rate'] ?? '', $t['avg_hours'] ?? '', $t['changes'], $t['done']]);
    fputcsv($o, []);
    fputcsv($o, ['Sending to the client', 'Jobs sent', 'Avg time to send (hours)', 'Within 1 hour', 'Slowest (hours)']);
    foreach ($d['client']['senders'] as $x) fputcsv($o, [$x['name'], $x['sent'], $x['avg_hours'] ?? '', $x['within'], $x['slowest']]);
    fputcsv($o, ['Team', $d['client']['sent'], $d['client']['avg_hours'] ?? '', ($d['client']['within_rate'] ?? '') . '%', '']);
    fputcsv($o, []);
    fputcsv($o, ['Manager', 'Brands', 'Requests (by them)', 'Sent to client', 'Sent by them', 'Sent by others', 'Not marked', 'Avg time to send (hours)', 'Posted', 'Posted by them', 'Did it themselves %']);
    foreach ($d['managers'] as $m) fputcsv($o, [$m['name'], implode(', ', array_column($m['brands'], 'name')), $m['requests'] . ' (' . $m['requests_mine'] . ')', $m['sent'], $m['sent_mine'], $m['sent_other'], $m['unmarked'], $m['send_hours'] ?? '', $m['posted'], $m['posted_mine'], $m['own_rate'] ?? '']);
    fputcsv($o, []);
    fputcsv($o, ['Brand', 'Requests', 'Finished', 'Changes asked']);
    foreach ($d['brands'] as $b) fputcsv($o, [$b['name'], $b['created'], $b['done'], $b['changes']]);
    exit;
}

$rateClass = fn(?int $r) => $r === null ? '' : ($r >= 85 ? 'good' : ($r >= 60 ? 'warn' : 'bad'));

$body = function () use ($d, $rateClass, $label) {
    $t = $d['team'];
    ob_start(); ?>
  <div class="ana-tiles">
    <div class="ana-tile"><span>Requests in</span><b><?= $t['created'] ?></b><small>new jobs this month</small></div>
    <div class="ana-tile"><span>Jobs finished</span><b><?= $t['done'] ?></b><small>posted, published or delivered</small></div>
    <div class="ana-tile"><span>Delivered on time</span><b class="<?= $rateClass($t['rate']) ?>"><?= $t['rate'] === null ? '–' : $t['rate'] . '%' ?></b><small><?= $t['on_time'] ?> on time · <?= $t['late'] ?> late</small></div>
    <div class="ana-tile"><span>Average time to deliver</span><b><?= h(hours_text($t['avg_hours'])) ?></b><small>from assigned to first version</small></div>
    <div class="ana-tile"><span>Changes asked</span><b><?= $t['changes'] ?></b><small>by you or the client</small></div>
    <?php if ($d['live']): ?>
      <div class="ana-tile live"><span>Right now</span><b><?= $t['in_hand'] ?></b><small>in design or editing<?= $t['overdue_now'] ? ' · <em class="bad">' . $t['overdue_now'] . ' jobs overdue</em>' : ' · nothing overdue' ?></small></div>
    <?php endif; ?>
  </div>

  <section class="card ana-card">
    <div class="ana-head"><h2>People</h2><span class="muted small">Delivered on time = first version sent for review by the due date (<?= h(cfg('due_time', '18:00')) ?>).</span></div>
    <div class="table-wrap"><table class="ana-table">
      <thead><tr><th scope="col">Person</th><th scope="col" class="num">Given</th><th scope="col" class="num">Delivered</th><th scope="col">On time</th><th scope="col" class="num">Late</th><th scope="col" class="num">Avg time</th><th scope="col" class="num">Changes asked</th><th scope="col" class="num">Finished</th><?php if ($d['live']): ?><th scope="col" class="num">In hand now</th><th scope="col" class="num">Overdue now</th><?php endif; ?></tr></thead>
      <tbody>
      <?php foreach ($d['per'] as $r): ?>
        <tr>
          <th scope="row"><span class="who"><?= avatar($r['name']) ?><span><?= h($r['name']) ?><small><?= h(ROLES[$r['role']] ?? $r['role']) ?></small></span></span></th>
          <td class="num"><?= $r['assigned'] ?></td>
          <td class="num"><?= $r['delivered'] ?><?= $r['versions'] > $r['delivered'] ? '<small class="muted"> +' . ($r['versions'] - $r['delivered']) . ' rev.</small>' : '' ?></td>
          <td><?php if ($r['rate'] === null): ?><span class="muted">–</span><?php else: ?><span class="rate <?= $rateClass($r['rate']) ?>" title="<?= $r['on_time'] ?> of <?= $r['on_time'] + $r['late'] ?> on time"><span class="rate-bar"><i style="width:<?= max(2, $r['rate']) ?>%"></i></span><b><?= $r['rate'] ?>%</b></span><?php endif; ?></td>
          <td class="num<?= $r['late'] ? ' bad' : '' ?>"><?= $r['late'] ?></td>
          <td class="num"><?= h(hours_text($r['avg_hours'])) ?></td>
          <td class="num"><?= $r['changes'] ?></td>
          <td class="num"><?= $r['done'] ?></td>
          <?php if ($d['live']): ?><td class="num"><?= $r['in_hand'] ?></td><td class="num<?= $r['overdue_now'] ? ' bad' : '' ?>"><?= $r['overdue_now'] ?></td><?php endif; ?>
        </tr>
      <?php endforeach; if (!$d['per']): ?><tr><td colspan="10" class="muted">No work recorded for <?= h($label) ?>.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
    <p class="muted small ana-key"><b>Given</b> jobs assigned to them · <b>Delivered</b> jobs they sent for review (+ extra versions after changes) · <b>Avg time</b> from being assigned to sending the first version · <b>Finished</b> their jobs that were posted, published or delivered.</p>
  </section>

  <section class="card ana-card">
    <div class="ana-head"><h2>Managers and their brands</h2><span class="muted small">The manager's part: sending the approval link to the client and posting. "Did it themselves" counts the jobs on their brands that they handled, not someone else.</span></div>
    <?php if (!$d['managers']): ?>
      <p class="muted">No brands have a manager yet. <a href="<?= h(url('settings', ['tab' => 'brands'])) ?>">Assign managers to brands in Settings</a>.</p>
    <?php else: ?>
    <div class="table-wrap"><table class="ana-table mgr-table">
      <thead><tr><th scope="col">Manager</th><th scope="col">Their brands</th><th scope="col" class="num">Requests</th><th scope="col" class="num">Sent to client</th><th scope="col" class="num">Avg time to send</th><th scope="col" class="num">Posted</th><th scope="col">Did it themselves</th><?php if ($d['live']): ?><th scope="col" class="num">To send now</th><th scope="col" class="num">To post now</th><th scope="col" class="num">Overdue</th><?php endif; ?></tr></thead>
      <tbody><?php foreach ($d['managers'] as $m): ?>
        <tr>
          <th scope="row"><span class="who"><?= avatar($m['name']) ?><span><?= h($m['name']) ?><small><?= h(ROLES[$m['role']] ?? '') ?></small></span></span></th>
          <td class="wrap"><?php foreach ($m['brands'] as $b): ?><span class="bchip"><?= brand_mark((int)$b['id'], $b['color'], 16) ?><?= h($b['name']) ?></span><?php endforeach; ?></td>
          <td class="num"><?= $m['requests'] ?><small class="muted"> (<?= $m['requests_mine'] ?> by them)</small></td>
          <td class="num"><?= $m['sent'] ?><small class="muted"> (<?= $m['sent_mine'] ?> by them<?= $m['sent_other'] ? ', ' . $m['sent_other'] . ' by others' : '' ?><?= $m['unmarked'] ? ', ' . $m['unmarked'] . ' not marked' : '' ?>)</small></td>
          <td class="num"><?= h(hours_text($m['send_hours'])) ?></td>
          <td class="num"><?= $m['posted'] ?><small class="muted"> (<?= $m['posted_mine'] ?> by them)</small></td>
          <td><?php if ($m['own_rate'] === null): ?><span class="muted">–</span><?php else: ?><span class="rate <?= $rateClass($m['own_rate']) ?>"><span class="rate-bar"><i style="width:<?= max(2, $m['own_rate']) ?>%"></i></span><b><?= $m['own_rate'] ?>%</b></span><?php endif; ?></td>
          <?php if ($d['live']): ?><td class="num<?= $m['to_send_now'] ? ' warn-t' : '' ?>"><?= $m['to_send_now'] ?></td><td class="num"><?= $m['to_post_now'] ?></td><td class="num<?= $m['overdue_now'] ? ' bad' : '' ?>"><?= $m['overdue_now'] ?></td><?php endif; ?>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
    <?php if ($d['noManager']): ?><p class="muted small ana-key">No manager yet: <?= h(implode(', ', $d['noManager'])) ?>. <a href="<?= h(url('settings', ['tab' => 'brands'])) ?>">Assign</a></p><?php endif; ?>
  </section>

  <?php $c = $d['client']; ?>
  <section class="card ana-card">
    <div class="ana-head"><h2>Sending to the client</h2><span class="muted small">After your internal approval, a manager sends the approval link to the client.</span></div>
    <div class="ana-tiles mini-tiles">
      <div class="ana-tile"><span>Jobs sent to client</span><b><?= $c['sent'] ?></b><small><?= $c['untracked'] ? $c['untracked'] . ' not marked (we only saw the client open it)' : 'all tracked' ?></small></div>
      <div class="ana-tile"><span>Average time to send</span><b><?= h(hours_text($c['avg_hours'])) ?></b><small>from your approval to the link going out</small></div>
      <div class="ana-tile"><span>Sent within 1 hour</span><b class="<?= $rateClass($c['within_rate']) ?>"><?= $c['within_rate'] === null ? '–' : $c['within_rate'] . '%' ?></b><small>of tracked sends</small></div>
      <div class="ana-tile"><span>Client replies in</span><b><?= h(hours_text($c['reply_hours'])) ?></b><small>on average, after the link is sent</small></div>
      <?php if ($d['live']): ?><div class="ana-tile <?= $c['waiting'] ? 'warnbox' : 'live' ?>"><span>Waiting to be sent now</span><b class="<?= $c['waiting'] ? 'warn' : '' ?>"><?= count($c['waiting']) ?></b><small><?= $c['waiting'] ? 'approved, client not sent the link' : 'nothing waiting' ?></small></div><?php endif; ?>
    </div>
    <?php if ($c['senders']): ?>
    <div class="table-wrap"><table class="ana-table">
      <thead><tr><th scope="col">Sent by</th><th scope="col" class="num">Jobs sent</th><th scope="col" class="num">Avg time to send</th><th scope="col">Within 1 hour</th><th scope="col" class="num">Slowest</th></tr></thead>
      <tbody><?php foreach ($c['senders'] as $x): $wr = (int)round($x['within'] * 100 / max(1, $x['sent'])); ?>
        <tr><th scope="row"><span class="who"><?= avatar($x['name']) ?><span><?= h($x['name']) ?><small><?= h(ROLES[$x['role']] ?? '') ?></small></span></span></th>
          <td class="num"><?= $x['sent'] ?></td><td class="num"><?= h(hours_text($x['avg_hours'])) ?></td>
          <td><span class="rate <?= $rateClass($wr) ?>"><span class="rate-bar"><i style="width:<?= max(2, $wr) ?>%"></i></span><b><?= $wr ?>%</b></span></td>
          <td class="num"><?= h(hours_text($x['slowest'])) ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php else: ?><p class="muted">No links sent<?= $d['live'] ? ' yet this month' : '' ?>.</p><?php endif; ?>
    <?php if ($d['live'] && $c['waiting']): ?>
      <h3 class="ana-sub">Approved but not sent yet</h3>
      <ul class="ana-over"><?php foreach ($c['waiting'] as $o): ?><li><a href="<?= h(url('task', ['id' => $o['id']])) ?>"><?= h($o['title']) ?></a><span class="muted small"><?= h($o['brand']) ?> · approved <?= h(ago($o['made'])) ?></span></li><?php endforeach; ?></ul>
    <?php endif; ?>
  </section>

  <div class="ana-grid">
    <section class="card ana-card">
      <div class="ana-head"><h2>Work delivered each day</h2><span class="muted small">Versions sent for review</span></div>
      <?php $max = max(1, max($d['daily'])); $n = count($d['daily']); $bw = 100 / $n; $today = $d['live'] ? (int)date('j') : 0; ?>
      <div class="ana-chart" data-ana-chart>
        <svg viewBox="0 0 <?= $n * 20 ?> 120" preserveAspectRatio="none" role="img" aria-label="Versions sent for review per day in <?= h($label) ?>">
          <?php foreach ([0.5, 1] as $g): ?><line x1="0" x2="<?= $n * 20 ?>" y1="<?= 110 - 100 * $g ?>" y2="<?= 110 - 100 * $g ?>" class="grid"/><?php endforeach; ?>
          <line x1="0" x2="<?= $n * 20 ?>" y1="110" y2="110" class="base"/>
          <?php foreach ($d['daily'] as $day => $v): $hgt = $v ? max(3, 100 * $v / $max) : 0; $x = ($day - 1) * 20; ?>
            <g data-tip="<?= h(date('j M', strtotime(substr($d['ym'], 0, 7) . '-' . sprintf('%02d', $day)))) ?>: <?= $v ?> version<?= $v === 1 ? '' : 's' ?>">
              <rect x="<?= $x ?>" y="0" width="20" height="120" class="hit"/>
              <?php if ($v): ?><path class="bar" d="M<?= $x + 4 ?> 110 V<?= 110 - $hgt + 3 ?> q0 -3 3 -3 h6 q3 0 3 3 V110 Z"/><?php endif; ?>
              <?php if ($day > $today && $today): ?><rect x="<?= $x + 4 ?>" y="108" width="12" height="2" class="future"/><?php endif; ?>
            </g>
          <?php endforeach; ?>
        </svg>
        <div class="ana-axis"><span>1</span><span><?= intdiv($n, 2) ?></span><span><?= $n ?></span></div>
        <div class="ana-tip" hidden></div>
        <p class="muted small">Busiest day: <?= max($d['daily']) ? h(date('j M', strtotime($d['ym'] . '-' . sprintf('%02d', array_search(max($d['daily']), $d['daily'], true))))) . ' (' . max($d['daily']) . ')' : 'none yet' ?> · Total <?= array_sum($d['daily']) ?></p>
      </div>
    </section>

    <section class="card ana-card">
      <div class="ana-head"><h2>Types of job</h2><span class="muted small">Requests this month</span></div>
      <?php if (!$d['types']): ?><p class="muted">No requests yet.</p><?php else: $tm = max($d['types']); ?>
        <ul class="ana-list"><?php arsort($d['types']); foreach ($d['types'] as $k => $v): ?><li><span><?= h($k) ?></span><span class="hbar"><i style="width:<?= max(3, 100 * $v / $tm) ?>%"></i></span><b><?= $v ?></b></li><?php endforeach; ?></ul>
      <?php endif; ?>
    </section>
  </div>

  <div class="ana-grid">
    <section class="card ana-card">
      <div class="ana-head"><h2>Brands</h2></div>
      <?php if (!$d['brands']): ?><p class="muted">Nothing yet.</p><?php else: ?>
      <div class="table-wrap"><table class="ana-table">
        <thead><tr><th scope="col">Brand</th><th scope="col" class="num">Requests</th><th scope="col" class="num">Finished</th><th scope="col" class="num">Changes asked</th></tr></thead>
        <tbody><?php foreach ($d['brands'] as $b): ?><tr><th scope="row"><?= brand_mark((int)$b['id'], $b['color'], 16) ?><?= h($b['name']) ?></th><td class="num"><?= (int)$b['created'] ?></td><td class="num"><?= (int)$b['done'] ?></td><td class="num"><?= (int)$b['changes'] ?></td></tr><?php endforeach; ?></tbody>
      </table></div>
      <?php endif; ?>
    </section>
    <?php if ($d['live']): ?>
    <section class="card ana-card">
      <div class="ana-head"><h2>Overdue right now</h2><span class="muted small"><?= count($d['overdue']) ?> job<?= count($d['overdue']) === 1 ? '' : 's' ?></span></div>
      <?php if (!$d['overdue']): ?><p class="muted">Nothing is overdue.</p><?php else: ?>
        <ul class="ana-over"><?php foreach ($d['overdue'] as $o): ?><li><a href="<?= h(url('task', ['id' => $o['id']])) ?>"><?= h($o['title']) ?></a><span class="muted small"><?= h($o['worker'] ?: 'not assigned') ?> · <?= h(stage_label($o['stage'], (int)$o['is_print'] === 1, job_kind($o))) ?> · due <?= h(date('j M', strtotime($o['due_date']))) ?></span></li><?php endforeach; ?></ul>
      <?php endif; ?>
    </section>
    <?php endif; ?>
  </div>
  <p class="muted small ana-updated"><?= $d['live'] ? 'Live · updated ' . date('g:i a') : 'Final report for ' . h($label) ?></p>
<?php return (string)ob_get_clean();
};

if (get('partial')) { echo $body(); exit; }

$prev = date('Y-m', strtotime($ym . '-01 -1 month'));
$next = date('Y-m', strtotime($ym . '-01 +1 month'));
page_start('Team analytics', 'analytics');
?>
<header class="top ana-top"><div class="grow"><h1>Team analytics</h1><p class="muted small">Only you can see this. A report for each month is sent to you on the 1st.</p></div>
  <nav class="month-nav" aria-label="Month">
    <a class="btn" href="<?= h(url('analytics', ['m' => $prev])) ?>" aria-label="Previous month">&#8249;</a>
    <span class="month"><?= h($label) ?><?php if ($d['live']): ?> <span class="live-dot" title="Updates every minute">Live</span><?php endif; ?></span>
    <?php if ($ym < date('Y-m')): ?><a class="btn" href="<?= h(url('analytics', ['m' => $next])) ?>" aria-label="Next month">&#8250;</a><?php else: ?><span class="btn" aria-disabled="true">&#8250;</span><?php endif; ?>
  </nav>
  <div class="ana-actions"><a class="btn" href="<?= h(url('analytics', ['m' => $ym, 'csv' => 1])) ?>"><?= icon('download', 16) ?>Download (Excel)</a><button type="button" class="btn" onclick="print()">Print or save PDF</button></div>
</header>
<div id="anaBody" <?= $d['live'] ? 'data-live="' . h(url('analytics', ['m' => $ym, 'partial' => 1])) . '"' : '' ?>><?= $body() ?></div>
<?php page_end();
