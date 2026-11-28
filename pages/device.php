<?php
$u = require_role('admin', 'manager', 'designer');
if (is_post()) {
    check_csrf();
    if (post('do') === 'remove') { q('DELETE FROM push_subs WHERE id = ? AND user_id = ?', [(int)post('id'), $u['id']]); flash('Device removed. It will no longer get notifications.'); }
    redirect(url('device'));
}
$devices = rows('SELECT * FROM push_subs WHERE user_id = ? ORDER BY id DESC', [$u['id']]);
page_start('App & notifications', 'device');
?>
<header class="top"><div class="grow"><h1>App &amp; notifications</h1><p class="muted">Use the workflow like an app on your phone, with notifications when something needs you. No app store needed.</p></div></header>
<div class="device-grid" id="deviceApp" data-supported="<?= push_supported() ? '1' : '0' ?>">
  <section class="card">
    <h2>1. Add it to your phone</h2>
    <p class="st-approved" id="installedMsg" hidden><b>Installed.</b> You're using it as an app.</p>
    <div id="installAndroid">
      <button type="button" class="btn pri big" id="installBtn" hidden><?= icon('download', 18) ?>Install the app</button>
      <p class="muted small" id="installHint"><b>Android (Chrome):</b> tap the <b>⋮</b> menu, then <b>Install app</b> or <b>Add to Home screen</b>.</p>
    </div>
    <div id="installIos">
      <p class="muted small"><b>iPhone:</b> open this page in <b>Safari</b>, tap the <b>Share</b> button (the square with the arrow), then <b>Add to Home Screen</b>. Open the app from the new icon, then come back to this page to turn on notifications.</p>
    </div>
    <p class="muted small"><b>Computer:</b> in Chrome or Edge, click the install icon at the right of the address bar.</p>
  </section>

  <section class="card">
    <h2>2. Turn on notifications</h2>
    <p id="pushState" class="muted">Checking this device…</p>
    <div class="actions">
      <button type="button" class="btn pri" id="pushOn" hidden><?= icon('bell', 18) ?>Turn on notifications</button>
      <button type="button" class="btn" id="pushTest" hidden>Send me a test</button>
      <button type="button" class="btn" id="pushOff" hidden>Turn off on this device</button>
    </div>
    <p class="muted small">You'll get a notification whenever something needs you: a new brief, artwork to review, a job sent back, a question or answer, an urgent job, or a client approving. Tap it to open the right job.</p>
    <p class="muted small" id="iosNote" hidden>On iPhone this works only after you add the app to your Home Screen (step 1) and open it from there. It needs iOS 16.4 or newer.</p>
  </section>

  <section class="card" id="desktop">
    <h2>3. On a computer: get notifications even when Chrome is closed</h2>
    <p class="small">Notifications come through Chrome, so Chrome has to be running. If it's fully closed, they wait and arrive when you next open it. Do these once on each computer:</p>
    <ol class="small steps-list">
      <li><b>Install the app</b> (step 1): the install icon at the right of the address bar, then <b>Install</b>.</li>
      <li><b>Start it when Windows starts:</b> open the installed app, click <b>⋮</b> at the top right, then <b>App info</b> (or <b>App settings</b>), and turn on <b>Start app when you sign in</b>.</li>
      <li><b>Keep Chrome running in the background:</b> in Chrome, go to <b>Settings › System</b> and turn on <b>Continue running background apps when Google Chrome is closed</b>.</li>
      <li><b>Allow Windows notifications:</b> Windows <b>Settings › System › Notifications</b>: make sure Notifications are on and <b>Google Chrome</b> is on. Turn off <b>Do not disturb</b>.</li>
      <li>Click <b>Send me a test</b> above, close all Chrome windows, and check the notification still appears.</li>
    </ol>
    <p class="muted small">Using Microsoft Edge? It works the same way. Edge's <b>Settings › System and performance › Continue running background extensions and apps when Microsoft Edge is closed</b> is usually on already.</p>
  </section>

  <section class="card">
    <h2>Your devices with notifications</h2>
    <?php if (!$devices): ?><p class="muted">None yet.</p><?php else: ?>
      <ul class="brand-list"><?php foreach ($devices as $d): ?>
        <li><div class="grow"><b><?= h($d['device'] ?: 'Browser') ?></b><div class="muted small">Added <?= h(nice_time($d['created_at'])) ?><?= $d['last_ok'] ? ' · last delivered ' . h(ago($d['last_ok'])) : '' ?></div>
          <?php if ($d['last_error'] && (!$d['last_ok'] || $d['last_try'] > $d['last_ok'])): ?><div class="small err-t">Last one failed (<?= (int)$d['last_code'] ?: 'no connection' ?>): <?= h(mb_strimwidth((string)$d['last_error'], 0, 140, '…')) ?></div><?php endif; ?></div>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><button class="btn sm" name="do" value="remove">Remove</button></form></li>
      <?php endforeach; ?></ul>
    <?php endif; ?>
  </section>
</div>
<section class="card narrowish">
  <h2>Not getting notifications?</h2>
  <ul class="small steps-list">
    <li><b>Turn them on for each device:</b> phone and computer separately. Each device should appear in "Your devices" above. Tap <b>Send me a test</b>: it tells you whether the message left the app.</li>
    <li><b>Android:</b> phone Settings › Apps › <b>Chrome</b> (or the installed Workflow app) › Notifications: allowed. Also turn off Battery saver / "Restrict background" for Chrome.</li>
    <li><b>iPhone:</b> only works from the Home Screen app (Share › Add to Home Screen), opened from its icon, then turn on here. Settings › Notifications › Workflow: allowed. Focus modes can hide them.</li>
    <li><b>Computer:</b> see step 3. Chrome must be running, and Windows notifications must be on for Chrome.</li>
    <li><b>Still nothing?</b> Tap <b>Turn off on this device</b>, then <b>Turn on notifications</b> again.</li>
  </ul>
</section>
<?php if ($u['role'] === 'admin'): $all = rows("SELECT u.name, u.role, p.device, p.created_at, p.last_ok, p.last_try, p.last_code, p.last_error FROM users u LEFT JOIN push_subs p ON p.user_id = u.id WHERE u.active = 1 AND u.role IN ('admin','manager','designer') ORDER BY u.name, p.id"); ?>
<section class="card">
  <h2>Team notification check</h2>
  <p class="muted small">Who has notifications turned on, and whether the last one was delivered to their device.</p>
  <div class="scroll"><table class="tbl stack"><thead><tr><th>Person</th><th>Device</th><th>Last delivered</th><th>Problem</th></tr></thead><tbody>
  <?php foreach ($all as $r): ?><tr><td data-l="Person"><b><?= h($r['name']) ?></b></td>
    <td data-l="Device"><?= $r['device'] !== null || $r['created_at'] ? h($r['device'] ?: 'Browser') : '<span class="err-t">Not turned on</span>' ?></td>
    <td data-l="Last delivered"><?= $r['last_ok'] ? h(ago($r['last_ok'])) : '—' ?></td>
    <td data-l="Problem"><?= $r['last_error'] && (!$r['last_ok'] || $r['last_try'] > $r['last_ok']) ? '<span class="err-t small">' . h(((int)$r['last_code'] ?: 'no connection') . ': ' . mb_strimwidth((string)$r['last_error'], 0, 100, '…')) . '</span>' : '' ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
</section>
<?php endif; ?>
<?php page_end();
