<?php
declare(strict_types=1);
// fix54 (2026-12-08) — video warm-up: instant playback.
//
// ROOT CAUSE (proven by CDP on the tree, proof/cdp-before.json): a
// reel whose video file is on disk plays in ~0.3s; a reel whose file
// is MISSING shows "Loading video…" for ~20s (a yt-dlp download from
// Render) — and the 2-ahead prewarm queue, one download at a time at
// ~20s each, can never catch a user who scrolls every few seconds
// (after 31s on the page, reels 4–5 were still cold). After EVERY
// deploy storage/profile-videos/ is wiped (ephemeral disk; the git
// backup snapshots uploads/ only), so the 10 Home videos + the
// profile's latest 10 go cold at once — that is the user's four live
// "Loading video…" screenshots.
//
// FIX: a background worker downloads the videos that must be local
// BEFORE the user scrolls to them — fix67 (2026-12-09): today's
// weekly Home set (10) + the own profile's LATEST 10 (20 total —
// the user's "10 Home + 10 profile" per cycle; the profile's lower
// 15 load on demand via tap-to-load, fix66, and Friends shows the
// same 10 as Home, so there is no separate Friends warm-up) — one
// yt-dlp at a time (fix28: concurrent yt-dlp bursts trip TikTok's
// challenge from Render's shared IP). The worker runs:
//   - on boot (docker-entrypoint.sh spawns it after the restore),
//   - after a profile fetch completes (the fetch downloads its own
//     25; the warm-up adds the feed's 10 behind it — the fetch job
//     itself stays bounded at 10 min for its own 25),
//   - on a Home/Friends visit while videos are missing,
//   - from the Admin → Feed button.
// Idempotent: only missing files are attempted, so re-runs are safe.
// A 'running' row older than STALE_SECONDS means the worker died
// (deploy/restart) — a new run may start. The loading state is NOT
// removed as a fallback: a video that genuinely never warmed still
// shows it honestly (never fake playback) — the goal is that state
// almost never appears.
//
// COSTS (honest): 20 videos x ~2–4 MB = ~40–80 MB on the ephemeral
// disk; warm-up downloads are INBOUND to Render (free — the 5 GB/mo
// outbound cap is only Render→phone, unchanged per play); sequential
// 15–30s/video means a full 20-video warm-up takes ~5–10 min, so
// right after a deploy the first reel may still load for a few
// seconds while its download finishes — the system converges to
// instant within ~10 min of boot. Videos are NOT added to the git
// backup (100–200 MB per snapshot would blow GitHub's limits and
// slow every push); re-downloading them is the durable store.
final class FeedWarmupService {
    /** A 'running' row with no progress update for this long is dead. */
    public const STALE_SECONDS = 1800;
    /** One run stops after this long; the rest wait for the next trigger. */
    public const MAX_RUN_SECONDS = 1500;
    /** Attempts per video (a second attempt only when the first failed FAST — same rule as the download route). */
    public const VIDEO_ATTEMPTS = 2;
    /** Fast-failure threshold: a first attempt under this long is retried once. */
    public const FAST_FAIL_SECONDS = 15.0;

    /** Test seam: when set, video downloads run through this runner
        instead of the real yt-dlp binary (same shape as
        YtDlpDownload's $runner). Null = real downloads. */
    public static $downloadRunner = null;
    /** Test seam: override the video directory (tests use a temp dir). */
    public static $videoDir = null;
    /** Test seam: when true, requestWarmup() never spawns a worker —
        the PHP suite drives runJob() with stubbed downloads, and a
        real spawned worker would call real yt-dlp against the
        fixture TikTok URLs. */
    public static bool $spawnDisabled = false;
    /** Test seam: seconds between "is the fetch done yet?" checks
        while the warm-up yields to a running fetch (fix65). Tests
        set it to 1 so the wait branches run in ~seconds. */
    public static int $yieldSleepSeconds = 10;
    /** fix258 test seams: music-cover image store / free TikWM lookup. */
    public static $musicCoverFetcher = null;
    public static $musicInfoFetcher = null;

