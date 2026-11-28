CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(80) PRIMARY KEY,
  v MEDIUMTEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS brands (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  color CHAR(7) NOT NULL DEFAULT '#0E7490',
  approval_rule ENUM('any','all') NOT NULL DEFAULT 'any',
  cycle_day TINYINT NOT NULL DEFAULT 1,
  drive_folder_id VARCHAR(120) NULL,
  finals_folder_id VARCHAR(120) NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  phone VARCHAR(30) NULL,
  pass_hash VARCHAR(255) NULL,
  role ENUM('admin','manager','designer','client') NOT NULL,
  brand_id INT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  last_login DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (brand_id) REFERENCES brands(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS approvers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  brand_id INT NOT NULL,
  name VARCHAR(120) NOT NULL,
  title VARCHAR(120) NULL,
  phone VARCHAR(30) NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (brand_id) REFERENCES brands(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tasks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  brand_id INT NOT NULL,
  title VARCHAR(200) NOT NULL,
  brief TEXT NULL,
  caption TEXT NULL,
  platform VARCHAR(60) NULL,
  due_date DATE NULL,
  stage ENUM('request','brief','design','review','client','printfile','ready','posted') NOT NULL DEFAULT 'request',
  job_type ENUM('design','reel') NOT NULL DEFAULT 'design',
  design_format ENUM('static','carousel') NULL,
  slide_count TINYINT NULL,
  is_print TINYINT(1) NOT NULL DEFAULT 0,
  print_specs VARCHAR(255) NULL,
  print_folder_id VARCHAR(120) NULL,
  delivery_token VARCHAR(32) NULL UNIQUE,
  delivery_opened_at DATETIME NULL,
  late_changes INT NOT NULL DEFAULT 0,
  urgent TINYINT(1) NOT NULL DEFAULT 0,
  urgent_note VARCHAR(255) NULL,
  version INT NOT NULL DEFAULT 1,
  designer_id INT NULL,
  approval_rule ENUM('any','all') NULL,
  drive_folder_id VARCHAR(120) NULL,
  ref_folder_id VARCHAR(120) NULL,
  source_message_id INT NULL,
  created_by INT NULL,
  stage_since DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  approved_at DATETIME NULL,
  posted_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (brand_id) REFERENCES brands(id) ON DELETE CASCADE,
  FOREIGN KEY (designer_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX (stage), INDEX (brand_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS task_files (
  id INT AUTO_INCREMENT PRIMARY KEY,
  task_id INT NOT NULL,
  version INT NOT NULL,
  kind ENUM('art','ref','voice','print','markup') NOT NULL DEFAULT 'art',
  drive_file_id VARCHAR(120) NOT NULL,
  name VARCHAR(255) NOT NULL,
  mime VARCHAR(120) NULL,
  size BIGINT NULL,
  uploaded_by INT NULL,
  final_period_id INT NULL,
  sort INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
  INDEX (task_id, version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS task_links (
  id INT AUTO_INCREMENT PRIMARY KEY,
  task_id INT NOT NULL,
  url VARCHAR(1000) NOT NULL,
  label VARCHAR(200) NULL,
  added_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
  INDEX (task_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS approvals (
  id INT AUTO_INCREMENT PRIMARY KEY,
  task_id INT NOT NULL,
  version INT NOT NULL,
  approver_id INT NULL,
  approver_name VARCHAR(120) NOT NULL,
  approver_phone VARCHAR(30) NULL,
  token VARCHAR(32) NOT NULL UNIQUE,
  status ENUM('pending','approved','changes','closed') NOT NULL DEFAULT 'pending',
  comment TEXT NULL,
  voice_file_id INT NULL,
  forwarded_from INT NULL,
  note_handled TINYINT(1) NOT NULL DEFAULT 0,
  opened_at DATETIME NULL,
  responded_at DATETIME NULL,
  reminded_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
  INDEX (task_id, version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS events (
  id INT AUTO_INCREMENT PRIMARY KEY,
  task_id INT NOT NULL,
  user_id INT NULL,
  actor VARCHAR(120) NOT NULL,
  kind ENUM('log','note') NOT NULL DEFAULT 'log',
  text TEXT NOT NULL,
  file_id INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
  INDEX (task_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS messages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  brand_id INT NOT NULL,
  channel ENUM('client','internal') NOT NULL,
  user_id INT NULL,
  author VARCHAR(120) NOT NULL,
  body TEXT NOT NULL,
  task_id INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (brand_id) REFERENCES brands(id) ON DELETE CASCADE,
  INDEX (brand_id, channel, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_reads (
  user_id INT NOT NULL,
  brand_id INT NOT NULL,
  channel ENUM('client','internal') NOT NULL,
  last_id INT NOT NULL DEFAULT 0,
  PRIMARY KEY (user_id, brand_id, channel)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS alerts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  task_id INT NULL,
  to_name VARCHAR(120) NOT NULL,
  to_phone VARCHAR(30) NULL,
  text TEXT NOT NULL,
  status ENUM('sent','failed','skipped') NOT NULL,
  detail TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS task_questions (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS push_subs (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS finals_periods (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS announcements (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(160) NOT NULL,
  body TEXT NOT NULL,
  audience ENUM('team','everyone') NOT NULL DEFAULT 'team',
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS announcement_acks (
  announcement_id INT NOT NULL,
  user_id INT NOT NULL,
  acked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (announcement_id, user_id),
  FOREIGN KEY (announcement_id) REFERENCES announcements(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
