<?php
declare(strict_types=1);
// Insight Studio — automatic backup + boot restore (Step 3, Phase A).
//
// PROBLEM: on Render Free the whole container disk is ephemeral — every
// deploy AND every restart/sleep wipes storage/app.sqlite (boards, keys,
// settings) AND storage/uploads/ (thumbnails, videos). Proven live
// 2026-12-05: a key created 04:07 PKT stopped working at 10:49 PKT with
// NO deploy in between — a plain restart wiped the database.
//
// SOLUTION: the database + uploads are backed up as a snapshot to a
// PRIVATE git repository (GitHub) after every write, and restored
// automatically on boot when the local database is missing/empty.
//
// HOW IT WORKS
// - After every write (board create/update/delete, key create/revoke/
//   delete, settings save) the model layer calls Backup::requestBackup(),
//   which spawns `php bin/backup.php` in the background — the request
//   never waits for it. The backup is a FULL snapshot every time, so a
//   missed/interrupted backup is healed by the next one.
// - bin/backup.php: takes a lock, snapshots the DB with VACUUM INTO
//   (a consistent copy even while the app serves), mirrors
//   storage/uploads/ into the repo clone, writes backup.json metadata,
//   commits only when something changed, and pushes (pull --rebase +
//   retry on conflict). Failures are logged, never fatal.
// - bin/restore.php (called by docker-entrypoint.sh BEFORE migrate):
//   if the local DB is missing/empty/unreadable AND a backup is
//   configured, clones the backup repo and copies the snapshot +
//   uploads back into storage/. fix238: a merely-migrated FRESH DB
//   (usable tables, but zero active keys / profiles / boards) is
//   also restored over — otherwise one failed first restore made
//   every later boot skip the backup and the old access key stayed
//   invalid forever. A local DB with real data is left alone.
// - The repo contains ONLY app.sqlite + uploads/ + backup.json. It
//   NEVER contains .env, credentials, or the app code. The database
//   holds access-key SHA-256 hashes (never plaintext keys), and the
//   repo must stay PRIVATE — see docs/backup.md.
//
// SETUP (user step, once — see docs/backup.md): create a PRIVATE GitHub
// repo, create a fine-grained personal access token with Contents
// read+write on that repo only, and set BACKUP_REPO_URL +
// BACKUP_TOKEN as Render environment variables. Without them the app
// works exactly as before and the Admin Panel says backup is not
// configured — nothing crashes, nothing is lost that wasn't already.
final class Backup {
    private const BRANCH = 'main';
    private const PUSH_TIMEOUT_S = 90;
    private const PUSH_ATTEMPTS = 3;
    // fix256: clone gets its own, longer budget. The old code applied
    // the 90s push timeout to EVERY git command, including the boot
    // restore clone of the FULL backup history (a new binary sqlite +
    // uploads snapshot per backup commit, so the repo only grows).
    // fix68 already measured that clone at ~90s / ~140 MB on
    // 2026-12-09; once it crossed 90s every deploy's restore was
    // killed by `timeout`, printed "FAIL: Could not reach the backup
    // repository", and the app booted on a fresh empty DB — Home/
    // Friends empty, own profile gone, Profile tap on the fetch
    // form, exactly as if no fix had ever shipped. Restore/backup
    // only ever need the LATEST snapshot, so clones are now shallow
    // (--depth 1: tree only, no history) with a 300s budget.
    private const CLONE_TIMEOUT_S = 300;
    // fix256: how far back the restore may walk when the latest
    // snapshot is empty-ish (see runRestore history fallback).
    private const HISTORY_FALLBACK_COMMITS = 100;

    // ---- configuration -------------------------------------------------
    // Read live from the environment (envv) — not from constants — so
    // the values can change between runs (tests set them per-case) and
    // so a rotated token takes effect without a code change. Render
    // env vars, $_SERVER and .env are all honoured by envv().

    public static function isConfigured(): bool {
        return self::configError() === null;
    }

    /** Human reason when not configured (null = configured). */
    public static function configError(): ?string {
        $url = trim(self::repoUrl());
        if ($url === '') return 'BACKUP_REPO_URL is not set.';
        if (!str_starts_with($url, 'https://') && !str_starts_with($url, 'file://')) {
            return 'BACKUP_REPO_URL must be an https:// URL (or file:// for local tests).';
        }
        if (str_starts_with($url, 'https://') && trim(self::token()) === '') {
            return 'BACKUP_TOKEN is not set.';
        }
        return null;
    }

    public static function repoUrl(): string {
        return trim(envv('BACKUP_REPO_URL', ''));
    }

    /** The token — read live, never stored, never logged, never printed. */
    private static function token(): string {
        return trim(envv('BACKUP_TOKEN', ''));
    }

    /** Host of the backup repo (never the token) — for display only. */
    public static function repoHost(): string {
        $host = parse_url(self::repoUrl(), PHP_URL_HOST);
        return is_string($host) && $host !== '' ? $host : 'local file';
    }

    // ---- paths ----------------------------------------------------------
    // The backup working directory (repo clone, lock, credentials, marker,
    // log, temp files) lives next to the database file: in production
    // that is storage/; in tests it is the test temp dir (BACKUP_WORK_DIR
    // overrides when set). The uploads directory is likewise overridable
    // (BACKUP_UPLOADS_DIR) so tests never touch the real uploads.

    /** Working directory for backup state (repo clone, lock, log, marker). */
    public static function workDir(): string {
        $d = trim(envv('BACKUP_WORK_DIR', ''));
        if ($d !== '') return $d;
        return dirname(defined('DB_PATH') ? DB_PATH : (APP_ROOT . '/storage/app.sqlite'));
    }