    public static function videoDir(): string {
        return self::$videoDir ?? (APP_ROOT . '/storage/profile-videos');
    }

    public static function today(): string {
        return date('Y-m-d');
    }

    // ---- targets ---------------------------------------------------------

    /** Per-request memo: targets + profiles are scanned once per
        (workspace, day) — status() is called on every Home/Friends
        visit, and a full re-scan per call would decode every profile's
        videos JSON ~14 times per page load. Statics live only for
        one request (web) or one worker run (CLI); a warm-up that
        downloads a file mid-run re-resolves through the DB, never
        through this cache. */
    private static array $targetsCache = [];
    private static array $profilesCache = [];

    /** Profiles by id, videos decoded (one scan, shared by the helpers). */
    private static function profilesById(int $wsId): array {
        if (!isset(self::$profilesCache[$wsId])) {
            $out = [];
            foreach (FeedService::allProfiles($wsId) as $p) $out[(int)$p['id']] = $p;
            self::$profilesCache[$wsId] = $out;
        }
        return self::$profilesCache[$wsId];
    }

    /** True when $local names a file that is actually on disk. */
    public static function localOnDisk(string $local): bool {
        if ($local === '' || !str_starts_with($local, '/storage/profile-videos/')) return false;
        $fname = substr($local, strlen('/storage/profile-videos/'));
        if (!preg_match('#^[A-Za-z0-9._-]+$#', $fname)) return false;
        return is_file(self::videoDir() . '/' . $fname);
    }

    /**
     * The current local file for one (profile, index) video: the
     * profile's own videos JSON first (setVideoLocalPath keeps it
     * current), else the freshest same-username row carrying the SAME
     * video_id/video_url (same pattern as refreshAvatars). Returns
     * '' when no local file exists on disk.
     */
    private static function resolveLocal(array $byId, int $profileId, int $index, string $videoId, string $videoUrl): string {
        $p = $byId[$profileId] ?? null;
        if ($p !== null) {
            $vs = is_array($p['videos'] ?? null) ? $p['videos'] : [];
            $local = (string)($vs[$index]['local_path'] ?? '');
            if (self::localOnDisk($local)) return $local;
        }
        $key = $videoId !== '' ? $videoId : $videoUrl;
        if ($key === '') return '';
        return self::adoptLocal($byId, $key);
    }

    /**
     * The freshest same-video local file on disk anywhere in the
     * workspace (another profile's row carrying the same video_id /
     * video_url). allProfiles is id ASC, so the LAST match wins.
     */
    private static function adoptLocal(array $byId, string $key): string {
        $best = '';
        foreach ($byId as $cand) {
            $vs = is_array($cand['videos'] ?? null) ? $cand['videos'] : [];
            foreach ($vs as $v) {
                if (!is_array($v)) continue;
                $k = (string)($v['video_id'] ?? '');
                if ($k === '') $k = (string)($v['video_url'] ?? '');
                if ($k !== $key) continue;
                $local = (string)($v['local_path'] ?? '');
                if (self::localOnDisk($local)) $best = $local;
            }
        }
        return $best;
    }

    /**
     * fix70 — the on-disk local file for one profile video, resolved
     * from the video row the view is rendering: the row's own
     * local_path when the file is actually on disk, else the
     * freshest same-video file on disk in the workspace (another
     * profile's row), else ''. The profile player renders from this
     * — NEVER the raw stored local_path: a deploy wipes
     * storage/profile-videos/, so the stored path can name a file
     * that no longer exists, and the player would set video.src to
     * that dead path (404), burn seconds on expired CDN candidates,
     * then run a full download — the long spinner the user reported.
     * And when the file exists under another profile (the warm-up
     * downloaded it for the newest profile) the player adopts it
     * and plays instantly instead of re-downloading. The row passed
     * in is authoritative (the view renders it); the DB is read
     * only for the cross-profile adoption scan, so a render from a
     * modified row never serves a stale stored path.
     */
    public static function localFor(int $wsId, array $video): string {
        $local = (string)($video['local_path'] ?? '');
        if (self::localOnDisk($local)) return $local;
        $key = (string)($video['video_id'] ?? '');
        if ($key === '') $key = (string)($video['video_url'] ?? '');
        if ($key === '') return '';
        return self::adoptLocal(self::profilesById($wsId), $key);
    }

