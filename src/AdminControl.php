<?php
declare(strict_types=1);
// fix198 (2026-12-14): full-control Admin Panel. One place se pura
// user panel control: sections on/off, editor locks, fetch/generate,
// maintenance, announcement, main profile, inbox badge. Defaults
// bilkul purana behaviour hain (sab ON, maintenance/announcement OFF)
// taake deploy ke baad kuch khud na badle. Owner/admin hamesha bypass
// karte hain taake woh khud lock-out na hon; locks editor/viewer
// (user panel) par lagte hain. Values settings table mein hain, is
// liye backup/restore ke sath permanent rehti hain.
final class AdminControl {
    /** key => [default, label, group] */
    // fix199 (2026-12-14): har page, har section, har tab ka alag
    // control — user ki demand: ek ek page ek ek section properly
    // full control admin panel se. Defaults sab ON (purana behaviour).
    public const TOGGLES = [
        'maintenance_mode' => ['0', 'Maintenance mode (user panel band)', 'System'],
        'announcement_enabled' => ['0', 'Announcement banner (Studio Panel)', 'System'],
        'home_enabled' => ['1', 'Home feed page', 'Pages'],
        'friends_enabled' => ['1', 'Friends page', 'Pages'],
        'inbox_enabled' => ['1', 'Inbox page', 'Pages'],
        'chat_enabled' => ['1', 'Chat page (Inbox chat open)', 'Pages'],
        'search_enabled' => ['1', 'Search page', 'Pages'],
        'profile_enabled' => ['1', 'Profile page', 'Pages'],
        'player_insights_enabled' => ['1', 'Player — More insights (video board open)', 'Pages'],
        'studio_enabled' => ['1', 'TikTok Studio page', 'Pages'],
        'analytics_enabled' => ['1', 'Profile Analytics page (master)', 'Pages'],
        'boards_enabled' => ['1', 'Video analysis boards (master)', 'Pages'],
        'dashboard_enabled' => ['1', 'Studio Panel dashboard page', 'Pages'],
        'settings_enabled' => ['1', 'Settings page', 'Pages'],
        'analytics_inspiration_enabled' => ['1', 'Analytics — Inspiration tab', 'Profile Analytics tabs'],
        'analytics_overview_enabled' => ['1', 'Analytics — Overview tab', 'Profile Analytics tabs'],
        'analytics_content_enabled' => ['1', 'Analytics — Content tab', 'Profile Analytics tabs'],
        'analytics_viewers_enabled' => ['1', 'Analytics — Viewers tab', 'Profile Analytics tabs'],
        'analytics_followers_enabled' => ['1', 'Analytics — Followers tab', 'Profile Analytics tabs'],
        'board_inspiration_enabled' => ['1', 'Video board — Inspiration tab', 'Video board tabs'],
        'board_overview_enabled' => ['1', 'Video board — Overview tab', 'Video board tabs'],
        'board_viewers_enabled' => ['1', 'Video board — Viewers tab', 'Video board tabs'],
        'board_engagement_enabled' => ['1', 'Video board — Engagement tab', 'Video board tabs'],
        'editor_mode' => ['1', 'Editor Mode (master lock)', 'Editor locks'],
        'profile_editor' => ['1', 'Profile editor', 'Editor locks'],
        'analytics_editor' => ['1', 'Profile Analytics editor (master)', 'Editor locks'],
        'analytics_overview_editor' => ['1', 'Analytics Overview editor', 'Editor locks'],
        'analytics_content_editor' => ['1', 'Analytics Content editor', 'Editor locks'],
        'analytics_viewers_editor' => ['1', 'Analytics Viewers editor', 'Editor locks'],
        'analytics_followers_editor' => ['1', 'Analytics Followers editor', 'Editor locks'],
        'board_editor' => ['1', 'Video board editor', 'Editor locks'],
        'player_editor' => ['1', 'Player editor (search icon)', 'Editor locks'],
        'studio_editor' => ['1', 'Studio editor', 'Editor locks'],
        'fetch_enabled' => ['1', 'TikTok fetch (profile + video link)', 'Actions'],
        'generate_enabled' => ['1', 'Generate / create boards & profiles', 'Actions'],
        'inbox_send' => ['1', 'Inbox message send', 'Actions'],
        'friends_actions' => ['1', 'Friends follow / not interested', 'Actions'],
        'like_save_actions' => ['1', 'Like / save buttons', 'Actions'],
        'video_download_enabled' => ['1', 'Video download (tap-to-play fetch)', 'Actions'],
        'csv_import_enabled' => ['1', 'CSV import', 'Actions'],
        'board_delete_enabled' => ['1', 'Board delete (user panel se)', 'Actions'],
    ];
    public const TEXTS = [
        'maintenance_message' => 'Insight Studio is under maintenance. Please try again shortly.',
        'announcement_text' => '',
        'inbox_badge_override' => '', // '' = auto (real unread), warna fixed label, '0' = hide
        'main_profile_id' => '',      // '' = auto (newest vaultclips9)
        'admin_login_email' => '',    // Inbox search icon -> admin login
    ];

