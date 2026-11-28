<?php
$u = require_role('admin', 'manager');
$isAdmin = $u['role'] === 'admin';
$c = (int)(post('id') ?: get('id')) ? campaign_get((int)(post('id') ?: get('id'))) : null;
$new = !$c && (get('new') || (is_post() && post('do') === 'save' && !post('id')));
if (!$c && !$new) { flash('That campaign was not found.', 'err'); redirect(url('campaigns')); }

// Client report PDF
if ($c && get('report')) {
    $pdf = campaign_report_pdf($c);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . str_replace('"', '', clean_name($c['brand_name'] . ' - ' . $c['name'] . ' - campaign report')) . '.pdf"');
    echo $pdf; exit;
}

if (is_post()) {
    check_csrf();
    $do = post('do');
    $back = fn(string $tab, array $x = []) => redirect(url('campaign', ['id' => $c['id'], 'tab' => $tab] + $x));
    try {
        switch ($do) {
            case 'save':
                $id = campaign_save($u, $_POST, $c);
                $c2 = campaign_get($id);
                flash($c ? 'Saved.' : 'Campaign created.' . ($c2['status'] === 'planning' ? ' Now plan the content.' : ' Plan the content once the client confirms.'));
                redirect(url('campaign', ['id' => $id, 'tab' => $c2['status'] === 'planning' && (!$c || $c['status'] === 'pitched') ? 'plan' : 'idea']));
            case 'item_save':
                $it = (int)post('item_id') ? row('SELECT * FROM campaign_items WHERE id = ? AND campaign_id = ?', [(int)post('item_id'), $c['id']]) : null;
                campaign_item_save($c, $u, $_POST, $it);
                flash($it ? 'Saved.' : 'Added to the plan.' . ($c['status'] === 'production' ? ' A job was made for it.' : ''));
                $back('plan');
            case 'item_delete':
                $it = row('SELECT * FROM campaign_items WHERE id = ? AND campaign_id = ?', [(int)post('item_id'), $c['id']]);
                if (!$it) throw new RuntimeException('Not found.');
                if ($it['task_id'] && task_get((int)$it['task_id'])) throw new RuntimeException('This one is already a job. Delete the job from its page if it\'s not needed.');
                q('DELETE FROM campaign_items WHERE id = ?', [$it['id']]);
                flash('Removed from the plan.'); $back('plan');
            case 'send_approval': flash(campaign_send_for_approval($c, $u)); $back('approval');
            case 'approve': flash(campaign_approve($c, $u, post('note'))); $back('approval');
            case 'send_back': flash(campaign_send_back($c, $u, post('note'))); $back('approval');
            case 'refresh':
                [$n, $err] = campaign_refresh_metrics($c);
                flash($n ? "Updated the numbers for $n post" . ($n === 1 ? '' : 's') . ' from Meta.' . ($err ? ' Some could not be read: ' . implode('; ', array_slice($err, 0, 3)) : '') : ($err ? 'Meta did not give numbers: ' . implode('; ', array_slice($err, 0, 3)) : 'No posts were published through the app yet, so there are no Meta numbers to fetch.'), $n || !$err ? 'ok' : 'err');
                $back('results');
            case 'tt_save':
                foreach ((array)($_POST['tt'] ?? []) as $iid => $vals) {
                    $clean = []; foreach (['views', 'likes', 'comments', 'shares'] as $k) { $v = trim((string)($vals[$k] ?? '')); if ($v !== '') $clean[$k] = max(0, (int)str_replace(',', '', $v)); }
                    q('UPDATE campaign_items SET tt_metrics = ? WHERE id = ? AND campaign_id = ?', [$clean ? json_encode($clean) : null, (int)$iid, $c['id']]);
                }
                flash('TikTok numbers saved.'); $back('results');
            case 'delete':
                if (!$isAdmin) throw new RuntimeException('Only the account lead can delete a campaign.');
                campaign_delete($c, $u); flash('Campaign deleted, with its jobs.'); redirect(url('campaigns'));
        }
    } catch (RuntimeException $e) {
        flash($e->getMessage(), 'err');
        if ($do === 'save') { session_resume(); $_SESSION['cp_form'] = $_POST; redirect($c ? url('campaign', ['id' => $c['id'], 'tab' => 'idea']) : url('campaign', ['new' => 1])); }
        if ($do === 'item_save') { session_resume(); $_SESSION['cp_item'] = $_POST; redirect(url('campaign', ['id' => $c['id'], 'tab' => 'plan', 'item' => (int)post('item_id') ?: null, 'add' => (int)post('item_id') ? null : (post('type') ?: 'post')])); }
        redirect($c ? url('campaign', ['id' => $c['id'], 'tab' => get('tab') ?: 'idea']) : url('campaigns'));
    }
}

