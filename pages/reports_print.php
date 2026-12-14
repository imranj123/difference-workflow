<?php
// The client PDF for a posting report. Same look as the content calendar and ideation decks.
$assets = rtrim((string)cfg('app_url'), '/') . '/assets/';
$all = report_rows($r);
$posts = array_values(array_filter($all, fn($x) => $x['kind'] !== 'story'));
$stories = array_values(array_filter($all, fn($x) => $x['kind'] === 'story'));
$counts = report_counts($all);
$period = date('j M', strtotime($r['date_from'])) . ' – ' . date('j M Y', strtotime($r['date_to']));
$logo = brand_logo_url((int)$r['brand_id']);
header('X-Robots-Tag: noindex');
?><!doctype html>
<html lang="en"><head><meta charset="utf-8">
<title><?= h($r['brand_name'] . ' – ' . $r['title']) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800&display=swap" rel="stylesheet">
<style>
@page{size:1280px 720px;margin:0}
*{box-sizing:border-box}
html,body{margin:0;background:#3a3a3a;font-family:Arial,Helvetica,sans-serif;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.bar{position:sticky;top:0;z-index:5;background:#111;color:#fff;padding:10px 16px;display:flex;gap:12px;align-items:center;font:14px Montserrat,Arial,sans-serif}
.bar button{background:#ccff00;color:#000;border:0;border-radius:8px;padding:9px 16px;font:700 14px Montserrat,Arial,sans-serif;cursor:pointer}
.bar span{opacity:.75}
.slide{width:1280px;height:720px;margin:20px auto;position:relative;overflow:hidden;background:#fff;page-break-after:always;break-after:page}
@media print{body{background:none}.bar{display:none}.slide{margin:0}}
.cover{background:#000}
.cover h1{position:absolute;left:38px;top:40px;margin:0;font:800 64px/1.04 Montserrat,Arial,sans-serif;color:#ccff00;text-transform:uppercase;max-width:760px}
.cover p{position:absolute;left:40px;top:300px;margin:0;font:700 26px Montserrat,Arial,sans-serif;color:#fff}
.cover .blogo{position:absolute;left:40px;bottom:44px;width:110px;height:110px;object-fit:contain;background:#fff;border-radius:14px;padding:8px}
.cover .art{position:absolute;left:63.8%;top:43.73%;width:36.2%;height:56.27%}
.glance{background:#000;color:#fff;padding:70px 80px}
.glance h2,.list h2{font:800 40px Montserrat,Arial,sans-serif;color:#ccff00;margin:0 0 40px}
.list h2{color:#111;font-size:34px;margin-bottom:20px}
.nums{display:flex;flex-wrap:wrap;gap:24px}
.num{flex:1 1 200px;background:#141414;border-top:6px solid #ccff00;padding:26px 24px}
.num b{display:block;font:800 72px/1 Montserrat,Arial,sans-serif;color:#ccff00}
.num span{display:block;margin-top:10px;font:700 20px Montserrat,Arial,sans-serif}
.glance .total{margin-top:40px;font:20px Arial,sans-serif;opacity:.8}
.list{padding:40px 56px}
table{width:100%;border-collapse:collapse}
th{font:700 13px Montserrat,Arial,sans-serif;color:#666;text-transform:uppercase;letter-spacing:.06em;text-align:left;padding:0 12px 10px;border-bottom:3px solid #ccff00}
td{padding:9px 12px;border-bottom:1px solid #eee;font:16px/1.35 Arial,sans-serif;color:#111;vertical-align:middle}
td.d{white-space:nowrap;font-weight:700;width:150px}
td.th{width:76px}
td.th img{width:58px;height:58px;object-fit:cover;border-radius:6px;display:block;background:#eee}
.ty{display:inline-block;padding:3px 10px;font:700 13px Arial,sans-serif;background:#ccff00;color:#000;white-space:nowrap}
.ty.Reel,.ty.Story-reel{background:#111;color:#ccff00}
.ty.Story{background:#4285F4;color:#fff}
td a{color:#4285F4;font-size:13.5px;word-break:break-all}
.sgrid{display:grid;grid-template-columns:repeat(5,1fr);gap:18px}
.sc{display:flex;flex-direction:column;gap:6px}
.sp{height:430px;border-radius:10px;overflow:hidden;background:#f1f1f1}
.sp img{width:100%;height:100%;object-fit:cover;display:block}
.sc b{font:700 15px Montserrat,Arial,sans-serif;color:#111}
.sc span{font:14px/1.35 Arial,sans-serif;color:#333}
.note{background:#000;color:#fff;padding:70px 80px}
.note h2{font:800 40px Montserrat,Arial,sans-serif;color:#ccff00;margin:0 0 26px}
.note p{font:22px/1.6 Arial,sans-serif;white-space:pre-line;margin:0;max-width:1000px}
.end{background:#000 url('<?= h($assets) ?>cal-end.jpg') center/cover no-repeat}
</style></head><body>
<div class="bar"><button type="button" onclick="print()">Save as PDF</button><span>In the print window choose "Save as PDF". Layout: landscape, margins none, background graphics on.</span></div>
<section class="slide cover"><h1><?= h($r['brand_name']) ?><br>Posting report</h1><p><?= h($period) ?></p><?php if ($logo): ?><img class="blogo" src="<?= h($logo) ?>" alt=""><?php endif; ?><img class="art" src="<?= h($assets) ?>cal-cover-art.png" alt=""></section>
<section class="slide glance"><h2>At a glance</h2>
  <div class="nums"><?php foreach ($counts as $k => $n): ?><div class="num"><b><?= (int)$n ?></b><span><?= h($n === 1 ? $k : ($k === 'Story' ? 'Stories' : $k . 's')) ?></span></div><?php endforeach; ?></div>
  <p class="total"><?= count($all) ?> pieces of content between <?= h($period) ?>.</p>
</section>
<?php $pg = array_chunk($posts, 8); foreach ($pg as $i => $chunk): ?>
<section class="slide list"><h2>What we posted<?= count($pg) > 1 ? ' (' . ($i + 1) . '/' . count($pg) . ')' : '' ?></h2>
  <table><thead><tr><th>Date</th><th></th><th>Type</th><th>Post</th></tr></thead><tbody>
  <?php foreach ($chunk as $x): ?><tr><td class="d"><?= h(date('D, j M', strtotime($x['date']))) ?></td><td class="th"><?php if ($x['thumb']): ?><img src="<?= h($x['thumb']) ?>" alt="" onerror="this.style.visibility='hidden'"><?php endif; ?></td>
    <td><span class="ty <?= h(str_replace(' ', '-', $x['type'])) ?>"><?= h($x['type']) ?></span></td>
    <td><?= h($x['title']) ?><?php foreach ($x['links'] as $l): ?><br><a href="<?= h($l['url']) ?>"><?= h($l['url']) ?></a><?php endforeach; ?></td></tr><?php endforeach; ?>
  </tbody></table></section>
<?php endforeach; ?>
<?php $withPics = (bool)array_filter($stories, fn($x) => $x['thumb']); ?>
<?php if ($withPics): $sg = array_chunk($stories, 5); foreach ($sg as $i => $chunk): ?>
<section class="slide list"><h2>Stories<?= count($sg) > 1 ? ' (' . ($i + 1) . '/' . count($sg) . ')' : '' ?></h2>
  <div class="sgrid"><?php foreach ($chunk as $x): ?><div class="sc"><div class="sp"><?php if ($x['thumb']): ?><img src="<?= h($x['thumb']) ?>" alt=""><?php endif; ?></div><b><?= h(date('D, j M', strtotime($x['date']))) ?></b><span><?= h($x['title']) ?></span></div><?php endforeach; ?></div>
</section>
<?php endforeach; else: ?>
<?php $sg = array_chunk($stories, 12); foreach ($sg as $i => $chunk): ?>
<section class="slide list"><h2>Stories<?= count($sg) > 1 ? ' (' . ($i + 1) . '/' . count($sg) . ')' : '' ?></h2>
  <table><thead><tr><th>Date</th><th>Story</th></tr></thead><tbody>
  <?php foreach ($chunk as $x): ?><tr><td class="d"><?= h(date('D, j M', strtotime($x['date']))) ?></td><td><?= h($x['title']) ?></td></tr><?php endforeach; ?>
  </tbody></table></section>
<?php endforeach; endif; ?>
<?php if (trim((string)$r['note']) !== ''): ?><section class="slide note"><h2>Notes</h2><p><?= h((string)$r['note']) ?></p></section><?php endif; ?>
<section class="slide end"></section>
</body></html>
