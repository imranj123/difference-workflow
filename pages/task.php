<?php
$u = require_login();
$t = task_get((int)get('id'));
if (!$t || !can_see_task($u, $t) || $u['role'] === 'client') { http_response_code(404); page_start('Not found'); echo '<div class="card narrow"><h1>Post not found</h1><p><a href="' . h(url('')) . '">Back</a></p></div>'; page_end(); return; }

if (is_post()) {
    check_csrf();
    $act = post('do');
    try {
        $shots = in_array($act, SHOT_ACTIONS, true) ? team_shots_check() : 0;
        $in = $_POST;
        if ($shots) $in['note'] = trim(post('note') !== '' ? post('note') . ' (' . $shots . ' screenshot' . ($shots === 1 ? '' : 's') . ' in the app)' : 'See the screenshot' . ($shots === 1 ? '' : 's') . ' in the app');
        $ver = (int)$t['version'];
        if (in_array($act, ['sm_schedule', 'sm_cancel', 'sm_retry'], true)) {
            if (!in_array($u['role'], ['admin', 'manager'], true)) throw new RuntimeException('Only managers and the account lead can schedule posts.');
            if ($act === 'sm_schedule') {
                if ($t['stage'] !== 'ready' || (int)$t['is_print'] === 1 || is_blog($t)) throw new RuntimeException('Only approved social posts can be scheduled.');
                $msg = social_schedule($t, $u, post('sm_when'), array_map('strval', (array)($_POST['sm_to'] ?? [])), trim((string)($_POST['sm_caption'] ?? '')), (array)($_POST['tt'] ?? []));
            } elseif ($act === 'sm_cancel') $msg = social_cancel($t, $u);
            else $msg = social_retry($t, $u);
        } elseif (in_array($act, ['pz_schedule', 'pz_cancel', 'pz_check'], true)) {
            if (!in_array($u['role'], ['admin', 'manager'], true)) throw new RuntimeException('Only managers and the account lead can schedule posts.');
            if ($act === 'pz_schedule') {
                if ($t['stage'] !== 'ready' || (int)$t['is_print'] === 1 || is_blog($t)) throw new RuntimeException('Only approved social posts can be scheduled.');
                if ($t['pz_post_id'] && in_array($t['pz_status'], ['scheduled', 'publishing'], true)) throw new RuntimeException('It\'s already scheduled. Cancel the schedule first to change it.');
                $msg = pz_schedule($t, $u, post('pz_when'), array_map('strval', (array)($_POST['pz_acc'] ?? [])), trim((string)($_POST['pz_caption'] ?? '')));
            } elseif ($act === 'pz_cancel') {
                if (!in_array($t['pz_status'], ['scheduled', 'failed', 'partial'], true)) throw new RuntimeException('It can only be cancelled before it posts.');
                $msg = pz_cancel($t, $u);
            } else { pz_check($t); $msg = 'Checked with PostZen.'; }
        } else
        $msg = do_action($t, $u, $act, $in);
        if ($shots) store_team_shots($t, $u, $ver);
        flash($msg);
        redirect($act === 'delete' ? url('board') : url('task', ['id' => $t['id']]));
    } catch (RuntimeException $e) {
        flash($e->getMessage(), 'err');
        redirect(url('task', ['id' => $t['id']]));
    }
}

$role = $u['role'];
$view = (int)get('v') ?: (int)$t['version'];
$versions = array_map('intval', array_column(rows("SELECT version FROM task_files WHERE task_id = ? AND kind = 'art' UNION SELECT version FROM blog_versions WHERE task_id = ? ORDER BY version", [$t['id'], $t['id']]), 'version'));
if (!in_array((int)$t['version'], $versions, true)) $versions[] = (int)$t['version'];
$files = rows("SELECT f.*, u.name uploader FROM task_files f LEFT JOIN users u ON u.id = f.uploaded_by WHERE f.task_id = ? AND f.version = ? AND f.kind = 'art' ORDER BY COALESCE(f.sort, f.id), f.id", [$t['id'], $view]);
$links = rows('SELECT l.*, u.name adder FROM task_links l LEFT JOIN users u ON u.id = l.added_by WHERE l.task_id = ? ORDER BY l.id', [$t['id']]);
$refs = rows("SELECT f.*, u.name uploader FROM task_files f LEFT JOIN users u ON u.id = f.uploaded_by WHERE f.task_id = ? AND f.kind = 'ref' ORDER BY f.id", [$t['id']]);
$approvals = version_approvals($t);
$events = rows('SELECT * FROM events WHERE task_id = ? ORDER BY id DESC', [$t['id']]);
$fileMime = array_column(rows('SELECT id, mime FROM task_files WHERE task_id = ?', [$t['id']]), 'mime', 'id');
// Plays a voice note, or shows a client's drawing, for a file id.
$voice = function ($fid) use ($fileMime) {
    if (!$fid) return '';
    $src = h(rtrim((string)cfg('app_url'), '/') . '/file.php?id=' . (int)$fid);
    if (str_starts_with((string)($fileMime[$fid] ?? ''), 'image/')) return '<a class="markup-img" href="' . $src . '" target="_blank" rel="noopener"><img src="' . $src . '" alt="Marked-up design or screenshot" loading="lazy"></a>';
    return '<audio class="vnote" controls preload="none" src="' . $src . '"></audio>';
};
$notes = array_filter($events, fn($e) => $e['kind'] === 'note' && empty($e['undone']));
// Change notes belong to the version they were asked on: from that version's first upload until the next version's.
$vStart = [];
foreach (rows("SELECT version, MIN(created_at) s FROM task_files WHERE task_id = ? AND kind = 'art' GROUP BY version", [$t['id']]) as $r) $vStart[(int)$r['version']] = strtotime((string)$r['s']);
foreach (rows('SELECT version, MIN(saved_at) s FROM blog_versions WHERE task_id = ? GROUP BY version', [$t['id']]) as $r) { $vv = (int)$r['version']; $ss = strtotime((string)$r['s']); $vStart[$vv] = isset($vStart[$vv]) ? min($vStart[$vv], $ss) : $ss; }
ksort($vStart);
$vKeys = array_keys($vStart);
$noteVer = 0;
foreach ($vKeys as $vk) if ($vk <= (int)(get('v') ?: $t['version'])) $noteVer = $vk;
$nFrom = ($noteVer && $noteVer !== ($vKeys[0] ?? 0)) ? $vStart[$noteVer] : 0;
$nTo = PHP_INT_MAX; foreach ($vKeys as $vk) if ($vk > $noteVer) { $nTo = $vStart[$vk]; break; }
$verNotes = $noteVer ? array_values(array_filter($notes, fn($e) => ($ts = strtotime((string)$e['created_at'])) >= $nFrom && $ts < $nTo)) : array_values($notes);
$designers = assignable_people();
$approvers = rows('SELECT * FROM approvers WHERE brand_id = ? AND active = 1 ORDER BY name', [$t['brand_id']]);
[$due, $dk] = due_info($t['due_date'], $t['stage']);
$isPrint = (int)$t['is_print'] === 1;
$isReel = is_reel($t);
$isBlog = is_blog($t);
$isInternal = is_internal($t);
$stageKeys = task_steps($isPrint, $isInternal);
$smAll = social_posts_for((int)$t['id']);
$smLive = array_values(array_filter($smAll, fn($x) => in_array($x['status'], ['scheduled', 'processing'], true)));
$smT = (meta_configured() || ig_configured() || tt_configured()) ? social_targets((int)$t['brand_id']) : ['fb' => null, 'ig' => null, 'tt' => null];
$smPage = $smT['fb'] || $smT['ig'] || $smT['tt'] ? $smT : null;
$prints = rows("SELECT f.*, u.name uploader FROM task_files f LEFT JOIN users u ON u.id = f.uploaded_by WHERE f.task_id = ? AND f.kind = 'print' ORDER BY f.id DESC", [$t['id']]);
$approvedVersions = array_map('intval', array_column(rows("SELECT DISTINCT version FROM approvals WHERE task_id = ? AND status = 'approved'", [$t['id']]), 'version'));
$questions = rows('SELECT q.*, a.name asker, b.name answerer, c.name target FROM task_questions q JOIN users a ON a.id = q.asked_by LEFT JOIN users b ON b.id = q.answered_by LEFT JOIN users c ON c.id = q.ask_to WHERE q.task_id = ? ORDER BY q.id', [$t['id']]);
q('UPDATE task_questions SET answer_seen = 1 WHERE task_id = ? AND asked_by = ? AND answered_at IS NOT NULL', [$t['id'], $u['id']]);
$staff = rows("SELECT id, name, role FROM users WHERE active = 1 AND role <> 'client' AND id <> ? ORDER BY FIELD(role, 'manager', 'admin', 'designer'), name", [$u['id']]);
$askTo = default_ask_to($t, $u);
$late = in_array($t['stage'], ['ready', 'printfile', 'posted'], true) && in_array($role, ['admin', 'manager'], true);
$si = array_search($t['stage'], $stageKeys, true);
$mine = waiting_on_me($t, $u);
$canUpload = $t['stage'] === 'design' && does_the_work($t, $u) && $view === (int)$t['version'];
$fileUrl = fn($f) => rtrim((string)cfg('app_url'), '/') . '/file.php?id=' . $f['id'];
$del = fn($f) => can_delete_file($f, $t, $u) ? '<form method="post" class="del-form">' . csrf_field() . '<input type="hidden" name="file_id" value="' . (int)$f['id'] . '"><button class="icon-btn rm" name="do" value="delete_file" aria-label="Remove ' . h($f['name']) . '" title="Remove this file" data-confirm="Remove ' . h($f['name']) . '? It goes to the Google Drive bin.">&times;</button></form>' : '';
$act = fn(string $do, string $label, string $cls = 'pri', string $extra = '') => '<button class="btn ' . $cls . '" name="do" value="' . h($do) . '"' . $extra . '>' . $label . '</button>';

