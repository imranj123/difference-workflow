<?php
// Client onboarding: draft the agreement → we sign and send → client signs → PDF emailed → set up the brand.
$u = require_role('admin');
$isAdmin = $u['role'] === 'admin';
$id = (int)(post('id') ?: get('id'));
$a = $id ? agreement_get($id) : null;
if ($id && !$a) { flash('That agreement was not found.', 'err'); redirect(url('onboard')); }
$PLATS = ['Facebook', 'Instagram', 'TikTok', 'YouTube', 'LinkedIn'];

if (is_post()) {
    check_csrf();
    $do = post('do');
    $back = fn() => redirect(url('onboard', ['id' => $a['id'] ?? $id]));
    try {
        $admin = function () use ($isAdmin) { if (!$isAdmin) throw new RuntimeException('Only the account lead can do that.'); };
        switch ($do) {
            case 'save':
                if ($a && $a['status'] !== 'draft') throw new RuntimeException('This agreement was already sent. Withdraw it first to make changes.');
                $plats = array_values(array_intersect($PLATS, (array)($_POST['plat'] ?? [])));
                foreach (array_filter(array_map('trim', explode(',', post('plat_other')))) as $o) $plats[] = mb_substr($o, 0, 40);
                $f = [
                    'company_name' => post('company_name'), 'country' => mb_substr(post('country') ?: 'Sri Lanka', 0, 60), 'brand_name' => post('brand_name'), 'address' => post('address'),
                    'agreement_date' => post('agreement_date'), 'start_date' => post('start_date'), 'end_date' => post('end_date'),
                    'platforms' => implode(', ', $plats), 'scope' => trim(str_replace("\r", '', (string)($_POST['scope'] ?? ''))),
                    'cost' => (float)str_replace(',', '', post('cost')), 'pay_day' => (int)post('pay_day'), 'invoice_day' => (int)post('invoice_day'),
                    'contact_name' => post('contact_name') ?: null, 'contact_email' => mb_strtolower(post('contact_email')) ?: null, 'contact_phone' => post('contact_phone') ?: null,
                    'package_id' => (int)post('package_id') ?: null,
                ];
                $pk = $f['package_id'] ? row('SELECT * FROM packages WHERE id = ?', [$f['package_id']]) : null;
                $f['package_name'] = $pk ? $pk['grp'] . ' – ' . $pk['name'] : null;
                if (!$pk) {
                    $f['package_id'] = null;
                    $cname = mb_substr(post('custom_name'), 0, 80);
                    if ($cname !== '') $f['package_name'] = 'Custom – ' . $cname;
                }
                foreach (['company_name' => 'the company\'s registered name', 'brand_name' => 'the brand name', 'address' => 'the registered address'] as $k => $l) if ($f[$k] === '') throw new RuntimeException("Enter $l.");
                foreach (['agreement_date', 'start_date', 'end_date'] as $k) if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f[$k]) || !strtotime($f[$k])) throw new RuntimeException('Check the dates.');
                if ($f['end_date'] <= $f['start_date']) throw new RuntimeException('The end date must be after the start date.');
                if (!$plats) throw new RuntimeException('Pick at least one platform.');
                if ($f['scope'] === '') throw new RuntimeException('Write the scope of work.');
                if ($f['cost'] <= 0) throw new RuntimeException('Enter the monthly fee.');
                if ($f['pay_day'] < 1 || $f['pay_day'] > 31 || $f['invoice_day'] < 1 || $f['invoice_day'] > 31) throw new RuntimeException('Payment and invoice days must be between 1 and 31.');
                if (!$pk && post('save_package') && $isAdmin) {
                    if (empty($cname)) throw new RuntimeException('Give the custom package a name to save it for other clients.');
                    q('INSERT INTO packages (grp, name, price, platforms, scope, sort, active) VALUES (?, ?, ?, ?, ?, ?, 1)', ['Custom packages', $cname, $f['cost'], $f['platforms'], $f['scope'], 900 + (int)val('SELECT COUNT(*) FROM packages')]);
                    $f['package_id'] = (int)db()->lastInsertId(); $f['package_name'] = 'Custom packages – ' . $cname;
                }
                if ($f['contact_email'] && !filter_var($f['contact_email'], FILTER_VALIDATE_EMAIL)) throw new RuntimeException('That client email address doesn\'t look right.');
                if ($a) {
                    q('UPDATE agreements SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($f))) . ' WHERE id = ?', [...array_values($f), $a['id']]);
                    $id = (int)$a['id']; flash('Draft saved.');
                } else {
                    $f['token'] = token(24); $f['created_by'] = $u['id'];
                    q('INSERT INTO agreements (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')', array_values($f));
                    $id = (int)db()->lastInsertId(); flash('Draft saved. Check the preview, then sign and send it.' . ($isAdmin ? '' : ' The account lead signs and sends it.'));
                    if (!$isAdmin) foreach (rows("SELECT * FROM users WHERE role = 'admin' AND active = 1") as $ad) notify_popup((int)$ad['id'], null, 'Agreement ready to sign: ' . $f['brand_name'], $u['name'] . ' drafted it. Open Client onboarding to review, sign and send.', url('onboard', ['id' => $id]));
                }
                redirect(url('onboard', ['id' => $id]));

            case 'sign_send':
                $admin(); if ($a['status'] !== 'draft') throw new RuntimeException('This agreement is not a draft.');
                if (!$a['contact_email']) throw new RuntimeException('Add the client contact\'s email first (Edit). The signed copy is emailed there.');
                if (post('read') !== '1') throw new RuntimeException('Tick the box to confirm you have read the agreement.');
                $saved = setting('agency_signature');
                if (($_POST['sig'] ?? '') !== '') {
                    $saved = save_signature_png((string)$_POST['sig'], 'agency');
                    if (post('keep_sig') === '1') set_setting('agency_signature', $saved);
                }
                if (!$saved || !is_file(agreement_dir() . '/' . $saved)) throw new RuntimeException('Draw your signature first.');
                $copy = 'agency-' . bin2hex(random_bytes(8)) . '.png';
                copy(agreement_dir() . '/' . $saved, agreement_dir() . '/' . $copy);
                $A = agency_info();
                q("UPDATE agreements SET status = 'sent', token = ?, agency_sig = ?, agency_signer = ?, agency_title = ?, agency_signed_at = NOW(), agency_signed_by = ?, sent_at = NOW(), viewed_at = NULL WHERE id = ?",
                    [token(24), $copy, $A['signer'], $A['signer_title'], $u['id'], $a['id']]);
                $a = agreement_get((int)$a['id']);
                q('UPDATE agreements SET doc_hash = ? WHERE id = ?', [agreement_hash($a), $a['id']]);
                $msg = 'Signed. ';
                if (mail_ready()) {
                    try { agreement_send_link($a); $msg .= 'The signing link was emailed to ' . $a['contact_email'] . '.'; }
                    catch (Throwable $e) { $msg .= 'The email could not be sent (' . $e->getMessage() . '). Copy the link below and send it on WhatsApp instead.'; }
                } else $msg .= 'Copy the signing link below and send it to the client.';
                flash($msg); $back();

            case 'email_link':
                $admin(); if ($a['status'] !== 'sent') throw new RuntimeException('This agreement is not waiting for a signature.');
                agreement_send_link($a); flash('Emailed the signing link to ' . $a['contact_email'] . '.'); $back();

            case 'withdraw':
                $admin(); if ($a['status'] !== 'sent') throw new RuntimeException('Only a sent agreement can be withdrawn.');
                q("UPDATE agreements SET status = 'draft', token = ?, agency_sig = NULL, agency_signed_at = NULL, agency_signed_by = NULL, sent_at = NULL, viewed_at = NULL, doc_hash = NULL WHERE id = ?", [token(24), $a['id']]);
                flash('Withdrawn. The old link no longer works. Edit it, then sign and send again.'); $back();

            case 'cancel':
                $admin(); if (!in_array($a['status'], ['draft', 'sent'], true)) throw new RuntimeException('This agreement can\'t be cancelled.');
                q("UPDATE agreements SET status = 'cancelled', token = ? WHERE id = ?", [token(24), $a['id']]);
                flash('Cancelled. The signing link no longer works.'); $back();

            case 'delete':
                $admin(); if (!in_array($a['status'], ['draft', 'cancelled'], true)) throw new RuntimeException('Signed or sent agreements can\'t be deleted.');
                foreach (['agency_sig', 'client_sig', 'pdf_file'] as $k) if ($a[$k]) @unlink(agreement_dir() . '/' . basename($a[$k]));
                q('DELETE FROM agreements WHERE id = ?', [$a['id']]);
                flash('Deleted.'); redirect(url('onboard'));

            case 'resend_signed':
                $admin(); if ($a['status'] !== 'signed' || !$a['pdf_file']) throw new RuntimeException('There is no signed copy yet.');
                $err = agreement_email_signed($a, (string)file_get_contents(agreement_dir() . '/' . basename($a['pdf_file'])), agreement_pdf_name($a));
                if ($err) throw new RuntimeException('The email could not be sent: ' . $err);
                flash('Emailed the signed copy to ' . $a['contact_email'] . '.'); $back();

            case 'setup_brand':
                $admin(); if ($a['status'] !== 'signed') throw new RuntimeException('The client has not signed yet.');
                if ($a['brand_id']) throw new RuntimeException('The brand is already set up.');
                $name = post('name'); if ($name === '') throw new RuntimeException('Give the brand a name.');
                $existing = (int)post('existing');
                $mgr = (int)post('manager_id') ?: null;
                if ($mgr && !val("SELECT id FROM users WHERE id = ? AND role IN ('manager','admin') AND active = 1", [$mgr])) $mgr = null;
                $cycle = max(1, min(28, (int)post('cycle_day') ?: 1));
                $login = post('login') === '1';
                $pass = (string)($_POST['password'] ?? '');
                if ($login) {
                    if (!filter_var($a['contact_email'], FILTER_VALIDATE_EMAIL)) throw new RuntimeException('There is no client email for the login.');
                    if (mb_strlen($pass) < 8) throw new RuntimeException('The client login password needs at least 8 characters.');
                    if (val('SELECT id FROM users WHERE email = ?', [$a['contact_email']])) throw new RuntimeException($a['contact_email'] . ' already has a login. Untick "Create a client login".');
                }
                db()->beginTransaction();
                try {
                    if ($existing && row('SELECT id FROM brands WHERE id = ?', [$existing])) {
                        $bid = $existing;
                        q('UPDATE brands SET manager_id = COALESCE(?, manager_id), active = 1 WHERE id = ?', [$mgr, $bid]);
                    } else {
                        q('INSERT INTO brands (name, color, approval_rule, cycle_day, manager_id) VALUES (?, ?, ?, ?, ?)', [$name, safe_color(post('color')), post('approval_rule') === 'all' ? 'all' : 'any', $cycle, $mgr]);
                        $bid = (int)db()->lastInsertId();
                    }
                    $appr = post('approver_name');
                    if ($appr !== '') q('INSERT INTO approvers (brand_id, name, title, phone) VALUES (?, ?, ?, ?)', [$bid, $appr, post('approver_title') ?: null, post('approver_phone') ?: null]);
                    if ($login) q("INSERT INTO users (name, email, phone, role, brand_id, pass_hash) VALUES (?, ?, ?, 'client', ?, ?)", [$a['client_name'] ?: ($a['contact_name'] ?: $name), $a['contact_email'], $a['contact_phone'], $bid, password_hash($pass, PASSWORD_DEFAULT)]);
                    q('UPDATE agreements SET brand_id = ? WHERE id = ?', [$bid, $a['id']]);
                    db()->commit();
                } catch (Throwable $e) { db()->rollBack(); throw $e; }
                if (isset($_FILES['logo']) && $_FILES['logo']['error'] !== UPLOAD_ERR_NO_FILE) {
                    try { save_brand_logo($bid, $_FILES['logo']); } catch (RuntimeException $e) { flash('Brand set up, but the logo was not saved: ' . $e->getMessage(), 'err'); }
                }
                if ($mgr && $mgr !== (int)$u['id']) { alert_user(user_get($mgr), "You're the manager for the new brand $name. " . url('board', ['brand' => $bid])); }
                flash($name . ' is set up' . ($login ? '. Send the client their login: ' . $a['contact_email'] . ' and the password you chose.' : '.'));
                $back();
        }
    } catch (RuntimeException $e) {
        flash($e->getMessage(), 'err');
        if ($do === 'save') { session_resume(); $_SESSION['ag_form'] = $_POST; redirect(url('onboard', $a ? ['id' => $a['id'], 'edit' => 1] : ['new' => 1])); }
        $back();
    }
}

