<?php
$u = require_role('admin', 'manager');
$c = cal_get((int)get('id'));
if (!$c) { http_response_code(404); page_start('Not found'); echo '<div class="card narrow"><h1>Calendar not found</h1><p><a href="' . h(url('calendars')) . '">Back</a></p></div>'; page_end(); return; }
if (get('print')) { require __DIR__ . '/calendar_print.php'; return; }

if (is_post()) {
    check_csrf();
    $do = post('do');
    $back = ['id' => $c['id']];
    try {
        switch ($do) {
            case 'import_plan':
                flash(plan_import($c, $u));
                break;
            case 'save_item':
                $iid = (int)post('item_id');
                $kind = array_key_exists(post('kind'), CAL_KINDS) ? post('kind') : 'post';
                $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', post('item_date')) ? post('item_date') : null;
                $slides = array_values(array_filter(array_map(fn($s) => trim((string)$s), (array)($_POST['slides'] ?? [])), 'strlen'));
                $links = [];
                foreach ((array)($_POST['link_url'] ?? []) as $k => $url) {
                    $url = trim((string)$url);
                    if ($url === '') continue;
                    if (!preg_match('#^https?://#i', $url)) $url = 'https://' . $url;
                    if (!filter_var($url, FILTER_VALIDATE_URL)) throw new RuntimeException('This doesn\'t look like a web link: ' . $url);
                    $links[] = ['url' => $url, 'label' => mb_substr(trim((string)($_POST['link_label'][$k] ?? '')), 0, 120)];
                }
                $vals = [$date, $kind, mb_substr(post('title'), 0, 200), post('concept') ?: null, $slides && $kind === 'carousel' ? json_encode($slides, JSON_UNESCAPED_UNICODE) : null,
                    $links ? json_encode($links, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null, post('caption') ?: null,
                    in_array($kind, ['story', 'blog'], true) ? null : (platforms_from_post((array)($_POST['platforms'] ?? []), post('platform_other')) ?: null)];
                if ($iid) {
                    $old = row('SELECT * FROM calendar_items WHERE id = ? AND calendar_id = ?', [$iid, $c['id']]);
                    if (!$old) throw new RuntimeException('That item is gone.');
                    q('UPDATE calendar_items SET item_date = ?, kind = ?, title = ?, concept = ?, slides = ?, links = ?, caption = ?, platforms = ?, updated_at = NOW() WHERE id = ?', array_merge($vals, [$iid]));
                    // Answering the client's change request: it goes back to them to approve again
                    if ($old['client_status'] === 'changes') q("UPDATE calendar_items SET client_status = 'pending', updated_after = 1 WHERE id = ?", [$iid]);
                    if ($old['task_id'] && $date && $date !== $old['item_date']) q("UPDATE tasks SET due_date = ? WHERE id = ? AND stage <> 'posted'", [max(date('Y-m-d'), date('Y-m-d', strtotime($date . ' -' . CAL_LEAD_DAYS . ' days'))), $old['task_id']]);
                    flash($old['client_status'] === 'changes' ? 'Saved. The client will see it marked "Updated" to approve again.' : 'Saved.');
                } else {
                    q('INSERT INTO calendar_items (item_date, kind, title, concept, slides, links, caption, platforms, calendar_id, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', array_merge($vals, [$c['id'], $u['id']]));
                    $iid = (int)db()->lastInsertId();
                    $nImg = 0; $bad = 0;
                    $fs = $_FILES['ref_imgs'] ?? null;
                    if ($fs && is_array($fs['name'])) {
                        $newIt = cal_item($iid);
                        foreach ($fs['name'] as $k => $nm) {
                            if (($fs['error'][$k] ?? 4) === UPLOAD_ERR_NO_FILE) continue;
                            if ($fs['error'][$k] !== UPLOAD_ERR_OK || !@getimagesize($fs['tmp_name'][$k])) { $bad++; continue; }
                            try {
                                $mime = mime_content_type($fs['tmp_name'][$k]) ?: 'image/jpeg';
                                if (drive_connected()) cal_save_file($newIt, $u, drive_upload_to(cal_drive_folder($c), $fs['tmp_name'][$k], clean_name($newIt['label'] . ' - ' . $nm), $mime));
                                else cal_save_local($newIt, $u, $fs['tmp_name'][$k], (string)$nm, $mime);
                                $nImg++;
                            } catch (Throwable $e) { $bad++; error_log('[cal ref img] ' . $e->getMessage()); }
                        }
                    }
                    flash(($kind === 'story' ? 'Story added.' : 'Added.') . ($nImg ? " $nImg reference image" . ($nImg > 1 ? 's' : '') . ' attached.' : '') . ($bad ? " $bad image" . ($bad > 1 ? 's' : '') . ' could not be added; try them again below.' : ''), $bad ? 'err' : 'ok');
                }
                redirect(url('calendar', ['id' => $c['id'], 'item' => $iid]));
            case 'delete_item':
                $it = row('SELECT * FROM calendar_items WHERE id = ? AND calendar_id = ?', [(int)post('item_id'), $c['id']]);
                if ($it) {
                    foreach (cal_files((int)$it['id']) as $f) if (!str_starts_with($f['drive_file_id'], 'local:') && !$it['task_id']) { try { drive_trash($f['drive_file_id']); } catch (Throwable $e) { /* still remove it here */ } }
                    q('DELETE FROM calendar_items WHERE id = ?', [$it['id']]);
                    flash('Removed from the calendar.' . ($it['task_id'] ? ' Its job is still on the board.' : ''));
                }
                redirect(url('calendar', $back));
            case 'delete_file':
                $f = row('SELECT f.* FROM calendar_files f JOIN calendar_items i ON i.id = f.item_id WHERE f.id = ? AND i.calendar_id = ?', [(int)post('file_id'), $c['id']]);
                if ($f) {
                    if (!str_starts_with($f['drive_file_id'], 'local:') && !val('SELECT id FROM task_files WHERE drive_file_id = ?', [$f['drive_file_id']])) { try { drive_trash($f['drive_file_id']); } catch (Throwable $e) { /* ignore */ } }
                    q('DELETE FROM calendar_files WHERE id = ?', [$f['id']]);
                    flash('Image removed.');
                }
                redirect(url('calendar', ['id' => $c['id'], 'item' => (int)($f['item_id'] ?? 0)]));
            case 'file_labels':
                foreach ((array)($_POST['label'] ?? []) as $fid => $lab) q('UPDATE calendar_files f JOIN calendar_items i ON i.id = f.item_id SET f.label = ? WHERE f.id = ? AND i.calendar_id = ?', [mb_substr(trim((string)$lab), 0, 120) ?: null, (int)$fid, $c['id']]);
                flash('Labels saved.');
                redirect(url('calendar', ['id' => $c['id'], 'item' => (int)post('item_id')]));
            case 'approved_elsewhere':
                $it = cal_item((int)post('item_id'));
                if (!$it || (int)$it['calendar_id'] !== (int)$c['id']) throw new RuntimeException('That item is gone.');
                if (!cal_needs_approval($it)) throw new RuntimeException('Give it a date first.');
                q("UPDATE calendar_items SET client_status = 'approved', client_name = ?, responded_at = NOW() WHERE id = ?", [mb_substr(post('who') ?: 'Client (marked by ' . $u['name'] . ')', 0, 120), $it['id']]);
                $it['client_status'] = 'approved';
                $tid = cal_make_job($it, $c, $u);
                flash('Marked approved.' . ($tid ? ' The job is waiting for brief approval.' : ''));
                redirect(url('calendar', ['id' => $c['id'], 'item' => $it['id']]));
            case 'make_job':
                $it = cal_item((int)post('item_id'));
                if ($it && $it['client_status'] === 'approved' && !$it['task_id']) { $tid = cal_make_job($it, $c, $u); flash('Job created.'); redirect(url('task', ['id' => $tid])); }
                redirect(url('calendar', $back));
            case 'mark_sent':
                if (!$c['sent_at']) q("UPDATE calendars SET sent_at = NOW(), sent_by = ?, sent_via = 'manual' WHERE id = ?", [$u['id'], $c['id']]);
                flash('Marked as sent.');
                redirect(url('calendar', $back));
            case 'delete_calendar':
                $n = cal_delete($c, $u);
                flash('Calendar deleted' . ($n ? ", along with $n job" . ($n === 1 ? '' : 's') . ' made from it' : '') . '.');
                redirect(url('calendars'));
        }
    } catch (RuntimeException $e) { flash($e->getMessage(), 'err'); redirect(url('calendar', $back)); }
}

$items = cal_items((int)$c['id']);
$dated = array_values(array_filter($items, fn($i) => $i['item_date'] !== null));
$ideas = array_values(array_filter($items, fn($i) => $i['item_date'] === null));
$prog = cal_progress($items);
$link = cal_link($c['token']);
$edit = get('item') ? (array_values(array_filter($items, fn($i) => (int)$i['id'] === (int)get('item')))[0] ?? null) : null;
$adding = !$edit && isset($_GET['add']);
$addDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)get('add')) ? (string)get('add') : '';
$wa = 'https://wa.me/?text=' . rawurlencode('Hi! Here is the ' . cal_label($c) . " content calendar for {$c['brand_name']}. Tap each post to see the idea, then approve it or ask for changes: $link");
$sender = $c['sent_by'] ? val('SELECT name FROM users WHERE id = ?', [$c['sent_by']]) : null;
$jobLabel = fn($it) => $it['task_id'] ? stage_label((string)$it['task_stage'], (int)$it['task_print'] === 1, $it['task_type'] === 'reel' ? 'reel' : ($it['task_type'] === 'blog' ? 'blog' : false)) : '';
page_start($c['brand_name'] . ' · ' . cal_label($c), 'calendars');
?>
<div class="crumbs"><a class="back" href="<?= h(url('calendars')) ?>"><?= icon('back') ?>Content calendars</a></div>
<header class="top cal-top">
  <div class="grow"><p class="muted"><?= brand_mark((int)$c['brand_id'], $c['brand_color'], 22) ?> <?= h($c['brand_name']) ?></p><h1><?= h(cal_label($c)) ?></h1>
    <p class="small"><b><?= $prog['approved'] ?> of <?= $prog['need'] ?></b> approved by the client<?= $prog['changes'] ? ' · <b class="bad">' . $prog['changes'] . ' need changes</b>' : '' ?> · <?= count(array_filter($dated, fn($i) => $i['kind'] === 'story')) ?> stories</p></div>
  <div class="cal-actions">
    <a class="btn" href="<?= h(url('calendar', ['id' => $c['id'], 'print' => 1])) ?>" target="_blank" rel="noopener"><?= icon('download', 16) ?>Download PDF</a>
    <a class="btn" href="<?= h($link) ?>" target="_blank" rel="noopener">Client view</a>
  </div>
