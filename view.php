<?php
declare(strict_types=1);
// Watch-only page: anyone with the link sees the latest version. No approving, no comments.
require __DIR__ . '/lib/bootstrap.php';

$tok = preg_replace('/[^a-f0-9]/', '', (string)($_GET['t'] ?? ''));
$t = $tok !== '' ? row('SELECT t.*, b.name brand_name, b.color brand_color FROM tasks t JOIN brands b ON b.id = t.brand_id WHERE t.view_token = ?', [$tok]) : null;
session_write_close();
$base = rtrim((string)cfg('app_url'), '/');
$files = $t ? rows("SELECT * FROM task_files WHERE task_id = ? AND version = ? AND kind = 'art' ORDER BY COALESCE(sort, id), id", [$t['id'], $t['version']]) : [];
$carousel = $t && is_carousel($t) && count($files) > 1;
$src = fn(array $f): string => $base . '/file.php?id=' . $f['id'] . '&v=' . $tok;
header('X-Robots-Tag: noindex');
header('Referrer-Policy: no-referrer');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= $t ? h($t['title']) . ' · ' : '' ?><?= h(cfg('agency')) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= h(asset('app.css')) ?>">
</head>
<body class="client-page">
<header class="cl-head"><img class="mark" src="<?= h($base . '/assets/logo-128.png') ?>" alt=""><div><b><?= h(cfg('agency')) ?></b><small>Preview · view only</small></div></header>
<main class="cl-main">
<?php if (!$t): ?>
  <div class="card center"><h1>This link isn't valid</h1><p class="muted">Ask the team to send you a new one.</p></div>
<?php else: ?>
  <div class="cl-meta"><?= brand_mark((int)$t['brand_id'], $t['brand_color'], 28) ?><?= h($t['brand_name']) ?></div>
  <h1 class="cl-title"><?= h($t['title']) ?></h1>
  <?php if (is_blog($t)): ?>
    <article class="blog-text cl-blog"><?= nl2br(h((string)(val('SELECT body FROM blog_versions WHERE task_id = ? AND version = ?', [$t['id'], $t['version']]) ?? $t['blog_body']))) ?></article>
  <?php elseif ($carousel): ?>
    <p class="cl-swipe muted small">Carousel · <?= count($files) ?> slides. Swipe or use the arrows.</p>
    <div class="cl-art cl-slider"><?= slider_html($files, $src) ?></div>
    <script src="<?= h(asset('slider.js')) ?>"></script>
  <?php else: ?>
    <div class="cl-art">
      <?php $opts = has_options($t) && count($files) > 1; foreach ($files as $fi => $f): $s = $src($f); $m = (string)$f['mime']; ?>
        <?php if ($opts): ?><div class="cl-opt-tag"><?= option_letter($fi) ?></div><?php endif; ?>
        <?php if (str_starts_with($m, 'image/')): ?><img src="<?= h($s) ?>" alt="<?= h($f['name']) ?>">
        <?php elseif (str_starts_with($m, 'video/')): ?><?= video_player_html($f, $s) ?>
        <?php else: ?><a class="file-chip light" href="<?= h($s) ?>" target="_blank" rel="noopener"><?= icon('clip') ?>Open <?= h($f['name']) ?></a><?php endif; ?>
      <?php endforeach; ?>
      <?php if (!$files): ?><p class="muted">Nothing to show yet. Check back soon.</p><?php endif; ?>
    </div>
  <?php endif; ?>
  <?php if ($t['caption']): ?><p class="cl-cap"><b>Caption:</b> <?= nl2br(h($t['caption'])) ?></p><?php endif; ?>
<?php endif; ?>
</main>
</body>
</html>
