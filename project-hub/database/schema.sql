-- Project Hub schema. MySQL 8 / MariaDB 10.5+, InnoDB, utf8mb4.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS institutions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL UNIQUE,
  short_name VARCHAR(30) NULL,
  type ENUM('university','polytechnic','college_of_education') NOT NULL DEFAULT 'university' COMMENT 'decides which project levels students may register',
  email_domain VARCHAR(120) NULL COMMENT 'if set, only emails at this domain may register for this institution',
  cross_level_search TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'students may opt in to searching and reading topics at other levels (downloads stay level-confined)',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS faculties (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  institution_id INT UNSIGNED NOT NULL,
  name VARCHAR(190) NOT NULL,
  UNIQUE KEY u_fac (institution_id, name),
  FOREIGN KEY (institution_id) REFERENCES institutions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS departments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  faculty_id INT UNSIGNED NOT NULL,
  name VARCHAR(190) NOT NULL,
  UNIQUE KEY u_dep (faculty_id, name),
  FOREIGN KEY (faculty_id) REFERENCES faculties(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Roles: student (submits), reviewer (approves for one department),
-- inst_admin (one institution), super_admin (platform). Elevated roles are never
-- self-assigned: super_admin via bin/create-admin.php, the rest by an admin.
CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL UNIQUE,
  name VARCHAR(150) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('student','reviewer','inst_admin','super_admin') NOT NULL DEFAULT 'student',
  institution_id INT UNSIGNED NULL,
  department_id INT UNSIGNED NULL,
  level ENUM('UG','MASTERS','PHD','OND','HND','NCE') NULL COMMENT 'students only: the level they study at. Decides which topics they can see and which level they register a project at',
  active TINYINT(1) NOT NULL DEFAULT 1,
  totp_secret TEXT NULL COMMENT 'AES-256-GCM encrypted, base64',
  totp_enabled TINYINT(1) NOT NULL DEFAULT 0,
  totp_last_step BIGINT NULL,
  last_login_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (institution_id) REFERENCES institutions(id) ON DELETE SET NULL,
  FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- A topic is only part of the archive once review_status = 'approved'.
CREATE TABLE IF NOT EXISTS topics (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  department_id INT UNSIGNED NOT NULL,
  title VARCHAR(300) NOT NULL,
  abstract TEXT NULL,
  keywords VARCHAR(400) NULL,
  author VARCHAR(150) NOT NULL,
  supervisor VARCHAR(150) NULL,
  year SMALLINT UNSIGNED NULL,
  level ENUM('UG','MASTERS','PHD','OND','HND','NCE') NOT NULL,
  fingerprint CHAR(40) NOT NULL COMMENT 'sha1 of sorted stemmed title tokens: instant exact-duplicate check',
  review_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  review_note VARCHAR(1000) NULL,
  reject_category ENUM('duplicate','unclear','level','other') NULL,
  reviewed_by INT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  similarity_note VARCHAR(1000) NULL COMMENT 'student explanation when submitted despite a close match',
  top_match_id INT UNSIGNED NULL,
  top_match_score DECIMAL(4,3) NULL,
  work_status ENUM('ongoing','completed') NOT NULL DEFAULT 'ongoing',
  file_name VARCHAR(255) NULL,
  file_key CHAR(32) NULL COMMENT 'random storage name, never user-controlled',
  file_sha256 CHAR(64) NULL,
  file_size INT UNSIGNED NULL,
  file_status ENUM('none','pending','approved','rejected') NOT NULL DEFAULT 'none',
  file_review_note VARCHAR(1000) NULL,
  submitted_by INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  -- One live project per student per level: pending or approved rows claim the slot, rejected rows release it.
  -- Enforced by the database itself so two simultaneous submissions cannot both succeed.
  slot_key VARCHAR(40) GENERATED ALWAYS AS (IF(review_status = 'rejected', NULL, CONCAT(submitted_by, ':', level))) STORED,
  UNIQUE KEY u_slot (slot_key),
  KEY k_dept_status (department_id, review_status),
  KEY k_fp (fingerprint),
  KEY k_sha (file_sha256),
  KEY k_submitter (submitted_by),
  FULLTEXT KEY ft_topic (title, keywords, abstract),
  FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE,
  FOREIGN KEY (submitted_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Every sensitive action, append-only from the app's point of view.
CREATE TABLE IF NOT EXISTS audit_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  action VARCHAR(60) NOT NULL,
  target VARCHAR(80) NULL,
  detail VARCHAR(500) NULL,
  ip VARCHAR(45) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY k_user (user_id), KEY k_action (action), KEY k_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Rate limiting / login throttling (bucket = e.g. "login:<ip>:<email-hash>").
CREATE TABLE IF NOT EXISTS throttle (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  bucket VARCHAR(120) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY k_bucket (bucket, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Cache of LLM answers (keyed by a hash of model + request) so the same comparison is never paid for twice.
CREATE TABLE IF NOT EXISTS llm_cache (
  cache_key CHAR(64) NOT NULL PRIMARY KEY,
  response MEDIUMTEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY k_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- A student cannot download their archived file. If they lose their copy they ask an admin; an approved request
-- gives a short-lived, use-limited link on their dashboard. One pending request per topic (enforced by the unique key).
CREATE TABLE IF NOT EXISTS file_requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  topic_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  reason VARCHAR(500) NOT NULL,
  status ENUM('pending','approved','denied') NOT NULL DEFAULT 'pending',
  decided_by INT UNSIGNED NULL,
  decided_at DATETIME NULL,
  decision_note VARCHAR(500) NULL,
  expires_at DATETIME NULL,
  downloads_left TINYINT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  pending_key INT UNSIGNED GENERATED ALWAYS AS (IF(status = 'pending', topic_id, NULL)) STORED,
  UNIQUE KEY u_pending (pending_key),
  KEY k_user (user_id), KEY k_status (status),
  FOREIGN KEY (topic_id) REFERENCES topics(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