    /** Directory holding the thumbnails/videos to back up. */
    public static function uploadsDir(): string {
        $d = trim(envv('BACKUP_UPLOADS_DIR', ''));
        if ($d !== '') return $d;
        return APP_ROOT . '/storage/uploads';
    }

    /**
     * fix256: warmed video files (Home set + own top-10) ARE backed
     * up now, bounded. Before, only uploads/ were snapshotted, so
     * every deploy wiped storage/profile-videos/ and the first open
     * showed posters/data with unplayable videos while the warm-up
     * re-downloaded 20 files sequentially (5-10 min; expired CDN
     * play_urls do not play either). The user's lock: deploy must
     * never remove loaded videos — first open populated AND
     * playable. Bounds keep the repo sane: per-file and total caps,
     * newest first; unchanged files are not re-pushed by git.
     */
    public static function videosDir(): string {
        $d = trim(envv('BACKUP_VIDEOS_DIR', ''));
        if ($d !== '') return $d;
        return APP_ROOT . '/storage/profile-videos';
    }

    private const VIDEO_FILE_CAP_BYTES = 31457280;   // 30 MB per file
    private const VIDEO_TOTAL_CAP_BYTES = 157286400; // 150 MB total

    public static function repoDir(): string {
        return self::workDir() . '/.backup-repo';
    }

    private static function lockPath(): string {
        return self::workDir() . '/.backup.lock';
    }

    private static function pendingPath(): string {
        return self::workDir() . '/.backup-pending';
    }

    private static function credPath(): string {
        return self::workDir() . '/.backup-credentials';
    }

    private static function markerPath(): string {
        return self::workDir() . '/.backup-last.json';
    }

    /**
     * fix256: written when a configured boot restore FAILS (clone
     * unreachable / no usable snapshot). While it exists and the local
     * DB is still an empty shell, runBackup refuses to push — the
     * reproduced data-loss path was: restore fails on deploy -> fresh
     * empty DB -> owner-key/pool writes fire requestBackup -> the
     * near-empty DB overwrites the good backup in the repo. Cleared
     * by a successful restore, or when local data is present so no
     * restore was needed.
     */
    private static function restoreFailedPath(): string {
        return self::workDir() . '/.restore-failed.json';
    }

    private static function markRestoreFailed(string $message): void {
        try {
            $dir = self::workDir();
            if (!is_dir($dir)) mkdir($dir, 0775, true);
            file_put_contents(self::restoreFailedPath(),
                json_encode(['at' => gmdate('c'), 'message' => $message], JSON_PRETTY_PRINT) . "\n");
        } catch (Throwable) { /* marker is protective, never fatal */ }
    }

    private static function clearRestoreFailed(): void {
        @unlink(self::restoreFailedPath());
    }

    private static function logPath(): string {
        return self::workDir() . '/backup.log';
    }

    private static function tmpDir(): string {
        return self::workDir() . '/.backup-tmp';
    }

    // ---- status ----------------------------------------------------------