$editing = ($a && get('edit') && $a['status'] === 'draft') || (!$a && get('new'));
$title = $editing ? ($a ? 'Edit agreement' : 'New agreement') : ($a ? $a['brand_name'] : 'Client onboarding');
page_start($title, 'onboard');

if ($editing):
    $pkgs = packages_all();
    $v = $_SESSION['ag_form'] ?? null; unset($_SESSION['ag_form']);
    $val = function (string $k, $def = '') use ($v, $a) { return $v[$k] ?? ($a[$k] ?? $def); };
    $start = date('Y-m-d', strtotime('first day of next month'));
    $plats = $v ? (array)($v['plat'] ?? []) : array_map('trim', explode(',', (string)($a['platforms'] ?? 'Facebook, Instagram, TikTok')));
    $other = $v['plat_other'] ?? implode(', ', array_diff($plats, $PLATS));
    $groups = [];
    foreach ($pkgs as $p) $groups[$p['grp']][] = $p;
?>
<header class="top"><div class="grow"><a class="back" href="<?= h($a ? url('onboard', ['id' => $a['id']]) : url('onboard')) ?>">&#8249; <?= $a ? 'Back to the agreement' : 'Client onboarding' ?></a><h1><?= h($title) ?></h1><p class="muted small">Only the parts below change. Everything else is the standard Social Media Agreement.</p></div></header>
<form method="post" class="ag-form" id="agForm"><?= csrf_field() ?><input type="hidden" name="do" value="save"><?php if ($a): ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><?php endif; ?>
  <section class="card form">
    <h2>Package</h2>
    <div class="field"><label for="pkg">Start from a package</label>
      <select id="pkg" name="package_id">
        <option value="">Custom (no package)</option>
        <?php foreach ($groups as $g => $list): ?><optgroup label="<?= h($g) ?>"><?php foreach ($list as $p): ?>
          <option value="<?= (int)$p['id'] ?>" data-pkg="<?= h(json_encode(['scope' => $p['scope'], 'price' => (float)$p['price'], 'platforms' => array_map('trim', explode(',', $p['platforms']))])) ?>"<?= (int)$val('package_id') === (int)$p['id'] ? ' selected' : '' ?>><?= h($p['name'] . ' – LKR ' . number_format((float)$p['price']) . ' / month') ?></option>
        <?php endforeach; ?></optgroup><?php endforeach; ?>
      </select>
      <div id="customPkg" class="custom-pkg"<?= (int)$val('package_id') ? ' hidden' : '' ?>>
        <div class="field"><label for="cpn">Custom package name (optional)</label><input id="cpn" name="custom_name" maxlength="80" value="<?= h(preg_replace('/^Custom( packages)? – /', '', (string)($a['package_name'] ?? ''))) ?>" placeholder="e.g. Reels + Ads, 3 brands"></div>
        <?php if ($isAdmin): ?><label class="check"><input type="checkbox" name="save_package" value="1"> Also save it as a package to use for other clients</label><?php endif; ?>
        <p class="muted small">Write the scope, platforms and monthly fee below for this client.</p>
      </div>
      <p class="muted small">Picking a package fills in the scope, platforms and monthly fee. You can still change any of them for this client.<?= $isAdmin ? ' Edit the packages in Settings &rsaquo; Agreements.' : '' ?></p></div>
  </section>
  <section class="card form">
    <h2>Client</h2>
    <div class="grid2">
      <div class="field"><label for="cn">Registered company name</label><input id="cn" name="company_name" required value="<?= h($val('company_name')) ?>" placeholder="e.g. Cremalato (Pvt) Ltd"></div>
      <div class="field"><label for="bn">Brand name</label><input id="bn" name="brand_name" required value="<?= h($val('brand_name')) ?>" placeholder="e.g. Cremalato"></div>
    </div>
    <div class="field"><label for="ctry">Country where the company is registered</label><input id="ctry" name="country" list="ctryList" required value="<?= h($val('country', 'Sri Lanka')) ?>" autocomplete="country-name"><datalist id="ctryList"><option value="Sri Lanka"><option value="India"><option value="Maldives"><option value="United Arab Emirates"><option value="Saudi Arabia"><option value="Qatar"><option value="Oman"><option value="Kuwait"><option value="Bahrain"><option value="Singapore"><option value="Malaysia"><option value="Australia"><option value="New Zealand"><option value="United Kingdom"><option value="Ireland"><option value="United States"><option value="Canada"><option value="Germany"><option value="France"><option value="Netherlands"><option value="Switzerland"><option value="Italy"><option value="Spain"><option value="Sweden"><option value="Norway"><option value="Denmark"><option value="Japan"><option value="China"><option value="Hong Kong"><option value="South Korea"><option value="Thailand"><option value="Bangladesh"><option value="Pakistan"><option value="Nepal"><option value="South Africa"><option value="Kenya"></datalist>
      <p class="muted small">Shown in the agreement as "incorporated and registered in …". For a US state, you can write e.g. "Wyoming, United States".</p></div>
    <div class="field"><label for="ad">Registered address</label><input id="ad" name="address" required value="<?= h($val('address')) ?>" placeholder="No. 12, Main Street, Colombo 03"></div>
    <div class="grid3">
      <div class="field"><label for="ctn">Contact person</label><input id="ctn" name="contact_name" value="<?= h($val('contact_name')) ?>"></div>
      <div class="field"><label for="cte">Contact email</label><input id="cte" name="contact_email" type="email" value="<?= h($val('contact_email')) ?>"><small class="muted">The signing link and the signed PDF go here.</small></div>
      <div class="field"><label for="ctp">Contact WhatsApp</label><input id="ctp" name="contact_phone" type="tel" value="<?= h($val('contact_phone')) ?>" placeholder="+94 7X XXX XXXX"></div>
    </div>
  </section>
  <section class="card form">
    <h2>Dates and fee</h2>
    <div class="grid3">
      <div class="field"><label for="dd">Agreement date</label><input id="dd" type="date" name="agreement_date" value="<?= h($val('agreement_date', date('Y-m-d'))) ?>"></div>
      <div class="field"><label for="sd">Start date</label><input id="sd" type="date" name="start_date" value="<?= h($val('start_date', $start)) ?>"></div>
      <div class="field"><label for="ed">End date</label><input id="ed" type="date" name="end_date" value="<?= h($val('end_date', date('Y-m-d', strtotime($start . ' +6 months -1 day')))) ?>"><small class="muted">Default: 6 months.</small></div>
    </div>
    <div class="grid3">
      <div class="field"><label for="co">Monthly fee (LKR)</label><input id="co" name="cost" inputmode="decimal" required value="<?= h($val('cost') !== '' ? number_format((float)str_replace(',', '', (string)$val('cost')), 0, '.', ',') : '') ?>"></div>
      <div class="field"><label for="pd">Paid by day</label><input id="pd" name="pay_day" type="number" min="1" max="31" value="<?= h((string)$val('pay_day', '25')) ?>"><small class="muted">"to be paid at the 25th of each month"</small></div>
      <div class="field"><label for="iv">Invoice sent by day</label><input id="iv" name="invoice_day" type="number" min="1" max="31" value="<?= h((string)$val('invoice_day', '20')) ?>"></div>
    </div>
  </section>
  <section class="card form">
    <h2>Scope of work</h2>
    <fieldset class="field"><legend>Platforms</legend><div class="plat-row" id="plats">
      <?php foreach ($PLATS as $p): ?><label class="plat-pill"><input type="checkbox" name="plat[]" value="<?= h($p) ?>"<?= in_array($p, $plats, true) ? ' checked' : '' ?>><span><?= h($p) ?></span></label><?php endforeach; ?>
      <input name="plat_other" class="plat-other" value="<?= h($other) ?>" placeholder="Other" aria-label="Other platforms, separated by commas">
    </div></fieldset>
    <div class="field"><label for="sc">What we provide</label>
      <textarea id="sc" name="scope" rows="12" class="mono-ish" required><?= h($val('scope', AGREEMENT_DEFAULT_SCOPE)) ?></textarea>
      <p class="muted small">One item per line. Start a line with two spaces to make it a sub-point under the line above.</p></div>
  </section>
  <div class="actions sticky-actions"><button class="btn pri">Save and preview</button><a class="btn" href="<?= h($a ? url('onboard', ['id' => $a['id']]) : url('onboard')) ?>">Cancel</a></div>
