<?php
$u = require_role('admin');
if (is_post()) {
    check_csrf();
    $title = mb_substr(post('title'), 0, 160); $body = mb_substr(post('body'), 0, 4000);
    $aud = post('audience') === 'everyone' ? 'everyone' : 'team';
    if ($title === '' || $body === '') { flash('Write a title and a message.', 'err'); redirect(url('announce')); }
    q('INSERT INTO announcements (title, body, audience, created_by) VALUES (?, ?, ?, ?)', [$title, $body, $aud, $u['id']]);
    $aid = (int)db()->lastInsertId();
    q('INSERT IGNORE INTO announcement_acks (announcement_id, user_id) VALUES (?, ?)', [$aid, $u['id']]); // the sender has read it
    $n = 0;
    foreach (rows("SELECT * FROM users WHERE active = 1 AND id <> ?" . ($aud === 'team' ? " AND role <> 'client'" : ''), [$u['id']]) as $p) {
        try { push_user((int)$p['id'], 'Announcement: ' . $title, mb_strimwidth($body, 0, 200, '…'), url('')); } catch (Throwable $e) { /* phone alerts are a bonus */ }
        $n++;
    }
    flash("Announcement sent to $n " . ($n === 1 ? 'person' : 'people') . '. It pops up on their screen until they acknowledge it.');
    redirect(url('announce'));
}
$list = rows('SELECT a.*, c.name author FROM announcements a LEFT JOIN users c ON c.id = a.created_by ORDER BY a.id DESC LIMIT 50');
page_start('Announcements', 'announce');
?>
<header class="top"><div class="grow"><h1>Announcements</h1><p class="muted">Send a message that pops up on everyone's screen, wherever they're signed in, until they tap Acknowledge.</p></div></header>
<div class="set-grid">
  <section class="card ann-list">
    <h2>Sent</h2>
    <?php if (!$list): ?><p class="muted">Nothing sent yet.</p><?php endif; ?>
    <?php foreach ($list as $a): $people = array_values(array_filter(announcement_people($a), fn($p) => (int)$p['id'] !== (int)$a['created_by'])); $read = count(array_filter($people, fn($p) => $p['acked_at'])); $tot = count($people); ?>
      <div class="ann-item">
        <b><?= h($a['title']) ?></b> <span class="tag"><?= $a['audience'] === 'everyone' ? 'Team and clients' : 'Team' ?></span>
        <div class="muted small"><?= h(($a['author'] ?? '') . ' · ' . nice_time($a['created_at'])) ?></div>
        <p class="small"><?= nl2br(h(mb_strimwidth($a['body'], 0, 300, '…'))) ?></p>
        <div class="ann-bar" aria-hidden="true"><i style="width:<?= $tot ? round($read / $tot * 100) : 0 ?>%"></i></div>
        <details><summary class="link"><?= $read ?> of <?= $tot ?> acknowledged<?= $tot - $read ? ' · ' . ($tot - $read) . ' not yet' : '' ?></summary>
          <div class="who-grid"><?php foreach ($people as $p): ?><div><?= avatar($p['name'], 24) ?><span><?= h($p['name']) ?><br><span class="small <?= $p['acked_at'] ? 'st-approved' : 'st-changes' ?>"><?= $p['acked_at'] ? 'Read ' . h(nice_time($p['acked_at'])) : 'Not yet' ?></span></span></div><?php endforeach; ?></div>
        </details>
      </div>
    <?php endforeach; ?>
  </section>
  <form method="post" class="card form">
    <?= csrf_field() ?>
    <h2>New announcement</h2>
    <div class="field"><label for="an_title">Title</label><input id="an_title" name="title" maxlength="160" required placeholder="e.g. Office closed on Poya day"></div>
    <div class="field"><label for="an_body">Message</label><textarea id="an_body" name="body" rows="6" required></textarea></div>
    <fieldset class="field"><legend>Who should see it</legend>
      <label class="check"><input type="radio" name="audience" value="team" checked> The team (account leads, managers, designers)</label>
      <label class="check"><input type="radio" name="audience" value="everyone"> Everyone, including client logins</label>
    </fieldset>
    <button class="btn pri big" data-confirm="Send this announcement now? It will pop up on everyone's screen.">Send announcement</button>
    <p class="muted small">People with phone notifications on also get it on their phone.</p>
  </form>
</div>
<?php page_end();
