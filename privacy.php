<?php
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';
$agency = h(cfg('agency'));
$app = h(cfg('app_name'));
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Privacy policy · <?= $app ?></title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= h(asset('app.css')) ?>">
</head>
<body>
<main class="bare"><article class="card narrow" style="margin:32px auto;line-height:1.65">
<h1>Privacy policy</h1>
<p class="muted">For <?= $app ?>, operated by <?= $agency ?>. Last updated 25 November 2026.</p>

<h2>What this app is</h2>
<p><?= $app ?> is an internal tool <?= $agency ?> uses to manage creative work for its clients: requests, artwork, approvals and messages between the agency team and client contacts.</p>

<h2>What we collect</h2>
<ul>
<li>Team and client logins: name, email address, WhatsApp number and a securely hashed password.</li>
<li>Client approvers: name, role and WhatsApp number, so we can send approval links.</li>
<li>Work records: briefs, captions, comments, chat messages, approval decisions and the time they were made.</li>
<li>Artwork files, which are stored in the agency's own Google Drive.</li>
</ul>

<h2>Google Drive access</h2>
<p>The app connects to the agency's Google Drive only to create folders and store artwork files that are uploaded through the app, and to show those files to the team and to the client approver for that post. It does not read, change or delete any other files. Google user data is never sold, shared with third parties, or used for advertising. The app's use of information received from Google APIs follows the <a href="https://developers.google.com/terms/api-services-user-data-policy" target="_blank" rel="noopener">Google API Services User Data Policy</a>, including the Limited Use requirements.</p>

<h2>WhatsApp</h2>
<p>If WhatsApp alerts are turned on, the app sends work updates and approval links through the WhatsApp Business Platform (Meta) to the numbers entered in the app.</p>

<h2>How it's used and kept</h2>
<p>Information is used only to run the agency's workflow with its clients. It is stored on the agency's hosting and Google Drive and kept while the client relationship continues, or until we're asked to delete it.</p>

<h2>Your choices</h2>
<p>To see, correct or delete your information, or for any question about this policy, contact <?= $agency ?> through <a href="https://thedifferencedigital.com">thedifferencedigital.com</a>.</p>
</article></main>
</body>
</html>