    /** Local database usable? File exists, non-empty, opens, has the boards table. */
    public static function isLocalDbUsable(?string $path = null): bool {
        $path = $path ?? (defined('DB_PATH') ? DB_PATH : '');
        if ($path === '' || !is_file($path) || filesize($path) === 0) return false;
        try {
            $pdo = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $n = (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='analytics_boards'")->fetchColumn();
            return $n === 1;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * fix238: distinguish a fresh migrated DB from real local data.
     * Counts only; never reads key hashes or profile contents.
     */
    public static function dbState(?string $path = null): array {
        $path = $path ?? (defined('DB_PATH') ? DB_PATH : '');
        $state = ['usable' => false, 'active_keys' => 0, 'profiles' => 0, 'boards' => 0, 'empty' => false];
        if ($path === '' || !self::isLocalDbUsable($path)) return $state;
        try {
            $pdo = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $has = static function (string $table) use ($pdo): bool {
                $st = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name=?");
                $st->execute([$table]);
                return (int)$st->fetchColumn() === 1;
            };
            $state['usable'] = true;
            if ($has('access_keys')) {
                $state['active_keys'] = (int)$pdo->query("SELECT COUNT(*) FROM access_keys WHERE status='active'")->fetchColumn();
            }
            if ($has('profiles')) {
                $state['profiles'] = (int)$pdo->query('SELECT COUNT(*) FROM profiles')->fetchColumn();
            }
            if ($has('analytics_boards')) {
                $cols = [];
                foreach ($pdo->query('PRAGMA table_info(analytics_boards)')->fetchAll(PDO::FETCH_ASSOC) as $r) $cols[] = $r['name'];
                $where = in_array('deleted_at', $cols, true) ? ' WHERE deleted_at IS NULL' : '';
                $state['boards'] = (int)$pdo->query('SELECT COUNT(*) FROM analytics_boards' . $where)->fetchColumn();
            }
            $state['empty'] = $state['active_keys'] === 0 && $state['profiles'] === 0 && $state['boards'] === 0;
            return $state;
        } catch (Throwable) {
            return $state;
        }
    }

    public static function localCounts(): array {
        $boards = 0; $keys = 0; $profiles = 0;
        try {
            $pdo = Database::pdo();
            $boards = (int)$pdo->query('SELECT COUNT(*) FROM analytics_boards WHERE deleted_at IS NULL')->fetchColumn();
            $keys = (int)$pdo->query("SELECT COUNT(*) FROM access_keys WHERE status='active'")->fetchColumn();
            // fix256: profiles join the counts so backup.json can prove
            // a snapshot carries the fetched profiles, and the
            // anti-clobber guard can compare like with like.
            $profiles = (int)$pdo->query('SELECT COUNT(*) FROM profiles')->fetchColumn();
        } catch (Throwable) {
            // Unusable DB — counts stay 0; the caller reports usability separately.
        }
        $files = 0; $bytes = 0;
        $up = self::uploadsDir();
        if (is_dir($up)) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($up, FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->isFile()) { $files++; $bytes += $f->getSize(); }
        }
        return ['boards' => $boards, 'keys' => $keys, 'profiles' => $profiles, 'uploads' => $files, 'upload_bytes' => $bytes];
    }

    /** Last successful backup, from the marker written after each push (null = none yet). */
    public static function lastBackup(): ?array {
        $p = self::markerPath();
        if (!is_file($p)) return null;
        $d = json_decode((string)file_get_contents($p), true);
        return is_array($d) ? $d : null;
    }

    public static function status(): array {
        $last = self::lastBackup();
        return [
            'configured' => self::isConfigured(),
            'config_error' => self::configError(),
            'repo_host' => self::repoHost(),
            'local_db_usable' => self::isLocalDbUsable(),
            'local_db_empty' => self::dbState()['empty'],
            'repo_present' => is_dir(self::repoDir() . '/.git'),
            'restore_failed' => is_file(self::restoreFailedPath()),
            'last_backup' => $last,
            'local' => self::localCounts(),
        ];
    }

    // ---- triggers ----------------------------------------------------------

    /** Fire-and-forget: spawn a background backup. No-op when unconfigured. Never throws. */
    public static function requestBackup(): void {
        if (!self::isConfigured()) return;
        // fix265: save ke waqt backup busy ho to request skip na ho —
        // pending marker running backup ko finish par dobara chalata hai,
        // warna pehla Save backup mein gaya hi nahi aur restore/deploy
        // par purani quantities wapas aa jati theen.
        try { @mkdir(self::workDir(), 0775, true); @touch(self::pendingPath()); } catch (Throwable) {}
        // BACKUP_SYNC=1 (tests only): run inline instead of spawning, so
        // the caller can assert on the result deterministically.
        if (trim(envv('BACKUP_SYNC', '')) !== '') {
            try { self::runBackup(); } catch (Throwable) { /* best-effort */ }
            return;
        }
        try {
            $php = PHP_BINARY !== '' ? PHP_BINARY : 'php';
            $cmd = 'cd ' . escapeshellarg(APP_ROOT)
                . ' && nohup ' . escapeshellarg($php) . ' ' . escapeshellarg(APP_ROOT . '/bin/backup.php')
                . ' >/dev/null 2>&1 &';
            @exec($cmd);
        } catch (Throwable) {
            // Backup is best-effort: a failed spawn must never break a save.
        }
    }

    // ---- synchronous backup -------------------------------------------------

    /** Full backup run. Returns ['ok'=>bool,'message'=>string,'committed'=>bool,...]. Never throws. */
    public static function runBackup(): array {
        $result = self::runBackupOnce();
        // fix265: run ke dauran naya Save aaya ho (pending marker) to
        // ek aur run — latest saved data hi backup mein jaye.
        for ($i = 0; $i < 3 && ($result['ok'] ?? false) && is_file(self::pendingPath()); $i++) {
            $result = self::runBackupOnce();
        }
        return $result;
    }

    private static function runBackupOnce(): array {
        if (!self::isConfigured()) {
            return ['ok' => false, 'message' => 'Backup is not configured: ' . (self::configError() ?? ''), 'committed' => false];
        }
        $lock = self::takeLock();
        if ($lock === null) {
            return ['ok' => true, 'message' => 'A backup is already running — skipped.', 'committed' => false];
        }
        @unlink(self::pendingPath()); // fix265 snapshot is ke baad ka hai
        try {
            if (!self::isLocalDbUsable()) {
                return ['ok' => false, 'message' => 'Local database is missing or unreadable — nothing to back up.', 'committed' => false];
            }
            $counts = self::localCounts();
            // fix256 anti-clobber (1/2): boot restore failed and the
            // local DB is still an empty shell — never push it over
            // the backup repo. The good snapshot stays untouched
            // until a restore succeeds or real data exists locally.
            if (is_file(self::restoreFailedPath()) && $counts['boards'] === 0 && $counts['profiles'] === 0) {
                self::log('backup: refused — restore failed at boot and local DB is empty; good backup preserved.');
                return ['ok' => false, 'message' => 'Backup refused: the boot restore failed and the local database is empty — pushing now would overwrite the good backup. Restore first.', 'committed' => false];
            }
            $repo = self::ensureRepo();
            if (!$repo['ok']) return $repo + ['committed' => false];
            // fix256 anti-clobber (2/2): compare against the snapshot
            // already in the repo before touching it. A local DB that
            // lost every board/profile/key the backup still holds is
            // a failed-restore shell, not a legit edit — refuse.
            $prevPath = self::repoDir() . '/backup.json';
            $prev = [];
            if (is_file($prevPath)) $prev = json_decode((string)file_get_contents($prevPath), true) ?: [];
            $prevBoards = (int)($prev['boards'] ?? 0);
            $prevProfiles = (int)($prev['profiles'] ?? 0);
            $prevKeys = (int)($prev['keys'] ?? 0);
            if (($prevBoards > 0 && $counts['boards'] === 0)
                || ($prevProfiles > 0 && $counts['profiles'] === 0)
                || ($prevKeys > 0 && $counts['keys'] === 0)) {
                self::log("backup: refused — local boards/profiles/keys {$counts['boards']}/{$counts['profiles']}/{$counts['keys']}"
                    . " would overwrite backup {$prevBoards}/{$prevProfiles}/{$prevKeys}.");
                return ['ok' => false, 'message' => 'Backup refused: the local database is empty where the existing backup still holds data — pushing would destroy it. Restore first.', 'committed' => false];
            }
            // 1. Consistent DB snapshot (VACUUM INTO, not a raw file copy —
            //    a raw copy taken mid-write can be corrupt).
            $snap = self::snapshotDb();
            if ($snap === null) {
                return ['ok' => false, 'message' => 'Could not snapshot the database.', 'committed' => false];
            }
            copy($snap, self::repoDir() . '/app.sqlite');
            // 2. Mirror uploads into the repo.
            $up = self::syncUploads(self::repoDir() . '/uploads');
            // 2b. fix256: mirror warmed video files (bounded) so the
            // first open after a deploy is playable, not minutes of
            // warm-up. Partial warm-up must not delete the repo's
            // fuller set: mirror only when local holds at least as
            // many videos as the previous snapshot (weekly rotation
            // is same-count), otherwise keep the repo copy as-is.
            $prevVideos = (int)($prev['videos'] ?? 0);
            $localVideos = self::videoCounts(self::videosDir());
            if ($prevVideos === 0 || $localVideos['files'] >= $prevVideos) {
                $vid = self::syncVideos(self::repoDir() . '/profile-videos', self::videosDir());
                self::writeVideoManifest();
            } else {
                $vid = ['files' => $prevVideos, 'bytes' => (int)($prev['video_bytes'] ?? 0)];
                self::log("backup: kept repo videos ({$prevVideos}) — local warm-up partial ({$localVideos['files']}).");
            }
            // 3. Metadata — compare DATA (no timestamps) against the last
            //    committed backup.json. Timestamps alone must never cause
            //    a commit: backed_up_at has second resolution, so two
            //    backups a second apart would otherwise commit every
            //    time even with zero data change.
            $data = [
                'boards' => $counts['boards'],
                'keys' => $counts['keys'],
                'profiles' => $counts['profiles'],
                'uploads' => $up['files'],
                'upload_bytes' => $up['bytes'],
                'videos' => $vid['files'],
                'video_bytes' => $vid['bytes'],
                'videos_manifest_sha256' => is_file(self::repoDir() . '/profile-videos-manifest.json')
                    ? hash_file('sha256', self::repoDir() . '/profile-videos-manifest.json') : '',
                'db_sha256' => hash_file('sha256', $snap),
                'app_head' => self::appHead(),
            ];
            $same = true;
            foreach ($data as $k => $v) { if (($prev[$k] ?? null) !== $v) { $same = false; break; } }
            if ($same) {
                // Nothing changed — keep the previous backup.json (and its
                // backed_up_at) untouched; only refresh the marker. Drop
                // the uncommitted snapshot copy so the working tree stays
                // clean (a stale VACUUM output must never block a later
                // pull --rebase).
                self::git(['checkout', '--', 'app.sqlite'], self::repoDir());
                $marker = $prev + ['pushed_at' => $prev['pushed_at'] ?? gmdate('c'), 'commit' => self::headCommit(), 'committed' => false];
                self::writeMarker($marker);
                self::log('backup: nothing new to back up.');
                return ['ok' => true, 'message' => 'Backup is already up to date.', 'committed' => false] + $marker;
            }
            $meta = ['backed_up_at' => gmdate('c'), 'app' => 'insight-studio'] + $data;
            file_put_contents($prevPath, json_encode($meta, JSON_PRETTY_PRINT) . "\n");
            // 4. Commit only when something changed.
            self::git(['add', '-A'], self::repoDir());
            $diff = self::git(['diff', '--cached', '--quiet'], self::repoDir());
            if ($diff['code'] === 0) {
                self::writeMarker($meta + ['pushed_at' => gmdate('c'), 'commit' => self::headCommit(), 'committed' => false]);
                self::log('backup: nothing new to back up.');
                return ['ok' => true, 'message' => 'Backup is already up to date.', 'committed' => false] + $meta;
            }
            $msg = 'Backup ' . gmdate('Y-m-d H:i:s') . ' UTC (' . $counts['boards'] . ' boards, ' . $up['files'] . ' uploads)';
            $commit = self::git(['-c', 'user.name=Insight Studio Backup', '-c', 'user.email=backup@insight-studio.local',
                'commit', '-m', $msg], self::repoDir());
            if ($commit['code'] !== 0) {
                return ['ok' => false, 'message' => 'Backup commit failed: ' . self::shortErr($commit['out']), 'committed' => false];
            }
            // 5. Push, with pull --rebase + retry on conflict.
            $pushed = false; $lastErr = '';
            for ($i = 0; $i < self::PUSH_ATTEMPTS; $i++) {
                $push = self::git(['push', '-u', 'origin', self::BRANCH], self::repoDir());
                if ($push['code'] === 0) { $pushed = true; break; }
                $lastErr = self::shortErr($push['out']);
                self::git(['pull', '--rebase', 'origin', self::BRANCH], self::repoDir(), self::CLONE_TIMEOUT_S);
            }
            if (!$pushed) {
                return ['ok' => false, 'message' => 'Backup push failed: ' . $lastErr, 'committed' => true];
            }
            $meta['commit'] = self::headCommit();
            $meta['pushed_at'] = gmdate('c');
            self::writeMarker($meta + ['committed' => true]);
            self::log('backup: pushed ' . ($meta['commit'] ?? '?') . ' (' . $counts['boards'] . ' boards, ' . $up['files'] . ' uploads).');
            return ['ok' => true, 'message' => 'Backup saved.', 'committed' => true] + $meta;
        } catch (Throwable $e) {
            self::log('backup: FAILED: ' . $e->getMessage());
            return ['ok' => false, 'message' => 'Backup failed: ' . $e->getMessage(), 'committed' => false];
        } finally {
            self::releaseLock($lock);
        }
    }

    // ---- synchronous restore -------------------------------------------------

    /**
     * Restore the backup snapshot into storage/. With $force=false (boot)
     * it runs when the local DB is missing/unreadable OR fresh-empty
     * (fix238: migrated tables but no active key/profile/board — the
     * state left behind when a first restore failed and migrate then
     * created a usable shell; skipping restore there stranded the old
     * access key). Usable local data with real rows is authoritative.
     * With $force=true (Admin button) it replaces local data with the
     * backup (confirmed by the admin).
     * Returns ['ok'=>bool,'message'=>string,'restored'=>bool,...]. Never throws.
     */
    public static function runRestore(bool $force = false): array {
        if (!self::isConfigured()) {
            return ['ok' => false, 'message' => 'Backup is not configured: ' . (self::configError() ?? ''), 'restored' => false];
        }
        $localState = self::dbState();
        $localEmpty = $localState['usable'] && $localState['empty'];
        if ($localState['usable'] && !$localEmpty && !$force) {
            self::clearRestoreFailed();
            return ['ok' => true, 'message' => 'Local database is already present — nothing to restore.', 'restored' => false];
        }
        $lock = self::takeLock();
        if ($lock === null) {
            return ['ok' => false, 'message' => 'A backup is running right now — try the restore again in a few seconds.', 'restored' => false];
        }
        $tmp = self::workDir() . '/.restore-tmp-' . bin2hex(random_bytes(4));
        // fix68 (2026-12-09) — keep the clone as .backup-repo when the
        // restore succeeds: the boot restore already paid for a FULL
        // git clone of the backup repo (~139 MB peak, ~90 s for a
        // ~140 MB working tree), and the old code deleted it — so the
        // FIRST backup after boot cloned the whole repo AGAIN,
        // concurrent with Apache + the warm-up/fetch workers, which
        // OOM-crash-looped the 512 MB container 6x after deploy #48
        // (12:09–12:27). Keeping the clone means that first backup is
        // a cheap `git fetch` instead of a second full clone.
        $keepTmp = false;
        try {
            // fix256: shallow clone (latest snapshot tree only) with
            // the long clone budget + one retry — the full-history
            // clone under the 90s push timeout is what silently
            // emptied Home/Friends/Profile on every deploy.
            $clone = self::cloneShallow($tmp);
            if ($clone['code'] !== 0 || !is_dir($tmp . '/.git')) {
                $msg = 'Could not reach the backup repository: ' . self::shortErr($clone['out']);
                if (!$force) self::markRestoreFailed($msg);
                return ['ok' => false, 'message' => $msg, 'restored' => false];
            }
            // Point the checkout at origin/main explicitly: the remote HEAD
            // may name another branch (e.g. master on a fresh bare repo),
            // in which case a plain clone checks out nothing.
            $co = self::git(['checkout', '-q', '-B', self::BRANCH, 'origin/' . self::BRANCH], $tmp);
            if ($co['code'] !== 0 || !self::isLocalDbUsable($tmp . '/app.sqlite')) {
                $msg = 'The backup repository has no usable database to restore.';
                if (!$force) self::markRestoreFailed($msg);
                return ['ok' => false, 'message' => $msg, 'restored' => false];
            }
            // fix256 history fallback: if the LATEST snapshot is an
            // empty shell (no profiles, no boards — the state a
            // failed-restore boot used to push over the good backup),
            // walk the repo history back to the newest snapshot that
            // still carries real data and restore THAT. Data is never
            // fabricated; it is the user's own earlier backup.
            $snapState = self::dbState($tmp . '/app.sqlite');
            if ($snapState['profiles'] === 0 && $snapState['boards'] === 0) {
                $recovered = self::checkoutRichestSnapshot($tmp);
                if ($recovered) {
                    self::log('restore: latest snapshot was empty — recovered an earlier snapshot from backup history.');
                }
            }
            // fix238: over a fresh-empty local shell, only a backup that
            // actually carries an active access key may replace it. An
            // empty/keyless backup must not erase the local shell and
            // loop the same broken state on every boot.
            if (!$force && $localEmpty && self::dbState($tmp . '/app.sqlite')['active_keys'] === 0) {
                return ['ok' => true, 'message' => 'Local database is empty and the backup has no active access key — nothing restored.', 'restored' => false];
            }
            $meta = [];
            if (is_file($tmp . '/backup.json')) {
                $meta = json_decode((string)file_get_contents($tmp . '/backup.json'), true) ?: [];
            }
            // Atomic-ish DB replace: write temp, then rename over the live file.
            $dest = (defined('DB_PATH') ? DB_PATH : self::workDir() . '/app.sqlite');
            $dir = dirname($dest);
            if (!is_dir($dir)) mkdir($dir, 0775, true);
            copy($tmp . '/app.sqlite', $dest . '.tmp');
            rename($dest . '.tmp', $dest);
            @chmod($dest, 0664);
            // Uploads: make local exactly the backup (orphans deleted).
            if (is_dir($tmp . '/uploads')) {
                self::syncUploads(self::uploadsDir(), $tmp . '/uploads');
            }
            // fix256: warmed video files back too — first open after
            // deploy plays instantly; warm-up only fills gaps.
            $videosVerified = true;
            if (is_dir($tmp . '/profile-videos')) {
                self::syncVideos(self::videosDir(), $tmp . '/profile-videos');
                $videosVerified = self::verifyVideoManifest($tmp);
                if (!$videosVerified) {
                    self::log('restore: video files restored but manifest verification FAILED — warm-up will re-download gaps.');
                }
            }
            Database::reset();
            // fix68 — keep this clone as .backup-repo (see above) so
            // the first post-boot backup reuses it (fetch, not clone).
            // Only when no repo clone is already there; the rename is
            // same-filesystem (both live in workDir()).
            $repoDir = self::repoDir();
            if (!is_dir($repoDir . '/.git') && @rename($tmp, $repoDir)) {
                $keepTmp = true;
            }
            self::clearRestoreFailed();
            self::log('restore: restored backup'
                . (isset($meta['backed_up_at']) ? ' from ' . $meta['backed_up_at'] : '')
                . ' (' . ($meta['boards'] ?? '?') . ' boards).');
            return ['ok' => true, 'message' => 'Backup restored.', 'restored' => true,
                'boards' => $meta['boards'] ?? null, 'backed_up_at' => $meta['backed_up_at'] ?? null,
                'videos_verified' => $videosVerified ?? true];
        } catch (Throwable $e) {
            self::log('restore: FAILED: ' . $e->getMessage());
            return ['ok' => false, 'message' => 'Restore failed: ' . $e->getMessage(), 'restored' => false];
        } finally {
            self::releaseLock($lock);
            if (!$keepTmp) self::rmDir($tmp);
        }
    }

    /**
     * fix256: in a shallow restore clone whose tip snapshot is an
     * empty shell, deepen the history (bounded) and check out the
     * newest commit whose snapshot still holds profiles or boards.
     * Returns true when the working tree now holds that snapshot.
     * backup.json counts are the cheap filter; the snapshot DB state
     * is verified before accepting a candidate.
     */
    private static function checkoutRichestSnapshot(string $tmp): bool {
        self::git(['fetch', '--deepen=' . self::HISTORY_FALLBACK_COMMITS, 'origin', self::BRANCH],
            $tmp, self::CLONE_TIMEOUT_S);
        $log = self::git(['log', 'origin/' . self::BRANCH, '--format=%H',
            '-n', (string)self::HISTORY_FALLBACK_COMMITS], $tmp);
        if ($log['code'] !== 0) return false;
        $shas = array_filter(array_map('trim', explode("\n", $log['out'])));
        array_shift($shas); // tip already known empty
        foreach ($shas as $sha) {
            if (!preg_match('/^[a-f0-9]{40}$/', $sha)) continue;
            $show = self::git(['show', $sha . ':backup.json'], $tmp);
            $meta = $show['code'] === 0 ? (json_decode($show['out'], true) ?: []) : [];
            if ((int)($meta['boards'] ?? 0) === 0 && (int)($meta['profiles'] ?? 0) === 0) continue;
            $co = self::git(['checkout', '-q', '-f', $sha], $tmp, self::CLONE_TIMEOUT_S);
            if ($co['code'] !== 0) continue;
            $state = self::dbState($tmp . '/app.sqlite');
            if ($state['usable'] && ($state['profiles'] > 0 || $state['boards'] > 0)) return true;
        }
        // Nothing richer found: return the tree to the tip snapshot.
        self::git(['checkout', '-q', '-f', 'origin/' . self::BRANCH], $tmp, self::CLONE_TIMEOUT_S);
        return false;
    }

    // ---- internals ----------------------------------------------------------

    /** Exclusive non-blocking lock; null when another backup/restore is running. */
    private static function takeLock() {
        $dir = self::workDir();
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $fh = fopen(self::lockPath(), 'c');
        if ($fh === false) return null;
        if (!flock($fh, LOCK_EX | LOCK_NB)) { fclose($fh); return null; }
        return $fh;
    }

    private static function releaseLock($fh): void {
        if ($fh === null) return;
        flock($fh, LOCK_UN);
        fclose($fh);
    }

    /** Write the credential-helper file (0600) from BACKUP_TOKEN. Never logged. */
    private static function ensureCredentials(): void {
        $url = self::repoUrl();
        if (!str_starts_with($url, 'https://')) return;
        $host = parse_url($url, PHP_URL_HOST);
        $token = self::token();
        if (!is_string($host) || $host === '' || $token === '') return;
        file_put_contents(self::credPath(), "https://x-access-token:{$token}@{$host}\n");
        chmod(self::credPath(), 0600);
    }

    /**
     * Run git with safe env + credential helper. Returns
     * ['code'=>int,'out'=>string]. fix256: per-command timeout —
     * clones/fetches that move the snapshot tree get CLONE_TIMEOUT_S,
     * everything else keeps the 90s push budget.
     */
    private static function git(array $args, ?string $cwd = null, ?int $timeoutS = null): array {
        self::ensureCredentials();
        $cmd = ['env', 'HOME=' . self::workDir(), 'GIT_CONFIG_NOSYSTEM=1', 'GIT_TERMINAL_PROMPT=0'];
        if (self::hasTimeout()) $cmd[] = 'timeout';
        if (self::hasTimeout()) $cmd[] = (string)($timeoutS ?? self::PUSH_TIMEOUT_S);
        $cmd[] = 'git';
        $cmd[] = '-c';
        $cmd[] = 'core.quotepath=off';
        if (is_file(self::credPath())) {
            $cmd[] = '-c';
            $cmd[] = 'credential.helper=store --file ' . self::credPath();
        }
        if ($cwd !== null) { $cmd[] = '-C'; $cmd[] = $cwd; }
        foreach ($args as $a) $cmd[] = $a;
        $line = implode(' ', array_map('escapeshellarg', $cmd));
        $out = [];
        $code = 0;
        @exec($line . ' 2>&1', $out, $code);
        return ['code' => (int)$code, 'out' => implode("\n", $out)];
    }

    private static function hasTimeout(): bool {
        static $has = null;
        if ($has === null) $has = trim((string)shell_exec('command -v timeout 2>/dev/null')) !== '';
        return $has;
    }

    /**
     * fix256: shallow-clone the backup repo (latest snapshot tree
     * only, no history) with one retry on transient failure. The
     * full-history clone outgrew the old 90s timeout and silently
     * broke every deploy's restore.
     */
    private static function cloneShallow(string $dest): array {
        $last = ['code' => 1, 'out' => 'unknown error'];
        for ($i = 0; $i < 2; $i++) {
            if (is_dir($dest)) self::rmDir($dest);
            $last = self::git(['clone', '--depth', '1', self::repoUrl(), $dest],
                self::workDir(), self::CLONE_TIMEOUT_S);
            if ($last['code'] === 0 && is_dir($dest . '/.git')) return $last;
        }
        return $last;
    }

    /** Clone (or refresh) the backup repo in storage/.backup-repo, on branch main. */
    private static function ensureRepo(): array {
        $dir = self::repoDir();
        $url = self::repoUrl();
        if (!is_dir($dir . '/.git')) {
            $clone = self::cloneShallow($dir);
            if ($clone['code'] !== 0 || !is_dir($dir . '/.git')) {
                return ['ok' => false, 'message' => 'Could not reach the backup repository: ' . self::shortErr($clone['out'])];
            }
        } else {
            self::git(['remote', 'set-url', 'origin', $url], $dir);
            // Stay shallow: fetch only the tip tree, never the history.
            self::git(['fetch', '--depth', '1', 'origin'], $dir, self::CLONE_TIMEOUT_S);
        }
        // Deterministic branch: main. If origin/main exists, track it;
        // otherwise (empty repo) start an unborn main.
        $hasOriginMain = self::git(['rev-parse', '--verify', 'origin/' . self::BRANCH], $dir)['code'] === 0;
        if ($hasOriginMain) {
            self::git(['checkout', '-B', self::BRANCH, 'origin/' . self::BRANCH], $dir);
        } else {
            $head = self::git(['symbolic-ref', '--short', 'HEAD'], $dir);
            if (trim($head['out']) !== self::BRANCH) {
                self::git(['checkout', '-B', self::BRANCH], $dir);
            }
        }
        return ['ok' => true, 'message' => 'Backup repository ready.'];
    }

    /** Consistent snapshot of the live DB via VACUUM INTO. Null on failure. */
    private static function snapshotDb(): ?string {
        $tmp = self::tmpDir();
        if (!is_dir($tmp)) mkdir($tmp, 0775, true);
        $snap = $tmp . '/app.sqlite';
        if (is_file($snap)) unlink($snap);
        try {
            $pdo = new PDO('sqlite:' . DB_PATH, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->exec("VACUUM INTO '" . str_replace("'", "''", $snap) . "'");
            $pdo = null;
        } catch (Throwable) {
            return null;
        }
        return self::isLocalDbUsable($snap) ? $snap : null;
    }

    /**
     * Mirror uploads. syncUploads($dst) mirrors the LIVE uploads into $dst
     * (backup direction); syncUploads($dst, $src) mirrors $src into $dst
     * (restore direction). Orphans in $dst are deleted so the copy is exact.
     */
    private static function syncUploads(string $dst, ?string $src = null): array {
        $src = $src ?? self::uploadsDir();
        if (!is_dir($dst)) mkdir($dst, 0775, true);
        $files = 0; $bytes = 0;
        $local = [];
        if (is_dir($src)) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS)) as $f) {
            if (!$f->isFile()) continue;
            $rel = substr($f->getPathname(), strlen($src) + 1);
            $local[$rel] = true;
            $target = $dst . '/' . $rel;
            $td = dirname($target);
            if (!is_dir($td)) mkdir($td, 0775, true);
            if (!is_file($target) || filesize($target) !== $f->getSize() || filemtime($target) !== $f->getMTime()) {
                copy($f->getPathname(), $target);
                touch($target, $f->getMTime());
            }
            $files++; $bytes += $f->getSize();
        }
        // Delete orphans so the mirror is exact.
        if (is_dir($dst)) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dst, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $rel = substr($f->getPathname(), strlen($dst) + 1);
            if ($f->isFile() && !isset($local[$rel])) unlink($f->getPathname());
            elseif ($f->isDir() && !isset($local[$rel])) @rmdir($f->getPathname());
        }
        return ['files' => $files, 'bytes' => $bytes];
    }

    private static function writeMarker(array $meta): void {
        file_put_contents(self::markerPath(), json_encode($meta, JSON_PRETTY_PRINT) . "\n");
    }

    private static function headCommit(): ?string {
        $r = self::git(['rev-parse', '--short', 'HEAD'], self::repoDir());
        $h = trim($r['out']);
        return ($r['code'] === 0 && $h !== '') ? $h : null;
    }

    private static function appHead(): ?string {
        $h = trim((string)shell_exec('git -C ' . escapeshellarg(APP_ROOT) . ' rev-parse --short HEAD 2>/dev/null'));
        return $h !== '' ? $h : null;
    }

    /** First line of git output, with any credential-looking token redacted. */
    private static function shortErr(string $out): string {
        $line = trim(explode("\n", $out)[0] ?? '');
        $line = preg_replace('#://[^@\s]+@#', '://***@', $line) ?? $line;
        return $line !== '' ? $line : 'unknown error';
    }

    private static function log(string $line): void {
        $p = self::logPath();
        $entry = gmdate('Y-m-d H:i:s') . ' ' . $line . "\n";
        file_put_contents($p, $entry, FILE_APPEND);
        // Bound the log: keep the last ~200 lines.
        $lines = file($p, FILE_IGNORE_NEW_LINES);
        if ($lines !== false && count($lines) > 200) {
            file_put_contents($p, implode("\n", array_slice($lines, -200)) . "\n");
        }
    }

    /**
     * fix256: mirror warmed video files into/out of the repo,
     * bounded (newest first, per-file + total caps). Same exact-
     * mirror semantics as syncUploads within the selected set.
     * Returns ['files'=>int,'bytes'=>int] of the selected set.
     */
    private static function syncVideos(string $dst, string $src): array {
        if (!is_dir($dst)) mkdir($dst, 0775, true);
        $candidates = [];
        if (is_dir($src)) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS)) as $f) {
            if (!$f->isFile()) continue;
            if ($f->getSize() > self::VIDEO_FILE_CAP_BYTES) continue;
            $candidates[] = ['rel' => substr($f->getPathname(), strlen($src) + 1),
                'path' => $f->getPathname(), 'size' => $f->getSize(), 'mtime' => $f->getMTime()];
        }
        usort($candidates, static fn($a, $b) => $b['mtime'] <=> $a['mtime']);
        $selected = [];
        $bytes = 0;
        foreach ($candidates as $c) {
            if ($bytes + $c['size'] > self::VIDEO_TOTAL_CAP_BYTES) continue;
            $selected[$c['rel']] = $c;
            $bytes += $c['size'];
        }
        foreach ($selected as $rel => $c) {
            $target = $dst . '/' . $rel;
            $td = dirname($target);
            if (!is_dir($td)) mkdir($td, 0775, true);
            if (!is_file($target) || filesize($target) !== $c['size'] || filemtime($target) !== $c['mtime']) {
                copy($c['path'], $target);
                touch($target, $c['mtime']);
            }
        }
        if (is_dir($dst)) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dst, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $rel = substr($f->getPathname(), strlen($dst) + 1);
            if ($f->isFile() && !isset($selected[$rel])) unlink($f->getPathname());
            elseif ($f->isDir() && !isset($selected[$rel])) @rmdir($f->getPathname());
        }
        return ['files' => count($selected), 'bytes' => $bytes];
    }

    /**
     * fix256 manifest: per-file rel/size/sha256 for the repo's
     * profile-videos snapshot, written next to backup.json so a
     * restore drill can prove count/bytes/hash, not just presence.
     */
    private static function writeVideoManifest(): array {
        $dir = self::repoDir() . '/profile-videos';
        $files = [];
        if (is_dir($dir)) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
            if (!$f->isFile()) continue;
            $files[] = ['path' => substr($f->getPathname(), strlen($dir) + 1),
                'bytes' => $f->getSize(), 'sha256' => hash_file('sha256', $f->getPathname())];
        }
        usort($files, static fn($a, $b) => strcmp($a['path'], $b['path']));
        $manifest = ['count' => count($files),
            'bytes' => array_sum(array_column($files, 'bytes')), 'files' => $files];
        file_put_contents(self::repoDir() . '/profile-videos-manifest.json',
            json_encode($manifest, JSON_PRETTY_PRINT) . "\n");
        return $manifest;
    }

    /** Verify restored video files against the snapshot manifest. */
    private static function verifyVideoManifest(string $snapshotRoot): bool {
        $path = $snapshotRoot . '/profile-videos-manifest.json';
        if (!is_file($path)) return true; // pre-fix256 snapshot: nothing to verify
        $manifest = json_decode((string)file_get_contents($path), true) ?: [];
        foreach (($manifest['files'] ?? []) as $f) {
            $local = self::videosDir() . '/' . (string)($f['path'] ?? '');
            if (!is_file($local) || filesize($local) !== (int)($f['bytes'] ?? -1)
                || hash_file('sha256', $local) !== (string)($f['sha256'] ?? '')) {
                self::log('restore: video manifest mismatch for ' . (string)($f['path'] ?? '?'));
                return false;
            }
        }
        return true;
    }

    /** Count/bytes of video files currently in a directory (bounded set). */
    private static function videoCounts(string $dir): array {
        $files = 0; $bytes = 0;
        if (is_dir($dir)) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->isFile() && $f->getSize() <= self::VIDEO_FILE_CAP_BYTES) { $files++; $bytes += $f->getSize(); }
        }
        return ['files' => $files, 'bytes' => $bytes];
    }

    private static function rmDir(string $dir): void {
        if (!is_dir($dir)) return;
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($dir);
    }
}
