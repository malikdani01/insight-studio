<?php
declare(strict_types=1);
// fix36 (2026-12-08) — fetch + pool round: background profile fetch jobs.
//
// The old /profiles/fetch was a synchronous POST with set_time_limit
// (300): the browser sat on a blank page for up to 5 minutes while
// Apify polled and covers downloaded, and a 4–10 minute full fetch
// (all 25 videos) would time out the request entirely. A job is now
// created by the POST, run by a detached worker (bin/fetch-worker.php)
// and polled by the UI: the page shows a VISIBLE rotating spinner +
// progress ("Fetching @x… 12/25 videos") while the job runs, and the
// Generate button appears ONLY when the job is complete.
//
// The worker keeps the PROVEN pipeline (Apify → TikWM/Novi
// enrichment → avatar/covers via ThumbnailStore) and adds the
// fix36 point: it downloads the TOP 10 videos' FILES via yt-dlp
// into storage/profile-videos/ BEFORE Generate, so playback of the
// latest videos after Generate is instant (the feed/player read the
// stored local_path instead of downloading on demand). fix66: the
// LOWER videos keep their REAL metadata (thumbnail, counts, caption,
// music, date — all 25 fetched, never fake) but NO file is
// downloaded for them during the fetch — they load on demand in the
// player (tap-to-load: a real download then play). Each downloaded
// video gets up to 3 attempts; the whole job is bounded at 15
// minutes (fix62 — was 10, too tight for a real live fetch) — past
// the deadline, remaining videos are recorded as failed-noted and
// the job completes with the rest (never blocks forever on one
// blocked video). A video with no downloadable URL (no video_id and
// no video_url) is counted failed honestly, never faked.
// The review stored on the job carries local_path per downloaded
// video and on_demand=true per lazy video, so createFromReview
// stores both and the player knows which tiles play instantly and
// which need a tap to load.
// fix62: the per-video progress/heartbeat writes are best-effort —
// a transient DB error on one must never kill the job (before this
// fix it threw out of runJob and the fetch died with the generic
// "stopped unexpectedly" banner, typically near the last video).
//
// A worker that dies (container restart) leaves a 'running' job with
// a stale heartbeat. fix352: sweepStale() RESUMES it — the job goes
// back to 'queued' (bounded resume attempts) and a fresh worker is
// spawned, so a restart/deploy mid-fetch no longer forces the user
// to retry by hand (2026-12-28: "fetch worker stopped" banner).
// Only after MAX_RESUME_ATTEMPTS deaths is it marked failed. A
// heartbeat helper process keeps heartbeat_at fresh through the
// long Apify/covers stages, so a LIVE worker is never mistaken for
// a dead one and resumed twice (double Apify spend). The job row is
// the single source of truth — the old $_SESSION['profile_review']
// path is kept only as a fallback for the synchronous fallback below.
final class FetchJobService {
    /** Whole-job bound: 15 minutes (fix62 raised it from 10 — the
        plan's 4–10 min expectation does not fit a real live fetch:
        the Apify actor run alone takes ~2 min, TikWM timeouts +
        Novi ~1–2 min, covers ~1 min, and 25 yt-dlp downloads at
        Render speed run ~15–25 s each, so the old 600 s bound
        routinely cut the download loop short around video 15–20 and
        the job "completed" with videos skipped. The user allows
        10–15 min when the videos actually download. Past the
        deadline, remaining videos are still recorded as failed-noted
        and the job completes with the rest (never blocks forever). */
    public const MAX_JOB_SECONDS = 900;
    /** Attempts per video (yt-dlp itself retries 2x inside one call). */
    public const VIDEO_ATTEMPTS = 3;
    /** fix66 — LAZY PROFILE DOWNLOADS: the fetch downloads video
        FILES only for the first TOP_DOWNLOADS videos (latest first,
        grid order). The rest keep their REAL metadata (all 25 fetched)
        but no file — they load on demand in the player (tap-to-load).
        One named constant: change it here and the fetch, the warm-up
        (FeedWarmupService::targets) and the player all follow. 10 is
        the user's number (he said 8–10, landing on 10): the top 10
        play instantly, the lower 15 are one tap away. Downloading 10
        files instead of 25 cuts the fetch's download load by ~60%. */
    public const TOP_DOWNLOADS = 10;
    /** fix249: pool account job sirf itni video files download
        karta hai (baaki on_demand) — 10 accounts x 10 files
        sequential Home ko ghanton khaali rakhta tha. Home set ki
        chosen videos warm-up exact download kar deta hai. */
    public const POOL_TOP_DOWNLOADS = 2;
    /** A 'running' job with no heartbeat for this long is dead. */
    public const STALE_HEARTBEAT_SECONDS = 180;
    /** fix352: kitni dafa dead job khud resume ho (restart/deploy/
        OOM ke baad) — is ke baad hi failed/worker_stopped. Har
        resume poori fetch dobara chalata hai (Apify spend), is liye
        bounded hai: 1 asal run + 3 resume. */
    public const MAX_RESUME_ATTEMPTS = 3;
    /** fix352: queued job itni der claim na ho to worker spawn
        dobara try ho (pehla spawn container death mein kho gaya
        ho sakta hai). Normal spawn seconds mein claim kar leta hai,
        is liye ye sirf khoye hue spawn ko pakadta hai. */
    public const RESPAWN_QUEUED_SECONDS = 60;
    /** fix352 test seam: true ho to koi worker/heartbeat spawn nahi
        hota (suite asal process nahi chalati). */
    public static bool $spawnDisabled = false;

    /** Test seam: when set, video downloads run through this runner
        instead of the real yt-dlp binary (same shape as
        YtDlpDownload's $runner). Null = real downloads. */
    public static $downloadRunner = null;

    /** fix44 — test seam: when set, the avatar download in runJob
        runs through this fetcher instead of the real CDN fetch (same
        shape as ThumbnailStore::fetchAvatarToStorage's $fetcher).
        Null = real download. */
    public static $avatarFetcher = null;

    /** fix67 — test seam: when set, the cover + music-disc-cover
        downloads in runJob run through this fetcher instead of the
        real CDN fetch (fn(string $url): ?string, returns the stored
        relative path or null). Null = real download via
        ThumbnailStore::fetchToStorage. */
    public static $coverFetcher = null;

    public static function videoDownloadDir(): string {
        return APP_ROOT . '/storage/profile-videos';
    }

