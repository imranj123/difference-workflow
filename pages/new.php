<?php
$u = require_role('admin', 'manager');
$brands = rows('SELECT * FROM brands WHERE active = 1 AND is_internal = 0 ORDER BY name');
$internalId = internal_brand_id();
$designers = assignable_people();
$msg = (int)get('msg') ? row('SELECT * FROM messages WHERE id = ?', [(int)get('msg')]) : null;
$err = '';
if (is_post()) {
    check_csrf();
    $d = [
        'brand_id' => 0, 'title' => mb_substr(post('title'), 0, 200), 'brief' => post('brief'), 'caption' => post('caption'),
        'platform' => platforms_from_post((array)($_POST['platforms'] ?? []), post('platform_other')), 'due_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', post('due_date')) ? post('due_date') : '',
        'designer_id' => (int)post('designer_id'), 'job_type' => in_array(post('job_type'), ['reel', 'blog'], true) ? post('job_type') : 'design', 'reel_format' => post('reel_format') === 'story' ? 'story' : 'reel', 'design_format' => post('design_format') === 'carousel' ? 'carousel' : 'static', 'slide_count' => (int)post('slide_count'), 'is_print' => post('is_print') === '1', 'urgent' => post('urgent') === '1', 'urgent_note' => mb_substr(post('urgent_note'), 0, 255), 'print_specs' => mb_substr(post('print_specs'), 0, 255), 'source_message_id' => (int)post('msg'), 'send' => post('go') !== 'save',
    ];
    // Design jobs are either for social media or for print; reels are always social.
    $d['is_print'] = $d['job_type'] === 'design' && post('use_for') === 'print';
    if ($d['job_type'] === 'blog') $d['platform'] = 'Website blog';
    if ($d['is_print']) { $d['design_format'] = null; $d['platform'] = 'Print'; }
    else $d['print_specs'] = '';
    // Client work or internal (agency) work. Internal work skips the client approval step.
    $d['internal'] = post('work_for') === 'internal';
    try { $d['brand_id'] = quick_brand($u); } catch (RuntimeException $e) { $err = $e->getMessage(); }
    if ($d['internal'] && !$d['brand_id']) $d['brand_id'] = $internalId;
    if (!$d['internal'] && $d['brand_id'] === $internalId) $d['brand_id'] = 0;
    if (!$err && (!$d['brand_id'] || !brand_get($d['brand_id']))) $err = 'Pick a brand.';
    elseif ($d['title'] === '') $err = 'Give the post a title.';
    else {
        $id = create_task($u, $d);
        [, $badLinks] = add_links($id, $u, (array)($_POST['link_url'] ?? []), (array)($_POST['link_label'] ?? []));
        if ($badLinks) flash('These links were skipped because they don\'t look like web links: ' . implode(', ', $badLinks), 'err');
        $done = $d['send'] ? 'Request created and sent for brief approval.' : 'Request saved.';
        if (($_SERVER['HTTP_X_DW_AJAX'] ?? '') === '1') {
            // The browser uploads the reference files straight to Drive next.
            flash($done);
            header('Content-Type: application/json');
            exit(json_encode(['id' => $id, 'url' => url('task', ['id' => $id])]));
        }
        $bad = drive_connected() ? save_posted_refs(task_get($id), $u) : [];
        flash($done);
        if ($bad) flash('These files could not be attached: ' . implode(', ', $bad) . '. Add them from the post page.', 'err');
        redirect(url('task', ['id' => $id]));
    }
}
$sel = (int)(post('brand_id') ?: ($msg['brand_id'] ?? get('brand')));
page_start('New request', 'board');
?>
<header class="top"><div class="grow"><a class="back" href="<?= h(url('board')) ?>"><?= icon('back') ?>Board</a><h1>New request</h1></div></header>
<?php if (false): ?>
  <div class="card narrow"><p>Add a brand first in <a href="<?= h(url('settings', ['tab' => 'brands'])) ?>">Settings</a>.</p></div>
<?php else: ?>
<?php if (ai_configured() && !$msg): $aiBrands = rows('SELECT id, name FROM brands WHERE active = 1 ORDER BY is_internal, name'); ?>
<section class="card narrow ai-card" data-ai data-name="<?= h(ai_name()) ?>" aria-labelledby="aiH">
  <div class="ai-head"><span class="ai-ico" aria-hidden="true"><?= icon('spark', 20) ?></span>
    <div><h2 id="aiH">Paste the client's message</h2><p class="muted small"><?= h(ai_name()) ?> reads it, writes the brief and creates the job. It comes to <?= $u['role'] === 'admin' ? 'you' : 'the account lead' ?> for brief approval, like any request.</p></div></div>
  <label class="sr" for="ai_text">Client's message</label>
  <textarea id="ai_text" rows="6" placeholder="Paste the WhatsApp or email message here. You can also paste screenshots (Ctrl+V) or drop them here."></textarea>
  <div class="shot-thumbs ai-shots" data-ai-shots></div>
  <div class="ai-row">
    <label class="ai-brand"><span class="sr">Brand</span><select data-ai-brand><option value="">Brand: let <?= h(ai_name()) ?> work it out</option><?php foreach ($aiBrands as $b): ?><option value="<?= (int)$b['id'] ?>"<?= (int)get('brand') === (int)$b['id'] ? ' selected' : '' ?>><?= h($b['name']) ?></option><?php endforeach; ?></select></label>
    <label class="btn sm ai-add"><?= icon('clip', 16) ?>Add screenshot<input type="file" accept="image/png,image/jpeg,image/webp,image/gif" multiple class="sr" data-ai-file></label>
    <span class="grow"></span>
    <button type="button" class="btn pri" data-ai-go><?= icon('send', 16) ?>Create the job</button>
  </div>
  <div class="ai-out" data-ai-out aria-live="polite"></div>