    public static function all(): array {
        $out = [];
        foreach (self::TOGGLES as $k => $v) $out[$k] = Settings::get('admin_' . $k, $v[0]);
        foreach (self::TEXTS as $k => $d) $out[$k] = Settings::get('admin_' . $k, $d);
        return $out;
    }
    public static function enabled(string $key): bool {
        $def = self::TOGGLES[$key][0] ?? '1';
        return Settings::get('admin_' . $key, $def) === '1';
    }
    public static function text(string $key): string {
        return Settings::get('admin_' . $key, self::TEXTS[$key] ?? '');
    }
    /** Admin/owner bypass: locks sirf user panel (editor/viewer) ke liye. */
    public static function allowed(string $key): bool {
        return Auth::isAdmin() || self::enabled($key);
    }
    public static function editorAllowed(string $section): bool {
        if (Auth::isAdmin()) return true;
        return self::enabled('editor_mode') && self::enabled($section);
    }
    /** fix199: Analytics tab ka editor lock (master + tab dono). */
    public static function analyticsTabEditorAllowed(string $tab): bool {
        if (Auth::isAdmin()) return true;
        $key = 'analytics_' . $tab . '_editor';
        if (!isset(self::TOGGLES[$key])) $key = 'analytics_editor';
        return self::enabled('editor_mode') && self::enabled('analytics_editor')
            && self::enabled($key);
    }
    /** fix199: har page/section ka map — Open + Edit link + toggle. */
    public static function pageMap(?int $ownId): array {
        $p = $ownId ? '/profiles/' . $ownId : '/admin/profiles';
        return [
            ['Home feed', '/home', '/admin/feed', 'home_enabled'],
            ['Friends', '/friends', '/admin/feed', 'friends_enabled'],
            ['Inbox', '/inbox', '/admin/inbox', 'inbox_enabled'],
            ['Search', '/search', '/admin', 'search_enabled'],
            ['Profile page', $p, $p . '?mode=edit', 'profile_enabled'],
            ['TikTok Studio', $p . '/studio', $p . '/studio?mode=edit', 'studio_enabled'],
            ['Analytics — Inspiration', $p . '/analytics?tab=inspiration', $p . '/analytics?tab=inspiration', 'analytics_inspiration_enabled'],
            ['Analytics — Overview', $p . '/analytics?tab=overview', $p . '/analytics?tab=overview&mode=edit', 'analytics_overview_enabled'],
            ['Analytics — Content', $p . '/analytics?tab=content', $p . '/analytics?tab=content&mode=edit', 'analytics_content_enabled'],
            ['Analytics — Viewers', $p . '/analytics?tab=viewers', $p . '/analytics?tab=viewers&mode=edit', 'analytics_viewers_enabled'],
            ['Analytics — Followers', $p . '/analytics?tab=followers', $p . '/analytics?tab=followers&mode=edit', 'analytics_followers_enabled'],
            ['Video boards', '/boards', '/admin/boards', 'boards_enabled'],
            ['Studio Panel dashboard', '/dashboard', '/admin', 'dashboard_enabled'],
            ['Settings', '/settings', '/admin', 'settings_enabled'],
            ['Profiles (sab)', '/admin/profiles', '/admin/profiles', 'profile_enabled'],
            ['Users & roles', '/admin/users', '/admin/users', 'settings_enabled'],
            ['Access keys', '/admin/keys', '/admin/keys', 'settings_enabled'],
            ['Feed & pool', '/admin/feed', '/admin/feed', 'home_enabled'],
            ['Backup', '/admin/backup', '/admin/backup', 'settings_enabled'],
        ];
    }
    public static function save(array $post): void {
        foreach (self::TOGGLES as $k => $_) {
            Settings::set('admin_' . $k, isset($post[$k]) ? '1' : '0');
        }
        Settings::set('admin_maintenance_message', mb_substr(trim((string)($post['maintenance_message'] ?? '')), 0, 300)
            ?: self::TEXTS['maintenance_message']);
        Settings::set('admin_announcement_text', mb_substr(trim((string)($post['announcement_text'] ?? '')), 0, 300));
        $badge = trim((string)($post['inbox_badge_override'] ?? ''));
        if ($badge !== '' && !preg_match('/^\d{1,3}\+?$/', $badge)) $badge = '';
        Settings::set('admin_inbox_badge_override', $badge);
        $main = (int)($post['main_profile_id'] ?? 0);
        Settings::set('admin_main_profile_id', $main > 0 ? (string)$main : '');
    }