    /** Today's stored feed payloads (home + friends); builds them when absent. */
    private static function feedPayloadItems(int $wsId, string $day): array {
        $out = [];
        foreach (['home', 'friends'] as $kind) {
            $items = FeedService::feedItems($wsId, $kind, $day);
            foreach ($items as $it) if (is_array($it)) $out[] = $it;
        }
        return $out;
    }

    /**
     * Everything that must be local for instant playback: today's
     * feed (the weekly Home set, 10 — Friends is the same 10, so the
     * feed targets dedupe to 10) + the own profile's LATEST 10
     * videos (fix67: the instantly-playing set; the lower 15 load on
     * demand via tap-to-load, fix66). Each target: kind, profile_id,
     * index, video_id, video_url, label. Photo posts carry no video
     * and are skipped; a video with neither video_id nor video_url
     * cannot be downloaded and is skipped (counted 'skipped' by the
     * run, never faked).
     */
    public static function targets(int $wsId, ?string $day = null): array {
        $day ??= self::today();
        $ck = $wsId . '|' . $day;
        if (isset(self::$targetsCache[$ck])) return self::$targetsCache[$ck];
        $byId = self::profilesById($wsId);
        $targets = [];
        $seen = [];
        $add = function (string $kind, int $pid, int $idx, string $vid, string $url, string $label) use (&$targets, &$seen): void {
            $k = $pid . ':' . $idx;
            if (isset($seen[$k])) return;
            $seen[$k] = true;
            $targets[] = ['kind' => $kind, 'profile_id' => $pid, 'index' => $idx,
                'video_id' => $vid, 'video_url' => $url, 'label' => $label];
        };
        foreach (self::feedPayloadItems($wsId, $day) as $it) {
            $pid = (int)($it['profile_id'] ?? 0);
            $idx = (int)($it['video_index'] ?? 0);
            if ($pid <= 0) continue;
            $add('feed', $pid, $idx, (string)($it['video_id'] ?? ''), (string)($it['video_url'] ?? ''),
                '@' . (string)($it['author_username'] ?? '') . ' #' . ($idx + 1));
        }
        $own = FeedService::ownProfile($wsId);
        if ($own !== null) {
            $oid = (int)$own['id'];
            $videos = is_array($own['videos'] ?? null) ? $own['videos'] : [];
            foreach ($videos as $i => $v) {
                if (!is_array($v) || !empty($v['is_photo'])) continue;
                // fix66 — the fetch downloads files only for the top
                // TOP_DOWNLOADS videos; a lower video's file is NOT
                // a warm-up target (it loads on demand in the player
                // when tapped, and only then). A lower video that was
                // already downloaded on demand is already on disk, so
                // skipping it here loses nothing.
                if ((int)$i >= FetchJobService::TOP_DOWNLOADS) continue;
                $vid = (string)($v['video_id'] ?? '');
                $url = (string)($v['video_url'] ?? '');
                if ($vid === '' && $url === '') continue;
                $add('profile', $oid, (int)$i, $vid, $url, '@' . (string)($own['username'] ?? '') . ' #' . ((int)$i + 1));
            }
        }
        self::$targetsCache[$ck] = $targets;
        return $targets;
    }

