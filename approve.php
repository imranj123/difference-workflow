<?php
declare(strict_types=1);
// Public client approval page. Anyone holding the link can approve or ask for changes on this one version.
require __DIR__ . '/lib/bootstrap.php';

$voiceBlock = <<<'HTML'
    <div class="voice" id="voice">
      <span class="lbl">Or send a voice note</span>
      <div class="vrow" id="vIdle"><button type="button" class="btn rec" id="vStart"><span class="rec-dot" aria-hidden="true"></span>Record voice note</button></div>
      <div class="vrow" id="vRec" hidden><span class="rec-dot live" aria-hidden="true"></span><span class="vtime" id="vTime" aria-live="off">0:00</span><span class="muted small grow">Recording…</span><button type="button" class="btn" id="vStop">Stop</button></div>
      <div class="vrow" id="vDone" hidden><audio id="vPlay" controls></audio><button type="button" class="link" id="vDel">Delete</button></div>
      <p class="muted small" id="vHelp">Tap Record and speak, then Stop. You can listen before sending.</p>
      <label class="vfile" id="vFileWrap"><span>No microphone here? Choose an audio file or record one</span><input type="file" name="voice" id="vFile" accept="audio/*" capture></label>
    </div>
HTML;
$tok = preg_replace('/[^a-z0-9]/', '', (string)($_GET['t'] ?? ''));
$a = $tok !== '' ? row('SELECT * FROM approvals WHERE token = ?', [$tok]) : null;
// A shared group link: the person picks their name, then approves or asks for changes as themselves.
if (!$a && $tok !== '' && ($grp = rows('SELECT * FROM approvals WHERE group_token = ? AND forwarded_from IS NULL ORDER BY approver_name', [$tok]))) {
    $gt = task_get((int)$grp[0]['task_id']);
    if ($gt) {
        q("UPDATE approvals SET sent_at = NOW(), sent_via = 'opened' WHERE group_token = ? AND forwarded_from IS NULL AND sent_at IS NULL", [$tok]);
        header('X-Robots-Tag: noindex'); header('Referrer-Policy: no-referrer');
        $rule = task_rule($gt);
        $old = (int)$grp[0]['version'] !== (int)$gt['version'] || !array_filter($grp, fn($x) => $x['status'] !== 'closed');
        // Only one person on the link: skip the name picker
        if (count($grp) === 1 && !$old) { $pl = approval_link($grp[0]['token']); header('Location: ' . $pl . (str_contains($pl, '?') ? '&' : '?') . 'g=' . $tok); exit; }
        ?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?= h($gt['title']) ?> · Approval · <?= h(cfg('agency')) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= h(asset('app.css')) ?>"></head>
<body class="client-page">
<header class="cl-head"><img class="mark" src="<?= h(rtrim((string)cfg('app_url'), '/') . '/assets/logo-128.png') ?>" alt=""><div><b><?= h(cfg('agency')) ?></b><small>Approval request · no sign-in needed</small></div></header>
<main class="cl-main">
  <div class="cl-meta"><?= brand_mark((int)$gt['brand_id'], $gt['brand_color'], 28) ?><?= h($gt['brand_name']) ?> · Version <?= (int)$grp[0]['version'] ?></div>
  <h1 class="cl-title"><?= h($gt['title']) ?></h1>
  <?php if ($old): ?>
    <div class="card center"><?php if ($gt['stage'] === 'client'): ?><h2>There's a newer version</h2><p class="muted">This link was for an older version. The team will share the new one.</p><?php else: ?><h2>We're updating this one</h2><p class="muted">The team is making a few changes. You'll get a new link to approve shortly.</p><?php endif; ?></div>
  <?php else: ?>
  <div class="card who-pick">
    <h2>Who's reviewing?</h2>
    <p class="muted small">Tap your name to see the design and approve it or ask for changes. <?= count($grp) > 1 ? ($rule === 'all' ? 'Everyone listed needs to approve.' : 'One approval is enough.') : '' ?></p>
    <ul>
      <?php foreach ($grp as $p): $st = $p['status']; ?>
        <li><a class="who-btn" href="<?php $pl = approval_link($p['token']); ?><?= h($pl . (str_contains($pl, '?') ? '&' : '?') . 'g=' . $tok) ?>"><?= avatar($p['approver_name'], 36) ?><span class="grow"><b><?= h($p['approver_name']) ?></b><small class="st-<?= h($st) ?>"><?= h(['pending' => 'Not answered yet', 'approved' => 'Approved', 'changes' => 'Asked for changes', 'closed' => 'Not needed any more'][$st]) ?></small></span><span aria-hidden="true">&#8250;</span></a></li>
      <?php endforeach; ?>
    </ul>
  </div>
  <?php endif; ?>
</main></body></html>
<?php
        exit;
    }
}
$t = $a ? task_get((int)$a['task_id']) : null;
$state = 'open';
$err = '';
if (!$a || !$t) $state = 'missing';

// Can this person still ask for changes after approving? (until a newer version exists)
$canLate = $state === 'open' && ($a['role'] ?? 'approve') === 'approve' && in_array($t['stage'], ['ready', 'printfile', 'posted'], true) && (int)$a['version'] === (int)$t['version']
    && ($a['status'] === 'approved' || ($a['status'] === 'closed' && (bool)val("SELECT id FROM approvals WHERE task_id = ? AND version = ? AND status = 'approved'", [$t['id'], $a['version']])));

