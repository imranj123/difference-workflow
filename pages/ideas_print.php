<?php
// The client deck for an ideation: cover, intro, a slide per concept (with its pictures), closing slide.
// Same look as the content calendar deck; the browser's "Save as PDF" makes the file.
$w = json_decode((string)$b['write_up'], true);
if (!$w || empty($w['concepts'])) { flash('Write up the shortlist first.', 'err'); redirect(url('ideas', ['id' => $b['id'], 'tab' => 'short'])); }
$assets = rtrim((string)cfg('app_url'), '/') . '/assets/';
$pics = [];
foreach (rows('SELECT * FROM ideas WHERE board_id = ?', [$b['id']]) as $i) {
    if ($i['file']) $pics[(int)$i['id']] = idea_img_url($i);
    elseif ($i['url'] && ($yt = idea_youtube_id((string)$i['url']))) $pics[(int)$i['id']] = "https://img.youtube.com/vi/$yt/hqdefault.jpg";
}
header('X-Robots-Tag: noindex');
$title = trim((string)($w['deck_title'] ?? '')) ?: $b['title'];
?><!doctype html>
<html lang="en"><head><meta charset="utf-8">
<title><?= h(($b['brand_name'] ? $b['brand_name'] . ' – ' : '') . $title) ?></title>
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
.cover img{position:absolute;left:63.8%;top:43.73%;width:36.2%;height:56.27%}
.intro{background:#000;color:#fff;padding:70px 80px}
.intro h2{font:800 40px Montserrat,Arial,sans-serif;color:#ccff00;margin:0 0 26px}
.intro p{font:22px/1.6 Arial,sans-serif;max-width:980px;white-space:pre-line;margin:0}
.intro ol{margin:34px 0 0;padding-left:26px;font:700 20px/1.7 Montserrat,Arial,sans-serif;color:#ccff00}
.concept{padding:36px 44px;display:flex;gap:36px}
.concept .txt{flex:1;min-width:0;overflow:hidden;display:flex;flex-direction:column;gap:12px}
.tag{align-self:flex-start;background:#4285F4;color:#fff;font:700 15px Arial,sans-serif;padding:4px 12px}
.concept h2{margin:0;font:800 34px/1.15 Montserrat,Arial,sans-serif;color:#111}
.big{font:700 19px/1.45 Arial,sans-serif;color:#111;border-left:5px solid #ccff00;padding-left:14px;margin:0}
.desc{font:15px/1.55 Arial,sans-serif;color:#333;margin:0;white-space:pre-line}
.lbl{font:700 12px Montserrat,Arial,sans-serif;color:#666;text-transform:uppercase;letter-spacing:.06em;margin-top:4px}
.concept ul{margin:0;padding-left:20px;font:14.5px/1.5 Arial,sans-serif;color:#222}
.cap{font:italic 14.5px/1.5 Arial,sans-serif;color:#333;background:#f4f4f4;padding:10px 14px;border-radius:6px;margin:0;white-space:pre-line}
.why{font:14.5px/1.5 Arial,sans-serif;color:#222;margin:0}
.pics{flex:0 0 430px;display:grid;grid-template-columns:1fr 1fr;gap:10px;align-content:start}
.pics img{width:100%;height:205px;object-fit:cover;border-radius:6px;background:#eee}
.pics.one{grid-template-columns:1fr}.pics.one img{height:600px;object-fit:cover}
.end{background:#000 url('<?= h($assets) ?>cal-end.jpg') center/cover no-repeat}
</style></head><body>
<div class="bar"><button type="button" onclick="print()">Save as PDF</button><span>In the print window choose "Save as PDF". Layout: landscape, margins none, background graphics on.</span></div>
<section class="slide cover"><h1 id="coverTitle"><?= $b['brand_name'] ? h($b['brand_name']) . '<br>' : '' ?><?= h($title) ?></h1><img src="<?= h($assets) ?>cal-cover-art.png" alt=""></section>
<section class="slide intro"><h2>The ideas</h2><p><?= h((string)($w['intro'] ?? '')) ?></p>
  <ol><?php foreach ($w['concepts'] as $c): ?><li><?= h((string)$c['title']) ?></li><?php endforeach; ?></ol></section>
<?php foreach ($w['concepts'] as $n => $c): $imgs = array_values(array_filter(array_map(fn($x) => $pics[(int)$x] ?? null, (array)($c['idea_ids'] ?? [])))); $imgs = array_slice($imgs, 0, 6); ?>
<section class="slide concept">
  <div class="txt"><span class="tag">Idea <?= $n + 1 ?></span><h2><?= h((string)$c['title']) ?></h2>
    <p class="big"><?= h((string)$c['big_idea']) ?></p>
    <p class="desc"><?= h((string)$c['description']) ?></p>
    <?php if (!empty($c['execution'])): ?><span class="lbl">How we'd do it</span><ul><?php foreach ((array)$c['execution'] as $e): ?><li><?= h((string)$e) ?></li><?php endforeach; ?></ul><?php endif; ?>
    <?php if (!empty($c['sample_caption'])): ?><span class="lbl">Sample caption</span><p class="cap"><?= h((string)$c['sample_caption']) ?></p><?php endif; ?>
    <?php if (!empty($c['why_it_works'])): ?><span class="lbl">Why it works</span><p class="why"><?= h((string)$c['why_it_works']) ?></p><?php endif; ?>
  </div>
  <?php if ($imgs): ?><div class="pics<?= count($imgs) === 1 ? ' one' : '' ?>"><?php foreach ($imgs as $src): ?><img src="<?= h($src) ?>" alt="" onerror="this.remove()"><?php endforeach; ?></div><?php endif; ?>
</section>
<?php endforeach; ?>
<section class="slide end"></section>
<script>
(() => { const t = document.getElementById('coverTitle'); let s = 64; while ((t.scrollHeight > 420 || t.scrollWidth > 760) && s > 34) { s -= 2; t.style.fontSize = s + 'px'; } })();
// Long concepts: shrink the text a little so nothing is cut off
document.querySelectorAll('.concept .txt').forEach((x) => { let s = 1; while (x.scrollHeight > x.clientHeight + 2 && s > 0.72) { s -= 0.04; x.style.zoom = s; } });
</script>
</body></html>
<?php exit;
