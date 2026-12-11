<?php
declare(strict_types=1);
// Ideation boards: list + new board, the interactive mood board, the shortlist write-up and the client PDF.
$u = require_login();
if ($u['role'] === 'client') redirect(url('board'));
$id = (int)get('id');
$b = $id ? idea_board($id) : null;
if ($id && (!$b || !idea_can_see($b, $u))) { flash('That ideation board was not found, or you are not on it.', 'err'); redirect(url('ideas')); }
$lead = $b ? idea_lead($b, $u) : false;
$canCreate = in_array($u['role'], ['admin', 'manager'], true);

if (is_post()) {
    check_csrf();
    $do = post('do');
    try {
        if ($do === 'create' && $canCreate) {
            $title = mb_substr(post('title'), 0, 200);
            if ($title === '') throw new RuntimeException('Give the ideation a title.');
            $people = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['people'] ?? [])))));
            if (!$people) throw new RuntimeException('Pick at least one person to send ideas.');
            $bid = quick_brand($u);
            q('INSERT INTO idea_boards (brand_id, title, brief, due_date, created_by) VALUES (?, ?, ?, ?, ?)', [$bid ?: null, $title, mb_substr(post('brief'), 0, 20000) ?: null, preg_match('/^\d{4}-\d{2}-\d{2}$/', post('due_date')) ? post('due_date') : null, $u['id']]);
            $nid = (int)db()->lastInsertId();
            $refs = ['links' => brief_links_from(post('brief_links')), 'pics' => brief_save_pics($nid, $_FILES['brief_pics'] ?? [])];
            if ($refs['links'] || $refs['pics']) q('UPDATE idea_boards SET brief_refs = ? WHERE id = ?', [json_encode($refs), $nid]);
            foreach ($people as $pid) {
                if ($pid === (int)$u['id']) continue;
                q('INSERT IGNORE INTO idea_people (board_id, user_id) VALUES (?, ?)', [$nid, $pid]);
                alert_user(user_get($pid), 'Ideas wanted: "' . short($title) . '"' . (post('due_date') ? ' (by ' . date('D j M', strtotime(post('due_date'))) . ')' : '') . '. Add your notes, links or pictures to the board. ' . url('ideas', ['id' => $nid]));
            }
            flash('Board ready. Everyone you picked has been told.');
            redirect(url('ideas', ['id' => $nid]));
        }
        if ($b && $lead) {
            if ($do === 'invite') {
                foreach (array_map('intval', (array)($_POST['people'] ?? [])) as $pid) {
                    if (!$pid || val('SELECT 1 FROM idea_people WHERE board_id = ? AND user_id = ?', [$b['id'], $pid])) continue;
                    q('INSERT INTO idea_people (board_id, user_id) VALUES (?, ?)', [$b['id'], $pid]);
                    alert_user(user_get($pid), 'Ideas wanted: "' . short($b['title']) . '". ' . url('ideas', ['id' => $b['id']]));
                }
                flash('Invited.');
            } elseif ($do === 'close') { q("UPDATE idea_boards SET status = 'closed' WHERE id = ?", [$b['id']]); flash('Board closed. Nobody can add ideas now.'); }
            elseif ($do === 'reopen') { q("UPDATE idea_boards SET status = 'open' WHERE id = ?", [$b['id']]); flash('Board open again.'); }
            elseif ($do === 'write_up') { @set_time_limit(240); session_pause(); idea_write_up($b, $u); flash(ai_name() . ' wrote up the shortlist. Check it, change anything, then download the PDF.'); redirect(url('ideas', ['id' => $b['id'], 'tab' => 'short'])); }
            elseif ($do === 'save_write_up') {
                $w = json_decode((string)$b['write_up'], true) ?: [];
                $w['deck_title'] = mb_substr(post('deck_title'), 0, 200); $w['intro'] = mb_substr(post('intro'), 0, 3000);
                foreach ((array)($w['concepts'] ?? []) as $k => $c) {
                    $in = (array)($_POST['c'][$k] ?? []);
                    if (!empty($in['remove'])) { unset($w['concepts'][$k]); continue; }
                    foreach (['title', 'big_idea', 'description', 'why_it_works', 'sample_caption'] as $f) if (isset($in[$f])) $w['concepts'][$k][$f] = mb_substr(trim((string)$in[$f]), 0, 4000);
                    if (isset($in['execution'])) $w['concepts'][$k]['execution'] = array_values(array_filter(array_map('trim', preg_split('/\R/', (string)$in['execution']))));
                }
                $w['concepts'] = array_values((array)($w['concepts'] ?? []));
                $cin = (array)($_POST['camp'] ?? []);
                if ($cin) {
                    $cp = (array)($w['campaign'] ?? []);
                    foreach (['name', 'objective', 'audience', 'key_message', 'tone'] as $f) $cp[$f] = mb_substr(trim((string)($cin[$f] ?? '')), 0, 2000);
                    foreach (['platforms', 'deliverables', 'kpis', 'next_steps'] as $f) $cp[$f] = idea_lines((string)($cin[$f] ?? ''));
                    $ph = [];
                    foreach ((array)($cin['phases'] ?? []) as $p) {
                        $p = (array)$p; if (!empty($p['remove']) || trim((string)($p['name'] ?? '')) === '') continue;
                        $ph[] = ['name' => mb_substr(trim((string)$p['name']), 0, 200), 'timing' => mb_substr(trim((string)($p['timing'] ?? '')), 0, 200), 'focus' => mb_substr(trim((string)($p['focus'] ?? '')), 0, 1000), 'activities' => idea_lines((string)($p['activities'] ?? ''))];
                    }
                    $cp['phases'] = $ph; $w['campaign'] = $cp;
                }
                $w['show_ideas'] = post('show_ideas') === '1' ? 1 : 0;
                foreach ((array)($w['concepts'] ?? []) as $k => $c) if (isset($_POST['c'][$k]['reference_links'])) $w['concepts'][$k]['reference_links'] = idea_lines((string)$_POST['c'][$k]['reference_links']);
                if (isset($_POST['pc'])) {
                    $out = [];
                    foreach ((array)$_POST['pc'] as $p) {
                        $p = (array)$p; if (!empty($p['remove']) || trim((string)($p['title'] ?? '')) === '') continue;
                        $out[] = ['format' => mb_substr(trim((string)($p['format'] ?? 'Post')), 0, 30), 'title' => mb_substr(trim((string)$p['title']), 0, 200), 'phase' => mb_substr(trim((string)($p['phase'] ?? '')), 0, 100),
                            'concept' => mb_substr(trim((string)($p['concept'] ?? '')), 0, 200), 'hook' => mb_substr(trim((string)($p['hook'] ?? '')), 0, 1000), 'visuals' => idea_lines((string)($p['visuals'] ?? '')),
                            'script' => mb_substr(trim((string)($p['script'] ?? '')), 0, 4000), 'caption' => mb_substr(trim((string)($p['caption'] ?? '')), 0, 4000), 'reference_links' => idea_lines((string)($p['reference_links'] ?? '')), 'idea_ids' => array_map('intval', array_filter(explode(',', (string)($p['idea_ids'] ?? ''))))];
                    }
                    $w['content'] = $out;
                }
                q('UPDATE idea_boards SET write_up = ? WHERE id = ?', [json_encode($w, JSON_UNESCAPED_UNICODE), $b['id']]);
                flash('Saved.'); redirect(url('ideas', ['id' => $b['id'], 'tab' => 'short']));
            } elseif ($do === 'delete_board') {
                foreach (rows('SELECT file FROM ideas WHERE board_id = ? AND file IS NOT NULL', [$b['id']]) as $f) @unlink(idea_dir((int)$b['id']) . '/' . basename((string)$f['file']));
                q('DELETE l FROM idea_likes l JOIN ideas i ON i.id = l.idea_id WHERE i.board_id = ?', [$b['id']]);
                q('DELETE FROM ideas WHERE board_id = ?', [$b['id']]); q('DELETE FROM idea_people WHERE board_id = ?', [$b['id']]); q('DELETE FROM idea_boards WHERE id = ?', [$b['id']]);
                flash('Board deleted.'); redirect(url('ideas'));
            }
            redirect(url('ideas', ['id' => $b['id'], 'tab' => get('tab')]));
        }
    } catch (RuntimeException $e) { flash($e->getMessage(), 'err'); redirect($b ? url('ideas', ['id' => $b['id'], 'tab' => get('tab')]) : url('ideas', ['new' => 1])); }
}

