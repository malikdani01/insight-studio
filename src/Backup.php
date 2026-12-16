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

    public static function repoDir(): string {
        return self::workDir() . '/.backup-repo';
    }

    private static function lockPath(): string {
        return self::workDir() . '/.backup.lock';
    }

    private static function credPath(): string {
        return self::workDir() . '/.backup-credentials';
    }

    private static function markerPath(): string {
        return self::workDir() . '/.backup-last.json';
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
        $boards = 0; $keys = 0;
        try {
            $pdo = Database::pdo();
            $boards = (int)$pdo->query('SELECT COUNT(*) FROM analytics_boards WHERE deleted_at IS NULL')->fetchColumn();
            $keys = (int)$pdo->query("SELECT COUNT(*) FROM access_keys WHERE status='active'")->fetchColumn();
        } catch (Throwable) {
            // Unusable DB — counts stay 0; the caller reports usability separately.
        }
        $files = 0; $bytes = 0;
        $up = self::uploadsDir();
        if (is_dir($up)) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($up, FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->isFile()) { $files++; $bytes += $f->getSize(); }
        }
        return ['boards' => $boards, 'keys' => $keys, 'uploads' => $files, 'upload_bytes' => $bytes];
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
            'last_backup' => $last,
            'local' => self::localCounts(),
        ];
    }

    // ---- triggers ----------------------------------------------------------

    /** Fire-and-forget: spawn a background backup. No-op when unconfigured. Never throws. */
    public static function requestBackup(): void {
        if (!self::isConfigured()) return;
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
        if (!self::isConfigured()) {
            return ['ok' => false, 'message' => 'Backup is not configured: ' . (self::configError() ?? ''), 'committed' => false];
        }
        $lock = self::takeLock();
        if ($lock === null) {
            return ['ok' => true, 'message' => 'A backup is already running — skipped.', 'committed' => false];
        }
        try {
            if (!self::isLocalDbUsable()) {
                return ['ok' => false, 'message' => 'Local database is missing or unreadable — nothing to back up.', 'committed' => false];
            }
            $repo = self::ensureRepo();
            if (!$repo['ok']) return $repo + ['committed' => false];
            // 1. Consistent DB snapshot (VACUUM INTO, not a raw file copy —
            //    a raw copy taken mid-write can be corrupt).
            $snap = self::snapshotDb();
            if ($snap === null) {
                return ['ok' => false, 'message' => 'Could not snapshot the database.', 'committed' => false];
            }
            $counts = self::localCounts();
            copy($snap, self::repoDir() . '/app.sqlite');
            // 2. Mirror uploads into the repo.
            $up = self::syncUploads(self::repoDir() . '/uploads');
            // 3. Metadata — compare DATA (no timestamps) against the last
            //    committed backup.json. Timestamps alone must never cause
            //    a commit: backed_up_at has second resolution, so two
            //    backups a second apart would otherwise commit every
            //    time even with zero data change.
            $data = [
                'boards' => $counts['boards'],
                'keys' => $counts['keys'],
                'uploads' => $up['files'],
                'upload_bytes' => $up['bytes'],
                'db_sha256' => hash_file('sha256', $snap),
                'app_head' => self::appHead(),
            ];
            $prev = [];
            $prevPath = self::repoDir() . '/backup.json';
            if (is_file($prevPath)) $prev = json_decode((string)file_get_contents($prevPath), true) ?: [];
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
                self::git(['pull', '--rebase', 'origin', self::BRANCH], self::repoDir());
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
            $clone = self::git(['clone', self::repoUrl(), $tmp], self::workDir());
            if ($clone['code'] !== 0 || !is_dir($tmp . '/.git')) {
                return ['ok' => false, 'message' => 'Could not reach the backup repository: ' . self::shortErr($clone['out']), 'restored' => false];
            }
            // Point the checkout at origin/main explicitly: the remote HEAD
            // may name another branch (e.g. master on a fresh bare repo),
            // in which case a plain clone checks out nothing.
            $co = self::git(['checkout', '-q', '-B', self::BRANCH, 'origin/' . self::BRANCH], $tmp);
            if ($co['code'] !== 0) {
                return ['ok' => false, 'message' => 'The backup repository has no usable database to restore.', 'restored' => false];
            }
            if (!self::isLocalDbUsable($tmp . '/app.sqlite')) {
                return ['ok' => false, 'message' => 'The backup repository has no usable database to restore.', 'restored' => false];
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
            Database::reset();
            // fix68 — keep this clone as .backup-repo (see above) so
            // the first post-boot backup reuses it (fetch, not clone).
            // Only when no repo clone is already there; the rename is
            // same-filesystem (both live in workDir()).
            $repoDir = self::repoDir();
            if (!is_dir($repoDir . '/.git') && @rename($tmp, $repoDir)) {
                $keepTmp = true;
            }
            self::log('restore: restored backup'
                . (isset($meta['backed_up_at']) ? ' from ' . $meta['backed_up_at'] : '')
                . ' (' . ($meta['boards'] ?? '?') . ' boards).');
            return ['ok' => true, 'message' => 'Backup restored.', 'restored' => true,
                'boards' => $meta['boards'] ?? null, 'backed_up_at' => $meta['backed_up_at'] ?? null];
        } catch (Throwable $e) {
            self::log('restore: FAILED: ' . $e->getMessage());
            return ['ok' => false, 'message' => 'Restore failed: ' . $e->getMessage(), 'restored' => false];
        } finally {
            self::releaseLock($lock);
            if (!$keepTmp) self::rmDir($tmp);
        }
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

    /** Run git with safe env + credential helper. Returns ['code'=>int,'out'=>string]. */
    private static function git(array $args, ?string $cwd = null): array {
        self::ensureCredentials();
        $cmd = ['env', 'HOME=' . self::workDir(), 'GIT_CONFIG_NOSYSTEM=1', 'GIT_TERMINAL_PROMPT=0'];
        if (self::hasTimeout()) $cmd[] = 'timeout';
        if (self::hasTimeout()) $cmd[] = (string)self::PUSH_TIMEOUT_S;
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

    /** Clone (or refresh) the backup repo in storage/.backup-repo, on branch main. */
    private static function ensureRepo(): array {
        $dir = self::repoDir();
        $url = self::repoUrl();
        if (!is_dir($dir . '/.git')) {
            if (is_dir($dir)) self::rmDir($dir);
            $clone = self::git(['clone', $url, $dir], self::workDir());
            if ($clone['code'] !== 0 || !is_dir($dir . '/.git')) {
                return ['ok' => false, 'message' => 'Could not reach the backup repository: ' . self::shortErr($clone['out'])];
            }
        } else {
            self::git(['remote', 'set-url', 'origin', $url], $dir);
            self::git(['fetch', 'origin'], $dir);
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

    private static function rmDir(string $dir): void {
        if (!is_dir($dir)) return;
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($dir);
    }
}