</header>

<section class="card cal-send">
  <div class="grow"><span class="lbl">Client link</span>
    <div class="sent-line small <?= $c['sent_at'] ? 'is-sent' : 'not-sent' ?>" data-sent-line="cal"><?= $c['sent_at'] ? icon('ok', 14) . 'Sent' . ($sender ? ' by ' . h($sender) : '') . ' ' . h(nice_time($c['sent_at'])) : '<b>Not sent to the client yet</b>' ?></div>
    <div class="link-row"><input readonly value="<?= h($link) ?>" aria-label="Client calendar link"><button type="button" class="btn sm" data-copy="<?= h($link) ?>" data-cal-sent="<?= (int)$c['id'] ?>" data-via="copy"><?= icon('link', 14) ?>Copy</button><a class="btn sm wa" href="<?= h($wa) ?>" target="_blank" rel="noopener" data-cal-sent="<?= (int)$c['id'] ?>" data-via="whatsapp">WhatsApp</a>
      <?php if (!$c['sent_at']): ?><form method="post" class="inline-form"><?= csrf_field() ?><button class="btn sm" name="do" value="mark_sent">Mark as sent</button></form><?php endif; ?></div>
    <p class="muted small">The client taps each post, reel or blog to approve it or ask for changes. Stories are shown for their information only. The same link keeps working as you add or update items.</p>
  </div>