$items = $c ? campaign_items((int)$c['id']) : [];
$stageKey = $c ? campaign_stage($c, $items) : 'pitched';
$tabs = ['idea' => 'Idea & brief', 'plan' => 'Content plan', 'approval' => 'Approval & production', 'results' => 'Results'];
$tab = $new ? 'idea' : (array_key_exists(get('tab'), $tabs) ? get('tab') : 'idea');
$people = rows("SELECT id, name, role FROM users WHERE active = 1 AND role IN ('admin','manager','designer') ORDER BY FIELD(role,'designer','manager','admin'), name");
$mgrs = array_filter($people, fn($p) => in_array($p['role'], ['manager', 'admin'], true));
$opt = function (array $list, $sel, string $none = '') { $o = $none !== '' ? '<option value="">' . h($none) . '</option>' : ''; foreach ($list as $p) $o .= '<option value="' . (int)$p['id'] . '"' . ((int)$sel === (int)$p['id'] ? ' selected' : '') . '>' . h($p['name']) . '</option>'; return $o; };
$n = campaign_counts($items);
page_start($c ? $c['name'] : 'New campaign', 'campaigns');
?>
<a class="back" href="<?= h(url('campaigns')) ?>">&#8249; Campaigns</a>
<?php if ($c): [$sl, $sbg, $sfg] = CAMPAIGN_STAGES[$stageKey]; ?>
<header class="top cp-top"><div class="grow">
  <div class="muted small"><?= brand_mark((int)$c['brand_id'], $c['brand_color'], 16) ?> <?= h($c['brand_name']) ?><?= $c['manager_name'] ? ' · Manager ' . h($c['manager_name']) : '' ?></div>
  <h1><?= h($c['name']) ?> <span class="cp-st" style="background:<?= $sbg ?>;color:<?= $sfg ?>"><?= h($sl) ?></span></h1>
  <div class="small"><?= $c['start_date'] ? 'Runs ' . h(date('j M', strtotime($c['start_date'])) . ' – ' . date('j M Y', strtotime((string)$c['end_date']))) : 'Dates not set' ?><?= $c['platforms'] ? ' · ' . h($c['platforms']) : '' ?></div></div>
  <?php if ($c['status'] === 'planning'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn pri" name="do" value="send_approval"<?= $items ? '' : ' disabled title="Add the posts and reels first"' ?>>Send for brief approval</button></form><?php endif; ?>
</header>
<nav class="tabs page-tabs" aria-label="Campaign sections"><?php foreach ($tabs as $k => $l): ?><a href="<?= h(url('campaign', ['id' => $c['id'], 'tab' => $k])) ?>" class="<?= $tab === $k ? 'on' : '' ?>"<?= $tab === $k ? ' aria-current="page"' : '' ?>><?= h($l) ?></a><?php endforeach; ?></nav>
<?php else: ?><header class="top"><div class="grow"><h1>New campaign</h1><p class="muted small">Start as a pitch. Once the client confirms, you plan the content.</p></div></header><?php endif; ?>

<?php if ($tab === 'idea'):
  $v = $_SESSION['cp_form'] ?? null; unset($_SESSION['cp_form']);
  $val = fn(string $k, $d = '') => $v[$k] ?? ($c[$k] ?? $d);
  $plats = $v ? (array)($v['plat'] ?? []) : platform_list((string)($c['platforms'] ?? 'Instagram, Facebook'));
  $kds = $c ? campaign_dates((int)$c['id']) : []; ?>
<form method="post" class="cp-layout"><?= csrf_field() ?><input type="hidden" name="do" value="save"><?php if ($c): ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><?php endif; ?>
  <div class="cp-main">
    <section class="card form"><h2>The idea</h2>
      <div class="grid2"><div class="field"><label for="cb">Brand</label><select id="cb" name="brand_id" required><option value="">Pick the brand</option><?php foreach (rows('SELECT id, name FROM brands WHERE active = 1 AND is_internal = 0 ORDER BY name') as $b): ?><option value="<?= (int)$b['id'] ?>"<?= (int)$val('brand_id') === (int)$b['id'] ? ' selected' : '' ?>><?= h($b['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="cn">Campaign name</label><input id="cn" name="name" required value="<?= h($val('name')) ?>" placeholder="e.g. Year-end launch"></div></div>
      <div class="field"><label for="cg">Goal</label><select id="cg" name="goal"><?php foreach (CAMPAIGN_GOALS as $k => $l): ?><option value="<?= $k ?>"<?= $val('goal') === $k ? ' selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="ci">The idea we're pitching</label><textarea id="ci" name="idea" rows="4"><?= h($val('idea')) ?></textarea></div>
      <div class="grid2"><div class="field"><label for="cd">Pitch deck (link)</label><input id="cd" name="deck_link" type="url" value="<?= h($val('deck_link')) ?>" placeholder="https://"></div>
        <div class="field"><label for="cpo">Pitched on</label><input id="cpo" type="date" name="pitched_on" value="<?= h($val('pitched_on', date('Y-m-d'))) ?>"></div></div>
      <fieldset class="field cp-decision"><legend>Client decision</legend>
        <?php foreach (['waiting' => 'Waiting', 'confirmed' => 'Confirmed', 'declined' => 'Declined'] as $k => $l): ?><label class="check"><input type="radio" name="decision" value="<?= $k ?>"<?= $val('decision', 'waiting') === $k ? ' checked' : '' ?>> <?= $l ?></label><?php endforeach; ?>
        <label class="check">on <input type="date" name="decided_on" value="<?= h($val('decided_on', date('Y-m-d'))) ?>" aria-label="Decision date" style="width:170px"></label></fieldset>
    </section>
    <section class="card form"><h2>Dates</h2>
      <div class="grid2"><div class="field"><label for="cs">Campaign starts</label><input id="cs" type="date" name="start_date" value="<?= h($val('start_date')) ?>"></div>
        <div class="field"><label for="ce">Campaign ends</label><input id="ce" type="date" name="end_date" value="<?= h($val('end_date')) ?>"></div>
        <div class="field"><label for="cf">Content goes live from</label><input id="cf" type="date" name="post_from" value="<?= h($val('post_from')) ?>"><small class="muted">Empty = the start date</small></div>
        <div class="field"><label for="ct">Last post on</label><input id="ct" type="date" name="post_to" value="<?= h($val('post_to')) ?>"><small class="muted">Empty = the end date</small></div></div>
      <div class="field"><span class="lbl">Key dates</span><div class="cp-kd" id="kdList">
        <?php $kdRows = $v ? array_map(null, (array)($v['kd_date'] ?? []), (array)($v['kd_what'] ?? [])) : array_map(fn($k) => [$k['d'], $k['what']], $kds); $kdRows[] = ['', '']; foreach ($kdRows as [$kd, $kw]): ?>
          <div class="cp-kd-row"><input type="date" name="kd_date[]" value="<?= h((string)$kd) ?>" aria-label="Date"><input name="kd_what[]" value="<?= h((string)$kw) ?>" placeholder="e.g. Product shoot, Launch day" aria-label="What happens"><button type="button" class="icon-btn" data-kd-x aria-label="Remove">&times;</button></div>
        <?php endforeach; ?></div>
        <button type="button" class="link" id="kdAdd">+ Add a key date</button><small class="muted">Go on the team calendar when the brief is approved.</small></div>
      <fieldset class="field"><legend>Platforms</legend><div class="plat-row"><?php foreach (CAMPAIGN_PLATFORMS as $p): ?><label class="plat-pill"><input type="checkbox" name="plat[]" value="<?= h($p) ?>"<?= in_array($p, $plats, true) ? ' checked' : '' ?>><span><?= h($p) ?></span></label><?php endforeach; ?></div></fieldset>
      <div class="field"><label for="cbu">Ad budget (optional, LKR)</label><input id="cbu" name="budget" inputmode="decimal" value="<?= h($val('budget') !== null && $val('budget') !== '' ? number_format((float)str_replace(',', '', (string)$val('budget'))) : '') ?>" placeholder="e.g. 50,000"></div>
    </section>
    <section class="card form"><h2>Campaign brief</h2><p class="muted small">Goes to the account lead for approval with the content plan, then into every job's brief.</p>
      <div class="field"><label for="ca">Target audience</label><textarea id="ca" name="audience" rows="2"><?= h($val('audience')) ?></textarea></div>
      <div class="field"><label for="cm">Key message</label><textarea id="cm" name="message" rows="2"><?= h($val('message')) ?></textarea></div>
      <div class="grid2"><div class="field"><label for="cto">Tone and look</label><textarea id="cto" name="tone" rows="3"><?= h($val('tone')) ?></textarea></div>
        <div class="field"><label for="cmu">Must include</label><textarea id="cmu" name="must" rows="3"><?= h($val('must')) ?></textarea></div></div>
      <div class="field"><label for="cdo">Do not</label><textarea id="cdo" name="donts" rows="2"><?= h($val('donts')) ?></textarea></div>
      <div class="field"><label for="cr">References and moodboard (links)</label><textarea id="cr" name="refs" rows="2" placeholder="Drive, Pinterest or Instagram links"><?= h($val('refs')) ?></textarea></div>
    </section>
  </div>
  <aside class="cp-side">
    <section class="card form"><h2>Team</h2>
      <div class="field"><label for="cmg">Campaign manager</label><select id="cmg" name="manager_id"><?= $opt($mgrs, $val('manager_id', $u['role'] === 'manager' ? $u['id'] : ''), 'Pick a manager') ?></select></div>
      <div class="field"><label for="cds">Designer (posts)</label><select id="cds" name="designer_id"><?= $opt($people, $val('designer_id'), 'Pick later') ?></select></div>
      <div class="field"><label for="ced">Video editor (reels)</label><select id="ced" name="editor_id"><?= $opt($people, $val('editor_id'), 'Pick later') ?></select></div>
      <p class="muted small">Defaults for every item. You can change the person per item in the content plan.</p>
    </section>
    <section class="card form"><button class="btn pri"><?= $c ? 'Save' : 'Create campaign' ?></button>
      <p class="muted small">Content planning opens once the client decision is "Confirmed".</p>
      <?php if ($c && $c['approval_note'] && $c['status'] === 'planning'): ?><p class="flash err small">Changes asked: <?= h($c['approval_note']) ?></p><?php endif; ?></section>
  </aside>
</form>
<?php if ($c && $isAdmin): $jn = count(array_filter($items, fn($i) => $i['task_id'])); ?>
  <form method="post" class="cp-danger"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="link danger" name="do" value="delete" data-confirm="Delete this campaign?<?= $jn ? ' Its ' . $jn . ' job' . ($jn === 1 ? '' : 's') . ' will be deleted too.' : '' ?> This can't be undone.">Delete campaign</button></form>
<?php endif; ?>
<script>
(function () {
  var list = document.getElementById('kdList'); if (!list) return;
  document.getElementById('kdAdd').addEventListener('click', function () { var r = list.lastElementChild.cloneNode(true); r.querySelectorAll('input').forEach(function (i) { i.value = ''; }); list.appendChild(r); r.querySelector('input').focus(); });
  list.addEventListener('click', function (e) { var b = e.target.closest('[data-kd-x]'); if (!b) return; var r = b.closest('.cp-kd-row'); if (list.children.length > 1) r.remove(); else r.querySelectorAll('input').forEach(function (i) { i.value = ''; }); });
})();
</script>

<?php elseif ($tab === 'plan'):
  $open = in_array($c['status'], ['planning', 'approval', 'production'], true);
  $edit = (int)get('item') ? row('SELECT * FROM campaign_items WHERE id = ? AND campaign_id = ?', [(int)get('item'), $c['id']]) : null;
  $adding = $open && !$edit && get('add') ? (isset(CAMPAIGN_ITEM_TYPES[get('add')]) ? get('add') : 'post') : null;
  $from = $c['post_from'] ?: $c['start_date']; $to = $c['post_to'] ?: $c['end_date'];
  $byDay = []; foreach ($items as $it) $byDay[substr($it['live_at'], 0, 10)][] = $it;
  $tcol = ['post' => '#2563EB', 'carousel' => '#0891B2', 'reel' => '#EA580C']; ?>
<?php if (!$open): ?><div class="note"><?= $c['status'] === 'declined' ? 'The client declined this campaign.' : 'Content planning opens once the client confirms. Set the client decision to "Confirmed" on the Idea & brief tab.' ?></div><?php endif; ?>
<?php if ($c['approval_note'] && $c['status'] === 'planning'): ?><p class="flash err">Changes asked by the account lead: <?= h($c['approval_note']) ?></p><?php endif; ?>
<div class="cp-stats"><div class="card"><small>Posts</small><b><?= $n['post'] + $n['carousel'] ?></b></div><div class="card"><small>Reels</small><b><?= $n['reel'] ?></b></div><div class="card"><small>Stories (from posts)</small><b><?= $n['story'] ?></b></div><div class="card"><small>Shoots needed</small><b><?= count(array_filter($items, fn($i) => $i['needs_shoot'])) ?></b></div></div>
<?php if ($from && $to): $m0 = strtotime(date('Y-m-01', strtotime($from))); ?>
<section class="card cp-time"><div class="cp-time-head"><h2>Posting timeline</h2><div class="cp-legend"><span><i style="background:#2563EB"></i>Post</span><span><i style="background:#0891B2"></i>Carousel</span><span><i style="background:#EA580C"></i>Reel</span><span><i class="st"></i>+ story</span></div></div>
  <?php for ($m = $m0, $k = 0; $m <= strtotime($to) && $k < 4; $m = strtotime('+1 month', $m), $k++): $days = (int)date('t', $m); ?>
    <div class="cp-month"><b><?= date('F Y', $m) ?></b><div class="cp-days" style="grid-template-columns:repeat(<?= $days ?>,minmax(0,1fr))">
      <?php for ($d = 1; $d <= $days; $d++): $ds = date('Y-m-', $m) . sprintf('%02d', $d); $in = $ds >= $from && $ds <= $to; ?>
        <div class="cp-day<?= $in ? '' : ' out' ?>" title="<?= h(date('D j M', strtotime($ds))) ?>"><span><?= $d ?></span><?php foreach ($byDay[$ds] ?? [] as $it): ?><a href="<?= h(url('campaign', ['id' => $c['id'], 'tab' => 'plan', 'item' => $it['id']])) ?>" style="background:<?= $tcol[$it['type']] ?>" class="<?= $it['with_story'] ? 'st' : '' ?>" title="<?= h(CAMPAIGN_ITEM_TYPES[$it['type']] . ': ' . $it['what']) ?>"></a><?php endforeach; ?></div>
      <?php endfor; ?></div></div>
  <?php endfor; ?></section>
<?php endif; ?>
<div class="cp-layout">
  <section class="card cp-main">
    <div class="cp-time-head"><h2>Content items</h2><?php if ($open): ?><div class="actions"><?php foreach (CAMPAIGN_ITEM_TYPES as $k => $l): ?><a class="btn sm" href="<?= h(url('campaign', ['id' => $c['id'], 'tab' => 'plan', 'add' => $k])) ?>">+ <?= h($l) ?></a><?php endforeach; ?></div><?php endif; ?></div>
    <?php if (!$items): ?><p class="muted">Nothing planned yet.<?= $open ? ' Add the posts and reels. Tick "+ story" on a post when a story version should be made from it.' : '' ?></p><?php else: ?>
    <div class="scroll"><table class="tbl cp-table"><thead><tr><th>Type</th><th>Goes live</th><th>Platforms</th><th>What it shows</th><th>Caption idea</th><th>Who</th><th>Design due</th><th></th></tr></thead><tbody>
      <?php foreach ($items as $it): ?><tr class="<?= $edit && (int)$edit['id'] === (int)$it['id'] ? 'sel' : '' ?>">
        <td><span class="cp-type t-<?= $it['type'] ?>"><?= h(CAMPAIGN_ITEM_TYPES[$it['type']]) ?></span><?= $it['with_story'] ? '<span class="cp-type t-story">+ story</span>' : '' ?><?= $it['needs_shoot'] ? '<br><small class="muted">needs shoot</small>' : '' ?></td>
        <td class="nowrap"><b><?= h(date('D j M', strtotime($it['live_at']))) ?></b><br><small class="muted"><?= h(date('g:i a', strtotime($it['live_at']))) ?></small></td>
        <td class="small"><?= h((string)$it['platforms']) ?></td><td class="small cp-what"><?= h($it['what']) ?><?= $it['format'] ? '<br><small class="muted">' . h($it['format']) . '</small>' : '' ?></td>
        <td class="small muted cp-what"><?= h((string)$it['caption']) ?></td><td class="small nowrap"><?= h($it['assignee_name'] ?: ((string)(user_get((int)($it['type'] === 'reel' ? ($c['editor_id'] ?: $c['designer_id']) : ($c['designer_id'] ?: $c['editor_id'])))['name'] ?? '')) ?: 'Not picked') ?></td>
        <td class="small nowrap"><?= $it['design_due'] ? h(date('j M', strtotime($it['design_due']))) : '' ?></td>
        <td class="nowrap"><?php if ($it['task_id']): ?><a class="btn sm" href="<?= h(url('task', ['id' => $it['task_id']])) ?>">Job</a><?php endif; ?><?php if ($open): ?> <a class="btn sm" href="<?= h(url('campaign', ['id' => $c['id'], 'tab' => 'plan', 'item' => $it['id']])) ?>">Edit</a><?php endif; ?></td></tr>
      <?php endforeach; ?></tbody></table></div>
    <p class="muted small">Design due defaults to 3 days before it goes live.</p><?php endif; ?>
  </section>
  <?php if ($open && ($edit || $adding)): $vi = $_SESSION['cp_item'] ?? null; unset($_SESSION['cp_item']); $iv = fn(string $k, $d = '') => $vi[$k] ?? ($edit[$k] ?? $d);
    $type = $vi['type'] ?? ($edit['type'] ?? $adding); $locked = $edit && $edit['task_id'];
    $liveD = $vi['live_date'] ?? ($edit ? substr($edit['live_at'], 0, 10) : ($from ?: date('Y-m-d'))); $liveT = $vi['live_time'] ?? ($edit ? substr($edit['live_at'], 11, 5) : '18:00');
    $ip = $vi ? (array)($vi['plat'] ?? []) : platform_list((string)($edit['platforms'] ?? $c['platforms'] ?? '')); ?>
  <aside class="cp-side"><form method="post" class="card form cp-item" id="itemForm"><?= csrf_field() ?><input type="hidden" name="do" value="item_save"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><?php if ($edit): ?><input type="hidden" name="item_id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
    <div class="cp-time-head"><h2><?= $edit ? 'Edit item' : 'Add a ' . strtolower(CAMPAIGN_ITEM_TYPES[$type]) ?></h2><a class="icon-btn" href="<?= h(url('campaign', ['id' => $c['id'], 'tab' => 'plan'])) ?>" aria-label="Close">&times;</a></div>
    <?php if ($locked): ?><p class="note small">This is already a job. You can change when it goes live, the caption and the design due date here; change the rest on <a href="<?= h(url('task', ['id' => $edit['task_id']])) ?>">the job</a>.</p><?php endif; ?>
    <fieldset class="field"<?= $locked ? ' disabled' : '' ?>><legend>Type</legend><div class="plat-row"><?php foreach (CAMPAIGN_ITEM_TYPES as $k => $l): ?><label class="plat-pill"><input type="radio" name="type" value="<?= $k ?>"<?= $type === $k ? ' checked' : '' ?>><span><?= h($l) ?></span></label><?php endforeach; ?></div></fieldset>
    <?php if (!$locked): ?>
    <div class="field" data-for="carousel"<?= $type === 'carousel' ? '' : ' hidden' ?>><label for="isl">Slides</label><input id="isl" type="number" min="2" max="20" name="slides" value="<?= h((string)$iv('slides')) ?>" placeholder="e.g. 5"></div>
    <label class="check"><input type="checkbox" name="with_story" value="1"<?= $iv('with_story') ? ' checked' : '' ?>> Also make a story version (9:16) from it</label>
    <?php endif; ?>
    <div class="grid2"><div class="field"><label for="ild">Goes live</label><input id="ild" type="date" name="live_date" required value="<?= h($liveD) ?>"></div><div class="field"><label for="ilt">Time</label><input id="ilt" type="time" name="live_time" value="<?= h($liveT) ?>"></div></div>
    <?php if (!$locked): ?>
    <fieldset class="field"><legend>Platforms</legend><div class="plat-row"><?php foreach (CAMPAIGN_PLATFORMS as $p): ?><label class="plat-pill"><input type="checkbox" name="plat[]" value="<?= h($p) ?>"<?= in_array($p, $ip, true) ? ' checked' : '' ?>><span><?= h($p) ?></span></label><?php endforeach; ?></div></fieldset>
    <div class="field"><label for="iw">What it shows</label><textarea id="iw" name="what" rows="3" required><?= h((string)$iv('what')) ?></textarea></div>
    <?php else: ?><input type="hidden" name="what" value="<?= h((string)$edit['what']) ?>"><?php endif; ?>
    <div class="field"><label for="ic">Caption idea</label><textarea id="ic" name="caption" rows="2"><?= h((string)$iv('caption')) ?></textarea></div>
    <?php if (!$locked): ?>
    <div class="field"><label for="if">Format (optional)</label><input id="if" name="format" value="<?= h((string)$iv('format')) ?>" placeholder="e.g. 4:5 single, 9:16 · 15 s"></div>
    <label class="check"><input type="checkbox" name="needs_shoot" value="1"<?= $iv('needs_shoot') ? ' checked' : '' ?>> Needs a shoot</label>
    <div class="field"><label for="ia">Who makes it</label><select id="ia" name="assignee_id"><?= $opt($people, $iv('assignee_id'), 'Campaign default') ?></select></div>
    <?php endif; ?>
    <div class="field"><label for="idue">Design due</label><input id="idue" type="date" name="due" value="<?= h((string)$iv('design_due')) ?>"><small class="muted">Empty = 3 days before it goes live</small></div>
    <div class="actions"><button class="btn pri"><?= $edit ? 'Save' : 'Add to plan' ?></button></div>
    </form>
    <?php if ($edit && !$locked): ?><form method="post" class="cp-danger"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="item_id" value="<?= (int)$edit['id'] ?>"><button class="link danger" name="do" value="item_delete" data-confirm="Remove this from the plan?">Remove from plan</button></form><?php endif; ?>
  </aside>
  <script>(function () { var f = document.getElementById('itemForm'); if (!f) return; f.addEventListener('change', function (e) { if (e.target.name !== 'type') return; f.querySelectorAll('[data-for]').forEach(function (x) { x.hidden = x.dataset.for !== e.target.value; }); }); })();</script>
  <?php endif; ?>
</div>

<?php elseif ($tab === 'approval'):
  $jobs = array_filter($items, fn($i) => $i['task_id'] && $i['task_stage'] !== null);
  $cnt = ['design' => 0, 'review' => 0, 'client' => 0, 'ready' => 0, 'posted' => 0];
  foreach ($jobs as $j) { $s = in_array($j['task_stage'], ['request', 'brief', 'design', 'printfile'], true) ? 'design' : $j['task_stage']; if (isset($cnt[$s])) $cnt[$s]++; }
  $late = array_filter($jobs, fn($j) => in_array($j['task_stage'], ['request', 'brief', 'design', 'review'], true) && $j['design_due'] && $j['design_due'] < date('Y-m-d'));
  $next = array_values(array_filter($items, fn($i) => $i['live_at'] >= date('Y-m-d H:i:s') && $i['task_stage'] !== 'posted'));
  $stageName = ['request' => 'Not started', 'brief' => 'Not started', 'design' => 'In design', 'review' => 'Internal review', 'client' => 'With client', 'ready' => 'Ready to post', 'posted' => 'Posted', 'printfile' => 'In design']; ?>
<div class="cp-layout"><div class="cp-main">
  <?php if (in_array($c['status'], ['pitched', 'declined', 'planning'], true)): ?>
    <section class="card"><h2>Brief approval</h2><p class="muted"><?= $c['status'] === 'planning' ? 'When the content plan is ready, the manager sends it for approval with the button at the top.' : 'Not ready yet: the client has to confirm the campaign and the content needs planning.' ?></p>
      <?php if ($c['status'] === 'planning' && $isAdmin && $items): ?><form method="post" class="actions"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn" name="do" value="approve" data-confirm="Approve now and make the jobs?">Approve now (skip sending)</button></form><?php endif; ?></section>
  <?php elseif ($c['status'] === 'approval'): ?>
    <section class="card cp-approve"><div class="cp-time-head"><h2>Approve the campaign brief</h2><span class="cp-st" style="background:#FEF3C7;color:#92400E">Waiting for the account lead</span></div>
      <p>The plan has <b><?= $n['post'] + $n['carousel'] ?> post<?= $n['post'] + $n['carousel'] === 1 ? '' : 's' ?>, <?= $n['reel'] ?> reel<?= $n['reel'] === 1 ? '' : 's' ?> and <?= $n['story'] ?> stor<?= $n['story'] === 1 ? 'y' : 'ies' ?></b> (stories are made from their posts). Approving creates a job for each post and reel, assigned to the people in the plan and due on its design date.</p>
      <div class="cp-3"><a href="<?= h(url('campaign', ['id' => $c['id'], 'tab' => 'idea'])) ?>"><b>Brief</b><small>Audience, message, tone, must-haves</small></a><a href="<?= h(url('campaign', ['id' => $c['id'], 'tab' => 'plan'])) ?>"><b>Content plan</b><small><?= count($items) ?> items</small></a><div><b>Team</b><small><?= h(implode(', ', array_filter([$c['manager_name'] ? 'Manager ' . $c['manager_name'] : null, ($x = user_get((int)$c['designer_id'])) ? $x['name'] : null, ($y = user_get((int)$c['editor_id'])) ? $y['name'] : null]))) ?></small></div></div>
      <?php if ($isAdmin): ?><form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
        <div class="field"><label for="an">Note (needed if you ask for changes)</label><textarea id="an" name="note" rows="2"></textarea></div>
        <div class="actions"><button class="btn pri" name="do" value="approve"><?= icon('ok', 16) ?>Approve, start design</button><button class="btn" name="do" value="send_back">Ask for changes</button></div></form>
      <?php else: ?><p class="muted small">Sent <?= $c['sent_at'] ? h(ago($c['sent_at'])) : '' ?>. The account lead approves it.</p><?php endif; ?></section>
  <?php endif; ?>
  <?php if ($jobs): ?>
  <section class="card"><div class="cp-time-head"><h2>Design phase</h2><div class="cp-chips"><span>In design <?= $cnt['design'] ?></span><span>Review <?= $cnt['review'] ?></span><span>With client <?= $cnt['client'] ?></span><span>Ready <?= $cnt['ready'] ?></span><span class="ok">Posted <?= $cnt['posted'] ?></span></div></div>
    <p class="muted small">Each item is a normal job: designer → internal review → client approval → posted.</p>
    <div class="cp-jobs"><?php foreach ($items as $j): if (!$j['task_id'] || $j['task_stage'] === null) continue; $isLate = isset($late[array_search($j, $items, true)]) || (in_array($j['task_stage'], ['request', 'brief', 'design', 'review'], true) && $j['design_due'] && $j['design_due'] < date('Y-m-d')); ?>
      <a href="<?= h(url('task', ['id' => $j['task_id']])) ?>" class="cp-job"><span class="cp-type t-<?= $j['type'] ?>"><?= h(CAMPAIGN_ITEM_TYPES[$j['type']]) ?></span><span class="grow"><b><?= h(mb_strimwidth($j['what'], 0, 70, '…')) ?></b><small>Goes live <?= h(date('D j M, g:i a', strtotime($j['live_at']))) ?><?= $j['with_story'] ? ' · + story' : '' ?></small></span>
        <span class="small"><?= h($j['assignee_name'] ?: (string)(user_get((int)(row('SELECT designer_id FROM tasks WHERE id = ?', [$j['task_id']])['designer_id'] ?? 0))['name'] ?? 'No one yet')) ?></span>
        <span class="small cp-jst s-<?= h($j['task_stage']) ?>"><?= h($stageName[$j['task_stage']] ?? $j['task_stage']) ?></span><span class="small <?= $isLate ? 'err-t' : 'muted' ?>"><?= $j['task_stage'] === 'posted' ? 'Done' : ($isLate ? 'Late' : 'Due ' . h(date('j M', strtotime((string)$j['design_due'])))) ?></span></a>
    <?php endforeach; ?></div></section>
  <?php endif; ?>
</div>
<aside class="cp-side">
  <section class="card"><h2>Manager view</h2><p class="small"><b><?= h($c['manager_name'] ?: 'No manager set') ?></b><?= $c['manager_name'] ? ' looks after this campaign' : '' ?></p>
    <?php if ($jobs): $rp = count(array_filter($jobs, fn($j) => in_array($j['task_stage'], ['ready', 'posted'], true))); ?>
      <div class="cp-prog-l"><span>Ready or posted</span><span><?= $rp ?> of <?= count($jobs) ?></span></div><div class="cp-bar"><i style="width:<?= (int)round($rp / count($jobs) * 100) ?>%"></i></div>
      <ul class="small cp-ul"><?php if ($late): ?><li><b class="err-t"><?= count($late) ?> late</b></li><?php endif; ?><?php if ($cnt['review']): ?><li><b><?= $cnt['review'] ?> waiting for review</b></li><?php endif; ?><?php if ($next): ?><li><b>Next to go live:</b> <?= h(CAMPAIGN_ITEM_TYPES[$next[0]['type']] . ', ' . date('j M g:i a', strtotime($next[0]['live_at']))) ?></li><?php endif; ?></ul>
    <?php else: ?><p class="muted small">Progress shows here once the brief is approved.</p><?php endif; ?>
    <p class="muted small">The brand manager gets the usual alerts for reviews, client answers and posting.</p></section>
  <?php $kds = campaign_dates((int)$c['id']); if ($kds): ?><section class="card"><h2>Key dates</h2><?php foreach ($kds as $k): ?><p class="small"><b><?= h(date('j M', strtotime($k['d']))) ?></b> · <?= h($k['what']) ?><?= $k['event_id'] ? ' <a href="' . h(url('events', ['m' => substr($k['d'], 0, 7), 'ev' => $k['event_id']])) . '">calendar</a>' : '' ?></p><?php endforeach; ?></section><?php endif; ?>
  <section class="card"><h2>Activity</h2><?php $log = rows('SELECT * FROM campaign_log WHERE campaign_id = ? ORDER BY id DESC LIMIT 12', [$c['id']]); if (!$log): ?><p class="muted small">Nothing yet.</p><?php endif; ?><?php foreach ($log as $l): ?><p class="small"><b><?= h((string)$l['actor']) ?></b> <?= h($l['text']) ?><br><small class="muted"><?= h(nice_time($l['created_at'])) ?></small></p><?php endforeach; ?></section>
</aside></div>

<?php else: $R = campaign_results($c); $T = $R['tot']; $hasMeta = meta_configured() && meta_pages(); ?>
<div class="cp-time-head"><p class="muted small"><?= $R['fetched_at'] ? 'Meta numbers updated ' . h(ago((string)$R['fetched_at'])) . '.' : 'No Meta numbers fetched yet.' ?></p>
  <div class="actions"><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn" name="do" value="refresh" data-busy="Asking Meta…"<?= $hasMeta ? '' : ' disabled title="Connect Facebook in Settings first"' ?>>Refresh from Meta</button></form>
  <a class="btn pri" href="<?= h(url('campaign', ['id' => $c['id'], 'report' => 1])) ?>"><?= icon('download', 16) ?>Client report (PDF)</a></div></div>
<?php if (!$hasMeta): ?><div class="note">Facebook and Instagram numbers fill in once Meta is connected (Settings) and the posts are published through the app. TikTok numbers can be typed in below.</div><?php endif; ?>
<div class="cp-kpis"><?php foreach ([['Reach', $T['has'] ? nf($T['reach']) : '—', 'People who saw the posts'], ['Engagement', $T['has'] ? nf($T['eng']) : '—', 'Likes, comments, shares, saves'], ['Engagement rate', pct($T['rate']), 'Engagement ÷ reach'], ['Video views', $T['has'] ? nf($T['views']) : '—', 'Reels and videos'], ['Likes', $T['has'] ? nf($T['likes']) : '—', ''], ['Comments', $T['has'] ? nf($T['comments']) : '—', ''], ['Shares', $T['has'] ? nf($T['shares']) : '—', ''], ['Saves', $T['has'] ? nf($T['saves']) : '—', 'Instagram']] as [$l, $vv, $nt]): ?><div class="card"><small><?= h($l) ?></small><b><?= h($vv) ?></b><?php if ($nt): ?><small class="muted"><?= h($nt) ?></small><?php endif; ?></div><?php endforeach; ?></div>
<div class="cp-layout"><div class="cp-main">
<section class="card"><h2>Every post</h2><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
  <div class="scroll"><table class="tbl cp-table"><thead><tr><th>Post</th><th>Live</th><th>Reach</th><th>Likes</th><th>Comments</th><th>Shares</th><th>Saves</th><th>Views</th><th>Eng. rate</th><th>TikTok (views · likes · comments · shares)</th></tr></thead><tbody>
  <?php foreach ($R['items'] as $it): $m = $it['m']; ?><tr><td class="cp-what"><span class="cp-type t-<?= $it['type'] ?>"><?= h(CAMPAIGN_ITEM_TYPES[$it['type']]) ?></span> <?= h(mb_strimwidth($it['what'], 0, 60, '…')) ?><?php foreach ($it['links'] as [$tg, $lk]): ?><br><a class="small" href="<?= h($lk) ?>" target="_blank" rel="noopener"><?= social_target_name($tg) ?> post</a><?php endforeach; ?></td>
    <td class="nowrap small"><?= h(date('j M', strtotime($it['live_at']))) ?><br><small class="muted"><?= h(['posted' => 'posted'][$it['task_stage'] ?? ''] ?? 'not posted') ?></small></td>
    <td><?= nf($m['reach']) ?></td><td><?= nf($m['likes']) ?></td><td><?= nf($m['comments']) ?></td><td><?= nf($m['shares']) ?></td><td><?= nf($m['saves']) ?></td><td><?= nf($m['views']) ?></td><td><?= pct($it['rate']) ?></td>
    <td class="cp-tt"><?php if (str_contains((string)$it['platforms'], 'TikTok')): foreach (['views', 'likes', 'comments', 'shares'] as $k): ?><input name="tt[<?= (int)$it['id'] ?>][<?= $k ?>]" inputmode="numeric" value="<?= h((string)($it['tt'][$k] ?? '')) ?>" aria-label="TikTok <?= $k ?>" placeholder="<?= substr($k, 0, 1) ?>"><?php endforeach; else: ?><span class="muted small">not on TikTok</span><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <?php if (array_filter($R['items'], fn($i) => str_contains((string)$i['platforms'], 'TikTok'))): ?><div class="actions"><button class="btn" name="do" value="tt_save">Save TikTok numbers</button></div><?php endif; ?></form></section>
</div><aside class="cp-side">
  <section class="card"><h2>Plan vs delivered</h2>
    <p class="cp-row"><span>Planned</span><b><?= $R['planned'] ?> items (+<?= $n['story'] ?> stories)</b></p><p class="cp-row"><span>Posted</span><b><?= $R['posted'] ?></b></p>
    <p class="cp-row"><span>On time</span><b><?= $R['on_time'] ?></b></p><p class="cp-row"><span>Late</span><b><?= $R['late'] ?></b></p><p class="cp-row"><span>Change rounds</span><b><?= $R['changes'] ?></b></p>
    <p class="muted small">From the workflow itself, so this works without Meta.</p></section>
  <section class="card"><h2>By platform</h2><p class="cp-row"><span>Instagram reach</span><b><?= $T['ig_reach'] ? nf($T['ig_reach']) : '—' ?></b></p><p class="cp-row"><span>Facebook reach</span><b><?= $T['fb_reach'] ? nf($T['fb_reach']) : '—' ?></b></p><p class="cp-row"><span>TikTok views</span><b><?= $T['tt_views'] ? nf($T['tt_views']) : '—' ?></b></p></section>
</aside></div>
<?php endif;
page_end();
