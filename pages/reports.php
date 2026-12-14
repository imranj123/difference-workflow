<?php
// Posting reports: pick a client and dates, the app lists what was posted, the team adds stories, then a client PDF.
$u = require_role('admin', 'manager');
$r = get('id') ? report_get((int)get('id')) : null;
if (get('id') && !$r) { flash('That report no longer exists.', 'err'); redirect(url('reports')); }
if ($r && get('print')) { require __DIR__ . '/reports_print.php'; exit; }

if (is_post()) {
    check_csrf();
    try {
        $do = post('do');
        if ($do === 'create') {
            $bid = (int)post('brand_id'); $b = $bid ? brand_get($bid) : null;
            if (!$b) throw new RuntimeException('Pick a client.');
            $from = post('date_from'); $to = post('date_to');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) throw new RuntimeException('Pick the dates.');
            if ($to < $from) throw new RuntimeException('The end date is before the start date.');
            $title = 'Posting report · ' . date('j M', strtotime($from)) . ' – ' . date('j M Y', strtotime($to));
            q('INSERT INTO reports (brand_id, date_from, date_to, title, created_by) VALUES (?, ?, ?, ?, ?)', [$bid, $from, $to, $title, $u['id']]);
            redirect(url('reports', ['id' => db()->lastInsertId()]));
        }
        if ($do === 'delete' && $r) { q('DELETE FROM reports WHERE id = ?', [$r['id']]); flash('Report deleted.'); redirect(url('reports')); }
        if ($do === 'save' && $r) {
            $from = post('date_from'); $to = post('date_to');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) || $to < $from) throw new RuntimeException('Check the dates.');
            $all = array_map('intval', (array)($_POST['all_jobs'] ?? []));
            $keep = array_map('intval', (array)($_POST['keep'] ?? []));
            $skip = array_values(array_diff($all, $keep));
            $sin = (array)($_POST['story'] ?? []);
            foreach ($sin as $k => &$s) {
                if (!empty($s['remove_pic'])) $s['pic'] = '';
                $fl = ['name' => $_FILES['story']['name'][$k]['pic_file'] ?? '', 'tmp_name' => $_FILES['story']['tmp_name'][$k]['pic_file'] ?? '', 'error' => $_FILES['story']['error'][$k]['pic_file'] ?? UPLOAD_ERR_NO_FILE];
                if ($fl['error'] !== UPLOAD_ERR_NO_FILE && ($n = report_save_pic((int)$r['id'], $fl))) $s['pic'] = $n;
            }
            unset($s);
            q('UPDATE reports SET title = ?, date_from = ?, date_to = ?, skip_json = ?, extra_json = ?, stories_json = ?, note = ?, updated_at = NOW() WHERE id = ?', [
                mb_substr(trim(post('title')) ?: $r['title'], 0, 200), $from, $to, json_encode($skip),
                json_encode(report_rows_in((array)($_POST['extra'] ?? []), false)), json_encode(report_rows_in($sin, true)),
                mb_substr(trim(post('note')), 0, 3000) ?: null, $r['id']]);
            flash('Report saved.');
            if (post('then') === 'pdf') redirect(url('reports', ['id' => $r['id'], 'saved' => 1, 'open' => 1]));
            redirect(url('reports', ['id' => $r['id']]));
        }
    } catch (RuntimeException $e) { flash($e->getMessage(), 'err'); redirect($r ? url('reports', ['id' => $r['id']]) : url('reports')); }
}

if (!$r):
    $brands = rows('SELECT id, name, color, cycle_day, manager_id FROM brands WHERE active = 1 AND is_internal = 0 ORDER BY (manager_id = ?) DESC, name', [$u['id']]);
    $list = rows('SELECT r.*, b.name brand_name, b.color brand_color, us.name by_name FROM reports r JOIN brands b ON b.id = r.brand_id LEFT JOIN users us ON us.id = r.created_by ORDER BY r.date_to DESC, r.id DESC LIMIT 200');
    $ranges = []; foreach ($brands as $b) $ranges[(int)$b['id']] = report_default_range($b);
    page_start('Posting reports', 'reports');