</form>
<script>
(function () {
  var sel = document.getElementById('pkg'), sc = document.getElementById('sc'), co = document.getElementById('co'), last = sc.value;
  sel.addEventListener('change', function () {
    document.getElementById('customPkg').hidden = !!sel.value;
    var o = sel.selectedOptions[0]; if (!o || !o.dataset.pkg) return;
    var p = JSON.parse(o.dataset.pkg);
    if (sc.value.trim() !== last.trim() && sc.value.trim() !== '' && !confirm('Replace the scope you wrote with the ' + o.textContent.split(' – ')[0] + ' package?')) return;
    sc.value = p.scope; last = p.scope; co.value = Math.round(p.price).toLocaleString('en-US');
    document.querySelectorAll('#plats input[type=checkbox]').forEach(function (c) { c.checked = p.platforms.indexOf(c.value) !== -1; });
    var known = [].map.call(document.querySelectorAll('#plats input[type=checkbox]'), function (c) { return c.value; });
    document.querySelector('.plat-other').value = p.platforms.filter(function (x) { return known.indexOf(x) === -1; }).join(', ');
  });
})();
</script>
<?php
elseif ($a):
    [$stLabel, $stCls] = agreement_status($a);
    $link = agreement_link($a['token']);
    $doc = agreement_html($a, sig_data_url($a['client_sig']), sig_data_url($a['agency_sig']));
    $saved = setting('agency_signature');
    $wa = $a['contact_phone'] ? 'https://wa.me/' . preg_replace('/\D/', '', preg_replace('/^0/', '94', $a['contact_phone'])) . '?text=' . rawurlencode('Hi ' . ($a['contact_name'] ?: '') . ', please review and sign the ' . $a['brand_name'] . ' Social Media Agreement here: ' . $link) : 'https://wa.me/?text=' . rawurlencode('Please review and sign the ' . $a['brand_name'] . ' Social Media Agreement here: ' . $link);
