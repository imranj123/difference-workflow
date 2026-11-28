<?php
$u = require_role('admin', 'manager', 'designer');
$list = rows('SELECT a.*, t.title FROM alerts a LEFT JOIN tasks t ON t.id = a.task_id ORDER BY a.id DESC LIMIT 150');
page_start('WhatsApp alerts', 'alerts');
?>
<header class="top"><div class="grow"><h1>WhatsApp alerts</h1>
  <p class="muted"><?= wa_enabled() ? 'Alerts go out automatically when a post moves to someone new.' : 'WhatsApp is off, so alerts are only listed here.' . ($u['role'] === 'admin' ? ' Turn it on in config.php (see the setup guide).' : '') ?></p></div></header>
<div class="card">
  <?php if (!$list): ?><p class="muted">No alerts yet.</p><?php endif; ?>
  <ul class="alert-list">
    <?php foreach ($list as $a): ?>
      <li><span class="al-dot <?= h($a['status']) ?>" aria-hidden="true"></span>
        <div class="grow"><div><b>To <?= h($a['to_name']) ?></b> <span class="muted small"><?= h($a['to_phone'] ?? '') ?></span></div>
          <div><?= h($a['text']) ?></div>
          <div class="small muted"><?= h(nice_time($a['created_at'])) ?> · <span class="st-<?= h($a['status']) ?>"><?= h(['sent' => 'Sent', 'failed' => 'Failed', 'skipped' => 'Not sent'][$a['status']]) ?></span><?= $a['detail'] && $a['status'] !== 'sent' ? ': ' . h($a['detail']) : '' ?></div></div>
        <?php if ($a['task_id'] && $a['title']): ?><a class="btn sm" href="<?= h(url('task', ['id' => $a['task_id']])) ?>">Open</a><?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
</div>
<?php page_end();
