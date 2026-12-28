-- Insight Studio — SQLite schema (local dev). UTC timestamps throughout.
PRAGMA foreign_keys = ON;
CREATE TABLE IF NOT EXISTS users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  email TEXT NOT NULL UNIQUE,
  password_hash TEXT NOT NULL,
  display_name TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE TABLE IF NOT EXISTS workspaces (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  slug TEXT NOT NULL UNIQUE,
  timezone TEXT NOT NULL DEFAULT 'UTC',
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE TABLE IF NOT EXISTS workspace_members (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  workspace_id INTEGER NOT NULL REFERENCES workspaces(id) ON DELETE CASCADE,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  role TEXT NOT NULL CHECK (role IN ('owner','admin','editor','viewer')),
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  UNIQUE (workspace_id, user_id)
);
CREATE TABLE IF NOT EXISTS workspace_invitations (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  workspace_id INTEGER NOT NULL REFERENCES workspaces(id) ON DELETE CASCADE,
  email TEXT NOT NULL,
  role TEXT NOT NULL CHECK (role IN ('admin','editor','viewer')),
  token_hash TEXT NOT NULL UNIQUE,
  status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','accepted','declined','expired')),
  invited_by INTEGER REFERENCES users(id),
  expires_at TEXT NOT NULL,
  used_at TEXT,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE TABLE IF NOT EXISTS access_keys (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  workspace_id INTEGER NOT NULL REFERENCES workspaces(id) ON DELETE CASCADE,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  holder_name TEXT NOT NULL,
  holder_email TEXT NOT NULL DEFAULT '',
  key_hash TEXT NOT NULL UNIQUE,
  key_prefix TEXT NOT NULL,
  role TEXT NOT NULL CHECK (role IN ('owner','admin','editor','viewer')),
  status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','revoked')),
  expires_at TEXT,
  last_used_at TEXT,
  device_hash TEXT,
  device_ua TEXT,
  bound_ip TEXT,
  bound_at TEXT,
  duration_label TEXT NOT NULL DEFAULT '',
  created_by INTEGER REFERENCES users(id),
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_access_keys_ws ON access_keys(workspace_id, created_at);
CREATE INDEX IF NOT EXISTS idx_access_keys_hash ON access_keys(key_hash);
CREATE TABLE IF NOT EXISTS analytics_boards (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  workspace_id INTEGER NOT NULL REFERENCES workspaces(id) ON DELETE CASCADE,
  user_id INTEGER NOT NULL REFERENCES users(id),
  title TEXT NOT NULL,
  description TEXT DEFAULT '',
  platform TEXT NOT NULL DEFAULT 'tiktok',
  source_type TEXT NOT NULL CHECK (source_type IN ('manual','csv','demo','integration')),
  source_label TEXT NOT NULL,
  video_url TEXT DEFAULT '',
  thumbnail_path TEXT DEFAULT '',
  video_path TEXT DEFAULT '',
  video_preview_url TEXT DEFAULT '',
  video_width INTEGER,
  video_height INTEGER,
  status TEXT NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','published')),
  period_start TEXT,
  period_end TEXT,
  metrics_updated_on TEXT,
  custom_text TEXT,
  trend_note_visible INTEGER DEFAULT 1,
  -- Round 61: "View data for other posts" — 3 random thumbnails,
  -- picked at board creation (6 Inspiration thumbs + the board's own
  -- thumbnail) and stored as JSON, fixed per board (never re-picked
  -- per page load). Backfilled on first view for older boards.
  other_posts_thumbs TEXT DEFAULT '',
  -- Step 10: exact link from a board to the fetched profile video it
  -- analyses — "profile:<profile_id>:<video_index>". Set when a board
  -- is created (or first resolved) for a grid video, so "More
  -- insights" never depends on fuzzy title matching again. Empty for
  -- boards created any other way (link fetch, manual, CSV, demo).
  profile_video_ref TEXT DEFAULT '',
  -- fix78: board-level "reviewed" stamp (see Database.php $badd).
  -- A successful Editor Mode save sets it; the Draft pill clears
  -- while untouched per-field Temporary markers stay truthful.
  reviewed_at TEXT,
  -- fix104: user-corrected chart axis labels JSON (see Database.php).
  chart_labels TEXT DEFAULT '',
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at TEXT NOT NULL DEFAULT (datetime('now')),
  deleted_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_boards_ws ON analytics_boards(workspace_id, deleted_at, created_at);
CREATE TABLE IF NOT EXISTS board_metrics (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  board_id INTEGER NOT NULL UNIQUE REFERENCES analytics_boards(id) ON DELETE CASCADE,
  views INTEGER, likes INTEGER, comments INTEGER, shares INTEGER, saves INTEGER,
  avg_watch_time_s REAL, video_duration_s REAL, new_followers INTEGER,
  total_play_time_s INTEGER, watched_full_pct REAL, avg_watched_pct REAL,
  most_stopped_at TEXT, most_liked_at TEXT,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE TABLE IF NOT EXISTS time_series (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  board_id INTEGER NOT NULL REFERENCES analytics_boards(id) ON DELETE CASCADE,
  label TEXT NOT NULL,
  value REAL NOT NULL,
  sort_order INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS idx_ts_board ON time_series(board_id, sort_order);
CREATE TABLE IF NOT EXISTS audience_breakdown (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  board_id INTEGER NOT NULL REFERENCES analytics_boards(id) ON DELETE CASCADE,
  kind TEXT NOT NULL CHECK (kind IN ('gender','age','location','traffic','viewer_type')),
  label TEXT NOT NULL,
  pct REAL NOT NULL,
  sort_order INTEGER NOT NULL DEFAULT 0
);
CREATE TABLE IF NOT EXISTS top_words (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  board_id INTEGER NOT NULL REFERENCES analytics_boards(id) ON DELETE CASCADE,
  word TEXT NOT NULL,
  cnt INTEGER NOT NULL DEFAULT 1
);
-- Phase 2 — video analysis detail (stored series only; never invented).
-- retention_points: t_seconds = seconds into the video, pct = % still watching.
CREATE TABLE IF NOT EXISTS retention_points (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  board_id INTEGER NOT NULL REFERENCES analytics_boards(id) ON DELETE CASCADE,
  t_seconds REAL NOT NULL,
  pct REAL NOT NULL,
  sort_order INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS idx_ret_board ON retention_points(board_id, sort_order);
-- engagement_series: kind 'likes' or 'shares'; pct = % of that action's
-- total that had happened by t_seconds.
CREATE TABLE IF NOT EXISTS engagement_series (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  board_id INTEGER NOT NULL REFERENCES analytics_boards(id) ON DELETE CASCADE,
  kind TEXT NOT NULL CHECK (kind IN ('likes','shares')),
  t_seconds REAL NOT NULL,
  pct REAL NOT NULL,
  sort_order INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS idx_eng_board ON engagement_series(board_id, kind, sort_order);
-- Round 19 — per-metric trend series for the tappable Key metrics tiles.
-- time_series stays the VIEWS trend (its only kind); the other four
-- metrics live here, one row per day: kind 'total_play' (hours/day),
-- 'avg_watch' (seconds/day), 'watched_full' (%/day), 'new_followers'
-- (count/day). Mirrors engagement_series (kind-split single table).
CREATE TABLE IF NOT EXISTS metric_series (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  board_id INTEGER NOT NULL REFERENCES analytics_boards(id) ON DELETE CASCADE,
  kind TEXT NOT NULL CHECK (kind IN ('total_play','avg_watch','watched_full','new_followers')),
  label TEXT NOT NULL,
  value REAL NOT NULL,
  sort_order INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS idx_ms_board ON metric_series(board_id, kind, sort_order);
-- Round 19 — Creation Inspiration ranked list (manual entry only:
-- trending posts are not fetchable from the video). Rank is the
-- stored order (sort_order + 1); title/author/likes all editable.
CREATE TABLE IF NOT EXISTS inspiration_posts (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  board_id INTEGER NOT NULL REFERENCES analytics_boards(id) ON DELETE CASCADE,
  title TEXT NOT NULL,
  author TEXT NOT NULL DEFAULT '',
  likes REAL,
  sort_order INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS idx_insp_board ON inspiration_posts(board_id, sort_order);
CREATE TABLE IF NOT EXISTS search_queries (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  board_id INTEGER NOT NULL REFERENCES analytics_boards(id) ON DELETE CASCADE,
  query TEXT NOT NULL,
  pct REAL NOT NULL,
  sort_order INTEGER NOT NULL DEFAULT 0
);
CREATE TABLE IF NOT EXISTS location_children (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  board_id INTEGER NOT NULL REFERENCES analytics_boards(id) ON DELETE CASCADE,
  parent_label TEXT NOT NULL,
  label TEXT NOT NULL,
  pct REAL NOT NULL,
  sort_order INTEGER NOT NULL DEFAULT 0
);
CREATE TABLE IF NOT EXISTS board_notices (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  board_id INTEGER NOT NULL REFERENCES analytics_boards(id) ON DELETE CASCADE,
  kind TEXT NOT NULL,
  text TEXT NOT NULL,
  UNIQUE (board_id, kind)
);
-- Phase 2 Editor Mode — per-field provenance. A field is 'fetched' when it
-- came from a TikTok link fetch, 'csv' from the user's own export,
-- 'manual' when a user typed it in Editor Mode from their own TikTok
-- Studio record, 'demo' for demo data. Manually entered values are
-- NEVER presented as TikTok-verified or fetched.
CREATE TABLE IF NOT EXISTS field_sources (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  board_id INTEGER NOT NULL REFERENCES analytics_boards(id) ON DELETE CASCADE,
  field_key TEXT NOT NULL,
  source TEXT NOT NULL CHECK (source IN ('fetched','manual','corrected','csv','demo','temporary')),
  updated_at TEXT NOT NULL DEFAULT (datetime('now')),
  UNIQUE (board_id, field_key)
);
CREATE INDEX IF NOT EXISTS idx_fs_board ON field_sources(board_id);
CREATE TABLE IF NOT EXISTS audit_logs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  workspace_id INTEGER REFERENCES workspaces(id) ON DELETE CASCADE,
  user_id INTEGER REFERENCES users(id),
  action TEXT NOT NULL,
  entity_type TEXT NOT NULL,
  entity_id INTEGER,
  detail TEXT DEFAULT '',
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_audit_ws ON audit_logs(workspace_id, created_at);
-- Admin Panel settings (key/value). Apify credentials pasted in the Admin
-- Panel live here; env vars remain the permanent store — Render Free
-- SQLite is wiped on redeploy/restart (see docs/api-integration.md).
CREATE TABLE IF NOT EXISTS settings (
  key TEXT PRIMARY KEY,
  value TEXT NOT NULL DEFAULT '',
  updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE TABLE IF NOT EXISTS login_attempts (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  email TEXT NOT NULL,
  ip TEXT NOT NULL DEFAULT '',
  success INTEGER NOT NULL DEFAULT 0,
  attempted_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE TABLE IF NOT EXISTS password_reset_tokens (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  token_hash TEXT NOT NULL UNIQUE,
  expires_at TEXT NOT NULL,
  used_at TEXT,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
-- Profile Step 1 (2026-12-06): whole-profile analytics (separate from
-- single-video boards). One row per fetched TikTok profile: identity,
-- counts, avatar path, videos JSON (each: title, cover_path, cover_url,
-- views, posted_at, duration_s, video_url, pinned), Studio-card numbers
-- (Post views / Net followers / Likes + delta text, "7d") — all nullable:
-- a fetch never invents them; missing values are filled with random
-- TEMPORARY data (is_temp=1, temp_fields lists which) until the user
-- corrects them in Edit Mode. badge_count is the red badge next to the
-- display name (live TikTok data, not fetchable — null until entered).
CREATE TABLE IF NOT EXISTS profiles (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  workspace_id INTEGER NOT NULL REFERENCES workspaces(id) ON DELETE CASCADE,
  user_id INTEGER NOT NULL REFERENCES users(id),
  username TEXT NOT NULL,
  display_name TEXT DEFAULT '',
  bio TEXT DEFAULT '',
  avatar_path TEXT DEFAULT '',
  following INTEGER,
  followers INTEGER,
  likes INTEGER,
  video_count INTEGER,
  badge_count TEXT,
  videos TEXT DEFAULT '',
  is_temp INTEGER NOT NULL DEFAULT 0,
  temp_fields TEXT DEFAULT '',
  studio_post_views INTEGER,
  studio_post_views_delta TEXT DEFAULT '',
  studio_net_followers INTEGER,
  studio_net_followers_delta TEXT DEFAULT '',
  studio_likes INTEGER,
  studio_likes_delta TEXT DEFAULT '',
  overview_7d TEXT DEFAULT '',
  overview_28d TEXT DEFAULT '',
  overview_60d TEXT DEFAULT '',
  overview_365d TEXT DEFAULT '',
  viewers_7d TEXT DEFAULT '',
  viewers_28d TEXT DEFAULT '',
  viewers_60d TEXT DEFAULT '',
  viewers_365d TEXT DEFAULT '',
  followers_7d TEXT DEFAULT '',
  followers_28d TEXT DEFAULT '',
  followers_60d TEXT DEFAULT '',
  followers_365d TEXT DEFAULT '',
  content_7d TEXT DEFAULT '',
  content_28d TEXT DEFAULT '',
  content_60d TEXT DEFAULT '',
  content_365d TEXT DEFAULT '',
  -- fix78: per-tab "reviewed" stamp for Profile Analytics, JSON
  -- {"overview": "<iso>", "viewers": "...", "followers": "...",
  -- "content": "..."}. A successful Editor Mode save on a tab sets
  -- that tab's stamp; its Temporary pill then clears for every
  -- range. Inspiration is never stamped (no editor).
  analytics_reviewed TEXT NOT NULL DEFAULT '',
  source_type TEXT NOT NULL DEFAULT 'integration' CHECK (source_type IN ('manual','integration')),
  source_label TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_profiles_ws ON profiles(workspace_id, created_at);

-- Step 9 (Home / Friends / Inbox) — daily feed selections, per-profile
-- feed settings, and the demo Inbox roster. All three are created by
-- migrate() on every boot (CREATE TABLE IF NOT EXISTS), so fresh and
-- existing databases both get them. The feeds are built ONLY from the
-- system's own fetched profile videos (never invented creators); the
-- Inbox roster is demo content that re-randomizes on every profile
-- fetch and is NEVER presented as real fetched DMs (real TikTok DMs
-- cannot be fetched by any API).
CREATE TABLE IF NOT EXISTS feed_days (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  workspace_id INTEGER NOT NULL REFERENCES workspaces(id) ON DELETE CASCADE,
  day TEXT NOT NULL,
  kind TEXT NOT NULL CHECK (kind IN ('home','friends')),
  salt TEXT NOT NULL DEFAULT '',
  payload TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  UNIQUE (workspace_id, day, kind)
);
CREATE TABLE IF NOT EXISTS feed_profiles (
  workspace_id INTEGER NOT NULL REFERENCES workspaces(id) ON DELETE CASCADE,
  profile_id INTEGER NOT NULL REFERENCES profiles(id) ON DELETE CASCADE,
  include_home INTEGER NOT NULL DEFAULT 1,
  include_friends INTEGER NOT NULL DEFAULT 1,
  friends_status TEXT NOT NULL DEFAULT 'followed' CHECK (friends_status IN ('followed','suggested')),
  PRIMARY KEY (workspace_id, profile_id)
);
CREATE TABLE IF NOT EXISTS inbox_chats (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  workspace_id INTEGER NOT NULL REFERENCES workspaces(id) ON DELETE CASCADE,
  sort INTEGER NOT NULL DEFAULT 0,
  name TEXT NOT NULL DEFAULT '',
  avatar_kind TEXT NOT NULL DEFAULT 'generic',
  avatar_url TEXT DEFAULT '',
  avatar_text TEXT DEFAULT '',
  preview TEXT DEFAULT '',
  time TEXT DEFAULT '',
  unread INTEGER NOT NULL DEFAULT 0,
  right_kind TEXT NOT NULL DEFAULT 'none',
  row_kind TEXT NOT NULL DEFAULT 'chat',
  pinned INTEGER NOT NULL DEFAULT 0,
  muted INTEGER NOT NULL DEFAULT 0,
  online INTEGER NOT NULL DEFAULT 0,
  live_ring INTEGER NOT NULL DEFAULT 0,
  messages TEXT DEFAULT '',
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_feed_days_ws ON feed_days(workspace_id, day, kind);
CREATE INDEX IF NOT EXISTS idx_inbox_ws ON inbox_chats(workspace_id, sort);

-- fix67 (2026-12-09) — the weekly Home set: Home shows EXACTLY 10
-- reels (one video per pool account), chosen once per week (7 days)
-- and replaced with a NEW set from OTHER accounts (accounts not used
-- the previous week first). The set is STORED here — it is NOT
-- re-picked per page load or per fetch. Friends shows the SAME 10
-- videos as Home (same set, same order) — there is no separate
-- Friends set. The set's ORDER shuffles on every profile fetch
-- (FeedService::shuffleHomeFeedOrder rewrites payload in place); the
-- set itself only changes weekly. Pool account refresh stays 14 days
-- (PoolService); the HOME SET rotation is 7 days. An empty pick is
-- NEVER stored (fix38 rule): a set with zero items leaves no row, so
-- the next build re-picks once accounts exist.
CREATE TABLE IF NOT EXISTS feed_home_sets (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  workspace_id INTEGER NOT NULL REFERENCES workspaces(id) ON DELETE CASCADE,
  set_start TEXT NOT NULL,
  set_end TEXT NOT NULL,
  accounts TEXT NOT NULL DEFAULT '',
  payload TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  UNIQUE (workspace_id, set_start)
);
CREATE INDEX IF NOT EXISTS idx_home_sets_ws ON feed_home_sets(workspace_id, set_start);

-- fix36 (2026-12-08) — fetch + pool round. Background profile fetch
-- jobs (the fetch runs in a detached worker so a 4–10 min fetch never
-- times out the HTTP request; the UI polls the job status), the feed
-- pool (the 29 real TikTok accounts the feed draws 1 video each from,
-- 15 Home + 10 Friends, with rotation), the shown-video ledger (no
-- repeats: each build picks the newest unshown video per account), and
-- the daily pool pick cache (one 25-video pick per day+salt, shared
-- by Home and Friends). All pool data is REAL fetched data — the pool
-- accounts are the verified accounts from
-- ~/workspace/profile-analytics/analysis/feed-pool-accounts.md (the
-- user's 10 + 19 Muse-verified European daily posters); no invented
-- accounts, no invented counts/DPs.
CREATE TABLE IF NOT EXISTS fetch_jobs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  workspace_id INTEGER NOT NULL REFERENCES workspaces(id) ON DELETE CASCADE,
  user_id INTEGER NOT NULL REFERENCES users(id),
  username TEXT NOT NULL DEFAULT '',
  input TEXT NOT NULL DEFAULT '',
  status TEXT NOT NULL DEFAULT 'queued' CHECK (status IN ('queued','running','complete','failed')),
  stage TEXT NOT NULL DEFAULT '',
  videos_total INTEGER NOT NULL DEFAULT 0,
  videos_done INTEGER NOT NULL DEFAULT 0,
  videos_failed INTEGER NOT NULL DEFAULT 0,
  failed_titles TEXT NOT NULL DEFAULT '',
  error TEXT NOT NULL DEFAULT '',
  review TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at TEXT NOT NULL DEFAULT (datetime('now')),
  heartbeat_at TEXT,
  attempts INTEGER NOT NULL DEFAULT 0,
  origin TEXT NOT NULL DEFAULT 'manual'
);
CREATE TABLE IF NOT EXISTS feed_pool (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  workspace_id INTEGER NOT NULL REFERENCES workspaces(id) ON DELETE CASCADE,
  username TEXT NOT NULL,
  source TEXT NOT NULL DEFAULT 'user' CHECK (source IN ('user','verified','reserve')),
  status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','retired')),
  added_at TEXT NOT NULL DEFAULT (datetime('now')),
  retired_at TEXT,
  UNIQUE (workspace_id, username)
);
CREATE TABLE IF NOT EXISTS feed_shown (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  workspace_id INTEGER NOT NULL REFERENCES workspaces(id) ON DELETE CASCADE,
  username TEXT NOT NULL,
  video_key TEXT NOT NULL DEFAULT '',
  shown_day TEXT NOT NULL,
  kind TEXT NOT NULL DEFAULT '',
  UNIQUE (workspace_id, username, video_key)
);
CREATE TABLE IF NOT EXISTS feed_pool_days (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  workspace_id INTEGER NOT NULL REFERENCES workspaces(id) ON DELETE CASCADE,
  day TEXT NOT NULL,
  salt TEXT NOT NULL DEFAULT '',
  payload TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  UNIQUE (workspace_id, day, salt)
);
CREATE INDEX IF NOT EXISTS idx_fetch_jobs_ws ON fetch_jobs(workspace_id, status, created_at);
CREATE INDEX IF NOT EXISTS idx_feed_pool_ws ON feed_pool(workspace_id, status);
CREATE INDEX IF NOT EXISTS idx_feed_shown_ws ON feed_shown(workspace_id, username);
CREATE INDEX IF NOT EXISTS idx_pool_days_ws ON feed_pool_days(workspace_id, day, salt);

-- fix48 (2026-12-08) — avatar backfill runs: fix44's backfill was
-- invisible (no run record, unconditional "started" flash, log file
-- not web-readable), so a run that finished in seconds with every
-- profile failed looked identical to a worker that never started.
-- Every run is now a row: started/finished, live counts, the profile
-- it is currently on, and one result row per profile (stored /
-- no_avatar / failed + reason) — the Admin → Feed page renders the
-- latest run from these rows, so progress is visible while it runs.
CREATE TABLE IF NOT EXISTS avatar_backfill_runs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  workspace_id INTEGER NOT NULL REFERENCES workspaces(id) ON DELETE CASCADE,
  status TEXT NOT NULL DEFAULT 'running' CHECK (status IN ('running','finished')),
  started_at TEXT NOT NULL DEFAULT (datetime('now')),
  finished_at TEXT,
  total INTEGER NOT NULL DEFAULT 0,
  stored INTEGER NOT NULL DEFAULT 0,
  no_avatar INTEGER NOT NULL DEFAULT 0,
  failed INTEGER NOT NULL DEFAULT 0,
  last_profile_id INTEGER,
  last_username TEXT NOT NULL DEFAULT '',
  error TEXT NOT NULL DEFAULT ''
);
CREATE TABLE IF NOT EXISTS avatar_backfill_results (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  run_id INTEGER NOT NULL REFERENCES avatar_backfill_runs(id) ON DELETE CASCADE,
  profile_id INTEGER NOT NULL,
  username TEXT NOT NULL DEFAULT '',
  status TEXT NOT NULL CHECK (status IN ('stored','no_avatar','failed')),
  detail TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_avatar_runs_ws ON avatar_backfill_runs(workspace_id, started_at);
CREATE INDEX IF NOT EXISTS idx_avatar_results_run ON avatar_backfill_results(run_id, id);

-- fix54 (2026-12-08) — video warm-up runs (instant playback). One row
-- per (workspace, day): the worker that downloads today's feed videos
-- (Home 15 + Friends 10) + the own profile's 25 into
-- storage/profile-videos/ so reels play instantly with no
-- "Loading video…". A deploy wipes that directory, so the warm-up
-- re-runs on boot, after a fetch, and on a Home/Friends visit while
-- videos are missing. A 'running' row whose updated_at is older than
-- 30 min means the worker died — a new run may start. The Admin →
-- Feed page renders the latest run from this row, so progress is
-- visible while it runs.
CREATE TABLE IF NOT EXISTS video_warmups (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  workspace_id INTEGER NOT NULL REFERENCES workspaces(id) ON DELETE CASCADE,
  day TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'running' CHECK (status IN ('running','finished')),
  started_at TEXT NOT NULL DEFAULT (datetime('now')),
  finished_at TEXT,
  total INTEGER NOT NULL DEFAULT 0,
  done INTEGER NOT NULL DEFAULT 0,
  failed INTEGER NOT NULL DEFAULT 0,
  skipped INTEGER NOT NULL DEFAULT 0,
  error TEXT NOT NULL DEFAULT '',
  updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_video_warmups_ws_day ON video_warmups(workspace_id, day, started_at);

-- fix251 (2026-12-16) — Admin 10 video links Home setup: ek run =
-- admin ke paste kiye hue (zyada se zyada 10) TikTok video links.
-- Worker har link fetch+download karke Home/Friends weekly set bana
-- deta hai; per-link result isi row ke results JSON mein likha jata
-- hai taake Admin -> Feed page par live progress dikhe.
CREATE TABLE IF NOT EXISTS home_link_runs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  workspace_id INTEGER NOT NULL REFERENCES workspaces(id) ON DELETE CASCADE,
  user_id INTEGER NOT NULL REFERENCES users(id),
  status TEXT NOT NULL DEFAULT 'running' CHECK (status IN ('running','finished','failed')),
  total INTEGER NOT NULL DEFAULT 0,
  done INTEGER NOT NULL DEFAULT 0,
  failed INTEGER NOT NULL DEFAULT 0,
  links TEXT NOT NULL DEFAULT '',
  results TEXT NOT NULL DEFAULT '',
  error TEXT NOT NULL DEFAULT '',
  started_at TEXT NOT NULL DEFAULT (datetime('now')),
  finished_at TEXT,
  updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_home_link_runs_ws ON home_link_runs(workspace_id, id);

CREATE TABLE IF NOT EXISTS remember_tokens (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  workspace_id INTEGER NOT NULL REFERENCES workspaces(id) ON DELETE CASCADE,
  token_hash TEXT NOT NULL UNIQUE,
  key_id INTEGER REFERENCES access_keys(id) ON DELETE CASCADE,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  last_used_at TEXT
);
