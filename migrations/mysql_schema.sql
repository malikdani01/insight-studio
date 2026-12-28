-- Insight Studio — MySQL/MariaDB schema (production). Run: mysql -u USER -p DB < migrations/mysql_schema.sql
-- All timestamps stored in UTC; display converts to workspace timezone.
CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(255) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  display_name VARCHAR(120) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS workspaces (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL,
  slug VARCHAR(160) NOT NULL UNIQUE,
  timezone VARCHAR(64) NOT NULL DEFAULT 'UTC',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS workspace_members (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  role ENUM('owner','admin','editor','viewer') NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_ws_user (workspace_id, user_id),
  FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS workspace_invitations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  email VARCHAR(255) NOT NULL,
  role ENUM('admin','editor','viewer') NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  status ENUM('pending','accepted','declined','expired') NOT NULL DEFAULT 'pending',
  invited_by BIGINT UNSIGNED NULL,
  expires_at TIMESTAMP NOT NULL,
  used_at TIMESTAMP NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
  FOREIGN KEY (invited_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS access_keys (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  holder_name VARCHAR(120) NOT NULL,
  holder_email VARCHAR(255) NOT NULL DEFAULT '',
  key_hash CHAR(64) NOT NULL UNIQUE,
  key_prefix VARCHAR(8) NOT NULL,
  role ENUM('owner','admin','editor','viewer') NOT NULL,
  status ENUM('active','revoked') NOT NULL DEFAULT 'active',
  expires_at TIMESTAMP NULL,
  last_used_at TIMESTAMP NULL,
  device_hash VARCHAR(64) NULL,
  device_ua VARCHAR(255) NULL,
  bound_ip VARCHAR(45) NULL,
  bound_at TIMESTAMP NULL,
  duration_label VARCHAR(64) NOT NULL DEFAULT '',
  created_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_access_keys_ws (workspace_id, created_at),
  INDEX idx_access_keys_hash (key_hash),
  FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS analytics_boards (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(255) NOT NULL,
  description TEXT NOT NULL DEFAULT '',
  platform VARCHAR(32) NOT NULL DEFAULT 'tiktok',
  source_type ENUM('manual','csv','demo','integration') NOT NULL,
  source_label VARCHAR(120) NOT NULL,
  video_url VARCHAR(512) NOT NULL DEFAULT '',
  thumbnail_path VARCHAR(512) NOT NULL DEFAULT '',
  video_path VARCHAR(512) NOT NULL DEFAULT '',
  video_preview_url VARCHAR(512) NOT NULL DEFAULT '',
  video_width INT NULL,
  video_height INT NULL,
  profile_video_ref VARCHAR(64) NOT NULL DEFAULT '',
  reviewed_at TIMESTAMP NULL,
  chart_labels TEXT NULL,
  status ENUM('draft','published') NOT NULL DEFAULT 'draft',
  period_start DATE NULL,
  period_end DATE NULL,
  metrics_updated_on DATE NULL,
  custom_text VARCHAR(500) NULL,
  trend_note_visible TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at TIMESTAMP NULL,
  INDEX idx_boards_ws (workspace_id, deleted_at, created_at),
  FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS board_metrics (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  board_id BIGINT UNSIGNED NOT NULL UNIQUE,
  views BIGINT NULL, likes BIGINT NULL, comments BIGINT NULL, shares BIGINT NULL, saves BIGINT NULL,
  avg_watch_time_s DECIMAL(10,2) NULL, video_duration_s DECIMAL(10,2) NULL, new_followers BIGINT NULL,
  total_play_time_s BIGINT NULL, watched_full_pct DECIMAL(5,2) NULL, avg_watched_pct DECIMAL(5,2) NULL,
  most_stopped_at VARCHAR(16) NULL, most_liked_at VARCHAR(16) NULL,
  total_viewers BIGINT NULL, total_viewers_delta BIGINT NULL,
  total_viewers_delta_label VARCHAR(32) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (board_id) REFERENCES analytics_boards(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS time_series (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  board_id BIGINT UNSIGNED NOT NULL,
  label VARCHAR(64) NOT NULL,
  value DECIMAL(14,2) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  INDEX idx_ts_board (board_id, sort_order),
  FOREIGN KEY (board_id) REFERENCES analytics_boards(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS audience_breakdown (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  board_id BIGINT UNSIGNED NOT NULL,
  kind ENUM('gender','age','location','traffic','viewer_type') NOT NULL,
  label VARCHAR(120) NOT NULL,
  pct DECIMAL(5,2) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  FOREIGN KEY (board_id) REFERENCES analytics_boards(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS top_words (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  board_id BIGINT UNSIGNED NOT NULL,
  word VARCHAR(120) NOT NULL,
  cnt INT NOT NULL DEFAULT 1,
  FOREIGN KEY (board_id) REFERENCES analytics_boards(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Phase 2 — video analysis detail (stored series only; never invented).
CREATE TABLE IF NOT EXISTS retention_points (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  board_id BIGINT UNSIGNED NOT NULL,
  t_seconds DECIMAL(10,2) NOT NULL, pct DECIMAL(5,2) NOT NULL, sort_order INT NOT NULL DEFAULT 0,
  INDEX idx_ret_board (board_id, sort_order),
  FOREIGN KEY (board_id) REFERENCES analytics_boards(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS engagement_series (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  board_id BIGINT UNSIGNED NOT NULL,
  kind ENUM('likes','shares') NOT NULL,
  t_seconds DECIMAL(10,2) NOT NULL, pct DECIMAL(5,2) NOT NULL, sort_order INT NOT NULL DEFAULT 0,
  INDEX idx_eng_board (board_id, kind, sort_order),
  FOREIGN KEY (board_id) REFERENCES analytics_boards(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Round 19 — per-metric trend series (see migrations/schema.sql).
CREATE TABLE IF NOT EXISTS metric_series (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  board_id BIGINT UNSIGNED NOT NULL,
  kind ENUM('total_play','avg_watch','watched_full','new_followers') NOT NULL,
  label VARCHAR(64) NOT NULL, value DECIMAL(14,2) NOT NULL, sort_order INT NOT NULL DEFAULT 0,
  INDEX idx_ms_board (board_id, kind, sort_order),
  FOREIGN KEY (board_id) REFERENCES analytics_boards(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS inspiration_posts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  board_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(255) NOT NULL, author VARCHAR(120) NOT NULL DEFAULT '',
  likes DECIMAL(14,2) NULL, sort_order INT NOT NULL DEFAULT 0,
  INDEX idx_insp_board (board_id, sort_order),
  FOREIGN KEY (board_id) REFERENCES analytics_boards(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS search_queries (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  board_id BIGINT UNSIGNED NOT NULL, query VARCHAR(255) NOT NULL,
  pct DECIMAL(5,2) NOT NULL, sort_order INT NOT NULL DEFAULT 0,
  FOREIGN KEY (board_id) REFERENCES analytics_boards(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS location_children (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  board_id BIGINT UNSIGNED NOT NULL, parent_label VARCHAR(120) NOT NULL,
  label VARCHAR(120) NOT NULL, pct DECIMAL(5,2) NOT NULL, sort_order INT NOT NULL DEFAULT 0,
  FOREIGN KEY (board_id) REFERENCES analytics_boards(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS board_notices (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  board_id BIGINT UNSIGNED NOT NULL, kind VARCHAR(64) NOT NULL, text TEXT NOT NULL,
  UNIQUE KEY uq_board_notice (board_id, kind),
  FOREIGN KEY (board_id) REFERENCES analytics_boards(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS field_sources (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  board_id BIGINT UNSIGNED NOT NULL, field_key VARCHAR(64) NOT NULL,
  source ENUM('fetched','manual','corrected','csv','demo','temporary') NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_board_field (board_id, field_key),
  FOREIGN KEY (board_id) REFERENCES analytics_boards(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NULL,
  user_id BIGINT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  entity_type VARCHAR(60) NOT NULL,
  entity_id BIGINT UNSIGNED NULL,
  detail TEXT NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_audit_ws (workspace_id, created_at),
  FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Admin Panel settings (key/value). Apify credentials pasted in the Admin
-- Panel live here; env vars remain the permanent store — the database is
-- wiped on redeploy/restart on ephemeral hosting (see docs/api-integration.md).
CREATE TABLE IF NOT EXISTS settings (
  `key` VARCHAR(191) NOT NULL PRIMARY KEY,
  value TEXT NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS login_attempts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(255) NOT NULL,
  ip VARCHAR(64) NOT NULL DEFAULT '',
  success TINYINT NOT NULL DEFAULT 0,
  attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS password_reset_tokens (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  expires_at TIMESTAMP NOT NULL,
  used_at TIMESTAMP NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS profiles (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  username VARCHAR(64) NOT NULL,
  display_name VARCHAR(120) NOT NULL DEFAULT '',
  bio VARCHAR(500) NOT NULL DEFAULT '',
  avatar_path VARCHAR(512) NOT NULL DEFAULT '',
  following BIGINT NULL,
  followers BIGINT NULL,
  likes BIGINT NULL,
  video_count INT NULL,
  badge_count VARCHAR(8) NULL,
  videos LONGTEXT NOT NULL DEFAULT '',
  is_temp TINYINT NOT NULL DEFAULT 0,
  temp_fields VARCHAR(500) NOT NULL DEFAULT '',
  studio_post_views BIGINT NULL,
  studio_post_views_delta VARCHAR(40) NOT NULL DEFAULT '',
  studio_net_followers BIGINT NULL,
  studio_net_followers_delta VARCHAR(40) NOT NULL DEFAULT '',
  studio_likes BIGINT NULL,
  studio_likes_delta VARCHAR(40) NOT NULL DEFAULT '',
  overview_7d TEXT,
  overview_28d TEXT,
  overview_60d TEXT,
  overview_365d TEXT,
  viewers_7d TEXT,
  viewers_28d TEXT,
  viewers_60d TEXT,
  viewers_365d TEXT,
  followers_7d TEXT,
  followers_28d TEXT,
  followers_60d TEXT,
  followers_365d TEXT,
  content_7d TEXT,
  content_28d TEXT,
  content_60d TEXT,
  content_365d TEXT,
  analytics_reviewed TEXT NOT NULL DEFAULT '',
  source_type ENUM('manual','integration') NOT NULL DEFAULT 'integration',
  source_label VARCHAR(120) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_profiles_ws (workspace_id, created_at),
  FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Step 9 (Home / Friends / Inbox) — same three tables, MySQL flavour.
CREATE TABLE IF NOT EXISTS feed_days (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT NOT NULL,
  day VARCHAR(10) NOT NULL,
  kind ENUM('home','friends') NOT NULL,
  salt VARCHAR(16) NOT NULL DEFAULT '',
  payload MEDIUMTEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_feed_day (workspace_id, day, kind),
  FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS feed_profiles (
  workspace_id BIGINT NOT NULL,
  profile_id BIGINT NOT NULL,
  include_home TINYINT(1) NOT NULL DEFAULT 1,
  include_friends TINYINT(1) NOT NULL DEFAULT 1,
  friends_status ENUM('followed','suggested') NOT NULL DEFAULT 'followed',
  PRIMARY KEY (workspace_id, profile_id),
  FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
  FOREIGN KEY (profile_id) REFERENCES profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS inbox_chats (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT NOT NULL,
  sort INT NOT NULL DEFAULT 0,
  name VARCHAR(160) NOT NULL DEFAULT '',
  avatar_kind VARCHAR(24) NOT NULL DEFAULT 'generic',
  avatar_url VARCHAR(512) NOT NULL DEFAULT '',
  avatar_text VARCHAR(8) NOT NULL DEFAULT '',
  preview VARCHAR(240) NOT NULL DEFAULT '',
  time VARCHAR(24) NOT NULL DEFAULT '',
  unread INT NOT NULL DEFAULT 0,
  right_kind VARCHAR(12) NOT NULL DEFAULT 'none',
  row_kind VARCHAR(12) NOT NULL DEFAULT 'chat',
  pinned TINYINT(1) NOT NULL DEFAULT 0,
  muted TINYINT(1) NOT NULL DEFAULT 0,
  online TINYINT(1) NOT NULL DEFAULT 0,
  live_ring TINYINT(1) NOT NULL DEFAULT 0,
  messages MEDIUMTEXT NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_inbox_ws (workspace_id, sort),
  FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- fix36 (2026-12-08) — fetch + pool round, MySQL flavour (same four
-- tables as schema.sql; see the SQLite comment there for the design).
CREATE TABLE IF NOT EXISTS fetch_jobs (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT NOT NULL,
  user_id BIGINT NOT NULL,
  username VARCHAR(80) NOT NULL DEFAULT '',
  input VARCHAR(255) NOT NULL DEFAULT '',
  status ENUM('queued','running','complete','failed') NOT NULL DEFAULT 'queued',
  stage VARCHAR(64) NOT NULL DEFAULT '',
  videos_total INT NOT NULL DEFAULT 0,
  videos_done INT NOT NULL DEFAULT 0,
  videos_failed INT NOT NULL DEFAULT 0,
  failed_titles MEDIUMTEXT NOT NULL DEFAULT '',
  error VARCHAR(512) NOT NULL DEFAULT '',
  review MEDIUMTEXT NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  heartbeat_at TIMESTAMP NULL,
  attempts INT NOT NULL DEFAULT 0,
  origin VARCHAR(16) NOT NULL DEFAULT 'manual',
  INDEX idx_fetch_jobs_ws (workspace_id, status, created_at),
  FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS feed_pool (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT NOT NULL,
  username VARCHAR(80) NOT NULL,
  source ENUM('user','verified','reserve') NOT NULL DEFAULT 'user',
  status ENUM('active','retired') NOT NULL DEFAULT 'active',
  added_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  retired_at TIMESTAMP NULL,
  UNIQUE KEY uq_pool_ws_user (workspace_id, username),
  INDEX idx_feed_pool_ws (workspace_id, status),
  FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS feed_shown (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT NOT NULL,
  username VARCHAR(80) NOT NULL,
  video_key VARCHAR(255) NOT NULL DEFAULT '',
  shown_day VARCHAR(10) NOT NULL,
  kind VARCHAR(12) NOT NULL DEFAULT '',
  UNIQUE KEY uq_shown_ws_user_key (workspace_id, username, video_key),
  INDEX idx_feed_shown_ws (workspace_id, username),
  FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS feed_pool_days (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT NOT NULL,
  day VARCHAR(10) NOT NULL,
  salt VARCHAR(16) NOT NULL DEFAULT '',
  payload MEDIUMTEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pool_day (workspace_id, day, salt),
  FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- fix67 (2026-12-09) — the weekly Home set (SQLite mirror above):
-- Home shows exactly 10 reels, one per pool account, replaced once a
-- week with a new set from other accounts. Friends shows the same 10.
CREATE TABLE IF NOT EXISTS feed_home_sets (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT NOT NULL,
  set_start VARCHAR(10) NOT NULL,
  set_end VARCHAR(10) NOT NULL,
  accounts MEDIUMTEXT NOT NULL,
  payload MEDIUMTEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_home_set (workspace_id, set_start),
  INDEX idx_home_sets_ws (workspace_id, set_start),
  FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- fix48 (2026-12-08) — avatar backfill runs (SQLite mirror above).
CREATE TABLE IF NOT EXISTS avatar_backfill_runs (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT NOT NULL,
  status ENUM('running','finished') NOT NULL DEFAULT 'running',
  started_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  finished_at TIMESTAMP NULL,
  total INT NOT NULL DEFAULT 0,
  stored INT NOT NULL DEFAULT 0,
  no_avatar INT NOT NULL DEFAULT 0,
  failed INT NOT NULL DEFAULT 0,
  last_profile_id BIGINT NULL,
  last_username VARCHAR(80) NOT NULL DEFAULT '',
  error VARCHAR(512) NOT NULL DEFAULT '',
  INDEX idx_avatar_runs_ws (workspace_id, started_at),
  FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS avatar_backfill_results (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  run_id BIGINT NOT NULL,
  profile_id BIGINT NOT NULL,
  username VARCHAR(80) NOT NULL DEFAULT '',
  status ENUM('stored','no_avatar','failed') NOT NULL,
  detail VARCHAR(512) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_avatar_results_run (run_id, id),
  FOREIGN KEY (run_id) REFERENCES avatar_backfill_runs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS home_link_runs (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT NOT NULL,
  user_id BIGINT NOT NULL,
  status ENUM('running','finished','failed') NOT NULL DEFAULT 'running',
  total INT NOT NULL DEFAULT 0,
  done INT NOT NULL DEFAULT 0,
  failed INT NOT NULL DEFAULT 0,
  links TEXT NOT NULL,
  results TEXT NOT NULL,
  error VARCHAR(512) NOT NULL DEFAULT '',
  started_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  finished_at TIMESTAMP NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_home_link_runs_ws (workspace_id, id),
  FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS remember_tokens (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  workspace_id BIGINT UNSIGNED NOT NULL,
  token_hash VARCHAR(64) NOT NULL UNIQUE,
  key_id BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_used_at TIMESTAMP NULL
);
