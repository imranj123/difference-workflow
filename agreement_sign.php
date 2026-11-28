<?php
declare(strict_types=1);
// Public page where the client reads and signs the agreement. Anyone holding the link can sign, so the link only goes to the client contact.
require __DIR__ . '/lib/bootstrap.php';
header('X-Robots-Tag: noindex'); header('Referrer-Policy: no-referrer');
$tok = preg_replace('/[^a-z0-9]/', '', (string)($_GET['t'] ?? ''));
$a = $tok !== '' ? row('SELECT * FROM agreements WHERE token = ?', [$tok]) : null;
$state = !$a || in_array($a['status'], ['draft', 'cancelled'], true) ? 'missing' : $a['status'];
$err = '';
$result = null;
if ($state === 'sent' && !$a['viewed_at']) {
    q('UPDATE agreements SET viewed_at = NOW() WHERE id = ?', [$a['id']]);
    foreach (rows("SELECT id FROM users WHERE role = 'admin' AND active = 1") as $ad) notify_popup((int)$ad['id'], null, $a['brand_name'] . ' agreement opened', ($a['contact_name'] ?: 'The client') . ' opened the signing link.', url('onboard', ['id' => $a['id']]));
}
if ($state === 'sent' && is_post()) {
    try {
        check_csrf();
        $name = trim((string)($_POST['client_name'] ?? '')); $title = trim((string)($_POST['client_title'] ?? ''));
        if (mb_strlen($name) < 2) throw new RuntimeException('Enter your full name.');
        if ($title === '') throw new RuntimeException('Enter your designation.');
        if (($_POST['agree'] ?? '') !== '1') throw new RuntimeException('Tick the box to confirm you agree to sign electronically.');
        if (!hash_equals((string)$a['doc_hash'], agreement_hash($a))) throw new RuntimeException('This agreement changed after it was sent. Please ask The Difference Digital for a new link.');
        $sig = save_signature_png((string)($_POST['sig'] ?? ''), 'client');
        // Only one signature can win, even if the page is submitted twice
        $n = q("UPDATE agreements SET status = 'signed', client_name = ?, client_title = ?, client_sig = ?, client_signed_at = NOW(), client_ip = ?, client_agent = ? WHERE id = ? AND status = 'sent'",
            [mb_substr($name, 0, 120), mb_substr($title, 0, 120), $sig, mb_substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64), mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255), $a['id']])->rowCount();
        if (!$n) { @unlink(agreement_dir() . '/' . $sig); throw new RuntimeException('This agreement was already signed.'); }
        try { $result = agreement_complete($a); } catch (Throwable $e) { error_log('[agreement complete] ' . $e->getMessage()); $result = ['email_error' => 'not sent']; }
        $a = agreement_get((int)$a['id']); $state = 'signed';
    } catch (RuntimeException $e) { $err = $e->getMessage(); }
}
$A = agency_info();
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?= $a ? h($a['brand_name']) . ' · ' : '' ?>Social Media Agreement · <?= h(cfg('agency')) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= h(asset('app.css')) ?>"></head>
<body class="client-page">
<header class="cl-head"><img class="mark" src="<?= h(rtrim((string)cfg('app_url'), '/') . '/assets/logo-128.png') ?>" alt=""><div><b><?= h(cfg('agency')) ?></b><small>Agreement · no sign-in needed</small></div></header>
<main class="cl-main ag-signpage">
<?php if ($state === 'missing'): ?>
  <div class="card center"><h1>This link isn't active</h1><p class="muted">It may have been replaced with a newer version. Please contact <?= h($A['email']) ?> or <?= h($A['phone']) ?>.</p></div>
<?php elseif ($state === 'signed'): ?>
  <div class="card center ag-done">
    <h1>Signed. Thank you<?= $a['client_name'] ? ', ' . h(explode(' ', $a['client_name'])[0]) : '' ?>.</h1>
    <p><?= ($result === null || empty($result['email_error'])) && $a['emailed_at'] ? 'A copy signed by both parties was emailed to <b>' . h($a['contact_email']) . '</b>.' : 'Download your copy below. We will also email it to you.' ?></p>
    <?php if ($a['pdf_file']): ?><p><a class="btn pri" href="<?= h(rtrim((string)cfg('app_url'), '/') . '/agfile.php?dl=1&t=' . $tok) ?>">Download the signed PDF</a></p><?php endif; ?>
    <p class="muted small">Signed by <?= h($a['client_name']) ?> on <?= h(date('j F Y, g:i a', strtotime($a['client_signed_at']))) ?> (Sri Lanka time).</p>
  </div>
<?php else: ?>
  <div class="cl-meta">Social Media Agreement · <?= h($a['brand_name']) ?></div>
  <h1 class="cl-title">Please read and sign</h1>
  <p class="muted"><?= h($A['legal']) ?> has signed. Read the agreement, then sign at the bottom.</p>
  <div class="ag-paper"><?= agreement_html($a, null, sig_data_url($a['agency_sig'])) ?></div>
  <form method="post" class="card form ag-signform" id="signForm"><?= csrf_field() ?>
    <h2>Sign for <?= h($a['company_name']) ?></h2>
    <?php if ($err): ?><p class="flash err" role="alert"><?= h($err) ?></p><?php endif; ?>
    <div class="grid2">
      <div class="field"><label for="nm">Your full name</label><input id="nm" name="client_name" required autocomplete="name" value="<?= h((string)($_POST['client_name'] ?? $a['contact_name'] ?? '')) ?>"></div>
      <div class="field"><label for="tt">Designation</label><input id="tt" name="client_title" required autocomplete="organization-title" placeholder="e.g. Director" value="<?= h((string)($_POST['client_title'] ?? '')) ?>"></div>
    </div>
    <?= sigpad_html('sig', 'Your signature') ?>
    <label class="check"><input type="checkbox" name="agree" value="1" required> I have read this agreement, I am authorised to sign it for <?= h($a['company_name']) ?>, and I agree to sign it electronically.</label>
    <button class="btn pri big" id="signBtn">Sign the agreement</button>
    <p class="muted small">When you sign, we record your name, the time and your device, and email a PDF copy signed by both parties to <?= h($a['contact_email']) ?>.</p>
  </form>
  <script src="<?= h(asset('sigpad.js')) ?>"></script>
  <script>
  document.getElementById('signForm').addEventListener('submit', function (e) {
    if (!this.querySelector('input[name=sig]').value) { e.preventDefault(); alert('Please sign in the box first.'); return; }
    var b = document.getElementById('signBtn'); setTimeout(function () { b.disabled = true; b.textContent = 'Signing…'; }, 0);
  });
  </script>
<?php endif; ?>
</main></body></html>
