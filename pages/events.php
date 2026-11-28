<?php
$u = require_role('admin', 'manager', 'designer');
$edit = can_edit_events($u);
$ym = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', get('m')) ? get('m') : date('Y-m');
if (is_post()) {
    check_csrf();
    if (!$edit) { flash('Only managers and the account lead can change the team calendar.', 'err'); redirect(url('events')); }
    try {
        if (post('do') === 'delete') {
            $e = event_get((int)post('id'));
            if ($e) {
                q('DELETE FROM team_events WHERE id = ?', [$e['id']]);
                if ($e['start_at'] > date('Y-m-d H:i:s')) event_notify($e, array_column($e['people'], 'id'), 'Cancelled', $u);
                flash('Removed from the calendar.' . ($e['people'] ? ' The people coming were told.' : ''));
            }
            redirect(url('events', ['m' => $ym]));
        }
        $old = (int)post('id') ? event_get((int)post('id')) : null;
        $id = save_event($u, $_POST, $old);
        $e = event_get($id);
        flash(($old ? 'Saved.' : 'Added to the calendar.') . ($e['people'] && !$old ? ' Everyone coming got a WhatsApp alert.' : ''));
        redirect(url('events', ['m' => substr($e['start_at'], 0, 7), 'ev' => $id]));
    } catch (RuntimeException $ex) { flash($ex->getMessage(), 'err'); redirect(url('events', ['m' => $ym, 'add' => post('date')])); }
}
$first = strtotime($ym . '-01');
$lead = (int)date('w', $first); $days = (int)date('t', $first);
$gridStart = date('Y-m-d', strtotime("-$lead days", $first));
$cells = (int)ceil(($lead + $days) / 7) * 7;
$gridEnd = date('Y-m-d', strtotime($gridStart . " +$cells days"));
$events = events_between($gridStart . ' 00:00:00', $gridEnd . ' 00:00:00');
$byDay = [];
foreach ($events as $e) {
    $d = date('Y-m-d', strtotime($e['start_at'])); $last = date('Y-m-d', strtotime($e['end_at'] ?: $e['start_at']));
    for ($x = $d; $x <= $last && $x < $gridEnd; $x = date('Y-m-d', strtotime($x . ' +1 day'))) $byDay[$x][] = $e;
}
$upcoming = events_fill(rows('SELECT * FROM team_events WHERE COALESCE(end_at, start_at) >= NOW() ORDER BY start_at LIMIT 12'));
$sel = get('ev') ? event_get((int)get('ev')) : null;
$adding = $edit && !$sel && isset($_GET['add']);
$addDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', get('add')) ? get('add') : date('Y-m-d');
$brands = rows('SELECT id, name, color FROM brands WHERE active = 1 ORDER BY is_internal DESC, name');
$team = rows("SELECT id, name, role FROM users WHERE active = 1 AND role IN ('admin','manager','designer') ORDER BY FIELD(role, 'admin', 'manager', 'designer'), name");
$chip = function (array $e, bool $withTime = true): string {
    $col = EVENT_KINDS[$e['kind']][1];
    $t = $e['all_day'] ? '' : date('g:ia', strtotime($e['start_at']));
    $logo = $e['brands'] ? brand_mark((int)$e['brands'][0]['id'], $e['brands'][0]['color'], 14) : '';
    return '<a class="ev-chip" style="--k:' . $col . '" href="' . h(url('events', ['m' => get('m') ?: date('Y-m'), 'ev' => $e['id']])) . '" title="' . h(event_title($e) . ' · ' . event_when($e)) . '">' . $logo . ($withTime && $t ? '<b>' . h(str_replace(':00', '', $t)) . '</b> ' : '') . h(event_title($e)) . '</a>';
};
page_start('Team calendar', 'events');
?>
<header class="top ev-top"><div class="grow"><h1>Team calendar</h1><p class="muted small">Shoots, events and meetings. <?= $edit ? 'Click a day to add one.' : 'Managers and the account lead add these.' ?></p></div>
  <nav class="month-nav" aria-label="Month">
    <a class="btn" href="<?= h(url('events', ['m' => date('Y-m', strtotime($ym . '-01 -1 month'))])) ?>" aria-label="Previous month">&#8249;</a>
    <span class="month"><?= h(date('F Y', $first)) ?></span>
    <a class="btn" href="<?= h(url('events', ['m' => date('Y-m', strtotime($ym . '-01 +1 month'))])) ?>" aria-label="Next month">&#8250;</a>
    <?php if ($ym !== date('Y-m')): ?><a class="btn" href="<?= h(url('events')) ?>">Today</a><?php endif; ?>
  </nav>
  <?php if ($edit): ?><a class="btn pri" href="<?= h(url('events', ['m' => $ym, 'add' => $ym === date('Y-m') ? date('Y-m-d') : $ym . '-01'])) ?>"><?= icon('plus', 16) ?>Add</a><?php endif; ?>