</section>

<?php if (ai_configured()): ?>
<details class="card fold plan-import"<?= !$items ? ' open' : '' ?>>
  <summary><span><h2><?= icon('spark', 18) ?> Import a content plan with <?= h(ai_name()) ?></h2><span class="muted small">Upload a plan made outside the app (PDF, Word, Excel, CSV or screenshots). <?= h(ai_name()) ?> puts each post, carousel, reel, story and blog on this calendar.</span></span></summary>
  <form method="post" enctype="multipart/form-data" class="form" data-busy="Reading the plan… this can take a minute"><?= csrf_field() ?>
    <div class="field"><label for="plan_files">Plan files</label><input id="plan_files" type="file" name="plan[]" multiple accept=".pdf,.docx,.xlsx,.csv,.txt,.jpg,.jpeg,.png,.webp"></div>
    <div class="field"><label for="plan_text">Or paste the plan, or add notes (optional)</label><textarea id="plan_text" name="plan_text" rows="3" placeholder="e.g. Only use the posts for weeks 1 and 2. Captions are in Sinhala."></textarea></div>
    <p class="muted small">Items are added to what's already here. Nothing goes to the client until you send the link. Posts dated in another month come in as ideas.</p>
    <div class="actions"><button class="btn pri" name="do" value="import_plan"><?= icon('spark', 16) ?>Read the plan</button></div>
  </form>
