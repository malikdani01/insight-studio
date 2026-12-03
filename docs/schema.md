# Schema / ER diagram

SQLite: `migrations/schema.sql`. MySQL/MariaDB: `migrations/mysql_schema.sql`
(same tables). All timestamps stored in UTC.

```
users (id, email UNIQUE, password_hash, display_name, created_at, updated_at)
  1───* workspace_members (workspace_id, user_id, role owner|admin|editor|viewer)
workspaces (id, name, slug UNIQUE, timezone, ...)
  1───* workspace_members
  1───* workspace_invitations (email, role, token_hash UNIQUE, status, expires_at, used_at)
  1───* analytics_boards (workspace_id, user_id, title, description, platform=tiktok,
        source_type manual|csv|demo|integration, source_label, video_url,
        thumbnail_path, video_path, status draft|published,
        period_start, period_end, deleted_at NULL=active)
analytics_boards 1───1 board_metrics (views, likes, comments, shares, saves,
        avg_watch_time_s, video_duration_s, new_followers, total_play_time_s,
        watched_full_pct, avg_watched_pct, most_stopped_at, most_liked_at)
analytics_boards 1───* time_series (label, value, sort_order)
analytics_boards 1───* audience_breakdown (kind gender|age|location|traffic|viewer_type,
        label, pct, sort_order)
analytics_boards 1───* top_words (word, cnt)
workspaces 1───* audit_logs (user_id, action, entity_type, entity_id, detail)
users 1───* login_attempts (email, ip, success, attempted_at)
users 1───* password_reset_tokens (token_hash, expires_at, used_at)
```

Design notes:
- Boards are scoped to a workspace; every query filters by
  `workspace_id`, preventing IDOR across workspaces.
- Deletes are soft (`deleted_at`) and audited.
- Raw imported values are stored as-is in `board_metrics` /
  `time_series` / `audience_breakdown`; display formatting happens in
  `src/Helpers.php` only.
- Instagram (Phase 2+): platform-specific fields go in provider
  metadata / extension tables, not in these shared tables
  (see `src/Providers.php` — `AnalyticsProvider` contract).