?>
<header class="top"><div class="grow"><a class="back" href="<?= h(url('onboard')) ?>">&#8249; Client onboarding</a><h1><?= h($a['brand_name']) ?> <span class="ag-st <?= h($stCls) ?>"><?= h($stLabel) ?></span></h1>
  <p class="muted small"><?= h($a['company_name']) ?> · <?= h(money_text($a)) ?> / month · <?= h(date('j M Y', strtotime($a['start_date']))) ?> – <?= h(date('j M Y', strtotime($a['end_date']))) ?><?= $a['package_name'] ? ' · ' . h($a['package_name']) : '' ?></p></div>
  <?php if ($a['status'] === 'draft'): ?><a class="btn" href="<?= h(url('onboard', ['id' => $a['id'], 'edit' => 1])) ?>">Edit</a><?php endif; ?>
  <?php if ($a['pdf_file']): ?><a class="btn pri" href="<?= h(rtrim((string)cfg('app_url'), '/') . '/agfile.php?id=' . (int)$a['id']) ?>"><?= icon('download', 16) ?>Signed PDF</a><?php endif; ?>
</header>
<div class="ag-layout">
  <div class="ag-paper"><?= $doc ?></div>
  <aside class="ag-side">
    <ol class="ag-steps">
      <li class="<?= 'done' ?>"><b>Drafted</b><small><?= h(date('j M, g:ia', strtotime($a['created_at']))) ?></small></li>
      <li class="<?= $a['agency_signed_at'] ? 'done' : ($a['status'] === 'draft' ? 'now' : '') ?>"><b>We sign and send</b><small><?= $a['agency_signed_at'] ? h(date('j M, g:ia', strtotime($a['agency_signed_at']))) : '' ?></small></li>
      <li class="<?= $a['client_signed_at'] ? 'done' : ($a['status'] === 'sent' ? 'now' : '') ?>"><b>Client signs</b><small><?= $a['client_signed_at'] ? h($a['client_name'] . ' · ' . date('j M, g:ia', strtotime($a['client_signed_at']))) : ($a['viewed_at'] ? 'Opened ' . h(date('j M, g:ia', strtotime($a['viewed_at']))) : '') ?></small></li>
      <li class="<?= $a['emailed_at'] ? 'done' : ($a['status'] === 'signed' ? 'now' : '') ?>"><b>PDF emailed</b><small><?= $a['emailed_at'] ? 'to ' . h($a['contact_email']) : ($a['email_error'] ? '<span class="err-t">' . h($a['email_error']) . '</span>' : '') ?></small></li>
      <li class="<?= $a['brand_id'] ? 'done' : ($a['status'] === 'signed' ? 'now' : '') ?>"><b>Brand set up</b></li>
    </ol>

    <?php if ($a['status'] === 'draft'): ?>
      <?php if ($isAdmin): ?>
        <form method="post" class="card form" id="signForm"><?= csrf_field() ?><input type="hidden" name="do" value="sign_send"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
          <h2>Sign and send</h2>
          <?php if (!$a['contact_email']): ?><p class="err-t">Add the client's email first (Edit).</p><?php endif; ?>
          <?php if ($saved && is_file(agreement_dir() . '/' . $saved)): ?>
            <p class="small">Signing as <b><?= h(agency_info()['signer']) ?></b>, <?= h(agency_info()['signer_title']) ?>.</p>
            <div class="sig-saved"><img src="<?= h(sig_data_url($saved)) ?>" alt="Your saved signature"></div>
            <details class="small"><summary>Sign differently this time</summary><?= sigpad_html('sig', 'Your signature') ?><label class="check"><input type="checkbox" name="keep_sig" value="1"> Use this from now on</label></details>
          <?php else: ?>
            <?= sigpad_html('sig', 'Your signature') ?>
            <label class="check"><input type="checkbox" name="keep_sig" value="1" checked> Save it for next time</label>
          <?php endif; ?>
          <label class="check"><input type="checkbox" name="read" value="1" required> I've read this agreement and it is ready for the client</label>
          <button class="btn pri"<?= $a['contact_email'] ? '' : ' disabled' ?>><?= icon('send', 16) ?>Sign and send</button>
          <p class="muted small"><?= mail_ready() ? 'The signing link is emailed to ' . h($a['contact_email'] ?: 'the client') . '. You also get a link to send on WhatsApp.' : 'Email isn\'t set up yet (Settings &rsaquo; Agreements), so you\'ll get a link to send on WhatsApp.' ?></p>
        </form>
      <?php else: ?>
        <div class="card"><p>Ready. The account lead reviews it, signs and sends it to the client.</p></div>
      <?php endif; ?>
    <?php elseif ($a['status'] === 'sent'): ?>
      <div class="card form">
        <h2>Waiting for <?= h($a['contact_name'] ?: 'the client') ?></h2>
        <div class="field"><label for="lnk">Signing link</label><div class="copy-row"><input id="lnk" readonly value="<?= h($link) ?>"><button type="button" class="btn" data-copy="<?= h($link) ?>"><?= icon('copy', 16) ?>Copy</button></div></div>
        <div class="actions"><a class="btn" href="<?= h($wa) ?>" target="_blank" rel="noopener">Send on WhatsApp</a>
          <?php if ($isAdmin && mail_ready()): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="email_link"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="btn">Email it again</button></form><?php endif; ?></div>
        <?php if ($isAdmin): ?><div class="actions">
          <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="withdraw"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="btn" data-confirm="Withdraw it to make changes? The link you sent stops working, and you sign again after editing.">Withdraw to edit</button></form>
        </div><?php endif; ?>
      </div>
    <?php elseif ($a['status'] === 'signed'): ?>
      <?php if ($isAdmin): ?><div class="card form">
        <h2>Signed copy</h2>
        <p class="small">Signed by <b><?= h($a['client_name']) ?></b> (<?= h($a['client_title']) ?>) on <?= h(date('j M Y, g:ia', strtotime($a['client_signed_at']))) ?>.</p>
        <?php if ($a['email_error']): ?><p class="err-t small">The email didn't go: <?= h($a['email_error']) ?></p><?php endif; ?>
        <div class="actions"><a class="btn" href="<?= h(rtrim((string)cfg('app_url'), '/') . '/agfile.php?id=' . (int)$a['id']) ?>"><?= icon('download', 16) ?>Download PDF</a>
          <?php if ($a['pdf_drive_id']): ?><a class="btn" href="https://drive.google.com/file/d/<?= h($a['pdf_drive_id']) ?>/view" target="_blank" rel="noopener">Open in Drive</a><?php endif; ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="resend_signed"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="btn">Email it again</button></form></div>
      </div><?php endif; ?>
      <?php if ($a['brand_id']): $b = row('SELECT * FROM brands WHERE id = ?', [$a['brand_id']]); ?>
        <div class="card"><h2>Brand</h2><p><?= $b ? brand_mark((int)$b['id'], $b['color'], 24) . ' <b>' . h($b['name']) . '</b>' : 'Removed' ?></p>
          <?php if ($b): ?><div class="actions"><a class="btn" href="<?= h(url('board', ['brand' => $b['id']])) ?>">Open the board</a><?php if ($isAdmin): ?><a class="btn" href="<?= h(url('settings', ['tab' => 'brands', 'edit' => $b['id']])) ?>">Brand settings</a><a class="btn" href="<?= h(url('calendars')) ?>">Start a content calendar</a><?php endif; ?></div><?php endif; ?></div>
      <?php elseif ($isAdmin): $mgrs = rows("SELECT id, name FROM users WHERE role IN ('manager','admin') AND active = 1 ORDER BY FIELD(role,'manager','admin'), name"); $same = row('SELECT id, name FROM brands WHERE LOWER(name) = LOWER(?)', [$a['brand_name']]); ?>
        <form method="post" class="card form" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="do" value="setup_brand"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
          <h2>Set up the brand</h2>
          <?php if ($same): ?><label class="check"><input type="checkbox" name="existing" value="<?= (int)$same['id'] ?>"> Use the existing brand "<?= h($same['name']) ?>" instead of making a new one</label><?php endif; ?>
          <div class="field"><label for="bname">Brand name</label><input id="bname" name="name" required value="<?= h($a['brand_name']) ?>"></div>
          <div class="grid2">
            <div class="field"><label for="bcol">Colour</label><input id="bcol" type="color" name="color" value="#B91C1C"></div>
            <div class="field"><label for="blogo">Logo</label><input id="blogo" type="file" name="logo" accept="image/png,image/jpeg,image/webp"></div>
          </div>
          <div class="grid2">
            <div class="field"><label for="bm">Manager</label><select id="bm" name="manager_id"><option value="">No one yet</option><?php foreach ($mgrs as $m): ?><option value="<?= (int)$m['id'] ?>"><?= h($m['name']) ?></option><?php endforeach; ?></select></div>
            <div class="field"><label for="bc">Content month starts on day</label><input id="bc" name="cycle_day" type="number" min="1" max="28" value="<?= min(28, (int)date('j', strtotime($a['start_date']))) ?>"><small class="muted">From the start date.</small></div>
          </div>
          <fieldset class="field"><legend>Client approver</legend>
            <div class="grid3"><input name="approver_name" value="<?= h($a['client_name'] ?: $a['contact_name']) ?>" aria-label="Approver name" placeholder="Name"><input name="approver_title" value="<?= h($a['client_title']) ?>" aria-label="Approver role" placeholder="Role"><input name="approver_phone" value="<?= h($a['contact_phone']) ?>" aria-label="Approver WhatsApp" placeholder="WhatsApp"></div>
            <small class="muted">Leave the name empty to add approvers later in Settings.</small></fieldset>
          <label class="check"><input type="checkbox" name="login" value="1" data-toggle="#loginPass"> Create a client login for <?= h($a['contact_email']) ?></label>
          <div class="field" id="loginPass" hidden><label for="lp">Password for the client</label><input id="lp" name="password" type="text" minlength="8" autocomplete="new-password"></div>
          <input type="hidden" name="approval_rule" value="any">
          <button class="btn pri">Set up brand</button>
        </form>
      <?php else: ?><div class="card"><p>Signed. The account lead sets up the brand.</p></div><?php endif; ?>
    <?php else: ?>
      <div class="card"><p>This agreement was cancelled.</p></div>
    <?php endif; ?>

    <?php if ($isAdmin && in_array($a['status'], ['draft', 'sent'], true)): ?>
      <form method="post" class="ag-danger"><?= csrf_field() ?><input type="hidden" name="do" value="cancel"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="link danger" data-confirm="Cancel this agreement? The signing link will stop working.">Cancel agreement</button></form>
    <?php endif; ?>
    <?php if ($isAdmin && in_array($a['status'], ['draft', 'cancelled'], true)): ?>
      <form method="post" class="ag-danger"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="link danger" data-confirm="Delete this agreement for good?">Delete</button></form>
    <?php endif; ?>
  </aside>
