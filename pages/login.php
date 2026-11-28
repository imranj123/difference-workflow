<?php
if (me()) redirect(url(''));
$err = '';
if (is_post()) {
    check_csrf();
    if (attempt_login(post('email'), (string)($_POST['password'] ?? ''))) {
        $next = get('next');
        redirect($next !== '' && str_starts_with($next, '/') && !str_starts_with($next, '//') ? $next : url(''));
    }
    $err = ($_SESSION['tries'] ?? 0) >= 8 ? 'Too many tries. Wait 10 minutes and try again.' : 'That email and password don\'t match.';
}
page_start('Sign in');
?>
<div class="login">
  <section class="login-side">
    <div class="logo light"><img class="mark" src="<?= h(rtrim((string)cfg('app_url'), '/') . '/assets/logo-128.png') ?>" alt=""><span><?= h(cfg('agency')) ?></span></div>
    <div>
      <h1>Every post, from request to published.</h1>
      <p>Briefs, artwork, approvals and client sign-off in one place, with WhatsApp alerts when it's your turn.</p>
    </div>
    <ol class="login-steps">
      <li><b>Request</b>Brief from the client</li>
      <li><b>Design</b>Brief to designer</li>
      <li><b>Review</b>Approve or change</li>
      <li class="hot"><b>Client</b>One-tap link</li>
    </ol>
  </section>
  <section class="login-main">
    <form method="post" class="card login-card" aria-labelledby="signin">
      <?= csrf_field() ?>
      <h2 id="signin">Sign in</h2>
      <p class="muted">For the team and client contacts. Approval links work without signing in.</p>
      <?php if ($err): ?><div class="flash err" role="alert"><?= h($err) ?></div><?php endif; ?>
      <div class="field"><label for="email">Email</label><input id="email" name="email" type="email" autocomplete="email" required value="<?= h(post('email')) ?>"></div>
      <div class="field"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required></div>
      <button class="btn pri big">Sign in</button>
      <p class="muted small center">Forgot your password? Ask your account lead to reset it.</p>
    </form>
  </section>
</div>
<?php page_end();