    /** Targets whose file is NOT on disk right now. */
    public static function missingTargets(int $wsId, ?string $day = null): array {
        $day ??= self::today();
        $byId = self::profilesById($wsId);
        $out = [];
        foreach (self::targets($wsId, $day) as $t) {
            $local = self::resolveLocal($byId, (int)$t['profile_id'], (int)$t['index'], (string)$t['video_id'], (string)$t['video_url']);
            if ($local === '') $out[] = $t;
        }
        return $out;
    }

    /** fix128: permanent on-phone set = weekly Home 10 + own profile
        top 10. Only files actually on disk are returned; missing
        targets trigger the existing server warm-up, never a fake URL. */
    public static function permanentVideoUrls(int $wsId, ?string $day = null): array {
        $day ??= self::today();
        $byId = self::profilesById($wsId);
        $urls = []; $feed = 0; $profile = 0; $missing = 0;
        foreach (self::targets($wsId, $day) as $t) {
            $local = self::resolveLocal($byId, (int)$t['profile_id'], (int)$t['index'], (string)$t['video_id'], (string)$t['video_url']);
            if ($local === '') { $missing++; continue; }
            if (!in_array($local, $urls, true)) $urls[] = $local;
            if (($t['kind'] ?? '') === 'profile') $profile++; else $feed++;
        }
        return ['urls' => $urls, 'feed_ready' => $feed, 'profile_ready' => $profile,
            'ready' => count($urls), 'total' => count(self::targets($wsId, $day)), 'missing' => $missing];
    }

    /** Live readiness: [ready, total, missing] for today. */
    public static function readiness(int $wsId, ?string $day = null): array {
        $day ??= self::today();
        $targets = self::targets($wsId, $day);
        $missing = self::missingTargets($wsId, $day);
        $total = count($targets);
        return ['ready' => $total - count($missing), 'total' => $total, 'missing' => count($missing)];
    }


    /** fix258: Home set items jin ka disc cover local/remote dono
        missing hai, ya remote hai lekin local file nahi (permanent
        cache ke liye local store chahiye). */
    public static function missingMusicCoverTargets(int $wsId, ?string $day=null): array {
        $day ??= self::today();
        $items=FeedService::feedItems($wsId,'home',$day);
        $out=[]; $seen=[];
        foreach($items as $it){
            $path=(string)($it['music_cover_path']??'');
            if($path!=='' && thumb_src($path)!=='') continue;
            $key=(int)($it['profile_id']??0).':'.(int)($it['video_index']??0);
            if(isset($seen[$key]))continue; $seen[$key]=true;
            $out[]=['profile_id'=>(int)($it['profile_id']??0),'index'=>(int)($it['video_index']??0),
                'video_id'=>(string)($it['video_id']??''),'video_url'=>(string)($it['video_url']??''),
                'author_username'=>(string)($it['author_username']??''),
                'music'=>(string)($it['music']??''),'music_id'=>(string)($it['music_id']??''),
                'music_cover'=>(string)($it['music_cover']??'')];
        }
        return $out;
    }