</div>
<script src="<?= h(asset('sigpad.js')) ?>" defer></script>
<script>
document.querySelectorAll('[data-toggle]').forEach(function (c) { c.addEventListener('change', function () { var t = document.querySelector(c.dataset.toggle); t.hidden = !c.checked; t.querySelector('input').required = c.checked; }); });
var sf = document.getElementById('signForm');
if (sf) sf.addEventListener('submit', function (e) {
  // With a saved signature, the pad is optional (only used to sign differently this time)
  if (sf.querySelector('.sig-saved')) return;
  var pad = sf.querySelector('.sigpad');
  if (pad && !pad.querySelector('input[type=hidden]').value) { e.preventDefault(); alert('Draw your signature first.'); }
});
</script>
<?php
else:
    $all = rows('SELECT a.*, u.name creator FROM agreements a LEFT JOIN users u ON u.id = a.created_by ORDER BY a.created_at DESC');
    $cols = ['draft' => 'Drafts', 'sent' => 'Waiting for client signature', 'signed' => 'Signed – set up the brand', 'active' => 'Active clients'];
    $by = array_fill_keys(array_keys($cols), []); $cancelled = [];
    foreach ($all as $x) {
        if ($x['status'] === 'cancelled') { $cancelled[] = $x; continue; }
        $by[$x['status'] === 'signed' && $x['brand_id'] ? 'active' : $x['status']][] = $x;
    }