?>
<header class="top"><div class="grow"><h1>Posting reports</h1><p class="muted small">Everything posted for a client in a period, with the dates. Add the stories, then download a PDF for the client.</p></div></header>
<div class="cal-list-grid">
  <section>
    <?php if ($list): ?><div class="queue">
      <?php foreach ($list as $x): ?>
        <a class="card qcard cal-card" href="<?= h(url('reports', ['id' => $x['id']])) ?>">
          <div class="tc-top"><span class="brand"><?= brand_mark((int)$x['brand_id'], $x['brand_color'], 16) ?><?= h($x['brand_name']) ?></span></div>
          <strong><?= h(date('j M', strtotime($x['date_from']))) ?> – <?= h(date('j M Y', strtotime($x['date_to']))) ?></strong>
          <div class="tc-meta"><span class="muted small"><?= $x['by_name'] ? 'By ' . h($x['by_name']) . ' · ' : '' ?><?= h(nice_time($x['updated_at'] ?: $x['created_at'])) ?></span></div>
        </a>
      <?php endforeach; ?>
    </div><?php else: ?><div class="card"><p class="muted">No reports yet. Make the first one on the right.</p></div><?php endif; ?>
  </section>
  <form method="post" class="card form cal-new"><?= csrf_field() ?>
    <h2>New report</h2>
    <div class="field"><label for="r_brand">Client</label><select id="r_brand" name="brand_id" required data-ranges="<?= h(json_encode($ranges)) ?>"><option value="">Choose a client</option><?php foreach ($brands as $b): ?><option value="<?= (int)$b['id'] ?>"><?= h($b['name']) ?></option><?php endforeach; ?></select></div>
    <div class="grid2r">
      <div class="field"><label for="r_from">From</label><input id="r_from" type="date" name="date_from" required></div>
      <div class="field"><label for="r_to">To</label><input id="r_to" type="date" name="date_to" required></div>
    </div>
    <p class="muted small">The dates fill in from the client's month in Settings. Change them if you need to.</p>
    <div class="actions"><button class="btn pri" name="do" value="create">Make report</button></div>
  </form>
</div>
<script>
(() => { const s = document.getElementById('r_brand'); const R = JSON.parse(s.dataset.ranges || '{}');
  s.addEventListener('change', () => { const v = R[s.value]; if (v) { document.getElementById('r_from').value = v[0]; document.getElementById('r_to').value = v[1]; } }); })();
</script>
<?php page_end(); return; endif;

$rowsAll = report_rows($r, true);
$jobs = array_values(array_filter($rowsAll, fn($x) => $x['kind'] === 'job'));
$extra = report_json($r['extra_json']); $stories = report_json($r['stories_json']);
$counts = report_counts(array_filter($rowsAll, fn($x) => !$x['skipped']));
page_start($r['brand_name'] . ' · Posting report', 'reports');
?>
<header class="top"><div class="grow"><p class="crumb"><a href="<?= h(url('reports')) ?>"><?= icon('back', 14) ?>Posting reports</a> / <?= h($r['brand_name']) ?></p>
  <h1><?= h($r['brand_name']) ?></h1>
  <p class="muted small"><?= $counts ? h(implode(' · ', array_map(fn($k, $n) => report_plural($k, $n), array_keys($counts), $counts))) : 'Nothing in this report yet' ?></p></div>
  <form method="post"><?= csrf_field() ?><button class="btn sm ghost" name="do" value="delete" data-confirm="Delete this report?"><?= icon('trash', 14) ?>Delete</button></form>