page_start($t['title'], 'board');
?>
<div class="crumbs"><a class="back" href="<?= h(url('board')) ?>"><?= icon('back') ?>Board</a><span>/</span><a href="<?= h(url('board', ['brand' => $t['brand_id']])) ?>"><?= h($t['brand_name']) ?></a></div>
<header class="task-head">
  <div class="grow">
    <div class="pills">
      <?php if ((int)$t['urgent'] && $t['stage'] !== 'posted'): ?><span class="urgent-tag big">Urgent<?= $t['urgent_note'] ? ': ' . h($t['urgent_note']) : '' ?></span><?php endif; ?>
      <?= stage_pill($t['stage'], $isPrint, job_kind($t)) ?>
      <?php if ($isReel): ?><span class="tag reel"><?= is_story_reel($t) ? 'Story reel' : 'Reel' ?></span><?php endif; ?><?php if ($isBlog): ?><span class="tag blog">Blog</span><?php endif; ?>
      <?php if ($isPrint): ?><span class="tag print">Print<?= $t['print_specs'] ? ' · ' . h($t['print_specs']) : '' ?></span><?php endif; ?>
      <?php if ($t['stage'] === 'posted' && $t['posted_at'] && strtotime($t['posted_at']) < time() - ARCHIVE_DAYS * 86400): ?><span class="tag">Archived</span><?php endif; ?>
      <?php if ((int)$t['late_changes'] > 0): ?><span class="tag late">Changed after approval ×<?= (int)$t['late_changes'] ?></span><?php endif; ?>
      <?php if ($mine): ?><span class="tag hot">Waiting on you</span><?php endif; ?>
      <?php if ($t['platform'] && !$isBlog && !$isPrint): ?><?= platform_tags($t['platform']) ?><?php elseif ($t['platform']): ?><span class="tag"><?= h($t['platform']) ?></span><?php endif; ?>
      <?php if ($isInternal): ?><span class="tag int">Internal work</span><?php endif; ?>
      <?php if (!empty($t['campaign_id']) && ($cpn = val('SELECT name FROM campaigns WHERE id = ?', [$t['campaign_id']]))): ?><a class="tag cal-tag" href="<?= h(in_array($role, ['admin', 'manager'], true) ? url('campaign', ['id' => $t['campaign_id'], 'tab' => 'approval']) : '#') ?>"><?= icon('flag', 13) ?>Campaign · <?= h($cpn) ?></a><?php endif; ?>
      <?php if (!empty($t['calendar_item_id']) && ($ci = row('SELECT i.calendar_id, i.item_date FROM calendar_items i WHERE i.id = ?', [$t['calendar_item_id']]))): ?><a class="tag cal-tag" href="<?= h(url('calendar', ['id' => $ci['calendar_id'], 'item' => $t['calendar_item_id']])) ?>"><?= icon('calendar', 13) ?>Calendar · posts <?= h(date('j M', strtotime($ci['item_date']))) ?></a><?php endif; ?>
      <?php if (format_label($t) && !$isReel): ?><span class="tag fmt"><?= h(format_label($t)) ?></span><?php endif; ?>
    </div>
    <h1><?= h($t['title']) ?></h1>
  </div>
  <?php if (in_array($role, ['admin', 'manager'], true) && $t['stage'] !== 'posted'): ?>
  <div class="head-acts">
    <?php if (in_array($role, ['admin', 'manager'], true) && $t['stage'] !== 'posted'): if ((int)$t['on_hold']): ?>
      <form method="post"><?= csrf_field() ?><?= $act('unhold', icon('play', 16) . 'Take off hold', 'sm pri') ?></form>
    <?php else: ?>
      <details class="urgent-pop"><summary class="btn sm hold-btn"><?= icon('pause', 16) ?>Put on hold</summary>
        <form method="post" class="form pop-card"><?= csrf_field() ?>
          <p class="muted small">Tells the editor to stop work on it. The job stays paused, with no late warnings, until you take it off hold.</p>
          <div class="field"><label for="h_note">Why (optional)</label><input id="h_note" name="note" maxlength="255" placeholder="Client is sending new footage"></div>
          <div class="field"><label for="h_rem">Remind me (optional)</label><input id="h_rem" type="datetime-local" name="remind_at" min="<?= date('Y-m-d\TH:i') ?>"><small class="hint">You'll get a WhatsApp and app alert to check on it.</small></div>
          <?= $act('hold', 'Put on hold', 'pri') ?>
        </form>
      </details>
    <?php endif; endif; ?>
    <?php if ((int)$t['urgent']): ?>
      <form method="post"><?= csrf_field() ?><?= $act('not_urgent', 'Remove urgent', 'sm') ?></form>
    <?php else: ?>
      <details class="urgent-pop"><summary class="btn sm urgent-btn"><?= icon('bell', 16) ?>Mark as urgent</summary>
        <form method="post" class="form pop-card"><?= csrf_field() ?>
          <p class="muted small">Sends an alert to whoever has the job now (usually the designer) and shows a red banner in their app.</p>
          <div class="field"><label for="u_note">Why or by when (optional)</label><input id="u_note" name="note" maxlength="255" placeholder="Client needs it by 4 pm today"></div>
          <div class="field"><label for="u_due">New due date (optional)</label><input id="u_due" name="due_date" type="date" value="<?= h(date('Y-m-d')) ?>"></div>
          <?= $act('urgent', 'Mark as urgent', 'danger-solid') ?>
        </form>
      </details>
    <?php endif; ?>
  </div>
  <?php endif; ?>
  <ol class="steps" aria-label="Progress" data-task="<?= (int)$t['id'] ?>" data-step="<?= (int)$si ?>">
    <?php foreach ($stageKeys as $i => $k): ?>
      <li class="<?= $i < $si ? 'done' : ($i === $si ? 'now' : '') ?>"<?= $i === $si ? ' aria-current="step"' : '' ?>><span><?= $i + 1 ?></span><?= h($k === 'ready' ? ($isPrint ? 'Send' : 'Ready') : ($k === 'posted' ? ($isPrint ? 'Delivered' : ($isBlog ? 'Published' : 'Posted')) : ($k === 'design' && $isReel ? 'Edit' : ($k === 'design' && $isBlog ? 'Write' : STEP_NAMES[$k])))) ?></li>
    <?php endforeach; ?>
  </ol>
</header>
<?php if ((int)$t['on_hold'] && $t['stage'] !== 'posted'): ?><div class="hold-banner"><?= icon('pause', 16) ?><span><b>On hold</b><?= $t['hold_by'] ? ' · put on hold by ' . h($t['hold_by']) : '' ?><?= $t['hold_at'] ? ' ' . h(ago($t['hold_at'])) : '' ?><?= $t['hold_note'] ? ': ' . h($t['hold_note']) : '' ?>. Please don't work on it until it's taken off hold.<?php if ($t['hold_remind_at']): ?> <b class="hold-rem"><?= icon('bell', 14) ?>Reminder <?= h(nice_time($t['hold_remind_at'])) ?></b><?php endif; ?></span>
  <?php if (in_array($role, ['admin', 'manager'], true)): ?>
  <details class="urgent-pop hold-rem-pop"><summary class="btn sm"><?= icon('bell', 14) ?><?= $t['hold_remind_at'] ? 'Change reminder' : 'Set a reminder' ?></summary>
    <form method="post" class="form pop-card"><?= csrf_field() ?>
      <div class="field"><label for="hr_at">Remind me on</label><input id="hr_at" type="datetime-local" name="remind_at" min="<?= date('Y-m-d\TH:i') ?>" value="<?= $t['hold_remind_at'] ? h(date('Y-m-d\TH:i', strtotime($t['hold_remind_at']))) : '' ?>"><small class="hint">Leave empty to remove the reminder.</small></div>
      <?= $act('hold_remind', 'Save reminder', 'pri') ?>
    </form>
  </details>
  <?php endif; ?></div><?php endif; ?>
<?php $ownerTxt = $t['stage'] === 'posted' ? 'Done' : who_owns($t); $creator = $t['created_by'] ? val('SELECT name FROM users WHERE id = ?', [$t['created_by']]) : null; ?>
<dl class="facts">
  <div><dt>Brand</dt><dd><?= brand_mark((int)$t['brand_id'], $t['brand_color'], 18) ?><?= h($t['brand_name']) ?></dd></div>
  <div><dt><?= $isReel ? 'Editor' : ($isBlog ? 'Writer' : 'Designer') ?></dt><dd><?= $t['designer_name'] ? avatar($t['designer_name'], 20) . h($t['designer_name']) : '<span class="muted">Not assigned</span>' ?></dd></div>
  <div class="f-due"><dt>Due</dt><dd><span class="due <?= h($dk) ?>"><?= h($due) ?></span></dd><?= due_bar($t) ?></div>
  <div><dt>Version</dt><dd><?= (int)$t['version'] ?></dd></div>
  <div class="f-owner<?= $mine ? ' me' : '' ?>"><dt>Waiting on</dt><dd><?= $mine ? '<b>You</b>' : h($ownerTxt) ?><?= $t['stage'] !== 'posted' ? ' <span class="muted small">· ' . h(ago($t['stage_since'])) . '</span>' : '' ?></dd></div>
  <?php if ($creator): ?><div><dt>Requested by</dt><dd><?= h($creator) ?></dd></div><?php endif; ?>
</dl>

