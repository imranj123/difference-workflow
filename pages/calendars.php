<?php
$u = require_role('admin', 'manager');
if (is_post() && post('do') === 'delete_calendar') {
    check_csrf();
    $dc = cal_get((int)post('cal_id'));
    if ($dc) { $n = cal_delete($dc, $u); flash('Calendar deleted' . ($n ? ", along with $n job" . ($n === 1 ? '' : 's') . ' made from it' : '') . '.'); }
    redirect(url('calendars', get('all') ? ['all' => 1] : []));
}
if (is_post()) {
    check_csrf();
    try {
        $bid = (int)post('brand_id');
        $from = post('date_from'); $to = post('date_to');
        if (!$bid || !brand_get($bid)) throw new RuntimeException('Pick a brand.');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) throw new RuntimeException('Pick the start and end dates.');
        if ($to < $from) throw new RuntimeException('The end date is before the start date.');
        if ((strtotime($to) - strtotime($from)) / 86400 > 120) throw new RuntimeException('A calendar can cover up to 4 months.');
        $month = substr($from, 0, 7);
        $have = val('SELECT id FROM calendars WHERE brand_id = ? AND ((date_from = ? AND date_to = ?) OR (date_from IS NULL AND month = ? AND ? = DATE_FORMAT(?, \'%Y-%m\')))', [$bid, $from, $to, $month, $month, $to]);
        if ($have) { flash('That calendar already exists, here it is.'); redirect(url('calendar', ['id' => $have])); }
        q('INSERT INTO calendars (brand_id, month, date_from, date_to, token, created_by) VALUES (?, ?, ?, ?, ?, ?)', [$bid, $month, $from, $to, token(12), $u['id']]);
        $id = (int)db()->lastInsertId();
        // Bring over unused ideas from the brand's previous calendar
        $prev = val('SELECT id FROM calendars WHERE brand_id = ? AND month < ? ORDER BY month DESC LIMIT 1', [$bid, $month]);
        $moved = $prev && post('bring_ideas') === '1' ? q('UPDATE calendar_items SET calendar_id = ? WHERE calendar_id = ? AND item_date IS NULL', [$id, $prev])->rowCount() : 0;
        flash('Calendar started.' . ($moved ? " $moved idea" . ($moved > 1 ? 's' : '') . ' brought over from last month.' : ''));
        $hasPlan = !empty(array_filter((array)($_FILES['plan']['name'] ?? []))) || trim(post('plan_text')) !== '';
        if ($hasPlan && ai_configured()) {
            try { flash(plan_import(cal_get($id), $u)); }
            catch (RuntimeException $e) { flash('The calendar was started, but the plan could not be read: ' . $e->getMessage(), 'err'); }
        }
        redirect(url('calendar', ['id' => $id]));
    } catch (RuntimeException $e) { flash($e->getMessage(), 'err'); redirect(url('calendars')); }
}
$mine = get('all') ? false : ($u['role'] === 'manager' && (bool)val('SELECT COUNT(*) FROM brands WHERE manager_id = ?', [$u['id']]));
$cals = rows('SELECT c.*, b.name brand_name, b.color brand_color, b.manager_id, m.name manager_name,
        (SELECT COUNT(*) FROM calendar_items i WHERE i.calendar_id = c.id AND i.item_date IS NOT NULL) n_items,
        (SELECT COUNT(*) FROM calendar_items i WHERE i.calendar_id = c.id AND i.item_date IS NOT NULL AND i.kind <> \'story\') n_need,
        (SELECT COUNT(*) FROM calendar_items i WHERE i.calendar_id = c.id AND i.item_date IS NOT NULL AND i.kind <> \'story\' AND i.client_status = \'approved\') n_ok,
        (SELECT COUNT(*) FROM calendar_items i WHERE i.calendar_id = c.id AND i.item_date IS NOT NULL AND i.kind <> \'story\' AND i.client_status = \'changes\') n_ch
    FROM calendars c JOIN brands b ON b.id = c.brand_id LEFT JOIN users m ON m.id = b.manager_id
    WHERE b.active = 1' . ($mine ? ' AND b.manager_id = ' . (int)$u['id'] : '') . ' ORDER BY c.month DESC, b.name');
$brands = rows('SELECT id, name, manager_id, cycle_day FROM brands WHERE active = 1 AND is_internal = 0 ORDER BY (manager_id = ?) DESC, name', [$u['id']]);
$next = date('Y-m', strtotime(date('Y-m-01') . ' +1 month'));
page_start('Content calendars', 'calendars');
?>
<header class="top"><div class="grow"><h1>Content calendars</h1><p class="muted small">Plan each brand's month, send it to the client to approve item by item. Approved posts, carousels, reels and blogs become jobs automatically, due <?= CAL_LEAD_DAYS ?> days before they go out.</p></div>
  <?php if ($u['role'] === 'manager'): ?><nav class="type-switch"><a href="<?= h(url('calendars')) ?>" class="<?= get('all') ? '' : 'on' ?>">My brands</a><a href="<?= h(url('calendars', ['all' => 1])) ?>" class="<?= get('all') ? 'on' : '' ?>">All brands</a></nav><?php endif; ?>
</header>
<div class="cal-list-grid">
  <section>
    <?php $byMonth = []; foreach ($cals as $c) $byMonth[$c['month']][] = $c; ?>
    <?php foreach ($byMonth as $m => $list): ?>
      <h2 class="sec"><?= h(date('F Y', strtotime($m . '-01'))) ?></h2>
      <div class="queue">
        <?php foreach ($list as $c): $pct = $c['n_need'] ? (int)round($c['n_ok'] * 100 / $c['n_need']) : 0; ?>
          <div class="cal-card-wrap">
          <form method="post" class="cal-card-del"><?= csrf_field() ?><input type="hidden" name="cal_id" value="<?= (int)$c['id'] ?>"><button class="icon-btn" name="do" value="delete_calendar" aria-label="Delete the <?= h(date('F Y', strtotime($c['month'] . '-01'))) ?> calendar for <?= h($c['brand_name']) ?>" title="Delete calendar" data-confirm="<?= h(cal_delete_warning(cal_get((int)$c['id']))) ?>"><?= icon('trash', 16) ?></button></form>
          <a class="card qcard cal-card" href="<?= h(url('calendar', ['id' => $c['id']])) ?>">
            <div class="tc-top"><span class="brand"><?= brand_mark((int)$c['brand_id'], $c['brand_color'], 16) ?><?= h($c['brand_name']) ?></span><span class="ver"><?= $c['sent_at'] ? 'Sent' : '<span class="warn-t">Not sent</span>' ?></span></div>
            <strong><?= h(cal_label(cal_get((int)$c['id']))) ?></strong>
            <div class="cal-prog"><span class="cal-bar"><i style="width:<?= $pct ?>%"></i></span><span class="small"><?= (int)$c['n_ok'] ?>/<?= (int)$c['n_need'] ?> approved<?= $c['n_ch'] ? ' · <b class="bad">' . (int)$c['n_ch'] . ' changes</b>' : '' ?></span></div>
            <div class="tc-meta"><span class="muted small"><?= (int)$c['n_items'] ?> item<?= (int)$c['n_items'] === 1 ? '' : 's' ?><?= $c['manager_name'] ? ' · ' . h($c['manager_name']) : '' ?></span></div>
          </a></div>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
    <?php if (!$cals): ?><div class="card"><p class="muted">No calendars yet<?= $mine ? ' for your brands' : '' ?>. Start one on the right.</p></div><?php endif; ?>
  </section>
  <form method="post" class="card form cal-new" enctype="multipart/form-data" data-busy="Starting the calendar…"><?= csrf_field() ?>
    <h2>Start a calendar</h2>
    <div class="field"><label for="c_brand">Brand</label><select id="c_brand" name="brand_id" required><option value="">Choose a brand</option><?php foreach ($brands as $b): ?><option value="<?= (int)$b['id'] ?>"><?= h($b['name']) ?><?= (int)$b['manager_id'] === (int)$u['id'] ? ' (yours)' : '' ?></option><?php endforeach; ?></select></div>
    <?php $rng = []; foreach ($brands as $b) { $d = max(1, min(28, (int)$b['cycle_day'])); $s = $next . '-' . sprintf('%02d', $d); $rng[(int)$b['id']] = [$s, date('Y-m-d', strtotime($s . ' +1 month -1 day'))]; } ?>
    <div class="grid2r">
      <div class="field"><label for="c_from">From</label><input id="c_from" name="date_from" type="date" required></div>
      <div class="field"><label for="c_to">To</label><input id="c_to" name="date_to" type="date" required></div>
    </div>
    <p class="muted small" style="margin-top:-6px">The dates fill in from the brand's month in Settings. Change them to any period.</p>
    <script>(() => { const s = document.getElementById('c_brand'), R = <?= json_encode($rng) ?>, f = document.getElementById('c_from'), t = document.getElementById('c_to');
      s.addEventListener('change', () => { const v = R[s.value]; if (v) { f.value = v[0]; t.value = v[1]; } });
      f.addEventListener('change', () => { if (f.value && (!t.value || t.value < f.value)) { const d = new Date(f.value + 'T00:00'); d.setMonth(d.getMonth() + 1); d.setDate(d.getDate() - 1); t.value = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); } }); })();</script>
    <label class="check"><input type="checkbox" name="bring_ideas" value="1" checked> Bring over unused ideas from last month</label>
    <?php if (ai_configured()): ?><div class="field plan-new"><label for="c_plan">Already have a plan? (optional)</label><input id="c_plan" type="file" name="plan[]" multiple accept=".pdf,.docx,.xlsx,.csv,.txt,.jpg,.jpeg,.png,.webp">
      <p class="muted small">Upload a PDF, Word, Excel or screenshots of the plan and <?= h(ai_name()) ?> fills in the calendar for you.</p></div><?php endif; ?>
    <div class="actions"><button class="btn pri">Start calendar</button></div>
  </form>
</div>
<?php page_end();
