<?php
$u = require_role('admin');
$tab = in_array(get('tab'), ['people', 'brands', 'integrations', 'agreements'], true) ? get('tab') : 'people';

if (is_post()) {
    check_csrf();
    $do = post('do');
    try {
        switch ($do) {
            case 'user_save':
                $id = (int)post('id');
                $email = mb_strtolower(post('email'));
                $role = array_key_exists(post('role'), ROLES) ? post('role') : 'designer';
                $brandId = $role === 'client' ? ((int)post('brand_id') ?: null) : null;
                if (post('name') === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter a name and a valid email.');
                if ($role === 'client' && !$brandId) throw new RuntimeException('Pick the brand this client belongs to.');
                if ($id === (int)$u['id'] && $role !== 'admin') throw new RuntimeException('You can\'t remove your own admin role.');
                $pass = (string)($_POST['password'] ?? '');
                if ($pass !== '' && mb_strlen($pass) < 8) throw new RuntimeException('Passwords need at least 8 characters.');
                if (val('SELECT id FROM users WHERE email = ? AND id <> ?', [$email, $id])) throw new RuntimeException('Someone already uses that email.');
                if ($id) {
                    q('UPDATE users SET name = ?, email = ?, phone = ?, role = ?, brand_id = ?, active = ? WHERE id = ?', [post('name'), $email, post('phone') ?: null, $role, $brandId, post('active') === '0' && $id !== (int)$u['id'] ? 0 : 1, $id]);
                    if ($pass !== '') q('UPDATE users SET pass_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $id]);
                    flash('Saved ' . post('name') . '.');
                } else {
                    if ($pass === '') throw new RuntimeException('Set a password for the new person.');
                    q('INSERT INTO users (name, email, phone, role, brand_id, pass_hash) VALUES (?, ?, ?, ?, ?, ?)', [post('name'), $email, post('phone') ?: null, $role, $brandId, password_hash($pass, PASSWORD_DEFAULT)]);
                    flash('Added ' . post('name') . '. Send them the app address, their email and password.');
                }
                redirect(url('settings', ['tab' => 'people']));
            case 'brand_save':
                $id = (int)post('id');
                $rule = post('approval_rule') === 'all' ? 'all' : 'any';
                if (post('name') === '') throw new RuntimeException('Give the brand a name.');
                $cycle = max(1, min(28, (int)post('cycle_day') ?: 1));
                if ($id) {
                    $was = (int)val('SELECT cycle_day FROM brands WHERE id = ?', [$id]);
                    q('UPDATE brands SET name = ?, color = ?, approval_rule = ?, cycle_day = ?, active = ?, manager_id = ? WHERE id = ?', [post('name'), safe_color(post('color')), $rule, $cycle, post('active') === '0' ? 0 : 1, (int)post('manager_id') ?: null, $id]);
                    if ($was !== $cycle) flash('Month now starts on day ' . $cycle . '. New finals go into folders for the new cycle; existing month folders stay as they are.');
                } else {
                    q('INSERT INTO brands (name, color, approval_rule, cycle_day, manager_id) VALUES (?, ?, ?, ?, ?)', [post('name'), safe_color(post('color')), $rule, $cycle, (int)post('manager_id') ?: null]);
                    $id = (int)db()->lastInsertId();
                }
                if (post('remove_logo') === '1') remove_brand_logo($id);
                if (post('meta_shown') === '1') {
                    $mp = post('meta_page_id');
                    q('UPDATE brands SET meta_page_id = ? WHERE id = ?', [$mp !== '' && meta_page($mp) ? $mp : null, $id]);
                }
                if (post('tt_shown') === '1') {
                    $ta = post('tiktok_open_id');
                    q('UPDATE brands SET tiktok_open_id = ? WHERE id = ?', [$ta !== '' && tt_account($ta) ? $ta : null, $id]);
                }
                if (post('ig_shown') === '1') {
                    $ia = post('ig_account_id');
                    q('UPDATE brands SET ig_account_id = ? WHERE id = ?', [$ia !== '' && ig_account($ia) ? $ia : null, $id]);
                }
                if (post('pz_shown') === '1') {
                    $pick = array_map('strval', (array)($_POST['pz_acc'] ?? []));
                    $chosen = array_values(array_map(fn($a) => ['id' => $a['id'], 'platform' => $a['platform'], 'name' => $a['name']], array_filter(pz_accounts(), fn($a) => in_array($a['id'], $pick, true))));
                    q('UPDATE brands SET postzen_accounts = ? WHERE id = ?', [$chosen ? json_encode($chosen) : null, $id]);
                }
                if (isset($_FILES['logo']) && $_FILES['logo']['error'] !== UPLOAD_ERR_NO_FILE) {
                    try { save_brand_logo($id, $_FILES['logo']); } catch (RuntimeException $e) { flash('Brand saved, but the logo was not: ' . $e->getMessage(), 'err'); redirect(url('settings', ['tab' => 'brands', 'edit' => $id])); }
                }
                flash('Brand saved.');
                redirect(url('settings', ['tab' => 'brands', 'edit' => $id]));
            case 'brand_delete':
                $b = brand_get((int)post('id'));
                if (!$b) throw new RuntimeException('That brand was not found.');
                if (!empty($b['is_internal'])) throw new RuntimeException('The internal brand is used for internal work and can\'t be deleted.');
                if (mb_strtolower(trim(post('confirm_name'))) !== mb_strtolower(trim($b['name']))) throw new RuntimeException('Type the brand name exactly to confirm the delete.');
                foreach (rows("SELECT id, title, stage, designer_id FROM tasks WHERE brand_id = ? AND stage IN ('design','review','printfile') AND designer_id IS NOT NULL", [$b['id']]) as $t)
                    if ((int)$t['designer_id'] !== (int)$u['id']) alert_user(user_get((int)$t['designer_id']), 'The brand ' . $b['name'] . ' was deleted, with the job "' . short($t['title']) . '". You can stop working on it.');
                remove_brand_logo((int)$b['id']);
                db()->beginTransaction();
                try {
                    $jobs = (int)val('SELECT COUNT(*) FROM tasks WHERE brand_id = ?', [$b['id']]);
                    q('UPDATE agreements SET brand_id = NULL WHERE brand_id = ?', [$b['id']]);
                    $logins = q("DELETE FROM users WHERE role = 'client' AND brand_id = ?", [$b['id']])->rowCount();
                    q('DELETE FROM tasks WHERE brand_id = ?', [$b['id']]);
                    q('DELETE FROM brands WHERE id = ?', [$b['id']]);
                    db()->commit();
                } catch (Throwable $e) { db()->rollBack(); throw $e; }
                flash('Deleted ' . $b['name'] . ($jobs ? " and its $jobs job" . ($jobs === 1 ? '' : 's') : '') . ($logins ? ", and $logins client login" . ($logins === 1 ? '' : 's') : '') . '. Files already in Google Drive stay there.');
                redirect(url('settings', ['tab' => 'brands']));
            case 'brand_managers':
                $ok = array_map('intval', array_column(rows("SELECT id FROM users WHERE role IN ('manager','admin')"), 'id'));
                foreach ((array)($_POST['mgr'] ?? []) as $bid => $mid) {
                    $mid = (int)$mid;
                    q('UPDATE brands SET manager_id = ? WHERE id = ?', [in_array($mid, $ok, true) ? $mid : null, (int)$bid]);
                }
                flash('Brand managers saved.');
                redirect(url('settings', ['tab' => 'brands']));
            case 'approver_save':
                $bid = (int)post('brand_id');
                if (post('name') === '') throw new RuntimeException('Enter the approver\'s name.');
                if ((int)post('id')) q('UPDATE approvers SET name = ?, title = ?, phone = ?, active = ? WHERE id = ? AND brand_id = ?', [post('name'), post('title') ?: null, post('phone') ?: null, post('active') === '0' ? 0 : 1, (int)post('id'), $bid]);
                else q('INSERT INTO approvers (brand_id, name, title, phone) VALUES (?, ?, ?, ?)', [$bid, post('name'), post('title') ?: null, post('phone') ?: null]);
                flash('Approver saved.');
                redirect(url('settings', ['tab' => 'brands', 'edit' => $bid]) . '#approvers');
            case 'ag_details':
                foreach (['agency_signer', 'agency_signer_title', 'agency_email', 'agency_phone'] as $k) set_setting($k, post($k) ?: null);
                if (($_POST['sig'] ?? '') !== '') set_setting('agency_signature', save_signature_png((string)$_POST['sig'], 'agency'));
                if (post('remove_sig') === '1') set_setting('agency_signature', null);
                flash('Saved.');
                redirect(url('settings', ['tab' => 'agreements']));
            case 'mail_save':
                $sec = in_array(post('smtp_secure'), ['ssl', 'tls', 'none'], true) ? post('smtp_secure') : 'ssl';
                if (post('mail_from') !== '' && !filter_var(post('mail_from'), FILTER_VALIDATE_EMAIL)) throw new RuntimeException('The "send from" address doesn\'t look right.');
                foreach (['smtp_host', 'smtp_user', 'mail_from', 'mail_from_name'] as $k) set_setting($k, post($k) ?: null);
                set_setting('smtp_port', (string)((int)post('smtp_port') ?: ($sec === 'ssl' ? 465 : 587)));
                set_setting('smtp_secure', $sec);
                if ((string)($_POST['smtp_pass'] ?? '') !== '') set_setting('smtp_pass', (string)$_POST['smtp_pass']);
                flash('Email settings saved. Send yourself a test to check them.');
                redirect(url('settings', ['tab' => 'agreements']));
            case 'mail_test':
                $to = $u['email'];
                send_mail($to, 'Test email from ' . cfg('app_name'), '<p>This is a test. Email from the app is working, so signed agreements will be emailed automatically.</p>');
                flash('Test email sent to ' . $to . '. Check the inbox (and spam).');
                redirect(url('settings', ['tab' => 'agreements']));
            case 'pkg_save':
                $pid = (int)post('id');
                $f = [post('grp'), post('name'), (float)str_replace(',', '', post('price')), post('platforms'), trim(str_replace("\r", '', (string)($_POST['scope'] ?? ''))), (int)post('sort'), post('active') === '0' ? 0 : 1];
                if ($f[0] === '' || $f[1] === '' || $f[2] <= 0 || $f[3] === '' || $f[4] === '') throw new RuntimeException('Fill in the group, name, price, platforms and scope.');
                if ($pid) q('UPDATE packages SET grp = ?, name = ?, price = ?, platforms = ?, scope = ?, sort = ?, active = ? WHERE id = ?', [...$f, $pid]);
                else q('INSERT INTO packages (grp, name, price, platforms, scope, sort, active) VALUES (?, ?, ?, ?, ?, ?, ?)', $f);
                flash('Package saved.');
                redirect(url('settings', ['tab' => 'agreements']) . '#packages');
            case 'pkg_delete':
                q('DELETE FROM packages WHERE id = ?', [(int)post('id')]);
                flash('Package deleted. Agreements that used it keep their scope.');
                redirect(url('settings', ['tab' => 'agreements']) . '#packages');
            case 'meta_disconnect':
                q('DELETE FROM meta_pages'); set_setting('meta_connected_as', null);
                flash('Facebook disconnected and the saved Page keys deleted. Scheduled Facebook and Instagram posts will fail until you connect again. To also remove the app on Facebook\'s side: Facebook › Settings › Business integrations.');
                redirect(url('settings', ['tab' => 'integrations']));
            case 'tt_remove':
                $a = tt_account(post('tt'));
                if ($a) { q('DELETE FROM tiktok_accounts WHERE id = ?', [$a['id']]); q('UPDATE brands SET tiktok_open_id = NULL WHERE tiktok_open_id = ?', [$a['open_id']]); flash('Removed ' . tt_label($a) . '. Its saved key was deleted. To also revoke it on TikTok: TikTok app › Settings › Security › Manage app permissions.'); }
                redirect(url('settings', ['tab' => 'integrations']) . '#tiktok');
            case 'ig_remove':
                $a = ig_account(post('ig'));
                if ($a) { q('DELETE FROM ig_accounts WHERE id = ?', [$a['id']]); q('UPDATE brands SET ig_account_id = NULL WHERE ig_account_id = ?', [$a['ig_user_id']]); flash('Removed @' . $a['username'] . '. Its saved key was deleted.'); }
                redirect(url('settings', ['tab' => 'integrations']) . '#meta');
            case 'pz_save':
                if (post('pz_remove') === '1') { set_setting('postzen_key', null); set_setting('postzen_accounts', null); flash('PostZen disconnected.'); redirect(url('settings', ['tab' => 'integrations'])); }
                $k = trim((string)($_POST['pz_key'] ?? ''));
                if ($k === '') throw new RuntimeException('Paste the PostZen API key.');
                $old = setting('postzen_key'); set_setting('postzen_key', $k);
                try { $n = count(pz_accounts(true)); }
                catch (Throwable $e) { set_setting('postzen_key', $old); throw new RuntimeException('That key didn\'t work: ' . $e->getMessage()); }
                flash('PostZen connected. ' . $n . ' social account' . ($n === 1 ? '' : 's') . ' found. Now pick each brand\'s accounts in Brands and approvers.');
                redirect(url('settings', ['tab' => 'integrations']));
            case 'drive_folder':
                $f = post('folder');
                if (preg_match('#/folders/([\w-]+)#', $f, $m)) $f = $m[1];
                set_setting('drive_parent_folder', preg_replace('/[^\w-]/', '', $f) ?: null);
                set_setting('drive_root_folder', null);
                q('UPDATE brands SET drive_folder_id = NULL');
                flash('Drive location saved. New posts will create folders there.');
                redirect(url('settings', ['tab' => 'integrations']));
            case 'drive_disconnect':
                foreach (['google_refresh_token', 'google_access_token', 'google_token_expires', 'google_email'] as $k) set_setting($k, null);
                q('DELETE FROM settings WHERE v IS NULL');
                flash('Google Drive disconnected.');
                redirect(url('settings', ['tab' => 'integrations']));
            case 'client_chat':
                set_setting('client_chat_on', post('on') === '1' ? '1' : '0');
                flash(post('on') === '1' ? 'Client chat is back on.' : 'Client chat archived. Its messages are kept.');
                redirect(url('settings', ['tab' => 'integrations']) . '#clientchat');
            case 'wa_test':
                $ph = wa_phone($u['phone'] ?? null);
                if (!$ph) { flash('Add your WhatsApp number in People first.', 'err'); redirect(url('settings', ['tab' => 'integrations'])); }
                try { [$ok, $detail] = wa_send_template($ph, (string)cfg('whatsapp_template_team'), [$u['name'], 'this is a test alert from ' . cfg('app_name') . '. WhatsApp alerts are working.']); } catch (Throwable $e) { $ok = false; $detail = $e->getMessage(); }
                log_alert(null, $u['name'], $ph, 'Test alert', $ok ? 'sent' : 'failed', (string)$detail);
                flash($ok ? 'Test sent to your WhatsApp.' : 'Test not sent: ' . $detail, $ok ? 'ok' : 'err');
                redirect(url('settings', ['tab' => 'integrations']));
        }
    } catch (RuntimeException $e) {
        flash($e->getMessage(), 'err');
        redirect(url('settings', ['tab' => $tab] + (get('edit') ? ['edit' => get('edit')] : [])));
    }
}

$brands = rows('SELECT * FROM brands ORDER BY active DESC, name');
page_start('Settings', 'settings');
?>
<header class="top"><div class="grow"><h1>Settings</h1></div></header>
<nav class="tabs page-tabs" aria-label="Settings sections">
  <?php foreach (['people' => 'People', 'brands' => 'Brands and approvers', 'agreements' => 'Agreements and email', 'integrations' => 'App connectors'] as $k => $v): ?>
    <a href="<?= h(url('settings', ['tab' => $k])) ?>" class="<?= $tab === $k ? 'on' : '' ?>"<?= $tab === $k ? ' aria-current="page"' : '' ?>><?= h($v) ?></a>
  <?php endforeach; ?>
</nav>

<?php if ($tab === 'people'):
  $people = rows('SELECT u.*, b.name brand_name FROM users u LEFT JOIN brands b ON b.id = u.brand_id ORDER BY u.active DESC, FIELD(u.role, \'admin\',\'manager\',\'designer\',\'client\'), u.name');
  $edit = (int)get('edit') ? row('SELECT * FROM users WHERE id = ?', [(int)get('edit')]) : null;
  $roleShort = ['admin' => 'Account lead', 'manager' => 'Manager', 'designer' => 'Designer', 'client' => 'Client'];
  $groups = ['Team' => array_filter($people, fn($p) => $p['active'] && $p['role'] !== 'client'), 'Client logins' => array_filter($people, fn($p) => $p['active'] && $p['role'] === 'client'), 'Turned off' => array_filter($people, fn($p) => !$p['active'])];
?>
  <div class="set-grid sg-wide<?= $edit ? ' editing' : '' ?>">
    <section class="card pc">
      <div class="pc-head"><h2>Team and client logins <span class="count"><?= count($groups['Team']) + count($groups['Client logins']) ?></span></h2>
        <a class="btn sm pri" href="<?= h(url('settings', ['tab' => 'people'])) ?>#person-editor"><?= icon('plus', 16) ?>Add person</a></div>
      <?php foreach ($groups as $gName => $list): if (!$list) continue; ?>
        <?php if ($gName === 'Turned off'): ?><details class="bl-hidden"<?= $edit && !$edit['active'] ? ' open' : '' ?>><summary>Turned off (<?= count($list) ?>)</summary><?php else: ?><h3 class="pc-group"><?= h($gName) ?></h3><?php endif; ?>
        <ul class="bl">
          <?php foreach ($list as $p): $on = $edit && (int)$edit['id'] === (int)$p['id']; ?>
            <li class="bl-row<?= $on ? ' on' : '' ?>" style="--bc:var(--pri)">
              <?= avatar($p['name'], 40) ?>
              <div class="grow bl-main">
                <a class="bl-name" href="<?= h(url('settings', ['tab' => 'people', 'edit' => $p['id']])) ?>#person-editor"<?= $on ? ' aria-current="true"' : '' ?>><?= h($p['name']) ?><?= (int)$p['id'] === (int)$u['id'] ? ' <span class="muted small">(you)</span>' : '' ?></a>
                <div class="bl-facts"><span><?= icon('send', 14) ?><?= h($p['email']) ?></span><span class="<?= $p['phone'] ? '' : 'warn-t' ?>"><?= icon('chat', 14) ?><?= $p['phone'] ? h($p['phone']) : 'No WhatsApp number' ?></span></div>
              </div>
              <span class="role role-<?= h($p['role']) ?>"><?= h($roleShort[$p['role']] ?? $p['role']) ?><?= $p['role'] === 'client' && $p['brand_name'] ? ', ' . h($p['brand_name']) : '' ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
        <?php if ($gName === 'Turned off'): ?></details><?php endif; ?>
      <?php endforeach; ?>
    </section>

    <div class="stack-col" id="person-editor">
      <form method="post" class="card form be pe">
        <?= csrf_field() ?><input type="hidden" name="do" value="user_save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
        <div class="pc-head pe-head">
          <?= $edit ? avatar($edit['name'], 48) : '<span class="btile ini empty" style="width:48px;height:48px;border-radius:50%">' . icon('plus', 20) . '</span>' ?>
          <div class="grow"><h2><?= $edit ? h($edit['name']) : 'Add a person' ?></h2><p class="muted small"><?= $edit ? h(ROLES[$edit['role']] ?? '') . ($edit['last_login'] ? ', last logged in ' . h(ago((string)$edit['last_login'])) : ', hasn\'t logged in yet') : 'They log in with their email and the password you set.' ?></p></div>
          <?php if ($edit): ?><a class="icon-btn pe-close" href="<?= h(url('settings', ['tab' => 'people'])) ?>" aria-label="Close and add a new person instead"><?= icon('plus', 20) ?></a><?php endif; ?>
        </div>
        <div class="be-sec">
          <div class="field"><label for="u_name">Name</label><input id="u_name" name="name" required value="<?= h($edit['name'] ?? '') ?>"></div>
          <div class="field"><label for="u_email">Email (their login)</label><input id="u_email" name="email" type="email" required value="<?= h($edit['email'] ?? '') ?>"></div>
          <div class="field"><label for="u_phone">WhatsApp number for alerts</label><input id="u_phone" name="phone" inputmode="tel" placeholder="077 123 4567" value="<?= h($edit['phone'] ?? '') ?>"></div>
        </div>
        <div class="be-sec">
          <div class="field"><label for="u_role">Role</label><select id="u_role" name="role" data-role-select aria-describedby="u_role_h"><?php foreach (ROLES as $k => $v): ?><option value="<?= $k ?>" <?= ($edit['role'] ?? 'designer') === $k ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select>
            <p class="muted small hint-after" id="u_role_h">Account lead approves briefs and artwork. Managers log requests and post. Designers upload. Clients chat and approve.</p></div>
          <div class="field" data-client-brand><label for="u_brand">Client's brand</label><select id="u_brand" name="brand_id"><option value="">Choose</option><?php foreach ($brands as $b): ?><option value="<?= $b['id'] ?>" <?= (int)($edit['brand_id'] ?? 0) === (int)$b['id'] ? 'selected' : '' ?>><?= h($b['name']) ?></option><?php endforeach; ?></select></div>
          <div class="field"><label for="u_pass"><?= $edit ? 'New password' : 'Password' ?></label><input id="u_pass" name="password" type="text" autocomplete="new-password" minlength="8" placeholder="<?= $edit ? 'Leave empty to keep the current one' : '8 or more characters' ?>"<?= $edit ? '' : ' required' ?>></div>
        </div>
        <div class="be-foot">
          <?php if ($edit && (int)$edit['id'] !== (int)$u['id']): ?><label class="check"><input type="checkbox" name="active" value="0" <?= $edit['active'] ? '' : 'checked' ?>> Turn off this login</label><?php else: ?><span class="grow"></span><?php endif; ?>
          <button class="btn pri"><?= $edit ? 'Save changes' : 'Add person' ?></button>
        </div>
      </form>
    </div>
  </div>
<?php elseif ($tab === 'brands'):
  $mgrs = rows("SELECT id, name, role FROM users WHERE role IN ('manager','admin') AND active = 1 ORDER BY role = 'admin', name"); $mgrName = array_column($mgrs, 'name', 'id');
  $edit = (int)get('edit') ? brand_get((int)get('edit')) : null;
  $apps = $edit ? rows('SELECT * FROM approvers WHERE brand_id = ? ORDER BY active DESC, name', [$edit['id']]) : [];
  $ea = (int)get('ap') ? row('SELECT * FROM approvers WHERE id = ?', [(int)get('ap')]) : null;
  $apCount = array_column(rows('SELECT brand_id, COUNT(*) n FROM approvers WHERE active = 1 GROUP BY brand_id'), 'n', 'brand_id');
  $tile = function (array $b, int $size): string {
      $u = brand_logo_url((int)$b['id']);
      if ($u) return '<img class="btile" src="' . h($u) . '" width="' . $size . '" height="' . $size . '" alt="" loading="lazy">';
      $ini = mb_strtoupper(mb_substr(preg_replace('/^the\s+/i', '', (string)$b['name']), 0, 1));
      return '<span class="btile ini" style="--bc:' . h(safe_color((string)$b['color'])) . ';width:' . $size . 'px;height:' . $size . 'px">' . h($ini) . '</span>';
  };
  $live = array_values(array_filter($brands, fn($b) => $b['active'])); $hidden = array_values(array_filter($brands, fn($b) => !$b['active']));
  $row = function (array $b) use ($edit, $mgrName, $apCount, $tile): string {
      $na = (int)($apCount[$b['id']] ?? 0); $mg = $b['manager_id'] && isset($mgrName[$b['manager_id']]) ? $mgrName[$b['manager_id']] : null;
      $soc = [];
      if (!empty($b['meta_page_id'])) $soc[] = 'Facebook';
      if (!empty($b['meta_page_id']) || !empty($b['ig_account_id'])) $soc[] = 'Instagram';
      if (!empty($b['tiktok_open_id'])) $soc[] = 'TikTok';
      if (!$soc && pz_brand_accounts((int)$b['id'])) $soc[] = 'PostZen';
      $on = $edit && (int)$edit['id'] === (int)$b['id'];
      ob_start(); ?>
      <li class="bl-row<?= $on ? ' on' : '' ?>" style="--bc:<?= h(safe_color((string)$b['color'])) ?>" data-name="<?= h(mb_strtolower((string)$b['name'])) ?>">
        <?= $tile($b, 40) ?>
        <div class="grow bl-main">
          <a class="bl-name" href="<?= h(url('settings', ['tab' => 'brands', 'edit' => $b['id']])) ?>#brand-editor"<?= $on ? ' aria-current="true"' : '' ?>><?= h($b['name']) ?></a>
          <div class="bl-facts">
            <span class="<?= $mg ? '' : 'warn-t' ?>"><?= icon('users', 14) ?><?= $mg ? h($mg) : 'No manager' ?></span>
            <span class="<?= $na ? '' : 'warn-t' ?>"><?= icon('check', 14) ?><?= $na ? $na . ' approver' . ($na === 1 ? '' : 's') . ($na > 1 ? ($b['approval_rule'] === 'all' ? ', all must approve' : ', any one approves') : '') : 'No approvers' ?></span>
            <?php if ((int)$b['cycle_day'] !== 1): ?><span><?= icon('calendar', 14) ?>Month from the <?= date('jS', mktime(0, 0, 0, 1, (int)$b['cycle_day'])) ?></span><?php endif; ?>
          </div>
        </div>
        <?php if ($soc): ?><div class="bl-soc" aria-label="Posts to"><?php foreach ($soc as $s): ?><span class="soc soc-<?= strtolower($s) ?>"><?= h($s) ?></span><?php endforeach; ?></div><?php endif; ?>
        <a class="btn sm bl-finals" href="<?= h(url('finals', ['brand' => $b['id']])) ?>"><?= icon('folder', 15) ?>Finals</a>
      </li>
      <?php return (string)ob_get_clean();
  };
?>
  <div class="set-grid brands-grid<?= $edit ? ' editing' : '' ?>">
   <div class="stack-col">
    <section class="card bl-card">
      <div class="bl-head">
        <h2>Brands <span class="count"><?= count($live) ?></span></h2>
        <?php if (count($brands) > 6): ?><label class="bl-search"><?= icon('search', 16) ?><span class="sr">Find a brand</span><input type="search" placeholder="Find a brand" data-brand-filter autocomplete="off"></label><?php endif; ?>
        <a class="btn sm pri" href="<?= h(url('settings', ['tab' => 'brands'])) ?>#brand-editor"><?= icon('plus', 16) ?>Add brand</a>
      </div>
      <ul class="bl" data-brand-list>
        <?php foreach ($live as $b) echo $row($b); ?>
        <?php if (!$brands): ?><li class="bl-empty">No brands yet. Add your first client with "Add brand".</li><?php endif; ?>
      </ul>
      <p class="bl-none muted small" hidden data-brand-none>No brand matches that name.</p>
      <?php if ($hidden): ?>
        <details class="bl-hidden"<?= $edit && !$edit['active'] ? ' open' : '' ?>><summary>Hidden brands (<?= count($hidden) ?>)</summary>
          <ul class="bl"><?php foreach ($hidden as $b) echo $row($b); ?></ul></details>
      <?php endif; ?>
    </section>
    <?php if ($live && $mgrs): ?>
    <details class="card bm-card">
      <summary><span><b>Change managers for all brands</b><span class="muted small">Who looks after each brand. Team analytics uses this.</span></span></summary>
      <form method="post" class="form brand-mgrs"><?= csrf_field() ?><input type="hidden" name="do" value="brand_managers">
        <?php foreach ($live as $b): ?>
          <div class="bm-row"><label for="bm<?= (int)$b['id'] ?>"><?= $tile($b, 24) ?><?= h($b['name']) ?></label>
            <select id="bm<?= (int)$b['id'] ?>" name="mgr[<?= (int)$b['id'] ?>]"><option value="">No manager</option><?php foreach ($mgrs as $m): ?><option value="<?= (int)$m['id'] ?>" <?= (int)$b['manager_id'] === (int)$m['id'] ? 'selected' : '' ?>><?= h($m['name']) ?><?= $m['role'] === 'admin' ? ' (you)' : '' ?></option><?php endforeach; ?></select></div>
        <?php endforeach; ?>
        <div class="actions"><button class="btn pri">Save managers</button></div>
      </form>
    </details>
    <?php endif; ?>
   </div>

   <div class="stack-col" id="brand-editor">
    <form method="post" class="card form be" enctype="multipart/form-data" style="--bc:<?= h(safe_color($edit['color'] ?? '#0F766E')) ?>">
      <?= csrf_field() ?><input type="hidden" name="do" value="brand_save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
      <div class="be-band" aria-hidden="true"></div>
      <div class="be-head">
        <label class="be-logo" title="Change the logo">
          <?= $edit ? $tile($edit, 64) : '<span class="btile ini empty" style="width:64px;height:64px">' . icon('upload', 22) . '</span>' ?>
          <input type="file" name="logo" class="sr" accept="image/png,image/jpeg,image/webp,image/gif" data-logo-input aria-label="Upload a logo">
        </label>
        <div class="grow">
          <h2><?= $edit ? h($edit['name']) : 'New brand' ?></h2>
          <?php if ($edit && ($ag = row("SELECT id, client_signed_at, end_date FROM agreements WHERE brand_id = ? AND status = 'signed' ORDER BY id DESC LIMIT 1", [$edit['id']]))): ?>
            <a class="be-ag small" href="<?= h(url('onboard', ['id' => $ag['id']])) ?>"><?= icon('sign', 15) ?>Agreement signed <?= h(date('j M Y', strtotime($ag['client_signed_at']))) ?>, runs to <?= h(date('j M Y', strtotime($ag['end_date']))) ?></a>
          <?php elseif ($edit && !$edit['active']): ?><span class="tag">Hidden</span>
          <?php endif; ?>
        </div>
        <?php if ($edit): ?><a class="icon-btn be-close" href="<?= h(url('settings', ['tab' => 'brands'])) ?>" aria-label="Close and add a new brand instead"><?= icon('plus', 20) ?></a><?php endif; ?>
      </div>
      <div class="be-logo-actions small"><span data-logo-name class="muted">Square logo, PNG with a transparent background looks cleanest.</span>
        <?php if ($edit && !empty($edit['logo'])): ?><label class="check sm"><input type="checkbox" name="remove_logo" value="1"> Remove logo</label><?php endif; ?></div>

      <div class="be-sec">
        <div class="be-name-row">
          <div class="field"><label for="b_name">Brand name</label><input id="b_name" name="name" required value="<?= h($edit['name'] ?? '') ?>"></div>
          <div class="field"><label for="b_color">Colour</label>
            <span class="swatch"><input id="b_color" name="color" type="color" value="<?= h(safe_color($edit['color'] ?? '#0F766E')) ?>" data-brand-color><output for="b_color" data-color-out><?= h(strtoupper(safe_color($edit['color'] ?? '#0F766E'))) ?></output></span></div>
        </div>
        <div class="grid2">
          <div class="field"><label for="b_mgr">Manager</label><select id="b_mgr" name="manager_id"><option value="">No manager</option><?php foreach ($mgrs as $m): ?><option value="<?= (int)$m['id'] ?>" <?= (int)($edit['manager_id'] ?? 0) === (int)$m['id'] ? 'selected' : '' ?>><?= h($m['name']) ?><?= $m['role'] === 'admin' ? ' (you)' : '' ?></option><?php endforeach; ?></select></div>
          <div class="field"><label for="b_cycle">Client's month starts on</label>
            <select id="b_cycle" name="cycle_day" aria-describedby="b_cycle_h"><?php for ($dd = 1; $dd <= 28; $dd++): ?><option value="<?= $dd ?>" <?= (int)($edit['cycle_day'] ?? 1) === $dd ? 'selected' : '' ?>><?= $dd === 1 ? '1st (calendar month)' : 'The ' . date('jS', mktime(0, 0, 0, 1, $dd)) ?></option><?php endfor; ?></select></div>
        </div>
        <p class="muted small hint" id="b_cycle_h">Monthly finals are filed by this. For a client billed 15th to 15th, choose the 15th.</p>
      </div>

      <fieldset class="be-sec">
        <legend>When the client has more than one approver</legend>
        <div class="opt2">
          <label class="opt"><input type="radio" name="approval_rule" value="any" <?= ($edit['approval_rule'] ?? 'any') === 'any' ? 'checked' : '' ?>><span><b>Any one is enough</b><small>The first approval sends it on.</small></span></label>
          <label class="opt"><input type="radio" name="approval_rule" value="all" <?= ($edit['approval_rule'] ?? '') === 'all' ? 'checked' : '' ?>><span><b>Everyone approves</b><small>Waits for every approver.</small></span></label>
        </div>
        <p class="muted small hint">You can change this on each post when you approve it.</p>
      </fieldset>

      <?php $hasMeta = $edit && meta_configured() && ($mps = meta_pages()); $hasTt = $edit && function_exists('tt_configured') && tt_configured() && ($tts = tt_accounts()); $hasIg = $edit && ig_configured() && ($igs = ig_accounts()); $hasPz = $edit && pz_on(); ?>
      <?php if ($hasMeta || $hasTt || $hasIg || $hasPz): ?>
      <fieldset class="be-sec">
        <legend>Where approved posts go</legend>
        <?php if ($hasMeta): ?>
          <div class="field acc-field"><input type="hidden" name="meta_shown" value="1"><label for="b_meta"><span class="soc soc-facebook">Facebook</span> Page and its Instagram</label>
            <select id="b_meta" name="meta_page_id"><option value="">Not linked</option><?php foreach ($mps as $mp): ?><option value="<?= h($mp['page_id']) ?>"<?= (string)($edit['meta_page_id'] ?? '') === $mp['page_id'] ? ' selected' : '' ?>><?= h($mp['name'] . ($mp['ig_username'] ? ' (@' . $mp['ig_username'] . ')' : ', no Instagram')) ?></option><?php endforeach; ?></select></div>
        <?php endif; ?>
        <?php if ($hasIg): ?>
          <div class="field acc-field"><input type="hidden" name="ig_shown" value="1"><label for="b_ig"><span class="soc soc-instagram">Instagram</span> without a Facebook Page</label>
            <select id="b_ig" name="ig_account_id"><option value="">None (use the Page's Instagram)</option><?php foreach ($igs as $ia): ?><option value="<?= h($ia['ig_user_id']) ?>"<?= (string)($edit['ig_account_id'] ?? '') === $ia['ig_user_id'] ? ' selected' : '' ?>>@<?= h((string)$ia['username']) ?></option><?php endforeach; ?></select></div>
        <?php endif; ?>
        <?php if ($hasTt): ?>
          <div class="field acc-field"><input type="hidden" name="tt_shown" value="1"><label for="b_tt"><span class="soc soc-tiktok">TikTok</span> account</label>
            <select id="b_tt" name="tiktok_open_id"><option value="">Not linked</option><?php foreach ($tts as $ta): ?><option value="<?= h($ta['open_id']) ?>"<?= (string)($edit['tiktok_open_id'] ?? '') === $ta['open_id'] ? ' selected' : '' ?>><?= h(tt_label($ta)) ?></option><?php endforeach; ?></select></div>
        <?php endif; ?>
        <?php if ($hasPz): $mine = array_column(pz_brand_accounts((int)$edit['id']), 'id'); try { $pzl = pz_accounts(); $pze = null; } catch (Throwable $e) { $pzl = []; $pze = $e->getMessage(); } ?>
          <div class="field"><span class="lbl"><span class="soc soc-postzen">PostZen</span> accounts</span>
            <?php if ($pze): ?><p class="err-t small"><?= h($pze) ?></p>
            <?php elseif (!$pzl): ?><p class="muted small">No accounts connected in PostZen yet. Connect them at app.postzen.dev, then come back.</p>
            <?php else: ?><input type="hidden" name="pz_shown" value="1"><div class="pz-checks">
              <?php foreach ($pzl as $a): ?><label class="check"><input type="checkbox" name="pz_acc[]" value="<?= h($a['id']) ?>"<?= in_array($a['id'], $mine, true) ? ' checked' : '' ?>> <span><?= h(pz_platform_label($a['platform'])) ?> <span class="muted"><?= h($a['name'] . ($a['username'] && $a['username'] !== $a['name'] ? ' @' . $a['username'] : '') . ($a['profile'] ? ', ' . $a['profile'] : '')) ?></span><?= $a['status'] && $a['status'] !== 'connected' ? ' <span class="err-t small">(' . h($a['status']) . ')</span>' : '' ?></span></label><?php endforeach; ?></div>
            <?php endif; ?></div>
        <?php endif; ?>
      </fieldset>
      <?php endif; ?>

      <div class="be-foot">
        <?php if ($edit): ?><label class="check"><input type="checkbox" name="active" value="0" <?= $edit['active'] ? '' : 'checked' ?>> Hide this brand (finished client)</label><?php endif; ?>
        <button class="btn pri"><?= $edit ? 'Save changes' : 'Add brand' ?></button>
      </div>
    </form>

    <?php if ($edit): ?>
      <section class="card ap-card" id="approvers">
        <div class="ap-head"><h2>Client approvers <span class="count"><?= count(array_filter($apps, fn($a) => $a['active'])) ?></span></h2>
          <p class="muted small">Each gets their own approval link on WhatsApp. No login needed.</p></div>
        <?php if ($apps): ?><ul class="ap-list"><?php foreach ($apps as $a): $isE = $ea && (int)$ea['id'] === (int)$a['id']; ?>
          <li class="<?= $a['active'] ? '' : 'off' ?><?= $isE ? ' on' : '' ?>"><?= avatar($a['name'], 34) ?><div class="grow"><b><?= h($a['name']) ?></b><span class="muted small"><?= h(trim(($a['title'] ?: '') . ($a['title'] && $a['phone'] ? ', ' : '') . ($a['phone'] ?: ($a['title'] ? '' : 'No number')))) ?><?= $a['active'] ? '' : ' (no longer approves)' ?></span></div>
            <a class="btn sm" href="<?= h(url('settings', ['tab' => 'brands', 'edit' => $edit['id'], 'ap' => $a['id']])) ?>#ap-form" aria-label="Edit <?= h($a['name']) ?>"><?= icon('edit', 15) ?>Edit</a></li>
        <?php endforeach; ?></ul><?php else: ?><p class="bl-empty">No approvers yet. Add the person at the client who signs off the work.</p><?php endif; ?>
        <details class="ap-add" id="ap-form"<?= $ea || !$apps ? ' open' : '' ?>>
          <summary><?= icon($ea ? 'edit' : 'plus', 16) ?><?= $ea ? 'Edit ' . h($ea['name']) : 'Add an approver' ?></summary>
          <form method="post" class="form">
            <?= csrf_field() ?><input type="hidden" name="do" value="approver_save"><input type="hidden" name="brand_id" value="<?= (int)$edit['id'] ?>"><input type="hidden" name="id" value="<?= (int)($ea['id'] ?? 0) ?>">
            <div class="grid2"><div class="field"><label for="a_name">Name</label><input id="a_name" name="name" required value="<?= h($ea['name'] ?? '') ?>"></div>
              <div class="field"><label for="a_title">Role at the client</label><input id="a_title" name="title" placeholder="Marketing manager" value="<?= h($ea['title'] ?? '') ?>"></div></div>
            <div class="field"><label for="a_phone">WhatsApp number</label><input id="a_phone" name="phone" inputmode="tel" placeholder="077 123 4567" value="<?= h($ea['phone'] ?? '') ?>"></div>
            <?php if ($ea): ?><label class="check"><input type="checkbox" name="active" value="0" <?= $ea['active'] ? '' : 'checked' ?>> No longer approves</label><?php endif; ?>
            <div class="actions"><button class="btn pri"><?= $ea ? 'Save approver' : 'Add approver' ?></button><?php if ($ea): ?><a class="btn" href="<?= h(url('settings', ['tab' => 'brands', 'edit' => $edit['id']])) ?>#approvers">Cancel</a><?php endif; ?></div>
          </form>
        </details>
      </section>
    <?php endif; ?>

    <?php if ($edit && empty($edit['is_internal'])):
      $dj = (int)val('SELECT COUNT(*) FROM tasks WHERE brand_id = ?', [$edit['id']]);
      $dl = (int)val("SELECT COUNT(*) FROM users WHERE role = 'client' AND brand_id = ?", [$edit['id']]);
      $dc = (int)val('SELECT COUNT(*) FROM calendars WHERE brand_id = ?', [$edit['id']]); ?>
      <details class="card danger-card">
        <summary><?= icon('trash', 16) ?>Delete this brand</summary>
        <p class="small">This removes <?= h($edit['name']) ?> for good<?= $dj || $dl || $dc ? ', including:' : '.' ?></p>
        <?php if ($dj || $dl || $dc): ?><ul class="small"><?php if ($dj): ?><li><?= $dj ?> job<?= $dj === 1 ? '' : 's' ?> and their history, comments and approvals</li><?php endif; ?><?php if ($dc): ?><li><?= $dc ?> content calendar<?= $dc === 1 ? '' : 's' ?></li><?php endif; ?><?php if ($dl): ?><li><?= $dl ?> client login<?= $dl === 1 ? '' : 's' ?></li><?php endif; ?><li>its client chat and approvers</li></ul><?php endif; ?>
        <p class="small muted">Files already in Google Drive stay there. Signed agreements are kept. To keep the history instead, tick "Hide this brand" and save.</p>
        <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="do" value="brand_delete"><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
          <div class="field"><label for="dconf">Type <b><?= h($edit['name']) ?></b> to confirm</label><input id="dconf" name="confirm_name" autocomplete="off" required></div>
          <button class="btn danger">Delete brand</button></form>
      </details>
    <?php endif; ?>
   </div>
  </div>
<?php elseif ($tab === 'integrations'):
  $stat = fn(string $k, string $t): string => '<span class="stp stp-' . $k . '">' . h($t) . '</span>';
  $ctile = fn(string $l, string $c): string => '<span class="ctile" style="--c:' . $c . '" aria-hidden="true">' . $l . '</span>';
  $cs = (int)setting('cron_seen_at', '0');
?>
  <div class="set-grid conn-grid">
   <div class="stack-col">
    <section class="card pc" id="drive">
      <div class="pc-head"><?= $ctile('G', '#1E8E3E') ?><div class="grow"><h2>Google Drive</h2><p class="muted small">Where job files and monthly finals are kept.</p></div>
        <?= !drive_configured() ? $stat('off', 'Not set up') : (!drive_connected() ? $stat('warn', 'Not connected') : $stat('ok', 'Connected')) ?></div>
      <div class="pc-sec">
      <?php if (!drive_configured()): ?>
        <p class="small">Add your Google client ID and secret to <code>config.php</code> (setup guide, step 4), then come back here.</p>
        <p class="muted small">Redirect address to give Google: <code><?= h(drive_redirect_uri()) ?></code></p>
      <?php elseif (!drive_connected()): ?>
        <p class="small">Sign in with the company Google account that should own the files.</p>
        <a class="btn pri" href="<?= h(rtrim((string)cfg('app_url'), '/') . '/google_callback.php?start=1') ?>"><?= icon('folder', 16) ?>Connect Google Drive</a>
      <?php else: ?>
        <div class="kv"><span>Account</span><b><?= h((string)(setting('google_email') ?: 'Google account')) ?></b></div>
        <?php if (setting('drive_root_folder')): ?><p><a class="be-ag small" href="<?= h(drive_folder_link(setting('drive_root_folder'))) ?>" target="_blank" rel="noopener"><?= icon('folder', 16) ?>Open the app's Drive folder</a></p><?php endif; ?>
        <form method="post" class="form" id="driveLoc"><?= csrf_field() ?><input type="hidden" name="do" value="drive_folder">
          <div class="field"><label for="folder">Put the app's folder inside (optional)</label><input id="folder" name="folder" placeholder="Paste a Drive folder link" value="<?= h(setting('drive_parent_folder') ?? '') ?>" aria-describedby="folder_h">
          <p class="muted small hint-after" id="folder_h">Leave empty to use My Drive. Pick a folder the app created, or switch config to 'drive' for a shared drive.</p></div></form>
      <?php endif; ?>
      </div>
      <?php if (drive_configured() && drive_connected()): ?>
      <div class="pc-foot">
        <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="drive_disconnect"><button class="btn sm danger" data-confirm="Disconnect Google Drive? Uploads will stop until you reconnect.">Disconnect</button></form>
        <button class="btn pri" form="driveLoc">Save location</button>
      </div>
      <?php endif; ?>
    </section>

    <section class="card pc" id="cron">
      <div class="pc-head"><?= $ctile(icon('calendar', 18), '#475569') ?><div class="grow"><h2>Posting timer</h2><p class="muted small">Sends scheduled posts on time, even when nobody has the app open.</p></div>
        <?= $cs > time() - 900 ? $stat('ok', 'Running') : $stat('warn', 'Not running') ?></div>
      <div class="pc-sec">
        <p class="small"><?= $cs > time() - 900 ? 'Last ran ' . h(ago(date('Y-m-d H:i:s', $cs))) . '.' : 'Until it runs, posts only go out while someone has the app open.' ?></p>
        <p class="muted small">cPanel › Cron Jobs › Common settings: <b>Once per five minutes</b>. Command:</p>
        <pre class="code-box"><?= h(PHP_BINARY && preg_match('#/php[0-9.]*$#', PHP_BINARY) ? PHP_BINARY : '/usr/local/bin/php') ?> <?= h(APP_ROOT . '/cron.php') ?> &gt;/dev/null 2&gt;&amp;1</pre>
      </div>
    </section>

    <section class="card pc" id="ai">
      <div class="pc-head"><?= $ctile(icon('spark', 18), '#C2410C') ?><div class="grow"><h2>AI request reader</h2><p class="muted small">Paste a client's message on New request: the AI creates the job and sends it for brief approval.</p></div>
        <?= ai_configured() ? $stat('ok', ai_name()) : $stat('off', 'Not set up') ?></div>
      <div class="pc-sec">
      <?php if (ai_configured()): ?>
        <p class="small">Using <?= h(ai_name()) ?>, model <code><?= h(ai_model()) ?></code>. You and the managers see a "Paste the client's message" box at the top of New request.</p>
        <p class="muted small">To use a different model, add to config.php: <code><?= ai_provider() === 'openai' ? "'openai_model' => '…'," : "'ai_model' => '…'," ?></code></p>
      <?php else: ?>
        <p class="small">ChatGPT: create a key at <b>platform.openai.com</b> › API keys (with credit under Billing), then add this line to <code>config.php</code>:</p>
        <pre class="code-box">'openai_api_key' => 'YOUR OPENAI API KEY',</pre>
        <p class="muted small">Claude works too: use <code>'anthropic_api_key'</code> instead. Type the key into config.php yourself. Don't send it in chat or email.</p>
      <?php endif; ?>
      </div>
    </section>

    <?php $slow = is_file(APP_ROOT . '/storage/slow.log') ? array_reverse(array_slice(file(APP_ROOT . '/storage/slow.log', FILE_IGNORE_NEW_LINES) ?: [], -15)) : []; ?>
    <section class="card pc" id="slow">
      <div class="pc-head"><?= $ctile(icon('event', 18), '#B91C1C') ?><div class="grow"><h2>Slow pages</h2><p class="muted small">Pages that took over 6 seconds, and what they were waiting for. Send me a screenshot if the app hangs.</p></div>
        <?= $slow ? $stat('warn', count($slow) . ' recent') : $stat('ok', 'None') ?></div>
      <?php if ($slow): ?><ul class="acc-rows slow-list"><?php foreach ($slow as $ln): $x = json_decode($ln, true); if (!$x) continue; ?>
        <li><span class="grow"><b><?= h((string)$x['secs']) ?> s</b> · <?= h(date('j M, g:i a', strtotime((string)$x['at']))) ?><?= !empty($x['do']) ? ' · ' . h((string)$x['do']) : '' ?>
          <span class="muted small"><?= h((string)$x['page']) ?><?= isset($x['session_wait']) && $x['session_wait'] >= 1 ? ' · waited ' . h((string)$x['session_wait']) . ' s for the login' : '' ?><?= !empty($x['calls']) ? ' · ' . h(implode(', ', (array)$x['calls'])) : '' ?><?= isset($x['early_finish']) && !$x['early_finish'] ? ' · server can\'t finish early' : '' ?></span></span></li>
      <?php endforeach; ?></ul><?php else: ?><div class="pc-sec"><p class="muted small">Nothing slow recorded.</p></div><?php endif; ?>
    </section>

    <section class="card pc" id="clientchat">
      <?php $ccOn = client_chat_on(); ?>
      <div class="pc-head"><?= $ctile(icon('chat', 18), '#64748B') ?><div class="grow"><h2>Client chat</h2><p class="muted small">Chat between the team and client logins, per brand.</p></div>
        <?= $ccOn ? $stat('ok', 'On') : $stat('off', 'Archived') ?></div>
      <div class="pc-sec"><p class="small"><?= $ccOn ? 'Shown in the menu for the team and for client logins.' : 'Hidden from the menu for everyone. Old messages are kept, and you can still read them.' ?></p></div>
      <div class="pc-foot"><?php if (!$ccOn): ?><a class="btn sm" href="<?= h(url('chat')) ?>">Read old messages</a><?php endif; ?><span class="grow"></span>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="client_chat"><input type="hidden" name="on" value="<?= $ccOn ? '0' : '1' ?>"><button class="btn sm<?= $ccOn ? '' : ' pri' ?>"><?= $ccOn ? 'Archive client chat' : 'Turn client chat back on' ?></button></form></div>
    </section>

    <section class="card pc" id="whatsapp">
      <div class="pc-head"><?= $ctile('W', '#15803D') ?><div class="grow"><h2>WhatsApp alerts</h2><p class="muted small">Sends alerts to the team and approval links to clients.</p></div>
        <?= wa_enabled() ? $stat('ok', 'On') : $stat('off', 'Off') ?></div>
      <div class="pc-sec">
      <?php if (wa_enabled()): ?>
        <p class="small">Templates: <code><?= h(cfg('whatsapp_template_team')) ?></code> and <code><?= h(cfg('whatsapp_template_client')) ?></code>.</p>
      <?php else: ?>
        <p class="small">Everything still works: alerts are listed under WhatsApp alerts, and you share client links with the Copy or WhatsApp buttons on each post.</p>
        <p class="muted small">To send alerts automatically, follow step 5 of the setup guide and set <code>whatsapp_enabled</code> to true in config.php.</p>
      <?php endif; ?>
      </div>
      <?php if (wa_enabled()): ?><div class="pc-foot"><span class="muted small grow">Goes to <?= h($u['phone'] ?: 'your number (add one in People)') ?></span>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="wa_test"><button class="btn sm">Send me a test</button></form></div><?php endif; ?>
    </section>
   </div>

   <div class="stack-col">
    <section class="card pc" id="meta">
      <?php $mps = meta_configured() ? meta_pages() : []; ?>
      <div class="pc-head"><?= $ctile('f', '#1D4ED8') ?><div class="grow"><h2>Facebook and Instagram</h2><p class="muted small"><?= $mps && setting('meta_connected_as') ? 'Connected as ' . h(setting('meta_connected_as')) . '.' : 'Posts approved work to clients\' Pages and their Instagram.' ?></p></div>
        <?= !meta_configured() ? $stat('off', 'Not set up') : ($mps ? $stat('ok', count($mps) . ' Page' . (count($mps) === 1 ? '' : 's')) : $stat('warn', 'Not connected')) ?></div>
      <?php if (!meta_configured()): ?>
        <div class="pc-sec"><p class="small">Create a Meta developer app (see the setup guide), then add these lines to <code>config.php</code>:</p>
        <pre class="code-box">'meta_app_id'     => 'YOUR APP ID',
'meta_app_secret' => 'YOUR APP SECRET',
'meta_config_id'  => 'YOUR LOGIN CONFIGURATION ID',</pre></div>
      <?php else: ?>
        <?php if ($mps): ?><ul class="acc-rows"><?php foreach ($mps as $mp): ?><li><span class="grow"><b><?= h($mp['name']) ?></b></span><?= $mp['ig_username'] ? '<span class="soc soc-instagram">@' . h($mp['ig_username']) . '</span>' : '<span class="muted small">No Instagram linked</span>' ?></li><?php endforeach; ?></ul>
          <p class="pc-note muted small">Link each brand to its Page in Brands and approvers. Added a new Page? Connect again and tick it.</p>
        <?php else: ?><div class="pc-sec"><p class="small">Connect with the Facebook account that manages your clients' Pages.</p></div><?php endif; ?>
      <?php endif; ?>
      <h3 class="pc-sub">Instagram accounts without a Facebook Page</h3>
      <?php if (!ig_configured()): ?>
        <div class="pc-sec"><p class="small">In the Meta app: Use cases › Instagram › <b>API setup with Instagram login</b>. Copy the <b>Instagram app ID</b> and <b>Instagram app secret</b> into <code>config.php</code>:</p>
        <pre class="code-box">'meta_ig_app_id'     => 'INSTAGRAM APP ID',
'meta_ig_app_secret' => 'INSTAGRAM APP SECRET',</pre>
        <p class="muted small">Redirect URI to give Meta: <code><?= h(ig_redirect_uri()) ?></code></p></div>
      <?php else: $igs = ig_accounts(); ?>
        <?php if ($igs): ?><ul class="acc-rows"><?php foreach ($igs as $ia): ?><li><span class="grow"><b>@<?= h((string)$ia['username']) ?></b><span class="muted small">Key renews by itself<?= $ia['expires_at'] ? ', valid to ' . h(date('j M', strtotime((string)$ia['expires_at']))) : '' ?></span></span>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="ig_remove"><input type="hidden" name="ig" value="<?= h($ia['ig_user_id']) ?>"><button class="btn sm danger" data-confirm="Remove @<?= h((string)$ia['username']) ?>? Its scheduled posts will fail.">Remove</button></form></li><?php endforeach; ?></ul>
        <?php else: ?><div class="pc-sec"><p class="muted small">None yet. Log in with the client's Instagram, one account at a time.</p></div><?php endif; ?>
      <?php endif; ?>
      <?php if (meta_configured() || ig_configured()): ?>
      <div class="pc-foot">
        <?php if ($mps): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="meta_disconnect"><button class="btn sm danger" data-confirm="Disconnect Facebook? The saved Page keys are deleted and scheduled posts will fail.">Disconnect</button></form><?php endif; ?>
        <span class="grow"></span>
        <?php if (ig_configured()): ?><a class="btn sm" href="<?= h(rtrim((string)cfg('app_url'), '/') . '/ig_callback.php?start=1') ?>"><?= icon('plus', 15) ?>Instagram account</a><?php endif; ?>
        <?php if (meta_configured()): ?><a class="btn sm pri" href="<?= h(rtrim((string)cfg('app_url'), '/') . '/meta_callback.php?start=1') ?>"><?= $mps ? 'Connect again or add Pages' : 'Connect Facebook' ?></a><?php endif; ?>
      </div>
      <?php endif; ?>
      <details class="pc-tech"><summary>Addresses to give Meta</summary>
        <p class="small">Facebook Login (Valid OAuth Redirect URI): <code><?= h(meta_redirect_uri()) ?></code></p>
        <p class="small">Instagram login (redirect URI): <code><?= h(ig_redirect_uri()) ?></code></p></details>
    </section>

    <section class="card pc" id="tiktok">
      <?php $tts = tt_configured() ? tt_accounts() : []; ?>
      <div class="pc-head"><?= $ctile('T', '#0F172A') ?><div class="grow"><h2>TikTok</h2><p class="muted small">Posts to each client's TikTok with their own login.</p></div>
        <?= !tt_configured() ? $stat('off', 'Not set up') : ($tts ? $stat('ok', count($tts) . ' account' . (count($tts) === 1 ? '' : 's')) : $stat('warn', 'No accounts')) ?></div>
      <?php if (!tt_configured()): ?>
        <div class="pc-sec"><p class="small">Create a TikTok developer app (see the setup guide), then add to <code>config.php</code>:</p>
        <pre class="code-box">'tiktok_client_key'    => 'CLIENT KEY',
'tiktok_client_secret' => 'CLIENT SECRET',</pre></div>
      <?php else: ?>
        <?php if ($tts): ?><ul class="acc-rows"><?php foreach ($tts as $ta): ?><li><span class="grow"><b><?= h(tt_label($ta)) ?></b></span>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="tt_remove"><input type="hidden" name="tt" value="<?= h($ta['open_id']) ?>"><button class="btn sm danger" data-confirm="Remove this TikTok account? Its scheduled posts will fail.">Remove</button></form></li><?php endforeach; ?></ul><?php endif; ?>
        <p class="pc-note muted small">Until TikTok approves our app, posts can only go to private accounts, as "Only me".</p>
        <div class="pc-foot"><span class="grow"></span><a class="btn sm pri" href="<?= h(rtrim((string)cfg('app_url'), '/') . '/tt_callback.php?start=1') ?>"><?= icon('plus', 15) ?>Connect a TikTok account</a></div>
      <?php endif; ?>
      <details class="pc-tech"><summary>Address to give TikTok</summary><p class="small">Redirect URI: <code><?= h(tt_redirect_uri()) ?></code></p></details>
    </section>

    <section class="card pc" id="postzen">
      <?php $pzList = []; $pzErr = null; if (pz_on()) { try { $pzList = pz_accounts(get('pzr') === '1'); } catch (Throwable $e) { $pzErr = $e->getMessage(); } } ?>
      <div class="pc-head"><?= $ctile('P', '#6D28D9') ?><div class="grow"><h2>PostZen</h2><p class="muted small">Another way to schedule posts, through a PostZen account.</p></div>
        <?= !pz_on() ? $stat('off', 'Not connected') : ($pzErr ? $stat('bad', 'Problem') : $stat('ok', count($pzList) . ' account' . (count($pzList) === 1 ? '' : 's'))) ?></div>
      <?php if ($pzErr): ?><div class="pc-sec"><p class="err-t small"><?= h($pzErr) ?></p></div>
      <?php elseif ($pzList): ?><ul class="acc-rows"><?php foreach ($pzList as $a): ?><li><span class="grow"><b><?= h($a['name'] ?: $a['username']) ?></b></span><span class="muted small"><?= h(pz_platform_label($a['platform'])) ?></span><?= $a['status'] && $a['status'] !== 'connected' ? ' <span class="stp stp-bad">' . h($a['status']) . '</span>' : '' ?></li><?php endforeach; ?></ul>
        <p class="pc-note muted small">Pick each brand's accounts in Brands and approvers. <a href="<?= h(url('settings', ['tab' => 'integrations', 'pzr' => 1])) ?>#postzen">Refresh the list</a></p>
      <?php elseif (!pz_on()): ?><div class="pc-sec"><p class="small">Create an API key at <b>app.postzen.dev</b> › API keys (read and write), connect the brand's accounts there, then paste the key here.</p></div><?php endif; ?>
      <form method="post" class="form pc-sec" autocomplete="off" id="pzForm"><?= csrf_field() ?><input type="hidden" name="do" value="pz_save">
        <div class="field"><label for="pzk">API key</label><input id="pzk" name="pz_key" type="password" autocomplete="new-password" placeholder="<?= pz_on() ? 'Saved. Paste a new key to change it' : 'Paste the PostZen API key' ?>"></div></form>
      <div class="pc-foot"><?php if (pz_on()): ?><button class="btn sm danger" form="pzForm" name="pz_remove" value="1" data-confirm="Disconnect PostZen? Scheduled posts stay scheduled in PostZen.">Disconnect</button><?php endif; ?><span class="grow"></span><button class="btn sm pri" form="pzForm">Save key</button></div>
    </section>
   </div>
  </div>
<?php endif; ?>
<?php if ($tab === 'agreements'): $A = agency_info(); $M = mail_settings(); $pk = (int)get('pkg') ? row('SELECT * FROM packages WHERE id = ?', [(int)get('pkg')]) : null; $newPkg = get('pkg') === 'new';
  $stat = fn(string $k, string $t): string => '<span class="stp stp-' . $k . '">' . h($t) . '</span>';
  $hasSig = $A['sig'] && is_file(agreement_dir() . '/' . $A['sig']); ?>
  <div class="set-grid sg-even">
    <form method="post" class="card form pc" id="agDetails"><?= csrf_field() ?><input type="hidden" name="do" value="ag_details">
      <div class="pc-head"><?= icon('sign', 22) ?><div class="grow"><h2>Who signs for the agency</h2><p class="muted small">Shown on every agreement, above your signature.</p></div>
        <?= $hasSig ? $stat('ok', 'Signature saved') : $stat('warn', 'No signature') ?></div>
      <div class="pc-sec">
        <div class="grid2"><div class="field"><label for="asn">Name</label><input id="asn" name="agency_signer" value="<?= h($A['signer']) ?>"></div><div class="field"><label for="ast">Designation</label><input id="ast" name="agency_signer_title" value="<?= h($A['signer_title']) ?>"></div></div>
        <div class="grid2"><div class="field"><label for="aem">Email on the agreement</label><input id="aem" name="agency_email" type="email" value="<?= h($A['email']) ?>" aria-describedby="aem_h"><small class="muted" id="aem_h">Also gets a copy of every signed agreement.</small></div><div class="field"><label for="aph">Phone on the agreement</label><input id="aph" name="agency_phone" value="<?= h($A['phone']) ?>"></div></div>
      </div>
      <div class="pc-sec">
        <?php if ($hasSig): ?>
          <span class="lbl">Saved signature</span><div class="sig-saved"><img src="<?= h(sig_data_url($A['sig'])) ?>" alt="Saved signature"></div>
          <div class="sig-acts"><label class="check"><input type="checkbox" name="remove_sig" value="1"> Remove it</label>
          <details class="sig-new"><summary class="link">Draw a new one</summary><?= sigpad_html('sig', 'New signature') ?></details></div>
        <?php else: ?><?= sigpad_html('sig', 'Your signature (used when you sign agreements)') ?><?php endif; ?>
      </div>
      <div class="pc-foot"><span class="grow"></span><button class="btn pri">Save</button></div>
    </form>

    <section class="card pc" id="email">
      <div class="pc-head"><?= icon('send', 22) ?><div class="grow"><h2>Email</h2><p class="muted small">Sends the signing link and the signed PDF.</p></div>
        <?= mail_ready() ? $stat('ok', 'Ready') : $stat('warn', 'Not set up') ?></div>
      <form method="post" class="form" autocomplete="off" id="mailForm"><?= csrf_field() ?><input type="hidden" name="do" value="mail_save">
        <div class="pc-sec">
          <div class="grid2"><div class="field"><label for="mfa">Send from</label><input id="mfa" name="mail_from" type="email" value="<?= h($M['from']) ?>" placeholder="agreements@thedifferencedigital.com"></div><div class="field"><label for="mfn">Sender name</label><input id="mfn" name="mail_from_name" value="<?= h($M['from_name']) ?>"></div></div>
        </div>
        <div class="pc-sec">
          <p class="muted small sec-note">Server details: cPanel › Email Accounts › Connect Devices.</p>
          <div class="mail-srv"><div class="field"><label for="msh">Outgoing server (SMTP)</label><input id="msh" name="smtp_host" value="<?= h($M['host']) ?>" placeholder="mail.thedifferencedigital.com"></div>
            <div class="field"><label for="mss">Security</label><select id="mss" name="smtp_secure"><?php foreach (['ssl' => 'SSL', 'tls' => 'TLS', 'none' => 'None'] as $k => $l): ?><option value="<?= $k ?>"<?= $M['secure'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
            <div class="field"><label for="msp">Port</label><input id="msp" name="smtp_port" type="number" value="<?= h((string)$M['port']) ?>"></div></div>
          <div class="grid2"><div class="field"><label for="msu">Username</label><input id="msu" name="smtp_user" value="<?= h($M['user']) ?>" autocomplete="off" placeholder="Usually the full email address"></div>
            <div class="field"><label for="msw">Password</label><input id="msw" name="smtp_pass" type="password" autocomplete="new-password" placeholder="<?= $M['pass'] !== '' ? 'Saved. Type to change it' : '' ?>"></div></div>
        </div>
      </form>
      <div class="pc-foot">
        <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="mail_test"><button class="btn sm" title="Goes to <?= h($u['email']) ?>">Send me a test</button></form>
        <span class="grow muted small">Test goes to <?= h($u['email']) ?></span>
        <button class="btn pri" form="mailForm">Save</button>
      </div>
    </section>

    <section class="card pc pk-card" id="packages">
      <div class="pc-head"><?= icon('list', 22) ?><div class="grow"><h2>Packages <span class="count"><?= count(packages_all(true)) ?></span></h2><p class="muted small">Picking one on the agreement form fills in the scope, platforms and monthly fee.</p></div>
        <a class="btn sm pri" href="<?= h(url('settings', ['tab' => 'agreements', 'pkg' => 'new'])) ?>#pkgForm"><?= icon('plus', 16) ?>Add package</a></div>
      <div class="pk-groups">
        <?php $grp = []; foreach (packages_all(false) as $p) $grp[$p['grp']][] = $p; foreach ($grp as $gName => $list): ?>
          <div class="pk-group"><h3 class="pc-group"><?= h($gName) ?></h3>
            <ul class="pk-list"><?php foreach ($list as $p): $on = $pk && (int)$pk['id'] === (int)$p['id']; ?>
              <li class="<?= $p['active'] ? '' : 'off' ?><?= $on ? ' on' : '' ?>"><a href="<?= h(url('settings', ['tab' => 'agreements', 'pkg' => $p['id']])) ?>#pkgForm"<?= $on ? ' aria-current="true"' : '' ?>>
                <span class="pk-name"><?= h($p['name']) ?><?= $p['active'] ? '' : ' <span class="tag">Hidden</span>' ?></span>
                <span class="pk-fee">LKR <?= number_format((float)$p['price']) ?></span>
                <span class="pk-plat muted small"><?= h($p['platforms']) ?></span></a></li>
            <?php endforeach; ?></ul></div>
        <?php endforeach; ?>
      </div>
      <?php if ($pk || $newPkg): ?>
        <form method="post" class="form pkg-form pc-sec" id="pkgForm"><?= csrf_field() ?><input type="hidden" name="do" value="pkg_save"><input type="hidden" name="id" value="<?= (int)($pk['id'] ?? 0) ?>">
          <h3><?= $pk ? 'Edit ' . h($pk['grp'] . ': ' . $pk['name']) : 'New package' ?></h3>
          <div class="grid3"><div class="field"><label for="pg">Group</label><input id="pg" name="grp" list="pgroups" required value="<?= h($pk['grp'] ?? '') ?>"><datalist id="pgroups"><?php foreach (array_keys($grp) as $x): ?><option value="<?= h($x) ?>"><?php endforeach; ?></datalist></div>
            <div class="field"><label for="pn">Name</label><input id="pn" name="name" required value="<?= h($pk['name'] ?? '') ?>" placeholder="Basic"></div>
            <div class="field"><label for="pp">Fee per month (LKR)</label><input id="pp" name="price" required inputmode="decimal" value="<?= $pk ? h(number_format((float)$pk['price'])) : '' ?>"></div></div>
          <div class="grid2"><div class="field"><label for="ppl">Platforms</label><input id="ppl" name="platforms" required value="<?= h($pk['platforms'] ?? 'Facebook, Instagram, TikTok') ?>"><small class="muted">Separate with commas.</small></div>
            <div class="field"><label for="pso">Order</label><input id="pso" name="sort" type="number" value="<?= (int)($pk['sort'] ?? 999) ?>"></div></div>
          <div class="field"><label for="psc">Scope of work</label><textarea id="psc" name="scope" rows="11" required><?= h($pk['scope'] ?? '') ?></textarea><small class="muted">One item per line. Start a line with two spaces to make it a sub-point.</small></div>
          <label class="check"><input type="checkbox" name="active" value="0"<?= $pk && !$pk['active'] ? ' checked' : '' ?>> Hide from the agreement form</label>
        </form>
        <div class="pc-foot">
          <?php if ($pk): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="pkg_delete"><input type="hidden" name="id" value="<?= (int)$pk['id'] ?>"><button class="btn sm danger" data-confirm="Delete this package?">Delete package</button></form><?php endif; ?>
          <span class="grow"></span><a class="btn sm" href="<?= h(url('settings', ['tab' => 'agreements'])) ?>#packages">Close</a><button class="btn pri" form="pkgForm">Save package</button>
        </div>
      <?php endif; ?>
    </section>
  </div>
  <script src="<?= h(asset('sigpad.js')) ?>" defer></script>
<?php endif;
page_end();
