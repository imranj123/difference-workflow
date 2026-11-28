<?php
declare(strict_types=1);
// Public download page for a print job's final files. Anyone with the link can download them.
require __DIR__ . '/lib/bootstrap.php';

$tok = preg_replace('/[^a-z0-9]/', '', (string)($_GET['t'] ?? ''));
$t = $tok !== '' ? row('SELECT t.*, b.name brand_name, b.color brand_color FROM tasks t JOIN brands b ON b.id = t.brand_id WHERE t.delivery_token = ?', [$tok]) : null;
$files = $t ? rows("SELECT * FROM task_files WHERE task_id = ? AND kind = 'print' ORDER BY id DESC", [$t['id']]) : [];
$preview = $t ? row("SELECT * FROM task_files WHERE task_id = ? AND version = ? AND kind = 'art' AND mime LIKE 'image/%' ORDER BY COALESCE(sort, id), id LIMIT 1", [$t['id'], $t['version']]) : null;
if ($t && !$t['delivery_opened_at']) {
    q('UPDATE tasks SET delivery_opened_at = NOW() WHERE id = ?', [$t['id']]);
    log_event((int)$t['id'], null, 'opened the print file download page', 'log', 'Client');
}
$base = rtrim((string)cfg('app_url'), '/');
header('X-Robots-Tag: noindex');
header('Referrer-Policy: no-referrer');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= $t ? h($t['title']) . ' · ' : '' ?>Print file · <?= h(cfg('agency')) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= h(asset('app.css')) ?>">
</head>
<body class="client-page">
<header class="cl-head"><img class="mark" src="<?= h(rtrim((string)cfg('app_url'), '/') . '/assets/logo-128.png') ?>" alt=""><div><b><?= h(cfg('agency')) ?></b><small>Print-ready files</small></div></header>
<main class="cl-main">
<?php if (!$t): ?>
  <div class="card center"><h1>This link isn't valid</h1><p class="muted">It may have been replaced by a newer version. Ask the team for the latest link.</p></div>
<?php else: ?>
  <div class="cl-meta"><?= brand_mark((int)$t['brand_id'], $t['brand_color'], 28) ?><?= h($t['brand_name']) ?> · Approved version <?= (int)$t['version'] ?></div>
  <h1 class="cl-title"><?= h($t['title']) ?></h1>
  <?php if ($t['print_specs']): ?><p class="cl-cap"><b>Print specs:</b> <?= h($t['print_specs']) ?></p><?php endif; ?>
  <?php if ($preview): ?><div class="cl-art"><img src="<?= h($base . '/file.php?id=' . $preview['id'] . '&d=' . $tok) ?>" alt="Approved design"></div><?php endif; ?>
  <section class="cl-form">
    <h2>Files for print</h2>
    <?php foreach ($files as $f): $u = $base . '/file.php?id=' . $f['id'] . '&d=' . $tok; ?>
      <div class="dl-row">
        <span class="ref-ic pdf"><?= h(strtoupper(pathinfo($f['name'], PATHINFO_EXTENSION) ?: 'FILE')) ?></span>
        <div class="grow"><b><?= h($f['name']) ?></b><div class="muted small"><?= $f['size'] ? number_format($f['size'] / 1048576, 1) . ' MB' : '' ?></div></div>
      </div>
      <div class="actions">
        <a class="btn pri" href="<?= h($u . '&dl=1') ?>"><?= icon('download', 18) ?>Download</a>
        <a class="btn" href="<?= h(drive_file_link($f['drive_file_id'])) ?>" target="_blank" rel="noopener">Open in Google Drive</a>
      </div>
    <?php endforeach; ?>
    <?php if (!$files): ?><p class="muted">No files are attached yet.</p><?php endif; ?>
    <p class="muted small center">Send these files to your printer. If anything needs changing, contact the team.</p>
  </section>
<?php endif; ?>
</main>
</body>
</html>
