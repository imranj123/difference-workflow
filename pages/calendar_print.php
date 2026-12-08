<?php
// The client deck as 16:9 slides: your cover, the month grid, a page per post/blog, reel ideas, extra ideas, your closing slide.
// The browser's "Save as PDF" turns it into the file.
$items = cal_items((int)$c['id']);
$dated = array_values(array_filter($items, fn($i) => $i['item_date'] !== null));
$pages = array_values(array_filter($dated, fn($i) => in_array($i['kind'], ['post', 'carousel', 'blog'], true)));
$reels = array_values(array_filter($dated, fn($i) => $i['kind'] === 'reel'));
$ideas = array_values(array_filter($items, fn($i) => $i['item_date'] === null && $i['kind'] !== 'story'));
$assets = rtrim((string)cfg('app_url'), '/') . '/assets/';
$img = fn($f) => str_starts_with((string)$f['mime'], 'image/');
header('X-Robots-Tag: noindex');
?><!doctype html>
<html lang="en"><head><meta charset="utf-8">
<title><?= h($c['brand_name'] . ' Social Media ' . cal_label($c)) ?></title>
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
/* Cover */
.cover{background:#000}
.cover h1{position:absolute;left:38px;top:40px;margin:0;font:800 74px/1.02 Montserrat,Arial,sans-serif;color:#ccff00;text-transform:uppercase;letter-spacing:.2px;max-width:1210px}
.cover img{position:absolute;left:63.8%;top:43.73%;width:36.2%;height:56.27%}
/* Calendar */
.cal{background:#000;color:#ccff00}
.cal .mt{position:absolute;left:32px;top:16px;font:700 15px Arial,sans-serif;color:#ccff00}
.cal .grid{position:absolute;left:30px;right:30px;top:58px;bottom:26px;display:flex;flex-direction:column}
.cal .hd{display:grid;grid-template-columns:repeat(7,1fr);border:1px solid #fff;height:44px;margin-bottom:14px}
.cal .hd div{border-left:1px solid #fff;display:flex;align-items:center;justify-content:center;font:700 16px Arial,sans-serif;color:#ccff00}
.cal .hd div:first-child{border-left:0}
.cal .bd{flex:1;display:grid;grid-template-columns:repeat(7,1fr);grid-auto-rows:1fr;border-top:1px solid #fff;border-left:1px solid #fff}
.cal .c{border-right:1px solid #fff;border-bottom:1px solid #fff;padding:6px 8px;display:flex;flex-direction:column;gap:4px;min-height:0;overflow:hidden}
.cal .d{font:700 12px Arial,sans-serif;color:#ccff00;margin-bottom:2px}
.cal .chip{display:block;margin:0 8px;background:var(--k);color:#fff;border-radius:4px;text-align:center;font:700 13px Arial,sans-serif;padding:3px 4px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
/* Content pages */
.page{padding:34px 40px}
.tag{display:inline-block;background:#4285F4;color:#fff;font:700 20px Arial,sans-serif;padding:4px 12px}
.meta{font:600 13px Montserrat,Arial,sans-serif;color:#555;margin:10px 0 0}
.body{position:absolute;left:40px;right:40px;top:110px;bottom:30px;display:flex;gap:26px}
.concept{font:15px/1.5 Arial,sans-serif;color:#222;white-space:pre-line;max-height:100%;overflow:hidden}
.side{flex:0 0 300px}
.imgs{flex:1;display:flex;gap:14px;align-items:flex-start;min-width:0}
.imgs figure{margin:0;flex:1;min-width:0;display:flex;flex-direction:column;max-height:100%}
.imgs figcaption{font:700 15px Arial,sans-serif;margin:0 0 8px;color:#111}
.imgs img{width:100%;max-height:540px;object-fit:contain;object-position:left top}
.imgs.many{flex-wrap:wrap;align-content:flex-start}
.imgs.many figure{flex:0 0 calc(25% - 11px)}
.imgs.many img{max-height:250px}
.slides{position:absolute;left:40px;right:40px;top:100px;bottom:26px;columns:2;column-gap:60px;font:14px/1.4 Arial,sans-serif;color:#111}
.slides div{break-inside:avoid;margin:0 0 16px}
.slides .sn{font-weight:700;display:block;margin-bottom:2px}
.cap{font:13px/1.45 Arial,sans-serif;color:#333;margin-top:12px}
/* Reel ideas table */
.reels table{position:absolute;left:40px;right:40px;top:100px;border-collapse:collapse;width:calc(100% - 80px);table-layout:fixed}
.reels th{background:#000;color:#fff;font:700 15px Arial,sans-serif;padding:10px;border:1px solid #000}
.reels td{border:1px solid #000;padding:10px;font:14px/1.45 Arial,sans-serif;vertical-align:top;word-break:break-word;color:#111;height:60px}
.reels td a{color:#1155cc}
.reels .concepttd{height:330px;font-weight:700}
/* Closing */
.end{background:#000 url('<?= h($assets) ?>cal-end.jpg') center/cover no-repeat}
</style></head>
<body>
<div class="bar"><button type="button" onclick="print()">Save as PDF</button><span>In the print window choose "Save as PDF". Layout: landscape, margins none, background graphics on.</span></div>

<section class="slide cover"><h1 id="coverTitle"><?= h($c['brand_name']) ?><br>Social Media<br><?= h(cal_label($c)) ?></h1><img src="<?= h($assets) ?>cal-cover-art.png" alt=""></section>

<?php foreach (cal_months($c, $items) as $m): $first = strtotime($m . '-01'); $days = (int)date('t', $first); $lead = (int)date('w', $first); $cells = (int)ceil(($lead + $days) / 7) * 7;
  $by = []; foreach ($dated as $it) if (substr($it['item_date'], 0, 7) === $m) $by[(int)substr($it['item_date'], 8, 2)][] = $it; ?>
<section class="slide cal"><div class="mt"><?= h(date('F', $first)) ?>&nbsp; - <?= date('Y', $first) ?></div>
  <div class="grid"><div class="hd"><?php foreach (['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'] as $dn): ?><div><?= $dn ?></div><?php endforeach; ?></div>
    <div class="bd"><?php for ($i = 0; $i < $cells; $i++): $d = $i - $lead + 1; ?><div class="c"><?php if ($d >= 1 && $d <= $days): ?><span class="d"><?= $d ?></span><?php foreach ($by[$d] ?? [] as $it): ?><span class="chip" style="--k:<?= h($it['color']) ?>"><?= h($it['label']) ?></span><?php endforeach; endif; ?></div><?php endfor; ?></div>
  </div></section>
<?php endforeach; ?>

<?php
// Long text is split into pages that follow the post in order, instead of being cut off.
$split = function (string $txt, int $max): array {
    $txt = trim($txt); if (mb_strlen($txt) <= $max) return [$txt];
    $parts = []; $cur = '';
    foreach (preg_split('/(?<=[.!?\n])\s+/u', $txt) as $sent) {
        if ($cur !== '' && mb_strlen($cur) + mb_strlen($sent) + 1 > $max) { $parts[] = $cur; $cur = ''; }
        $cur .= ($cur === '' ? '' : ' ') . $sent;
        while (mb_strlen($cur) > $max) { $parts[] = mb_substr($cur, 0, $max); $cur = mb_substr($cur, $max); }
    }
    if ($cur !== '') $parts[] = $cur;
    return $parts;
};
foreach ($pages as $it): $files = array_values(array_filter(cal_files((int)$it['id']), $img)); $slides = $it['kind'] === 'carousel' ? array_values(array_filter($it['slides_list'], fn($s) => trim((string)$s) !== '')) : [];
  // Idea text that only repeats the slide copy (often the last slide, from an import) is left out: the slide pages show it in order.
  $norm = fn($x) => preg_replace('/\s+/u', ' ', mb_strtolower(trim(preg_replace('/(…|\.\.\.)\s*$/u', '', (string)$x))));
  if ($slides && $norm($it['concept']) !== '' && str_contains($norm(implode("\n", $slides)), $norm($it['concept']))) $it['concept'] = '';
  $cParts = $split((string)$it['concept'], $files ? 700 : 1500); $it['concept'] = array_shift($cParts); ?>
<section class="slide page"><span class="tag"><?= h($it['heading']) ?></span>
  <p class="meta"><?= h(date('l j F', strtotime($it['item_date']))) ?> · <?= h(CAL_KINDS[$it['kind']][1]) ?><?= $it['platforms'] ? ' · ' . h($it['platforms']) : '' ?></p>
  <div class="body">
    <?php if (trim((string)$it['concept']) !== '' || $it['caption']): ?><div class="<?= $files ? 'side' : '' ?>"><?php if (trim((string)$it['concept']) !== ''): ?><div class="concept"><?= h(trim((string)$it['concept'])) ?></div><?php endif; ?><?php if ($it['caption']): ?><div class="cap"><b>Caption:</b> <?= nl2br(h((string)$it['caption'])) ?></div><?php endif; ?></div><?php endif; ?>
    <?php if ($files): ?><div class="imgs<?= count($files) > 3 ? ' many' : '' ?>"><?php foreach (array_slice($files, 0, 8) as $f): ?><figure><?php if ($f['label']): ?><figcaption><?= h($f['label']) ?>:</figcaption><?php endif; ?><img src="<?= h(cal_file_url($f)) ?>" alt=""></figure><?php endforeach; ?></div><?php endif; ?>
  </div></section>
<?php foreach ($cParts as $more): ?>
<section class="slide page"><span class="tag"><?= h($it['heading']) ?> (continued)</span>
  <div class="body"><div><div class="concept"><?= h($more) ?></div></div></div></section>
<?php endforeach; ?>
<?php if ($slides): foreach (array_chunk($slides, 8) as $chunk => $part): ?>
<section class="slide page"><span class="tag"><?= h($it['heading']) ?> · slide copy<?= count($slides) > 8 ? ' (' . ($chunk + 1) . ' of ' . (int)ceil(count($slides) / 8) . ')' : '' ?></span>
  <div class="slides" style="column-fill:auto"><?php foreach ($part as $k => $s): $lines = preg_split('/\R/', trim((string)$s), 2); ?><div><span class="sn">Slide <?= $chunk * 8 + $k + 1 ?></span><?= h($lines[0]) ?><?php if (isset($lines[1])): ?><br><?= nl2br(h($lines[1])) ?><?php endif; ?></div><?php endforeach; ?></div></section>
<?php endforeach; endif; endforeach; ?>

<?php foreach ($ideas as $it): $files = array_values(array_filter(cal_files((int)$it['id']), $img)); ?>
<section class="slide page"><span class="tag">Extra <?= h(CAL_KINDS[$it['kind']][0]) ?> Idea<?= $it['title'] ? ' (' . h($it['title']) . ')' : '' ?></span>
  <div class="body"><?php if (trim((string)$it['concept']) !== ''): ?><div class="<?= $files ? 'side' : '' ?>"><div class="concept"><?= h(trim((string)$it['concept'])) ?></div></div><?php endif; ?>
    <?php if ($files): ?><div class="imgs<?= count($files) > 3 ? ' many' : '' ?>"><?php foreach (array_slice($files, 0, 8) as $f): ?><figure><?php if ($f['label']): ?><figcaption><?= h($f['label']) ?>:</figcaption><?php endif; ?><img src="<?= h(cal_file_url($f)) ?>" alt=""></figure><?php endforeach; ?></div><?php endif; ?></div></section>
<?php endforeach; ?>

<?php foreach (array_chunk($reels, 3) as $part): ?>
<section class="slide page reels"><span class="tag">Reel Ideas</span>
  <table><thead><tr><?php foreach ($part as $it): ?><th><?= h($it['heading']) ?></th><?php endforeach; ?></tr></thead>
  <tbody><tr><?php foreach ($part as $it): ?><td><?php foreach ($it['links_list'] as $l): ?><a href="<?= h($l['url']) ?>"><?= h($l['url']) ?></a><?= $l['label'] ? '<br>' . h($l['label']) : '' ?><br><?php endforeach; ?><?= !$it['links_list'] ? '<span style="color:#888">' . h(date('D j M', strtotime($it['item_date']))) . '</span>' : '' ?></td><?php endforeach; ?></tr>
    <tr><?php foreach ($part as $it): ?><td class="concepttd"><?= nl2br(h(trim((string)$it['concept']))) ?></td><?php endforeach; ?></tr></tbody></table></section>
<?php endforeach; ?>

<section class="slide end"></section>
<script>
// Long brand names: shrink the cover title so it fits like the original
(() => { const t = document.getElementById('coverTitle'); let s = 74; while (t.scrollWidth > 1210 && s > 40) { s -= 2; t.style.fontSize = s + 'px'; } })();
<?php if (get('auto')): ?>window.addEventListener('load', () => setTimeout(() => print(), 400));<?php endif; ?>
</script>
</body></html>
<?php exit;