</header>
<form method="post" class="rep-form" enctype="multipart/form-data"><?= csrf_field() ?>
  <section class="wu-sec wu-ov"><h3 class="wu-title"><span class="wu-ic"><?= icon('calendar', 16) ?></span>Report</h3>
    <div class="field"><label for="rp_t">Title on the PDF</label><input id="rp_t" name="title" value="<?= h($r['title']) ?>"></div>
    <div class="grid2r">
      <div class="field"><label for="rp_f">From</label><input id="rp_f" type="date" name="date_from" value="<?= h($r['date_from']) ?>"></div>
      <div class="field"><label for="rp_to">To</label><input id="rp_to" type="date" name="date_to" value="<?= h($r['date_to']) ?>"></div>
    </div>
    <p class="muted small">Change the dates and save to pick up posts from a different period.</p>
  </section>

  <section class="wu-sec wu-camp"><h3 class="wu-title"><span class="wu-ic"><?= icon('ok', 16) ?></span>Posted from the app <span class="muted small">· <?= count($jobs) ?> · untick anything to leave out</span></h3>
    <?php if (!$jobs): ?><p class="muted">No jobs reached Posted in these dates. Add them below if they were posted outside the app.</p><?php endif; ?>
    <ul class="rep-jobs">
      <?php foreach ($jobs as $j): ?>
        <li><input type="hidden" name="all_jobs[]" value="<?= $j['id'] ?>">
          <label class="rep-job<?= $j['skipped'] ? ' off' : '' ?>"><input type="checkbox" name="keep[]" value="<?= $j['id'] ?>"<?= $j['skipped'] ? '' : ' checked' ?>>
            <span class="rep-th"><?php if ($j['thumb']): ?><img src="<?= h($j['thumb']) ?>" alt="" loading="lazy" onerror="this.remove()"><?php endif; ?></span>
            <span class="rep-d"><?= h(date('D j M', strtotime($j['date']))) ?></span>
            <span class="n-tag t-<?= ['Reel' => 'purple', 'Story reel' => 'amber', 'Carousel' => 'blue'][$j['type']] ?? 'green' ?>"><?= h($j['type']) ?></span>
            <span class="rep-title"><?= h($j['title']) ?></span>
            <?php foreach ($j['links'] as $l): ?><a class="small" href="<?= h($l['url']) ?>" target="_blank" rel="noopener"><?= h($l['label']) ?></a><?php endforeach; ?>
          </label></li>
      <?php endforeach; ?>
    </ul>
  </section>

  <section class="wu-sec wu-phases"><h3 class="wu-title"><span class="wu-ic"><?= icon('plus', 16) ?></span>Posted outside the app <span class="muted small">· optional</span></h3>
    <div class="rep-rows" data-rows="extra">
      <?php $ex = $extra; $ex[] = ['date' => '', 'type' => 'Post', 'title' => '', 'url' => '']; foreach ($ex as $k => $x): ?>
        <div class="rep-row"><input type="date" name="extra[<?= $k ?>][date]" value="<?= h((string)$x['date']) ?>" aria-label="Date">
          <select name="extra[<?= $k ?>][type]" aria-label="Type"><?php foreach (['Post', 'Carousel', 'Reel', 'Story reel', 'Video', 'Other'] as $o): ?><option<?= $o === ($x['type'] ?? '') ? ' selected' : '' ?>><?= $o ?></option><?php endforeach; ?></select>
          <input name="extra[<?= $k ?>][title]" value="<?= h((string)$x['title']) ?>" placeholder="What was posted" aria-label="What was posted">
          <input name="extra[<?= $k ?>][url]" value="<?= h((string)($x['url'] ?? '')) ?>" placeholder="Link (optional)" aria-label="Link"></div>
      <?php endforeach; ?>
    </div>
    <button type="button" class="btn sm" data-add-row="extra"><?= icon('plus', 14) ?>Add another</button>
  </section>

  <section class="wu-sec wu-con"><h3 class="wu-title"><span class="wu-ic"><?= icon('image', 16) ?></span>Stories</h3>
    <p class="muted small">One line per story (or per day): the date and what it was.</p>
    <div class="rep-rows" data-rows="story">
      <?php $st = $stories; $st[] = ['date' => '', 'title' => '']; foreach ($st as $k => $x): ?>
        <div class="rep-row story"><input type="date" name="story[<?= $k ?>][date]" value="<?= h((string)$x['date']) ?>" aria-label="Date">
          <input name="story[<?= $k ?>][title]" value="<?= h((string)$x['title']) ?>" placeholder="e.g. Weekend offer reminder, 3 frames" aria-label="What the story was">
          <input type="hidden" name="story[<?= $k ?>][pic]" value="<?= h((string)($x['pic'] ?? '')) ?>">
          <span class="rep-pic">
            <?php if (!empty($x['pic'])): ?><a href="<?= h(report_pic_url((int)$r['id'], (string)$x['pic'])) ?>" target="_blank" rel="noopener"><img src="<?= h(report_pic_url((int)$r['id'], (string)$x['pic'])) ?>" alt="Story picture"></a><label class="small rep-rm"><input type="checkbox" name="story[<?= $k ?>][remove_pic]" value="1"> Remove</label><?php endif; ?>
            <label class="btn sm rep-up"><?= icon('image', 14) ?><span><?= !empty($x['pic']) ? 'Change' : 'Add picture' ?></span><input type="file" name="story[<?= $k ?>][pic_file]" accept="image/*" data-shrink hidden></label>
          </span></div>
      <?php endforeach; ?>
    </div>
    <button type="button" class="btn sm" data-add-row="story"><?= icon('plus', 14) ?>Add another</button>
  </section>

  <section class="wu-sec wu-plan"><h3 class="wu-title"><span class="wu-ic"><?= icon('note', 16) ?></span>Note for the client <span class="muted small">· optional</span></h3>
    <div class="field"><textarea name="note" rows="3" data-grow placeholder="Anything to add at the end of the report"><?= h((string)$r['note']) ?></textarea></div>
  </section>

  <div class="actions sticky-actions"><button class="btn" name="do" value="save">Save</button><button class="btn pri" name="do" value="save" onclick="this.form.then.value='pdf'"><?= icon('download', 16) ?>Save and download PDF</button><input type="hidden" name="then" value=""></div>
