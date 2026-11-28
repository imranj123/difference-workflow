<?php
declare(strict_types=1);
// One-time setup: creates the database tables and the first admin login.
require __DIR__ . '/lib/bootstrap.php';

$err = '';
$done = false;
try {
    $hasUsers = (bool)val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'users'") && (int)val('SELECT COUNT(*) FROM users') > 0;
} catch (Throwable $e) {
    exit('Could not connect to the database. Check db_host, db_name, db_user and db_pass in config.php. (' . h($e->getMessage()) . ')');
}
if ($hasUsers) { http_response_code(403); exit('Already installed. For safety, delete install.php from the server.'); }

if (is_post()) {
    check_csrf();
    $name = post('name'); $email = mb_strtolower(post('email')); $pass = (string)($_POST['password'] ?? '');
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($pass) < 8) $err = 'Enter your name, a valid email and a password of at least 8 characters.';
    else {
        foreach (array_filter(array_map('trim', explode(';', (string)file_get_contents(__DIR__ . '/lib/schema.sql')))) as $sql) db()->exec($sql);
        set_setting('schema_version', '13');
        q('INSERT INTO users (name, email, phone, role, pass_hash) VALUES (?, ?, ?, ?, ?)', [$name, $email, post('phone') ?: null, 'admin', password_hash($pass, PASSWORD_DEFAULT)]);
        $done = true;
    }
}
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Install</title>
<link rel="stylesheet" href="<?= h(asset('app.css')) ?>"></head>
<body><main class="bare"><div class="card narrow form" style="margin-top:40px">
<?php if ($done): ?>
  <h1>All set</h1>
  <p>The database is ready and your admin login is created.</p>
  <p><b>Now delete <code>install.php</code> from the server</b>, then <a href="<?= h(url('login')) ?>">sign in</a>.</p>
<?php else: ?>
  <h1>Set up <?= h(cfg('app_name')) ?></h1>
  <p class="muted">This creates the database tables and your admin login (the account lead).</p>
  <?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>
  <form method="post"><?= csrf_field() ?>
    <div class="field"><label for="name">Your name</label><input id="name" name="name" required value="<?= h(post('name')) ?>"></div>
    <div class="field"><label for="email">Email (your login)</label><input id="email" name="email" type="email" required value="<?= h(post('email')) ?>"></div>
    <div class="field"><label for="phone">WhatsApp number for alerts</label><input id="phone" name="phone" placeholder="077 123 4567" value="<?= h(post('phone')) ?>"></div>
    <div class="field"><label for="password">Password (8+ characters)</label><input id="password" name="password" type="password" required minlength="8"></div>
    <button class="btn pri big">Install</button>
  </form>
<?php endif; ?>
</div></main></body></html>