if ($b && get('print') && $lead) { require __DIR__ . '/ideas_print.php'; }

$team = rows("SELECT id, name, role FROM users WHERE role IN ('designer','manager','admin') AND active = 1 ORDER BY FIELD(role, 'designer', 'manager', 'admin'), name");

// ---------- One board ----------
if ($b) {
    $tab = get('tab') === 'short' ? 'short' : 'board';
    $people = rows('SELECT us.id, us.name FROM idea_people p JOIN users us ON us.id = p.user_id WHERE p.board_id = ? ORDER BY us.name', [$b['id']]);
    $nShort = (int)val('SELECT COUNT(*) FROM ideas WHERE board_id = ? AND shortlisted = 1', [$b['id']]);
    page_start($b['title'], 'ideas'); ?>
<header class="top page-head"><div class="grow">
  <p class="crumbs"><a href="<?= h(url('ideas')) ?>"><?= icon('back', 14) ?> Ideation</a><?= $b['brand_name'] ? ' / ' . h($b['brand_name']) : '' ?></p>
  <h1><?= h($b['title']) ?></h1>
  <p class="muted">By <?= h($b['creator_name']) ?><?= $b['due_date'] ? ' · ideas by ' . h(date('l j M', strtotime($b['due_date']))) : '' ?> · <?= $b['status'] === 'closed' ? 'Closed' : 'Open for ideas' ?> · <?= count($people) ?> invited</p>
</div>
<?php if ($lead): ?><div class="head-acts">
  <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="<?= $b['status'] === 'closed' ? 'reopen' : 'close' ?>"><button class="btn sm"><?= $b['status'] === 'closed' ? 'Open again' : 'Close board' ?></button></form>
</div><?php endif; ?></header>

<nav class="chips seg idea-tabs" aria-label="Board views">
  <a href="<?= h(url('ideas', ['id' => $b['id']])) ?>" class="<?= $tab === 'board' ? 'on' : '' ?>">Mood board</a>
  <?php if ($lead): ?><a href="<?= h(url('ideas', ['id' => $b['id'], 'tab' => 'short'])) ?>" class="<?= $tab === 'short' ? 'on' : '' ?>">Shortlist &amp; client PDF <span class="pill-n"><?= $nShort ?></span></a><?php endif; ?>
</nav>

<?php if ($tab === 'board'): ?>
<details class="card fold brief-fold" <?= !val('SELECT 1 FROM ideas WHERE board_id = ? AND user_id = ?', [$b['id'], $u['id']]) ? 'open' : '' ?>><summary><span><h2>The brief</h2><span class="muted small">What the client asked for</span></span></summary>
  <div class="brief-text"><?= $b['brief'] ? nl2br(h((string)$b['brief'])) : '<span class="muted">No brief written.</span>' ?></div>
  <?= brief_refs_html($b) ?>
  <p class="muted small">On this board: <?= h(implode(', ', array_column($people, 'name')) ?: 'nobody yet') ?></p>
  <?php if ($lead): $left = array_filter($team, fn($p) => !in_array($p['id'], array_column($people, 'id')) && (int)$p['id'] !== (int)$u['id']); if ($left): ?>
    <form method="post" class="invite-more"><?= csrf_field() ?><input type="hidden" name="do" value="invite">
      <select name="people[]" aria-label="Invite someone else"><option value="">Invite someone else…</option><?php foreach ($left as $p): ?><option value="<?= (int)$p['id'] ?>"><?= h($p['name']) ?></option><?php endforeach; ?></select>
      <button class="btn sm">Invite</button></form>
  <?php endif; endif; ?>
</details>

<div class="mb-wrap" id="moodboard" data-board="<?= (int)$b['id'] ?>" data-lead="<?= $lead ? 1 : 0 ?>" data-closed="<?= $b['status'] === 'closed' ? 1 : 0 ?>">
  <div class="mb-tools" role="toolbar" aria-label="Add to the board">
    <?php if ($b['status'] === 'open'): ?>
    <button type="button" class="btn sm" data-add="note"><?= icon('note', 16) ?>Note</button>
    <button type="button" class="btn sm" data-add="link"><?= icon('link', 16) ?>Link</button>
    <label class="btn sm"><?= icon('image', 16) ?>Picture<input type="file" accept="image/*" multiple hidden data-add-pic></label>
    <span class="muted small mb-hint">Or drop or paste pictures anywhere on the board. Drag cards to arrange them. Drag the background to move around; Ctrl + scroll to zoom.</span>
    <?php else: ?><span class="muted small">This board is closed.</span><?php endif; ?>
    <span class="grow"></span>
    <span class="mb-zoom" role="group" aria-label="Zoom">
      <button type="button" class="btn sm" data-zoom="out" aria-label="Zoom out">−</button>
      <button type="button" class="btn sm mb-zl" data-zoom="reset" data-zoom-label title="Back to 100%">100%</button>
      <button type="button" class="btn sm" data-zoom="in" aria-label="Zoom in">+</button>
      <button type="button" class="btn sm" data-zoom="fit">Fit</button>
      <button type="button" class="btn sm" data-zoom="full" title="Full screen (Esc to leave)">⤢</button>
    </span>
    <label class="small mb-filter"><input type="checkbox" data-only-short> Only shortlisted</label>
  </div>
  <div class="mb-scroll"><div class="mb-canvas" aria-live="polite"><p class="mb-empty muted">No ideas yet. Add the first one.</p></div></div>
</div>
<dialog class="mb-dialog" id="mbDialog"><form method="dialog" class="form">
  <h2 data-dlg-title>New note</h2>
  <div class="field" data-f="url"><label for="mbUrl">Link</label><input id="mbUrl" name="url" placeholder="Instagram, TikTok, YouTube, Pinterest…"></div>
  <div class="field"><label for="mbTitle">Title</label><input id="mbTitle" name="title" maxlength="200" placeholder="Short name for the idea"></div>
  <div class="field"><label for="mbBody">Your idea</label><textarea id="mbBody" name="body" rows="5" placeholder="What's the idea? Why would it work?"></textarea></div>
  <div class="field" data-f="color"><span class="lbl">Colour</span><div class="mb-colors"><?php foreach (IDEA_COLORS as $k => $hex): ?><label><input type="radio" name="color" value="<?= $k ?>" <?= $k === 'yellow' ? 'checked' : '' ?>><span style="background:<?= $hex ?>" title="<?= ucfirst($k) ?>"></span></label><?php endforeach; ?></div></div>
  <div class="actions"><button class="btn pri" value="ok">Pin to board</button><button class="btn" value="cancel" formnovalidate>Cancel</button></div>
</form></dialog>
<script src="<?= h(rtrim((string)cfg('app_url'), '/')) ?>/assets/ideas.js?v=<?= @filemtime(APP_ROOT . '/assets/ideas.js') ?>" defer></script>

<?php else: // shortlist + write-up
    $short = idea_items($b, $u, true);
    $w = $b['write_up'] ? json_decode((string)$b['write_up'], true) : null; ?>
<section class="card pc"><div class="pc-head"><h2>Shortlisted ideas (<?= count($short) ?>)</h2><p class="muted small">Star ideas on the mood board to add them here.</p></div>
  <?php if (!$short): ?><p class="muted">Nothing shortlisted yet. Go to the mood board and press the star on the ideas you like.</p>
  <?php else: ?><div class="short-grid"><?php foreach ($short as $i): $j = idea_json($i, $u, $b); ?>
    <div class="short-card" style="--c:<?= h($j['color']) ?>"><?php if ($j['thumb']): ?><img src="<?= h($j['thumb']) ?>" alt="" loading="lazy" onerror="this.remove()"><?php endif; ?>
      <b><?= h($j['title'] ?: ($j['kind'] === 'link' ? $j['host'] : 'Idea')) ?></b><?php if ($j['body']): ?><span class="short-body"><?= h($j['body']) ?></span><?php endif; ?>
      <?php if ($j['url']): ?><a href="<?= h($j['url']) ?>" target="_blank" rel="noopener"><?= h($j['host']) ?></a><?php endif; ?><small>by <?= h($j['by']) ?></small></div>
  <?php endforeach; ?></div>
  <form method="post" class="actions" data-busy="<?= h(ai_name()) ?> is writing it up… about a minute"><?= csrf_field() ?><input type="hidden" name="do" value="write_up">
    <button class="btn pri"><?= icon('spark', 16) ?><?= $w ? 'Write it up again' : 'Write it up for the client with ' . h(ai_name()) ?></button>
    <?php if (!ai_configured()): ?><span class="muted small">Add the ChatGPT key to config.php first.</span><?php endif; ?></form>
  <?php endif; ?>
</section>
<?php if ($w): ?>
<form method="post" class="card pc writeup"><?= csrf_field() ?><input type="hidden" name="do" value="save_write_up">
  <div class="pc-head"><h2>Client write-up</h2><p class="muted small">Written by <?= h(ai_name()) ?> <?= h(ago($b['write_up_at'])) ?>. Change anything, save, then download the PDF.</p></div>
  <nav class="wu-nav" aria-label="Write-up sections"><a href="#wu-ov">Overview</a><a href="#wu-camp">Campaign</a><a href="#wu-phases">Phases</a><a href="#wu-con">Concepts · <?= count((array)($w['concepts'] ?? [])) ?></a><a href="#wu-plan">Content plan · <?= count((array)($w['content'] ?? [])) ?></a></nav>
  <section class="wu-sec wu-ov" id="wu-ov"><h3 class="wu-title"><span class="wu-ic"><?= icon('spark', 16) ?></span>Overview</h3>
  <div class="field"><label>Deck title</label><input class="wu-big" name="deck_title" value="<?= h((string)($w['deck_title'] ?? '')) ?>"></div>
  <div class="field"><label>Intro</label><textarea name="intro" rows="3" data-grow><?= h((string)($w['intro'] ?? '')) ?></textarea></div>
  </section>
  <?php if (!empty($w['missed'])): ?><p class="warn-note small"><?= count($w['missed']) ?> starred idea<?= count($w['missed']) > 1 ? 's weren\'t' : ' wasn\'t' ?> used in any concept. <?= $w['show_ideas'] ?? 1 ? 'They still appear in full at the end of the PDF.' : '' ?> Press "Write it up again" if you want them worked in.</p><?php endif; ?>
  <?php $cp = (array)($w['campaign'] ?? []); $ln = fn($k) => h(implode("\n", (array)($cp[$k] ?? []))); ?>
  <section class="wu-sec wu-camp" id="wu-camp"><h3 class="wu-title"><span class="wu-ic"><?= icon('flag', 16) ?></span>Campaign</h3>
  <div class="camp-edit">
    <div class="field"><label>Campaign name</label><input name="camp[name]" value="<?= h((string)($cp['name'] ?? '')) ?>"></div>
    <div class="grid2">
      <div class="field"><label>Objective</label><textarea name="camp[objective]" rows="3"><?= h((string)($cp['objective'] ?? '')) ?></textarea></div>
      <div class="field"><label>Audience</label><textarea name="camp[audience]" rows="3"><?= h((string)($cp['audience'] ?? '')) ?></textarea></div>
      <div class="field"><label>Key message</label><textarea name="camp[key_message]" rows="2"><?= h((string)($cp['key_message'] ?? '')) ?></textarea></div>
      <div class="field"><label>Tone</label><textarea name="camp[tone]" rows="2"><?= h((string)($cp['tone'] ?? '')) ?></textarea></div>
      <div class="field"><label>Platforms (one per line)</label><textarea name="camp[platforms]" rows="3"><?= $ln('platforms') ?></textarea></div>
      <div class="field"><label>Deliverables (one per line)</label><textarea name="camp[deliverables]" rows="3"><?= $ln('deliverables') ?></textarea></div>
      <div class="field"><label>How we'll measure it (one per line)</label><textarea name="camp[kpis]" rows="3"><?= $ln('kpis') ?></textarea></div>
      <div class="field"><label>Next steps (one per line)</label><textarea name="camp[next_steps]" rows="3"><?= $ln('next_steps') ?></textarea></div>
    </div>
    </div></section>
  <section class="wu-sec wu-phases" id="wu-phases"><h3 class="wu-title"><span class="wu-ic"><?= icon('calendar', 16) ?></span>Phases</h3><div class="phase-row">
    <?php $phs = array_values((array)($cp['phases'] ?? [])); $phs[] = ['name' => '', 'timing' => '', 'focus' => '', 'activities' => []]; foreach ($phs as $pk => $p): $blank = ($p['name'] ?? '') === ''; ?>
      <div class="phase-edit<?= $blank ? ' blank' : '' ?>"><b class="small"><?= $blank ? 'Add a phase' : 'Phase ' . ($pk + 1) ?></b>
        <div class="grid2"><div class="field"><label>Name</label><input name="camp[phases][<?= $pk ?>][name]" value="<?= h((string)$p['name']) ?>" placeholder="e.g. Tease"></div>
        <div class="field"><label>When</label><input name="camp[phases][<?= $pk ?>][timing]" value="<?= h((string)($p['timing'] ?? '')) ?>" placeholder="e.g. Month 1"></div></div>
        <div class="field"><label>Focus</label><input name="camp[phases][<?= $pk ?>][focus]" value="<?= h((string)($p['focus'] ?? '')) ?>"></div>
        <div class="field"><label>What happens (one per line)</label><textarea name="camp[phases][<?= $pk ?>][activities]" rows="3"><?= h(implode("\n", (array)($p['activities'] ?? []))) ?></textarea></div>
        <?php if (!$blank): ?><label class="check small"><input type="checkbox" name="camp[phases][<?= $pk ?>][remove]" value="1"> Remove this phase</label><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div></section>
  <section class="wu-sec wu-con" id="wu-con"><h3 class="wu-title"><span class="wu-ic"><?= icon('bulb', 16) ?></span>Concepts</h3>
  <?php foreach ((array)($w['concepts'] ?? []) as $k => $c): ?>
    <fieldset class="concept-edit con-card"><legend><span class="con-n"><?= $k + 1 ?></span><?= h((string)$c['title']) ?: 'Concept' ?></legend>
      <div class="field"><label>Title</label><input name="c[<?= $k ?>][title]" value="<?= h((string)$c['title']) ?>"></div>
      <div class="field"><label>Big idea</label><textarea name="c[<?= $k ?>][big_idea]" rows="2"><?= h((string)$c['big_idea']) ?></textarea></div>
      <div class="field"><label>Description</label><textarea name="c[<?= $k ?>][description]" rows="4"><?= h((string)$c['description']) ?></textarea></div>
      <div class="field"><label>How we'd do it (one per line)</label><textarea name="c[<?= $k ?>][execution]" rows="3"><?= h(implode("\n", (array)$c['execution'])) ?></textarea></div>
      <div class="field"><label>Sample caption</label><textarea name="c[<?= $k ?>][sample_caption]" rows="2"><?= h((string)($c['sample_caption'] ?? '')) ?></textarea></div>
      <div class="field"><label>Why it works</label><textarea name="c[<?= $k ?>][why_it_works]" rows="2"><?= h((string)$c['why_it_works']) ?></textarea></div>
      <div class="field"><label>Reference links (one per line)</label><textarea name="c[<?= $k ?>][reference_links]" rows="2"><?= h(implode("\n", (array)($c['reference_links'] ?? []))) ?></textarea></div>
      <label class="check small"><input type="checkbox" name="c[<?= $k ?>][remove]" value="1"> Leave this concept out</label>
    </fieldset>
  <?php endforeach; ?>
  <?php $pcs = array_values((array)($w['content'] ?? [])); $pcs[] = ['format' => 'Reel', 'title' => '', 'phase' => '', 'concept' => '', 'hook' => '', 'visuals' => [], 'script' => '', 'caption' => '', 'reference_links' => [], 'idea_ids' => []]; ?>
  </section>
  <section class="wu-sec wu-plan" id="wu-plan"><h3 class="wu-title"><span class="wu-ic"><?= icon('play', 16) ?></span>Content plan <span class="muted small">· <?= count($pcs) - 1 ?> pieces · tap one to open</span></h3>
  <?php foreach ($pcs as $k => $p): $blank = ($p['title'] ?? '') === ''; ?>
    <details class="concept-edit piece-edit<?= $blank ? ' blank' : '' ?>"<?= $blank ? '' : '' ?>>
      <summary><span class="n-tag t-<?= ['Reel' => 'purple', 'Story' => 'amber', 'Carousel' => 'blue'][$p['format']] ?? 'green' ?>"><?= h($blank ? 'New' : (string)$p['format']) ?></span><b><?= $blank ? 'Add a piece' : h((string)$p['title']) ?></b><?php if (!$blank && $p['phase']): ?><span class="muted small"> · <?= h((string)$p['phase']) ?></span><?php endif; ?></summary>
      <input type="hidden" name="pc[<?= $k ?>][idea_ids]" value="<?= h(implode(',', (array)($p['idea_ids'] ?? []))) ?>">
      <div class="grid3">
        <div class="field"><label>Format</label><select name="pc[<?= $k ?>][format]"><?php foreach (['Reel', 'Post', 'Carousel', 'Story', 'Video', 'Other'] as $f): ?><option<?= $f === $p['format'] ? ' selected' : '' ?>><?= $f ?></option><?php endforeach; ?></select></div>
        <div class="field"><label>Phase</label><input name="pc[<?= $k ?>][phase]" value="<?= h((string)$p['phase']) ?>" placeholder="e.g. Month 1 · Tease"></div>
        <div class="field"><label>Concept</label><input name="pc[<?= $k ?>][concept]" value="<?= h((string)$p['concept']) ?>"></div>
      </div>
      <div class="field"><label>Title</label><input name="pc[<?= $k ?>][title]" value="<?= h((string)$p['title']) ?>"></div>
      <div class="field"><label>Hook (first 3 seconds / headline)</label><textarea name="pc[<?= $k ?>][hook]" rows="2"><?= h((string)$p['hook']) ?></textarea></div>
      <div class="field"><label>What we see (shot by shot / slide by slide, one per line)</label><textarea name="pc[<?= $k ?>][visuals]" rows="5"><?= h(implode("\n", (array)$p['visuals'])) ?></textarea></div>
      <div class="field"><label>Voice-over / on-screen text</label><textarea name="pc[<?= $k ?>][script]" rows="3"><?= h((string)$p['script']) ?></textarea></div>
      <div class="field"><label>Caption</label><textarea name="pc[<?= $k ?>][caption]" rows="3"><?= h((string)$p['caption']) ?></textarea></div>
      <div class="field"><label>Reference links (one per line)</label><textarea name="pc[<?= $k ?>][reference_links]" rows="2"><?= h(implode("\n", (array)$p['reference_links'])) ?></textarea></div>
      <?php if (!$blank): ?><label class="check small"><input type="checkbox" name="pc[<?= $k ?>][remove]" value="1"> Leave this piece out</label><?php endif; ?>
    </details>
  <?php endforeach; ?>
  </section>
  <label class="check"><input type="checkbox" name="show_ideas" value="1"<?= ($w['show_ideas'] ?? 1) ? ' checked' : '' ?>> Show every starred idea in full at the end of the PDF</label>
  <div class="actions sticky-actions"><button class="btn">Save changes</button><a class="btn pri" href="<?= h(url('ideas', ['id' => $b['id'], 'print' => 1])) ?>" target="_blank" rel="noopener"><?= icon('download', 16) ?>Download PDF for the client</a></div>
</form>
<?php endif; ?>
<?php if ($lead): ?><details class="card fold danger-fold"><summary><span><h2>Delete this board</h2></span></summary>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="delete_board"><button class="btn danger" data-confirm="Delete this board and every idea on it?">Delete board</button></form></details><?php endif; ?>
<?php endif;
    page_end(); return;
}