</details>
<?php endif; ?>
<div class="cal-layout">
  <div class="cal-main">
    <div class="cal-legend"><?php foreach (['post' => 'Post / carousel', 'reel' => 'Reel', 'story' => 'Story', 'blog' => 'Blog'] as $k => $l): ?><span><i style="background:<?= CAL_KINDS[$k][2] ?>"></i><?= $l ?></span><?php endforeach; ?><span class="muted small">✓ approved · ! changes asked · drag to move</span></div>
    <?php foreach (cal_months($c, $items) as $m): ?>
      <h2 class="cal-month"><?= h(date('F Y', strtotime($m . '-01'))) ?></h2>
      <?= cal_grid($m, $items, 'app', (int)$c['id'], cal_grid_range($c, $items)) ?>
    <?php endforeach; ?>
    <section class="cal-ideas" data-ideas>
      <h2 class="sec">Ideas <span class="muted small">not on a date yet · drag onto a day to plan it</span></h2>
      <div class="ideas-row" data-date="">
        <?php foreach ($ideas as $it): ?><a class="kchip k-<?= h($it['kind']) ?>" draggable="true" data-item="<?= (int)$it['id'] ?>" href="<?= h(url('calendar', ['id' => $c['id'], 'item' => $it['id']])) ?>" style="--k:<?= h($it['color']) ?>"><?= h(CAL_KINDS[$it['kind']][1] . ($it['title'] ? ': ' . $it['title'] : '')) ?></a><?php endforeach; ?>
        <a class="btn sm" href="<?= h(url('calendar', ['id' => $c['id'], 'add' => ''])) ?>">+ Add an idea</a>
      </div>
    </section>

    <section class="cal-items">
      <h2 class="sec">Everything on this calendar</h2>
      <?php if (!$dated): ?><div class="card"><p class="muted">Nothing planned yet. Click <b>+</b> on any day in the calendar to add a post, carousel, reel, story or blog.</p></div><?php endif; ?>
      <div class="cal-rows">
        <?php foreach ($dated as $it): ?>
          <a class="cal-row<?= $edit && (int)$edit['id'] === (int)$it['id'] ? ' on' : '' ?>" href="<?= h(url('calendar', ['id' => $c['id'], 'item' => $it['id']])) ?>">
            <span class="kchip k-<?= h($it['kind']) ?>" style="--k:<?= h($it['color']) ?>"><?= h($it['label']) ?></span>
            <span class="cr-date"><?= h(date('D j M', strtotime($it['item_date']))) ?></span>
            <span class="cr-title"><?= h($it['title'] ?: CAL_KINDS[$it['kind']][1]) ?></span>
            <span class="cr-st">
              <?php if (!cal_needs_approval($it)): ?><span class="muted small">Calendar only</span>
              <?php elseif ($it['client_status'] === 'approved'): ?><span class="pill-ok">Approved</span><?php if ($it['task_id']): ?> <span class="muted small">Job: <?= h($jobLabel($it)) ?></span><?php endif; ?>
              <?php elseif ($it['client_status'] === 'changes'): ?><span class="pill-bad">Changes asked</span>
              <?php else: ?><span class="pill-wait"><?= $it['updated_after'] ? 'Updated, waiting' : 'Waiting' ?></span><?php endif; ?>
            </span>
          </a>
        <?php endforeach; ?>
      </div>
    </section>
    <?php $calJobs = cal_jobs((int)$c['id']); ?>
    <form method="post" class="danger-zone cal-del"><?= csrf_field() ?>
      <button class="btn danger" name="do" value="delete_calendar" data-confirm="<?= h(cal_delete_warning($c)) ?>"><?= icon('trash', 16) ?>Delete this calendar</button>
      <span class="muted small"><?= $calJobs ? '<b class="bad">' . count($calJobs) . ' job' . (count($calJobs) === 1 ? '' : 's') . ' made from it will be deleted too.</b>' : 'No jobs have been made from it yet.' ?></span>
    </form>
  </div>

  <aside class="cal-side" id="item">
    <?php if ($edit || $adding): $it = $edit ?: ['id' => 0, 'kind' => 'post', 'item_date' => $addDate ?: null, 'title' => '', 'concept' => '', 'slides_list' => [], 'links_list' => [], 'caption' => '', 'platforms' => 'Instagram feed, Facebook post', 'client_status' => 'pending', 'task_id' => null, 'heading' => '', 'updated_after' => 0, 'client_comment' => null, 'client_name' => null]; $files = $it['id'] ? cal_files((int)$it['id']) : []; ?>
      <div class="card cal-edit">
        <div class="ce-head"><h2><?= $it['id'] ? h($it['heading']) : 'Add to the calendar' ?></h2><a class="icon-btn" href="<?= h(url('calendar', ['id' => $c['id']])) ?>" aria-label="Close">&times;</a></div>
        <?php if ($it['id'] && cal_needs_approval($it)): ?>
          <div class="ce-status st-<?= h($it['client_status']) ?>">
            <?php if ($it['client_status'] === 'approved'): ?><b>Approved</b> by <?= h($it['client_name'] ?: 'the client') ?><?php if ($it['task_id']): ?> · <a href="<?= h(url('task', ['id' => $it['task_id']])) ?>">Open the job</a> (<?= h($jobLabel($it)) ?>)<?php else: ?><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>"><button class="btn sm" name="do" value="make_job">Create the job</button></form><?php endif; ?>
              <?php if ($it['task_id']): ?><p class="muted small">Changes you make here don't change the job. Edit the job's brief if needed.</p><?php endif; ?>
            <?php elseif ($it['client_status'] === 'changes'): ?><b><?= h($it['client_name'] ?: 'The client') ?> asked for changes:</b><p class="quote small"><?= h((string)$it['client_comment']) ?></p><p class="muted small">Update it below and save. The client sees it marked "Updated" to approve again.</p>
            <?php else: ?><b><?= $it['updated_after'] ? 'Updated, waiting for the client' : 'Waiting for the client' ?></b>
              <details class="inline"><summary class="link small">Client approved elsewhere?</summary><form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>"><div class="field"><label for="ae_who">Who approved, and where</label><input id="ae_who" name="who" placeholder="Ashwindh, in the WhatsApp group"></div><button class="btn sm pri" name="do" value="approved_elsewhere">Mark approved and create the job</button></form></details>
            <?php endif; ?>
          </div>
        <?php endif; ?>
        <form method="post" class="form" data-cal-form enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="do" value="save_item"><input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
          <fieldset class="field"><legend>Type</legend><div class="kind-pick">
            <?php foreach (CAL_KINDS as $k => [$word, $name, $col]): ?><label><input type="radio" name="kind" value="<?= $k ?>" <?= $it['kind'] === $k ? 'checked' : '' ?>><span style="--k:<?= $col ?>"><i></i><?= h($name) ?></span></label><?php endforeach; ?>
          </div></fieldset>
          <div class="grid2">
            <div class="field"><label for="ce_date">Date</label><input id="ce_date" type="date" name="item_date" value="<?= h((string)$it['item_date']) ?>"><p class="muted small">Leave empty to keep it as an idea.</p></div>
            <div class="field"><label for="ce_title">Theme or title</label><input id="ce_title" name="title" maxlength="200" value="<?= h($it['title']) ?>" placeholder="e.g. Christmas Edition"></div>
          </div>
          <div class="field ce-concept"><label for="ce_concept">Idea / concept</label><textarea id="ce_concept" name="concept" rows="4" placeholder="What the post is about, the look, the hook" <?= $it['id'] ? 'data-cal-paste="' . (int)$it['id'] . '"' : '' ?>><?= h((string)$it['concept']) ?></textarea></div>
          <div class="field ce-slides"><span class="lbl">Slide copy</span><p class="muted small">One box per slide. The first line is the headline.</p>
            <div class="slide-rows">
              <?php $sl = $it['slides_list'] ?: ['', '']; foreach ($sl as $k => $s): ?><div class="slide-in"><span class="sn"><?= $k + 1 ?></span><textarea name="slides[]" rows="3" aria-label="Slide <?= $k + 1 ?>"><?= h((string)$s) ?></textarea></div><?php endforeach; ?>
            </div>
            <button type="button" class="link" data-add-slide>+ Add a slide</button></div>
          <div class="field ce-caption"><label for="ce_caption">Caption</label><textarea id="ce_caption" name="caption" rows="3"><?= h((string)$it['caption']) ?></textarea></div>
          <div class="field ce-platforms"><span class="lbl">Platforms</span><?= platform_picker((string)$it['platforms'], 'cpf') ?></div>
          <div class="field" data-links><span class="lbl">Reference links</span><p class="muted small">Reels or posts to take inspiration from.</p>
            <div class="link-rows">
              <?php $ls = $it['links_list'] ?: [['url' => '', 'label' => '']]; foreach ($ls as $l): ?><div class="link-in"><input name="link_url[]" type="text" inputmode="url" value="<?= h($l['url']) ?>" placeholder="Paste a link" aria-label="Link"><input name="link_label[]" value="<?= h($l['label']) ?>" placeholder="What is it?" aria-label="What the link is"></div><?php endforeach; ?>
            </div><button type="button" class="link" data-add-link>+ Add another link</button></div>
          <?php if (!$it['id']): ?>
            <div class="field"><span class="lbl">Reference images</span>
              <label class="drop small-drop ref-pick"><?= icon('upload', 18) ?><span>Add images</span><small>References, AI versions, mood boards.</small><input type="file" name="ref_imgs[]" multiple accept="image/*" data-shrink class="sr"></label>
              <div class="ref-prev" aria-live="polite"></div></div>
          <?php endif; ?>
          <div class="actions"><button class="btn pri"><?= $it['id'] ? 'Save' : 'Add to calendar' ?></button>
            <?php if ($it['id']): ?><button class="btn danger" name="do" value="delete_item" data-confirm="Remove <?= h($it['heading']) ?> from the calendar?<?= $it['task_id'] ? ' Its job stays on the board.' : '' ?>">Remove</button><?php endif; ?></div>
        </form>
        <?php if ($it['id'] && $it['kind'] !== 'story'): ?>
          <div class="ce-files">
            <span class="lbl">Reference images</span>
            <?php if ($files): ?>
              <form method="post" class="cf-grid"><?= csrf_field() ?><input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
                <?php foreach ($files as $f): ?><div class="cf"><?php if (str_starts_with((string)$f['mime'], 'image/')): ?><img src="<?= h(cal_file_url($f)) ?>" alt="" loading="lazy"><?php else: ?><a class="file-chip" href="<?= h(cal_file_url($f)) ?>" target="_blank" rel="noopener"><?= h($f['name']) ?></a><?php endif; ?>
                  <input name="label[<?= (int)$f['id'] ?>]" value="<?= h((string)$f['label']) ?>" placeholder="Label, e.g. Original reference" aria-label="Label for <?= h($f['name']) ?>">
                  <button class="icon-btn rm" name="do" value="delete_file" formnovalidate onclick="this.form.file_id.value=<?= (int)$f['id'] ?>" aria-label="Remove <?= h($f['name']) ?>" data-confirm="Remove this image?">&times;</button></div><?php endforeach; ?>
                <input type="hidden" name="file_id" value="0">
                <div class="actions"><button class="btn sm" name="do" value="file_labels">Save labels</button></div>
              </form>
            <?php endif; ?>
            <div class="uploader" data-uploader data-task="<?= (int)$it['id'] ?>" data-kind="cal">
              <label class="drop small-drop" for="calfile"><?= icon('upload', 18) ?><span>Add images</span><small>References, AI versions, mood. You can also paste images into the Idea box.</small></label>
              <input id="calfile" type="file" multiple accept="image/*,video/*,application/pdf" class="sr">
              <div class="up-list" aria-live="polite"></div>
            </div>
          </div>
        <?php elseif (!$it['id']): ?>
          <p class="muted small">You can add more images after it's added.</p>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <div class="card cal-help"><h2>How it works</h2>
        <ol class="small"><li>Click <b>+</b> on a day to add a post, carousel, reel, story or blog. Drag items to move them.</li>
          <li>Send the client link. They approve each item or ask for changes.</li>
          <li>Each approved post, carousel, reel or blog becomes a job, due <?= CAL_LEAD_DAYS ?> days before its date, waiting for brief approval. Stories stay on the calendar only.</li>
          <li><b>Download PDF</b> gives you the deck with your cover and closing slides.</li></ol></div>
    <?php endif; ?>
  </aside>
</div>
<?php page_end();
