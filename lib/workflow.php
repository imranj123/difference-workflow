<?php
declare(strict_types=1);

// Small database upgrades for sites installed with an older version.
function migrate(): void {
    $v = (int)setting('schema_version', '1');
    if ($v >= 52) return;
    $has = fn($t, $c) => (bool)val('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', [$t, $c]);
    // Lists of allowed values only ever grow here, so running a step again can never damage existing rows.
    $kinds = "ENUM('art','ref','voice','print','markup') NOT NULL DEFAULT 'art'";
    if (!$has('task_files', 'kind')) db()->exec("ALTER TABLE task_files ADD COLUMN kind $kinds AFTER version");
    elseif (!str_contains((string)val("SELECT column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'task_files' AND column_name = 'kind'"), "'markup'")) db()->exec("ALTER TABLE task_files MODIFY kind $kinds");
    if (!$has('tasks', 'ref_folder_id')) db()->exec('ALTER TABLE tasks ADD COLUMN ref_folder_id VARCHAR(120) NULL AFTER drive_folder_id');
    db()->exec("CREATE TABLE IF NOT EXISTS task_links (
  id INT AUTO_INCREMENT PRIMARY KEY,
  task_id INT NOT NULL,
  url VARCHAR(1000) NOT NULL,
  label VARCHAR(200) NULL,
  added_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
  INDEX (task_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (!$has('approvals', 'voice_file_id')) db()->exec('ALTER TABLE approvals ADD COLUMN voice_file_id INT NULL AFTER comment');
    if (!$has('events', 'file_id')) db()->exec('ALTER TABLE events ADD COLUMN file_id INT NULL AFTER text');
    if (!str_contains((string)val("SELECT column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'tasks' AND column_name = 'stage'"), "'printfile'")) db()->exec("ALTER TABLE tasks MODIFY stage ENUM('request','brief','design','review','client','printfile','ready','posted') NOT NULL DEFAULT 'request'");
    if (!$has('tasks', 'is_print')) db()->exec('ALTER TABLE tasks ADD COLUMN is_print TINYINT(1) NOT NULL DEFAULT 0 AFTER stage');
    if (!$has('tasks', 'print_specs')) db()->exec('ALTER TABLE tasks ADD COLUMN print_specs VARCHAR(255) NULL AFTER is_print');
    if (!$has('tasks', 'print_folder_id')) db()->exec('ALTER TABLE tasks ADD COLUMN print_folder_id VARCHAR(120) NULL AFTER print_specs');
    if (!$has('tasks', 'delivery_token')) db()->exec('ALTER TABLE tasks ADD COLUMN delivery_token VARCHAR(32) NULL UNIQUE AFTER print_folder_id');
    if (!$has('tasks', 'delivery_opened_at')) db()->exec('ALTER TABLE tasks ADD COLUMN delivery_opened_at DATETIME NULL AFTER delivery_token');
    if (!$has('tasks', 'late_changes')) db()->exec('ALTER TABLE tasks ADD COLUMN late_changes INT NOT NULL DEFAULT 0 AFTER delivery_opened_at');
    if (!$has('approvals', 'forwarded_from')) db()->exec('ALTER TABLE approvals ADD COLUMN forwarded_from INT NULL AFTER voice_file_id');
    if (!$has('approvals', 'note_handled')) db()->exec('ALTER TABLE approvals ADD COLUMN note_handled TINYINT(1) NOT NULL DEFAULT 0 AFTER forwarded_from');
    if (!$has('tasks', 'urgent')) db()->exec('ALTER TABLE tasks ADD COLUMN urgent TINYINT(1) NOT NULL DEFAULT 0 AFTER late_changes');
    if (!$has('tasks', 'urgent_note')) db()->exec('ALTER TABLE tasks ADD COLUMN urgent_note VARCHAR(255) NULL AFTER urgent');
    db()->exec("CREATE TABLE IF NOT EXISTS task_questions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  task_id INT NOT NULL,
  asked_by INT NOT NULL,
  ask_to INT NULL,
  question TEXT NOT NULL,
  answer TEXT NULL,
  answered_by INT NULL,
  asked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  answered_at DATETIME NULL,
  answer_seen TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
  INDEX (ask_to, answered_at), INDEX (asked_by, answer_seen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (!$has('tasks', 'job_type')) db()->exec("ALTER TABLE tasks ADD COLUMN job_type ENUM('design','reel') NOT NULL DEFAULT 'design' AFTER stage");
    db()->exec("CREATE TABLE IF NOT EXISTS push_subs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  endpoint VARCHAR(700) NOT NULL,
  p256dh VARCHAR(200) NOT NULL,
  auth VARCHAR(100) NOT NULL,
  device VARCHAR(120) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_ok DATETIME NULL,
  UNIQUE KEY (endpoint(500)),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (!$has('brands', 'cycle_day')) db()->exec('ALTER TABLE brands ADD COLUMN cycle_day TINYINT NOT NULL DEFAULT 1 AFTER approval_rule');
    if (!$has('brands', 'finals_folder_id')) db()->exec('ALTER TABLE brands ADD COLUMN finals_folder_id VARCHAR(120) NULL AFTER drive_folder_id');
    if (!$has('tasks', 'approved_at')) db()->exec('ALTER TABLE tasks ADD COLUMN approved_at DATETIME NULL AFTER stage_since');
    if (!$has('task_files', 'final_period_id')) db()->exec('ALTER TABLE task_files ADD COLUMN final_period_id INT NULL AFTER uploaded_by');
    db()->exec("CREATE TABLE IF NOT EXISTS finals_periods (
  id INT AUTO_INCREMENT PRIMARY KEY,
  brand_id INT NOT NULL,
  period_start DATE NOT NULL,
  period_end DATE NOT NULL,
  label VARCHAR(120) NOT NULL,
  drive_folder_id VARCHAR(120) NULL,
  shared TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY (brand_id, period_start),
  FOREIGN KEY (brand_id) REFERENCES brands(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS announcements (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(160) NOT NULL,
  body TEXT NOT NULL,
  audience ENUM('team','everyone') NOT NULL DEFAULT 'team',
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS announcement_acks (
  announcement_id INT NOT NULL,
  user_id INT NOT NULL,
  acked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (announcement_id, user_id),
  FOREIGN KEY (announcement_id) REFERENCES announcements(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (!$has('tasks', 'design_format')) db()->exec("ALTER TABLE tasks ADD COLUMN design_format ENUM('static','carousel') NULL AFTER job_type");
    if (!$has('tasks', 'slide_count')) db()->exec('ALTER TABLE tasks ADD COLUMN slide_count TINYINT NULL AFTER design_format');
    if (!$has('task_files', 'sort')) db()->exec('ALTER TABLE task_files ADD COLUMN sort INT NULL AFTER final_period_id');
    if (!$has('tasks', 'is_internal')) db()->exec('ALTER TABLE tasks ADD COLUMN is_internal TINYINT(1) NOT NULL DEFAULT 0 AFTER is_print');
    if (!$has('brands', 'is_internal')) db()->exec('ALTER TABLE brands ADD COLUMN is_internal TINYINT(1) NOT NULL DEFAULT 0');
    $jt = "ENUM('design','reel','blog') NOT NULL DEFAULT 'design'";
    if (!str_contains((string)val("SELECT column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'tasks' AND column_name = 'job_type'"), "'blog'")) db()->exec("ALTER TABLE tasks MODIFY job_type $jt");
    if (!$has('tasks', 'blog_body')) db()->exec('ALTER TABLE tasks ADD COLUMN blog_body MEDIUMTEXT NULL');
    // The text of each submitted blog version, so the client approves exactly what was sent.
    db()->exec("CREATE TABLE IF NOT EXISTS blog_versions (
  task_id INT NOT NULL,
  version INT NOT NULL,
  body MEDIUMTEXT NOT NULL,
  saved_by INT NULL,
  saved_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (task_id, version),
  FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS work_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  task_id INT NOT NULL,
  user_id INT NULL,
  kind ENUM('assigned','submitted','changes','done') NOT NULL,
  version INT NOT NULL DEFAULT 1,
  on_time TINYINT(1) NULL,
  at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (user_id, kind, at), KEY (task_id), KEY (kind, at),
  FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    try { backfill_work_log(); } catch (Throwable $e) { error_log('[analytics backfill] ' . $e->getMessage()); }
    if ((int)val("SELECT character_maximum_length FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'tasks' AND column_name = 'platform'") < 500) db()->exec('ALTER TABLE tasks MODIFY platform VARCHAR(500) NULL');
    // Who sent each client approval link, when, and how
    if (!$has('approvals', 'sent_at')) {
        db()->exec('ALTER TABLE approvals ADD COLUMN sent_at DATETIME NULL, ADD COLUMN sent_by INT NULL, ADD COLUMN sent_via VARCHAR(20) NULL');
        db()->exec("UPDATE approvals SET sent_at = opened_at, sent_via = 'opened' WHERE opened_at IS NOT NULL AND forwarded_from IS NULL");
    }
    if (!$has('users', 'last_seen_at')) db()->exec('ALTER TABLE users ADD COLUMN last_seen_at DATETIME NULL');
    if (!$has('brands', 'manager_id')) db()->exec('ALTER TABLE brands ADD COLUMN manager_id INT NULL');
    db()->exec("CREATE TABLE IF NOT EXISTS notices (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  task_id INT NULL,
  title VARCHAR(200) NOT NULL,
  body VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  seen_at DATETIME NULL,
  KEY (user_id, seen_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (!$has('approvals', 'group_token')) db()->exec('ALTER TABLE approvals ADD COLUMN group_token VARCHAR(32) NULL, ADD KEY (group_token)');
    // Content calendars
    db()->exec("CREATE TABLE IF NOT EXISTS calendars (
  id INT AUTO_INCREMENT PRIMARY KEY,
  brand_id INT NOT NULL,
  month CHAR(7) NOT NULL,
  token VARCHAR(32) NOT NULL,
  drive_folder_id VARCHAR(120) NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at DATETIME NULL,
  sent_by INT NULL,
  sent_via VARCHAR(20) NULL,
  UNIQUE KEY (brand_id, month),
  UNIQUE KEY (token),
  FOREIGN KEY (brand_id) REFERENCES brands(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS calendar_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  calendar_id INT NOT NULL,
  item_date DATE NULL,
  kind ENUM('post','carousel','reel','story','blog') NOT NULL DEFAULT 'post',
  title VARCHAR(200) NOT NULL DEFAULT '',
  concept TEXT NULL,
  slides MEDIUMTEXT NULL,
  links TEXT NULL,
  caption TEXT NULL,
  platforms VARCHAR(500) NULL,
  sort INT NOT NULL DEFAULT 0,
  client_status ENUM('pending','approved','changes') NOT NULL DEFAULT 'pending',
  client_name VARCHAR(120) NULL,
  client_comment TEXT NULL,
  responded_at DATETIME NULL,
  updated_after TINYINT(1) NOT NULL DEFAULT 0,
  task_id INT NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  KEY (calendar_id, item_date),
  FOREIGN KEY (calendar_id) REFERENCES calendars(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS calendar_files (
  id INT AUTO_INCREMENT PRIMARY KEY,
  item_id INT NOT NULL,
  drive_file_id VARCHAR(120) NOT NULL,
  name VARCHAR(255) NOT NULL,
  mime VARCHAR(120) NULL,
  size BIGINT NULL,
  label VARCHAR(120) NULL,
  sort INT NOT NULL DEFAULT 0,
  uploaded_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (item_id) REFERENCES calendar_items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (!$has('tasks', 'calendar_item_id')) db()->exec('ALTER TABLE tasks ADD COLUMN calendar_item_id INT NULL');
    // Team chat
    db()->exec("CREATE TABLE IF NOT EXISTS team_messages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  room VARCHAR(40) NOT NULL,
  user_id INT NOT NULL,
  body TEXT NULL,
  sticker VARCHAR(40) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (room, id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS team_reads (
  user_id INT NOT NULL,
  room VARCHAR(40) NOT NULL,
  last_id INT NOT NULL DEFAULT 0,
  PRIMARY KEY (user_id, room)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS team_stickers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  file VARCHAR(80) NOT NULL,
  mime VARCHAR(40) NOT NULL,
  added_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (!$has('team_messages', 'image')) db()->exec('ALTER TABLE team_messages ADD COLUMN image VARCHAR(80) NULL, ADD COLUMN image_mime VARCHAR(40) NULL, ADD COLUMN image_w INT NULL, ADD COLUMN image_h INT NULL');
    if (!$has('team_messages', 'reply_to')) db()->exec('ALTER TABLE team_messages ADD COLUMN reply_to INT NULL');
    if (!$has('team_messages', 'deleted_at')) db()->exec('ALTER TABLE team_messages ADD COLUMN deleted_at DATETIME NULL, ADD KEY (room, deleted_at)');
    // Brand logos, team calendar, client onboarding
    if (!$has('brands', 'logo')) db()->exec('ALTER TABLE brands ADD COLUMN logo VARCHAR(80) NULL');
    db()->exec("CREATE TABLE IF NOT EXISTS team_events (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  kind ENUM('shoot','event','meeting','other') NOT NULL DEFAULT 'meeting',
  start_at DATETIME NOT NULL,
  end_at DATETIME NULL,
  all_day TINYINT(1) NOT NULL DEFAULT 0,
  location VARCHAR(255) NULL,
  notes TEXT NULL,
  created_by INT NULL,
  reminded TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (start_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS team_event_brands (
  event_id INT NOT NULL, brand_id INT NOT NULL, PRIMARY KEY (event_id, brand_id),
  FOREIGN KEY (event_id) REFERENCES team_events(id) ON DELETE CASCADE, FOREIGN KEY (brand_id) REFERENCES brands(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS team_event_people (
  event_id INT NOT NULL, user_id INT NOT NULL, PRIMARY KEY (event_id, user_id),
  FOREIGN KEY (event_id) REFERENCES team_events(id) ON DELETE CASCADE, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS agreements (
  id INT AUTO_INCREMENT PRIMARY KEY,
  status ENUM('draft','sent','signed','cancelled') NOT NULL DEFAULT 'draft',
  token VARCHAR(32) NOT NULL,
  company_name VARCHAR(200) NOT NULL,
  brand_name VARCHAR(200) NOT NULL,
  address VARCHAR(300) NOT NULL,
  agreement_date DATE NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  platforms VARCHAR(200) NOT NULL,
  scope TEXT NOT NULL,
  cost DECIMAL(12,2) NOT NULL,
  currency VARCHAR(8) NOT NULL DEFAULT 'LKR',
  pay_day TINYINT NOT NULL,
  invoice_day TINYINT NOT NULL,
  contact_name VARCHAR(120) NULL,
  contact_email VARCHAR(190) NULL,
  contact_phone VARCHAR(40) NULL,
  agency_signer VARCHAR(120) NULL,
  agency_title VARCHAR(120) NULL,
  agency_sig VARCHAR(80) NULL,
  agency_signed_at DATETIME NULL,
  agency_signed_by INT NULL,
  client_name VARCHAR(120) NULL,
  client_title VARCHAR(120) NULL,
  client_sig VARCHAR(80) NULL,
  client_signed_at DATETIME NULL,
  client_ip VARCHAR(64) NULL,
  client_agent VARCHAR(255) NULL,
  doc_hash CHAR(64) NULL,
  pdf_file VARCHAR(80) NULL,
  pdf_drive_id VARCHAR(120) NULL,
  emailed_at DATETIME NULL,
  email_error VARCHAR(255) NULL,
  viewed_at DATETIME NULL,
  sent_at DATETIME NULL,
  brand_id INT NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY (token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (!$has('agreements', 'package_id')) db()->exec('ALTER TABLE agreements ADD COLUMN package_id INT NULL, ADD COLUMN package_name VARCHAR(160) NULL');
    db()->exec("CREATE TABLE IF NOT EXISTS packages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  grp VARCHAR(80) NOT NULL,
  name VARCHAR(80) NOT NULL,
  price DECIMAL(12,2) NOT NULL,
  platforms VARCHAR(200) NOT NULL,
  scope TEXT NOT NULL,
  sort INT NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (!(int)val('SELECT COUNT(*) FROM packages')) seed_packages();
    if (!$has('notices', 'url')) db()->exec('ALTER TABLE notices ADD COLUMN url VARCHAR(500) NULL');
    if (!$has('task_files', 'public_at')) db()->exec('ALTER TABLE task_files ADD COLUMN public_at DATETIME NULL');
    if (!$has('push_subs', 'last_code')) db()->exec('ALTER TABLE push_subs ADD COLUMN last_try DATETIME NULL, ADD COLUMN last_code INT NULL, ADD COLUMN last_error VARCHAR(255) NULL');
    if (!$has('tasks', 'pz_post_id')) db()->exec('ALTER TABLE tasks ADD COLUMN pz_post_id VARCHAR(64) NULL, ADD COLUMN pz_scheduled_for DATETIME NULL, ADD COLUMN pz_status VARCHAR(20) NULL, ADD COLUMN pz_error VARCHAR(500) NULL, ADD COLUMN pz_targets TEXT NULL, ADD COLUMN pz_links TEXT NULL, ADD COLUMN pz_checked_at DATETIME NULL, ADD KEY (pz_status, pz_scheduled_for)');
    if (!$has('brands', 'postzen_accounts')) db()->exec('ALTER TABLE brands ADD COLUMN postzen_accounts TEXT NULL');
    db()->exec("CREATE TABLE IF NOT EXISTS meta_pages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  page_id VARCHAR(40) NOT NULL,
  name VARCHAR(200) NOT NULL,
  token TEXT NOT NULL,
  ig_id VARCHAR(40) NULL,
  ig_username VARCHAR(120) NULL,
  connected_by INT NULL,
  fb_user VARCHAR(120) NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY (page_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS social_posts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  task_id INT NOT NULL,
  target ENUM('fb','ig') NOT NULL,
  page_id VARCHAR(40) NOT NULL,
  ig_id VARCHAR(40) NULL,
  scheduled_for DATETIME NOT NULL,
  caption TEXT NULL,
  media TEXT NULL,
  media_token CHAR(32) NOT NULL,
  status ENUM('scheduled','processing','published','failed','canceled') NOT NULL DEFAULT 'scheduled',
  container_id VARCHAR(60) NULL,
  children VARCHAR(800) NULL,
  result_id VARCHAR(80) NULL,
  permalink VARCHAR(500) NULL,
  error VARCHAR(500) NULL,
  attempts INT NOT NULL DEFAULT 0,
  notified TINYINT(1) NOT NULL DEFAULT 0,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  published_at DATETIME NULL,
  KEY (status, scheduled_for), KEY (media_token),
  FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (!$has('brands', 'meta_page_id')) db()->exec('ALTER TABLE brands ADD COLUMN meta_page_id VARCHAR(40) NULL');
    db()->exec("CREATE TABLE IF NOT EXISTS campaigns (
  id INT AUTO_INCREMENT PRIMARY KEY,
  brand_id INT NOT NULL,
  name VARCHAR(200) NOT NULL,
  goal VARCHAR(20) NOT NULL DEFAULT 'awareness',
  idea TEXT NULL, deck_link VARCHAR(500) NULL, pitched_on DATE NULL,
  decision ENUM('waiting','confirmed','declined') NOT NULL DEFAULT 'waiting', decided_on DATE NULL,
  start_date DATE NULL, end_date DATE NULL, post_from DATE NULL, post_to DATE NULL,
  platforms VARCHAR(200) NULL, budget DECIMAL(12,2) NULL,
  audience TEXT NULL, message TEXT NULL, tone TEXT NULL, must TEXT NULL, donts TEXT NULL, refs TEXT NULL,
  manager_id INT NULL, designer_id INT NULL, editor_id INT NULL,
  status ENUM('pitched','planning','approval','production','declined') NOT NULL DEFAULT 'pitched',
  sent_at DATETIME NULL, approved_by INT NULL, approved_at DATETIME NULL, approval_note TEXT NULL,
  created_by INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (status), KEY (brand_id),
  FOREIGN KEY (brand_id) REFERENCES brands(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS campaign_dates (
  id INT AUTO_INCREMENT PRIMARY KEY, campaign_id INT NOT NULL, d DATE NOT NULL, what VARCHAR(200) NOT NULL, event_id INT NULL,
  FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS campaign_items (
  id INT AUTO_INCREMENT PRIMARY KEY, campaign_id INT NOT NULL,
  type ENUM('post','carousel','reel') NOT NULL DEFAULT 'post', slides INT NULL, with_story TINYINT(1) NOT NULL DEFAULT 0,
  live_at DATETIME NOT NULL, platforms VARCHAR(200) NULL, what TEXT NOT NULL, caption TEXT NULL, format VARCHAR(120) NULL,
  needs_shoot TINYINT(1) NOT NULL DEFAULT 0, assignee_id INT NULL, design_due DATE NULL, task_id INT NULL, tt_metrics TEXT NULL,
  KEY (campaign_id, live_at),
  FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS campaign_log (
  id INT AUTO_INCREMENT PRIMARY KEY, campaign_id INT NOT NULL, user_id INT NULL, actor VARCHAR(120) NULL, text VARCHAR(500) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (!$has('tasks', 'campaign_id')) db()->exec('ALTER TABLE tasks ADD COLUMN campaign_id INT NULL, ADD COLUMN campaign_item_id INT NULL, ADD KEY (campaign_id)');
    if (!$has('social_posts', 'metrics')) db()->exec('ALTER TABLE social_posts ADD COLUMN metrics TEXT NULL, ADD COLUMN metrics_at DATETIME NULL');
    db()->exec("CREATE TABLE IF NOT EXISTS ig_accounts (
  id INT AUTO_INCREMENT PRIMARY KEY, ig_user_id VARCHAR(40) NOT NULL, username VARCHAR(120) NULL, token TEXT NOT NULL,
  expires_at DATETIME NULL, connected_by INT NULL, active TINYINT(1) NOT NULL DEFAULT 1, updated_at DATETIME NOT NULL,
  UNIQUE KEY (ig_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (!$has('brands', 'ig_account_id')) db()->exec('ALTER TABLE brands ADD COLUMN ig_account_id VARCHAR(40) NULL');
    if (!$has('social_posts', 'via')) db()->exec("ALTER TABLE social_posts ADD COLUMN via ENUM('fb','ig') NOT NULL DEFAULT 'fb' AFTER target");
    db()->exec("CREATE TABLE IF NOT EXISTS tiktok_accounts (
  id INT AUTO_INCREMENT PRIMARY KEY, open_id VARCHAR(100) NOT NULL, display_name VARCHAR(120) NULL, username VARCHAR(120) NULL,
  token TEXT NOT NULL, expires_at DATETIME NULL, refresh TEXT NOT NULL, refresh_expires_at DATETIME NULL, creator_info TEXT NULL,
  connected_by INT NULL, warned TINYINT(1) NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1, updated_at DATETIME NOT NULL,
  UNIQUE KEY (open_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (!$has('brands', 'tiktok_open_id')) db()->exec('ALTER TABLE brands ADD COLUMN tiktok_open_id VARCHAR(100) NULL');
    db()->exec("ALTER TABLE social_posts MODIFY target ENUM('fb','ig','tt') NOT NULL, MODIFY ig_id VARCHAR(100) NULL");
    if (!$has('social_posts', 'tt_options')) db()->exec('ALTER TABLE social_posts ADD COLUMN tt_options TEXT NULL');
    // v38: "main person approves, others comment" — comment-only links
    db()->exec("ALTER TABLE tasks MODIFY approval_rule ENUM('any','all','main') NULL");
    if (!$has('approvals', 'role')) db()->exec("ALTER TABLE approvals ADD COLUMN role ENUM('approve','comment') NOT NULL DEFAULT 'approve'");
    set_setting('schema_version', '38');
    // v39: send files / ask for files
    db()->exec("CREATE TABLE IF NOT EXISTS file_shares (
  id INT AUTO_INCREMENT PRIMARY KEY, kind ENUM('send','request') NOT NULL, brand_id INT NULL, title VARCHAR(200) NOT NULL, message TEXT NULL,
  token VARCHAR(32) NOT NULL, code VARCHAR(255) NULL, expires_at DATETIME NULL, recipient_name VARCHAR(120) NULL, recipient_phone VARCHAR(40) NULL,
  internal_user_id INT NULL, links TEXT NULL, folder_id VARCHAR(100) NULL, status ENUM('open','closed') NOT NULL DEFAULT 'open',
  created_by INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, opened_at DATETIME NULL, open_count INT NOT NULL DEFAULT 0,
  downloads INT NOT NULL DEFAULT 0, received_at DATETIME NULL, received_by VARCHAR(120) NULL, seen_at DATETIME NULL, code_tries INT NOT NULL DEFAULT 0, code_locked_until DATETIME NULL,
  UNIQUE KEY (token), KEY (brand_id), KEY (internal_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS file_share_files (
  id INT AUTO_INCREMENT PRIMARY KEY, share_id INT NOT NULL, direction ENUM('out','in') NOT NULL, drive_file_id VARCHAR(100) NOT NULL,
  name VARCHAR(255) NOT NULL, mime VARCHAR(120) NULL, size BIGINT NOT NULL DEFAULT 0, added_by VARCHAR(120) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY (share_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS file_share_replies (
  id INT AUTO_INCREMENT PRIMARY KEY, share_id INT NOT NULL, name VARCHAR(120) NOT NULL, note TEXT NULL, links TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY (share_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    set_setting('schema_version', '39');
    // v40: file shares linked to a job (print file upload link and client download link)
    if (!$has('file_shares', 'task_id')) db()->exec('ALTER TABLE file_shares ADD COLUMN task_id INT NULL, ADD KEY (task_id)');
    set_setting('schema_version', '40');
    // v41: undo a change request
    if (!$has('tasks', 'undo_json')) db()->exec('ALTER TABLE tasks ADD COLUMN undo_json TEXT NULL');
    if (!$has('events', 'undone')) db()->exec('ALTER TABLE events ADD COLUMN undone TINYINT(1) NOT NULL DEFAULT 0');
    set_setting('schema_version', '41');
    // v42: story reels
    db()->exec("ALTER TABLE tasks MODIFY design_format ENUM('static','carousel','story') NULL");
    set_setting('schema_version', '42');
    // v43: client's country on agreements
    if (!$has('agreements', 'country')) db()->exec("ALTER TABLE agreements ADD COLUMN country VARCHAR(60) NOT NULL DEFAULT 'Sri Lanka'");
    set_setting('schema_version', '43');
    // v44: put a job on hold
    if (!$has('tasks', 'on_hold')) db()->exec('ALTER TABLE tasks ADD COLUMN on_hold TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN hold_note VARCHAR(255) NULL, ADD COLUMN hold_by VARCHAR(120) NULL, ADD COLUMN hold_at DATETIME NULL');
    set_setting('schema_version', '44');
    // v45: ideation mood boards
    ideas_migrate();
    set_setting('schema_version', '45');
    if (!$has('idea_boards', 'brief_refs')) db()->exec('ALTER TABLE idea_boards ADD COLUMN brief_refs TEXT NULL AFTER brief');
    set_setting('schema_version', '46');
    if (!$has('tasks', 'view_token')) db()->exec('ALTER TABLE tasks ADD COLUMN view_token VARCHAR(40) NULL, ADD UNIQUE KEY view_token (view_token)');
    set_setting('schema_version', '47');
    if (!$has('tasks', 'art_options')) db()->exec('ALTER TABLE tasks ADD COLUMN art_options TINYINT(1) NOT NULL DEFAULT 0');
    if (!$has('approvals', 'chosen_file')) db()->exec('ALTER TABLE approvals ADD COLUMN chosen_file INT NULL');
    set_setting('schema_version', '48');
    if (!$has('tasks', 'hold_remind_at')) db()->exec('ALTER TABLE tasks ADD COLUMN hold_remind_at DATETIME NULL, ADD COLUMN hold_remind_to INT NULL');
    set_setting('schema_version', '49');
    reports_migrate();
    set_setting('schema_version', '50');
    if (!$has('calendars', 'date_from')) db()->exec('ALTER TABLE calendars ADD COLUMN date_from DATE NULL, ADD COLUMN date_to DATE NULL');
    try { db()->exec('ALTER TABLE calendars DROP INDEX brand_id, ADD INDEX brand_month (brand_id, month)'); } catch (Throwable $e) { /* already changed */ }
    set_setting('schema_version', '51');
    if (!$has('tasks', 'auto_submit_at')) db()->exec('ALTER TABLE tasks ADD COLUMN auto_submit_at DATETIME NULL, ADD COLUMN auto_submit_by INT NULL');
    set_setting('schema_version', '52');
}

// Who's online: the app is open in a browser tab (or the phone app) and being used.
const ONLINE_SECONDS = 90;
function touch_presence(array $u): void {
    q('UPDATE users SET last_seen_at = NOW() WHERE id = ? AND (last_seen_at IS NULL OR last_seen_at < NOW() - INTERVAL 20 SECOND)', [$u['id']]);
}
function team_presence(): array {
    $out = [];
    foreach (rows("SELECT id, name, role, last_seen_at, TIMESTAMPDIFF(SECOND, last_seen_at, NOW()) secs FROM users WHERE active = 1 AND role <> 'client' ORDER BY FIELD(role, 'admin', 'manager', 'designer'), name") as $p) {
        $on = $p['secs'] !== null && (int)$p['secs'] <= ONLINE_SECONDS;
        $out[] = ['id' => (int)$p['id'], 'name' => $p['name'], 'role' => ROLES[$p['role']] ?? $p['role'], 'online' => $on,
            'text' => $on ? 'Online' : ($p['last_seen_at'] ? 'Away · seen ' . ago($p['last_seen_at']) : 'Away · not seen yet')];
    }
    usort($out, fn($a, $b) => $b['online'] <=> $a['online']);
    return $out;
}

// One shared link per job version, for sending to the client's WhatsApp group. Each person picks their name.
function group_token(array $t): ?string {
    $live = "task_id = ? AND version = ? AND forwarded_from IS NULL AND status <> 'closed' AND role = 'approve'";
    $g = val("SELECT group_token FROM approvals WHERE $live AND group_token IS NOT NULL LIMIT 1", [$t['id'], $t['version']]);
    if ($g) return (string)$g;
    if (!val("SELECT COUNT(*) FROM approvals WHERE $live", [$t['id'], $t['version']])) return null;
    $g = token(10);
    q("UPDATE approvals SET group_token = ? WHERE $live", [$g, $t['id'], $t['version']]);
    return $g;
}
// The group link went out: counts as sent for everyone on it.
function mark_group_sent(array $t, ?array $u, string $via): bool {
    $ids = array_map('intval', array_column(rows('SELECT id FROM approvals WHERE task_id = ? AND version = ? AND forwarded_from IS NULL AND sent_at IS NULL', [$t['id'], $t['version']]), 'id'));
    if (!$ids) return false;
    q('UPDATE approvals SET sent_at = NOW(), sent_by = ?, sent_via = ? WHERE id IN (' . implode(',', $ids) . ')', [$u['id'] ?? null, $via]);
    $how = ['whatsapp' => ' on WhatsApp', 'copy' => ' (copied the link)', 'manual' => ''][$via] ?? '';
    if ($u) log_event((int)$t['id'], $u, 'sent the group approval link to the client' . $how);
    return true;
}

// Record that a client approval link went out (only the first time counts).
function mark_link_sent(int $approvalId, ?array $u, string $via): bool {
    $a = row('SELECT a.*, t.title FROM approvals a JOIN tasks t ON t.id = a.task_id WHERE a.id = ?', [$approvalId]);
    if (!$a || $a['sent_at']) return false;
    q('UPDATE approvals SET sent_at = NOW(), sent_by = ?, sent_via = ? WHERE id = ? AND sent_at IS NULL', [$u['id'] ?? null, $via, $approvalId]);
    $how = ['whatsapp' => ' on WhatsApp', 'copy' => ' (copied the link)', 'manual' => '', 'auto' => ' automatically on WhatsApp'][$via] ?? '';
    log_event((int)$a['task_id'], $u, 'sent the approval link to ' . $a['approver_name'] . $how);
    return true;
}
// Client links for the current version that nobody has sent yet.
function unsent_links(array $t): int {
    return (int)val("SELECT COUNT(*) FROM approvals WHERE task_id = ? AND version = ? AND status = 'pending' AND forwarded_from IS NULL AND sent_at IS NULL", [$t['id'], $t['version']]);
}

// The agency's own "brand" for internal work. Made the first time someone asks for it.
function internal_brand_id(): int {
    $id = (int)val('SELECT id FROM brands WHERE is_internal = 1 ORDER BY id LIMIT 1');
    if ($id) return $id;
    q("INSERT INTO brands (name, color, approval_rule, is_internal) VALUES (?, '#111827', 'any', 1)", [(string)cfg('agency_name', 'The Difference Digital') . ' (internal)']);
    return (int)db()->lastInsertId();
}

function task_get(int $id): ?array {
    return row('SELECT t.*, b.name AS brand_name, b.color AS brand_color, b.approval_rule AS brand_rule, d.name AS designer_name
        FROM tasks t JOIN brands b ON b.id = t.brand_id LEFT JOIN users d ON d.id = t.designer_id WHERE t.id = ?', [$id]);
}
function brand_get(int $id): ?array { return row('SELECT * FROM brands WHERE id = ?', [$id]); }
function user_get(?int $id): ?array { return $id ? row('SELECT * FROM users WHERE id = ?', [$id]) : null; }

function log_event(int $taskId, ?array $user, string $text, string $kind = 'log', ?string $actor = null, ?int $fileId = null): void {
    q('INSERT INTO events (task_id, user_id, actor, kind, text, file_id) VALUES (?, ?, ?, ?, ?, ?)', [$taskId, $user['id'] ?? null, $actor ?? ($user['name'] ?? 'System'), $kind, $text, $fileId]);
}
function set_stage(int $taskId, string $stage): void {
    q('UPDATE tasks SET stage = ?, stage_since = NOW(), auto_submit_at = NULL' . ($stage === 'posted' ? ', posted_at = NOW(), urgent = 0' : '') . ' WHERE id = ?', [$stage, $taskId]);
}
function current_files(array $t): array {
    return rows("SELECT * FROM task_files WHERE task_id = ? AND version = ? AND kind = 'art' ORDER BY COALESCE(sort, id), id", [$t['id'], $t['version']]);
}
function version_approvals(array $t, ?int $version = null): array {
    return rows('SELECT * FROM approvals WHERE task_id = ? AND version = ? ORDER BY id', [$t['id'], $version ?? $t['version']]);
}
function task_rule(array $t): string { return $t['approval_rule'] ?: $t['brand_rule']; }
function short(string $title): string { return mb_strlen($title) > 60 ? mb_substr($title, 0, 57) . '...' : $title; }

function create_task(array $u, array $d): int {
    $stage = $d['send'] ? 'brief' : 'request';
    q('INSERT INTO tasks (brand_id, title, brief, caption, platform, due_date, stage, is_print, print_specs, designer_id, created_by, source_message_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
        $d['brand_id'], $d['title'], $d['brief'], $d['caption'], $d['platform'], $d['due_date'] ?: null, $stage, !empty($d['is_print']) ? 1 : 0, ($d['print_specs'] ?? '') ?: null, $d['designer_id'] ?: null, $u['id'], $d['source_message_id'] ?: null,
    ]);
    $id = (int)db()->lastInsertId();
    if (in_array($d['job_type'] ?? '', ['reel', 'blog'], true)) q('UPDATE tasks SET job_type = ?, design_format = ? WHERE id = ?', [$d['job_type'], ($d['job_type'] === 'reel' && ($d['reel_format'] ?? '') === 'story') ? 'story' : null, $id]);
    elseif (empty($d['is_print']) && ($d['job_type'] ?? 'design') === 'design') q('UPDATE tasks SET design_format = ?, slide_count = ? WHERE id = ?', [($d['design_format'] ?? '') === 'carousel' ? 'carousel' : 'static', ($d['design_format'] ?? '') === 'carousel' ? (max(0, min(20, (int)($d['slide_count'] ?? 0))) ?: null) : null, $id]);
    if (!empty($d['internal'])) q('UPDATE tasks SET is_internal = 1 WHERE id = ?', [$id]);
    if (!empty($d['urgent'])) q('UPDATE tasks SET urgent = 1, urgent_note = ? WHERE id = ?', [($d['urgent_note'] ?? '') ?: null, $id]);
    log_event($id, $u, 'created this request' . ($d['source_message_id'] ? ' from a chat message' : ''));
    if ($d['designer_id']) workload_check((int)$d['designer_id'], $u, $id);
    if ($d['source_message_id']) q('UPDATE messages SET task_id = ? WHERE id = ?', [$id, $d['source_message_id']]);
    if ($stage === 'brief') {
        log_event($id, $u, 'sent it for brief approval');
        alert_role('admin', (!empty($d['urgent']) ? 'URGENT. ' : '') . 'New brief to approve: "' . short($d['title']) . '". ' . url('task', ['id' => $id]), $id, (int)$u['id']);
    }
    return $id;
}

// After the client signs off: print jobs go to the designer for the print PDF, social posts go to the manager to post.
// A pop-up on someone's screen (shown on whichever page they have open).
function notify_popup(int $userId, ?int $taskId, string $title, string $body = '', ?string $url = null): void {
    try { q('INSERT INTO notices (user_id, task_id, title, body, url) VALUES (?, ?, ?, ?, ?)', [$userId, $taskId, mb_substr($title, 0, 200), mb_substr($body, 0, 500), $url ? mb_substr($url, 0, 500) : null]); }
    catch (Throwable $e) { error_log('[notice] ' . $e->getMessage()); }
}
function my_notices(array $u): array {
    return rows('SELECT n.*, t.title task_title FROM notices n LEFT JOIN tasks t ON t.id = n.task_id WHERE n.user_id = ? AND n.seen_at IS NULL AND n.created_at > NOW() - INTERVAL 3 DAY ORDER BY n.id', [$u['id']]);
}

function after_client_approval(array $t, string $who): void {
    q('UPDATE tasks SET approved_at = NOW() WHERE id = ?', [$t['id']]);
    // Pop-up for the manager who looks after this brand
    $mgr = (int)val('SELECT manager_id FROM brands WHERE id = ?', [$t['brand_id']]);
    $me = me();
    $title = '"' . short($t['title']) . '"';
    $link = url('task', ['id' => $t['id']]);
    if ((int)$t['is_print'] === 1) {
        set_stage((int)$t['id'], 'printfile');
        log_event((int)$t['id'], null, 'Client approval complete. Waiting for the print-ready PDF.', 'log', 'System');
        alert_user(user_get((int)$t['designer_id']), "Client approved $title. Please upload the print-ready PDF on the job. $link", (int)$t['id']);
        alert_role('manager', "$who approved $title. The designer is preparing the print file.", (int)$t['id']);
    } else {
        set_stage((int)$t['id'], 'ready');
        log_event((int)$t['id'], null, 'Client approval complete. Ready to post.', 'log', 'System');
        alert_role('manager', "Client approved $title ($who). Ready to post. $link", (int)$t['id']);
    }
    alert_role('admin', "$who approved $title.", (int)$t['id']);
    after_response(function () use ($t) { try { collect_finals($t); } catch (Throwable $e) { error_log('[workflow finals] ' . $e->getMessage()); } }); // Drive can be slow: file the finals after the page has loaded
}

// The client asks for changes after they already approved (or after it was posted or delivered).
// From the client or a manager it goes to the account lead first; logged by the account lead it goes straight to design.
// A client approver passes their link on to someone else (e.g. their MD). That person's answer counts as theirs.
function forward_approval(array $a, array $t, string $toName, string $toPhone, string $byName): array {
    if ($a['forwarded_from']) throw new RuntimeException('This link was already forwarded to you, so it can\'t be forwarded again.');
    if ($toName === '') throw new RuntimeException('Enter the name of the person you want to send it to.');
    if ((int)val("SELECT COUNT(*) FROM approvals WHERE forwarded_from = ?", [$a['id']]) >= 5) throw new RuntimeException('This has already been forwarded to 5 people.');
    q('INSERT INTO approvals (task_id, version, approver_id, approver_name, approver_phone, token, forwarded_from) VALUES (?, ?, NULL, ?, ?, ?, ?)', [$a['task_id'], $a['version'], mb_substr($toName, 0, 120), mb_substr($toPhone, 0, 30) ?: null, token(10), $a['id']]);
    $new = row('SELECT * FROM approvals WHERE id = ?', [db()->lastInsertId()]);
    log_event((int)$t['id'], null, 'forwarded the approval link to ' . $new['approver_name'], 'log', $byName);
    alert_role('manager', "$byName forwarded \"" . short($t['title']) . "\" to {$new['approver_name']} for approval.", (int)$t['id']);
    return $new;
}

// ---- Undo a change request ----
// Before a job is sent back for changes, remember where it was, so a manager can put it back if the changes were asked by mistake.
function undo_remember(array $t, string $kind, string $toStage, int $toVersion, string $by): void {
    $id = (int)$t['id'];
    $snap = [
        'kind' => $kind, 'by' => $by, 'at' => date('Y-m-d H:i:s'),
        'from_stage' => (string)$t['stage'], 'from_version' => (int)$t['version'], 'from_since' => (string)$t['stage_since'],
        'to_stage' => $toStage, 'to_version' => $toVersion,
        'approvals' => array_map('intval', array_column(rows("SELECT id FROM approvals WHERE task_id = ? AND status = 'pending'", [$id]), 'id')),
        'delivery_token' => $t['delivery_token'] ?? null,
        'social' => function_exists('social_target_name') ? array_map('intval', array_column(rows("SELECT id FROM social_posts WHERE task_id = ? AND status = 'scheduled'", [$id]), 'id')) : [],
        'had_pz' => !empty($t['pz_post_id']) && in_array((string)$t['pz_status'], ['', 'scheduled'], true),
        'work_log' => (int)val('SELECT COALESCE(MAX(id), 0) FROM work_log'),
        'events' => (int)val('SELECT COALESCE(MAX(id), 0) FROM events WHERE task_id = ?', [$id]),
    ];
    q('UPDATE tasks SET undo_json = ? WHERE id = ?', [json_encode($snap), $id]);
}
// The saved state, if the job is still exactly where the change request left it (and nothing new was uploaded).
// For jobs sent back before undo existed: work out where it was from the activity.
function undo_guess(array $t): ?array {
    $id = (int)$t['id']; $v = (int)$t['version'];
    if (!in_array($t['stage'], ['design', 'brief'], true) || $v < 2) return null;
    $prev = $v - 1;
    $ev = row("SELECT * FROM events WHERE task_id = ? AND kind = 'log' AND (text LIKE 'asked for changes%' OR text LIKE 'pulled it back from the client for changes%') ORDER BY id DESC LIMIT 1", [$id]);
    if (!$ev) return null;
    $txt = (string)$ev['text'];
    $late = str_starts_with($txt, 'asked for changes after approval');
    if (!$late && $t['stage'] !== 'design') return null;
    if ($late) $from = $t['posted_at'] ? 'posted' : ((int)$t['is_print'] === 1 && !val("SELECT COUNT(*) FROM task_files WHERE task_id = ? AND kind = 'print'", [$id]) ? 'printfile' : 'ready');
    elseif (str_starts_with($txt, 'pulled it back') || str_starts_with($txt, 'asked for changes on version')) $from = 'client';
    else $from = 'review';
    $reopen = $from === 'client' ? array_map('intval', array_column(rows("SELECT id FROM approvals WHERE task_id = ? AND version = ? AND (status = 'changes' OR (status = 'closed' AND responded_at IS NULL))", [$id, $prev]), 'id')) : [];
    $wl = (int)val("SELECT COALESCE(MAX(id), 0) FROM work_log WHERE task_id = ? AND kind = 'changes' AND version = ?", [$id, $prev]);
    return ['kind' => $late ? 'late' : $from, 'by' => (string)$ev['actor'], 'at' => (string)$ev['created_at'],
        'from_stage' => $from, 'from_version' => $prev, 'from_since' => '', 'to_stage' => (string)$t['stage'], 'to_version' => $v,
        'approvals' => $reopen, 'delivery_token' => null, 'social' => [], 'had_pz' => false,
        'work_log' => $wl ? $wl - 1 : PHP_INT_MAX, 'events' => (int)$ev['id'] - 1];
}
function undo_info(array $t): ?array {
    $s = !empty($t['undo_json']) ? json_decode((string)$t['undo_json'], true) : null;
    if (!is_array($s) || $t['stage'] !== ($s['to_stage'] ?? '') || (int)$t['version'] !== (int)($s['to_version'] ?? 0)) $s = undo_guess($t);
    if (!$s) return null;
    $s['blocked'] = '';
    if ((int)$s['to_version'] !== (int)$s['from_version']) {
        if (val("SELECT COUNT(*) FROM task_files WHERE task_id = ? AND version = ? AND kind = 'art'", [$t['id'], $s['to_version']])) $s['blocked'] = 'The designer has already uploaded version ' . (int)$s['to_version'] . '. Delete those files first if you still want to undo.';
        elseif (val('SELECT COUNT(*) FROM blog_versions WHERE task_id = ? AND version = ?', [$t['id'], $s['to_version']])) $s['blocked'] = 'Version ' . (int)$s['to_version'] . ' has already been written.';
    }
    return $s;
}
function undo_changes(array $t, array $u): string {
    $s = undo_info($t);
    if (!$s) throw new RuntimeException('This change request can no longer be undone. The job has moved on.');
    if ($s['blocked'] !== '') throw new RuntimeException($s['blocked']);
    $id = (int)$t['id']; $title = '"' . short($t['title']) . '"'; $link = url('task', ['id' => $id]);
    $from = (string)$s['from_stage'];
    q('UPDATE tasks SET version = ?, stage = ?, stage_since = ?, undo_json = NULL WHERE id = ?', [(int)$s['from_version'], $from, $s['from_since'] ?: date('Y-m-d H:i:s'), $id]);
    if ($s['kind'] === 'late') q('UPDATE tasks SET late_changes = GREATEST(late_changes - 1, 0), delivery_token = COALESCE(delivery_token, ?) WHERE id = ?', [$s['delivery_token'], $id]);
    // Reopen the client links that were open, and the one that asked for changes.
    $reopen = array_map('intval', (array)$s['approvals']);
    if ($reopen) q("UPDATE approvals SET status = 'pending', responded_at = NULL, comment = NULL, voice_file_id = NULL WHERE task_id = ? AND id IN (" . implode(',', $reopen) . ')', [$id]);
    // The change notes stay in the activity, marked as undone, and drop out of "Changes asked".
    q("UPDATE events SET undone = 1 WHERE task_id = ? AND id > ? AND kind = 'note'", [$id, (int)$s['events']]);
    // Don't count the change in the designer's numbers.
    q("DELETE FROM work_log WHERE task_id = ? AND id > ? AND kind IN ('changes','assigned')", [$id, (int)$s['work_log']]);
    // Scheduled posts that were stopped: put back the ones that are still in the future.
    $back = []; $missed = [];
    foreach (array_map('intval', (array)$s['social']) as $sid) {
        $sp = row("SELECT * FROM social_posts WHERE id = ? AND task_id = ? AND status = 'canceled'", [$sid, $id]);
        if (!$sp) continue;
        $name = function_exists('social_target_name') ? social_target_name((string)$sp['target']) : 'Post';
        if (strtotime((string)$sp['scheduled_for']) > time() + 60) { q("UPDATE social_posts SET status = 'scheduled', updated_at = NOW() WHERE id = ?", [$sid]); $back[] = $name . ' (' . date('j M, g:i a', strtotime((string)$sp['scheduled_for'])) . ')'; }
        else $missed[] = $name;
    }
    $label = stage_label($from, (int)$t['is_print'] === 1, is_blog($t) ? 'blog' : (is_reel($t) ? 'reel' : false));
    log_event($id, $u, 'undid the change request from ' . $s['by'] . ' (back to version ' . (int)$s['from_version'] . ', ' . strtolower($label) . ')');
    if ((int)$t['designer_id'] && (int)$s['to_version'] !== (int)$s['from_version']) alert_user(user_get((int)$t['designer_id']), "No changes needed on $title after all: " . $u['name'] . " undid the change request. $link", $id);
    alert_role('manager', $u['name'] . " undid the change request on $title. It's back to: $label. $link", $id, (int)$u['id']);
    if ($u['role'] !== 'admin') alert_role('admin', $u['name'] . " undid the change request on $title. It's back to: $label. $link", $id);
    $msg = 'Undone. It\'s back to version ' . (int)$s['from_version'] . ' (' . strtolower($label) . ').';
    if ($reopen && $from === 'client') $msg .= ' The client links work again.';
    if ($back) $msg .= ' Scheduled again: ' . implode(', ', $back) . '.';
    if ($missed) $msg .= ' Its posting time has passed for ' . implode(', ', $missed) . ': schedule it again.';
    if (!empty($s['had_pz'])) $msg .= ' The PostZen post was removed: schedule it again.';
    return $msg;
}

// When an approved post is changed, stop any posting that hasn't happened yet. Returns what was stopped and what is already live.
function pull_back_posting(array $t, string $by): array {
    $id = (int)$t['id']; $stopped = []; $live = []; $busy = [];
    if (function_exists('social_target_name')) {
        foreach (rows("SELECT * FROM social_posts WHERE task_id = ? AND status IN ('scheduled','processing','published')", [$id]) as $sp) {
            $name = social_target_name((string)$sp['target']);
            if ($sp['status'] === 'scheduled') $stopped[] = $name . ' (was due ' . date('j M, g:i a', strtotime((string)$sp['scheduled_for'])) . ')';
            elseif ($sp['status'] === 'processing') $busy[] = $name;
            else $live[] = $name . ($sp['permalink'] ? ': ' . $sp['permalink'] : '');
        }
        if ($stopped) { q("UPDATE social_posts SET status = 'canceled', updated_at = NOW() WHERE task_id = ? AND status = 'scheduled'", [$id]); }
    }
    if (!empty($t['pz_post_id']) && function_exists('pz_api')) {
        if (in_array((string)$t['pz_status'], ['', 'scheduled'], true)) {
            try { pz_api('DELETE', 'posts/' . rawurlencode((string)$t['pz_post_id'])); $ok = true; }
            catch (Throwable $e) { $ok = str_contains($e->getMessage(), '404') || str_contains(strtolower($e->getMessage()), 'not found'); error_log('[pull back pz] ' . $e->getMessage()); }
            if ($ok) { $stopped[] = 'PostZen' . ($t['pz_scheduled_for'] ? ' (was due ' . date('j M, g:i a', strtotime((string)$t['pz_scheduled_for'])) . ')' : ''); q('UPDATE tasks SET pz_post_id = NULL, pz_scheduled_for = NULL, pz_status = NULL, pz_error = NULL, pz_targets = NULL WHERE id = ?', [$id]); }
            else $busy[] = 'PostZen (cancel it in PostZen by hand)';
        } elseif ((string)$t['pz_status'] === 'published') $live[] = 'PostZen';
        else $busy[] = 'PostZen';
    }
    if ($stopped) log_event($id, null, 'stopped the scheduled post: ' . implode(', ', $stopped), 'log', $by);
    return ['stopped' => $stopped, 'live' => $live, 'busy' => $busy];
}

function late_change(array $t, ?array $u, string $who, string $comment, ?int $voiceId, bool $direct, array $markIds = []): array {
    $id = (int)$t['id'];
    $title = '"' . short($t['title']) . '"';
    $link = url('task', ['id' => $id]);
    undo_remember($t, 'late', $direct ? 'design' : 'brief', (int)$t['version'] + 1, $who);
    $pb = pull_back_posting($t, 'Workflow (changes asked after approval)');
    q("UPDATE approvals SET status = 'closed' WHERE task_id = ? AND status = 'pending'", [$id]);
    q('UPDATE tasks SET version = version + 1, late_changes = late_changes + 1, delivery_token = NULL WHERE id = ?', [$id]);
    set_stage($id, $direct ? 'design' : 'brief');
    if ($direct && (int)$t['designer_id']) work_log($id, (int)$t['designer_id'], 'assigned', (int)$t['version'] + 1);
    $what = $comment !== '' ? $comment : ($voiceId ? 'Voice note' : '');
    work_log($id, (int)$t['designer_id'], 'changes', (int)$t['version']);
    log_event($id, $u, 'asked for changes after approval (was ' . stage_label($t['stage'], (int)$t['is_print'] === 1) . ', now version ' . ($t['version'] + 1) . ')', 'log', $u ? null : $who);
    if ($what !== '') log_event($id, $u, $what, 'note', $u ? $who . ' (logged by ' . $u['name'] . ')' : $who . ' (client)', $voiceId);
    log_markups($id, $markIds, $who . ' (client)');
    $posting = ($pb['stopped'] ? ' Posting stopped: ' . implode('; ', $pb['stopped']) . '.' : '')
        . ($pb['busy'] ? ' Check by hand, it may be posting right now: ' . implode('; ', $pb['busy']) . '.' : '')
        . ($pb['live'] ? ' Already live, take it down by hand if needed: ' . implode('; ', $pb['live']) . '.' : '');
    if ($direct) {
        alert_user(user_get((int)$t['designer_id']), "Late change on $title from $who: " . ($comment !== '' ? $comment : ($voiceId ? 'see the voice note' : 'see the marked-up design')) . ". $link", $id);
        if ($posting !== '') alert_role('admin', "$who changed their mind on $title after approving.$posting $link", $id, $u ? (int)$u['id'] : null);
    } else {
        alert_role('admin', "$who changed their mind on $title after approving and asked for changes.$posting Check it before it goes to the designer. $link", $id);
    }
    // Managers: everyone, so whoever scheduled it knows not to post it by hand.
    alert_role('manager', "$who asked for changes on $title after approving it.$posting $link", $id, $u ? (int)$u['id'] : null);
    // Whoever scheduled it, if they aren't a manager or admin (or the person logging this).
    $sched = val("SELECT created_by FROM social_posts WHERE task_id = ? ORDER BY id DESC LIMIT 1", [$id]);
    if ($sched && (!$u || (int)$sched !== (int)$u['id'])) { $su = user_get((int)$sched); if ($su && !in_array($su['role'], ['admin', 'manager'], true)) alert_user($su, "$who asked for changes on $title.$posting $link", $id); }
    return $pb;
}

// Returns a message for the person who clicked, or throws on a problem.
// Open jobs on one person's plate (anything not yet posted).
const WORKLOAD_LIMIT = 10;
function open_jobs(int $userId): int {
    static $cache = [];
    return $cache[$userId] ??= (int)val("SELECT COUNT(*) FROM tasks WHERE designer_id = ? AND stage IN ('request','brief','design','printfile') AND on_hold = 0", [$userId]);
}
// After someone is given a job: if they now have more than 10 open jobs, tell the person who assigned it.
function workload_check(int $designerId, array $by, ?int $taskId = null): string {
    static $told = [];
    if (!$designerId) return '';
    $n = (int)val("SELECT COUNT(*) FROM tasks WHERE designer_id = ? AND stage IN ('request','brief','design','printfile') AND on_hold = 0", [$designerId]);
    if ($n <= WORKLOAD_LIMIT) return '';
    $d = user_get($designerId);
    $msg = 'Heads up: ' . ($d['name'] ?? 'They') . ' now has ' . $n . ' jobs in progress. You may want to give some to someone else or move due dates.';
    if (!isset($told[$designerId]) && (int)$by['id'] !== $designerId && in_array($by['role'], ['admin', 'manager'], true)) {
        $told[$designerId] = true;
        alert_user($by, $msg . ' ' . url('board'), $taskId);
    }
    return ' ' . $msg;
}

function do_action(array $t, array $u, string $act, array $in): string {
    $before = (int)$t['designer_id'];
    $out = do_action_inner($t, $u, $act, $in);
    $after = (int)val('SELECT designer_id FROM tasks WHERE id = ?', [$t['id']]);
    if ($after && $after !== $before) $out .= workload_check($after, $u, (int)$t['id']);
    return $out;
}
function do_action_inner(array $t, array $u, string $act, array $in): string {
    $role = $u['role'];
    $note = trim((string)($in['note'] ?? ''));
    $title = '"' . short($t['title']) . '"';
    $link = url('task', ['id' => $t['id']]);
    $need = function (string ...$roles) use ($role) { if (!in_array($role, $roles, true)) throw new RuntimeException('Your role can\'t do that.'); };
    $worker = function () use ($t, $u) { if (!does_the_work($t, $u)) throw new RuntimeException('Only the person doing this job (or the account lead) can do that.'); };
    $at = function (string ...$stages) use ($t) { if (!in_array($t['stage'], $stages, true)) throw new RuntimeException('This post has already moved on. Refresh the page.'); };

    switch ($act) {
        case 'to_brief':
            $need('admin', 'manager'); $at('request');
            set_stage($t['id'], 'brief'); log_event($t['id'], $u, 'sent it for brief approval');
            alert_role('admin', "New brief to approve: $title. $link", $t['id'], (int)$u['id']);
            return 'Sent for brief approval.';

        case 'approve_brief':
            $need('admin'); $at('brief', 'request');
            $designer = (int)($in['designer_id'] ?? 0) ?: (int)$t['designer_id'];
            if (!$designer) throw new RuntimeException('Pick a designer first.');
            q('UPDATE tasks SET designer_id = ? WHERE id = ?', [$designer, $t['id']]);
            set_stage($t['id'], 'design');
            $d = user_get($designer);
            log_event($t['id'], $u, 'approved the brief and assigned ' . ($d['name'] ?? 'a designer'));
            work_log((int)$t['id'], $designer, 'assigned', (int)$t['version']);
            if ($note) log_event($t['id'], $u, $note, 'note');
            alert_user($d, (is_reel($t) ? 'New reel to edit: ' : 'New design task: ') . "$title" . ($note ? ". Note: $note" : '') . ". $link", $t['id']);
            return 'Brief approved and sent to ' . ($d['name'] ?? 'the designer') . '.';

        case 'brief_back':
            $need('admin'); $at('brief');
            if (!$note) throw new RuntimeException('Add a note saying what the brief needs.');
            set_stage($t['id'], 'request');
            log_event($t['id'], $u, 'sent the brief back'); log_event($t['id'], $u, $note, 'note');
            alert_role('manager', "Brief needs work on $title: $note. $link", $t['id']);
            return 'Brief sent back to the manager.';

        case 'submit':
            $worker(); $at('design');
            $cur = current_files($t);
            if (is_blog($t)) {
                if (isset($in['blog_body'])) { q('UPDATE tasks SET blog_body = ? WHERE id = ?', [trim((string)$in['blog_body']), $t['id']]); $t['blog_body'] = trim((string)$in['blog_body']); }
                if (trim((string)$t['blog_body']) === '' && !$cur) throw new RuntimeException('Write the blog (or upload the document) first.');
                if (trim((string)$t['blog_body']) !== '') q('REPLACE INTO blog_versions (task_id, version, body, saved_by) VALUES (?, ?, ?, ?)', [$t['id'], $t['version'], $t['blog_body'], $u['id']]);
            } elseif (!$cur) throw new RuntimeException('Upload the artwork for version ' . $t['version'] . ' first.');
            if (is_carousel($t) && count($cur) < 2) throw new RuntimeException('A carousel needs at least 2 slides. Upload the other slides first.');
            if (is_carousel($t) && (int)$t['slide_count'] && count($cur) !== (int)$t['slide_count'] && empty($in['confirm_slides'])) throw new RuntimeException('The brief asks for ' . (int)$t['slide_count'] . ' slides but you uploaded ' . count($cur) . '. Tick "Slide count is right" to submit anyway.');
            set_stage($t['id'], 'review');
            log_event($t['id'], $u, 'submitted version ' . $t['version'] . ' for review');
            work_log((int)$t['id'], (int)$t['designer_id'] ?: (int)$u['id'], 'submitted', (int)$t['version'], on_time_now($t['due_date']));
            if ($note) log_event($t['id'], $u, $note, 'note');
            alert_role('admin', $u['name'] . " submitted $title v{$t['version']} for your review. $link", $t['id'], (int)$u['id']);
            if (($bm = brand_manager_id((int)$t['brand_id'])) && $bm !== (int)$u['id']) {
                alert_user(user_get($bm), $u['name'] . " submitted $title v{$t['version']} for internal review (you or the account lead can review it). $link", $t['id']);
            }
            return 'Submitted for review.';

        case 'request_changes':
            if (!can_review($t, $u)) throw new RuntimeException('Only the account lead or this brand\'s manager can review it.'); $at('review');
            if (!$note) throw new RuntimeException('Add a note saying what should change.');
            undo_remember($t, 'review', 'design', (int)$t['version'] + 1, $u['name']);
            q('UPDATE tasks SET version = version + 1 WHERE id = ?', [$t['id']]);
            set_stage($t['id'], 'design');
            log_event($t['id'], $u, 'asked for changes (now version ' . ($t['version'] + 1) . ')');
            work_log((int)$t['id'], (int)$t['designer_id'], 'changes', (int)$t['version']); log_event($t['id'], $u, $note, 'note');
            alert_user(user_get((int)$t['designer_id']), "Changes needed on $title: $note. $link", $t['id']);
            return 'Changes sent to the designer.';

        case 'approve_internal':
            if (!can_review($t, $u)) throw new RuntimeException('Only the account lead or this brand\'s manager can review it.'); $at('review');
            if (is_internal($t)) {
                // Internal work has no client step: your approval is the final one.
                if (isset($in['caption'])) q('UPDATE tasks SET caption = ? WHERE id = ?', [trim((string)$in['caption']), $t['id']]);
                q('UPDATE tasks SET approved_at = NOW() WHERE id = ?', [$t['id']]);
                if ((int)$t['is_print'] === 1) {
                    set_stage((int)$t['id'], 'printfile');
                    alert_user(user_get((int)$t['designer_id']), "Approved $title. Please upload the print-ready PDF. $link", (int)$t['id']);
                } else set_stage((int)$t['id'], 'ready');
                log_event($t['id'], $u, 'approved the internal work' . ($note ? ": $note" : ''));
                alert_role('manager', "Approved (internal): $title" . ((int)$t['is_print'] === 1 ? '. The designer is preparing the print file.' : ' is ready.') . " $link", $t['id']);
                return (int)$t['is_print'] === 1 ? 'Approved. The designer has been asked for the print file.' : 'Approved. It is ready to use.';
            }
            $rule = in_array($in['rule'] ?? '', ['all', 'main'], true) ? $in['rule'] : 'any';
            $mainId = (int)($in['main_approver'] ?? 0);
            $ids = array_map('intval', (array)($in['approvers'] ?? []));
            $appr = $ids ? rows('SELECT * FROM approvers WHERE brand_id = ? AND active = 1 AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', array_merge([$t['brand_id']], $ids)) : [];
            if (!$appr) throw new RuntimeException('Pick at least one client approver. Add approvers to this brand in Settings.');
            if ($rule === 'main' && !in_array($mainId, array_map(fn($x) => (int)$x['id'], $appr), true)) throw new RuntimeException('Pick who gives the final approval (they must be ticked above).');
            if (isset($in['caption'])) q('UPDATE tasks SET caption = ? WHERE id = ?', [trim((string)$in['caption']), $t['id']]);
            q('UPDATE tasks SET approval_rule = ? WHERE id = ?', [$rule, $t['id']]);
            q("UPDATE approvals SET status = 'closed' WHERE task_id = ? AND status = 'pending'", [$t['id']]);
            $brand = brand_get((int)$t['brand_id']);
            $sent = 0;
            foreach ($appr as $a) {
                $arole = $rule === 'main' && (int)$a['id'] !== $mainId ? 'comment' : 'approve';
                q('INSERT INTO approvals (task_id, version, approver_id, approver_name, approver_phone, token, role) VALUES (?, ?, ?, ?, ?, ?, ?)', [$t['id'], $t['version'], $a['id'], $a['name'], $a['phone'], token(10), $arole]);
                $ap = row('SELECT * FROM approvals WHERE id = ?', [db()->lastInsertId()]);
                if (!empty($in['send_wa']) && send_approval_link($ap, $t, $brand)) { $sent++; mark_link_sent((int)$ap['id'], $u, 'auto'); }
            }
            // An open comment link anyone can use (they type their name). Only with "main person approves".
            if ($rule === 'main') q("INSERT INTO approvals (task_id, version, approver_id, approver_name, approver_phone, token, role) VALUES (?, ?, NULL, 'Anyone with the link', NULL, ?, 'comment')", [$t['id'], $t['version'], token(10)]);
            set_stage($t['id'], 'client');
            $names = implode(', ', array_column($appr, 'name'));
            $mainName = $rule === 'main' ? (string)(array_values(array_filter($appr, fn($x) => (int)$x['id'] === $mainId))[0]['name'] ?? '') : '';
            log_event($t['id'], $u, "approved internally and created client links for $names (" . ($rule === 'main' ? "$mainName approves, the others comment" : ($rule === 'all' ? 'everyone must approve' : 'any one is enough')) . ')');
            alert_role('manager', "Approved: $title is ready for the client. Share the links: $link", $t['id']);
            return $sent ? "Approved. Links sent to $sent client" . ($sent > 1 ? 's' : '') . ' on WhatsApp.' : 'Approved. Copy the client links below and share them.';

        case 'remind':
            $need('admin', 'manager'); $at('client');
            $brand = brand_get((int)$t['brand_id']);
            $n = 0;
            foreach (version_approvals($t) as $a) {
                if ($a['status'] !== 'pending') continue;
                q('UPDATE approvals SET reminded_at = NOW() WHERE id = ?', [$a['id']]);
                if (send_approval_link($a, $t, $brand, true)) $n++;
            }
            log_event($t['id'], $u, 'sent a reminder to the client');
            return $n ? "Reminder sent on WhatsApp to $n." : 'WhatsApp is not set up: copy the links and send them yourself.';

        case 'view_link_new':
            $need('admin', 'manager');
            q('UPDATE tasks SET view_token = ? WHERE id = ?', [bin2hex(random_bytes(16)), $t['id']]);
            log_event($t['id'], $u, 'made a new watch-only link (the old one stops working)');
            return 'New watch-only link made. The old one no longer works.';

        case 'link_sent':
            $need('admin', 'manager'); $at('client');
            if (($in['approval_id'] ?? '') === 'group') { mark_group_sent($t, $u, 'manual'); return 'Marked as sent.'; }
            $aid = (int)($in['approval_id'] ?? 0);
            if (!val('SELECT COUNT(*) FROM approvals WHERE id = ? AND task_id = ?', [$aid, $t['id']])) throw new RuntimeException('That link is no longer there.');
            mark_link_sent($aid, $u, 'manual');
            return 'Marked as sent.';

        case 'pull_back':
            // Something needs fixing after internal approval: take it back before (or after) the client sees it.
            $need('admin', 'manager'); $at('client');
            if (!$note) throw new RuntimeException('Write what needs to change.');
            $toReview = ($in['to'] ?? '') === 'review' && can_review($t, $u);
            undo_remember($t, 'pull_back', $toReview ? 'review' : 'design', (int)$t['version'] + ($toReview ? 0 : 1), $u['name']);
            $wasSent = (bool)val("SELECT COUNT(*) FROM approvals WHERE task_id = ? AND version = ? AND forwarded_from IS NULL AND status = 'pending' AND sent_at IS NOT NULL", [$t['id'], $t['version']]);
            q("UPDATE approvals SET status = 'closed' WHERE task_id = ? AND status = 'pending'", [$t['id']]);
            if (($in['to'] ?? '') === 'review' && can_review($t, $u)) {
                set_stage($t['id'], 'review');
                log_event($t['id'], $u, 'pulled it back from the client to internal review'); log_event($t['id'], $u, $note, 'note');
                return 'Back in your review. Fix what you need, then approve it again to make a new client link.' . ($wasSent ? ' The old link now tells the client it\'s being updated.' : '');
            }
            if ($role === 'admin' && (int)($in['designer_id'] ?? 0)) { q('UPDATE tasks SET designer_id = ? WHERE id = ?', [(int)$in['designer_id'], $t['id']]); $t['designer_id'] = (int)$in['designer_id']; }
            q('UPDATE tasks SET version = version + 1 WHERE id = ?', [$t['id']]);
            set_stage($t['id'], 'design');
            work_log((int)$t['id'], (int)$t['designer_id'], 'changes', (int)$t['version']);
            log_event($t['id'], $u, 'pulled it back from the client for changes (now version ' . ($t['version'] + 1) . ')'); log_event($t['id'], $u, $note, 'note');
            alert_user(user_get((int)$t['designer_id']), "Changes needed on $title before it goes to the client: $note. $link", $t['id']);
            return 'Sent back to the designer as version ' . ($t['version'] + 1) . '.' . ($wasSent ? ' The old client link now says it\'s being updated.' : '');

        case 'manual_approve':
            $need('admin', 'manager'); $at('client');
            $who = trim((string)($in['who'] ?? '')) ?: 'the client';
            q("UPDATE approvals SET sent_at = NOW(), sent_by = ?, sent_via = 'manual' WHERE task_id = ? AND version = ? AND sent_at IS NULL AND forwarded_from IS NULL", [$u['id'], $t['id'], $t['version']]);
            q("UPDATE approvals SET status = 'closed' WHERE task_id = ? AND status = 'pending'", [$t['id']]);
            log_event($t['id'], $u, "marked it approved by $who (approved outside the link)");
            after_client_approval($t, $who);
            return 'Marked as approved.' . ((int)$t['is_print'] === 1 ? ' The designer has been asked for the print file.' : '');

        case 'save_blog':
            $worker(); $at('design');
            q('UPDATE tasks SET blog_body = ? WHERE id = ?', [trim((string)($in['blog_body'] ?? '')), $t['id']]);
            return 'Draft saved.';

        case 'art_options':
            if (!in_array($role, ['admin', 'manager'], true) && !does_the_work($t, $u)) throw new RuntimeException('Your role can\'t do that.');
            $on = post('on') === '1' ? 1 : 0;
            q('UPDATE tasks SET art_options = ? WHERE id = ?', [$on, $t['id']]);
            log_event($t['id'], $u, $on ? 'marked the files as options for the client to choose from' : 'marked the files as one post (not options)');
            return $on ? 'Marked as options. The client will pick one when approving.' : 'Marked as one post.';

        case 'auto_submit_off':
            $worker();
            q('UPDATE tasks SET auto_submit_at = NULL WHERE id = ?', [$t['id']]);
            return 'Automatic submit cancelled. Submit it when you\'re ready.';

        case 'move_slide':
            $worker(); $at('design');
            $list = current_files($t);
            $ids = array_map(fn($f) => (int)$f['id'], $list);
            $i = array_search((int)($in['file_id'] ?? 0), $ids, true);
            if ($i === false) throw new RuntimeException('That slide is no longer there.');
            $j = ($in['dir'] ?? '') === 'up' ? $i - 1 : $i + 1;
            if ($j < 0 || $j >= count($ids)) return 'Slide order unchanged.';
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
            foreach ($ids as $n => $fid) q('UPDATE task_files SET sort = ? WHERE id = ?', [$n + 1, $fid]);
            return 'Slide moved to position ' . ($j + 1) . '.';

        case 'delete_file':
            $f = row('SELECT * FROM task_files WHERE id = ? AND task_id = ?', [(int)($in['file_id'] ?? 0), $t['id']]);
            if (!$f) throw new RuntimeException('That file was already removed.');
            if (!can_delete_file($f, $t, $u)) {
                $open = ($f['kind'] === 'art' && $t['stage'] === 'design') || ($f['kind'] === 'print' && $t['stage'] === 'printfile') || $f['kind'] === 'ref';
                throw new RuntimeException($open ? 'Only the person who uploaded it or the account lead can remove it.' : ($f['kind'] === 'art' ? 'Artwork can only be removed before it is submitted for review.' : 'This file can\'t be removed at this step.'));
            }
            $inDrive = true;
            try {
                if (str_starts_with($f['drive_file_id'], 'local:')) @unlink(APP_ROOT . '/storage/voice/' . basename(substr($f['drive_file_id'], 6)));
                else $inDrive = !drive_trash($f['drive_file_id']);
            } catch (Throwable $e) { $inDrive = true; }
            q('DELETE FROM task_files WHERE id = ?', [$f['id']]);
            log_event((int)$t['id'], $u, 'removed ' . ['art' => 'artwork', 'print' => 'print file', 'ref' => 'reference file'][$f['kind']] . ' ' . $f['name']);
            return 'Removed ' . $f['name'] . '.' . ($inDrive ? ' (It could not be moved to the Drive bin, so delete it there if needed.)' : ' It is in the Google Drive bin if you need it back.');

        case 'hold':
            $need('admin', 'manager');
            if ($t['stage'] === 'posted') throw new RuntimeException('This job is already finished.');
            $why = mb_substr($note, 0, 255);
            $rem = hold_remind_parse(post('remind_at'));
            q('UPDATE tasks SET on_hold = 1, hold_note = ?, hold_by = ?, hold_at = NOW(), hold_remind_at = ?, hold_remind_to = ? WHERE id = ?', [$why ?: null, $u['name'], $rem, $rem ? $u['id'] : null, $t['id']]);
            log_event($t['id'], $u, 'put it ON HOLD' . ($why ? ": $why" : '') . ($rem ? ' (reminder ' . nice_time($rem) . ')' : ''));
            if ($t['designer_id'] && (int)$t['designer_id'] !== (int)$u['id']) alert_user(user_get((int)$t['designer_id']), "On hold: $title. Please stop work on it until it's taken off hold." . ($why ? " ($why)" : '') . " $link", $t['id']);
            return 'Job is on hold. ' . ($t['designer_name'] ?: 'The editor') . ' was told to stop until you take it off hold.';

        case 'hold_remind':
            $need('admin', 'manager');
            if (!(int)$t['on_hold']) throw new RuntimeException('This job isn\'t on hold.');
            $rem = hold_remind_parse(post('remind_at'));
            q('UPDATE tasks SET hold_remind_at = ?, hold_remind_to = ? WHERE id = ?', [$rem, $rem ? $u['id'] : null, $t['id']]);
            return $rem ? 'Reminder set for ' . nice_time($rem) . '.' : 'Reminder removed.';

        case 'unhold':
            $need('admin', 'manager');
            q('UPDATE tasks SET on_hold = 0, hold_note = NULL, hold_by = NULL, hold_at = NULL, hold_remind_at = NULL, hold_remind_to = NULL WHERE id = ?', [$t['id']]);
            log_event($t['id'], $u, 'took it off hold');
            if ($t['designer_id'] && (int)$t['designer_id'] !== (int)$u['id']) alert_user(user_get((int)$t['designer_id']), "Back on: $title is off hold. You can carry on with it. $link", $t['id']);
            return 'Taken off hold. ' . ($t['designer_name'] ?: 'The editor') . ' was told to carry on.';

        case 'urgent':
            $need('admin', 'manager');
            if ($t['stage'] === 'posted') throw new RuntimeException('This job is already finished.');
            $why = mb_substr($note, 0, 255);
            $newDue = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($in['due_date'] ?? '')) ? (string)$in['due_date'] : null;
            q('UPDATE tasks SET urgent = 1, urgent_note = ?' . ($newDue ? ', due_date = ?' : '') . ' WHERE id = ?', $newDue ? [$why ?: null, $newDue, $t['id']] : [$why ?: null, $t['id']]);
            $dueTxt = $newDue ? ' Now due ' . date('j M', strtotime($newDue)) . '.' : '';
            log_event($t['id'], $u, 'marked it URGENT' . ($why ? ": $why" : '') . ($newDue ? ' (due ' . date('j M', strtotime($newDue)) . ')' : ''));
            $msg = "URGENT: $title" . ($why ? " - $why" : '') . ".$dueTxt $link";
            $sent = [];
            if ($t['designer_id'] && !in_array($t['stage'], ['client', 'ready'], true)) { alert_user(user_get((int)$t['designer_id']), $msg, $t['id']); $sent[] = $t['designer_name'] ?: 'the designer'; }
            if (in_array($t['stage'], ['request', 'brief', 'review'], true) || !$t['designer_id']) { alert_role('admin', $msg, $t['id'], (int)$u['id']); $sent[] = 'the account lead'; }
            if (in_array($t['stage'], ['client', 'ready'], true)) { alert_role('manager', $msg, $t['id'], (int)$u['id']); $sent[] = 'the managers'; }
            return 'Marked as urgent.' . ($sent ? ' Alert sent to ' . implode(' and ', array_unique($sent)) . '.' : '');

        case 'not_urgent':
            $need('admin', 'manager');
            q('UPDATE tasks SET urgent = 0 WHERE id = ?', [$t['id']]);
            log_event($t['id'], $u, 'removed the urgent flag');
            return 'No longer urgent.';

        case 'ask':
            $need('admin', 'manager', 'designer');
            if (!$note) throw new RuntimeException('Write your question first.');
            $to = (int)($in['ask_to'] ?? 0) ?: (int)default_ask_to($t, $u);
            ask_question($t, $u, $to, $note);
            return 'Question sent. You\'ll get the answer here and on WhatsApp.';

        case 'answer':
            $need('admin', 'manager', 'designer');
            if (!$note) throw new RuntimeException('Write your answer first.');
            answer_question($t, $u, (int)($in['qid'] ?? 0), $note);
            return 'Answer sent.';

        case 'undo_changes':
            $need('admin', 'manager');
            return undo_changes($t, $u);

        case 'note_ok':
            $need('admin', 'manager');
            q('UPDATE approvals SET note_handled = 1 WHERE task_id = ? AND version = ?', [$t['id'], $t['version']]);
            log_event($t['id'], $u, 'checked the client\'s approval note: no change needed');
            return 'Marked as checked. It stays approved.';

        case 'late_change':
            $need('admin', 'manager'); $at('ready', 'printfile', 'posted');
            if (!$note) throw new RuntimeException('Write what the client wants changed.');
            $who = trim((string)($in['who'] ?? '')) ?: 'The client';
            if ($role === 'admin' && (int)($in['designer_id'] ?? 0)) q('UPDATE tasks SET designer_id = ? WHERE id = ?', [(int)$in['designer_id'], $t['id']]);
            q('UPDATE approvals SET note_handled = 1 WHERE task_id = ?', [$t['id']]);
            $pb = late_change(task_get((int)$t['id']), $u, $who, $note, null, $role === 'admin');
            return ($role === 'admin' ? 'Logged. It\'s back with the designer as version ' . ($t['version'] + 1) . '.' : 'Logged. The account lead will check it before it goes to the designer.')
                . ($pb['stopped'] ? ' The scheduled post was stopped.' : '') . ($pb['busy'] ? ' Check ' . implode(', ', $pb['busy']) . ' by hand: it may be posting now.' : '') . ($pb['live'] ? ' It\'s already live: take it down by hand if needed.' : '');

        case 'submit_print':
            $worker(); $at('printfile');
            if (!rows("SELECT id FROM task_files WHERE task_id = ? AND kind = 'print'", [$t['id']])) throw new RuntimeException('Upload the print-ready PDF first.');
            $checks = ['cmyk', 'bleed', 'marks', 'fonts', 'size'];
            if (array_diff($checks, (array)($in['check'] ?? []))) throw new RuntimeException('Tick every item on the print checklist before submitting.');
            set_stage($t['id'], 'ready');
            log_event($t['id'], $u, 'uploaded the print file and confirmed the print checklist');
            if ($note) log_event($t['id'], $u, $note, 'note');
            alert_role('manager', "Print file ready for $title. Send it to the client. $link", $t['id']);
            return 'Print file submitted. The manager will send it to the client.';

        case 'print_back':
            $need('admin', 'manager'); $at('ready');
            if ((int)$t['is_print'] !== 1) throw new RuntimeException('This is not a print job.');
            if (!$note) throw new RuntimeException('Add a note saying what\'s wrong with the print file.');
            set_stage($t['id'], 'printfile');
            log_event($t['id'], $u, 'sent the print file back'); log_event($t['id'], $u, $note, 'note');
            alert_user(user_get((int)$t['designer_id']), "Print file for $title needs fixing: $note. $link", $t['id']);
            return 'Sent back to the designer.';

        case 'deliver':
            $need('admin', 'manager'); $at('ready');
            if ((int)$t['is_print'] !== 1) throw new RuntimeException('This is not a print job.');
            $files = rows("SELECT * FROM task_files WHERE task_id = ? AND kind = 'print'", [$t['id']]);
            if (!$files) throw new RuntimeException('There is no print file yet.');
            if (is_internal($t)) {
                set_stage($t['id'], 'posted');
                log_event($t['id'], $u, 'marked the print file as final' . ($note ? ": $note" : ''));
                work_log((int)$t['id'], (int)$t['designer_id'], 'done', (int)$t['version'], on_time_now($t['due_date']));
                return 'Done. The print file is in the Print folder in Google Drive.';
            }
            $shared = 0;
            foreach ($files as $f) { try { if (drive_share_anyone($f['drive_file_id'])) $shared++; } catch (Throwable $e) { /* the download page still works */ } }
            q('UPDATE tasks SET delivery_token = ?, delivery_opened_at = NULL WHERE id = ?', [token(12), $t['id']]);
            set_stage($t['id'], 'posted');
            after_response(function () use ($t) { try { collect_finals($t); } catch (Throwable $e) { error_log('[workflow finals] ' . $e->getMessage()); } }); // Drive can be slow: file the finals after the page has loaded
            log_event($t['id'], $u, 'sent the print file to the client' . ($note ? ": $note" : ''));
            work_log((int)$t['id'], (int)$t['designer_id'], 'done', (int)$t['version'], on_time_now($t['due_date']));
            alert_role('admin', "Print file sent to the client: $title", $t['id'], (int)$u['id']);
            return 'Done. Share the download link below with the client.' . ($shared < count($files) ? ' (Drive would not share the file publicly, so the client downloads it from the link instead.)' : '');

        case 'posted':
            $need('admin', 'manager'); $at('ready');
            if ((int)$t['is_print'] === 1) throw new RuntimeException('For print jobs, use "Send print file to client".');
            set_stage($t['id'], 'posted');
            $pw = is_blog($t) ? 'published' : 'posted';
            log_event($t['id'], $u, "marked it as $pw" . ($note ? ": $note" : ''));
            work_log((int)$t['id'], (int)$t['designer_id'], 'done', (int)$t['version'], on_time_now($t['due_date']));
            alert_role('admin', ucfirst($pw) . ": $title", $t['id'], (int)$u['id']);
            return "Marked as $pw.";

        case 'reopen':
            $need('admin'); $at('posted', 'ready', 'client', 'printfile');
            q("UPDATE approvals SET status = 'closed' WHERE task_id = ? AND status = 'pending'", [$t['id']]);
            q('UPDATE tasks SET version = version + 1, delivery_token = NULL WHERE id = ?', [$t['id']]);
            set_stage($t['id'], 'design');
            log_event($t['id'], $u, 'reopened it for a new version');
            if ($note) log_event($t['id'], $u, $note, 'note');
            alert_user(user_get((int)$t['designer_id']), "Reopened $title for changes" . ($note ? ": $note" : '') . ". $link", $t['id']);
            return 'Reopened for a new version.';

        case 'add_link':
            $need('admin', 'manager', 'designer');
            [$n, $bad] = add_links((int)$t['id'], $u, (array)($in['link_url'] ?? []), (array)($in['link_label'] ?? []));
            if ($bad) throw new RuntimeException('That doesn\'t look like a web link: ' . implode(', ', $bad));
            if (!$n) throw new RuntimeException('Paste a link first.');
            return $n > 1 ? "$n links added." : 'Link added.';

        case 'remove_link':
            $l = row('SELECT * FROM task_links WHERE id = ? AND task_id = ?', [(int)($in['link_id'] ?? 0), $t['id']]);
            if (!$l) throw new RuntimeException('That link was already removed.');
            if ($role !== 'admin' && $role !== 'manager' && (int)$l['added_by'] !== (int)$u['id']) throw new RuntimeException('Only the person who added it, a manager or the account lead can remove it.');
            q('DELETE FROM task_links WHERE id = ?', [$l['id']]);
            log_event((int)$t['id'], $u, 'removed a reference link' . ($l['label'] ? ': ' . $l['label'] : ''));
            return 'Link removed.';

        case 'comment':
            if (!$note) throw new RuntimeException('Write a comment first.');
            log_event($t['id'], $u, $note, 'note');
            return 'Comment added.';

        case 'edit':
            $need('admin', 'manager');
            q('UPDATE tasks SET title = ?, brief = ?, caption = ?, platform = ?, due_date = ?, designer_id = ?, is_print = ?, print_specs = ? WHERE id = ?', [
                mb_substr(trim((string)$in['title']), 0, 200) ?: $t['title'], trim((string)$in['brief']), trim((string)$in['caption']), isset($in['platforms']) || isset($in['platform_other']) ? platforms_from_post((array)($in['platforms'] ?? []), (string)($in['platform_other'] ?? '')) : trim((string)($in['platform'] ?? $t['platform'])), ($in['due_date'] ?? '') ?: null, (int)($in['designer_id'] ?? 0) ?: null,
                !empty($in['is_print']) ? 1 : 0, mb_substr(trim((string)($in['print_specs'] ?? '')), 0, 255) ?: null, $t['id'],
            ]);
            $newWorker = (int)($in['designer_id'] ?? 0);
            if ($newWorker && $newWorker !== (int)$t['designer_id'] && in_array($t['stage'], ['design', 'printfile'], true)) work_log((int)$t['id'], $newWorker, 'assigned', (int)$t['version']);
            if (in_array($in['job_type'] ?? '', ['design', 'reel'], true)) q('UPDATE tasks SET job_type = ? WHERE id = ?', [$in['job_type'], $t['id']]);
            // One "Type" picker: static, carousel, print or reel
            if (in_array($in['kind'] ?? '', ['static', 'carousel', 'print', 'reel', 'story', 'blog'], true)) {
                $k = $in['kind'];
                if ($k === 'story') { q("UPDATE tasks SET job_type = 'reel', is_print = 0, design_format = 'story', slide_count = NULL, print_specs = NULL WHERE id = ?", [$t['id']]); $k = ''; }
            }
            if (in_array($in['kind'] ?? '', ['static', 'carousel', 'print', 'reel', 'blog'], true)) {
                $k = $in['kind'];
                $in['is_print'] = $k === 'print' ? 1 : 0;
                q('UPDATE tasks SET job_type = ?, is_print = ?, design_format = ?, slide_count = ? WHERE id = ?', [in_array($k, ['reel', 'blog'], true) ? $k : 'design', $in['is_print'], in_array($k, ['static', 'carousel'], true) ? $k : null, $k === 'carousel' ? (max(0, min(20, (int)($in['slide_count'] ?? 0))) ?: null) : null, $t['id']]);
                if ($k !== 'print') q('UPDATE tasks SET print_specs = NULL WHERE id = ?', [$t['id']]);
            }
            if (isset($in['design_format'])) q('UPDATE tasks SET design_format = ?, slide_count = ? WHERE id = ?', [$in['design_format'] === 'carousel' ? 'carousel' : 'static', $in['design_format'] === 'carousel' ? (max(0, min(20, (int)($in['slide_count'] ?? 0))) ?: null) : null, $t['id']]);
            if ($t['stage'] === 'printfile' && empty($in['is_print'])) set_stage((int)$t['id'], 'ready');
            log_event($t['id'], $u, 'edited the details');
            return 'Details saved.';

        case 'delete':
            // The account lead and managers can delete a job at any stage.
            $need('admin', 'manager');
            q('UPDATE messages SET task_id = NULL WHERE task_id = ?', [$t['id']]);
            q('DELETE FROM tasks WHERE id = ?', [$t['id']]);
            alert_role('admin', $u['name'] . ' deleted the job "' . short($t['title']) . '" (it was at ' . stage_label($t['stage'], (int)$t['is_print'] === 1, job_kind($t)) . ').', null, (int)$u['id']);
            // Let the person working on it know, so they stop.
            if ((int)$t['designer_id'] && (int)$t['designer_id'] !== (int)$u['id'] && in_array($t['stage'], ['design', 'review', 'printfile'], true))
                alert_user(user_get((int)$t['designer_id']), $u['name'] . ' deleted the job "' . short($t['title']) . '". You can stop working on it.');
            return 'Deleted "' . $t['title'] . '". Any files it had are still in Google Drive.';
    }
    throw new RuntimeException('Unknown action.');
}

// A client answered through their link.
function respond_approval(array $a, string $decision, string $comment, string $name, ?int $voiceId = null, array $markIds = []): string {
    $t = task_get((int)$a['task_id']);
    if (!$t || $a['status'] !== 'pending' || $t['stage'] !== 'client' || (int)$a['version'] !== (int)$t['version']) return 'closed';
    $name = $name !== '' ? mb_substr($name, 0, 120) : $a['approver_name'];
    $title = '"' . short($t['title']) . '"';
    $link = url('task', ['id' => $t['id']]);
    $orig = $a['forwarded_from'] ? row('SELECT * FROM approvals WHERE id = ?', [$a['forwarded_from']]) : null;
    if ($orig && $orig['status'] !== 'pending') return 'closed'; // the original approver already answered
    $on = $orig ? ' (on behalf of ' . $orig['approver_name'] . ')' : '';
    $main = $orig ?: $a; // the approval that counts towards the rule
    // Close the other forwarded links for this approver, and record the answer on the original.
    q("UPDATE approvals SET status = 'closed' WHERE forwarded_from = ? AND id <> ? AND status = 'pending'", [$main['id'], $a['id']]);
    if ($orig) q("UPDATE approvals SET status = ?, comment = ?, voice_file_id = ?, responded_at = NOW() WHERE id = ?", [$decision === 'approve' ? 'approved' : 'changes', trim("via $name" . ($comment !== '' ? ": $comment" : '')), $voiceId, $orig['id']]);
    $name .= $on;
    if ($decision === 'approve') {
        q("UPDATE approvals SET status = 'approved', comment = ?, voice_file_id = ?, responded_at = NOW() WHERE id = ?", [$comment ?: null, $voiceId, $a['id']]);
        log_event((int)$t['id'], null, 'approved version ' . $t['version'] . ($comment ? ": $comment" : '') . ($voiceId ? ' (with a voice note)' : ''), 'log', $name, $voiceId);
        $all = version_approvals($t);
        $left = array_filter($all, fn($x) => $x['status'] === 'pending' && !$x['forwarded_from'] && ($x['role'] ?? 'approve') === 'approve');
        if (task_rule($t) === 'any' || !$left) {
            q("UPDATE approvals SET status = 'closed' WHERE task_id = ? AND status = 'pending'", [$t['id']]);
            after_client_approval($t, $name);
            return 'done';
        }
        alert_role('manager', "$name approved $title. Still waiting for " . count($left) . ' more. ' . $link, (int)$t['id']);
        return 'partial';
    }
    undo_remember($t, 'client', 'design', (int)$t['version'] + 1, $name);
    q("UPDATE approvals SET status = 'changes', comment = ?, voice_file_id = ?, responded_at = NOW() WHERE id = ?", [$comment ?: null, $voiceId, $a['id']]);
    q("UPDATE approvals SET status = 'closed' WHERE task_id = ? AND status = 'pending'", [$t['id']]);
    q('UPDATE tasks SET version = version + 1 WHERE id = ?', [$t['id']]);
    set_stage((int)$t['id'], 'design');
    log_event((int)$t['id'], null, 'asked for changes on version ' . $t['version'], 'log', $name);
    work_log((int)$t['id'], (int)$t['designer_id'], 'changes', (int)$t['version']);
    $what = $comment !== '' ? $comment : ($voiceId ? 'sent a voice note' : 'drew on the design');
    if ($comment !== '' || $voiceId) log_event((int)$t['id'], null, $comment !== '' ? $comment : 'Voice note', 'note', $name . ' (client)', $voiceId);
    log_markups((int)$t['id'], $markIds, $name . ' (client)');
    $extra = array_filter([$voiceId && $comment !== '' ? 'a voice note' : null, $markIds ? 'a marked-up image' : null]);
    alert_user(user_get((int)$t['designer_id']), "Client changes on $title from $name: $what" . ($extra && $what !== 'drew on the design' ? ' (plus ' . implode(' and ', $extra) . ')' : '') . ". $link", (int)$t['id']);
    alert_role('manager', "$name asked for changes on $title. It's back with the designer.", (int)$t['id']);
    return 'changes';
}

// Someone with a comment-only link leaves a comment. It doesn't approve or reopen the job: the team and the main approver see it.
function comment_on_approval(array $a, string $comment, string $name, ?int $voiceId = null, array $markIds = []): void {
    $t = task_get((int)$a['task_id']);
    if (!$t || $a['status'] !== 'pending' || $t['stage'] !== 'client' || (int)$a['version'] !== (int)$t['version']) throw new RuntimeException('This version is no longer open for comments.');
    $name = $name !== '' ? mb_substr($name, 0, 120) : $a['approver_name'];
    $title = '"' . short($t['title']) . '"';
    $prev = trim((string)$a['comment']);
    $line = $name . ': ' . ($comment !== '' ? $comment : ($voiceId ? 'voice note' : 'drew on the design'));
    q('UPDATE approvals SET comment = ?, voice_file_id = COALESCE(?, voice_file_id), responded_at = NOW() WHERE id = ?', [mb_substr(($prev !== '' ? $prev . "\n" : '') . $line, 0, 4000), $voiceId, $a['id']]);
    if ($comment !== '' || $voiceId) log_event((int)$t['id'], null, $comment !== '' ? $comment : 'Voice note', 'note', $name . ' (client, comment)', $voiceId);
    log_markups((int)$t['id'], $markIds, $name . ' (client, comment)');
    $msg = "$name commented on $title: " . mb_strimwidth($comment !== '' ? $comment : ($voiceId ? 'voice note' : 'drew on the design'), 0, 200, '…') . '. ' . url('task', ['id' => $t['id']]);
    alert_role('manager', $msg, (int)$t['id']);
    alert_role('admin', $msg, (int)$t['id']);
}

// A client's voice note: saved to Drive, or on this server if Drive isn't connected.
function store_voice(array $t, array $a, array $file, string $who): int {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new RuntimeException('The voice note did not upload. Please try again, or type your changes.');
    if ($file['size'] > 25 * 1048576) throw new RuntimeException('That voice note is too long. Please keep it under 10 minutes.');
    $mime = (string)(mime_content_type($file['tmp_name']) ?: '');
    if (!preg_match('#^(audio/|video/(webm|mp4|ogg|quicktime|3gpp))#', $mime) && $mime !== 'application/octet-stream') throw new RuntimeException('That file isn\'t a voice recording.');
    if ($mime === 'application/octet-stream' || str_starts_with($mime, 'video/')) $mime = str_starts_with((string)($file['type'] ?? ''), 'audio/') ? (string)$file['type'] : 'audio/' . (str_contains($mime, 'mp4') ? 'mp4' : 'webm');
    $ext = ['audio/webm' => 'webm', 'audio/ogg' => 'ogg', 'audio/mp4' => 'm4a', 'audio/x-m4a' => 'm4a', 'audio/mpeg' => 'mp3', 'audio/wav' => 'wav', 'audio/x-wav' => 'wav', 'audio/aac' => 'aac', 'audio/3gpp' => '3gp', 'audio/amr' => 'amr'][strtok($mime, ';')] ?? 'webm';
    $name = 'Voice note - ' . clean_name($who) . ' - v' . $a['version'] . ' - ' . date('Y-m-d Hi') . '.' . $ext;
    if (drive_connected()) {
        $meta = drive_upload_via_server($t, $file['tmp_name'], $name, $mime, 'voice');
        $ref = $meta['id'];
    } else {
        $dir = APP_ROOT . '/storage/voice';
        if (!is_dir($dir)) mkdir($dir, 0750, true);
        $local = bin2hex(random_bytes(12)) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], "$dir/$local")) throw new RuntimeException('Could not save the voice note.');
        $ref = 'local:' . $local;
    }
    q('INSERT INTO task_files (task_id, version, kind, drive_file_id, name, mime, size, uploaded_by) VALUES (?, ?, ?, ?, ?, ?, ?, NULL)', [$t['id'], $a['version'], 'voice', $ref, $name, $mime, (int)$file['size']]);
    return (int)db()->lastInsertId();
}

// Images the client drew on. Returns the new file ids.
function store_markups(array $t, array $a, string $who): array {
    $f = $_FILES['markup'] ?? null;
    if (!$f || !is_array($f['name'])) return [];
    $ids = [];
    foreach ($f['name'] as $i => $nm) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        if ($f['error'][$i] !== UPLOAD_ERR_OK) throw new RuntimeException('A drawing did not upload. Please try again.');
        if ($f['size'][$i] > 15 * 1048576) throw new RuntimeException('A drawing is too large.');
        $mime = (string)(mime_content_type($f['tmp_name'][$i]) ?: '');
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) throw new RuntimeException('A drawing could not be read. Please try again.');
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
        $name = 'Client markup - ' . clean_name($who) . ' - v' . $a['version'] . ' - ' . date('Y-m-d Hi') . ' - ' . ($i + 1) . '.' . $ext;
        if (drive_connected()) {
            $ref = drive_upload_via_server($t, $f['tmp_name'][$i], $name, $mime, 'voice')['id'];
        } else {
            $dir = APP_ROOT . '/storage/voice';
            if (!is_dir($dir)) mkdir($dir, 0750, true);
            $local = bin2hex(random_bytes(12)) . '.' . $ext;
            if (!move_uploaded_file($f['tmp_name'][$i], "$dir/$local")) throw new RuntimeException('Could not save the drawing.');
            $ref = 'local:' . $local;
        }
        q("INSERT INTO task_files (task_id, version, kind, drive_file_id, name, mime, size, uploaded_by) VALUES (?, ?, 'markup', ?, ?, ?, ?, NULL)", [$t['id'], $a['version'], $ref, $name, $mime, (int)$f['size'][$i]]);
        $ids[] = (int)db()->lastInsertId();
        if (count($ids) >= 10) break;
    }
    return $ids;
}
// Screenshots the team attaches when asking for changes (uploaded or pasted). Checked first, saved after the action works.
const SHOT_ACTIONS = ['request_changes', 'pull_back', 'late_change'];
function team_shots_check(): int {
    $f = $_FILES['shots'] ?? null;
    if (!$f || !is_array($f['name'])) return 0;
    $n = 0;
    foreach ($f['name'] as $i => $nm) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        if ($f['error'][$i] !== UPLOAD_ERR_OK) throw new RuntimeException('A screenshot did not upload. Please try again.');
        if ($f['size'][$i] > 15 * 1048576) throw new RuntimeException('Screenshots can be up to 15 MB each.');
        $info = @getimagesize($f['tmp_name'][$i]);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) throw new RuntimeException('Screenshots must be PNG, JPG, WebP or GIF images.');
        if (++$n > 10) throw new RuntimeException('Attach up to 10 screenshots.');
    }
    return $n;
}
function store_team_shots(array $t, array $u, int $version): int {
    $f = $_FILES['shots'] ?? null; $n = 0;
    if (!$f || !is_array($f['name'])) return 0;
    foreach ($f['name'] as $i => $nm) {
        if ($f['error'][$i] !== UPLOAD_ERR_OK) continue;
        $info = getimagesize($f['tmp_name'][$i]); $mime = $info['mime'];
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'][$mime] ?? 'png';
        $name = 'Change screenshot - ' . clean_name($u['name']) . ' - v' . $version . ' - ' . date('Y-m-d Hi') . ' - ' . ($n + 1) . '.' . $ext;
        try {
            if (drive_connected()) $ref = drive_upload_via_server($t, $f['tmp_name'][$i], $name, $mime, 'voice')['id'];
            else {
                $dir = APP_ROOT . '/storage/voice'; if (!is_dir($dir)) mkdir($dir, 0750, true);
                $local = bin2hex(random_bytes(12)) . '.' . $ext;
                if (!move_uploaded_file($f['tmp_name'][$i], "$dir/$local")) continue;
                $ref = 'local:' . $local;
            }
        } catch (Throwable $e) { error_log('[shots] ' . $e->getMessage()); continue; }
        q("INSERT INTO task_files (task_id, version, kind, drive_file_id, name, mime, size, uploaded_by) VALUES (?, ?, 'markup', ?, ?, ?, ?, ?)", [$t['id'], $version, $ref, $name, $mime, (int)$f['size'][$i], $u['id']]);
        log_event((int)$t['id'], $u, 'Screenshot', 'note', null, (int)db()->lastInsertId());
        $n++;
    }
    return $n;
}
function shot_picker(): string {
    return '<div class="shots" data-shots><span class="lbl">Screenshots (optional)</span>'
        . '<div class="shot-drop" tabindex="0" role="button" aria-label="Add screenshots: paste with Ctrl+V or click to choose">' . icon('plus', 16) . '<span><b>Paste a screenshot</b> (Ctrl+V) or click to choose</span></div>'
        . '<input type="file" name="shots[]" accept="image/png,image/jpeg,image/webp,image/gif" multiple hidden>'
        . '<div class="shot-thumbs"></div></div>';
}
function log_markups(int $taskId, array $ids, string $actor): void {
    foreach ($ids as $id) log_event($taskId, null, 'Marked-up design', 'note', $actor, $id);
}

// Can this person delete this uploaded file right now?
// Artwork: current version while in design. Print files: while waiting for the print file. Reference files: any time.
function can_delete_file(array $f, array $t, array $u): bool {
    $role = $u['role'];
    $own = (int)$f['uploaded_by'] === (int)$u['id'];
    return match ($f['kind']) {
        'art' => $t['stage'] === 'design' && (int)$f['version'] === (int)$t['version'] && ($role === 'admin' || (does_the_work($t, $u) && $own)),
        'print' => $t['stage'] === 'printfile' && ($role === 'admin' || (does_the_work($t, $u) && $own)),
        'ref' => $role === 'admin' || $role === 'manager' || $own,
        default => false,
    };
}

function save_file_record(array $t, array $u, array $meta, string $kind): void {
    if (val('SELECT id FROM task_files WHERE drive_file_id = ?', [$meta['id']])) return;
    q('INSERT INTO task_files (task_id, version, kind, drive_file_id, name, mime, size, uploaded_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [
        $t['id'], $t['version'], $kind, $meta['id'], $meta['name'], $meta['mimeType'] ?? null, isset($meta['size']) ? (int)$meta['size'] : null, $u['id'],
    ]);
    log_event((int)$t['id'], $u, ($kind === 'ref' ? 'added reference file ' : ($kind === 'print' ? 'uploaded print file ' : 'uploaded ')) . $meta['name']);
}

// More files were added to a version that's with the client or already approved.
function extra_files_added(array $t, array $u, int $n, string $mode): string {
    $id = (int)$t['id']; $v = (int)$t['version'];
    $title = '"' . short($t['title']) . '"'; $link = url('task', ['id' => $id]);
    $what = $n . ' more file' . ($n > 1 ? 's' : '');
    if ($t['stage'] === 'client') {
        // Anyone who already approved this version approved without the new files: ask them again.
        $again = rows("SELECT * FROM approvals WHERE task_id = ? AND version = ? AND status = 'approved' AND role = 'approve'", [$id, $v]);
        if ($again) q("UPDATE approvals SET status = 'pending', responded_at = NULL WHERE task_id = ? AND version = ? AND status = 'approved' AND role = 'approve'", [$id, $v]);
        log_event($id, $u, "added $what to version $v while it's with the client" . ($again ? ' (' . implode(', ', array_column($again, 'approver_name')) . ' asked to check again)' : ''));
        alert_role('manager', "$what added to $title (with the client). " . ($again ? 'Ask ' . implode(', ', array_column($again, 'approver_name')) . ' to check the link again. ' : 'The client sees them on the same link. ') . $link, $id, (int)$u['id']);
        return "Added $what. The client sees them on the same link" . ($again ? '; ' . implode(', ', array_column($again, 'approver_name')) . ' will need to approve again.' : '.');
    }
    if ($mode === 'approval' && $t['stage'] === 'ready') {
        // Back to the client, same links, for this version
        q("UPDATE approvals SET status = 'pending', responded_at = NULL WHERE task_id = ? AND version = ? AND forwarded_from IS NULL AND status IN ('approved','closed')", [$id, $v]);
        set_stage($id, 'client');
        q('UPDATE tasks SET approved_at = NULL WHERE id = ?', [$id]);
        log_event($id, $u, "added $what to version $v and sent it back to the client for approval");
        alert_role('manager', "$what added to $title. It's back with the client for approval: send them the link again. $link", $id, (int)$u['id']);
        return "Added $what. It's back in Client review: send the client the same link again.";
    }
    log_event($id, $u, "added $what to the approved version $v (no new approval needed)");
    after_response(function () use ($t) { try { collect_finals($t); } catch (Throwable $e) { error_log('[workflow finals] ' . $e->getMessage()); } });
    return "Added $what to the approved version.";
}

// Reference files sent with a new request when the browser couldn't upload them directly.
function save_posted_refs(array $t, array $u): array {
    $errors = [];
    $f = $_FILES['refs'] ?? null;
    if (!$f || !is_array($f['name'])) return $errors;
    foreach ($f['name'] as $i => $name) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        if ($f['error'][$i] !== UPLOAD_ERR_OK) { $errors[] = "$name (too big for the server)"; continue; }
        try {
            $meta = drive_upload_via_server($t, $f['tmp_name'][$i], $name, mime_content_type($f['tmp_name'][$i]) ?: 'application/octet-stream', 'ref');
            save_file_record($t, $u, $meta, 'ref');
        } catch (Throwable $e) { $errors[] = "$name ({$e->getMessage()})"; }
    }
    return $errors;
}

// Reference links: footage folders, WeTransfer, Dropbox, YouTube and so on.
function clean_link(string $url): ?string {
    $url = trim($url);
    if ($url === '') return null;
    if (!preg_match('#^https?://#i', $url)) $url = 'https://' . $url;
    if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://[^\s/$.?\#].[^\s]*$#i', $url)) return null;
    return mb_substr($url, 0, 1000);
}
function add_links(int $taskId, array $u, array $urls, array $labels): array {
    $added = 0; $bad = [];
    foreach ($urls as $i => $raw) {
        if (!is_string($raw) || trim($raw) === '') continue;
        $url = clean_link($raw);
        if (!$url) { $bad[] = trim($raw); continue; }
        $label = mb_substr(trim((string)($labels[$i] ?? '')), 0, 200);
        q('INSERT INTO task_links (task_id, url, label, added_by) VALUES (?, ?, ?, ?)', [$taskId, $url, $label ?: null, $u['id']]);
        log_event($taskId, $u, 'added a reference link' . ($label ? ": $label" : ''));
        $added++;
    }
    return [$added, $bad];
}
function link_source(string $url): string {
    $host = strtolower((string)parse_url($url, PHP_URL_HOST));
    $host = preg_replace('/^www\./', '', $host);
    foreach (['drive.google.com' => 'Google Drive', 'docs.google.com' => 'Google Docs', 'photos.google.com' => 'Google Photos', 'photos.app.goo.gl' => 'Google Photos', 'goo.gl' => 'Google link', 'wetransfer.com' => 'WeTransfer', 'we.tl' => 'WeTransfer',
        'dropbox.com' => 'Dropbox', 'youtube.com' => 'YouTube', 'youtu.be' => 'YouTube', 'vimeo.com' => 'Vimeo', 'instagram.com' => 'Instagram', 'facebook.com' => 'Facebook',
        'tiktok.com' => 'TikTok', 'onedrive.live.com' => 'OneDrive', '1drv.ms' => 'OneDrive', 'sharepoint.com' => 'OneDrive', 'canva.com' => 'Canva', 'figma.com' => 'Figma', 'mega.nz' => 'MEGA', 'icloud.com' => 'iCloud'] as $k => $v) {
        if ($host === $k || str_ends_with($host, '.' . $k)) return $v;
    }
    return $host;
}

// Urgent jobs that are waiting on this person right now.
function my_urgent(array $u): array {
    if ($u['role'] === 'client') return [];
    $list = rows("SELECT t.*, d.name designer_name FROM tasks t LEFT JOIN users d ON d.id = t.designer_id WHERE t.urgent = 1 AND t.on_hold = 0 AND t.stage <> 'posted' ORDER BY t.due_date IS NULL, t.due_date");
    return array_values(array_filter($list, fn($t) => waiting_on_me($t, $u)));
}

// ---- Questions on a job (e.g. the designer asks the manager for clarity)
function default_ask_to(array $t, array $u): ?int {
    if ($u['role'] === 'designer') return (int)($t['created_by'] ?: 0) ?: (int)val("SELECT id FROM users WHERE role = 'manager' AND active = 1 ORDER BY id LIMIT 1") ?: null;
    return (int)$t['designer_id'] ?: null;
}
function ask_question(array $t, array $u, int $to, string $text): void {
    $target = user_get($to);
    if (!$target || !$target['active'] || $target['role'] === 'client') throw new RuntimeException('Pick who should answer.');
    if ((int)$target['id'] === (int)$u['id']) throw new RuntimeException('You can\'t ask yourself.');
    q('INSERT INTO task_questions (task_id, asked_by, ask_to, question) VALUES (?, ?, ?, ?)', [$t['id'], $u['id'], $to, mb_substr($text, 0, 2000)]);
    log_event((int)$t['id'], $u, 'asked ' . $target['name'] . ': ' . $text);
    alert_user($target, $u['name'] . ' has a question on "' . short($t['title']) . '": ' . mb_strimwidth($text, 0, 300, '...') . ' Reply here: ' . url('task', ['id' => $t['id']]) . '#questions', (int)$t['id']);
}
function answer_question(array $t, array $u, int $qid, string $text): void {
    $qq = row('SELECT * FROM task_questions WHERE id = ? AND task_id = ?', [$qid, $t['id']]);
    if (!$qq) throw new RuntimeException('That question no longer exists.');
    if ((int)$qq['asked_by'] === (int)$u['id']) throw new RuntimeException('Someone else needs to answer your question.');
    q('UPDATE task_questions SET answer = ?, answered_by = ?, answered_at = NOW(), answer_seen = 0 WHERE id = ?', [mb_substr($text, 0, 2000), $u['id'], $qid]);
    log_event((int)$t['id'], $u, 'answered: ' . $text);
    alert_user(user_get((int)$qq['asked_by']), $u['name'] . ' answered your question on "' . short($t['title']) . '": ' . mb_strimwidth($text, 0, 300, '...') . ' ' . url('task', ['id' => $t['id']]) . '#questions', (int)$t['id']);
}
// Unanswered questions sent to this person, and fresh answers to their own questions.
function my_questions(array $u): array {
    return rows("SELECT q.*, t.title, a.name asker FROM task_questions q JOIN tasks t ON t.id = q.task_id JOIN users a ON a.id = q.asked_by
        WHERE q.ask_to = ? AND q.answered_at IS NULL ORDER BY q.id", [$u['id']]);
}
function my_answers(array $u): array {
    return rows("SELECT q.*, t.title, b.name answerer FROM task_questions q JOIN tasks t ON t.id = q.task_id LEFT JOIN users b ON b.id = q.answered_by
        WHERE q.asked_by = ? AND q.answered_at IS NOT NULL AND q.answer_seen = 0 ORDER BY q.id", [$u['id']]);
}

// ---- Announcements (account lead to everyone)
function pending_announcements(array $u): array {
    return rows("SELECT a.*, c.name author FROM announcements a LEFT JOIN users c ON c.id = a.created_by
        LEFT JOIN announcement_acks k ON k.announcement_id = a.id AND k.user_id = ?
        WHERE k.user_id IS NULL AND a.created_at >= ? AND (a.audience = 'everyone' OR ? <> 'client') ORDER BY a.id", [$u['id'], $u['created_at'], $u['role']]);
}
function announcement_people(array $a): array {
    return rows("SELECT u.id, u.name, u.role, k.acked_at FROM users u LEFT JOIN announcement_acks k ON k.announcement_id = ? AND k.user_id = u.id
        WHERE u.active = 1 AND u.created_at <= ? AND (? = 'everyone' OR u.role <> 'client') ORDER BY k.acked_at IS NULL DESC, u.name", [$a['id'], $a['created_at'], $a['audience']]);
}

function who_owns(array $t): string {
    return match ($t['stage']) {
        'request' => 'Manager', 'brief' => 'Account lead', 'review' => brand_manager_id((int)$t['brand_id']) ? 'Account lead or ' . (string)val('SELECT name FROM users WHERE id = ?', [brand_manager_id((int)$t['brand_id'])]) : 'Account lead', 'design', 'printfile' => $t['designer_name'] ?: 'Designer',
        'client' => 'Client' . (($mn = brand_manager_name((int)$t['brand_id'])) ? ' · ' . $mn . ' follows up' : ''), 'ready' => brand_manager_name((int)$t['brand_id']) ?: 'Manager', default => 'Done',
    };
}
// The manager assigned to a brand (cached per request).
function brand_manager_id(int $brandId): int {
    static $m = null;
    if ($m === null) $m = array_map('intval', array_column(rows('SELECT b.id, b.manager_id FROM brands b JOIN users mu ON mu.id = b.manager_id AND mu.active = 1'), 'manager_id', 'id'));
    return $m[$brandId] ?? 0;
}
function brand_manager_name(int $brandId): string {
    static $n = [];
    $id = brand_manager_id($brandId);
    return $id ? ($n[$id] ??= (string)val('SELECT name FROM users WHERE id = ? AND active = 1', [$id])) : '';
}
// After internal review the job belongs to the brand's account manager (any manager when the brand has none).
function is_brand_owner(array $t, array $u): bool {
    $m = brand_manager_id((int)$t['brand_id']);
    return $m ? $m === (int)$u['id'] : $u['role'] === 'manager';
}
// Internal review: the account lead, or the manager assigned to the job's brand.
function can_review(array $t, array $u): bool {
    return $u['role'] === 'admin' || ($u['role'] === 'manager' && brand_manager_id((int)$t['brand_id']) === (int)$u['id']);
}

// Designers and the account lead can do the work, and so can anyone the job is assigned to (e.g. a manager on internal work).
function does_the_work(array $t, array $u): bool {
    return in_array($u['role'], ['admin', 'designer'], true) || ($u['role'] === 'manager' && (int)$t['designer_id'] === (int)$u['id']);
}
// People a job can be assigned to: designers, managers and the account lead.
function assignable_people(): array {
    return rows("SELECT id, name, role FROM users WHERE role IN ('designer','manager','admin') AND active = 1 ORDER BY FIELD(role, 'designer', 'manager', 'admin'), name");
}
function person_option_label(array $p): string {
    $n = open_jobs((int)$p['id']);
    return $p['name'] . ($p['role'] === 'manager' ? ' (manager)' : ($p['role'] === 'admin' ? ' (account lead)' : '')) . ' · ' . $n . ' job' . ($n === 1 ? '' : 's') . ' in progress' . ($n > WORKLOAD_LIMIT ? ' (busy)' : '');
}

function waiting_on_me(array $t, array $u): bool {
    return match ($u['role']) {
        'admin' => in_array($t['stage'], ['brief', 'review'], true) || (in_array($t['stage'], ['design', 'printfile'], true) && (int)$t['designer_id'] === (int)$u['id']),
        'manager' => $t['stage'] === 'request' || (in_array($t['stage'], ['client', 'ready'], true) && is_brand_owner($t, $u)) || ($t['stage'] === 'review' && can_review($t, $u)) || (in_array($t['stage'], ['design', 'printfile'], true) && (int)$t['designer_id'] === (int)$u['id']),
        'designer' => in_array($t['stage'], ['design', 'printfile'], true) && (int)$t['designer_id'] === (int)$u['id'],
        default => false,
    };
}

// A link anyone can open to watch or view the latest version. No approving, no comments.
function view_token(array $t): string {
    if (!empty($t['view_token'])) return (string)$t['view_token'];
    $tok = bin2hex(random_bytes(16));
    q('UPDATE tasks SET view_token = ? WHERE id = ? AND view_token IS NULL', [$tok, $t['id']]);
    return (string)val('SELECT view_token FROM tasks WHERE id = ?', [$t['id']]);
}
function view_link(string $tok): string { return rtrim((string)cfg('app_url'), '/') . '/view.php?t=' . $tok; }

// Options: the designer sent several versions of one post and the client picks one.
function has_options(array $t): bool { return (int)($t['art_options'] ?? 0) === 1 && !is_carousel($t) && !is_blog($t); }
function option_letter(int $i): string { return 'Option ' . chr(65 + $i % 26); }
function chosen_option_label(array $a, array $files): string {
    foreach ($files as $i => $f) if ((int)$f['id'] === (int)($a['chosen_file'] ?? 0)) return option_letter($i);
    return '';
}

// Reminder for a job on hold, so it isn't forgotten.
function hold_remind_parse(string $v): ?string {
    $v = trim($v);
    if ($v === '') return null;
    $ts = strtotime($v);
    if (!$ts) throw new RuntimeException('That reminder date and time isn\'t valid.');
    if ($ts < time() + 60) throw new RuntimeException('Pick a reminder time in the future.');
    return date('Y-m-d H:i:00', $ts);
}
function hold_reminders(bool $force = false): void {
    if (!$force && (int)setting('hold_remind_run', '0') > time() - 60) return;
    set_setting('hold_remind_run', (string)time());
    foreach (rows('SELECT t.*, b.name brand_name FROM tasks t JOIN brands b ON b.id = t.brand_id WHERE t.on_hold = 1 AND t.hold_remind_at IS NOT NULL AND t.hold_remind_at <= NOW() LIMIT 20') as $t) {
        q('UPDATE tasks SET hold_remind_at = NULL WHERE id = ? AND hold_remind_at IS NOT NULL', [$t['id']]);
        $to = $t['hold_remind_to'] ? user_get((int)$t['hold_remind_to']) : null;
        $msg = 'Reminder: "' . short($t['title']) . '" (' . $t['brand_name'] . ') is still on hold' . ($t['hold_note'] ? ': ' . $t['hold_note'] : '') . '. Check if it can go ahead. ' . url('task', ['id' => $t['id']]);
        if ($to) alert_user($to, $msg, (int)$t['id']); else alert_role('admin', $msg, (int)$t['id']);
        log_event((int)$t['id'], null, 'sent the on-hold reminder', 'log', 'System');
    }
}

// A short label for a notice, worked out from its wording: [text, tone]
function notice_label(string $title, string $body): array {
    $s = mb_strtolower($body !== '' ? $body : $title);
    $map = [
        ['undid the change request', 'Undone', 'grey'],
        ['reminder', 'Reminder', 'amber'],
        ['team report', 'Report', 'grey'], ['signing', 'Agreement', 'purple'], ['signed', 'Agreement', 'purple'],
        ['urgent', 'Urgent', 'red'],
        ['on hold', 'On hold', 'grey'],
        ['taken it off hold', 'Back on', 'green'], ['off hold', 'Back on', 'green'],
        ['asked for changes', 'Changes needed', 'red'], ['changes needed', 'Changes needed', 'red'], ['client changes', 'Changes needed', 'red'], ['late change', 'Changes needed', 'red'],
        ['ideas wanted', 'Ideation', 'purple'],
        ['brief approval', 'Brief approval', 'orange'], ['for brief', 'Brief approval', 'orange'], ['approve the brief', 'Brief approval', 'orange'], ['new request', 'New job', 'blue'],
        ['ready for the client', 'Send to client', 'blue'],
        ['print file', 'Print file', 'purple'], ['print-ready', 'Print file', 'purple'],
        ['approved', 'Approved', 'green'],
        ['commented', 'Comment', 'blue'], ['asked', 'Question', 'blue'], ['answered', 'Answer', 'blue'],
        ['ideas wanted', 'Ideation', 'purple'],
        ['posted', 'Posted', 'green'],
        ['new request', 'New job', 'blue'], ['new job', 'New job', 'blue'], ['assigned', 'New job', 'blue'],
        ['uploaded', 'New version', 'blue'], ['new version', 'New version', 'blue'], ['file', 'Files', 'blue'], ['link', 'Files', 'blue'],
        ['heads up', 'Workload', 'amber'], ['report', 'Report', 'grey'],
    ];
    foreach ($map as [$k, $l, $c]) if (str_contains($s, $k)) return [$l, $c];
    return ['Update', 'grey'];
}

// Five minutes after the designer or editor uploads artwork, submit it for review if they forgot.
const AUTO_SUBMIT_MIN = 5;
function auto_submit_arm(array $t, array $u): void {
    if ($t['stage'] !== 'design' || is_blog($t)) return;
    q('UPDATE tasks SET auto_submit_at = NOW() + INTERVAL ' . AUTO_SUBMIT_MIN . ' MINUTE, auto_submit_by = ? WHERE id = ?', [$u['id'], $t['id']]);
}
function auto_submits(): void {
    foreach (rows("SELECT id FROM tasks WHERE auto_submit_at IS NOT NULL AND auto_submit_at <= NOW() LIMIT 10") as $r) {
        if (!q("UPDATE tasks SET auto_submit_at = NULL WHERE id = ? AND auto_submit_at IS NOT NULL", [$r['id']])->rowCount()) continue;
        $t = task_get((int)$r['id']);
        if (!$t || $t['stage'] !== 'design' || (int)$t['on_hold']) continue;
        $by = user_get((int)($t['auto_submit_by'] ?: $t['designer_id']));
        if (!$by) continue;
        try {
            do_action($t, $by, 'submit', []);
            log_event((int)$t['id'], null, 'submitted it automatically, ' . AUTO_SUBMIT_MIN . ' minutes after the upload', 'log', 'System');
            alert_user($by, 'Heads up: "' . short($t['title']) . '" v' . $t['version'] . ' was submitted for review automatically, ' . AUTO_SUBMIT_MIN . ' minutes after your upload. ' . url('task', ['id' => $t['id']]), (int)$t['id']);
        } catch (Throwable $e) {
            alert_user($by, 'Please submit "' . short($t['title']) . '": it couldn\'t be submitted automatically. ' . $e->getMessage() . ' ' . url('task', ['id' => $t['id']]), (int)$t['id']);
        }
    }
}