<div class="task-grid">
  <section class="card art-card" aria-label="Artwork">
    <div class="art-bar">
      <div class="tabs" role="tablist" aria-label="Versions">
        <?php foreach ($versions as $v): ?><a role="tab" aria-selected="<?= $v === $view ? 'true' : 'false' ?>" class="<?= $v === $view ? 'on' : '' ?>" href="<?= h(url('task', ['id' => $t['id'], 'v' => $v])) ?>">v<?= $v ?><?= in_array($v, $approvedVersions, true) ? ' · approved' : '' ?><?= $v === (int)$t['version'] ? ' · latest' : '' ?></a><?php endforeach; ?>
      </div>
      <?php if ($files): ?><span class="muted small">Uploaded by <?= h($files[0]['uploader'] ?? 'someone') ?> · <?= h(ago($files[0]['created_at'])) ?></span><?php endif; ?>
      <?php $finP = row("SELECT p.drive_folder_id, p.label FROM task_files f JOIN finals_periods p ON p.id = f.final_period_id WHERE f.task_id = ? AND f.kind = 'art' AND f.version = ? AND p.drive_folder_id IS NOT NULL LIMIT 1", [$t['id'], $t['version']]);
      if ($finP): ?><a class="drive-link" href="<?= h(drive_folder_link($finP['drive_folder_id'])) ?>" target="_blank" rel="noopener" title="The approved file was moved to the brand's Finals folder"><?= icon('folder', 16) ?>Final file in Drive</a>
      <?php elseif ($t['drive_folder_id']): ?><a class="drive-link" href="<?= h(drive_folder_link($t['drive_folder_id'])) ?>" target="_blank" rel="noopener"><?= icon('folder', 16) ?>Open in Google Drive</a><?php endif; ?>
    </div>
    <?php if ($isBlog):
      $blogText = $canUpload ? (string)$t['blog_body'] : (string)(val('SELECT body FROM blog_versions WHERE task_id = ? AND version = ?', [$t['id'], $view]) ?? ($view === (int)$t['version'] ? $t['blog_body'] : '')); ?>
      <div class="blog-box">
        <?php if ($canUpload): ?>
          <form method="post" class="form blog-edit"><?= csrf_field() ?>
            <label for="blogBody" class="lbl">Blog text for version <?= (int)$t['version'] ?></label>
            <textarea id="blogBody" name="blog_body" rows="20" placeholder="Title, intro, headings and body. Leave a blank line between paragraphs."><?= h($blogText) ?></textarea>
            <div class="actions"><span class="muted small grow" id="blogWords"></span><?= $act('save_blog', 'Save draft', '') ?></div>
          </form>
        <?php elseif (trim($blogText) !== ''): ?>
          <div class="blog-head"><span class="muted small"><?= str_word_count($blogText) ?> words · version <?= $view ?></span><button type="button" class="btn sm" data-copy-from="#blogText"><?= icon('copy', 14) ?>Copy text</button></div>
          <article class="blog-text" id="blogText"><?= nl2br(h($blogText)) ?></article>
        <?php else: ?>
          <div class="art-empty">No blog text for this version yet</div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <div class="art"<?= $isBlog && !$files ? ' hidden' : '' ?>>
      <?php if (!$files && $isBlog): ?>
      <?php elseif (!$files): ?>
        <div class="art-empty"><?= ($isReel ? 'No video' : 'No artwork') . ($view === (int)$t['version'] && $t['stage'] === 'design' ? ' for version ' . $view . ' yet' : ' for this version') ?></div>
      <?php elseif (is_carousel($t) && count($files) > 1):
        $canMove = $canUpload && $t['stage'] === 'design';
        echo slider_html($files, $fileUrl, function ($f, $i, $n) use ($canMove, $t, $u) {
            $o = '<div class="slide-tools"><span class="slide-no">Slide ' . ($i + 1) . '</span>';
            if ($canMove) {
                $form = fn($dir, $lbl, $dis) => '<form method="post">' . csrf_field() . '<input type="hidden" name="file_id" value="' . (int)$f['id'] . '"><input type="hidden" name="dir" value="' . $dir . '"><button class="btn sm" name="do" value="move_slide"' . ($dis ? ' disabled' : '') . ' aria-label="Move slide ' . ($i + 1) . ' ' . ($dir === 'up' ? 'earlier' : 'later') . '">' . $lbl . '</button></form>';
                $o .= $form('up', '&#8592; Earlier', $i === 0) . $form('down', 'Later &#8594;', $i === $n - 1);
            }
            if (can_delete_file($f, $t, $u)) $o .= '<form method="post">' . csrf_field() . '<input type="hidden" name="file_id" value="' . (int)$f['id'] . '"><button class="btn sm danger-light" name="do" value="delete_file" data-confirm="Remove slide ' . ($i + 1) . ' (' . h($f['name']) . ')? It goes to the Google Drive bin.">' . icon('trash', 14) . 'Remove</button></form>';
            return $o . '</div>';
        }); ?>
        <p class="muted small slide-names"><?= count($files) ?> slides<?= (int)$t['slide_count'] ? ' (brief asks for ' . (int)$t['slide_count'] . ')' : '' ?> · <?php foreach ($files as $i => $f): ?><a href="<?= h(drive_file_link($f['drive_file_id'])) ?>" target="_blank" rel="noopener"><?= $i + 1 ?>. <?= h($f['name']) ?></a><?= $i < count($files) - 1 ? ' · ' : '' ?><?php endforeach; ?></p>
      <?php else: $opts = has_options($t) && count($files) > 1; foreach ($files as $fi => $f): $m = (string)$f['mime']; ?>
        <figure<?= $opts ? ' class="opt-fig"' : '' ?>>
          <?php if ($opts): $pickers = array_filter($approvals ?? [], fn($a) => (int)($a['chosen_file'] ?? 0) === (int)$f['id']); ?><div class="opt-tag"><?= option_letter($fi) ?><?php if ($pickers): ?> <span class="opt-chosen"><?= icon('ok', 13) ?>Chosen by <?= h(implode(', ', array_column($pickers, 'approver_name'))) ?></span><?php endif; ?></div><?php endif; ?>
          <?php if (str_starts_with($m, 'image/')): ?><img src="<?= h($fileUrl($f)) ?>" alt="<?= h($f['name']) ?>" loading="lazy">
          <?php elseif (str_starts_with($m, 'video/')): ?><video src="<?= h($fileUrl($f)) ?>" controls preload="metadata"></video>
          <?php else: ?><a class="file-chip" href="<?= h($fileUrl($f)) ?>" target="_blank" rel="noopener"><?= icon('clip') ?><?= h($f['name']) ?></a><?php endif; ?>
          <figcaption><a href="<?= h(drive_file_link($f['drive_file_id'])) ?>" target="_blank" rel="noopener"><?= h($f['name']) ?></a><?php if ($f['size']): ?> · <?= number_format($f['size'] / 1048576, 1) ?> MB<?php endif; ?><?php if (can_delete_file($f, $t, $u)): ?><form method="post" class="del-form inline"><?= csrf_field() ?><input type="hidden" name="file_id" value="<?= (int)$f['id'] ?>"><button class="btn sm danger-light" name="do" value="delete_file" data-confirm="Remove <?= h($f['name']) ?>? It goes to the Google Drive bin."><?= icon('trash', 14) ?>Remove</button></form><?php endif; ?></figcaption>
        </figure>
      <?php endforeach; endif; ?>
    </div>
    <?php if (!$isBlog && !is_carousel($t) && count($files) > 1 && $view === (int)$t['version'] && (in_array($role, ['admin', 'manager'], true) || does_the_work($t, $u))): $isOpt = has_options($t); ?>
      <form method="post" class="opt-toggle<?= $isOpt ? ' on' : '' ?>"><?= csrf_field() ?><input type="hidden" name="on" value="<?= $isOpt ? 0 : 1 ?>">
        <span><b><?= $isOpt ? 'These are options' : 'Are these options for one post?' ?></b><small class="muted"><?= $isOpt ? 'The client picks one when approving.' : 'Mark them as Option A, B, C… so the client picks one.' ?></small></span>
        <button class="btn sm" name="do" value="art_options"><?= $isOpt ? 'They\'re all one post' : 'Mark as options' ?></button>
      </form>
    <?php endif; ?>
    <?php if (!empty($t['auto_submit_at']) && $t['stage'] === 'design'): $left = max(0, strtotime($t['auto_submit_at']) - time()); ?>
      <form method="post" class="auto-sub"><?= csrf_field() ?><span><?= icon('bell', 15) ?>Submits for review automatically <b data-auto-left="<?= $left ?>">in <?= ceil($left / 60) ?> min</b>.</span>
        <?php if (in_array($role, ['admin', 'manager'], true) || does_the_work($t, $u)): ?><button class="link small" name="do" value="auto_submit_off">Don't submit automatically</button><?php endif; ?></form>
    <?php endif; ?>
    <?php if ($canUpload): ?>
      <div class="uploader" data-uploader data-task="<?= (int)$t['id'] ?>">
        <?php if (!drive_connected()): ?>
          <p class="flash err">Google Drive isn't connected yet<?= $role === 'admin' ? ': connect it in <a href="' . h(url('settings', ['tab' => 'integrations'])) . '">Settings</a>' : '. Ask your account lead to connect it' ?>.</p>
        <?php else: ?>
          <label class="drop" for="upfile"><?= icon('upload', 20) ?><span><?= $isBlog ? 'Add images or the document (optional)' : ($isReel ? (is_story_reel($t) ? 'Upload the edited story' : 'Upload the edited reel') : (is_carousel($t) ? 'Upload all the carousel slides' : 'Upload artwork')) ?><?= $isBlog ? '' : ' for version ' . (int)$t['version'] ?></span><small><?= $isBlog ? 'Featured image, photos for the post, or a Word/PDF version.' : '' ?><?= $isBlog ? '' : ($isReel ? (is_story_reel($t) ? 'MP4 or MOV, 9:16. Large videos go straight to Google Drive.' : 'MP4 or MOV, plus a cover image if you have one. Large videos go straight to Google Drive.') : (is_carousel($t) ? 'Pick all slides at once, in order (name them 01, 02, 03…). You can change the order after.' : 'Images, video or PDF. Saved to Google Drive.')) ?></small></label>
          <input id="upfile" type="file" multiple accept="<?= $isBlog ? 'image/*,application/pdf,.doc,.docx,.txt,.md' : 'image/*,video/*,application/pdf' ?>" class="sr">
          <div class="up-list" aria-live="polite"></div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <?php $canExtra = !$isBlog && in_array($t['stage'], ['client', 'ready', 'posted'], true) && $view === (int)$t['version'] && (in_array($role, ['admin', 'manager'], true) || does_the_work($t, $u)) && drive_connected(); ?>
    <?php if ($canExtra): ?>
      <details class="extra-up"<?= get('add') ? ' open' : '' ?>>
        <summary class="btn sm"><?= icon('plus', 15) ?>Add more files to this version</summary>
        <div class="uploader extra-box" data-uploader data-task="<?= (int)$t['id'] ?>" data-kind="extra">
          <?php if ($t['stage'] === 'client'): ?>
            <p class="muted small">They're added to version <?= (int)$t['version'] ?> and show on the client's existing link. Anyone who already approved is asked to check again.</p>
            <input type="hidden" name="extra_mode" value="approval">
          <?php else: ?>
            <fieldset class="field extra-mode"><legend class="sr">Do the new files need the client's approval?</legend>
              <?php if ($t['stage'] === 'ready'): ?><label class="check"><input type="radio" name="extra_mode" value="approval" checked> Send them to the client for approval (same link, back to Client review)</label><?php endif; ?>
              <label class="check"><input type="radio" name="extra_mode" value="none"<?= $t['stage'] === 'posted' ? ' checked' : '' ?>> No approval needed (e.g. other sizes of the approved design)</label>
            </fieldset>
          <?php endif; ?>
          <label class="drop" for="extrafile"><?= icon('upload', 20) ?><span><b>Choose files</b> or drop them here</span><small>Images, videos or PDFs.</small></label>
          <input id="extrafile" type="file" multiple accept="image/*,video/*,application/pdf" class="sr">
          <div class="up-list" aria-live="polite"></div>
        </div>
      </details>
    <?php endif; ?>
    <?php if ($isPrint && (in_array($t['stage'], ['printfile', 'ready', 'posted'], true) || $prints)): ?>
    <div class="refs print-box">
      <div class="refs-head"><h2>Print files</h2><?php if ($t['print_folder_id']): ?><a class="small" href="<?= h(drive_folder_link($t['print_folder_id'])) ?>" target="_blank" rel="noopener">Open Print folder in Drive</a><?php endif; ?></div>
      <?php if ($prints): ?>
        <ul class="ref-list">
          <?php foreach ($prints as $f): ?>
            <li><a href="<?= h($fileUrl($f)) ?>" target="_blank" rel="noopener" class="ref-item"><span class="ref-ic pdf">PDF</span>
              <span class="ref-name"><?= h($f['name']) ?><small><?= $f['size'] ? number_format($f['size'] / 1048576, 1) . ' MB · ' : '' ?><?= h($f['uploader'] ?? '') ?> · <?= h(ago($f['created_at'])) ?></small></span></a><?= $del($f) ?></li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?><p class="muted small">No print file yet. The designer uploads it after the client approves.</p><?php endif; ?>
      <?php if ($t['stage'] === 'printfile' && does_the_work($t, $u) && drive_connected()): ?>
        <div class="uploader" data-uploader data-task="<?= (int)$t['id'] ?>" data-kind="print">
          <label class="drop small-drop" for="printfile"><?= icon('upload', 18) ?><span>Upload print-ready PDF</span><small>PDF preferred. AI, EPS, TIFF or ZIP also accepted. Saved to the Print folder in Drive.</small></label>
          <input id="printfile" type="file" multiple accept="application/pdf,.pdf,.ai,.eps,.tif,.tiff,.zip,.psd,.indd" class="sr">
          <div class="up-list" aria-live="polite"></div>
        </div>
      <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php if ($verNotes): $curView = (int)(get('v') ?: $t['version']); ?>
    <div class="refs ver-notes">
      <div class="refs-head"><h2><?= !$noteVer ? 'Notes' : ($noteVer === $curView ? 'Changes asked on v' . $noteVer : 'Changes to make in v' . $curView) ?></h2><span class="muted small"><?= $noteVer && $noteVer !== $curView ? 'Asked on v' . $noteVer : count($verNotes) . ' note' . (count($verNotes) === 1 ? '' : 's') ?></span></div>
      <ul class="notes"><?php foreach ($verNotes as $n): ?><li><?php if (!$n['file_id'] || !in_array($n['text'], ['Voice note', 'Marked-up design'], true)): ?><p><?= nl2br(h($n['text'])) ?></p><?php endif; ?><?= $voice($n['file_id']) ?><small><?= h($n['actor']) ?> · <?= h(nice_time($n['created_at'])) ?></small></li><?php endforeach; ?></ul>
    </div>
    <?php endif; ?>
    <div class="refs">
      <div class="refs-head"><h2>Reference links</h2><span class="muted small">Footage and large files</span></div>
      <?php if ($links): ?>
        <ul class="link-list">
          <?php foreach ($links as $l): ?>
            <li>
              <a class="ref-item" href="<?= h($l['url']) ?>" target="_blank" rel="noopener noreferrer"><span class="ref-ic"><?= icon('link', 18) ?></span>
                <span class="ref-name"><?= h($l['label'] ?: link_source($l['url'])) ?><small><?= h(link_source($l['url'])) ?> · <?= h($l['adder'] ?? '') ?> · <?= h(ago($l['created_at'])) ?></small></span></a>
              <?php if ($role === 'admin' || $role === 'manager' || (int)$l['added_by'] === (int)$u['id']): ?>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="link_id" value="<?= (int)$l['id'] ?>"><button class="icon-btn rm" name="do" value="remove_link" aria-label="Remove link <?= h($l['label'] ?: '') ?>" data-confirm="Remove this link?">&times;</button></form>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?><p class="muted small">No links yet.</p><?php endif; ?>
      <form method="post" class="link-add"><?= csrf_field() ?>
        <label for="nl_url" class="sr">Link</label><input id="nl_url" name="link_url[]" type="text" inputmode="url" autocomplete="off" placeholder="Paste a footage or file link" required>
        <label for="nl_label" class="sr">What it is</label><input id="nl_label" name="link_label[]" placeholder="What is it?">
        <button class="btn" name="do" value="add_link">Add link</button>
      </form>
    </div>
    <div class="refs">
      <div class="refs-head"><h2>Reference files</h2><?php if ($t['ref_folder_id']): ?><a class="small" href="<?= h(drive_folder_link($t['ref_folder_id'])) ?>" target="_blank" rel="noopener">Open folder in Drive</a><?php endif; ?></div>
      <?php if ($refs): ?>
        <ul class="ref-list">
          <?php foreach ($refs as $f): $img = str_starts_with((string)$f['mime'], 'image/'); ?>
            <li><a href="<?= h($fileUrl($f)) ?>" target="_blank" rel="noopener" class="ref-item">
              <?php if ($img): ?><img src="<?= h($fileUrl($f)) ?>" alt="" loading="lazy"><?php else: ?><span class="ref-ic"><?= icon('clip', 18) ?></span><?php endif; ?>
              <span class="ref-name"><?= h($f['name']) ?><small><?= $f['size'] ? number_format($f['size'] / 1048576, 1) . ' MB · ' : '' ?><?= h($f['uploader'] ?? '') ?></small></span></a><?= $del($f) ?></li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?><p class="muted small">No reference files yet.</p><?php endif; ?>
      <?php if ($role !== 'client' && drive_connected()): ?>
        <div class="uploader" data-uploader data-task="<?= (int)$t['id'] ?>" data-kind="ref">
          <label class="drop small-drop" for="reffile"><?= icon('clip', 18) ?><span>Add reference files</span><small>Any file type</small></label>
          <input id="reffile" type="file" multiple class="sr">
          <div class="up-list" aria-live="polite"></div>
        </div>
      <?php endif; ?>
    </div>
    <div class="cap">
      <h2>Caption</h2>
      <p><?= $t['caption'] ? nl2br(h($t['caption'])) : '<span class="muted">No caption yet</span>' ?></p>
    </div>
  </section>

  <aside class="task-side">
    <?php // ---- The action for whoever is up next ----
    $panel = '';
    ob_start();
    if ($t['stage'] === 'request' && in_array($role, ['admin', 'manager'], true)): ?>
      <h2>Next step</h2><p class="muted small">Send it to the account lead to approve the brief.</p>
      <div class="actions"><?= $act('to_brief', 'Send for brief approval') ?><?php if ($role === 'admin'): ?><?php endif; ?></div>
      <?php if ($role === 'admin'): ?><p class="muted small">Or approve it straight away:</p>
        <div class="field"><label for="designer_id">Designer</label><select id="designer_id" name="designer_id"><?php foreach ($designers as $d): ?><option value="<?= $d['id'] ?>" <?= (int)$t['designer_id'] === (int)$d['id'] ? 'selected' : '' ?>><?= h(person_option_label($d)) ?></option><?php endforeach; ?></select></div>
        <div class="actions"><?= $act('approve_brief', 'Approve brief, send to designer', '') ?></div>
      <?php endif;
    elseif ($t['stage'] === 'brief' && $role === 'admin'): ?>
      <h2>Approve the brief</h2><p class="muted small">The designer gets it on WhatsApp straight away.</p>
      <div class="field"><label for="designer_id">Designer</label><select id="designer_id" name="designer_id"><?php foreach ($designers as $d): ?><option value="<?= $d['id'] ?>" <?= (int)$t['designer_id'] === (int)$d['id'] ? 'selected' : '' ?>><?= h(person_option_label($d)) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="note">Note for the designer (or what the brief needs)</label><textarea id="note" name="note" rows="3"></textarea></div>
      <div class="actions"><?= $act('approve_brief', icon('ok') . 'Approve brief') ?><?= $act('brief_back', 'Send back', '') ?></div>
    <?php elseif ($t['stage'] === 'design' && does_the_work($t, $u)): ?>
      <h2>Submit for review</h2><p class="muted small"><?= $isBlog ? 'Write the blog on the left. Your latest text is sent with this.' : 'Upload the ' . ($isReel ? 'edited video' : 'artwork') . ' on the left first.' ?></p>
      <?php if ($isBlog): ?><input type="hidden" name="blog_body" data-blog-copy><?php endif; ?>
      <?php if (is_carousel($t)): $nUp = count(current_files($t)); ?>
        <p class="small"><b><?= $nUp ?> slide<?= $nUp === 1 ? '' : 's' ?> uploaded</b><?= (int)$t['slide_count'] ? ' · brief asks for ' . (int)$t['slide_count'] : '' ?>. A carousel needs at least 2.</p>
        <?php if ((int)$t['slide_count'] && $nUp !== (int)$t['slide_count']): ?><label class="check"><input type="checkbox" name="confirm_slides" value="1"> Slide count is right (<?= $nUp ?>, not <?= (int)$t['slide_count'] ?>)</label><?php endif; ?>
      <?php endif; ?>
      <div class="field"><label for="note">Note for the reviewer (optional)</label><textarea id="note" name="note" rows="2"></textarea></div>
      <div class="actions"><?= $act('submit', 'Submit version ' . (int)$t['version'], 'pri', current_files($t) || $isBlog ? '' : ' disabled title="Upload artwork first"') ?></div>
    <?php elseif ($t['stage'] === 'review' && can_review($t, $u) && $isInternal): ?>
      <h2>Your review</h2><p class="muted small">Internal work: no client approval. Approving makes it final<?= $isPrint ? ' and asks the designer for the print file' : '' ?>.</p>
      <div class="field"><label for="note">Note (needed for changes)</label><textarea id="note" name="note" rows="2" placeholder="What should change?"></textarea></div>
      <?= shot_picker() ?>
      <div class="actions"><?= $act('approve_internal', icon('ok') . 'Approve, it\'s final', 'pri') ?><?= $act('request_changes', 'Request changes', '') ?></div>
    <?php elseif ($t['stage'] === 'review' && can_review($t, $u)): ?>
      <h2>Your review</h2><p class="muted small">Approving creates the client links.</p>
      <?php if ($approvers): ?>
        <fieldset class="field"><legend>Who needs to approve</legend>
          <?php foreach ($approvers as $a): ?><label class="check"><input type="checkbox" name="approvers[]" value="<?= $a['id'] ?>" checked> <?= h($a['name']) ?><?= $a['title'] ? ' <span class="muted">(' . h($a['title']) . ')</span>' : '' ?></label><?php endforeach; ?>
        </fieldset>
        <fieldset class="field"><legend>Approval rule</legend>
          <label class="check"><input type="radio" name="rule" value="any" <?= task_rule($t) === 'any' ? 'checked' : '' ?>> Any one approval is enough</label>
          <label class="check"><input type="radio" name="rule" value="all" <?= task_rule($t) === 'all' ? 'checked' : '' ?>> Everyone must approve</label>
          <label class="check"><input type="radio" name="rule" value="main" <?= task_rule($t) === 'main' ? 'checked' : '' ?> data-rule-main> One person approves, the others only comment</label>
          <div class="field main-pick" data-main-pick<?= task_rule($t) === 'main' ? '' : ' hidden' ?>>
            <label for="main_approver">Who gives the final approval</label>
            <select id="main_approver" name="main_approver"><?php foreach ($approvers as $a): ?><option value="<?= $a['id'] ?>"><?= h($a['name']) ?><?= $a['title'] ? ' (' . h($a['title']) . ')' : '' ?></option><?php endforeach; ?></select>
            <p class="muted small">The others get a link to comment. You also get a comment link you can send to anyone else (they type their name). Comments come to the team and show to the person approving.</p>
          </div>
        </fieldset>
        <div class="field"><label for="caption">Caption the client will see</label><textarea id="caption" name="caption" rows="3"><?= h($t['caption']) ?></textarea></div>
        <?php if (wa_enabled()): ?><label class="check"><input type="checkbox" name="send_wa" value="1" checked> Send the links to them on WhatsApp</label><?php endif; ?>
      <?php else: ?>
        <p class="flash err">This brand has no client approvers yet. <a href="<?= h(url('settings', ['tab' => 'brands', 'edit' => $t['brand_id']])) ?>">Add them in Settings</a>.</p>
      <?php endif; ?>
      <div class="field"><label for="note">Note for the designer (needed for changes)</label><textarea id="note" name="note" rows="2" placeholder="What should change?"></textarea></div>
      <?= shot_picker() ?>
      <div class="actions"><?= $act('approve_internal', icon('ok') . 'Approve, send to client', 'pri', $approvers ? '' : ' disabled') ?><?= $act('request_changes', 'Request changes', '') ?></div>
    <?php elseif ($t['stage'] === 'printfile' && does_the_work($t, $u)): ?>
      <h2>Print file</h2><p class="muted small">The client approved version <?= (int)$t['version'] ?>. Upload the print-ready file on the left, then confirm:</p>
      <?php if ($t['print_specs']): ?><p class="quote small"><b>Print specs:</b> <?= h($t['print_specs']) ?></p><?php endif; ?>
      <fieldset class="field checklist"><legend>Print checklist</legend>
        <?php foreach (['cmyk' => 'Colours are CMYK', 'bleed' => '3 mm bleed added', 'marks' => 'Crop marks included', 'fonts' => 'Fonts outlined or embedded', 'size' => 'Correct final size and resolution (300 dpi)'] as $k => $lab): ?>
          <label class="check"><input type="checkbox" name="check[]" value="<?= $k ?>"> <?= h($lab) ?></label>
        <?php endforeach; ?>
      </fieldset>
      <div class="field"><label for="note">Note (optional)</label><textarea id="note" name="note" rows="2"></textarea></div>
      <div class="actions"><?= $act('submit_print', icon('ok') . 'Submit print file', 'pri', $prints ? '' : ' disabled title="Upload the print file first"') ?></div>
    <?php elseif ($t['stage'] === 'ready' && $isPrint && in_array($role, ['admin', 'manager'], true)): ?>
      <?php if ($isInternal): ?><h2>Print file ready</h2><p class="muted small">Internal work: check the print file on the left, then mark it final.</p>
      <?php else: ?><h2>Send print file to client</h2><p class="muted small">Creates a download link for the client with the print file (and its Google Drive link).</p><?php endif; ?>
      <div class="field"><label for="note">Note (optional, or what's wrong if sending back)</label><textarea id="note" name="note" rows="2"></textarea></div>
      <div class="actions"><?= $act('deliver', $isInternal ? icon('ok') . 'Mark as final' : icon('link') . 'Send print file to client') ?><?= $act('print_back', 'Back to designer', '') ?></div>
    <?php elseif ($t['stage'] === 'ready' && in_array($role, ['admin', 'manager'], true)): ?>
      <?php if ($isBlog): ?>
      <h2>Publish it</h2><p class="muted small"><?= $isInternal ? 'Approved.' : 'Client approved.' ?> Copy the text on the left into the website, then mark it published.</p>
      <div class="field"><label for="note">Link to the live post (optional)</label><input id="note" name="note" placeholder="https://thedifferencedigital.com/blog/..."></div>
      <div class="actions"><?= $act('posted', icon('ok') . 'Mark as published') ?></div>
      <?php elseif ($smLive): ?>
      <h2>Scheduled</h2>
      <p class="pz-when"><?= icon('calendar', 18) ?><b><?= h(date('D j M Y, g:i a', strtotime($smLive[0]['scheduled_for']))) ?></b></p>
      <ul class="sm-list small"><?php foreach ($smLive as $sp): ?><li><b><?= social_target_name($sp['target']) ?></b> · <?= $sp['status'] === 'processing' ? 'getting it ready…' : 'waiting' ?><?= $sp['error'] ? ' <span class="err-t">(retrying: ' . h(mb_strimwidth((string)$sp['error'], 0, 80, '…')) . ')</span>' : '' ?></li><?php endforeach; ?></ul>
      <p class="muted small">It moves to Posted by itself once it's live.</p>
      <?php if (array_filter($smLive, fn($x) => $x['status'] === 'scheduled')): ?><div class="actions"><?= $act('sm_cancel', 'Cancel schedule', 'danger', ' data-confirm="Cancel this scheduled post? It won\'t be posted."') ?></div><?php endif; ?>
      <?php elseif ($smPage): $vid = (bool)array_filter(current_files($t), fn($f) => str_starts_with((string)$f['mime'], 'video/')); $smFail = array_filter($smAll, fn($x) => $x['status'] === 'failed' && $x['media']); ?>
      <?php if ($smFail): ?><div class="flash err small">Not posted: <?= h(implode('; ', array_map(fn($x) => social_target_name($x['target']) . ': ' . $x['error'], $smFail))) ?><div class="actions"><?= $act('sm_retry', 'Try again now', '') ?></div></div><?php endif; ?>
      <h2>Schedule the post</h2><p class="muted small"><?= $isInternal ? 'Approved.' : 'Client approved.' ?> Pick when it goes out. It posts by itself and moves to Posted.</p>
      <div class="field"><label for="sm_when">Date and time (Sri Lanka time)</label><input id="sm_when" type="datetime-local" name="sm_when" min="<?= h(date('Y-m-d\TH:i', time() + 120)) ?>"></div>
      <fieldset class="field"><legend>Post to</legend>
        <?php if ($smPage['fb']): ?><label class="check"><input type="checkbox" name="sm_to[]" value="fb" checked> Facebook <span class="muted"><?= h($smPage['fb']['name']) ?></span></label><?php endif; ?>
        <?php if ($smPage['ig']): ?><label class="check"><input type="checkbox" name="sm_to[]" value="ig" checked> Instagram <span class="muted">@<?= h($smPage['ig']['username']) ?></span><?= $vid ? ' <span class="muted small">(as a Reel)</span>' : '' ?></label>
        <?php elseif ($smPage['fb']): ?><p class="muted small">No Instagram account is connected for this brand.</p><?php endif; ?>
        <?php if ($smPage['tt']): $tta = $smPage['tt']; try { $tci = tt_creator_info($tta); $tce = null; } catch (Throwable $e) { $tci = []; $tce = $e->getMessage(); } ?>
          <label class="check"><input type="checkbox" name="sm_to[]" value="tt" id="ttOn"> TikTok <span class="muted"><?= h(tt_label($tta)) ?></span></label>
          <div class="tt-box" id="ttBox" hidden>
            <?php if ($tce): ?><p class="err-t small"><?= h($tce) ?></p><?php endif; ?>
            <p class="small">Posting to <b><?= h((string)($tci['creator_nickname'] ?? $tta['display_name'])) ?></b> on TikTok<?= $vid ? '' : ' as a photo post' ?>.</p>
            <div class="field"><label for="ttPriv">Who can see it</label><select id="ttPriv" name="tt[privacy]"><option value="">Choose…</option><?php foreach ((array)($tci['privacy_level_options'] ?? []) as $po): ?><option value="<?= h($po) ?>"><?= h(TT_PRIVACY[$po] ?? $po) ?></option><?php endforeach; ?></select></div>
            <fieldset class="field"><legend>Allow</legend>
              <label class="check"><input type="checkbox" name="tt[comments]" value="1"<?= !empty($tci['comment_disabled']) ? ' disabled' : '' ?>> Comments</label>
              <?php if ($vid): ?><label class="check"><input type="checkbox" name="tt[duet]" value="1"<?= !empty($tci['duet_disabled']) ? ' disabled' : '' ?>> Duet</label>
              <label class="check"><input type="checkbox" name="tt[stitch]" value="1"<?= !empty($tci['stitch_disabled']) ? ' disabled' : '' ?>> Stitch</label><?php endif; ?></fieldset>
            <label class="check"><input type="checkbox" name="tt[disclose]" value="1" id="ttDisc"> Disclose commercial content</label>
            <div id="ttDiscBox" hidden class="tt-sub">
              <label class="check"><input type="checkbox" name="tt[your_brand]" value="1" id="ttYours"> Your brand <span class="muted small">(labelled "Promotional content")</span></label>
              <label class="check"><input type="checkbox" name="tt[branded]" value="1" id="ttBranded"> Branded content <span class="muted small">(labelled "Paid partnership"; can't be "Only me")</span></label></div>
            <p class="muted small" id="ttDecl">By posting, you agree to TikTok's <a href="https://www.tiktok.com/legal/page/global/music-usage-confirmation/en" target="_blank" rel="noopener">Music Usage Confirmation</a>.</p>
            <p class="muted small">TikTok can take a few minutes to process the post after it goes out.</p>
          </div>
        <?php endif; ?>
      </fieldset>
      <div class="field"><label for="sm_caption">Caption</label><textarea id="sm_caption" name="sm_caption" rows="4"><?= h((string)$t['caption']) ?></textarea></div>
      <div class="actions"><?= $act('sm_schedule', icon('calendar') . 'Schedule post', 'pri', ' data-busy="Preparing the files…"') ?></div>
      <?php if (empty($smT['tt'])): ?><p class="muted small">TikTok: post it by hand for now (no TikTok account linked to this brand).</p><?php endif; ?>
      <details class="small pz-manual"><summary>Posting it yourself instead?</summary>
        <div class="field"><label for="note">Where or when (optional)</label><input id="note" name="note" placeholder="Instagram + Facebook, 6 pm"></div>
        <div class="actions"><?= $act('posted', icon('ok') . 'Mark as posted', '') ?></div></details>
      <?php elseif ($t['pz_post_id'] && in_array($t['pz_status'], ['scheduled', 'publishing'], true)): $tg = json_decode((string)$t['pz_targets'], true) ?: []; ?>
      <h2>Scheduled with PostZen</h2>
      <p class="pz-when"><?= icon('calendar', 18) ?><b><?= h(date('D j M Y, g:i a', strtotime($t['pz_scheduled_for']))) ?></b></p>
      <p class="small">On <?= h(implode(', ', array_map(fn($a) => pz_platform_label($a['platform']) . ($a['name'] ? ' (' . $a['name'] . ')' : ''), $tg))) ?>. It moves to Posted by itself once PostZen confirms.</p>
      <?php if ($t['pz_status'] === 'publishing'): ?><p class="muted small">Posting now…</p><div class="actions"><?= $act('pz_check', 'Check now', '') ?></div>
      <?php else: ?><div class="actions"><?= $act('pz_cancel', 'Cancel schedule', 'danger', ' data-confirm="Cancel this scheduled post? It won\'t be posted."') ?></div><?php endif; ?>
      <?php else: $pzAcc = pz_on() ? pz_brand_accounts((int)$t['brand_id']) : []; ?>
      <?php if ($t['pz_status'] === 'failed' || $t['pz_status'] === 'partial'): ?><p class="flash err small">PostZen <?= $t['pz_status'] === 'partial' ? 'posted to some platforms but not all' : 'could not post it' ?>: <?= h((string)$t['pz_error']) ?></p><?php endif; ?>
      <?php if ($pzAcc): $vid = (bool)array_filter(current_files($t), fn($f) => str_starts_with((string)$f['mime'], 'video/')); ?>
      <h2>Schedule with PostZen</h2><p class="muted small"><?= $isInternal ? 'Approved.' : 'Client approved.' ?> Pick when to post it. PostZen posts it then, and it moves to Posted.</p>
      <div class="field"><label for="pz_when">Date and time (Sri Lanka time)</label><input id="pz_when" type="datetime-local" name="pz_when" min="<?= h(date('Y-m-d\TH:i', time() + 180)) ?>"></div>
      <fieldset class="field"><legend>Post to</legend>
        <?php foreach ($pzAcc as $a): $skip = in_array($a['platform'], ['tiktok', 'youtube'], true) && !$vid; ?>
          <label class="check"><input type="checkbox" name="pz_acc[]" value="<?= h($a['id']) ?>"<?= $skip ? '' : ' checked' ?>> <?= h(pz_platform_label($a['platform'])) ?><?= $a['name'] ? ' <span class="muted">' . h($a['name']) . '</span>' : '' ?><?= $skip ? ' <span class="muted small">(videos only)</span>' : '' ?></label>
        <?php endforeach; ?></fieldset>
      <div class="field"><label for="pz_caption">Caption</label><textarea id="pz_caption" name="pz_caption" rows="4"><?= h((string)$t['caption']) ?></textarea></div>
      <div class="actions"><?= $act('pz_schedule', icon('calendar') . 'Schedule post', 'pri', ' data-busy="Uploading to PostZen…"') ?></div>
      <details class="small pz-manual"><summary>Posting it yourself instead?</summary>
        <div class="field"><label for="note">Where or when (optional)</label><input id="note" name="note" placeholder="Instagram + Facebook, 6 pm"></div>
        <div class="actions"><?= $act('posted', icon('ok') . 'Mark as posted', '') ?></div></details>
      <?php else: ?>
      <h2>Post it</h2><p class="muted small"><?= $isInternal ? 'Approved.' : 'Client approved.' ?> Schedule or publish, then mark it posted.<?= pz_on() && $role === 'admin' ? ' To schedule with PostZen, pick this brand\'s accounts in <a href="' . h(url('settings', ['tab' => 'brands', 'edit' => $t['brand_id']])) . '">brand settings</a>.' : '' ?></p>
      <div class="field"><label for="note">Where or when (optional)</label><input id="note" name="note" placeholder="Instagram + Facebook, 6 pm"></div>
      <div class="actions"><?= $act('posted', icon('ok') . 'Mark as posted') ?></div>
      <?php endif; ?>
      <?php endif; ?>
    <?php endif;
    $panel = trim((string)ob_get_clean());
    if ($panel): ?>
      <form method="post" class="card action-card" enctype="multipart/form-data"><?= csrf_field() ?><?= $panel ?></form>
    <?php endif; ?>
    <?php $smDone = array_filter($smAll, fn($x) => $x['status'] === 'published' || ($x['status'] === 'failed' && $t['stage'] === 'posted')); if ($smDone): ?>
      <section class="card pz-live"><h2>Posted</h2>
        <?php foreach ($smDone as $x): ?><p class="small"><b><?= social_target_name($x['target']) ?>:</b> <?php if ($x['status'] === 'published'): ?><?= h(date('j M, g:i a', strtotime((string)$x['published_at']))) ?><?php if ($x['permalink']): ?> · <a href="<?= h($x['permalink']) ?>" target="_blank" rel="noopener">Open the post</a><?php endif; ?><?php else: ?><span class="err-t">not posted: <?= h((string)$x['error']) ?></span><?php endif; ?></p><?php endforeach; ?>
      </section>
    <?php endif; ?>
    <?php if ($t['pz_links'] || ($t['stage'] === 'posted' && $t['pz_error'])): ?>
      <section class="card pz-live"><h2>Posted by PostZen</h2>
        <?php foreach (array_filter(explode("\n", (string)$t['pz_links'])) as $ln): [$pl, $lu] = array_pad(explode(': ', $ln, 2), 2, ''); ?>
          <p class="small"><b><?= h($pl) ?>:</b> <?php if (preg_match('#^https?://#', $lu)): ?><a href="<?= h($lu) ?>" target="_blank" rel="noopener">Open the post</a><?php endif; ?></p>
        <?php endforeach; ?>
        <?php if ($t['pz_error']): ?><p class="small err-t">Not posted: <?= h((string)$t['pz_error']) ?></p><?php endif; ?>
      </section>
    <?php endif; ?>
    <?php $undo = in_array($role, ['admin', 'manager'], true) ? undo_info($t) : null; if ($undo): $uLabel = stage_label((string)$undo['from_stage'], $isPrint, $isBlog ? 'blog' : ($isReel ? 'reel' : false)); ?>
      <section class="card pc undo-card">
        <details class="fold"><summary><span><h2>Changes asked by mistake?</h2>
          <span class="muted small"><?= h($undo['by']) ?> asked for changes <?= h(ago($undo['at'])) ?>. You can undo it.</span></span></summary>
          <?php if ($undo['blocked'] !== ''): ?>
            <p class="small err-t"><?= h($undo['blocked']) ?></p>
          <?php else: ?>
            <p class="small">This puts the job back to <b><?= h($uLabel) ?></b> as version <?= (int)$undo['from_version'] ?>, the way it was before.</p>
            <ul class="small undo-list">
              <?php if ((int)$undo['to_version'] !== (int)$undo['from_version']): ?><li>The designer is told there are no changes to do.</li><?php endif; ?>
              <?php if ($undo['from_stage'] === 'client'): ?><li>The client links work again, so the client can approve on the same link.</li><?php endif; ?>
              <?php if (!empty($undo['social'])): ?><li>Posts that were stopped are scheduled again if their time hasn't passed.</li><?php endif; ?>
              <?php if (!empty($undo['had_pz'])): ?><li>The PostZen post was removed, so you'll need to schedule it again.</li><?php endif; ?>
              <li>The change notes stay in the activity, marked as undone.</li>
            </ul>
            <form method="post" class="actions"><?= csrf_field() ?><?= $act('undo_changes', icon('back') . 'Undo the change request', '', ' data-confirm="Undo the change request and put it back to version ' . (int)$undo['from_version'] . '?"') ?></form>
          <?php endif; ?>
        </details>
      </section>
    <?php endif; ?>
    <?php if (!$panel && $t['stage'] !== 'posted'): ?>
      <div class="card wait-card"><span class="wait-ico" aria-hidden="true"><?= icon('event', 18) ?></span><div><b>Waiting on <?= h(who_owns($t)) ?></b><span class="muted small">In this step <?= h(ago($t['stage_since'])) ?>. Nothing for you to do right now.</span></div></div>
    <?php endif; ?>

    <?php $prShare = $isPrint && $role !== 'designer' ? row("SELECT id FROM file_shares WHERE task_id = ? AND kind = 'send'", [$t['id']]) : null;
    if ($prShare && in_array($t['stage'], ['posted'], true)): $ps = share_get((int)$prShare['id']); $pc = share_code($ps); $pl = share_link($ps);
      $pwa = 'https://wa.me/' . ($ps['recipient_phone'] ? (wa_phone((string)$ps['recipient_phone']) ?? '') : '') . '?text=' . rawurlencode(($ps['recipient_name'] ? 'Hi ' . $ps['recipient_name'] . ', ' : 'Hi, ') . 'the print-ready file for "' . $t['title'] . '" is here: ' . $pl . ($pc ? "\nAccess code: $pc" : '')); ?>
      <section class="card pc sh-send">
        <div class="pc-head"><div class="grow"><h2>Client download link</h2><p class="muted small"><?= $ps['downloads'] ? 'Downloaded ' . (int)$ps['downloads'] . ' time' . ((int)$ps['downloads'] === 1 ? '' : 's') : ($ps['opened_at'] ? 'Opened ' . h(ago($ps['opened_at'])) . ', not downloaded yet' : 'Not opened yet') ?></p></div></div>
        <div class="pc-sec">
          <div class="link-row"><input readonly value="<?= h($pl) ?>" aria-label="Client download link"><button type="button" class="btn sm" data-copy="<?= h($pl) ?>"><?= icon('link', 14) ?>Copy</button></div>
          <?php if ($pc): ?><div class="sh-codebox"><span>Access code</span><b><?= h(substr($pc, 0, 3) . ' ' . substr($pc, 3)) ?></b><button type="button" class="btn sm" data-copy="<?= h($pc) ?>">Copy</button></div><?php endif; ?>
          <a class="btn wa" target="_blank" rel="noopener" href="<?= h($pwa) ?>">Send on WhatsApp<?= $pc ? ' (with the code)' : '' ?></a>
          <p class="muted small"><a href="<?= h(url('files', ['id' => $ps['id']])) ?>">Manage this link</a> (close it, add days, new code).</p>
        </div>
      </section>
    <?php elseif ($isPrint && $t['stage'] === 'posted' && $t['delivery_token'] && $role !== 'designer'): $dl = delivery_link($t['delivery_token']); $wa = 'https://wa.me/?text=' . rawurlencode("Hi, the print-ready file for \"{$t['title']}\" is here: $dl"); ?>
      <section class="card">
        <h2>Client download link</h2>
        <p class="muted small"><?= $t['delivery_opened_at'] ? 'Opened by the client ' . h(nice_time($t['delivery_opened_at'])) : 'Not opened yet' ?></p>
        <div class="link-row"><input readonly value="<?= h($dl) ?>" aria-label="Client download link"><button type="button" class="btn sm" data-copy="<?= h($dl) ?>"><?= icon('link', 14) ?>Copy</button><a class="btn sm wa" href="<?= h($wa) ?>" target="_blank" rel="noopener">WhatsApp</a></div>
      </section>
    <?php endif; ?>

    <?php if ($late):
      $flag = array_values(array_filter(rows("SELECT * FROM approvals WHERE task_id = ? AND version = ? AND status = 'approved' AND note_handled = 0 AND ((comment IS NOT NULL AND comment <> '' AND comment NOT LIKE 'via %') OR voice_file_id IS NOT NULL)", [$t['id'], $t['version']])));
      $pre = $flag ? trim(implode("\n", array_filter(array_column($flag, 'comment')))) : ''; ?>
      <section class="card <?= $flag ? 'flag-card' : '' ?>">
        <?php if ($flag): ?>
          <h2>The client approved, but also left a note</h2>
          <?php foreach ($flag as $fa): ?>
            <div class="quote small"><b><?= h($fa['approver_name']) ?>:</b> <?= h($fa['comment'] ?: 'Voice note') ?></div><?= $voice($fa['voice_file_id']) ?>
          <?php endforeach; ?>
          <p class="muted small">If this is a change, send it back to the designer. If not, mark it as checked.</p>
          <form method="post" class="actions"><?= csrf_field() ?><?= $act('note_ok', 'No change needed', '') ?></form>
        <?php else: ?>
          <details class="fold"><summary><span><h2><?= $role === 'admin' ? 'Send back to designer' : 'Client wants changes?' ?></h2>
          <span class="muted small">For changes the client asks for after approving, e.g. in WhatsApp.</span></span></summary>
        <?php endif; ?>
        <form method="post" class="form" enctype="multipart/form-data"><?= csrf_field() ?>
          <div class="field"><label for="lc_who">Who asked</label><input id="lc_who" name="who" value="<?= h($flag ? $flag[0]['approver_name'] : '') ?>" placeholder="Dilini, PIC marketing"></div>
          <div class="field"><label for="lc_note">What needs to change</label><textarea id="lc_note" name="note" rows="3"><?= h($pre) ?></textarea></div>
          <?= shot_picker() ?>
          <?php if ($role === 'admin'): ?>
            <div class="field"><label for="lc_designer">Designer</label><select id="lc_designer" name="designer_id"><?php foreach ($designers as $d): ?><option value="<?= $d['id'] ?>" <?= (int)$t['designer_id'] === (int)$d['id'] ? 'selected' : '' ?>><?= h(person_option_label($d)) ?></option><?php endforeach; ?></select></div>
          <?php endif; ?>
          <p class="muted small">This becomes version <?= (int)$t['version'] + 1 ?><?= $role === 'admin' ? ' and goes straight to the designer.' : ' and comes to the account lead first.' ?></p>
          <?= $act('late_change', $role === 'admin' ? icon('back') . 'Send back to designer' : 'Log the change') ?>
        </form>
        <?php if (!$flag): ?></details><?php endif; ?>
      </section>
    <?php endif; ?>

    <?php if ($approvals): $rule = task_rule($t); $commentLinks = array_values(array_filter($approvals, fn($a) => ($a['role'] ?? 'approve') === 'comment')); $approvals = array_values(array_filter($approvals, fn($a) => ($a['role'] ?? 'approve') === 'approve')); $main = array_filter($approvals, fn($a) => !$a['forwarded_from']); $yes = count(array_filter($main, fn($a) => $a['status'] === 'approved')); $open = array_filter($main, fn($a) => $a['status'] !== 'closed'); $names = array_column($approvals, 'approver_name', 'id'); ?>
      <section class="card">
        <h2>Client approval · v<?= (int)$t['version'] ?></h2>
        <p class="muted small"><?= $rule === 'all' ? 'Everyone must approve' : ($rule === 'main' ? h((string)(array_values($main)[0]['approver_name'] ?? 'One person')) . ' approves, others comment' : 'Any one approval is enough') ?> · <?= $yes ?> of <?= $rule === 'all' ? count($open) : 1 ?> approved</p>
        <?php $pendMain = array_filter($main, fn($a) => $a['status'] === 'pending');
        if ($pendMain && $t['stage'] === 'client' && $role !== 'designer'):
          $gl = approval_link((string)group_token($t)); $unsent = array_filter($pendMain, fn($a) => !$a['sent_at']); $sentRow = $unsent ? null : array_values(array_filter($main, fn($a) => $a['sent_at']))[0] ?? null;
          $gwa = 'https://wa.me/?text=' . rawurlencode("Hi, please review \"{$t['title']}\" (version {$t['version']}). Tap the link, pick your name, then approve or request changes: $gl"); ?>
          <div class="group-link">
            <span class="lbl">One link for the client's group</span>
            <div class="sent-line small <?= $unsent ? 'not-sent' : 'is-sent' ?>" data-sent-line="group">
              <?php if (!$unsent && $sentRow): ?><?= icon('ok', 14) ?>Sent<?= $sentRow['sent_by'] ? ' by ' . h((string)val('SELECT name FROM users WHERE id = ?', [$sentRow['sent_by']])) : '' ?> <?= h(nice_time($sentRow['sent_at'])) ?> · <?= h(gap_text($sentRow['created_at'], $sentRow['sent_at'])) ?> after approval<?= ['whatsapp' => ' · WhatsApp', 'copy' => ' · link copied', 'auto' => ' · sent automatically', 'manual' => '', 'opened' => ' · client opened it'][(string)$sentRow['sent_via']] ?? '' ?>
              <?php else: ?><b>Not sent to the client yet</b> · approved <?= h(ago(min(array_column($pendMain, 'created_at')))) ?><?php endif; ?>
            </div>
            <div class="link-row"><input readonly value="<?= h($gl) ?>" aria-label="Group approval link"><button type="button" class="btn sm" data-copy="<?= h($gl) ?>" data-link-sent="group" data-task="<?= (int)$t['id'] ?>" data-via="copy"><?= icon('link', 14) ?>Copy</button><a class="btn sm wa" href="<?= h($gwa) ?>" target="_blank" rel="noopener" data-link-sent="group" data-task="<?= (int)$t['id'] ?>" data-via="whatsapp">WhatsApp</a>
              <?php if ($unsent && in_array($role, ['admin', 'manager'], true)): ?><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="approval_id" value="group"><?= $act('link_sent', 'Mark as sent', 'sm') ?></form><?php endif; ?></div>
            <p class="muted small">Each person taps the link, picks their name, then approves or asks for changes.</p>
            <details class="small per-person"><summary class="link">Separate link for each person</summary>
              <?php foreach ($pendMain as $a): $pl = approval_link($a['token']); ?><div class="pp-row"><span><?= h($a['approver_name']) ?></span><div class="link-row"><input readonly value="<?= h($pl) ?>" aria-label="Link for <?= h($a['approver_name']) ?>"><button type="button" class="btn sm" data-copy="<?= h($pl) ?>"><?= icon('link', 14) ?>Copy</button></div></div><?php endforeach; ?>
            </details>
          </div>
        <?php endif; ?>
        <?php if (in_array($role, ['admin', 'manager'], true)): $vl = view_link(view_token($t)); ?>
          <div class="group-link view-link">
            <span class="lbl">Link just to watch</span>
            <div class="link-row"><input readonly value="<?= h($vl) ?>" aria-label="Watch-only link"><button type="button" class="btn sm" data-copy="<?= h($vl) ?>"><?= icon('link', 14) ?>Copy</button><a class="btn sm wa" href="<?= h('https://wa.me/?text=' . rawurlencode('Have a look at "' . $t['title'] . '": ' . $vl)) ?>" target="_blank" rel="noopener">WhatsApp</a></div>
            <p class="muted small">For anyone who only needs to see it. They can't approve or comment, and it always shows the latest version.</p>
            <form method="post" class="inline-form"><?= csrf_field() ?><button class="link small" name="do" value="view_link_new" onclick="return confirm('Make a new link? The old one will stop working.')">Stop the old link and make a new one</button></form>
          </div>
        <?php endif; ?>
        <ul class="appr-list">
          <?php foreach ($approvals as $a): $link = approval_link($a['token']); $wa = 'https://wa.me/' . (wa_phone($a['approver_phone']) ?? '') . '?text=' . rawurlencode("Hi {$a['approver_name']}, please review \"{$t['title']}\" (version {$a['version']}) and approve or request changes here: $link"); ?>
            <li>
              <div class="ap-row<?= $a['forwarded_from'] ? ' fwd' : '' ?>"><?= avatar($a['approver_name'], 30) ?><div class="grow"><b><?= h($a['approver_name']) ?></b><?= $a['forwarded_from'] ? ' <span class="muted small">· sent by ' . h($names[$a['forwarded_from']] ?? 'client') . '</span>' : '' ?>
                <div class="small st-<?= h($a['status']) ?>"><?= h(['pending' => $a['opened_at'] ? 'Opened ' . ago($a['opened_at']) . ', no reply yet' : 'Waiting', 'approved' => 'Approved ' . nice_time($a['responded_at']) . (($ch = chosen_option_label($a, $files)) !== '' ? ' · chose ' . $ch : ''), 'changes' => 'Asked for changes ' . nice_time($a['responded_at']), 'closed' => 'Not needed any more'][$a['status']]) ?></div></div></div>
              <?php if ($a['comment']): ?><p class="quote small"><?= h($a['comment']) ?></p><?php endif; ?>
              <?= $voice($a['voice_file_id']) ?>
              <?php if ($a['forwarded_from'] && $a['status'] === 'pending' && $role !== 'designer'): ?>
                <div class="link-row"><input readonly value="<?= h($link) ?>" aria-label="Approval link for <?= h($a['approver_name']) ?>"><button type="button" class="btn sm" data-copy="<?= h($link) ?>"><?= icon('link', 14) ?>Copy</button></div>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
        <?php if ($commentLinks): ?>
          <div class="comment-links">
            <span class="lbl"><?= icon('chat', 15) ?>Comments only</span>
            <?php foreach ($commentLinks as $c): $cl = approval_link($c['token']); $open1 = $c['status'] === 'pending' && $t['stage'] === 'client'; ?>
              <div class="cm-row"><div class="cm-top"><?= avatar($c['approver_id'] === null ? '+' : $c['approver_name'], 26) ?><b><?= h($c['approver_id'] === null ? 'Anyone you send it to' : $c['approver_name']) ?></b>
                <span class="muted small"><?= $c['responded_at'] ? 'Commented ' . h(ago($c['responded_at'])) : ($c['opened_at'] ? 'Opened, no comment yet' : 'No comment yet') ?></span></div>
                <?php if ($c['comment']): ?><p class="quote small"><?= nl2br(h((string)$c['comment'])) ?></p><?php endif; ?>
                <?php if ($open1 && $role !== 'designer'): ?><div class="link-row"><input readonly value="<?= h($cl) ?>" aria-label="Comment link for <?= h($c['approver_name']) ?>"><button type="button" class="btn sm" data-copy="<?= h($cl) ?>"><?= icon('link', 14) ?>Copy</button>
                  <a class="btn sm wa" target="_blank" rel="noopener" href="<?= h('https://wa.me/' . (wa_phone($c['approver_phone']) ?? '') . '?text=' . rawurlencode(($c['approver_id'] === null ? 'Hi' : 'Hi ' . $c['approver_name']) . ', can you take a look at "' . $t['title'] . '" and leave your comments here: ' . $cl)) ?>">WhatsApp</a></div><?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <?php if ($t['stage'] === 'client' && in_array($role, ['admin', 'manager'], true)): ?>
          <form method="post" class="actions"><?= csrf_field() ?>
            <?php if (wa_enabled()): ?><?= $act('remind', 'Send reminder', '') ?><?php endif; ?>
            <details class="inline"><summary class="btn">Client approved elsewhere</summary>
              <div class="field"><label for="who">Who approved, and where</label><input id="who" name="who" placeholder="Dilini, in the WhatsApp group"></div>
              <?= $act('manual_approve', 'Mark as approved') ?></details>
          </form>
          <?php $anySent = (bool)array_filter($main, fn($a) => $a['status'] === 'pending' && $a['sent_at']); ?>
          <details class="pull-back"<?= !$anySent ? '' : '' ?>><summary class="btn"><?= icon('back', 16) ?>Take it back for changes</summary>
            <form method="post" class="form" enctype="multipart/form-data"><?= csrf_field() ?>
              <p class="muted small"><?= $anySent ? '<b>The link was already sent.</b> It will stop working and tell the client the design is being updated.' : 'The client link hasn\'t been sent yet, so the client won\'t see anything.' ?></p>
              <div class="field"><label for="pb_note">What needs to change</label><textarea id="pb_note" name="note" rows="2" placeholder="Wrong price on slide 3"></textarea></div>
              <?= shot_picker() ?>
              <?php if (can_review($t, $u)): ?>
                <fieldset class="field"><legend>Send it back to</legend>
                  <label class="check"><input type="radio" name="to" value="designer" checked> The designer (new version)</label>
                  <label class="check"><input type="radio" name="to" value="review"> Internal review (same version, e.g. to fix the caption)</label>
                </fieldset>
                <?php if ($role === 'admin'): ?><div class="field"><label for="pb_designer">Designer</label><select id="pb_designer" name="designer_id"><?php foreach ($designers as $d): ?><option value="<?= $d['id'] ?>" <?= (int)$t['designer_id'] === (int)$d['id'] ? 'selected' : '' ?>><?= h(person_option_label($d)) ?></option><?php endforeach; ?></select></div><?php endif; ?>
              <?php endif; ?>
              <?= $act('pull_back', 'Take it back', 'danger', $anySent ? ' data-confirm="The client already has the link. Take it back anyway?"' : '') ?>
            </form>
          </details>
        <?php endif; ?>
      </section>
    <?php endif; ?>


    <section class="card brief-card"><h2>Brief</h2>
      <p><?= $t['brief'] ? nl2br(h($t['brief'])) : '<span class="muted">No brief written</span>' ?></p>
      <?php $pl = (!$isBlog && !$isPrint) ? platform_list($t['platform']) : []; if ($pl): ?>
        <div class="sizes"><span class="lbl">Sizes needed</span><ul><?php foreach ($pl as $p): ?><li><b><?= h($p) ?></b><?= platform_size($p) ? ' · ' . h(platform_size($p)) : '' ?></li><?php endforeach; ?></ul></div>
      <?php endif; ?>
      <p class="muted small">Designer: <b><?= h($t['designer_name'] ?: 'not assigned') ?></b></p>
      <?php if (in_array($role, ['admin', 'manager'], true)): ?>
        <details><summary class="link">Edit details</summary>
          <form method="post" class="form"><?= csrf_field() ?>
            <div class="field"><label for="e_title">Title</label><input id="e_title" name="title" value="<?= h($t['title']) ?>" maxlength="200"></div>
            <div class="field"><label for="e_brief">Brief</label><textarea id="e_brief" name="brief" rows="4" data-paste-task="<?= (int)$t['id'] ?>"><?= h($t['brief']) ?></textarea><p class="muted small paste-hint">You can paste text or images here. Pasted images are added to Reference files.</p><div class="up-list paste-list" aria-live="polite"></div></div>
            <div class="field"><label for="e_caption">Caption</label><textarea id="e_caption" name="caption" rows="3"><?= h($t['caption']) ?></textarea></div>
            <div class="field"><span class="lbl">Platforms</span><?= platform_picker((string)$t['platform'], 'epf') ?></div>
            <div class="grid2">
              <div class="field"><label for="e_due">Due date</label><input id="e_due" type="date" name="due_date" value="<?= h($t['due_date']) ?>"></div></div>
            <?php $kind = $isBlog ? 'blog' : ($isReel ? (is_story_reel($t) ? 'story' : 'reel') : ($isPrint ? 'print' : (is_carousel($t) ? 'carousel' : 'static'))); ?>
            <div class="grid2"><div class="field"><label for="e_kind">Type</label><select id="e_kind" name="kind">
              <?php foreach (['static' => 'Static post (social media)', 'carousel' => 'Carousel (social media)', 'print' => 'Print', 'reel' => 'Reel (feed)', 'story' => 'Story reel', 'blog' => 'Blog'] as $k => $v): ?><option value="<?= $k ?>" <?= $kind === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
              <div class="field"><label for="e_slides">Slides (carousel)</label><input id="e_slides" name="slide_count" type="number" min="2" max="20" value="<?= (int)$t['slide_count'] ?: '' ?>"></div></div>
            <div class="field"><label for="e_specs">Print specs</label><input id="e_specs" name="print_specs" maxlength="255" placeholder="A4, 300 gsm matte, 500 pcs" value="<?= h($t['print_specs']) ?>"></div>
            <div class="field"><label for="e_designer">Designer</label><select id="e_designer" name="designer_id"><option value="">Not assigned</option><?php foreach ($designers as $d): ?><option value="<?= $d['id'] ?>" <?= (int)$t['designer_id'] === (int)$d['id'] ? 'selected' : '' ?>><?= h(person_option_label($d)) ?></option><?php endforeach; ?></select></div>
            <div class="actions"><?= $act('edit', 'Save details') ?></div>
          </form>
          <?php if ($role === 'admin'): ?>
            <form method="post" class="actions danger-zone"><?= csrf_field() ?>
              <?php if (in_array($t['stage'], ['client', 'ready', 'posted'], true)): ?><?= $act('reopen', 'Reopen for a new version', '') ?><?php endif; ?>
            </form>
          <?php endif; ?>
        </details>
      <?php endif; ?>
    </section>

    <section class="card qa" id="questions">
      <h2>Questions<?php $open = count(array_filter($questions, fn($x) => !$x['answered_at'])); if ($open): ?> <span class="tag hot"><?= $open ?> waiting</span><?php endif; ?></h2>
      <?php foreach ($questions as $x): $mineToAnswer = !$x['answered_at'] && (int)$x['asked_by'] !== (int)$u['id'] && ((int)$x['ask_to'] === (int)$u['id'] || in_array($role, ['admin', 'manager'], true)); ?>
        <div class="qa-item<?= !$x['answered_at'] ? ' open' : '' ?>">
          <div class="qa-q"><?= avatar($x['asker'], 26) ?><div><b><?= h($x['asker']) ?></b> <span class="muted small">asked <?= h($x['target'] ?? '') ?> · <?= h(nice_time($x['asked_at'])) ?></span><p><?= nl2br(h($x['question'])) ?></p></div></div>
          <?php if ($x['answered_at']): ?>
            <div class="qa-a"><?= avatar($x['answerer'] ?? '?', 26) ?><div><b><?= h($x['answerer'] ?? '') ?></b> <span class="muted small"><?= h(nice_time($x['answered_at'])) ?></span><p><?= nl2br(h($x['answer'])) ?></p></div></div>
          <?php elseif ($mineToAnswer): ?>
            <form method="post" class="qa-reply"><?= csrf_field() ?><input type="hidden" name="qid" value="<?= (int)$x['id'] ?>">
              <label class="sr" for="ans<?= (int)$x['id'] ?>">Your answer</label><textarea id="ans<?= (int)$x['id'] ?>" name="note" rows="2" placeholder="Type your answer" required></textarea><?= $act('answer', 'Send answer') ?></form>
          <?php else: ?><p class="muted small qa-wait">Waiting for an answer</p><?php endif; ?>
        </div>
      <?php endforeach; ?>
      <form method="post" class="qa-ask"><?= csrf_field() ?>
        <label for="ask_q" class="lbl"><?= $questions ? 'Ask another question' : 'Need clarity? Ask a question' ?></label>
        <textarea id="ask_q" name="note" rows="2" placeholder="e.g. Which logo version should I use?" required></textarea>
        <div class="qa-row"><label class="sr" for="ask_to">Ask</label>
          <select id="ask_to" name="ask_to"><?php foreach ($staff as $s): ?><option value="<?= $s['id'] ?>" <?= (int)$askTo === (int)$s['id'] ? 'selected' : '' ?>>Ask <?= h($s['name']) ?><?= (int)$t['created_by'] === (int)$s['id'] ? ' (created this job)' : '' ?></option><?php endforeach; ?></select>
          <?= $act('ask', 'Send question') ?></div>
      </form>
    </section>



    <section class="card"><h2>Activity</h2>
      <form method="post" class="comment"><?= csrf_field() ?><label for="c_note" class="sr">Add a comment</label><input id="c_note" name="note" placeholder="Add a comment for the team"><?= $act('comment', 'Post', '') ?></form>
      <ol class="activity">
        <?php foreach ($events as $e): ?>
          <li><?= avatar($e['actor'], 28) ?><div><div><b><?= h($e['actor']) ?></b> <?= $e['kind'] === 'note' ? ($e['file_id'] && $e['text'] === 'Voice note' ? '<span class="muted">sent a voice note</span>' : ($e['file_id'] && $e['text'] === 'Marked-up design' ? '<span class="muted">drew on the design</span>' : '<span class="muted">wrote:</span> ' . h($e['text']))) . (!empty($e['undone']) ? ' <span class="tag undone-tag">undone</span>' : '') : h($e['text']) ?></div><?= $voice($e['file_id']) ?><small><?= h(nice_time($e['created_at'])) ?></small></div></li>
        <?php endforeach; ?>
      </ol>
    </section>
    <?php if (in_array($role, ['admin', 'manager'], true)): ?>
    <section class="card more-card"><h2>Delete</h2>
    <?php if (in_array($role, ['admin', 'manager'], true)): $early = in_array($t['stage'], ['request', 'brief'], true); ?>
      <form method="post" class="del-request more-del"><?= csrf_field() ?><span class="muted small"><?= $early ? 'Wrong request or duplicate?' : 'Not needed any more?' ?></span><?= $act('delete', icon('trash', 16) . 'Delete job', 'danger', ' data-confirm="Delete &quot;' . h($t['title']) . '&quot;? This can\'t be undone.' . ($early ? '' : ' It\'s already ' . h(strtolower(stage_label($t['stage'], $isPrint, job_kind($t)))) . ($t['designer_name'] ? ' and ' . h($t['designer_name']) . ' will be told to stop' : '') . '.') . ' Files already in Google Drive stay there."') ?></form>
    <?php endif; ?>
    </section>
    <?php endif; ?>
  </aside>
</div>
<?php page_end();
