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
.camp{background:#000;color:#fff;padding:56px 70px}
.camp h2{font:800 40px Montserrat,Arial,sans-serif;color:#ccff00;margin:0 0 6px}
.camp .sub{font:700 18px Montserrat,Arial,sans-serif;color:#fff;opacity:.8;margin:0 0 26px}
.cgrid{display:grid;grid-template-columns:1fr 1fr;gap:22px 40px}
.cgrid div b{display:block;font:700 13px Montserrat,Arial,sans-serif;color:#ccff00;text-transform:uppercase;letter-spacing:.06em;margin-bottom:6px}
.cgrid div p,.cgrid div li{font:16.5px/1.5 Arial,sans-serif;margin:0;color:#eee}
.cgrid ul{margin:0;padding-left:20px}
.km{grid-column:1/-1;border-left:5px solid #ccff00;padding-left:16px}
.km p{font:700 22px/1.4 Arial,sans-serif!important;color:#fff!important}
.phases{padding:50px 56px;background:#fff}
.phases h2,.plan h2,.ideas h2{font:800 36px Montserrat,Arial,sans-serif;color:#111;margin:0 0 24px}
.prow{display:grid;grid-auto-flow:column;grid-auto-columns:1fr;gap:18px}
.ph{background:#f4f4f4;border-top:6px solid #ccff00;padding:18px 18px 14px;border-radius:6px}
.ph .t{font:700 13px Montserrat,Arial,sans-serif;color:#4285F4;text-transform:uppercase}
.ph h3{font:800 22px Montserrat,Arial,sans-serif;margin:4px 0 8px;color:#111}
.ph p{font:italic 16px/1.45 Arial,sans-serif;color:#333;margin:0 0 10px}
.ph ul{margin:0;padding-left:18px;font:16px/1.5 Arial,sans-serif;color:#222}
.plan{padding:50px 56px;background:#fff}
.pgrid{display:grid;grid-template-columns:repeat(3,1fr);gap:24px}
.pgrid b{display:block;font:700 13px Montserrat,Arial,sans-serif;color:#666;text-transform:uppercase;letter-spacing:.06em;margin-bottom:10px;border-bottom:3px solid #ccff00;padding-bottom:6px}
.pgrid ul{margin:0;padding-left:20px;font:18px/1.6 Arial,sans-serif;color:#222}
.ideas{padding:44px 50px;background:#fff}
.igrid{display:grid;grid-template-columns:repeat(3,1fr);gap:18px}
.icard{border:1px solid #e5e5e5;border-radius:8px;overflow:hidden;display:flex;flex-direction:column;max-height:560px}
.icard img{width:100%;height:200px;object-fit:cover;background:#eee}
.icard .in{padding:12px 14px;display:flex;flex-direction:column;gap:6px;overflow:hidden}
.icard b{font:700 17px Montserrat,Arial,sans-serif;color:#111}
.icard p{font:15.5px/1.5 Arial,sans-serif;color:#333;margin:0;white-space:pre-line}
.icard a{font:13px Arial,sans-serif;color:#4285F4;word-break:break-all}
.icard small{font:12px Arial,sans-serif;color:#888}
.piece{padding:34px 44px;display:flex;gap:30px;background:#fff}
.piece .txt{flex:1;min-width:0;display:flex;flex-direction:column;gap:9px;overflow:hidden}
.fmt{align-self:flex-start;font:700 14px Arial,sans-serif;padding:4px 12px;color:#000;background:#ccff00}
.piece h2{margin:0;font:800 30px/1.15 Montserrat,Arial,sans-serif;color:#111}
.piece .meta{font:14px Arial,sans-serif;color:#666;margin:0}
.piece .hook{font:700 18px/1.4 Arial,sans-serif;color:#111;border-left:5px solid #ccff00;padding-left:12px;margin:0}
.piece ol{margin:0;padding-left:22px;font:15px/1.5 Arial,sans-serif;color:#222}
.piece .scr{font:15px/1.5 Arial,sans-serif;color:#222;margin:0;white-space:pre-line}
.refs{font:13.5px/1.5 Arial,sans-serif;margin:0;padding-left:18px}
.refs a{color:#4285F4;word-break:break-all}
.piece .pics{flex:0 0 360px}
.piece .pics img{height:170px}
.piece .pics.one img{height:520px}
.end{background:#000 url('<?= h($assets) ?>cal-end.jpg') center/cover no-repeat}
</style></head><body>
<div class="bar"><button type="button" onclick="print()">Save as PDF</button><span>In the print window choose "Save as PDF". Layout: landscape, margins none, background graphics on.</span></div>
<section class="slide cover"><h1 id="coverTitle"><?= $b['brand_name'] ? h($b['brand_name']) . '<br>' : '' ?><?= h($title) ?></h1><img src="<?= h($assets) ?>cal-cover-art.png" alt=""></section>
<section class="slide intro"><h2>The ideas</h2><p><?= h((string)($w['intro'] ?? '')) ?></p>
  <ol><?php foreach ($w['concepts'] as $c): ?><li><?= h((string)$c['title']) ?></li><?php endforeach; ?></ol></section>
<?php $cp = (array)($w['campaign'] ?? []); $L = fn($k) => array_values(array_filter((array)($cp[$k] ?? []), 'strlen')); ?>
<?php if (array_filter([$cp['objective'] ?? '', $cp['audience'] ?? '', $cp['key_message'] ?? ''])): ?>
<section class="slide camp"><h2>The campaign</h2><?php if (!empty($cp['name'])): ?><p class="sub"><?= h((string)$cp['name']) ?></p><?php endif; ?>
  <div class="cgrid">
    <?php if (!empty($cp['key_message'])): ?><div class="km"><b>Key message</b><p><?= h((string)$cp['key_message']) ?></p></div><?php endif; ?>
    <?php if (!empty($cp['objective'])): ?><div><b>Objective</b><p><?= h((string)$cp['objective']) ?></p></div><?php endif; ?>
    <?php if (!empty($cp['audience'])): ?><div><b>Audience</b><p><?= h((string)$cp['audience']) ?></p></div><?php endif; ?>
    <?php if (!empty($cp['tone'])): ?><div><b>Tone</b><p><?= h((string)$cp['tone']) ?></p></div><?php endif; ?>
    <?php if ($L('platforms')): ?><div><b>Platforms</b><p><?= h(implode(' · ', $L('platforms'))) ?></p></div><?php endif; ?>
  </div></section>
<?php endif; ?>
<?php $phs = array_values(array_filter((array)($cp['phases'] ?? []), fn($p) => !empty($p['name']))); foreach (array_chunk($phs, 4) as $pi => $chunk): ?>
<section class="slide phases"><h2>How it rolls out<?= count($phs) > 4 ? ' (' . ($pi + 1) . ')' : '' ?></h2><div class="prow">
  <?php foreach ($chunk as $p): ?><div class="ph"><span class="t"><?= h((string)($p['timing'] ?? '')) ?></span><h3><?= h((string)$p['name']) ?></h3><?php if (!empty($p['focus'])): ?><p><?= h((string)$p['focus']) ?></p><?php endif; ?>
    <ul><?php foreach ((array)($p['activities'] ?? []) as $a): ?><li><?= h((string)$a) ?></li><?php endforeach; ?></ul></div><?php endforeach; ?>
</div></section>
<?php endforeach; ?>
<?php if ($L('deliverables') || $L('kpis') || $L('next_steps')): ?>
<section class="slide plan"><h2>What you get</h2><div class="pgrid">
  <?php foreach (['deliverables' => 'Deliverables', 'kpis' => 'How we\'ll measure it', 'next_steps' => 'Next steps'] as $k => $lb): if (!$L($k)) continue; ?>
    <div><b><?= $lb ?></b><ul><?php foreach ($L($k) as $x): ?><li><?= h($x) ?></li><?php endforeach; ?></ul></div>
  <?php endforeach; ?>
</div></section>
<?php endif; ?>
<?php foreach ($w['concepts'] as $n => $c): $imgs = array_values(array_filter(array_map(fn($x) => $pics[(int)$x] ?? null, (array)($c['idea_ids'] ?? [])))); $imgs = array_slice($imgs, 0, 6); ?>
<section class="slide concept">
  <div class="txt"><span class="tag">Idea <?= $n + 1 ?></span><h2><?= h((string)$c['title']) ?></h2>
    <p class="big"><?= h((string)$c['big_idea']) ?></p>
    <p class="desc"><?= h((string)$c['description']) ?></p>
    <?php if (!empty($c['execution'])): ?><span class="lbl">How we'd do it</span><ul><?php foreach ((array)$c['execution'] as $e): ?><li><?= h((string)$e) ?></li><?php endforeach; ?></ul><?php endif; ?>
    <?php if (!empty($c['sample_caption'])): ?><span class="lbl">Sample caption</span><p class="cap"><?= h((string)$c['sample_caption']) ?></p><?php endif; ?>
    <?php if (!empty($c['why_it_works'])): ?><span class="lbl">Why it works</span><p class="why"><?= h((string)$c['why_it_works']) ?></p><?php endif; ?>
    <?php if (!empty($c['reference_links'])): ?><span class="lbl">References</span><ul class="refs"><?php foreach ((array)$c['reference_links'] as $l): ?><li><a href="<?= h((string)$l) ?>"><?= h((string)$l) ?></a></li><?php endforeach; ?></ul><?php endif; ?>
  </div>
  <?php if ($imgs): ?><div class="pics<?= count($imgs) === 1 ? ' one' : '' ?>"><?php foreach ($imgs as $src): ?><img src="<?= h($src) ?>" alt="" onerror="this.remove()"><?php endforeach; ?></div><?php endif; ?>
</section>
<?php endforeach; ?>
<?php $plan = array_values((array)($w['content'] ?? [])); if ($plan): ?>
<section class="slide intro"><h2>The content plan</h2><p><?= count($plan) ?> pieces across the campaign.</p>
  <ol><?php foreach ($plan as $p): ?><li><?= h((string)$p['format']) ?>: <?= h((string)$p['title']) ?><?= $p['phase'] ? ' <span style="color:#fff;opacity:.6;font-weight:400">· ' . h((string)$p['phase']) . '</span>' : '' ?></li><?php endforeach; ?></ol></section>
<?php endif; ?>
<?php foreach ($plan as $n => $p): $imgs = array_slice(array_values(array_filter(array_map(fn($x) => $pics[(int)$x] ?? null, (array)($p['idea_ids'] ?? [])))), 0, 4); ?>
<section class="slide piece">
  <div class="txt"><span class="fmt"><?= h((string)$p['format']) ?> <?= $n + 1 ?></span><h2><?= h((string)$p['title']) ?></h2>
    <?php if ($p['phase'] || $p['concept']): ?><p class="meta"><?= h(implode(' · ', array_filter([(string)$p['phase'], (string)$p['concept']]))) ?></p><?php endif; ?>
    <?php if ($p['hook']): ?><span class="lbl">Hook</span><p class="hook"><?= h((string)$p['hook']) ?></p><?php endif; ?>
    <?php if (!empty($p['visuals'])): ?><span class="lbl"><?= in_array($p['format'], ['Reel', 'Video', 'Story'], true) ? 'Shots' : 'What we see' ?></span><ol><?php foreach ((array)$p['visuals'] as $v): ?><li><?= h((string)$v) ?></li><?php endforeach; ?></ol><?php endif; ?>
    <?php if ($p['script']): ?><span class="lbl">Voice-over / on-screen text</span><p class="scr"><?= h((string)$p['script']) ?></p><?php endif; ?>
    <?php if ($p['caption']): ?><span class="lbl">Caption</span><p class="cap"><?= h((string)$p['caption']) ?></p><?php endif; ?>
    <?php if (!empty($p['reference_links'])): ?><span class="lbl">References</span><ul class="refs"><?php foreach ((array)$p['reference_links'] as $l): ?><li><a href="<?= h((string)$l) ?>"><?= h((string)$l) ?></a></li><?php endforeach; ?></ul><?php endif; ?>
  </div>
  <?php if ($imgs): ?><div class="pics<?= count($imgs) === 1 ? ' one' : '' ?>"><?php foreach ($imgs as $src): ?><img src="<?= h($src) ?>" alt="" onerror="this.remove()"><?php endforeach; ?></div><?php endif; ?>
</section>
<?php endforeach; ?>
<?php if ($w['show_ideas'] ?? 1): $short = idea_items($b, $u, true); foreach (array_chunk($short, 3) as $k => $chunk): ?>
<section class="slide ideas"><h2>The shortlisted ideas<?= count($short) > 3 ? ' (' . ($k + 1) . '/' . ceil(count($short) / 3) . ')' : '' ?></h2><div class="igrid">
  <?php foreach ($chunk as $i): $src = $pics[(int)$i['id']] ?? null; ?>
    <div class="icard"><?php if ($src): ?><img src="<?= h($src) ?>" alt="" onerror="this.remove()"><?php endif; ?>
      <div class="in"><b><?= h((string)($i['title'] ?: ($i['url'] ? parse_url((string)$i['url'], PHP_URL_HOST) : 'Idea'))) ?></b>
        <?php if ($i['body']): ?><p><?= h((string)$i['body']) ?></p><?php endif; ?>
        <?php if ($i['url']): ?><a href="<?= h((string)$i['url']) ?>"><?= h((string)$i['url']) ?></a><?php endif; ?>
        <small>by <?= h((string)$i['author']) ?></small></div></div>
  <?php endforeach; ?>
</div></section>
<?php endforeach; endif; ?>
<section class="slide end"></section>
<script>
(() => { const t = document.getElementById('coverTitle'); let s = 64; while ((t.scrollHeight > 420 || t.scrollWidth > 760) && s > 34) { s -= 2; t.style.fontSize = s + 'px'; } })();
// Long concepts: shrink the text a little so nothing is cut off
document.querySelectorAll('.icard .in, .ph, .pgrid > div').forEach((x) => { let s = 1; const box = x.closest('.slide'); while (box.scrollHeight > 722 && s > 0.7) { s -= 0.05; x.style.zoom = s; } });
document.querySelectorAll('.concept .txt, .piece .txt').forEach((x) => { let s = 1; while (x.scrollHeight > x.clientHeight + 2 && s > 0.72) { s -= 0.04; x.style.zoom = s; } });
</script>
</body></html>
<?php exit;