    public static function stats(int $wid): array {
        $pdo = Database::pdo();
        $one = function (string $sql, array $a = []) use ($pdo): int {
            try { $st = $pdo->prepare($sql); $st->execute($a); return (int)$st->fetchColumn(); }
            catch (Throwable) { return 0; }
        };
        $uploads = 0; $uploadBytes = 0;
        $dir = APP_ROOT . '/storage/uploads';
        if (is_dir($dir)) foreach (glob($dir . '/*') ?: [] as $f) {
            if (is_file($f)) { $uploads++; $uploadBytes += (int)filesize($f); }
        }
        return [
            'profiles' => $one('SELECT COUNT(*) FROM profiles WHERE workspace_id=?', [$wid]),
            'boards' => $one('SELECT COUNT(*) FROM analytics_boards WHERE workspace_id=? AND deleted_at IS NULL', [$wid]),
            'users' => $one('SELECT COUNT(*) FROM workspace_members WHERE workspace_id=?', [$wid]),
            'keys_active' => $one("SELECT COUNT(*) FROM access_keys WHERE workspace_id=? AND status='active'", [$wid]),
            'keys_revoked' => $one("SELECT COUNT(*) FROM access_keys WHERE workspace_id=? AND status='revoked'", [$wid]),
            'pool_active' => $one("SELECT COUNT(*) FROM feed_pool WHERE workspace_id=? AND status='active'", [$wid]),
            'inbox_unread' => $one('SELECT COALESCE(SUM(unread),0) FROM inbox_chats WHERE workspace_id=?', [$wid]),
            'jobs_running' => $one("SELECT COUNT(*) FROM fetch_jobs WHERE workspace_id=? AND status IN ('queued','running')", [$wid]),
            'jobs_failed' => $one("SELECT COUNT(*) FROM fetch_jobs WHERE workspace_id=? AND status='failed'", [$wid]),
            'uploads' => $uploads, 'upload_bytes' => $uploadBytes,
            'db_bytes' => is_file(DB_PATH) ? (int)filesize(DB_PATH) : 0,
        ];
    }

    public static function profiles(int $wid, string $q = ''): array {
        $rows = FeedService::allProfiles($wid);
        if ($q !== '') {
            $rows = array_values(array_filter($rows, fn($p) =>
                stripos((string)$p['username'], $q) !== false
                || stripos((string)($p['display_name'] ?? ''), $q) !== false));
        }
        return $rows;
    }

