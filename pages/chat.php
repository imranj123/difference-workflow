<?php
$u = require_login();
if (!client_chat_on() && $u['role'] !== 'admin') redirect(url($u['role'] === 'client' ? 'approvals' : 'board'));
$client = $u['role'] === 'client';
$brands = $client ? rows('SELECT * FROM brands WHERE id = ?', [(int)$u['brand_id']]) : rows('SELECT * FROM brands WHERE active = 1 ORDER BY name');
if (!$brands) { page_start('Chat', 'chat'); echo '<div class="card narrow"><p>No brands yet.</p></div>'; page_end(); return; }
$brand = (int)get('brand') ?: (int)$brands[0]['id'];
if (!in_array($brand, array_map('intval', array_column($brands, 'id')), true)) $brand = (int)$brands[0]['id'];
$ch = (!$client && get('ch') === 'internal') ? 'internal' : 'client';
$cur = brand_get($brand);
$unread = [];
foreach (rows('SELECT m.brand_id, m.channel, COUNT(*) n FROM messages m LEFT JOIN chat_reads r ON r.user_id = ? AND r.brand_id = m.brand_id AND r.channel = m.channel
    WHERE m.id > COALESCE(r.last_id, 0) AND (m.user_id IS NULL OR m.user_id <> ?) GROUP BY m.brand_id, m.channel', [$u['id'], $u['id']]) as $r) $unread[$r['brand_id'] . $r['channel']] = (int)$r['n'];
$members = $ch === 'client'
    ? rows("SELECT name FROM users WHERE active = 1 AND (role IN ('admin','manager') OR (role = 'client' AND brand_id = ?))", [$brand])
    : rows("SELECT name FROM users WHERE active = 1 AND role <> 'client'");
page_start('Chat', 'chat');
if (!client_chat_on()): ?><div class="flash">Client chat is archived, so only you can see these messages. <a href="<?= h(url('settings', ['tab' => 'integrations'])) ?>#clientchat">Turn it back on</a></div><?php endif;
?>
<div class="chat">
  <nav class="chans" aria-label="Channels">
    <h1>Chat</h1>
    <?php foreach ($brands as $b): ?>
      <div class="chan-brand"><?= brand_mark((int)$b['id'], $b['color'], 18) ?><?= h($b['name']) ?></div>
      <?php foreach ($client ? ['client'] : ['client', 'internal'] as $c): $on = (int)$b['id'] === $brand && $c === $ch; $n = $unread[$b['id'] . $c] ?? 0; ?>
        <a class="chan <?= $on ? 'on' : '' ?>" href="<?= h(url('chat', ['brand' => $b['id'], 'ch' => $c])) ?>"<?= $on ? ' aria-current="page"' : '' ?>><?= icon($c === 'client' ? 'users' : 'lock', 16) ?><?= $c === 'client' ? ($client ? 'Chat with the team' : 'Client') : 'Internal team' ?><?php if ($n && !$on): ?><span class="count"><?= $n ?></span><?php endif; ?></a>
      <?php endforeach; ?>
    <?php endforeach; ?>
  </nav>
  <section class="thread" aria-label="<?= h($cur['name'] . ' ' . $ch) ?> channel">
    <header class="thread-head">
      <div class="grow"><h2><?= h($cur['name']) ?> · <?= $ch === 'client' ? ($client ? 'Team chat' : 'Client') : 'Internal team' ?></h2>
        <div class="muted small"><?= h(implode(', ', array_slice(array_column($members, 'name'), 0, 6))) ?><?= count($members) > 6 ? ' and ' . (count($members) - 6) . ' more' : '' ?></div></div>
      <?php if (!$client): ?><span class="tag"><?= icon($ch === 'client' ? 'users' : 'lock', 14) ?><?= $ch === 'client' ? 'Clients see this channel' : 'Clients never see this' ?></span><?php endif; ?>
    </header>
    <div class="msgs" id="msgs" data-chat data-brand="<?= $brand ?>" data-ch="<?= h($ch) ?>"><p class="empty center" id="msgsEmpty">Loading…</p></div>
    <form class="compose" id="compose">
      <label for="msgIn" class="sr">Message</label>
      <textarea id="msgIn" rows="1" placeholder="Message <?= h($cur['name']) ?>" autocomplete="off"></textarea>
      <button class="btn pri">Send</button>
    </form>
  </section>
</div>
<?php page_end();