?>
<header class="top"><div class="grow"><h1>Client onboarding</h1><p class="muted small">After the first meeting: draft the agreement, sign and send it, and set up the brand once the client signs.</p></div>
  <a class="btn pri" href="<?= h(url('onboard', ['new' => 1])) ?>"><?= icon('plus', 16) ?>New agreement</a></header>
<?php if ($isAdmin && !mail_ready()): ?><div class="note">Email isn't set up yet, so signed PDFs can't be emailed automatically. Add your email account in <a href="<?= h(url('settings', ['tab' => 'agreements'])) ?>">Settings &rsaquo; Agreements</a>.</div><?php endif; ?>
<div class="ag-pipe">
  <?php foreach ($cols as $k => $label): ?>
    <section class="ag-col"><h2><?= h($label) ?> <span class="muted-n"><?= count($by[$k]) ?></span></h2>
      <?php foreach ($by[$k] as $x): [$sl, $sc] = agreement_status($x); ?>
        <a class="card ag-card" href="<?= h(url('onboard', ['id' => $x['id']])) ?>">
          <b><?= $x['brand_id'] ? brand_mark((int)$x['brand_id'], '#94A3B8', 18) . ' ' : '' ?><?= h($x['brand_name']) ?></b>
          <small><?= h($x['company_name']) ?></small>
          <small><?= h(money_text($x)) ?>/mo · from <?= h(date('j M Y', strtotime($x['start_date']))) ?></small>
          <span class="ag-st <?= h($sc) ?>"><?= h($sl) ?></span>
          <?php if ($x['status'] === 'sent'): ?><small class="muted">Sent <?= h(date('j M', strtotime($x['sent_at']))) ?><?= $x['viewed_at'] ? ' · opened' : ' · not opened yet' ?></small><?php endif; ?>
        </a>
      <?php endforeach; ?>
      <?php if (!$by[$k]): ?><p class="muted small">None</p><?php endif; ?>
    </section>
  <?php endforeach; ?>
</div>
<?php if ($cancelled): ?><details class="ag-cancelled"><summary>Cancelled (<?= count($cancelled) ?>)</summary><ul><?php foreach ($cancelled as $x): ?><li><a href="<?= h(url('onboard', ['id' => $x['id']])) ?>"><?= h($x['brand_name']) ?></a> <span class="muted small"><?= h($x['company_name']) ?></span></li><?php endforeach; ?></ul></details><?php endif; ?>
<?php endif;
page_end();