</form>
<?php if (get('open')): ?><script>window.open(<?= json_encode(url('reports', ['id' => $r['id'], 'print' => 1])) ?>, '_blank');</script>
<p class="muted small center">If the PDF didn't open, <a href="<?= h(url('reports', ['id' => $r['id'], 'print' => 1])) ?>" target="_blank" rel="noopener">open it here</a>.</p><?php endif; ?>
<script>
document.querySelectorAll('[data-add-row]').forEach((b) => b.addEventListener('click', () => {
  const box = document.querySelector('[data-rows="' + b.dataset.addRow + '"]'); const last = box.lastElementChild; const n = box.children.length;
  const c = last.cloneNode(true); c.querySelectorAll('input,select').forEach((i) => { i.name = i.name.replace(/\[\d+\]/, '[' + n + ']'); if (i.tagName === 'INPUT' && i.type !== 'checkbox') i.value = ''; });
  c.querySelectorAll('.rep-pic a, .rep-rm').forEach((x) => x.remove()); const sp = c.querySelector('.rep-up span'); if (sp) sp.textContent = 'Add picture';
  box.appendChild(c); c.querySelector('input').focus();
}));
document.addEventListener('change', (e) => { const f = e.target; if (!f.matches || !f.matches('.rep-up input[type=file]') || !f.files.length) return;
  const sp = f.closest('.rep-up').querySelector('span'); sp.textContent = f.files[0].name.slice(0, 18);
  const box = f.closest('.rep-pic'); let im = box.querySelector('img.prev'); if (!im) { im = document.createElement('img'); im.className = 'prev'; box.prepend(im); } im.src = URL.createObjectURL(f.files[0]); });
document.querySelectorAll('.rep-job input[type=checkbox]').forEach((c) => c.addEventListener('change', () => c.closest('.rep-job').classList.toggle('off', !c.checked)));
</script>
<?php page_end();