</section>
<p class="narrow ai-or muted small">Or fill it in yourself:</p>
<?php elseif ($u['role'] === 'admin' && !ai_configured()): ?>
<p class="narrow muted small">Tip: connect ChatGPT in <a href="<?= h(url('settings', ['tab' => 'integrations'])) ?>#ai">Settings › App connectors</a> to create jobs by pasting a client's message.</p>
<?php endif; ?>
<form method="post" class="card narrow form" enctype="multipart/form-data" data-new-request>
  <?= csrf_field() ?>
  <?php if ($msg): ?><input type="hidden" name="msg" value="<?= (int)$msg['id'] ?>"><div class="quote"><b><?= h($msg['author']) ?> wrote in chat:</b> <?= h($msg['body']) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="flash err" role="alert"><?= h($err) ?></div><?php endif; ?>
  <?php $wf = post('work_for') === 'internal' ? 'internal' : 'client'; ?>
  <fieldset class="field"><legend>Who is it for</legend>
    <div class="use-pick work-pick" role="radiogroup" aria-label="Who is it for">
      <label><input type="radio" name="work_for" value="client" <?= $wf === 'client' ? 'checked' : '' ?>><span>Client work</span></label>
      <label><input type="radio" name="work_for" value="internal" <?= $wf === 'internal' ? 'checked' : '' ?>><span>Internal work</span></label>
    </div>
    <p class="muted small" id="internalHint">Internal work is for the agency itself. It skips the client approval: once you approve it, it's done.</p>
  </fieldset>
  <fieldset class="field"><legend>Type of job</legend>
    <div class="type-pick">
      <?php $jt = post('job_type') ?: (in_array(view_type(), ['reel', 'blog'], true) ? view_type() : 'design'); ?>
      <label><input type="radio" name="job_type" value="design" <?= $jt === 'design' ? 'checked' : '' ?>><span>Design<small>Static posts, carousels, stories, print</small></span></label>
      <label><input type="radio" name="job_type" value="reel" <?= $jt === 'reel' ? 'checked' : '' ?>><span>Reel<small>Video for the feed or for stories</small></span></label>
      <label><input type="radio" name="job_type" value="blog" <?= $jt === 'blog' ? 'checked' : '' ?>><span>Blog<small>Article for a website, written in the app</small></span></label>
      <a class="type-link" href="<?= h(url('ideas') . '#new') ?>"><span>Ideation<small>Internal mood board: collect ideas from the team</small></span></a>
    </div>
    <?php $uf = post('use_for') === 'print' ? 'print' : 'social'; ?>
    <div class="use-pick" id="usePick" role="radiogroup" aria-label="What the design is for">
      <label><input type="radio" name="use_for" value="social" <?= $uf === 'social' ? 'checked' : '' ?>><span>For social media</span></label>
      <label><input type="radio" name="use_for" value="print" <?= $uf === 'print' ? 'checked' : '' ?>><span>For print</span></label>
    </div>
    <?php $rf = post('reel_format') === 'story' ? 'story' : 'reel'; ?>
    <div class="use-pick" id="reelPick" role="radiogroup" aria-label="Where the video goes">
      <label><input type="radio" name="reel_format" value="reel" <?= $rf === 'reel' ? 'checked' : '' ?>><span>Reel (feed)</span></label>
      <label><input type="radio" name="reel_format" value="story" <?= $rf === 'story' ? 'checked' : '' ?>><span>Story reel</span></label>
    </div>
    <div class="format-pick" id="formatPick">
      <?php $df = post('design_format') ?: 'static'; ?>
      <label class="check"><input type="radio" name="design_format" value="static" <?= $df !== 'carousel' ? 'checked' : '' ?>> Static post <span class="muted">(one image)</span></label>
      <label class="check"><input type="radio" name="design_format" value="carousel" <?= $df === 'carousel' ? 'checked' : '' ?>> Carousel <span class="muted">(several slides)</span></label>
      <span class="slides-n" id="slidesN"><label for="slide_count">Slides</label><input id="slide_count" name="slide_count" type="number" min="2" max="20" placeholder="e.g. 5" value="<?= h(post('slide_count')) ?>"></span>
    </div>
    <div class="field print-in" id="printSpecs"><label for="print_specs">Print specs (optional)</label><input id="print_specs" name="print_specs" maxlength="255" placeholder="Size, paper or material, quantity: e.g. A4, 300 gsm matte, 500 pcs" value="<?= h(post('print_specs')) ?>">
      <p class="muted small">After the client approves, the designer uploads a print-ready PDF and the client gets a download link.</p></div>
  </fieldset>
  <div class="field"><label for="brand_id">Brand</label>
    <select id="brand_id" name="brand_id" data-internal="<?= $internalId ?>"><option value="">Choose a brand</option>
      <option value="<?= $internalId ?>" data-internal-opt <?= $sel === $internalId ? 'selected' : '' ?>><?= h(val('SELECT name FROM brands WHERE id = ?', [$internalId])) ?></option>
      <?php foreach ($brands as $b): ?><option value="<?= $b['id'] ?>" <?= $sel === (int)$b['id'] ? 'selected' : '' ?>><?= h($b['name']) ?></option><?php endforeach; ?>
      <?php if (in_array($u['role'], ['admin', 'manager'], true)): ?><?= new_brand_option() ?><?php endif; ?>
    </select></div>
  <?= new_brand_field() ?>
  <div class="field"><label for="title">Title</label><input id="title" name="title" required maxlength="200" placeholder="e.g. Poya day greeting post" value="<?= h(post('title')) ?>"></div>
  <div class="field"><label for="brief">Brief</label><textarea id="brief" name="brief" rows="5" placeholder="What the client asked for, key message, sizes, references. You can paste text or images (Ctrl+V)."><?= h(post('brief') ?: ($msg['body'] ?? '')) ?></textarea>
    <p class="muted small paste-hint">Paste text from WhatsApp or email. Pasted screenshots or images are added to Reference files below.</p></div>
  <div class="field"><label for="caption">Caption (optional)</label><textarea id="caption" name="caption" rows="3"><?= h(post('caption')) ?></textarea></div>
    <div class="field" id="platformF"><span class="lbl">Platforms <span class="muted">(tick all that apply, so the designer knows the sizes)</span></span><?= platform_picker(implode(', ', (array)($_POST['platforms'] ?? [])) . ', ' . post('platform_other')) ?></div>
  <div class="grid2"><div class="field"><label for="due_date">Due date</label><input id="due_date" name="due_date" type="date" value="<?= h(post('due_date') ?: date('Y-m-d', strtotime('+3 days'))) ?>"></div></div>
  <div class="print-opt urgent-opt">
    <label class="check"><input type="checkbox" name="urgent" value="1" id="urgent" <?= post('urgent') === '1' ? 'checked' : '' ?>> <b class="nw">Urgent</b> <span class="muted">(alerts go out marked URGENT and it jumps to the top of every list)</span></label>
    <div class="field" id="urgentWhy"><label for="urgent_note">Why or by when (optional)</label><input id="urgent_note" name="urgent_note" maxlength="255" placeholder="Client needs it by 4 pm today" value="<?= h(post('urgent_note')) ?>"></div>
  </div>
  <div class="field"><label for="designer_id">Who does the work (optional, the account lead can pick)</label>
    <select id="designer_id" name="designer_id"><option value="">Not yet</option>
      <?php foreach ($designers as $d): ?><option value="<?= $d['id'] ?>" <?= (int)post('designer_id') === (int)$d['id'] ? 'selected' : '' ?>><?= h(person_option_label($d)) ?></option><?php endforeach; ?>
    </select></div>
  <div class="field" data-links>
    <span class="lbl">Reference links (optional)</span>
    <p class="muted small" style="margin:-2px 0 8px">Footage folders, WeTransfer, Dropbox, YouTube or any shared link.</p>
    <div class="link-rows">
      <div class="link-in"><input name="link_url[]" type="text" inputmode="url" autocomplete="off" placeholder="Paste a link" aria-label="Link"><input name="link_label[]" placeholder="What is it? e.g. Raw footage" aria-label="What the link is"></div>
    </div>
    <button type="button" class="link" data-add-link>+ Add another link</button>
  </div>
  <div class="field">
    <span class="lbl">Reference files (optional)</span>
    <?php if (drive_connected()): ?>
      <label class="drop small-drop" for="refs"><?= icon('clip', 20) ?><span>Add reference files</span><small>Any file: photos, logos, PDFs, briefs, videos. Saved to the post's Google Drive folder.</small></label>
      <input id="refs" name="refs[]" type="file" multiple class="sr">
      <ul class="ref-pick" aria-live="polite"></ul>
    <?php else: ?>
      <p class="muted small">Connect Google Drive in Settings to attach files.</p>
    <?php endif; ?>
  </div>
  <div class="up-list" aria-live="polite"></div>
  <div class="actions">
    <button class="btn pri big" name="go" value="send"><?= $u['role'] === 'admin' ? 'Create' : 'Create and send for approval' ?></button>
    <button class="btn big" name="go" value="save">Save as draft request</button>
  </div>
</form>
<?php endif; page_end();