if ($canLate && is_post() && post('decision') === 'late') {
    check_csrf();
    $comment = mb_substr(post('comment'), 0, 2000);
    $hasVoice = isset($_FILES['voice']) && ($_FILES['voice']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $who = mb_substr(post('name'), 0, 120) ?: $a['approver_name'];
    $hasMark = !empty($_FILES['markup']['name'][0] ?? null);
    if ($comment === '' && !$hasVoice && !$hasMark) $err = 'Please type what to change, record a voice note, or draw on the design.';
    else {
        try {
            $voiceId = $hasVoice ? store_voice($t, $a, $_FILES['voice'], $who) : null;
            $markIds = $hasMark ? store_markups($t, $a, $who) : [];
            $pb = late_change($t, null, $who, $comment, $voiceId, false, $markIds);
            redirect(approval_link($tok) . (str_contains(approval_link($tok), '?') ? '&' : '?') . 'late=' . ($pb['stopped'] ? '2' : ($pb['live'] ? '3' : '1')));
        } catch (Throwable $e) {
            error_log('[workflow late] ' . $e->getMessage());
            $err = $e instanceof RuntimeException ? $e->getMessage() : 'Something went wrong. Please try again.';
        }
    }
}

$fw = null;
if ($state === 'open' && is_post() && post('decision') === 'forward') {
    check_csrf();
    if ($a['status'] === 'pending' && $t['stage'] === 'client' && (int)$a['version'] === (int)$t['version']) {
        try { $fw = forward_approval($a, $t, mb_substr(post('fw_name'), 0, 120), post('fw_phone'), mb_substr(post('name'), 0, 120) ?: $a['approver_name']); }
        catch (RuntimeException $e) { $err = $e->getMessage(); }
    }
}

// Comment-only link: leave a comment (as often as you like). The main person approves.
$isComment = $a && ($a['role'] ?? 'approve') === 'comment';
if ($state === 'open' && $isComment && is_post() && post('decision') === 'comment') {
    check_csrf();
    $comment = mb_substr(post('comment'), 0, 2000);
    $hasVoice = isset($_FILES['voice']) && ($_FILES['voice']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $hasMark = !empty($_FILES['markup']['name'][0] ?? null);
    $who = mb_substr(post('name'), 0, 120);
    if ($a['approver_id'] === null && $who === '') $err = 'Please type your name, so the team knows who commented.';
    elseif ($comment === '' && !$hasVoice && !$hasMark) $err = 'Type a comment, record a voice note, or draw on the design.';
    else {
        try {
            $who = $who ?: $a['approver_name'];
            $voiceId = $hasVoice ? store_voice($t, $a, $_FILES['voice'], $who) : null;
            $markIds = $hasMark ? store_markups($t, $a, $who) : [];
            comment_on_approval($a, $comment, $who, $voiceId, $markIds);
            redirect(approval_link($tok) . (str_contains(approval_link($tok), '?') ? '&' : '?') . 'commented=1');
        } catch (Throwable $e) {
            error_log('[workflow comment] ' . $e->getMessage());
            $err = $e instanceof RuntimeException ? $e->getMessage() : 'Something went wrong. Please try again.';
        }
    }
}
if ($state === 'open' && !$isComment && is_post() && !in_array(post('decision'), ['late', 'forward', 'comment'], true)) {
    check_csrf();
    $decision = post('decision') === 'approve' ? 'approve' : 'changes';
    $comment = mb_substr(post('comment'), 0, 2000);
    $hasVoice = isset($_FILES['voice']) && ($_FILES['voice']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $who = mb_substr(post('name'), 0, 120) ?: $a['approver_name'];
    $hasMark = !empty($_FILES['markup']['name'][0] ?? null);
    if ($decision === 'changes' && $comment === '' && !$hasVoice && !$hasMark) $err = 'Please type what to change, record a voice note, or draw on the design.';
    elseif ($decision === 'approve' && ($comment !== '' || $hasVoice || $hasMark)) { $err = 'You added changes. To send them, tap Send changes. To approve as it is, clear the changes first.'; $_POST['decision'] = 'changes'; }
    elseif ($a['status'] === 'pending' && $t['stage'] === 'client' && (int)$a['version'] === (int)$t['version']) {
        try {
            $voiceId = $hasVoice ? store_voice($t, $a, $_FILES['voice'], $who) : null;
            $markIds = $hasMark ? store_markups($t, $a, $who) : [];
            $pick = 0;
            if ($decision === 'approve' && has_options($t)) {
                $pick = (int)post('option');
                if (!$pick || !val("SELECT id FROM task_files WHERE id = ? AND task_id = ? AND version = ? AND kind = 'art'", [$pick, $t['id'], $a['version']])) throw new RuntimeException('Please pick the option you want to go with.');
            }
            respond_approval($a, $decision, $comment, $who, $voiceId, $markIds);
            if ($pick) {
                q('UPDATE approvals SET chosen_file = ? WHERE id = ?', [$pick, $a['id']]);
                $fl = rows("SELECT id FROM task_files WHERE task_id = ? AND version = ? AND kind = 'art' ORDER BY COALESCE(sort, id), id", [$t['id'], $a['version']]);
                log_event((int)$t['id'], null, 'chose ' . chosen_option_label(['chosen_file' => $pick], $fl), 'log', $who);
            }
            redirect(approval_link($tok));
        } catch (Throwable $e) {
            error_log('[workflow voice] ' . $e->getMessage());
            $err = $e instanceof RuntimeException ? $e->getMessage() : 'Something went wrong. Please try again.';
        }
    } else redirect(approval_link($tok));
}
if ($state === 'open') {
    if ($a['opened_at'] === null) q('UPDATE approvals SET opened_at = NOW() WHERE id = ?', [$a['id']]);
    if (!$a['sent_at'] && !$a['forwarded_from']) q("UPDATE approvals SET sent_at = NOW(), sent_via = 'opened' WHERE id = ? AND sent_at IS NULL", [$a['id']]);
    $a = row('SELECT * FROM approvals WHERE id = ?', [$a['id']]);
    if ($a['status'] !== 'pending' || $t['stage'] !== 'client' || (int)$a['version'] !== (int)$t['version']) $state = 'answered';
}
$r = '';
if ($state === 'answered') $r = $a['status'] === 'approved' ? ($t['stage'] === 'client' && (int)$t['version'] === (int)$a['version'] ? 'partial' : 'done') : ($a['status'] === 'changes' ? 'changes' : '');
$files = $t ? rows("SELECT * FROM task_files WHERE task_id = ? AND version = ? AND kind = 'art' ORDER BY COALESCE(sort, id), id", [$t['id'], $a['version']]) : [];
$others = $t ? array_values(array_filter(version_approvals($t, (int)$a['version']), fn($x) => (int)$x['id'] !== (int)$a['id'] && ($x['role'] ?? 'approve') === 'approve' && $x['status'] !== 'closed' && !$x['forwarded_from'])) : [];
$myForwards = ($t && !$a['forwarded_from']) ? rows('SELECT * FROM approvals WHERE forwarded_from = ? ORDER BY id', [$a['id']]) : [];
$fromWho = ($t && $a['forwarded_from']) ? val('SELECT approver_name FROM approvals WHERE id = ?', [$a['forwarded_from']]) : null;
if ($fromWho && $state === 'open') $others = array_values(array_filter($others, fn($x) => (int)$x['id'] !== (int)$a['forwarded_from']));
$rule = $t ? task_rule($t) : 'any';
$drawImgs = [];
$carousel = $t && is_carousel($t) && count($files) > 1;
if ($t) foreach ($files as $n => $im) if (str_starts_with((string)$im['mime'], 'image/'))
    $drawImgs[] = ['src' => rtrim((string)cfg('app_url'), '/') . '/file.php?id=' . $im['id'] . '&t=' . rawurlencode($tok), 'name' => $carousel ? 'Slide ' . ($n + 1) : $im['name']];
$markBlock = $drawImgs ? '<div class="markup-box"><span class="lbl">Or draw on the design</span><button type="button" class="btn big draw-open" data-draw>' . icon('edit', 18) . 'Draw on the design</button><div class="mk-thumbs" id="mkThumbs"></div><p class="muted small">Circle things, cross them out or scribble a note on the image.</p></div>' : '';
$base = rtrim((string)cfg('app_url'), '/');
// The work itself (artwork, carousel, video or blog, and the caption). Shown before and after the client answers.
$work = function () use ($t, $a, $files, $carousel, $base, $tok): void { ?>
  <div class="cl-meta"><?= brand_mark((int)$t['brand_id'], $t['brand_color'], 28) ?><?= h($t['brand_name']) ?> · Version <?= (int)$a['version'] ?><?= $t['platform'] ? ' · ' . h($t['platform']) : '' ?></div>
  <h1 class="cl-title"><?= h($t['title']) ?></h1>
  <?php if ($t && is_blog($t)): $bt = (string)(val('SELECT body FROM blog_versions WHERE task_id = ? AND version = ?', [$t['id'], $a['version']]) ?? $t['blog_body']); ?>
  <p class="cl-swipe muted small">Blog · <?= str_word_count($bt) ?> words. Please read it through.</p>
  <article class="blog-text cl-blog"><?= nl2br(h($bt)) ?></article>
  <?php endif; ?>
  <?php if ($carousel): ?>
  <p class="cl-swipe muted small">Carousel · <?= count($files) ?> slides. Swipe or use the arrows to see each one.</p>
  <div class="cl-art cl-slider"><?= slider_html($files, fn($f) => $base . '/file.php?id=' . $f['id'] . '&t=' . rawurlencode($tok)) ?></div>
  <script src="<?= h(asset('slider.js')) ?>"></script>
  <?php elseif ($files || !is_blog($t)): ?>
  <div class="cl-art">
    <?php $opts = has_options($t) && count($files) > 1; if ($opts): ?><p class="cl-swipe muted small"><?= count($files) ?> options. Look through them, then pick the one you want when you approve.</p><?php endif; ?>
    <?php foreach ($files as $fi => $f): $src = $base . '/file.php?id=' . $f['id'] . '&t=' . rawurlencode($tok); $m = (string)$f['mime']; ?>
      <?php if ($opts): ?><div class="cl-opt-tag"><?= option_letter($fi) ?></div><?php endif; ?>
      <?php if (str_starts_with($m, 'image/')): ?><img src="<?= h($src) ?>" alt="Artwork: <?= h($f['name']) ?>">
      <?php elseif (str_starts_with($m, 'video/')): ?><?= video_player_html($f, $src) ?>
      <?php else: ?><a class="file-chip light" href="<?= h($src) ?>" target="_blank" rel="noopener"><?= icon('clip') ?>Open <?= h($f['name']) ?></a><?php endif; ?>
    <?php endforeach; ?>
    <?php if (!$files && !is_blog($t)): ?><p class="muted">No preview attached.</p><?php endif; ?>
  </div>
  <?php endif; ?>
  <?php if ($t['caption']): ?><p class="cl-cap"><b>Caption:</b> <?= nl2br(h($t['caption'])) ?></p><?php endif; ?>
<?php };
// After answering: if a newer version was sent to the same person, link it.
$newer = ($t && $a) ? row("SELECT token, version FROM approvals WHERE task_id = ? AND version > ? AND approver_name = ? AND status = 'pending' AND forwarded_from IS NULL ORDER BY version DESC LIMIT 1", [$t['id'], $a['version'], $a['approver_name']]) : null;
header('X-Robots-Tag: noindex');
header('Referrer-Policy: no-referrer');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= $t ? h($t['title']) . ' · ' : '' ?>Approval · <?= h(cfg('agency')) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= h(asset('app.css')) ?>">
</head>
<body class="client-page">
<header class="cl-head"><img class="mark" src="<?= h(rtrim((string)cfg('app_url'), '/') . '/assets/logo-128.png') ?>" alt=""><div><b><?= h(cfg('agency')) ?></b><small>Approval request · no sign-in needed</small></div></header>
<main class="cl-main">
<?php if ($state === 'missing'): ?>
  <div class="card center"><h1>This link isn't valid</h1><p class="muted">Ask the team to send you a new one.</p></div>
<?php elseif ($state === 'answered'): ?>
  <div class="card center done-card">
    <?php if (isset($_GET['late']) && !$canLate): ?>
      <h1>Got it, thank you</h1><p class="muted">Your change request went to the team.<?= ($_GET['late'] ?? '') === '2' ? ' We\'ve stopped the scheduled post, so the old version won\'t go out.' : (($_GET['late'] ?? '') === '3' ? ' The old version is already posted. The team will take care of it.' : '') ?> You'll get a new link to approve the updated version.</p>
    <?php elseif ($r === 'partial'): ?>
      <div class="big-ok"><?= icon('ok', 34) ?></div><h1>Thank you</h1><p class="muted">Your approval is in. We're waiting for <?= h(implode(', ', array_column(array_filter($others, fn($x) => $x['status'] === 'pending'), 'approver_name')) ?: 'the others') ?> before it's final.</p>
    <?php elseif ($r === 'done' && $a['responded_at'] && strtotime((string)$a['responded_at']) < time() - 900): ?>
      <div class="big-ok"><?= icon('ok', 34) ?></div><h1>You approved this</h1><p class="muted">Version <?= (int)$a['version'] ?>, approved <?= h(date('j M Y, g:i a', strtotime((string)$a['responded_at']))) ?>. <?= $t['stage'] === 'posted' ? ((int)$t['is_print'] === 1 ? 'It has been delivered.' : 'It has been posted.') : ((int)$t['version'] > (int)$a['version'] ? 'The team has made a newer version since.' : ((int)$t['is_print'] === 1 ? 'The team is preparing the print file.' : 'The team is scheduling it.')) ?></p>
    <?php elseif ($r === 'done'): ?>
      <div class="big-ok"><?= icon('ok', 34) ?></div><h1>Approved, thank you</h1><p class="muted"><?= (int)$t['is_print'] === 1 ? 'The team will prepare the print-ready file for "' . h($t['title']) . '" and send you a download link.' : 'The team has been told and will schedule "' . h($t['title']) . '".' ?></p>
    <?php elseif ($r === 'changes' && $a['responded_at'] && strtotime((string)$a['responded_at']) < time() - 900): ?>
      <h1>You asked for changes</h1><p class="muted">On <?= h(date('j M Y, g:i a', strtotime((string)$a['responded_at']))) ?>. <?= $newer ? 'The updated version is ready for you.' : 'The team is working on them. You\'ll get a new link for the next version.' ?></p>
    <?php elseif ($r === 'changes'): ?>
      <h1>Got it, thank you</h1><p class="muted">Your notes went straight to the designer. You'll get a new link for the next version.</p>
    <?php elseif ($canLate): ?>
      <div class="big-ok"><?= icon('ok', 34) ?></div><h1>You approved this</h1><p class="muted">"<?= h($t['title']) ?>" version <?= (int)$a['version'] ?> is approved.</p>
    <?php elseif ($a['status'] === 'closed' && (int)$t['version'] > (int)$a['version'] && $t['stage'] !== 'client' || ($a['status'] === 'closed' && $t['stage'] === 'review')): ?>
      <h1>We're updating this one</h1><p class="muted">The team is making a few changes to "<?= h($t['title']) ?>". You'll get a new link to approve shortly. Thanks for your patience.</p>
    <?php else: ?>
      <h1>Nothing to do here</h1><p class="muted">This version has already been handled<?= $t['stage'] === 'client' && (int)$t['version'] !== (int)$a['version'] ? ', and there is a newer version: look for its link' : '' ?>.</p>
    <?php endif; ?>
    <?php if ($newer): ?><a class="btn pri big newer-link" href="<?= h(approval_link($newer['token'])) ?>">See the newer version (version <?= (int)$newer['version'] ?>)</a><?php endif; ?>
  </div>
  <?php if ($t && ($files || is_blog($t))): ?>
  <section class="cl-review" aria-label="The work you reviewed">
    <p class="cl-review-note muted small"><?= $a['status'] === 'approved' ? 'This is what you approved.' : ($a['status'] === 'changes' ? 'This is the version you asked to change.' : 'This is the version you were sent.') ?></p>
    <?php $work(); ?>
  </section>
  <?php endif; ?>
  <?php if ($canLate): ?>
    <details class="cl-late"<?= $err ? ' open' : '' ?>>
      <summary class="btn big">Need a change? Request changes</summary>
      <form method="post" class="cl-form" enctype="multipart/form-data" id="clForm">
        <?= csrf_field() ?>
        <?php if ($err): ?><div class="flash err" role="alert"><?= h($err) ?></div><?php endif; ?>
        <p class="muted small">This reopens the design as a new version. The team will confirm before starting.</p>
        <div class="field"><label for="name">Your name</label><input id="name" name="name" value="<?= h(post('name') ?: $a['approver_name']) ?>" autocomplete="name"></div>
        <div class="field"><label for="comment">Type your changes</label><textarea id="comment" name="comment" rows="3" placeholder="What would you like changed?"><?= h(post('comment')) ?></textarea></div>
        <?= $voiceBlock ?>
        <?= $markBlock ?>
        <button class="btn big" name="decision" value="late"><?= icon('edit', 18) ?>Send change request</button>
        <p class="muted small center" id="vSending" hidden>Sending…</p>
      </form>
    </details>
  <?php endif; ?>
<?php else: ?>
  <?php $work(); ?>
  <?php if (!empty($_GET['g']) && $a['group_token'] === preg_replace('/[^a-z0-9]/', '', (string)$_GET['g'])): ?><p class="muted small not-you">Reviewing as <b><?= h($a['approver_name']) ?></b> · <a href="<?= h(approval_link($a['group_token'])) ?>">Not you?</a></p><?php endif; ?>
  <?php if ($fromWho): ?><div class="cl-others"><div><b><?= h($fromWho) ?></b> asked you to review this. Your answer goes to the team on their behalf.</div></div><?php endif; ?>
  <?php if ($fw): $fl = approval_link($fw['token']); $fwa = 'https://wa.me/' . (wa_phone($fw['approver_phone']) ?? '') . '?text=' . rawurlencode("Hi {$fw['approver_name']}, can you please review this design from " . cfg('agency') . " and approve it or ask for changes here: $fl"); ?>
    <div class="cl-form fw-done" role="status">
      <h2>Link ready for <?= h($fw['approver_name']) ?></h2>
      <p class="muted small">Send this link to them. When they answer, it counts as your answer. You can still answer yourself below.</p>
      <div class="link-row"><input readonly value="<?= h($fl) ?>" aria-label="Link for <?= h($fw['approver_name']) ?>" id="fwLink"><button type="button" class="btn sm" id="fwCopy">Copy</button></div>
      <a class="btn ok big" href="<?= h($fwa) ?>" target="_blank" rel="noopener">Send on WhatsApp</a>
    </div>
  <?php elseif ($myForwards): ?>
    <div class="cl-others"><?php foreach ($myForwards as $x): ?><div>Sent to <b><?= h($x['approver_name']) ?></b>: <span class="st-<?= h($x['status']) ?>"><?= ['pending' => $x['opened_at'] ? 'opened, no answer yet' : 'waiting', 'approved' => 'approved', 'changes' => 'asked for changes', 'closed' => 'no longer needed'][$x['status']] ?></span></div><?php endforeach; ?></div>
  <?php endif; ?>
  <?php if ($others && !$isComment): ?>
    <div class="cl-others"><?php foreach ($others as $o): ?><div><?= avatar($o['approver_name'], 24) ?> <?= h($o['approver_name']) ?>: <b class="st-<?= h($o['status']) ?>"><?= $o['status'] === 'approved' ? 'approved' : 'waiting' ?></b></div><?php endforeach; ?>
      <small><?= $rule === 'all' ? 'Everyone listed needs to approve.' : ($rule === 'main' ? 'Others can comment. The final approval is yours.' : 'One approval is enough.') ?></small></div>
  <?php endif; ?>
  <?php $mainAp = $t ? row("SELECT approver_name FROM approvals WHERE task_id = ? AND version = ? AND role = 'approve' AND forwarded_from IS NULL AND status <> 'closed' ORDER BY id LIMIT 1", [$t['id'], $a['version']]) : null;
  $otherComments = (!$isComment && $t && $rule === 'main') ? rows("SELECT approver_name, comment FROM approvals WHERE task_id = ? AND version = ? AND role = 'comment' AND comment IS NOT NULL ORDER BY responded_at", [$t['id'], $a['version']]) : []; ?>
  <?php if ($isComment): ?>
  <?php if (isset($_GET['commented'])): ?><div class="flash ok" role="status">Thank you, your comment went to the team<?= $mainAp ? ' and ' . h($mainAp['approver_name']) . ' will see it' : '' ?>. You can add more below.</div><?php endif; ?>
  <form method="post" class="cl-form" enctype="multipart/form-data" id="clForm">
    <?= csrf_field() ?>
    <?php if ($err): ?><div class="flash err" role="alert"><?= h($err) ?></div><?php endif; ?>
    <p class="cl-role"><?= icon('chat', 18) ?><span>You're asked for your <b>comments</b>.<?= $mainAp ? ' The final approval is with <b>' . h($mainAp['approver_name']) . '</b>.' : '' ?></span></p>
    <div class="field"><label for="name">Your name</label><input id="name" name="name" value="<?= h(post('name') ?: ($a['approver_id'] === null ? '' : $a['approver_name'])) ?>" autocomplete="name"<?= $a['approver_id'] === null ? ' required' : '' ?>></div>
    <div class="field"><label for="comment">Your comments</label><textarea id="comment" name="comment" rows="4" placeholder="What do you think? Anything to change?"><?= h(post('comment')) ?></textarea></div>
    <?= $voiceBlock ?>
    <?= $markBlock ?>
    <button class="btn pri big" name="decision" value="comment"><?= icon('send', 18) ?>Send comment</button>
    <p class="muted small center" id="vSending" hidden>Sending…</p>
    <p class="muted small center">Your comment goes to the team. It doesn't approve the design.</p>
  </form>
  <?php else: ?>
  <?php if ($otherComments): ?>
    <div class="cl-others cl-comments"><b>Comments from others</b><?php foreach ($otherComments as $oc): ?><p><?= nl2br(h((string)$oc['comment'])) ?></p><?php endforeach; ?></div>
  <?php endif; ?>
  <form method="post" class="cl-form" enctype="multipart/form-data" id="clForm">
    <?= csrf_field() ?>
    <?php if ($err): ?><div class="flash err" role="alert"><?= h($err) ?></div><?php endif; ?>
    <div class="field"><label for="name">Your name</label><input id="name" name="name" value="<?= h(post('name') ?: $a['approver_name']) ?>" autocomplete="name"></div>
    <p class="choose">Choose one:</p>
    <details class="approve-panel" id="approvePanel">
      <summary class="btn ok big"><?= icon('ok', 20) ?>Approve as it is</summary>
      <div class="approve-confirm" role="group" aria-label="Confirm approval">
        <?php if ($t && has_options($t) && count($files) > 1): ?>
          <fieldset class="opt-pick"><legend><b>Which option do you want?</b></legend>
            <?php foreach ($files as $fi => $f): ?><label><input type="radio" name="option" value="<?= (int)$f['id'] ?>"<?= (int)post('option') === (int)$f['id'] ? ' checked' : '' ?>> <?= option_letter($fi) ?></label><?php endforeach; ?>
          </fieldset>
        <?php endif; ?>
        <p><b>Approve version <?= (int)$a['version'] ?> as it is?</b><br><span class="muted small">The team will go ahead and <?= $t && (int)$t['is_print'] === 1 ? 'prepare it for print' : 'schedule it' ?>.</span></p>
        <div class="approve-acts"><button class="btn ok big" name="decision" value="approve" id="btnApprove"><?= icon('ok', 20) ?>Yes, approve it</button><button type="button" class="btn big" data-approve-cancel>Not yet</button></div>
      </div>
    </details>
    <details class="changes-panel" id="changesPanel"<?= $err && post('decision') === 'changes' ? ' open' : '' ?>>
      <summary class="btn big"><?= icon('edit', 18) ?>Request changes</summary>
      <div class="changes-body">
        <div class="field"><label for="comment">Type your changes</label><textarea id="comment" name="comment" rows="3" placeholder="What would you like changed?"><?= h(post('comment')) ?></textarea></div>
        <?= $voiceBlock ?>
        <?= $markBlock ?>
        <button class="btn pri big" name="decision" value="changes">Send changes</button>
      </div>
    </details>
    <p class="muted small center" id="vSending" hidden>Sending…</p>
    <p class="muted small center">Your reply goes straight to the team. This link is for version <?= (int)$a['version'] ?> only.</p>
  </form>
  <?php endif; ?>
  <?php if (!$a['forwarded_from'] && !$isComment): ?>
    <details class="cl-late">
      <summary class="btn big"><?= icon('users', 18) ?>Send to someone else to approve</summary>
      <form method="post" class="cl-form">
        <?= csrf_field() ?>
        <input type="hidden" name="name" value="<?= h($a['approver_name']) ?>">
        <p class="muted small">For example your manager or director. They get their own link, and their answer counts as yours.</p>
        <div class="field"><label for="fw_name">Their name</label><input id="fw_name" name="fw_name" required maxlength="120" autocomplete="off"></div>
        <div class="field"><label for="fw_phone">Their WhatsApp number (optional)</label><input id="fw_phone" name="fw_phone" inputmode="tel" placeholder="077 123 4567" autocomplete="off"></div>
        <button class="btn pri big" name="decision" value="forward">Create their link</button>
      </form>
    </details>
  <?php endif; ?>
<?php endif; ?>
</main>
<?php if ($drawImgs): ?>
<div class="draw-modal" id="drawModal" hidden role="dialog" aria-modal="true" aria-label="Draw on the design">
  <div class="draw-bar">
    <div class="draw-tools">
      <?php foreach (['#E11D48' => 'Red', '#FACC15' => 'Yellow', '#2563EB' => 'Blue', '#111827' => 'Black', '#FFFFFF' => 'White'] as $c => $n): ?><button type="button" class="swatch" data-color="<?= $c ?>" style="background:<?= $c ?>" aria-label="<?= $n ?>"></button><?php endforeach; ?>
      <button type="button" class="tool" data-size="4" aria-label="Thin pen">Thin</button><button type="button" class="tool" data-size="10" aria-label="Thick pen">Thick</button>
      <?php if (count($drawImgs) > 1): ?><select id="drawPick" aria-label="Which image"><?php foreach ($drawImgs as $i => $im): ?><option value="<?= $i ?>">Image <?= $i + 1 ?></option><?php endforeach; ?></select><?php endif; ?>
    </div>
    <div class="draw-acts"><button type="button" class="tool" id="drawUndo">Undo</button><button type="button" class="tool" id="drawClear">Clear</button><button type="button" class="tool" id="drawCancel">Cancel</button><button type="button" class="tool done" id="drawDone">Done</button></div>
  </div>
  <div class="draw-stage" id="drawStage"><canvas id="drawCanvas"></canvas></div>
  <p class="draw-help">Draw with your finger or mouse. Tap Done to add it to your changes.</p>
</div>
<script>window.DRAW_IMAGES = <?= json_encode($drawImgs, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<?php endif; ?>
<?php if (($state === 'open' && !in_array($state, ['answered'], true)) || $canLate): ?>
<script>
(() => {
  const $ = (id) => document.getElementById(id);
  const fc = $('fwCopy');
  if (fc) fc.addEventListener('click', () => { const v = $('fwLink').value; (navigator.clipboard ? navigator.clipboard.writeText(v) : Promise.reject()).then(() => { fc.textContent = 'Copied'; }, () => { $('fwLink').select(); }); });
  const form = $('clForm'); if (!form) return;
  const idle = $('vIdle'), rec = $('vRec'), done = $('vDone'), play = $('vPlay'), time = $('vTime'), help = $('vHelp'), file = $('vFile');
  let mr = null, chunks = [], blob = null, timer = null, secs = 0, stream = null;
  const canRecord = !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia && window.MediaRecorder);
  if (!canRecord) { idle.hidden = true; help.textContent = 'This browser can\'t record here. Use the button below to record or pick an audio file.'; }
  const show = (s) => { idle.hidden = s !== 'idle'; rec.hidden = s !== 'rec'; done.hidden = s !== 'done'; };
  const pick = () => ['audio/webm;codecs=opus', 'audio/mp4', 'audio/webm', 'audio/ogg'].find((t) => MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(t)) || '';
  $('vStart').addEventListener('click', async () => {
    try { stream = await navigator.mediaDevices.getUserMedia({ audio: true }); }
    catch (e) { help.textContent = 'Microphone access was blocked. Allow it in your browser, or use the button below.'; return; }
    const type = pick();
    mr = new MediaRecorder(stream, type ? { mimeType: type } : undefined);
    chunks = [];
    mr.ondataavailable = (e) => { if (e.data && e.data.size) chunks.push(e.data); };
    mr.onstop = () => {
      stream.getTracks().forEach((t) => t.stop());
      blob = new Blob(chunks, { type: mr.mimeType || type || 'audio/webm' });
      play.src = URL.createObjectURL(blob);
      show('done'); file.value = '';
    };
    mr.start(1000); secs = 0; time.textContent = '0:00'; show('rec');
    timer = setInterval(() => { secs++; time.textContent = Math.floor(secs / 60) + ':' + String(secs % 60).padStart(2, '0'); if (secs >= 600) $('vStop').click(); }, 1000);
  });
  $('vStop').addEventListener('click', () => { clearInterval(timer); if (mr && mr.state !== 'inactive') mr.stop(); });
  $('vDel').addEventListener('click', () => { blob = null; play.removeAttribute('src'); show('idle'); });
  // ---- Draw on the design
  const marks = [];
  const modal = $('drawModal');
  if (modal && window.DRAW_IMAGES && document.createElement('canvas').getContext) {
    const cv = $('drawCanvas'), ctx = cv.getContext('2d'), stage = $('drawStage');
    let img = null, strokes = [], cur = null, color = '#E11D48', size = 6, idx = 0;
    const thumbs = $('mkThumbs');
    const fit = () => { if (!img) return; const r = Math.min(stage.clientWidth / cv.width, stage.clientHeight / cv.height, 1); cv.style.width = (cv.width * r) + 'px'; cv.style.height = (cv.height * r) + 'px'; };
    const redraw = () => {
      ctx.clearRect(0, 0, cv.width, cv.height); ctx.drawImage(img, 0, 0, cv.width, cv.height);
      ctx.lineCap = 'round'; ctx.lineJoin = 'round';
      for (const s of strokes.concat(cur ? [cur] : [])) {
        ctx.strokeStyle = s.c; ctx.lineWidth = s.w; ctx.beginPath();
        s.p.forEach((pt, i) => { if (i) ctx.lineTo(pt[0], pt[1]); else ctx.moveTo(pt[0], pt[1]); });
        if (s.p.length === 1) ctx.lineTo(s.p[0][0] + 0.1, s.p[0][1]);
        ctx.stroke();
      }
    };
    const load = (i) => {
      idx = i; strokes = []; img = new Image();
      img.onload = () => { const k = Math.min(1, 1600 / Math.max(img.naturalWidth, img.naturalHeight)); cv.width = Math.round(img.naturalWidth * k); cv.height = Math.round(img.naturalHeight * k); fit(); redraw(); };
      img.onerror = () => { alert('The image could not be loaded for drawing.'); close(); };
      img.src = window.DRAW_IMAGES[i].src;
    };
    const scale = () => (cv.width / cv.getBoundingClientRect().width) || 1;
    const pt = (e) => { const r = cv.getBoundingClientRect(), k = scale(); return [(e.clientX - r.left) * k, (e.clientY - r.top) * k]; };
    cv.addEventListener('pointerdown', (e) => { e.preventDefault(); cv.setPointerCapture(e.pointerId); cur = { c: color, w: size * scale(), p: [pt(e)] }; redraw(); });
    cv.addEventListener('pointermove', (e) => { if (!cur) return; cur.p.push(pt(e)); redraw(); });
    const end = () => { if (cur) { strokes.push(cur); cur = null; redraw(); } };
    cv.addEventListener('pointerup', end); cv.addEventListener('pointercancel', end);
    const open = () => { modal.hidden = false; document.body.style.overflow = 'hidden'; load($('drawPick') ? +$('drawPick').value : 0); };
    const close = () => { modal.hidden = true; document.body.style.overflow = ''; };
    document.querySelectorAll('[data-draw]').forEach((b) => b.addEventListener('click', open));
    if ($('drawPick')) $('drawPick').addEventListener('change', (e) => load(+e.target.value));
    modal.querySelectorAll('[data-color]').forEach((b) => b.addEventListener('click', () => { color = b.dataset.color; modal.querySelectorAll('[data-color]').forEach((x) => x.classList.toggle('on', x === b)); }));
    modal.querySelectorAll('[data-size]').forEach((b) => b.addEventListener('click', () => { size = +b.dataset.size; modal.querySelectorAll('[data-size]').forEach((x) => x.classList.toggle('on', x === b)); }));
    modal.querySelector('[data-color]').classList.add('on'); modal.querySelector('[data-size="4"]').classList.add('on'); size = 4;
    $('drawUndo').addEventListener('click', () => { strokes.pop(); redraw(); });
    $('drawClear').addEventListener('click', () => { strokes = []; redraw(); });
    $('drawCancel').addEventListener('click', close);
    $('drawDone').addEventListener('click', () => {
      if (!strokes.length) { alert('Draw something first, or tap Cancel.'); return; }
      cv.toBlob((b) => {
        if (!b) { alert('Could not save the drawing.'); return; }
        marks.push(b);
        const u = URL.createObjectURL(b), w = document.createElement('div');
        w.className = 'mk-thumb'; w.innerHTML = '<img alt="Your drawing ' + marks.length + '"><button type="button" class="link">Remove</button>';
        w.querySelector('img').src = u;
        w.querySelector('button').addEventListener('click', () => { marks.splice(marks.indexOf(b), 1); w.remove(); });
        thumbs.appendChild(w);
        if ($('changesPanel')) $('changesPanel').open = true;
        close();
      }, 'image/jpeg', 0.88);
    });
    window.addEventListener('resize', fit);
  }

  const ap = $('btnApprove'), cmt = $('comment');
  if (ap) ap.addEventListener('click', (e) => {
    if ((cmt && cmt.value.trim()) || blob || marks.length || (file && file.value)) {
      e.preventDefault();
      $('changesPanel').open = true;
      alert('You added changes. Tap "Send changes" to send them, or clear them to approve as it is.');
    }
  });
  const ap = $('approvePanel'), cp = $('changesPanel');
  if (ap) {
    form.querySelector('[data-approve-cancel]').addEventListener('click', () => { ap.open = false; });
    ap.addEventListener('toggle', () => { if (ap.open && cp) cp.open = false; if (ap.open) $('btnApprove').focus(); });
    if (cp) cp.addEventListener('toggle', () => { if (cp.open) ap.open = false; });
  }
  form.addEventListener('submit', async (e) => {
    if (!blob && !marks.length) return; // normal submit (typed text or picked file)
    if (e.submitter && e.submitter.value === 'approve') return;
    e.preventDefault();
    const fd = new FormData(form);
    if (blob) {
      fd.delete('voice');
      const ext = (blob.type.includes('mp4') ? 'm4a' : blob.type.includes('ogg') ? 'ogg' : 'webm');
      fd.append('voice', blob, 'voice-note.' + ext);
    }
    marks.forEach((m, i) => fd.append('markup[]', m, 'drawing-' + (i + 1) + '.jpg'));
    fd.append('decision', e.submitter ? e.submitter.value : 'changes');
    form.querySelectorAll('button').forEach((b) => { b.disabled = true; });
    $('vSending').hidden = false;
    try {
      const r = await fetch(location.href, { method: 'POST', body: fd, credentials: 'same-origin' });
      document.open(); document.write(await r.text()); document.close();
      history.replaceState(null, '', r.url);
    } catch (err) {
      alert('Could not send. Check your connection and try again.');
      form.querySelectorAll('button').forEach((b) => { b.disabled = false; });
      $('vSending').hidden = true;
    }
  });
})();
</script>
<?php endif; ?>
<script>
// Download each video fully, then play it from memory so it never stops to buffer
document.querySelectorAll('[data-full-video]').forEach(function (box) {
  var v = box.querySelector('video'), bar = box.querySelector('.vload-bar'), t = box.querySelector('.vload-t'), fill = box.querySelector('.vload-track i');
  var src = box.getAttribute('data-full-video'), total = +box.getAttribute('data-size') || 0, done = false, ctl = window.AbortController ? new AbortController() : null;
  var mb = function (n) { return (n / 1048576).toFixed(1) + ' MB'; };
  var stream = function () { if (done) return; done = true; if (ctl) ctl.abort(); v.preload = 'auto'; v.src = src; bar.hidden = true; };
  box.querySelector('.vload-now').addEventListener('click', function () { stream(); v.play().catch(function () {}); });
  if (!window.fetch || !window.ReadableStream || !window.URL) { stream(); return; }
  fetch(src, { signal: ctl ? ctl.signal : undefined, credentials: 'same-origin' }).then(function (r) {
    if (!r.ok || !r.body) throw new Error('bad');
    total = +r.headers.get('Content-Length') || total;
    var reader = r.body.getReader(), parts = [], got = 0;
    var pump = function () {
      return reader.read().then(function (x) {
        if (x.done) return;
        parts.push(x.value); got += x.value.length;
        if (total) { var p = Math.min(100, Math.round(got / total * 100)); fill.style.width = p + '%'; t.textContent = 'Loading the video: ' + p + '% (' + mb(got) + ' of ' + mb(total) + ')'; }
        else t.textContent = 'Loading the video: ' + mb(got);
        return pump();
      });
    };
    return pump().then(function () {
      if (done) return;
      done = true;
      v.src = URL.createObjectURL(new Blob(parts, { type: r.headers.get('Content-Type') || 'video/mp4' }));
      v.preload = 'auto'; bar.hidden = true; box.classList.add('ready');
    });
  }).catch(function () { stream(); });
});
</script>
</body>
</html>
