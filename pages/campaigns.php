<?php
$u = require_role('admin', 'manager');
$stage = array_key_exists(get('stage'), CAMPAIGN_STAGES) ? get('stage') : '';
$brand = (int)get('brand');
$all = rows("SELECT c.*, b.name brand_name, b.color brand_color, m.name manager_name FROM campaigns c JOIN brands b ON b.id = c.brand_id LEFT JOIN users m ON m.id = c.manager_id ORDER BY FIELD(c.status, 'approval', 'planning', 'pitched', 'production', 'declined'), COALESCE(c.start_date, '9999-12-31'), c.id DESC");
$list = []; $counts = array_fill_keys(array_keys(CAMPAIGN_STAGES), 0);
foreach ($all as $c) {
    $items = campaign_items((int)$c['id']);
    $c['stage'] = campaign_stage($c, $items); $c['n'] = campaign_counts($items); $c['items'] = $items;
    $counts[$c['stage']]++;
    if ($brand && (int)$c['brand_id'] !== $brand) continue;
    if ($stage && $c['stage'] !== $stage) continue;
    $list[] = $c;
}
$brands = rows('SELECT id, name FROM brands WHERE active = 1 AND is_internal = 0 ORDER BY name');
page_start('Campaigns', 'campaigns');
?>
<header class="top"><div class="grow"><h1>Campaigns</h1><p class="muted small">Pitch an idea, plan the content once the client confirms, then track it through design to results.</p></div>
  <form method="get" class="inline-filter"><input type="hidden" name="p" value="campaigns"><?php if ($stage): ?><input type="hidden" name="stage" value="<?= h($stage) ?>"><?php endif; ?>
    <label class="small">Brand <select name="brand" onchange="this.form.submit()"><option value="">All brands</option><?php foreach ($brands as $b): ?><option value="<?= (int)$b['id'] ?>"<?= $brand === (int)$b['id'] ? ' selected' : '' ?>><?= h($b['name']) ?></option><?php endforeach; ?></select></label></form>
  <a class="btn pri" href="<?= h(url('campaign', ['new' => 1])) ?>"><?= icon('plus', 16) ?>New campaign</a></header>
<nav class="cp-stages" aria-label="Campaign stage">
  <a href="<?= h(url('campaigns', array_filter(['brand' => $brand ?: null]))) ?>" class="<?= $stage === '' ? 'on' : '' ?>">All · <?= count($all) ?></a>
  <?php foreach (CAMPAIGN_STAGES as $k => [$l]): if ($k === 'declined' && !$counts[$k]) continue; ?><a href="<?= h(url('campaigns', array_filter(['stage' => $k, 'brand' => $brand ?: null]))) ?>" class="<?= $stage === $k ? 'on' : '' ?>"><?= h($l) ?> · <?= $counts[$k] ?></a><?php endforeach; ?>
</nav>
<?php if (!$list): ?><div class="card center"><p class="muted">No campaigns here yet.</p><a class="btn pri" href="<?= h(url('campaign', ['new' => 1])) ?>">Start one</a></div><?php endif; ?>
<div class="cp-grid">
  <?php foreach ($list as $c): [$sl, $sbg, $sfg] = CAMPAIGN_STAGES[$c['stage']];
    $jobs = array_filter($c['items'], fn($i) => $i['task_id']); $done = array_filter($jobs, fn($i) => in_array($i['task_stage'], ['ready', 'posted'], true)); $postedN = count(array_filter($jobs, fn($i) => $i['task_stage'] === 'posted'));
    $pl = match ($c['stage']) { 'pitched' => 'Waiting for the client to confirm', 'planning' => 'Content plan in progress', 'approval' => 'Waiting for brief approval', 'declined' => 'Client declined', 'live', 'done' => 'Posted ' . $postedN . ' of ' . count($jobs), default => 'Ready ' . count($done) . ' of ' . count($jobs) };
    $pc = $jobs ? (int)round(count($c['stage'] === 'production' ? $done : array_filter($jobs, fn($i) => $i['task_stage'] === 'posted')) / count($jobs) * 100) : 0; ?>
    <a class="card cp-card" href="<?= h(url('campaign', ['id' => $c['id'], 'tab' => in_array($c['stage'], ['pitched', 'declined'], true) ? 'idea' : ($c['stage'] === 'planning' ? 'plan' : ($c['stage'] === 'done' ? 'results' : 'approval'))])) ?>">
      <div class="cp-head"><?= brand_mark((int)$c['brand_id'], $c['brand_color'], 32) ?><div class="grow"><small><?= h($c['brand_name']) ?></small><b><?= h($c['name']) ?></b></div><span class="cp-st" style="background:<?= $sbg ?>;color:<?= $sfg ?>"><?= h($sl) ?></span></div>
      <div class="small"><b>Runs</b> <?= $c['start_date'] ? h(date('j M', strtotime($c['start_date'])) . ' – ' . date('j M Y', strtotime((string)$c['end_date']))) : '<span class="muted">dates not set</span>' ?></div>
      <div class="cp-chips"><span><?= $c['n']['post'] + $c['n']['carousel'] ?> posts</span><span><?= $c['n']['reel'] ?> reels</span><span><?= $c['n']['story'] ?> stories</span></div>
      <div><div class="cp-prog-l"><span><?= h($pl) ?></span><?php if ($jobs): ?><span><?= $pc ?>%</span><?php endif; ?></div><div class="cp-bar"><i style="width:<?= $pc ?>%"></i></div></div>
      <div class="cp-foot">Manager: <b><?= h($c['manager_name'] ?: 'not set') ?></b></div>
    </a>
  <?php endforeach; ?>
</div>
<?php page_end();