    /** fix352: attempts column purani live DB mein nahi hai —
        idempotent lazy add (schema.sql nayi DB ke liye hai).
        fix353: origin column bhi yahin — 'manual' (user ne fetch
        kiya, usi ki keys/credits) ya 'system' (daily-15/pool/Home,
        owner system keys). Purani queued rows default 'manual'. */
    private static function ensureAttemptsColumn(): void {
        static $done = false;
        if ($done) return;
        $done = true;
        try {
            $cols = [];
            foreach (Database::pdo()->query('PRAGMA table_info(fetch_jobs)')->fetchAll() as $r) $cols[] = $r['name'];
            if ($cols !== [] && !in_array('attempts', $cols, true)) {
                Database::pdo()->exec("ALTER TABLE fetch_jobs ADD COLUMN attempts INTEGER NOT NULL DEFAULT 0");
            }
            if ($cols !== [] && !in_array('origin', $cols, true)) {
                Database::pdo()->exec("ALTER TABLE fetch_jobs ADD COLUMN origin TEXT NOT NULL DEFAULT 'manual'");
            }
        } catch (Throwable) { /* column na bane to resume attempts 0 samjhega */ }
    }

    /** Create a queued job. Returns the job id. */
    public static function create(int $wsId, int $userId, string $username, string $input, string $origin = 'manual'): int {
        self::ensureAttemptsColumn();
        $origin = $origin === 'system' ? 'system' : 'manual'; // fix353
        try {
            $st = Database::pdo()->prepare(
                'INSERT INTO fetch_jobs (workspace_id, user_id, username, input, status, stage, origin, created_at, updated_at, heartbeat_at)
                 VALUES (?,?,?,?,?,?,?,datetime(\'now\'),datetime(\'now\'),datetime(\'now\'))');
            $st->execute([$wsId, $userId, $username, $input, 'queued', 'queued', $origin]);
        } catch (Throwable) {
            // origin column na ban saka ho to purana insert (job na ruke).
            $st = Database::pdo()->prepare(
                'INSERT INTO fetch_jobs (workspace_id, user_id, username, input, status, stage, created_at, updated_at, heartbeat_at)
                 VALUES (?,?,?,?,?,?,datetime(\'now\'),datetime(\'now\'),datetime(\'now\'))');
            $st->execute([$wsId, $userId, $username, $input, 'queued', 'queued']);
        }
        return (int)Database::pdo()->lastInsertId();
    }

    /** One job in this workspace, review JSON decoded (or null). */
    public static function find(int $wsId, int $id): ?array {
        $st = Database::pdo()->prepare(
            'SELECT * FROM fetch_jobs WHERE id=? AND workspace_id=?');
        $st->execute([$id, $wsId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : self::decode($row);
    }

    /** One job by id (the CLI worker has no session/workspace). */
    public static function findAny(int $id): ?array {
        $st = Database::pdo()->prepare('SELECT * FROM fetch_jobs WHERE id=?');
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : self::decode($row);
    }

    private static function decode(array $row): array {
        $review = $row['review'] ?? '';
        $row['review'] = ($review !== '' && is_string($review))
            ? (json_decode($review, true) ?: null) : null;
        $failed = $row['failed_titles'] ?? '';
        $row['failed_titles'] = ($failed !== '' && is_string($failed))
            ? (json_decode($failed, true) ?: []) : [];
        return $row;
    }

    /** Queued jobs for a workspace, oldest first (the pool worker's list). */
    public static function queuedJobs(int $wsId): array {
        $st = Database::pdo()->prepare(
            "SELECT * FROM fetch_jobs WHERE workspace_id=? AND status='queued' ORDER BY id ASC");
        $st->execute([$wsId]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) $r = self::decode($r);
        unset($r);
        return $rows;
    }

    /** fix38: true when the account already has a QUEUED or RUNNING
        job. The pool queue's dedupe (PoolService::
        enqueueMissingFetches) uses this so a re-click of "Fetch
        missing" after a dead worker never creates a duplicate job
        for the same account. A FAILED job is not live — it is
        re-queued on the next click (the retry path). */
    public static function hasLiveJob(int $wsId, string $username): bool {
        $st = Database::pdo()->prepare(
            "SELECT COUNT(*) FROM fetch_jobs WHERE workspace_id=? AND LOWER(username)=LOWER(?) AND status IN ('queued','running')");
        $st->execute([$wsId, $username]);
        return (int)$st->fetchColumn() > 0;
    }

    /** fix65 — true when a fetch job for this workspace is currently
        running with a FRESH heartbeat. Stale 'running' rows (worker
        died — e.g. OOM-killed, container restarted) are swept to
        failed first, so a dead fetch never blocks the warm-up (or
        anything else) past the 180 s heartbeat window. The warm-up
        uses this to serialize downloads: at most one yt-dlp at a
        time on the 512 MB container (see FeedWarmupService). */
    public static function hasRunningJob(int $wsId): bool {
        self::sweepStale($wsId);
        $st = Database::pdo()->prepare(
            "SELECT COUNT(*) FROM fetch_jobs WHERE workspace_id=? AND status='running'");
        $st->execute([$wsId]);
        return (int)$st->fetchColumn() > 0;
    }

    /** The UI-facing status shape (never exposes the review until the
        job is complete — Generate is gated on review_ready). */
    public static function publicStatus(array $job): array {
        $status = (string)($job['status'] ?? '');
        $total = (int)($job['videos_total'] ?? 0);
        $done = (int)($job['videos_done'] ?? 0);
        $failed = (int)($job['videos_failed'] ?? 0);
        $stage = (string)($job['stage'] ?? '');
        // fix66 — the row's videos_done/videos_total count videos
        // PROCESSED (25/25 at completion), NOT files: only the top
        // TOP_DOWNLOADS videos have files. The honest file counts
        // come from the review itself (local_path per downloaded
        // video, on_demand per lazy video) — the complete text is
        // built from these, so it can never claim 25 files exist.
        $downloaded = 0; $onDemand = 0;
        $rvideos = is_array($job['review']['videos'] ?? null) ? $job['review']['videos'] : [];
        foreach ($rvideos as $rv) {
            if (!is_array($rv)) continue;
            if (!empty($rv['local_path'])) $downloaded++;
            if (!empty($rv['on_demand'])) $onDemand++;
        }
        $text = self::stageText($status, $stage, $done, $total, $failed, (string)($job['username'] ?? ''), $downloaded, $onDemand);
        return [
            'id' => (int)($job['id'] ?? 0),
            'username' => (string)($job['username'] ?? ''),
            'status' => $status,
            'stage' => $stage,
            'videos_total' => $total,
            'videos_done' => $done,
            'videos_failed' => $failed,
            'failed_titles' => is_array($job['failed_titles'] ?? null) ? $job['failed_titles'] : [],
            'error' => self::errorMessage((string)($job['error'] ?? '')),
            'error_code' => (string)($job['error'] ?? ''),
            // fix64 (fix63 audit) — WHEN the fetch failed, as HH:MM in
            // the app timezone, so an old failure can never again look
            // like a fresh one. '' unless the job is failed.
            'failed_at' => self::failedAtText($job),
            'review_ready' => $status === 'complete' && is_array($job['review'] ?? null),
            'progress_text' => $text,
        ];
    }

    /** fix64 — the failure time of a failed job as HH:MM in APP_TZ,
        or '' for any other status. The row's updated_at is written by
        SQLite datetime('now') — UTC — so it is converted to APP_TZ on
        display; an unparseable value or an invalid APP_TZ yields ''
        instead of a wrong time. */
    public static function failedAtText(array $job): string {
        if ((string)($job['status'] ?? '') !== 'failed') return '';
        $raw = trim((string)($job['updated_at'] ?? ''));
        if ($raw === '') return '';
        try {
            $dt = new DateTimeImmutable($raw, new DateTimeZone('UTC'));
            return $dt->setTimezone(new DateTimeZone(APP_TZ))->format('H:i');
        } catch (Throwable) {
            return '';
        }
    }

    /** $done/$total are FILE counts while the job is downloading
        (progress() reports files downloaded / files to download, so
        the running text never claims 25 files) and videos-PROCESSED
        counts once it completes (25/25 fetched). $downloaded /
        $onDemand are the honest file counts from the review and are
        what the complete text is built from. */
    private static function stageText(string $status, string $stage, int $done, int $total, int $failed, string $username, int $downloaded = 0, int $onDemand = 0): string {
        $at = $username !== '' ? ' @' . $username : '';
        if ($status === 'queued') return 'Starting the fetch' . $at . '…';
        if ($status === 'failed') return 'Fetch failed.';
        if ($status === 'complete') {
            // fix66 — never report 25/25 "downloaded" when only the
            // top TOP_DOWNLOADS files exist: the text names the files
            // downloaded AND the videos that load on demand.
            if ($failed > 0 && $onDemand > 0) return 'Fetch complete' . $at . ' — ' . $downloaded . ' video' . ($downloaded === 1 ? '' : 's') . ' downloaded, ' . $failed . ' video' . ($failed === 1 ? '' : 's') . ' could not be downloaded and ' . ($failed === 1 ? 'was' : 'were') . ' skipped. ' . $onDemand . ' load on demand.';
            if ($failed > 0) return 'Fetch complete' . $at . ' — ' . $downloaded . ' video' . ($downloaded === 1 ? '' : 's') . ' downloaded, ' . $failed . ' video' . ($failed === 1 ? '' : 's') . ' could not be downloaded and ' . ($failed === 1 ? 'was' : 'were') . ' skipped.';
            if ($onDemand > 0) return 'Fetch complete' . $at . ' — ' . $downloaded . ' videos downloaded, ' . $onDemand . ' load on demand.';
            return 'Fetch complete' . $at . ' — all videos downloaded.';
        }
        if ($stage === 'fetching') return 'Fetching the profile' . $at . '…';
        if ($stage === 'enriching') return 'Filling in the details' . $at . '…';
        if ($stage === 'covers') return 'Downloading thumbnails' . $at . '…';
        if ($stage === 'downloading') {
            $t = $total > 0 ? 'Downloading videos' . $at . ' — ' . $done . ' of ' . $total : 'Downloading videos' . $at . '…';
            if ($failed > 0) $t .= ' (' . $failed . ' skipped)';
            return $t;
        }
        return 'Fetching' . $at . '…';
    }

    /** User-facing message for a stored error code (the raw code is
        never shown — it names internals like 'not_configured'). */
    public static function errorMessage(string $code): string {
        if ($code === '') return '';
        if ($code === 'not_configured') {
            return 'Profile fetch is not configured. Set the key in Admin Panel → Apify settings, or as APIFY_API_KEY / APIFY_ACTOR_ID environment variables.';
        }
        if ($code === 'api_keys_required') {
            return 'Pehle apni Apify aur Gemini API keys add karein — profile fetch/refresh ke liye dono lazmi hain. Profile page par pencil (Fetch new profile) khol kar Add key se add karein.';
        }
        if ($code === 'invalid_profile') {
            return 'That does not look like a TikTok username or profile link — check it and try again.';
        }
        if ($code === 'worker_stopped') {
            return 'The fetch worker stopped before finishing (the server may have restarted). Please try the fetch again.';
        }
        if ($code === 'worker_error') {
            return 'The fetch stopped unexpectedly. Please try again.';
        }
        if ($code === 'worker_error_db' || $code === 'worker_error_db_locked' || $code === 'worker_error_db_readonly') {
            return 'The fetch was interrupted by a database error. Please try again.';
        }
        if ($code === 'worker_error_disk_full') {
            return 'The fetch stopped because the server ran out of disk space. Please try again later.';
        }
        return 'Profile fetch failed: ' . $code;
    }

    /** Atomic claim: queued -> running. Only one worker ever wins. */
    public static function claim(int $id): bool {
        $st = Database::pdo()->prepare(
            "UPDATE fetch_jobs SET status='running', heartbeat_at=datetime('now'), updated_at=datetime('now') WHERE id=? AND status='queued'");
        $st->execute([$id]);
        return $st->rowCount() === 1;
    }

    /** fix62 — classify a runJob failure so the job row (and the
        banner) names the cause instead of the generic 'worker_error'.
        Only PDO failures are classified (the message is matched
        against known SQLite phrases, never shown raw — it can carry
        a path). Anything else stays the generic worker_error. */
    public static function workerErrorCode(Throwable $e): string {
        if ($e instanceof PDOException) {
            $m = strtolower($e->getMessage());
            if (str_contains($m, 'disk is full') || str_contains($m, 'disk full')) return 'worker_error_disk_full';
            if (str_contains($m, 'readonly') || str_contains($m, 'read-only')) return 'worker_error_db_readonly';
            if (str_contains($m, 'locked') || str_contains($m, 'busy')) return 'worker_error_db_locked';
            return 'worker_error_db';
        }
        return 'worker_error';
    }

    public static function heartbeat(int $id): void {
        // fix62 — a heartbeat is a best-effort status write: a
        // transient DB failure here must never kill a running fetch
        // (the job's progress writes are what the UI shows; the
        // completion write below is the essential one and still
        // throws, so a genuinely broken DB still fails the job —
        // with the classified code, not silently).
        try {
            Database::pdo()->prepare(
                "UPDATE fetch_jobs SET heartbeat_at=datetime('now') WHERE id=? AND status='running'")
                ->execute([$id]);
        } catch (Throwable $e) {
            error_log('Insight Studio fetch job ' . $id . ' heartbeat failed (ignored): ' . $e->getMessage());
        }
    }

    public static function progress(int $id, string $stage, int $done, int $total, int $failed): void {
        // fix62 — same as heartbeat: a progress write is best-effort.
        // Before this fix a single failed progress UPDATE (e.g. a
        // transient DB error on the 25th video's write) threw out of
        // runJob and the whole fetch died with the generic
        // "stopped unexpectedly" banner, even though every video had
        // downloaded fine.
        try {
            Database::pdo()->prepare(
                "UPDATE fetch_jobs SET stage=?, videos_total=?, videos_done=?, videos_failed=?, heartbeat_at=datetime('now'), updated_at=datetime('now') WHERE id=? AND status='running'")
                ->execute([$stage, $total, $done, $failed, $id]);
        } catch (Throwable $e) {
            error_log('Insight Studio fetch job ' . $id . ' progress write failed (ignored): ' . $e->getMessage());
        }
    }

    /** fix62 — complete() is the ESSENTIAL final write and it owns
        the final counts: it writes videos_total/done/failed from the
        loop's own counters, so the row is exact even when the last
        best-effort progress() write was swallowed (before this fix
        complete() left the counts untouched, so a lost video-25
        progress write left a completed job showing 24/25). */
    public static function complete(int $id, array $review, array $failedTitles, int $done, int $total, int $failed): void {
        Database::pdo()->prepare(
            "UPDATE fetch_jobs SET status='complete', stage='complete', failed_titles=?, review=?, videos_total=?, videos_done=?, videos_failed=?, heartbeat_at=datetime('now'), updated_at=datetime('now') WHERE id=?")
            ->execute([json_encode(array_values($failedTitles)), json_encode($review), $total, $done, $failed, $id]);
    }

    public static function fail(int $id, string $error): void {
        // fix352: sirf running row fail ho — resume ke liye requeue
        // ho chuki job ko purana (zinda nikla) worker failed na kare.
        Database::pdo()->prepare(
            "UPDATE fetch_jobs SET status='failed', stage='failed', error=?, heartbeat_at=datetime('now'), updated_at=datetime('now') WHERE id=? AND status='running'")
            ->execute([$error, $id]);
    }

    /** Delete a consumed job (after Generate). */
    public static function delete(int $id): void {
        Database::pdo()->prepare('DELETE FROM fetch_jobs WHERE id=?')->execute([$id]);
    }

    /** fix352 — dead worker ki job FAILED nahi, RESUME hoti hai.
        'running' job ka heartbeat STALE_HEARTBEAT_SECONDS se purana
        ho to worker mar chuka hai (restart/deploy/OOM): job wapas
        'queued' (attempts+1, counts reset) aur naya worker spawn —
        user ko dobara try nahi karna padta, UI poll progress_text
        mein "Starting the fetch…" dikha kar aage badhta hai. Sirf
        MAX_RESUME_ATTEMPTS deaths ke baad failed/worker_stopped
        (hamesha ke liye spin bhi nahi, infinite Apify spend bhi
        nahi). Saath hi woh queued job bhi respawn hoti hai jiska
        pehla spawn kho gaya tha (RESPAWN_QUEUED_SECONDS se claim
        nahi hui). Ek waqt mein ek hi worker: fresh running job ho
        to respawn nahi hota (512MB par do yt-dlp = OOM). Respawn
        sirf web request se hota hai — CLI worker (pool/daily) khud
        queue drain kar raha hota hai, wahan doosra spawn takrao hai.
        $force (boot, bin/fetch-resume.php): naye container mein har
        'running' job ka worker by-definition mar chuka hai, heartbeat
        fresh ho tab bhi resume karo aur CLI se bhi spawn karo. */
    public static function sweepStale(int $wsId, bool $force = false): void {
        self::ensureAttemptsColumn();
        try {
            $stale = $force ? '' : " AND (heartbeat_at IS NULL OR heartbeat_at < datetime('now', '-" . self::STALE_HEARTBEAT_SECONDS . " seconds'))";
            // Resume budget khatam: ab failed (purana behaviour).
            Database::pdo()->prepare(
                "UPDATE fetch_jobs SET status='failed', stage='failed', error='worker_stopped', updated_at=datetime('now')
                 WHERE workspace_id=? AND status='running' AND attempts>=?" . $stale)
                ->execute([$wsId, self::MAX_RESUME_ATTEMPTS]);
            // Baaki dead jobs: wapas queue mein. heartbeat_at ko
            // RESPAWN_QUEUED_SECONDS se purana rakha hai taake neeche
            // wala respawn isay foran eligible samjhe.
            $re = Database::pdo()->prepare(
                "UPDATE fetch_jobs SET status='queued', stage='queued', error='', attempts=attempts+1,
                        videos_total=0, videos_done=0, videos_failed=0, failed_titles='',
                        heartbeat_at=datetime('now', '-" . (self::RESPAWN_QUEUED_SECONDS + 1) . " seconds'),
                        updated_at=datetime('now')
                 WHERE workspace_id=? AND status='running' AND attempts<?" . $stale);
            $re->execute([$wsId, self::MAX_RESUME_ATTEMPTS]);
            if ($re->rowCount() > 0) {
                error_log('Insight Studio fetch: workspace ' . $wsId . ' — ' . $re->rowCount() . ' dead job(s) resume ke liye requeue');
            }
        } catch (Throwable $e) {
            error_log('Insight Studio fetch resume sweep failed (ignored): ' . $e->getMessage());
            return;
        }
        self::respawnQueued($wsId, $force);
    }

    /** fix352: sab workspaces ki dead/queued jobs resume karo
        (boot par bin/fetch-resume.php, $force=true). */
    public static function resumeAll(bool $force = false): void {
        self::ensureAttemptsColumn();
        try {
            $ids = Database::pdo()->query(
                "SELECT DISTINCT workspace_id FROM fetch_jobs WHERE status IN ('queued','running')")
                ->fetchAll(PDO::FETCH_COLUMN);
        } catch (Throwable) { return; }
        foreach ($ids as $wsId) self::sweepStale((int)$wsId, $force);
    }

    /** fix352: sab se purani eligible queued job ke liye worker
        spawn karo — lekin sirf tab jab koi fresh running job na ho
        (ek waqt mein ek worker). Pool account ki job pool worker se
        chalti hai (auto-generate wahi karta hai), manual profile
        job apne fetch-worker se. Spawn par heartbeat touch hota hai
        taake agla poll (3s) dobara spawn na kare; claim na ho to
        RESPAWN_QUEUED_SECONDS baad phir try hoga. */
    private static function respawnQueued(int $wsId, bool $force): void {
        if (self::$spawnDisabled) return;
        if (!$force && PHP_SAPI === 'cli') return;
        try {
            $running = Database::pdo()->prepare(
                "SELECT COUNT(*) FROM fetch_jobs WHERE workspace_id=? AND status='running'
                 AND heartbeat_at >= datetime('now', '-" . self::STALE_HEARTBEAT_SECONDS . " seconds')");
            $running->execute([$wsId]);
            if ((int)$running->fetchColumn() > 0) return;
            $st = Database::pdo()->prepare(
                "SELECT id, username FROM fetch_jobs WHERE workspace_id=? AND status='queued'
                 AND (heartbeat_at IS NULL OR heartbeat_at < datetime('now', '-" . self::RESPAWN_QUEUED_SECONDS . " seconds'))
                 ORDER BY id ASC LIMIT 1");
            $st->execute([$wsId]);
            $job = $st->fetch(PDO::FETCH_ASSOC);
            if ($job === false) return;
            Database::pdo()->prepare(
                "UPDATE fetch_jobs SET heartbeat_at=datetime('now') WHERE id=? AND status='queued'")
                ->execute([(int)$job['id']]);
            $username = (string)($job['username'] ?? '');
            if ($username !== '' && !FeedService::isOwnUsername($wsId, $username) && self::isPoolAccount($wsId, $username)) {
                self::spawnPoolWorker($wsId);
            } else {
                self::spawnWorker((int)$job['id']);
            }
            error_log('Insight Studio fetch: job ' . (int)$job['id'] . ' @' . $username . ' resume worker spawn');
        } catch (Throwable $e) {
            error_log('Insight Studio fetch respawn failed (ignored): ' . $e->getMessage());
        }
    }

    /** Spawn the detached worker for one job. Returns false only
        when exec() itself is unavailable — the caller falls back to
        running the job synchronously in the request (the old
        behaviour). A true return means the spawn was attempted, not
        that the worker finished. */
    public static function spawnWorker(int $jobId): bool {
        if (self::$spawnDisabled) return true;
        $php = (PHP_BINARY !== '' ? PHP_BINARY : 'php');
        $log = APP_ROOT . '/storage/fetch-jobs.log';
        if (!is_dir(dirname($log))) @mkdir(dirname($log), 0770, true); // fix352: log dir na ho to redirect fail, worker start hi nahi hota
        $cmd = escapeshellarg($php) . ' ' . escapeshellarg(APP_ROOT . '/bin/fetch-worker.php')
            . ' ' . escapeshellarg((string)$jobId)
            . ' >> ' . escapeshellarg($log) . ' 2>&1 &';
        try {
            @exec($cmd, $out, $code);
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** Spawn the detached pool worker (runs queued jobs for the
        workspace SEQUENTIALLY — one yt-dlp stream at a time). */
    public static function spawnPoolWorker(int $wsId): bool {
        if (self::$spawnDisabled) return true;
        $php = (PHP_BINARY !== '' ? PHP_BINARY : 'php');
        $log = APP_ROOT . '/storage/fetch-jobs.log';
        if (!is_dir(dirname($log))) @mkdir(dirname($log), 0770, true); // fix352: log dir na ho to redirect fail, worker start hi nahi hota
        $cmd = escapeshellarg($php) . ' ' . escapeshellarg(APP_ROOT . '/bin/pool-fetch.php')
            . ' ' . escapeshellarg((string)$wsId)
            . ' >> ' . escapeshellarg($log) . ' 2>&1 &';
        try {
            @exec($cmd, $out, $code);
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** fix44 — spawn the detached avatar-backfill worker (downloads
        each fetched profile's missing avatar photo, one at a time).
        Returns false only when exec() itself is unavailable. */
    public static function spawnAvatarBackfillWorker(int $wsId): bool {
        $php = (PHP_BINARY !== '' ? PHP_BINARY : 'php');
        $log = APP_ROOT . '/storage/avatar-backfill.log';
        $cmd = escapeshellarg($php) . ' ' . escapeshellarg(APP_ROOT . '/bin/avatar-backfill.php')
            . ' ' . escapeshellarg((string)$wsId)
            . ' >> ' . escapeshellarg($log) . ' 2>&1 &';
        try {
            @exec($cmd, $out, $code);
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** fix352: heartbeat helper process — runJob ke long stages
        (Apify polling ~2-4 min, covers) mein progress/heartbeat
        writes nahi hote, to zinda worker bhi stale lagta tha aur
        resume usay dobara chala deta (double Apify spend). Helper
        har 30s heartbeat fresh rakhta hai jab tak worker process
        zinda hai aur job running hai; worker mare (restart/OOM) to
        helper bhi ruk jata hai aur resume kaam karta hai. */
    public static function spawnHeartbeat(int $jobId): void {
        if (self::$spawnDisabled || PHP_SAPI !== 'cli') return;
        $php = (PHP_BINARY !== '' ? PHP_BINARY : 'php');
        $log = APP_ROOT . '/storage/fetch-jobs.log';
        if (!is_dir(dirname($log))) @mkdir(dirname($log), 0770, true); // fix352: log dir na ho to redirect fail, worker start hi nahi hota
        $cmd = escapeshellarg($php) . ' ' . escapeshellarg(APP_ROOT . '/bin/fetch-heartbeat.php')
            . ' ' . escapeshellarg((string)$jobId)
            . ' ' . escapeshellarg((string)getmypid())
            . ' >> ' . escapeshellarg($log) . ' 2>&1 &';
        try { @exec($cmd, $out, $code); } catch (Throwable) {}
    }

    /** fix249: username is workspace ke active feed pool mein hai? */
    private static function isPoolAccount(int $wsId, string $username): bool {
        try {
            $st = Database::pdo()->prepare(
                "SELECT COUNT(*) FROM feed_pool WHERE workspace_id=? AND LOWER(username)=LOWER(?) AND (status='active' OR (status='retired' AND source='reserve'))"); // fix274 daily reserve: free TikWM route
            $st->execute([$wsId, $username]);
            return (int)$st->fetchColumn() > 0;
        } catch (Throwable) { return false; }
    }

    /** fix249: FREE TikWM-only profile (Apify cap/config fail par
        pool videos phir bhi load hon). Real fetched data hi hai:
        avatar/bio/counts + videos caption/cover/music/counts/
        play_url. Kuch invent nahi hota. */
    private static function tikwmProfile(string $username, int $count = 25): array {
        $posts = TikWmClient::userPosts($username, $count);
        if (!(($posts['ok'] ?? false) === true) || empty($posts['videos'])) {
            return ['ok' => false, 'error' => (string)($posts['error'] ?? 'tikwm_empty')];
        }
        $videos = [];
        $postAvatar = ''; $postName = ''; $postVerified = null;
        foreach ($posts['videos'] as $pv) {
            if (!is_array($pv) || (string)($pv['video_id'] ?? '') === '') continue;
            if ($postAvatar === '' && !empty($pv['author_avatar'])) $postAvatar = (string)$pv['author_avatar'];
            if ($postName === '' && !empty($pv['author_name'])) $postName = (string)$pv['author_name'];
            if ($postVerified === null && is_bool($pv['author_verified'] ?? null)) $postVerified = $pv['author_verified'];
            $v = $pv;
            $v['play_urls'] = !empty($pv['play_url']) ? [(string)$pv['play_url']] : [];
            unset($v['play_url'], $v['author'], $v['author_avatar'], $v['author_name'], $v['author_verified']);
            if (empty($v['video_url'])) $v['video_url'] = 'https://www.tiktok.com/@' . $username . '/video/' . $v['video_id'];
            $videos[] = $v;
        }
        if ($videos === []) return ['ok' => false, 'error' => 'tikwm_empty'];
        // fix336: avatar posts se mil jaye to userInfo call hi nahi
        // (ek call kam = rate-limit aadha, aur info fail honay par
        // avatar khaali reh kar account reject nahi hoga). Info
        // sirf tab jab posts mein avatar na ho.
        $d = [];
        if ($postAvatar === '') {
            $info = TikWmClient::userInfo($username);
            $d = (($info['ok'] ?? false) === true && is_array($info['data'] ?? null)) ? $info['data'] : [];
        }
        if (empty($d['avatar_url']) && $postAvatar !== '') $d['avatar_url'] = $postAvatar;
        if (empty($d['display_name']) && $postName !== '') $d['display_name'] = $postName;
        if (!isset($d['verified']) && $postVerified !== null) $d['verified'] = $postVerified;
        $d['username'] = $username;
        $d['videos'] = $videos;
        $d['_sources'] = ['tikwm_only'];
        return ['ok' => true, 'data' => $d];
    }

    /**
     * Run one job to completion in THIS process (the detached worker
     * calls this; tests call it with stubbed transports). Never
     * throws — every failure lands on the job row as status=failed.
     */
    public static function runJob(int $jobId): void {
        $job = self::findAny($jobId);
        if ($job === null) return;
        if (!self::claim($jobId)) return; // another worker owns it (or it is done)
        self::spawnHeartbeat($jobId); // fix352: long stages mein bhi heartbeat fresh
        // fix341: pichle job ka user-key context kabhi agle job mein
        // na jaye (pool worker sequential jobs chalata hai).
        if (class_exists('UserApiKeys')) UserApiKeys::clearContext();
        set_time_limit(0);
        $deadline = time() + self::MAX_JOB_SECONDS;
        try {
            $wsId = (int)$job['workspace_id'];
            $input = (string)($job['input'] !== '' ? $job['input'] : $job['username']);
            $username = ApifyClient::profileUsername($input);
            // fix249: pool account = LIGHT fetch (actor1 only) +
            // Apify cap/config fail ho to FREE TikWM se profile
            // banta hai, taake Home videos har haal mein load hon.
            // Own/manual profile full fix217 pipeline par rehta hai.
            $isPool = $username !== '' && !FeedService::isOwnUsername($wsId, $username)
                && self::isPoolAccount($wsId, $username);
            // fix279: daily-15 worker ka halka mode (env se). Dec26
            // 08:20 tak sirf 11/15 thay: har account par TikWM fail ->
            // Apify light (~minutes, dead reserve handles par bhi),
            // 10 videos ke cover+disc (20 image fetch), 2 video files
            // x 3 attempts x 90s, aur har job ke baad feed warm-up
            // spawn jo worker se takrata tha. Daily ko sirf EK
            // complete video chahiye: TikWM-only pehle (dead handle
            // ~10s mein skip, Apify sirf jab worker INSIGHT_DAILY_
            // APIFY=1 de), 12 posts, 3 covers/discs, 1 file, 1 attempt
            // (yt-dlp ke andar retries 2 pehle se hain), warm-up/
            // shuffle nahi. Own/manual fetch bilkul waisa hi hai.
            $daily = $isPool && getenv('INSIGHT_DAILY_FETCH') === '1';
            // fix353: MANUAL job (user ne pencil se fetch/refresh
            // kiya — pool-list wala username ho tab bhi) banane walay
            // user ke context mein chalta hai: non-owner strict
            // own-only, owner system keys. SYSTEM job (daily-15/
            // pool/Home replenish) par context kabhi set nahi hota,
            // owner system keys hi chalti hain — editor ke Home
            // kholne se us ki quota system kaam mein nahi lagti.
            $isSystemJob = (string)($job['origin'] ?? 'manual') === 'system' || $daily;
            if (!$isSystemJob && class_exists('UserApiKeys')) {
                $jobUid = (int)($job['user_id'] ?? 0);
                UserApiKeys::useContext($wsId, $jobUid);
                // Defense-in-depth gate: route pehle hi rokta hai,
                // lekin job kisi aur raaste se bana ho / keys baad
                // mein gayab hon to Apify call se PEHLE ruk jao —
                // owner credits par kabhi fetch nahi.
                $keyErr = UserApiKeys::requiredError($wsId, $jobUid,
                    UserApiKeys::roleOf($wsId, $jobUid));
                if ($keyErr !== null) {
                    self::fail($jobId, 'api_keys_required');
                    UserApiKeys::clearContext();
                    return;
                }
            }
            self::progress($jobId, 'fetching', 0, 0, 0);
            // fix270: daily pool pehle FREE TikWM, phir capped light
            // Apify fallback — 15/day Apify-first monthly free cap
            // ~3 din mein khatam kar deta. Own profile unchanged.
            if ($isPool) {
                $res = self::tikwmProfile($username, $daily ? 12 : 25);
                if (!($res['ok'] ?? false) && (!$daily || getenv('INSIGHT_DAILY_APIFY') === '1'))
                    $res = ApifyClient::fetchProfileLight($input);
            } else {
                $res = ApifyClient::fetchProfile($input);
            }
            if (!($res['ok'] ?? false)) {
                self::fail($jobId, (string)($res['error'] ?? 'fetch_failed'));
                if (class_exists('UserApiKeys')) UserApiKeys::clearContext();
                return;
            }
            $d = $res['data'];
            // p9corr second sources (same as the old synchronous
            // route): TikWM fills what Apify did not return; Novi
            // backs it up when TikWM fails or leaves a core field
            // empty. Never throws. The attribution (which source
            // supplied each field, which second source failed and
            // why) is logged here and stored on the review — job 37
            // proved the need: nobody could tell from the job
            // whether Novi ran or 402'd.
            self::progress($jobId, 'enriching', 0, 0, 0);
            $attribution = null;
            if (in_array('tikwm_only', (array)($d['_sources'] ?? []), true)) {
                $attribution = ['field_sources' => [], 'source_status' => ['tikwm' => 'ok', 'apify' => 'skipped']];
            } else {
                $d = ProfileService::enrichFromSecondSources($d, $username, $tkCalled, $nvCalled, $attribution);
            }
            error_log('Insight Studio fetch job ' . $jobId . ': @' . $username . ' — sources ' . json_encode($attribution));
            // Avatar + grid covers (same pattern as the old route).
            self::progress($jobId, 'covers', 0, 0, 0);
            $avatarPath = '';
            if (!empty($d['avatar_url'])) {
                // fix44: retry the avatar download (3 attempts) — the
                // old single attempt left every pool profile with only
                // the expiring remote URL when it failed, so the rail
                // showed a silhouette for every reel.
                $avatarPath = ThumbnailStore::fetchAvatarToStorage((string)$d['avatar_url'], $daily ? 1 : 3, self::$avatarFetcher) ?? ''; // fix336 daily: remote avatar URL completeness ke liye kaafi, 3 retries subah khaati theen
            }
            $videos = $d['videos'] ?? [];
            $dlOk = 0; $discOk = 0;
            foreach ($videos as $vi => &$v) {
                // fix249: pool par sirf pehle 10 covers/disc local;
                // baaki cover_url remote fallback se show hote hain.
                if ($isPool && $vi >= ($daily ? 1 : 10)) { $v['cover_path'] = ''; $v['music_cover_path'] = ''; continue; } // fix336 daily: sirf pehli cover/disc local, baaki remote URL completeness deta hai
                $v['cover_path'] = '';
                if (!empty($v['cover_url'])) {
                    // fix67: the cover download runs through the test
                    // seam when set (same pattern as the avatar
                    // fetcher above) so the suite can stub it.
                    $p = self::$coverFetcher !== null
                        ? (self::$coverFetcher)((string)$v['cover_url'])
                        : ThumbnailStore::fetchToStorage((string)$v['cover_url'], 0);
                    if ($p !== null) { $v['cover_path'] = $p; $dlOk++; }
                }
                // fix67 (2026-12-09): the REAL music-disc cover —
                // the image on the spinning disc in the feed/player
                // rail, NOT the video cover — stored as a file like
                // the thumbnail, so the disc shows the real cover
                // reliably (the remote URL can 403/expire). '' when
                // the source gave no disc cover: the empty spinning
                // disc is the honest fallback.
                $v['music_cover_path'] = '';
                if (!empty($v['music_cover'])) {
                    $mp = self::$coverFetcher !== null
                        ? (self::$coverFetcher)((string)$v['music_cover'])
                        : ThumbnailStore::fetchToStorage((string)$v['music_cover'], 0);
                    if ($mp !== null) { $v['music_cover_path'] = $mp; $discOk++; }
                }
            }
            unset($v);
            error_log('Insight Studio fetch job ' . $jobId . ': @' . $username . ' — ' . count($videos) . ' videos, ' . $dlOk . ' covers stored, ' . $discOk . ' disc covers stored, avatar ' . ($avatarPath !== '' ? 'stored' : 'kept as URL'));
            // Download the TOP videos' files now (the fix36 point):
            // Generate only appears when the latest videos are on
            // disk, so playback after Generate is instant for them.
            // fix66 — only the first TOP_DOWNLOADS videos get a file
            // (see the constant): the lower videos keep their REAL
            // metadata and load on demand in the player. $done counts
            // videos PROCESSED (all 25 at completion — the row's final
            // counts, what fix62's completion write relies on);
            // $fileDone/$fileTotal count FILES, and that is what the
            // 'downloading' progress reports, so the running text
            // reads "Downloading videos — 7 of 10", never "25 of 25".
            $dir = self::videoDownloadDir();
            if (!is_dir($dir)) mkdir($dir, 0770, true);
            $total = count($videos);
            $topDownloads = $isPool ? ($daily ? 3 : self::POOL_TOP_DOWNLOADS) : self::TOP_DOWNLOADS; // fix336 daily: pehli 3 mein se EK file success chahiye (top photo/music-missing ho to account zaya na ho)
            $fileTotal = $daily ? min($total, 1) : min($total, $topDownloads); // fix336 daily ek hi file
            $done = 0; $failed = 0; $failedTitles = []; $fileDone = 0;
            foreach ($videos as $i => &$v) {
                if (!is_array($v)) { $failed++; $done++; continue; }
                $title = (string)($v['title'] ?? ('video ' . ((int)$i + 1)));
                $url = (string)($v['video_url'] ?? '');
                $vid = (string)($v['video_id'] ?? '');
                if ($url === '' && $vid !== '') {
                    $url = 'https://www.tiktok.com/@' . $username . '/video/' . $vid;
                }
                // fix66 — LAZY: below the top TOP_DOWNLOADS, no file
                // is downloaded at all. The video keeps its real
                // metadata (title, counts, caption, music, date,
                // cover) and is marked on_demand: the grid shows it
                // like every other tile, and the player shows an
                // honest tap-to-load that downloads it on demand.
                // Never counted failed, never faked.
                $stored = null;
                if ($i >= $topDownloads || ($daily && $fileDone >= 1)) { // fix336 daily: ek file mil gayi, baaki on-demand
                    $v['local_path'] = '';
                    $v['on_demand'] = true;
                } elseif ($url === '' || !YtDlpDownload::isTikTokUrl($url)) {
                    // No downloadable URL — counted failed honestly,
                    // never faked, never blocking the job.
                    $failed++;
                    $failedTitles[] = $title;
                    $v['local_path'] = '';
                    $done++;
                    self::progress($jobId, 'downloading', $fileDone, $fileTotal, $failed);
                    continue;
                } else {
                    for ($attempt = 1; $attempt <= ($daily ? 1 : self::VIDEO_ATTEMPTS); $attempt++) { // fix279
                        if (time() >= $deadline) break; // bound the job at 15 min (fix62)
                        $stored = YtDlpDownload::download($url, 0, $dir, YtDlpDownload::MAX_BYTES, self::$downloadRunner, null, $daily ? 45 : null); // fix336 daily atka download 45s cap
                        if ($stored !== null) break;
                    }
                    if ($stored !== null) {
                        // download() returns the absolute path for a
                        // custom dir; the web path is /storage/profile-videos/<name>
                        // (same conversion as the on-demand download route).
                        $v['local_path'] = '/storage/profile-videos/' . basename($stored);
                        $fileDone++;
                    } else {
                        $failed++;
                        $failedTitles[] = $title;
                        $v['local_path'] = '';
                    }
                }
                // fix53 (2026-12-08): capture the video's TRUE
                // dimensions from the downloaded file (ffprobe) — the
                // feed sizes from these, never from the cover (covers
                // are not the video's aspect, proven live: 486x648
                // 3:4 covers for 1080x1920 9:16 videos). ffprobe never
                // throws; a failure leaves the fields unset and the
                // feed falls back to cover/metadata. Actor dims
                // (mapItem) survive a failed probe — only a successful
                // probe overwrites them (the file on disk is ground
                // truth). Photo posts have no video file: the cover IS
                // the photo, so its dimensions ARE the content's true
                // aspect — capture those instead.
                if ($stored !== null) {
                    // fix250: dims nice-to-have hain, fetch ka hissa
                    // nahi - missing class/probe error kabhi completed
                    // download ko failed job na banaye (pool worker
                    // mein VideoDims require missing thi, har pool
                    // job isi par mar raha tha, Home khaali tha).
                    try {
                        $dims = class_exists('VideoDims') ? VideoDims::probeFile($stored) : null;
                    } catch (Throwable) { $dims = null; }
                    if ($dims !== null) { $v['video_width'] = $dims[0]; $v['video_height'] = $dims[1]; }
                }
                if (empty($v['video_width']) && !empty($v['is_photo']) && ($v['cover_path'] ?? '') !== '') {
                    [$cw, $ch] = thumb_dims((string)$v['cover_path']);
                    if ($cw && $ch) { $v['video_width'] = $cw; $v['video_height'] = $ch; }
                }
                $done++;
                // fix66 — the running progress reports FILES
                // ($fileDone/$fileTotal), not videos processed: the
                // polling UI reads "Downloading videos — 7 of 10".
                self::progress($jobId, 'downloading', $fileDone, $fileTotal, $failed);
                self::heartbeat($jobId);
            }
            unset($v);
            $review = ProfileService::reviewFromFetch($d, $username, $avatarPath, $videos, $attribution);
            self::complete($jobId, $review, $failedTitles, $done, $total, $failed);
            // fix54: the fetch downloaded this profile's top
            // TOP_DOWNLOADS videos — warm the Home/Friends feed
            // videos (25) in the background too, so the reels play
            // instantly instead of each showing "Loading video…" on
            // first scroll. The warm-up runs detached (one yt-dlp at
            // a time); the fetch job itself stays bounded at 10 min
            // for its own downloads. A second request while one is
            // running is a no-op.
            // fix64 — the warm-up MUST NOT be able to fail the fetch:
            // it runs AFTER complete(), so any throw here (the live
            // job-39 case was Error: Class "FeedWarmupService" not
            // found — bin/fetch-worker.php never required the class —
            // but any future warm-up bug would do the same) lands in
            // runJob's catch, records generic worker_error, and fail()
            // flips the COMPLETED job to failed. The warm-up is a
            // nice-to-have background optimisation, never part of the
            // fetch itself: swallow it and log it.
            try {
                if (!$daily) FeedWarmupService::requestWarmup($wsId); // fix279: daily worker se takrao nahi
            } catch (Throwable $warmupErr) {
                error_log('Insight Studio fetch job ' . $jobId . ' warm-up failed (ignored, fetch is complete): ' . $warmupErr->getMessage());
            }
            // fix67 (2026-12-09) — SHUFFLE ON EVERY PROFILE FETCH:
            // whenever a single-profile fetch completes (new profile
            // OR re-fetch), the CURRENT weekly Home set's 10 videos
            // are randomly REORDERED (the set itself stays the same
            // within the week; the Home videos are NOT re-downloaded
            // — only their order shuffles). A separate clearly-marked
            // function (FeedService::shuffleHomeFeedOrder) so fix66's
            // download work stays untouched. Guarded like the warm-up
            // above: a shuffle failure must never fail a completed
            // fetch (shuffleHomeFeedOrder itself never throws either).
            try {
                if (!$daily) FeedService::shuffleHomeFeedOrder($wsId); // fix279
            } catch (Throwable $shuffleErr) {
                error_log('Insight Studio fetch job ' . $jobId . ' Home shuffle failed (ignored, fetch is complete): ' . $shuffleErr->getMessage());
            }
            // fix66 — the log names files AND on-demand videos, so a
            // later "10/25" can never be misread as a failed fetch.
            $onDemandN = 0;
            foreach ($videos as $lv) { if (is_array($lv) && !empty($lv['on_demand'])) $onDemandN++; }
            if (class_exists('UserApiKeys')) UserApiKeys::clearContext();
            error_log('Insight Studio fetch job ' . $jobId . ': complete @' . $username . ' — ' . $fileDone . '/' . $fileTotal . ' video files downloaded, ' . $onDemandN . ' on demand, ' . $failed . ' failed.');
        } catch (Throwable $e) {
            if (class_exists('UserApiKeys')) UserApiKeys::clearContext();
            error_log('Insight Studio fetch job ' . $jobId . ' failed: ' . $e->getMessage());
            // fix62 — record the classified cause (a PDO failure now
            // names itself on the job instead of the generic
            // 'worker_error'), and never let the fail() write itself
            // throw: if the DB is broken the job simply stays
            // 'running' and sweepStale marks it worker_stopped on the
            // next poll, instead of the worker dying uncaught.
            try {
                self::fail($jobId, self::workerErrorCode($e));
            } catch (Throwable) {
                error_log('Insight Studio fetch job ' . $jobId . ' could not record its failure (database unavailable).');
            }
        }
    }
}
