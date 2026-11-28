# Difference Workflow: setup guide

The app runs on the same kind of hosting as your WordPress site: PHP 8.1 or newer and MySQL. Artwork files are saved in Google Drive, not on your hosting.

Set aside about 45 minutes. Steps 1 to 3 get the app running. Steps 4 and 5 connect App connectors, and you can do them later.

---

## 1. Create the subdomain and database (cPanel)

1. **Domains** (or **Subdomains**): create `app.thedifferencedigital.com`. Note its folder, usually `public_html/app` or `app.thedifferencedigital.com`.
2. **SSL/TLS Status**: run AutoSSL so the subdomain has https.
3. **MySQL Database Wizard**: create a database and a user with a strong password, and give the user **All privileges** on the database. Write down the database name, username and password.
4. **Select PHP Version** (or MultiPHP Manager): set the subdomain to PHP **8.1 or newer** (8.2 or 8.3 is ideal) and make sure the `curl`, `pdo_mysql` and `mbstring` extensions are ticked.

## 2. Upload the files

1. **File Manager**: open the subdomain's folder and upload `difference-workflow.zip`.
2. Right-click the zip and choose **Extract**. Then move everything from the `difference-workflow` folder up into the subdomain folder, so `index.php` sits directly inside it.
3. Copy `config.sample.php` to `config.php`, then edit `config.php`:
   - `app_url`: `https://app.thedifferencedigital.com`
   - `db_name`, `db_user`, `db_pass`: from step 1
   - Leave the Google and WhatsApp settings for now.

## 3. Install

1. Open `https://app.thedifferencedigital.com/install.php`.
2. Enter your name, email, WhatsApp number and a password. This creates the tables and your admin login (account lead).
3. **Delete `install.php`** in File Manager.
4. Sign in, open **Settings**, and add:
   - **Brands**: one per client, with a colour and a default approval rule ("any one" or "everyone").
   - **Client approvers** under each brand: name, role and WhatsApp number. They don't need a login, because each one gets their own approval link.
   - **People**: your manager and designers (role, email, password, WhatsApp number). Add client logins only for client contacts who should use the chat.

The app already works at this point. Without Drive, designers can't upload yet, and without WhatsApp, alerts are listed in the app instead of sent.

Test it: open `https://app.thedifferencedigital.com/a/test`. You should see "This link isn't valid". If you get "Not Found" instead, set `'pretty_links' => false` in `config.php`.

## 4. Connect Google Drive

This is a one-time setup with your company Google account.

1. Go to https://console.cloud.google.com, signed in with the company Google account, and create a project called "Difference Workflow".
2. **APIs & Services → Library**: search for **Google Drive API** and click **Enable**.
3. **APIs & Services → OAuth consent screen**:
   - If you use Google Workspace, choose **Internal**.
   - Otherwise choose **External**, add your own email as a test user, then click **Publish app**. Without publishing, the connection expires every 7 days.
   - App name: Difference Workflow. Add your support email.
4. **APIs & Services → Credentials → Create credentials → OAuth client ID**:
   - Type: **Web application**
   - Authorised redirect URI: `https://app.thedifferencedigital.com/google_callback.php`
5. Copy the **Client ID** and **Client secret** into `config.php` (`google_client_id`, `google_client_secret`).
6. In the app, go to **Settings → App connectors → Connect Google Drive**, and sign in with the account that should own the files.

The app creates a "Difference Workflow" folder in that Drive, with a folder per brand and one per post inside it. Files are named by version, for example `v2 - matchday.png`.

- To keep everything in a **shared drive**, set `'google_scope' => 'drive'` in `config.php`, reconnect, then paste the shared drive folder link under Settings.
- Uploads go straight from the browser to Google. If a network blocks that, the app retries through your server, and then your hosting's upload limit applies (often 50 MB).

## 5. Turn on WhatsApp alerts (optional)

Until you do this, the app lists every alert under **WhatsApp alerts**, and each client link has **Copy** and **WhatsApp** buttons for sharing it from your own phone at no cost.

To send alerts automatically:

1. In https://business.facebook.com, set up **WhatsApp Business Platform (Cloud API)** and add a phone number for the agency. It must be a number that is **not** already used on the normal WhatsApp app.
2. Create two **message templates**, category **Utility**, language **English**:
   - Name `workflow_update`, body:
     `Hi {{1}}, there's an update in Difference Workflow: {{2}}. Open the app to see it.`
   - Name `approval_request`, body:
     `Hi {{1}}, {{2}} is ready for your approval. Please review it here: {{3}} Thank you.`
   - Wait for Meta to approve them, usually within minutes to hours.