// ---------- List + new board ----------
$boards = idea_boards_for($u);
$brands = rows('SELECT id, name FROM brands WHERE active = 1 ORDER BY is_internal, name');
page_start('Ideation', 'ideas'); ?>
<header class="top page-head"><div class="grow"><h1>Ideation</h1>
  <p class="muted">Internal mood boards for a client brief. Invite people, collect notes, links and pictures, shortlist the best and send the client a PDF.</p></div></header>
<div class="ideas-layout">
  <div class="idea-boards">
    <?php if (!$boards): ?><div class="idea-empty"><?= icon('bulb', 28) ?><b>No ideation boards yet</b><span class="muted">Start one on the right: write the brief, pick who should send ideas, and they get a notification.</span></div><?php endif; ?>
    <?php foreach ($boards as $x): ?>
      <a class="idea-board-card<?= $x['status'] === 'closed' ? ' closed' : '' ?>" href="<?= h(url('ideas', ['id' => $x['id']])) ?>">
        <span class="small muted"><?= h($x['brand_name'] ?: 'Internal') ?> · <?= $x['status'] === 'closed' ? 'Closed' : ($x['due_date'] ? 'Ideas by ' . h(date('D j M', strtotime($x['due_date']))) : 'Open') ?></span>
        <b><?= h($x['title']) ?></b>
        <span class="small"><?= (int)$x['n_ideas'] ?> idea<?= (int)$x['n_ideas'] === 1 ? '' : 's' ?><?= ((int)$x['created_by'] !== (int)$u['id'] && !(int)$x['my_ideas'] && $x['status'] === 'open') ? ' · <span class="want">yours wanted</span>' : '' ?></span>
      </a>
    <?php endforeach; ?>
  </div>
  <?php if ($canCreate): ?>
  <form method="post" class="card form idea-new" id="new" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="do" value="create">
    <h2>New ideation</h2>
    <div class="field"><label for="ib_t">Title</label><input id="ib_t" name="title" required maxlength="200" placeholder="e.g. Swarnam Gold Loan – New Year ideas"></div>
    <div class="field"><label for="ib_b">Client (optional)</label><select id="ib_b" name="brand_id"><option value="">Not for one client</option><?php foreach ($brands as $br): ?><option value="<?= (int)$br['id'] ?>"><?= h($br['name']) ?></option><?php endforeach; ?><?= new_brand_option() ?></select></div>
    <?= new_brand_field() ?>
    <div class="field"><label for="ib_brief">The brief</label><textarea id="ib_brief" name="brief" rows="6" placeholder="Paste what the client asked for, the goal, the audience, any must-haves."></textarea></div>
    <div class="field"><label for="ib_pics">Pictures (optional)</label><input id="ib_pics" type="file" name="brief_pics[]" accept="image/*" multiple data-shrink><span class="hint">Up to 12. References, the client's samples, screenshots.</span></div>
    <div class="field"><label for="ib_links">Links (optional)</label><textarea id="ib_links" name="brief_links" rows="2" placeholder="One per line: Instagram posts, YouTube, Pinterest, websites"></textarea></div>
    <div class="field"><label for="ib_d">Ideas by (optional)</label><input id="ib_d" type="date" name="due_date"></div>
    <fieldset class="field people-pick"><legend>Who should send ideas?</legend>
      <?php foreach ($team as $p): if ((int)$p['id'] === (int)$u['id']) continue; ?><label class="check"><input type="checkbox" name="people[]" value="<?= (int)$p['id'] ?>"> <?= h($p['name']) ?> <span class="muted small"><?= h($p['role'] === 'designer' ? 'designer / editor' : $p['role']) ?></span></label><?php endforeach; ?>
    </fieldset>
    <div class="actions"><button class="btn pri">Create board and tell them</button></div>
  </form>
  <?php endif; ?>
</div>
<?php page_end();