</header>
<div class="ev-legend"><?php foreach (EVENT_KINDS as $k => [$l, $c]): ?><span><i style="background:<?= $c ?>"></i><?= $l ?></span><?php endforeach; ?></div>
<div class="ev-layout">
  <div class="ev-main">
    <div class="ev-grid">
      <div class="evg-head"><?php foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $d): ?><div><?= $d ?></div><?php endforeach; ?></div>
      <div class="evg-body">
        <?php for ($i = 0; $i < $cells; $i++): $d = date('Y-m-d', strtotime($gridStart . " +$i days")); $in = substr($d, 0, 7) === $ym; $list = $byDay[$d] ?? []; ?>
          <div class="evg-cell<?= $in ? '' : ' out' ?><?= $d === date('Y-m-d') ? ' today' : '' ?>">
            <div class="evg-top"><span class="evg-day"><?= (int)substr($d, 8, 2) ?></span><?php if ($edit): ?><a class="evg-add" href="<?= h(url('events', ['m' => $ym, 'add' => $d])) ?>" aria-label="Add on <?= h(date('j M', strtotime($d))) ?>">+</a><?php endif; ?></div>
            <?php foreach (array_slice($list, 0, 3) as $e) echo $chip($e); ?>
            <?php if (count($list) > 3): ?><span class="evg-more">+<?= count($list) - 3 ?> more</span><?php endif; ?>
          </div>
        <?php endfor; ?>
      </div>
    </div>
  </div>
  <aside class="ev-side">
    <?php if ($sel && !$edit || ($sel && get('view'))): ?>
      <div class="card ev-detail" style="--k:<?= EVENT_KINDS[$sel['kind']][1] ?>">
        <div class="ce-head"><span class="ev-kind"><?= h(EVENT_KINDS[$sel['kind']][0]) ?></span><a class="icon-btn" href="<?= h(url('events', ['m' => $ym])) ?>" aria-label="Close">&times;</a></div>
        <h2><?= h(event_title($sel)) ?></h2>
        <p><b><?= h(event_when($sel)) ?></b></p>
        <?php if ($sel['location']): ?><p><?= icon('pin', 15) ?> <?= h($sel['location']) ?></p><?php endif; ?>
        <?php if ($sel['brands']): ?><p><?php foreach ($sel['brands'] as $b): ?><span class="bchip"><?= brand_mark((int)$b['id'], $b['color'], 16) ?><?= h($b['name']) ?></span><?php endforeach; ?></p><?php endif; ?>
        <?php if ($sel['people']): ?><p class="small"><b>Coming:</b> <?= h(implode(', ', array_column($sel['people'], 'name'))) ?></p><?php endif; ?>
        <?php if ($sel['notes']): ?><p class="quote small"><?= nl2br(h((string)$sel['notes'])) ?></p><?php endif; ?>
        <?php if ($edit): ?><a class="btn" href="<?= h(url('events', ['m' => $ym, 'ev' => $sel['id']])) ?>">Edit</a><?php endif; ?>
      </div>
    <?php elseif ($sel || $adding): $e = $sel ?: ['id' => 0, 'title' => '', 'kind' => 'shoot', 'start_at' => $addDate . ' 09:00:00', 'end_at' => $addDate . ' 12:00:00', 'all_day' => 0, 'location' => '', 'notes' => '', 'brands' => [], 'people' => []];
        $bsel = array_map('intval', array_column($e['brands'], 'id')); $psel = array_map('intval', array_column($e['people'], 'id')); ?>
      <form method="post" class="card form ev-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
        <div class="ce-head"><h2><?= $e['id'] ? 'Edit' : 'Add to the team calendar' ?></h2><a class="icon-btn" href="<?= h(url('events', ['m' => $ym])) ?>" aria-label="Close">&times;</a></div>
        <fieldset class="field"><legend>What</legend><div class="kind-pick">
          <?php foreach (EVENT_KINDS as $k => [$l, $c]): ?><label><input type="radio" name="kind" value="<?= $k ?>" <?= $e['kind'] === $k ? 'checked' : '' ?>><span style="--k:<?= $c ?>"><i></i><?= $l ?></span></label><?php endforeach; ?>
        </div></fieldset>
        <div class="field"><label for="ev_title">Title <span class="muted">(optional)</span></label><input id="ev_title" name="title" maxlength="200" value="<?= h($e['title']) ?>" placeholder="e.g. December reels shoot"></div>
        <fieldset class="field"><legend>Brands</legend><div class="brand-pick">
          <?php foreach ($brands as $b): ?><label><input type="checkbox" name="brands[]" value="<?= (int)$b['id'] ?>" <?= in_array((int)$b['id'], $bsel, true) ? 'checked' : '' ?>><span><?= brand_mark((int)$b['id'], $b['color'], 16) ?><?= h($b['name']) ?></span></label><?php endforeach; ?>
        </div></fieldset>
        <div class="grid2">
          <div class="field"><label for="ev_date">Date</label><input id="ev_date" type="date" name="date" required value="<?= h(substr($e['start_at'], 0, 10)) ?>"></div>
          <div class="field"><label for="ev_end_date">Ends on <span class="muted">(if longer)</span></label><input id="ev_end_date" type="date" name="end_date" value="<?= h($e['end_at'] && substr($e['end_at'], 0, 10) !== substr($e['start_at'], 0, 10) ? substr($e['end_at'], 0, 10) : '') ?>"></div>
        </div>
        <label class="check"><input type="checkbox" name="all_day" value="1" id="ev_allday" <?= $e['all_day'] ? 'checked' : '' ?>> All day</label>
        <div class="grid2" id="ev_times">
          <div class="field"><label for="ev_start">Starts</label><input id="ev_start" type="time" name="start" value="<?= h(substr($e['start_at'], 11, 5)) ?>"></div>
          <div class="field"><label for="ev_end">Ends</label><input id="ev_end" type="time" name="end" value="<?= h($e['end_at'] ? substr($e['end_at'], 11, 5) : '') ?>"></div>
        </div>
        <div class="field"><label for="ev_loc">Where</label><input id="ev_loc" name="location" maxlength="255" value="<?= h((string)$e['location']) ?>" placeholder="Studio, client office, Google Meet link…"></div>
        <fieldset class="field"><legend>Who's coming <span class="muted">(they get a WhatsApp alert and a reminder the day before)</span></legend><div class="brand-pick">
          <?php foreach ($team as $p): ?><label><input type="checkbox" name="people[]" value="<?= (int)$p['id'] ?>" <?= in_array((int)$p['id'], $psel, true) ? 'checked' : '' ?>><span><?= avatar($p['name'], 18) ?><?= h($p['name']) ?></span></label><?php endforeach; ?>
        </div></fieldset>
        <div class="field"><label for="ev_notes">Notes</label><textarea id="ev_notes" name="notes" rows="3" placeholder="Shot list, what to bring, contact person"><?= h((string)$e['notes']) ?></textarea></div>
        <div class="actions"><button class="btn pri"><?= $e['id'] ? 'Save' : 'Add' ?></button>
          <?php if ($e['id']): ?><button class="btn danger" name="do" value="delete" formnovalidate data-confirm="Remove this from the team calendar?<?= $e['people'] ? ' The people coming will be told it is cancelled.' : '' ?>">Remove</button><?php endif; ?></div>
      </form>
    <?php endif; ?>
    <section class="card ev-up">
      <h2>Coming up</h2>
      <?php if (!$upcoming): ?><p class="muted">Nothing planned.</p><?php endif; ?>
      <ul><?php foreach ($upcoming as $e): ?>
        <li style="--k:<?= EVENT_KINDS[$e['kind']][1] ?>"><a href="<?= h(url('events', ['m' => substr($e['start_at'], 0, 7), 'ev' => $e['id'], 'view' => 1])) ?>">
          <span class="eu-date"><b><?= date('j', strtotime($e['start_at'])) ?></b><small><?= date('M', strtotime($e['start_at'])) ?></small></span>
          <span class="grow"><b><?= h(event_title($e)) ?></b><small><?= h(EVENT_KINDS[$e['kind']][0]) ?> · <?= h(event_when($e, false)) ?><?= $e['location'] ? ' · ' . h($e['location']) : '' ?></small>
            <?php if ($e['people']): ?><small class="muted"><?= h(implode(', ', array_column($e['people'], 'name'))) ?></small><?php endif; ?></span></a></li>
      <?php endforeach; ?></ul>
    </section>
  </aside>
</div>
<script>
(() => { const a = document.getElementById('ev_allday'), t = document.getElementById('ev_times'); if (!a || !t) return; const s = () => { t.hidden = a.checked; }; a.addEventListener('change', s); s(); })();
</script>
<?php page_end();