3. Create a **permanent access token**: Business Settings → System users → add a user → Generate token, with the `whatsapp_business_messaging` permission.
4. In `config.php`, set:
   - `whatsapp_enabled` to `true`
   - `whatsapp_token` to the permanent token
   - `whatsapp_phone_number_id` to the **Phone number ID**, which is shown under WhatsApp → API Setup (it's not the phone number itself)
5. In the app, go to **Settings → Send me a test**.

Meta charges per message. Utility messages to Sri Lankan numbers are about USD 0.002 each.

---

## How the flow works

1. **New request**: a manager creates it, or taps **Make task** on a client's chat message, and sends it for brief approval.
2. **Brief approval**: the account lead approves it and picks a designer, who gets a WhatsApp alert.
3. **In design**: the designer uploads the artwork (saved to Drive) and submits it.
4. **Internal review**: the account lead approves it or requests changes. Requesting changes creates the next version, and the designer gets the notes.
5. **Client review**: approving creates one link per client approver, with "any one is enough" or "everyone must approve". If any client asks for changes, the post goes back to design as a new version, and the old links close.
6. **Ready to post**: the manager publishes the post and marks it posted.

If a client approves in the WhatsApp group instead of through the link, use **Client approved elsewhere** on the post.

**Print jobs.** Tick **Print job** on the request. After the client approves, the designer uploads the print-ready PDF and ticks the print checklist. The manager then taps **Send print file to client**, which creates a download link (`/d/...`) with the file and its Google Drive link. The job then shows as **Delivered**.

**Changes after approval.** The client can open their old approval link and tap **Need a change?**, using text or a voice note. A manager can also log it with **Client wants changes**. A late change creates a new version and goes to the account lead first (or straight to the designer if the account lead logs it). The post is tagged "Changed after approval ×N".

**Forwarding.** A client approver can tap **Send to someone else to approve** (for example to their MD). That person gets their own link, and their answer counts as the approver's.

## Types of job
- **Client work or Internal work.** Internal work is for the agency itself (or anything that doesn't need the client). It skips the client approval: once the account lead approves it, it's done. It uses the brand "The Difference Digital (internal)", or you can pick a client brand.
- **Design → For social media** (Static post or Carousel, with an optional number of slides) **or For print** (print specs, then a print-ready PDF after approval).
- **Carousel:** the designer uploads every slide, can change the order, and can't submit fewer than 2. The team and the client see a swipeable slider, one slide at a time.
- **Reel:** video edit, cover and caption.
- **Blog:** written in the app. Each submitted version is saved, the client reads the exact text they're approving, and there's a Copy text button for putting it on the website. Then mark it Published.
- **Who does the work** can be a designer, a manager or the account lead. Whoever is assigned can upload, write and submit.

## Monthly finals

Each brand has a **month start day**: the 1st, or for example the 15th for a client billed 15th to 15th. Set it in Settings → Brands, either when you create the brand or later by editing it.

When a client's approval completes, the approved files move in Google Drive into `Brand / Finals / 2026-11 November (15 Nov – 14 Dec)`. For print jobs, the print files follow when they're delivered. **Monthly finals** in the menu lists every folder per brand. **Make shareable** creates a link you can send to the client, and client logins see shared folders on their approvals page. **File missing finals** catches up on anything approved before Drive was connected.

## Team chat
Menu → **Team chat**: an **Everyone** room for the whole team plus one-to-one chats with each teammate. Send text, links, big emoji and stickers (the smiley button). Share photos and GIFs with the paperclip, by pasting (Ctrl+V) or by dragging them in (up to 10 MB each; they're kept on the server in `storage/teamchat`). Add your own stickers under **Our stickers** (PNG, JPG, GIF or WebP, up to 3 MB; kept in `storage/stickers`). New one-to-one messages pop up on other pages and, if phone notifications are on, on the phone. Clients never see Team chat; the brand chats are now under **Client chat**.

## Campaigns (account lead and managers)
1. **New campaign**: brand, name, goal, the idea you're pitching, dates, key dates, platforms, the brief and the team. Leave the client decision on "Waiting" while it's a pitch.
2. When the client confirms, set the decision to **Confirmed**: the **Content plan** opens. Add posts, carousels and reels with when they go live, what they show, a caption idea and who makes them. Tick "+ story" when a story version should be made from a post.
3. **Send for brief approval**. The account lead approves (or asks for changes with a note).
4. Approving makes one job per post/reel, straight to the designer (due 3 days before it goes live), and puts the key dates on the team calendar. Track everything on **Approval & production**.
5. **Results**: Meta numbers (once Facebook/Instagram are connected and the posts go out through the app), TikTok numbers typed in by hand, plan vs delivered, and a client report PDF.

## Content calendars (account lead and managers)
Menu → **Content calendars**. Start one per brand and month, then click **+** on a day to add a post, carousel, reel, story or blog (theme, idea, slide copy, caption, platforms, reference links and images). Drag items between days; anything without a date stays in **Ideas**.
- **Client link** (`/c/…`): the client sees the month and approves each post, carousel, reel or blog, or asks for changes. Stories are shown for information only. When you update an item they asked to change, it shows as "Updated" for them to approve again.
- **Jobs**: each approved post, carousel, reel or blog becomes a job (brief, slide copy, caption, platforms, links and reference images filled in), due 3 days before its date, waiting for brief approval. Stories never become jobs.
- **Download PDF**: your cover slide, the month grid, a page per post/blog (images + slide copy), extra ideas, a reel ideas table and your closing slide. Use the browser's Save as PDF.
- The brand's manager gets a pop-up and WhatsApp alert when the client approves or asks for changes.

## Team calendar
Shoots, events and meetings for the team. Managers and the account lead add them (tag brands and the people coming); everyone else can view. The people coming get a WhatsApp alert and an in-app pop-up when it's added or changed, and a reminder the day before.

## Brand logos
Settings > Brands and approvers > a brand > Logo. PNG, JPG or WebP. The logo shows in the sidebar, on cards, and on the client pages.

## Client onboarding (account lead and managers)
1. After the first meeting, open **Client onboarding > New agreement**. Pick a package (it fills in the scope, platforms and fee), then enter the company name, brand, address, dates and contact. Everything else is the standard Social Media Agreement.
2. The account lead reviews it and clicks **Sign and send**. The client gets the signing link by email (if email is set up) and you can also send it on WhatsApp.
3. The client reads it, types their name and designation, signs with their finger or mouse (or types their name), and ticks the consent box.
4. The app makes the signed PDF (with a signing record page: times, the client's device, and a document fingerprint), emails it to the client and to the agency email, and saves a copy in Google Drive > Client agreements.
5. Click **Set up brand**: name, logo, colour, manager, client approver and (optionally) a client login.

Set-up, once: Settings > **Agreements and email**. Draw your signature, check the name and designation, and add an email account from cPanel (Email Accounts > Connect Devices shows the server, port and username). Click **Send me a test**. Packages and prices are edited there too.

To change an agreement after sending it, use **Withdraw to edit** (the old link stops working), then sign and send again.

## Facebook and Instagram posting (no extra service)
1. Create a Meta developer app (business type) and add the app ID and secret to config.php as meta_app_id and meta_app_secret. Valid OAuth Redirect URI: https://app.thedifferencedigital.com/meta_callback.php
2. Settings > App connectors > Facebook & Instagram > Connect Facebook (tick every client Page and Instagram account).
3. Settings > Brands and approvers > Edit: pick each brand's Facebook Page.
4. cPanel > Cron Jobs: add the command shown in Settings, every 5 minutes.
5. On an approved job: Schedule the post. Instagram photos must be between 4:5 and 1.91:1; reels 9:16 MP4.

## Scheduled posting with PostZen
1. At app.postzen.dev: connect each brand's social accounts, then create an API key (read and write).
2. Settings > App connectors > PostZen: paste the key.
3. Settings > Brands and approvers > Edit a brand: tick its PostZen accounts.
4. When a post is approved (Ready to post), the job shows **Schedule with PostZen**: pick the date and time (Sri Lanka time), the accounts and the caption. PostZen posts it then, and the job moves to Posted with links to the live posts. If a platform fails, you and the brand manager get an alert.

## Team analytics (account lead only)
Settings menu → **Team analytics**. For each person: jobs given, jobs delivered, on time vs late (first version sent for review by the due date and `due_time`), average time from being assigned to sending the first version, changes asked, jobs finished, and (this month) what they have in hand and what's overdue. Also team totals, work delivered per day, types of job, brands, and a live overdue list. The current month refreshes every minute. Pick any past month for its report, download it for Excel, or print / save it as a PDF. On the 1st of each month the account lead gets a WhatsApp/phone alert with last month's summary and a link.
History before this update is filled in from the activity log, so it's approximate for old jobs.

## Announcements

The account lead can send an announcement from **Announcements**, either to the team only or to everyone including client logins. It pops up on each person's screen, even in windows already open, until they tap **Acknowledge**. The Announcements page shows who has and hasn't read it.

## Phone app and notifications

Each person opens **App & notifications** in the menu on their phone:
1. **Add to Home Screen.** On Android, use Chrome's ⋮ menu → Install app. On iPhone, use Safari's Share button → Add to Home Screen.
2. **Turn on notifications.** Every alert they would get on WhatsApp also arrives as a phone notification, and tapping it opens the job.

On iPhone this needs iOS 16.4 or newer, and the app must be opened from the Home Screen icon. The site must be on https.

## Roles

- **Account lead (admin)**: everything, including Settings and both approval steps.
- **Manager**: creates requests, shares client links, sends reminders and marks posts as posted.
- **Designer**: sees their queue, uploads artwork and submits it for review.
- **Client**: chats with the team in their brand's client channel and sees their approvals. They never see internal channels or the board.

## Backups

- Files are already in Google Drive.
- In cPanel, back up the MySQL database regularly: **Backup → Download a MySQL Database Backup**.
