<?php
$u = require_role('admin', 'manager', 'designer');
$brand = (int)get('brand');
$search = get('q');
$page = max(1, (int)get('pg'));
$per = 50;
$where = ["t.stage = 'posted'", 't.posted_at <= DATE_SUB(NOW(), INTERVAL ' . ARCHIVE_DAYS . ' DAY)'];
$args = [];
if ($brand) { $where[] = 't.brand_id = ?'; $args[] = $brand; }
$vt = view_type();
if ($vt !== 'all') { $where[] = 't.job_type = ?'; $args[] = $vt; }
if ($search !== '') { $where[] = '(t.title LIKE ? OR t.brief LIKE ? OR t.caption LIKE ?)'; $s = '%' . $search . '%'; array_push($args, $s, $s, $s); }
$w = implode(' AND ', $where);
$total = (int)val("SELECT COUNT(*) FROM tasks t WHERE $w", $args);
$list = rows("SELECT t.*, b.name brand_name, b.color brand_color, d.name designer_name FROM tasks t JOIN brands b ON b.id = t.brand_id LEFT JOIN users d ON d.id = t.designer_id
    WHERE $w ORDER BY t.posted_at DESC LIMIT $per OFFSET " . (($page - 1) * $per), $args);
$brands = rows('SELECT id, name FROM brands ORDER BY name');
page_start('Archive', 'archive');
?>
<header class="top page-head">
  <div class="grow"><h1>Archive</h1><p class="muted">Posts and print jobs finished more than 2 months ago. Everything is kept: versions, approvals, voice notes and files.</p></div>
  <?= type_switch('archive') ?>
</header>
<form class="filters" method="get" action="<?= h(rtrim((string)cfg('app_url'), '/') . '/index.php') ?>" role="search">
  <input type="hidden" name="p" value="archive">
  <label class="sr" for="ab">Brand</label>
  <select id="ab" name="brand"><option value="">All brands</option><?php foreach ($brands as $b): ?><option value="<?= $b['id'] ?>" <?= $brand === (int)$b['id'] ? 'selected' : '' ?>><?= h($b['name']) ?></option><?php endforeach; ?></select>
  <label class="sr" for="aq">Search</label>
  <input id="aq" name="q" value="<?= h($search) ?>" placeholder="Search title, brief or caption">
  <button class="btn">Search</button>
</form>
<div class="card">
  <?php if (!$list): ?><p class="muted"><?= $search !== '' || $brand ? 'Nothing matches that search.' : 'Nothing archived yet. Posts move here 2 months after they are posted or delivered.' ?></p><?php else: ?>
  <div class="scroll"><table class="tbl stack">
    <thead><tr><th>Post</th><th>Brand</th><th>Type</th><th>Finished</th><th>Versions</th><th>Designer</th></tr></thead>
    <tbody><?php foreach ($list as $t): ?>
      <tr><td data-l="Post"><a href="<?= h(url('task', ['id' => $t['id']])) ?>"><b><?= h($t['title']) ?></b></a><?= (int)$t['late_changes'] ? ' <span class="tag late">Changed after approval ×' . (int)$t['late_changes'] . '</span>' : '' ?></td>
        <td data-l="Brand"><?= brand_tag($t) ?></td>
        <td data-l="Type"><?= (int)$t['is_print'] ? 'Print · delivered' : (is_reel($t) ? 'Reel' : h($t['platform'] ?: 'Design')) ?></td>
        <td data-l="Finished"><?= h(date('j M Y', strtotime($t['posted_at']))) ?></td>
        <td data-l="Versions"><?= (int)$t['version'] ?></td>
        <td data-l="Designer"><?= h($t['designer_name'] ?? '') ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php if ($total > $per): $pages = (int)ceil($total / $per); $base = array_filter(['brand' => $brand ?: null, 'q' => $search ?: null]); ?>
    <nav class="pager" aria-label="Pages">
      <?php if ($page > 1): ?><a class="btn sm" href="<?= h(url('archive', $base + ['pg' => $page - 1])) ?>">Newer</a><?php endif; ?>
      <span class="muted small">Page <?= $page ?> of <?= $pages ?> · <?= $total ?> posts</span>
      <?php if ($page < $pages): ?><a class="btn sm" href="<?= h(url('archive', $base + ['pg' => $page + 1])) ?>">Older</a><?php endif; ?>
    </nav>
  <?php endif; endif; ?>
</div>
<?php page_end();