    /** fix258: blank disc heal — stored candidate pehle (render
        refresh), phir remote local-store, phir FREE TikWM one-video
        music cover. Apify spend/fake image kabhi nahi. */
    public static function healMusicCovers(int $wsId, ?string $day=null): array {
        $day ??= self::today(); $healed=0; $failed=0;
        foreach(self::missingMusicCoverTargets($wsId,$day) as $t){
            try{
                $remote=trim((string)$t['music_cover']); $musicId=trim((string)$t['music_id']);
                $music=trim((string)$t['music']);
                if($remote===''){
                    $url=(string)$t['video_url'];
                    if($url==='' && $t['video_id']!=='' && $t['author_username']!=='')
                        $url='https://www.tiktok.com/@'.$t['author_username'].'/video/'.$t['video_id'];
                    if($url!==''){
                        $res=self::$musicInfoFetcher!==null ? (self::$musicInfoFetcher)($url) : TikWmClient::videoInfo($url);
                        $d=is_array($res['data']??null)?$res['data']:[];
                        if(($res['ok']??false)===true){
                            $remote=trim((string)($d['music_cover']??''));
                            if($musicId==='')$musicId=trim((string)($d['music_id']??''));
                            if($music==='')$music=trim((string)($d['music']??''));
                        }
                    }
                }
                if($remote===''){ $failed++; continue; }
                $path=self::$musicCoverFetcher!==null ? (self::$musicCoverFetcher)($remote)
                    : ThumbnailStore::fetchToStorage($remote,0);
                if($path===null || $path===''){ $failed++; continue; }
                $profile=ProfileService::find($wsId,(int)$t['profile_id']);
                if($profile===null){$failed++;continue;}
                $videos=is_array($profile['videos']??null)?$profile['videos']:[];
                $idx=(int)$t['index'];
                if(!isset($videos[$idx])||!is_array($videos[$idx])){$failed++;continue;}
                $videos[$idx]['music_cover']=$remote;
                $videos[$idx]['music_cover_path']=$path;
                if($musicId!=='')$videos[$idx]['music_id']=$musicId;
                if(trim((string)($videos[$idx]['music']??''))===''&&$music!=='')$videos[$idx]['music']=$music;
                Database::pdo()->prepare('UPDATE profiles SET videos=? WHERE id=? AND workspace_id=?')
                    ->execute([json_encode(array_values($videos)),(int)$t['profile_id'],$wsId]);
                FeedService::clearAllProfilesCache(); unset(self::$profilesCache[$wsId]);
                $healed++;
            }catch(Throwable){$failed++;}
        }
        if($healed>0){
            try{FeedService::invalidateToday($wsId,$day);}catch(Throwable){}
            try{Backup::requestBackup();}catch(Throwable){}
        }
        return ['healed'=>$healed,'failed'=>$failed];
    }

    // ---- run rows ----------------------------------------------------------