    public static function users(int $wid): array {
        $st = Database::pdo()->prepare(
            'SELECT u.id, u.display_name, u.email, m.role, m.created_at,
                (SELECT COUNT(*) FROM access_keys k WHERE k.user_id=u.id AND k.workspace_id=m.workspace_id AND k.status=\'active\') AS keys_active,
                (SELECT MAX(k.last_used_at) FROM access_keys k WHERE k.user_id=u.id AND k.workspace_id=m.workspace_id) AS last_used_at,
                (SELECT COUNT(*) FROM remember_tokens r WHERE r.user_id=u.id AND r.workspace_id=m.workspace_id) AS sessions
             FROM workspace_members m JOIN users u ON u.id=m.user_id
             WHERE m.workspace_id=? ORDER BY m.id ASC');
        try { $st->execute([$wid]); return $st->fetchAll(); }
        catch (Throwable) { return []; }
    }

    public static function jobs(int $wid, int $limit = 20): array {
        if (!Database::tableExists('fetch_jobs')) return [];
        $st = Database::pdo()->prepare(
            'SELECT * FROM fetch_jobs WHERE workspace_id=? ORDER BY id DESC LIMIT ?');
        $st->execute([$wid, $limit]);
        return $st->fetchAll();
    }

    public static function inboxChats(int $wid): array {
        if (!Database::tableExists('inbox_chats')) return [];
        $st = Database::pdo()->prepare(
            'SELECT id, name, preview, unread, row_kind, pinned, muted, updated_at
             FROM inbox_chats WHERE workspace_id=? ORDER BY sort ASC, id ASC');
        $st->execute([$wid]);
        return $st->fetchAll();
    }

    // ---- Admin email/password login (Inbox search icon) ----
    // Password kabhi plain save/show nahi hota — sirf password_hash.
    public static function adminLoginConfigured(): bool {
        if (self::envAdminConfigured()) return true;
        return self::text('admin_login_email') !== ''
            && Settings::get('admin_admin_login_password_hash') !== ''
            && (int)self::text('admin_login_user_id') > 0;
    }
    public static function setAdminCredentials(int $wid, int $uid, string $email, string $password, string $confirm): ?string {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return 'Valid admin email likhein.';
        if (strlen($password) < 8) return 'Admin password kam se kam 8 characters ka rakhein.';
        if ($password !== $confirm) return 'Password aur confirm password match nahi kar rahe.';
        Settings::set('admin_admin_login_email', strtolower($email));
        Settings::set('admin_admin_login_password_hash', password_hash($password, PASSWORD_DEFAULT));
        Settings::set('admin_admin_login_user_id', (string)$uid);
        Settings::set('admin_admin_login_workspace_id', (string)$wid);
        return null;
    }
    public static function clearAdminCredentials(): void {
        foreach (['admin_admin_login_email', 'admin_admin_login_password_hash',
                  'admin_admin_login_user_id', 'admin_admin_login_workspace_id'] as $k) {
            Settings::delete($k);
        }
    }
    /** @return array{uid:int,wid:int}|null */
    public static function verifyAdminLogin(string $email, string $password): ?array {
        $env = self::verifyEnvAdmin($email, $password);
        if ($env !== null) return $env;
        if (!self::adminLoginConfigured()) return null;
        if (strtolower(trim($email)) !== strtolower(self::text('admin_login_email'))) return null;
        if (!password_verify($password, Settings::get('admin_admin_login_password_hash'))) return null;
        $uid = (int)self::text('admin_login_user_id');
        $wid = (int)self::text('admin_login_workspace_id');
        // User ab bhi owner/admin hai tab hi login milega.
        $st = Database::pdo()->prepare(
            'SELECT role FROM workspace_members WHERE workspace_id=? AND user_id=?');
        $st->execute([$wid, $uid]);
        if (!in_array($st->fetchColumn(), ['owner', 'admin'], true)) return null;
        return ['uid' => $uid, 'wid' => $wid];
    }

    // ---- fix321: env admin credentials + workspaces + analytics ----
    // Env route (koi hardcode nahi): ADMIN_EMAIL_HASH = sha256(lowercase
    // email), ADMIN_PASSWORD_HASH = password_hash() output. Dono set hon
    // to env login kaam karta hai; warna Control Centre wala system.
    public static function envAdminConfigured(): bool {
        return (string)getenv('ADMIN_EMAIL_HASH') !== ''
            && (string)getenv('ADMIN_PASSWORD_HASH') !== '';
    }
    private static function verifyEnvAdmin(string $email, string $password): ?array {
        if (!self::envAdminConfigured()) return null;
        if (!hash_equals(strtolower((string)getenv('ADMIN_EMAIL_HASH')),
                hash('sha256', strtolower(trim($email))))) return null;
        if (!password_verify($password, (string)getenv('ADMIN_PASSWORD_HASH'))) return null;
        $row = Database::pdo()->query(
            "SELECT workspace_id, user_id FROM workspace_members
             WHERE role IN ('owner','admin') ORDER BY id ASC LIMIT 1")->fetch();
        return $row ? ['uid'=>(int)$row['user_id'],'wid'=>(int)$row['workspace_id']] : null;
    }
    public static function workspaces(): array {
        try {
            $rows = Database::pdo()->query(
                "SELECT w.id,w.name,w.slug,w.created_at,
                  (SELECT COUNT(*) FROM workspace_members m WHERE m.workspace_id=w.id) members,
                  (SELECT COUNT(*) FROM profiles p WHERE p.workspace_id=w.id) profiles,
                  (SELECT COUNT(*) FROM analytics_boards b WHERE b.workspace_id=w.id AND b.deleted_at IS NULL) boards,
                  (SELECT COUNT(*) FROM access_keys k WHERE k.workspace_id=w.id AND k.status='active') keys_active
                 FROM workspaces w ORDER BY w.id ASC")->fetchAll();
        } catch (Throwable) { return []; }
        foreach ($rows as &$r) $r['disabled'] = Settings::get('admin_ws_disabled_' . (int)$r['id']) === '1';
        return $rows;
    }
    public static function workspaceDisabled(int $wid): bool {
        return Settings::get('admin_ws_disabled_' . $wid) === '1';
    }
    public static function setWorkspaceDisabled(int $wid, bool $off): void {
        if ($off) Settings::set('admin_ws_disabled_' . $wid, '1');
        else Settings::delete('admin_ws_disabled_' . $wid);
    }
    public static function deleteWorkspace(int $wid): void {
        Database::pdo()->prepare('DELETE FROM workspaces WHERE id=?')->execute([$wid]);
        Settings::delete('admin_ws_disabled_' . $wid);
    }
    public static function analyticsOverview(int $wid): array {
        $one=function(string $sql)use($wid):int{try{$st=Database::pdo()->prepare($sql);$st->execute([$wid]);return (int)$st->fetchColumn();}catch(Throwable){return 0;}};
        return [
          'views'=>$one('SELECT COALESCE(SUM(m.views),0) FROM board_metrics m JOIN analytics_boards b ON b.id=m.board_id WHERE b.workspace_id=? AND b.deleted_at IS NULL'),
          'likes'=>$one('SELECT COALESCE(SUM(m.likes),0) FROM board_metrics m JOIN analytics_boards b ON b.id=m.board_id WHERE b.workspace_id=? AND b.deleted_at IS NULL'),
          'comments'=>$one('SELECT COALESCE(SUM(m.comments),0) FROM board_metrics m JOIN analytics_boards b ON b.id=m.board_id WHERE b.workspace_id=? AND b.deleted_at IS NULL'),
          'shares'=>$one('SELECT COALESCE(SUM(m.shares),0) FROM board_metrics m JOIN analytics_boards b ON b.id=m.board_id WHERE b.workspace_id=? AND b.deleted_at IS NULL'),
          'published'=>$one("SELECT COUNT(*) FROM analytics_boards WHERE workspace_id=? AND deleted_at IS NULL AND status='published'"),
          'draft'=>$one("SELECT COUNT(*) FROM analytics_boards WHERE workspace_id=? AND deleted_at IS NULL AND status='draft'"),
        ];
    }
}