    public static function latestRun(int $wsId, ?string $day = null): ?array {
        $day ??= self::today();
        $st = Database::pdo()->prepare(
            'SELECT * FROM video_warmups WHERE workspace_id=? AND day=? ORDER BY id DESC LIMIT 1');
        $st->execute([$wsId, $day]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /** A fresh (non-stale) running row, or null. */
    public static function runningRun(int $wsId, ?string $day = null): ?array {
        $run = self::latestRun($wsId, $day);
        if ($run === null || ($run['status'] ?? '') !== 'running') return null;
        $updated = strtotime((string)($run['updated_at'] ?? ''));
        if ($updated === false || (time() - $updated) > self::STALE_SECONDS) return null;
        return $run;
    }

    /** Close stale 'running' rows (worker died) as finished, honestly. */
    public static function sweepStale(int $wsId): void {
        Database::pdo()->prepare(
            "UPDATE video_warmups SET status='finished', finished_at=datetime('now'), error='worker stopped before finishing', updated_at=datetime('now')
             WHERE workspace_id=? AND status='running'
             AND updated_at < datetime('now', '-" . self::STALE_SECONDS . " seconds')")
            ->execute([$wsId]);
    }

    /** Claim a run row (null when a fresh run is already running). */
    private static function claimRun(int $wsId, string $day, int $total, int $ready): ?int {
        if (self::runningRun($wsId, $day) !== null) return null;
        $pdo = Database::pdo();
        $st = $pdo->prepare(
            "INSERT INTO video_warmups (workspace_id, day, status, total, done) VALUES (?,?,'running',?,?)");
        $st->execute([$wsId, $day, $total, $ready]);
        return (int)$pdo->lastInsertId();
    }

    private static function progress(int $runId, int $done, int $failed, int $skipped): void {
        Database::pdo()->prepare(
            "UPDATE video_warmups SET done=?, failed=?, skipped=?, updated_at=datetime('now') WHERE id=?")
            ->execute([$done, $failed, $skipped, $runId]);
    }

    private static function finishRun(int $runId, string $error = ''): void {
        Database::pdo()->prepare(
            "UPDATE video_warmups SET status='finished', finished_at=datetime('now'), error=?, updated_at=datetime('now') WHERE id=?")
            ->execute([$error, $runId]);
    }

    /** Latest run + live readiness (what the Admin page renders). */
    public static function status(int $wsId, ?string $day = null): array {
        $day ??= self::today();
        $r = self::readiness($wsId, $day);
        return $r + ['run' => self::latestRun($wsId, $day), 'running' => self::runningRun($wsId, $day) !== null];
    }

    // ---- spawning ------------------------------------------------------------

    /** Fire-and-forget: spawn the detached warm-up worker. False only
        when exec() itself is unavailable. The worker exits at once
        when another warm-up holds the lock, so duplicate spawns are
        harmless; a marker file (120s) avoids spawning on every visit
        while the worker is starting up and has not claimed its row. */
    public static function requestWarmup(int $wsId): bool {
        if (self::$spawnDisabled) return false;
        $dir = self::videoDir();
        if (is_dir($dir)) {
            $marker = $dir . '/.feed-warmup-spawned';
            if (is_file($marker) && (time() - (int)@filemtime($marker)) < 120) return true;
            @file_put_contents($marker, (string)time());
        }
        $php = (PHP_BINARY !== '' ? PHP_BINARY : 'php');
        $log = APP_ROOT . '/storage/feed-warmup.log';
        $cmd = escapeshellarg($php) . ' ' . escapeshellarg(APP_ROOT . '/bin/feed-warmup.php')
            . ' ' . escapeshellarg((string)$wsId)
            . ' >> ' . escapeshellarg($log) . ' 2>&1 &';
        try {
            @exec($cmd, $out, $code);
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** Visit trigger: spawn only when videos are actually missing and
        no fresh warm-up is running. One cheap check per Home/Friends
        visit; a no-op when everything is already warm. */
    public static function maybeRequestWarmup(int $wsId): bool {
        // fix344 instant: missing-scan (saare profiles decode + feed +
        // file checks) har Home/Friends/Profile request par chalti thi
        // aur page ko slow karti thi. Ab 180s mein ek dafa scan; worker
        // chal raha ho ya files ready hon to scan waisay hi bekaar tha.
        // Throttle file na ban sakay to purana behaviour (scan har dafa).
        try {
            $stamp = APP_ROOT . '/storage/.warmup-check-' . $wsId;
            if (is_file($stamp) && time() - (int)@filemtime($stamp) < 180) return false;
            if (is_dir(dirname($stamp))) @touch($stamp);
        } catch (Throwable) {}
        $day = self::today();
        if (self::runningRun($wsId, $day) !== null) return false;
        // fix65 — never spawn a warm-up while a fetch is running: the
        // two would download concurrently (two yt-dlp processes) and
        // the 512 MB container OOMs. The fetch's own completion
        // spawns the warm-up after it finishes (runJob, fix64), so
        // the videos still warm — just after the fetch, not during.
        if (FetchJobService::hasRunningJob($wsId)) return false;
        if (self::missingTargets($wsId, $day) === [] && self::missingMusicCoverTargets($wsId, $day) === []) return false;
        return self::requestWarmup($wsId);
    }

    /**
     * fix65 — wait until no fetch job is running for this workspace
     * (or $deadline passes). Returns true when the coast is clear,
     * false when the deadline hit while a fetch was still running.
     * Heartbeats the warm-up run row while waiting so it never goes
     * stale. A fetch job whose worker died is swept stale first
     * (FetchJobService::sweepStale, 180 s without a heartbeat), so a
     * dead fetch unblocks the warm-up within ~3 minutes instead of
     * blocking it for the whole run.
     */
    public static function waitForFetchIdle(int $wsId, int $deadline, ?int $runId = null, int $done = 0, int $failed = 0, int $skipped = 0): bool {
        while (FetchJobService::hasRunningJob($wsId)) {
            if (time() >= $deadline) return false;
            if ($runId !== null) self::progress($runId, $done, $failed, $skipped);
            $remain = $deadline - time();
            if ($remain <= 0) return false;
            sleep(min(max(1, self::$yieldSleepSeconds), $remain));
        }
        return true;
    }

    // ---- downloading -----------------------------------------------------------

    /**
     * Download ONE target video into storage/profile-videos/ and
     * record its local_path on the profile row. Returns:
     * 'ready' (already on disk), 'downloaded', 'failed', 'skipped'
     * (another request is downloading this video right now — the file
     * will appear via that request), or 'no_url' (nothing to download
     * from — counted skipped, never faked). Never throws. Uses the
     * SAME per-video lock file as the on-demand download route, so a
     * warm-up never races a tap-to-play download of the same video.
     */
    public static function warmOne(int $wsId, array $target): string {
        try {
            return self::doWarmOne($wsId, $target);
        } catch (Throwable) {
            return 'failed';
        }
    }

    private static function doWarmOne(int $wsId, array $target): string {
        $pid = (int)($target['profile_id'] ?? 0);
        $idx = (int)($target['index'] ?? 0);
        if ($pid <= 0) return 'failed';
        $dir = self::videoDir();
        if (!is_dir($dir)) mkdir($dir, 0770, true);
        // Already on disk (a concurrent request downloaded it)? Done.
        $byId = self::profilesById($wsId);
        if (self::resolveLocal($byId, $pid, $idx, (string)($target['video_id'] ?? ''), (string)($target['video_url'] ?? '')) !== '') {
            return 'ready';
        }
        $p = ProfileService::find($wsId, $pid);
        if ($p === null) return 'failed';
        $resolved = ProfileService::resolveDownloadVideo($wsId, $p, $idx);
        $url = is_array($resolved) ? (string)($resolved['video_url'] ?? '') : '';
        $vid = is_array($resolved) ? (string)($resolved['video_id'] ?? '') : '';
        if ($url === '' && $vid !== '') {
            $url = 'https://www.tiktok.com/@' . (string)$p['username'] . '/video/' . $vid;
        }
        if ($url === '') return 'no_url';
        // Per-video lock (same file as the download route): a second
        // request for the SAME video skips instead of spawning a
        // duplicate yt-dlp — fix28 proved concurrent yt-dlp bursts
        // trip TikTok's challenge from Render's shared IP.
        $lockPath = $dir . '/.dl-' . $pid . '-' . $idx . '.lock';
        $lockFp = fopen($lockPath, 'c');
        $haveLock = $lockFp !== false && flock($lockFp, LOCK_EX | LOCK_NB);
        if (!$haveLock) {
            if ($lockFp !== false) fclose($lockFp);
            return 'skipped';
        }
        try {
            $t0 = microtime(true);
            $stored = YtDlpDownload::download($url, $pid, $dir, YtDlpDownload::MAX_BYTES, self::$downloadRunner);
            if ($stored === null && (microtime(true) - $t0) < self::FAST_FAIL_SECONDS) {
                sleep(3);
                $stored = YtDlpDownload::download($url, $pid, $dir, YtDlpDownload::MAX_BYTES, self::$downloadRunner);
            }
        } finally {
            if ($lockFp !== false) { flock($lockFp, LOCK_UN); fclose($lockFp); }
        }
        if ($stored === null) return 'failed';
        $webPath = '/storage/profile-videos/' . basename($stored);
        ProfileService::setVideoLocalPath($wsId, $pid, $idx, $webPath);
        // The DB row changed — drop the memoized profile map, or a
        // second missingTargets()/readiness() in the SAME request
        // (and the run's own progress) still sees the old videos
        // JSON and re-reports this video as missing.
        unset(self::$profilesCache[$wsId]);
        return 'downloaded';
    }

    /**
     * Run one warm-up to completion in THIS process (the detached
     * worker calls this; tests call it with a stubbed runner).
     * Sequential, one yt-dlp at a time; bounded by $maxSeconds —
     * past the bound the run finishes honestly with the rest still
     * missing (the next trigger retries them). Returns the result
     * counts. Never throws.
     */
    public static function runWarmup(int $wsId, ?string $day = null, int $maxSeconds = self::MAX_RUN_SECONDS): array {
        $day ??= self::today();
        set_time_limit(0);
        $deadline = time() + $maxSeconds;
        try {
            self::sweepStale($wsId);
            $targets = self::targets($wsId, $day);
            $total = count($targets);
            $missing = self::missingTargets($wsId, $day);
            $done = $total - count($missing);
            $failed = 0; $skipped = 0;
            if ($missing === []) {
                if (FetchJobService::hasRunningJob($wsId)) {
                    return ['ok' => false, 'total' => $total, 'done' => $done, 'failed' => 0, 'skipped' => 0, 'ran' => false, 'error' => 'fetch_running'];
                }
                $coverHeal = self::healMusicCovers($wsId, $day); // fix258 blank disc
                return ['ok' => true, 'total' => $total, 'done' => $done, 'failed' => 0, 'skipped' => 0,
                    'ran' => $coverHeal['healed'] > 0, 'music_covers_healed' => $coverHeal['healed']];
            }
            // fix65 — never START downloading while a fetch job is
            // running: the two workers would each hold a PHP process
            // + a yt-dlp process (~83 MB each) on top of ~200 MB of
            // Apache children, and the 512 MB container OOMs (live
            // crash loop after deploy #47: warm-up + job 40 fetch
            // concurrently, 5 crashes in 13 min). No run row is
            // claimed here, so the next trigger retries cleanly; the
            // fetch's own completion spawns the warm-up after it
            // finishes (runJob, fix64).
            if (FetchJobService::hasRunningJob($wsId)) {
                return ['ok' => false, 'total' => $total, 'done' => $done, 'failed' => 0, 'skipped' => 0, 'ran' => false, 'error' => 'fetch_running'];
            }
            $runId = self::claimRun($wsId, $day, $total, $done);
            if ($runId === null) {
                return ['ok' => false, 'total' => $total, 'done' => $done, 'failed' => 0, 'skipped' => 0, 'ran' => false, 'error' => 'already_running'];
            }
            $coverHeal = self::healMusicCovers($wsId, $day); // fix258
            $cutShort = false;
            foreach ($missing as $t) {
                if (time() >= $deadline) { $cutShort = true; break; }
                // fix65 — yield to a fetch that started mid-run: wait
                // (heartbeat the run row while waiting) until it
                // clears or the deadline hits; never download
                // alongside it. The fetch downloads its own 25; the
                // warm-up resumes behind it. A fetch that never
                // clears cuts the run short honestly (the next
                // trigger retries the rest).
                if (!self::waitForFetchIdle($wsId, $deadline, $runId, $done, $failed, $skipped)) { $cutShort = true; break; }
                $r = self::warmOne($wsId, $t);
                if ($r === 'downloaded' || $r === 'ready') $done++;
                elseif ($r === 'failed') $failed++;
                else $skipped++;
                self::progress($runId, $done, $failed, $skipped);
            }
            self::finishRun($runId, $cutShort ? 'stopped early: time bound reached — the rest warm on the next run' : '');
            error_log('Insight Studio feed warm-up: workspace ' . $wsId . ' day ' . $day . ' — ' . $done . '/' . $total . ' ready, ' . $failed . ' failed, ' . $skipped . ' skipped.');
            return ['ok' => true, 'total' => $total, 'done' => $done, 'failed' => $failed, 'skipped' => $skipped, 'ran' => true, 'music_covers_healed' => $coverHeal['healed'] ?? 0];
        } catch (Throwable $e) {
            error_log('Insight Studio feed warm-up failed: ' . $e->getMessage());
            return ['ok' => false, 'total' => 0, 'done' => 0, 'failed' => 0, 'skipped' => 0, 'ran' => false, 'error' => 'worker_error'];
        }
    }
}
