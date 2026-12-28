<?php
declare(strict_types=1);
// fix251 (2026-12-16) — Admin "10 video links" Home setup.
// User ka seedha system: Admin -> Feed & Pool page ke SAB SE UPAR
// section mein 10 TikTok video links paste karo, "Fetch videos"
// click karo — har video full data ke saath fetch ho (caption,
// counts, cover, author avatar, music + music cover), video file
// download ho, aur wohi 10 videos Home/Friends ka weekly set ban
// jayen taake Home open karte hi instantly play hon, scrolling ho.
// Profile fetch se is ka koi lena dena nahi: Home/Friends hamesha
// ready rahen, chahe profile fetch ho ya na ho, key nayi ho ya
// purani, deploy ho ya na ho (set DB mein stored hai, backup mein
// jata hai, deploy ke baad warm-up files dobara download kar deta
// hai).
//
// Fetch order per link: pehle FREE TikWM /video/info (fast; author,
// caption, counts, cover, music+cover, play URL) + /user/info
// (avatar, display name, followers...). TikWM fail ho to Apify
// single-video fetch (fix217 pipeline: 2 actors + comments sample).
// Kuch invent nahi hota — jo source de wahi store hota hai.
//
// Har fetched video apne author ke profile row mein store hoti hai
// (existing profile mein merge — same video_id replace, nayi video
// append; profile na ho to createFromReview se banta hai, bilkul
// pool profiles ki tarah) kyunke feed items profile_id+video_index
// se bante hain aur refresh* (avatar/counts/local_path) profile row
// se hi parhte hain. Video file storage/profile-videos/ mein
// download hoti hai (yt-dlp, 3 attempts) taake play instant ho;
// download fail ho jaye to bhi video set mein rehti hai (play_urls
// stream fallback) aur result mein saaf likha aata hai — kabhi
// fake "downloaded" nahi.
//
// Run background worker mein chalta hai (bin/home-links-fetch.php,
// sequential — ek waqt mein ek download, 512MB container safe) aur
// har link ka result run row par likha jata hai taake Admin page par
// live progress dikhe. Set sirf tab replace hota hai jab kam az kam
// ek video fetch ho jaye; zero success par purana set waisa hi
// rehta hai. Apni (vaultclips9) video Home set mein nahi jati —
// standing rule: own videos sirf Profile mein; result mein note aa
// jata hai.
final class HomeLinksService {
    public const MAX_LINKS = 10;
    /** Running run is se purana ho to dead mana jata hai (worker
        container restart mein mar gaya) aur naya run shuru ho sakta
        hai — purana run failed mark ho jata hai. */
    public const STALE_SECONDS = 1800;
    private const HOSTS = ['www.tiktok.com', 'tiktok.com', 'm.tiktok.com', 'vm.tiktok.com', 'vt.tiktok.com'];

    // Test seams (null = real). Shapes:
    //  $tikwmVideoFetcher: fn(string $url): array (TikWmClient::videoInfo shape)
    //  $tikwmUserFetcher:  fn(string $username): array (TikWmClient::userInfo shape)
    //  $apifyFetcher:      fn(string $url): array (ApifyClient::fetchVideo shape)
    //  $coverFetcher:      fn(string $url): ?string (stored relative path)
    //  $avatarFetcher:     ThumbnailStore::fetchAvatarToStorage $fetcher shape
    //  $downloadRunner:    YtDlpDownload runner shape
    public static $tikwmVideoFetcher = null;
    public static $tikwmUserFetcher = null;
    public static $apifyFetcher = null;
    public static $coverFetcher = null;
    public static $avatarFetcher = null;
    public static $downloadRunner = null;
    /** Tests mein worker spawn band karne ke liye. */
    public static $spawnDisabled = false;

    /**
     * Paste kiye hue text se video links nikalo: ek line mein ek
     * link (ya text mein kahin bhi URL). Sirf TikTok hosts, dedupe,
     * zyada se zyada MAX_LINKS. Returns
     * ['links'=>[...], 'invalid'=>[...], 'extra'=>int].
     */
    public static function parseLinks(string $text): array {
        $links = []; $invalid = []; $seen = [];
        $tokens = preg_split('/\s+/', trim($text)) ?: [];
        foreach ($tokens as $tok) {
            $tok = trim($tok, " \t\r\n,;\"'()[]<>");
            if ($tok === '') continue;
            if (!preg_match('#^https?://#i', $tok)) { $invalid[] = $tok; continue; }
            $host = strtolower((string)(parse_url($tok, PHP_URL_HOST) ?? ''));
            if (!in_array($host, self::HOSTS, true)) { $invalid[] = $tok; continue; }
            $key = strtolower(rtrim($tok, '/'));
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            $links[] = $tok;
        }
        $extra = max(0, count($links) - self::MAX_LINKS);
        return ['links' => array_slice($links, 0, self::MAX_LINKS),
            'invalid' => $invalid, 'extra' => $extra];
    }

    /** Latest run row (decoded links/results) ya null. */
    public static function latestRun(int $wsId): ?array {
        try {
            $st = Database::pdo()->prepare(
                'SELECT * FROM home_link_runs WHERE workspace_id=? ORDER BY id DESC LIMIT 1');
            $st->execute([$wsId]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable) { return null; }
        if ($row === false) return null;
        $row['links'] = json_decode((string)($row['links'] ?? ''), true) ?: [];
        $row['results'] = json_decode((string)($row['results'] ?? ''), true) ?: [];
        return $row;
    }

    /** Fresh running run (stale nahi) ya null. */
    public static function runningRun(int $wsId): ?array {
        $run = self::latestRun($wsId);
        if ($run === null || ($run['status'] ?? '') !== 'running') return null;
        $upd = strtotime((string)($run['updated_at'] ?? '')) ?: 0;
        if ($upd > 0 && time() - $upd > self::STALE_SECONDS) return null;
        return $run;
    }

    /**
     * Naya run shuru karo + worker spawn karo. Pehle se fresh run
     * chal raha ho to wohi wapas (doosra nahi). Returns
     * ['ok'=>bool,'run_id'=>int,'already'=>bool,'error'=>string].
     */
    public static function startRun(int $wsId, int $userId, array $links): array {
        $links = array_values(array_filter(array_map('strval', $links)));
        if ($links === []) return ['ok' => false, 'run_id' => 0, 'already' => false, 'error' => 'no_links'];
        $running = self::runningRun($wsId);
        if ($running !== null) {
            return ['ok' => true, 'run_id' => (int)$running['id'], 'already' => true, 'error' => ''];
        }
        // Stale running run dead hai — failed mark karo taake page
        // hamesha "running" na dikhaye.
        Database::pdo()->prepare(
            "UPDATE home_link_runs SET status='failed', error='worker_stopped', finished_at=datetime('now'), updated_at=datetime('now')
             WHERE workspace_id=? AND status='running'")
            ->execute([$wsId]);
        Database::pdo()->prepare(
            'INSERT INTO home_link_runs (workspace_id, user_id, status, total, links) VALUES (?,?,?,?,?)')
            ->execute([$wsId, $userId, 'running', count($links), json_encode($links)]);
        $runId = (int)Database::pdo()->lastInsertId();
        if (!self::spawnWorker($runId)) {
            self::finishRun($runId, 'failed', 'worker_spawn_failed');
            return ['ok' => false, 'run_id' => $runId, 'already' => false, 'error' => 'worker_spawn_failed'];
        }
        return ['ok' => true, 'run_id' => $runId, 'already' => false, 'error' => ''];
    }

    public static function spawnWorker(int $runId): bool {
        if (self::$spawnDisabled) return true;
        $php = (PHP_BINARY !== '' ? PHP_BINARY : 'php');
        $log = APP_ROOT . '/storage/home-links.log';
        $cmd = escapeshellarg($php) . ' ' . escapeshellarg(APP_ROOT . '/bin/home-links-fetch.php')
            . ' ' . escapeshellarg((string)$runId)
            . ' >> ' . escapeshellarg($log) . ' 2>&1 &';
        try {
            @exec($cmd, $out, $code);
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private static function finishRun(int $runId, string $status, string $error = ''): void {
        try {
            Database::pdo()->prepare(
                "UPDATE home_link_runs SET status=?, error=?, finished_at=datetime('now'), updated_at=datetime('now') WHERE id=?")
                ->execute([$status, $error, $runId]);
        } catch (Throwable) {}
    }

    private static function saveProgress(int $runId, int $done, int $failed, array $results): void {
        try {
            Database::pdo()->prepare(
                "UPDATE home_link_runs SET done=?, failed=?, results=?, updated_at=datetime('now') WHERE id=?")
                ->execute([$done, $failed, json_encode(array_values($results)), $runId]);
        } catch (Throwable) {}
    }

    /**
     * Ek link fetch karo -> normalized
     * ['ok'=>bool,'error'=>string,'source'=>string,
     *  'author'=>[username,display_name,avatar_url,bio,following,
     *             followers,likes,video_count,verified],
     *  'video'=>[video_id,title,cover_url,play_urls,video_url,
     *            duration_s,views,likes,comments,shares,saves,
     *            posted_at,music,music_cover,region,comments_sample]]
     * TikWM pehle (free/fast), fail par Apify.
     */
    public static function fetchOne(string $link): array {
        $tikwmErr = '';
        try {
            $res = self::$tikwmVideoFetcher !== null
                ? (self::$tikwmVideoFetcher)($link)
                : TikWmClient::videoInfo($link);
        } catch (Throwable $e) { $res = ['ok' => false, 'error' => 'tikwm_exception']; }
        if (($res['ok'] ?? false) === true && is_array($res['data'] ?? null)) {
            $d = $res['data'];
            $author = trim((string)($d['author'] ?? ''));
            if ($author !== '' && (string)($d['video_id'] ?? '') !== '') {
                $video = [
                    'video_id' => (string)$d['video_id'],
                    'title' => (string)($d['title'] ?? ''),
                    'cover_url' => (string)($d['cover_url'] ?? ''),
                    'play_urls' => !empty($d['play_url']) ? [(string)$d['play_url']] : [],
                    'video_url' => (string)($d['video_url'] ?? ('https://www.tiktok.com/@' . $author . '/video/' . $d['video_id'])),
                    'duration_s' => $d['duration_s'] ?? null,
                    'views' => $d['views'] ?? null,
                    'likes' => $d['likes'] ?? null,
                    'comments' => $d['comments'] ?? null,
                    'shares' => $d['shares'] ?? null,
                    'saves' => $d['saves'] ?? null,
                    'posted_at' => $d['posted_at'] ?? null,
                    'music' => (string)($d['music'] ?? ''),
                    'music_cover' => (string)($d['music_cover'] ?? ''),
                    'region' => (string)($d['region'] ?? ''),
                    'comments_sample' => [],
                ];
                // Avatar/display/counts user/info se (video row mein
                // avatar nahi hota).
                $authorData = ['username' => $author, 'display_name' => '', 'avatar_url' => '',
                    'bio' => '', 'following' => null, 'followers' => null, 'likes' => null,
                    'video_count' => null, 'verified' => null];
                try {
                    $info = self::$tikwmUserFetcher !== null
                        ? (self::$tikwmUserFetcher)($author)
                        : TikWmClient::userInfo($author);
                } catch (Throwable) { $info = ['ok' => false]; }
                if (($info['ok'] ?? false) === true && is_array($info['data'] ?? null)) {
                    foreach (['display_name', 'avatar_url', 'bio', 'following', 'followers', 'likes', 'video_count', 'verified'] as $k) {
                        if (array_key_exists($k, $info['data'])) $authorData[$k] = $info['data'][$k];
                    }
                }
                return ['ok' => true, 'error' => '', 'source' => 'tikwm',
                    'author' => $authorData, 'video' => $video];
            }
            $tikwmErr = 'tikwm_incomplete';
        } else {
            $tikwmErr = (string)($res['error'] ?? 'tikwm_failed');
        }
        // Apify fallback (full single-video pipeline).
        try {
            $res2 = self::$apifyFetcher !== null
                ? (self::$apifyFetcher)($link)
                : ApifyClient::fetchVideo($link);
        } catch (Throwable) { $res2 = ['ok' => false, 'error' => 'apify_exception']; }
        if (($res2['ok'] ?? false) === true && is_array($res2['data'] ?? null)) {
            $d = $res2['data'];
            $author = trim((string)($d['author'] ?? ''));
            $vid = (string)($d['video_id'] ?? '');
            if ($author !== '' && $vid !== '') {
                $playUrls = [];
                foreach ((array)($d['video_preview_urls'] ?? []) as $u) {
                    if (is_string($u) && $u !== '') $playUrls[] = $u;
                }
                if ($playUrls === [] && (string)($d['video_preview_url'] ?? '') !== '') {
                    $playUrls[] = (string)$d['video_preview_url'];
                }
                return ['ok' => true, 'error' => '', 'source' => 'apify',
                    'author' => ['username' => $author, 'display_name' => '',
                        'avatar_url' => (string)($d['author_avatar'] ?? ''), 'bio' => '',
                        'following' => null, 'followers' => null, 'likes' => null,
                        'video_count' => null, 'verified' => $d['author_verified'] ?? null],
                    'video' => [
                        'video_id' => $vid,
                        'title' => (string)($d['title'] ?? ''),
                        'cover_url' => (string)($d['thumbnail_url'] ?? ''),
                        'play_urls' => $playUrls,
                        'video_url' => 'https://www.tiktok.com/@' . $author . '/video/' . $vid,
                        'duration_s' => $d['duration_s'] ?? null,
                        'views' => $d['views'] ?? null,
                        'likes' => $d['likes'] ?? null,
                        'comments' => $d['comments'] ?? null,
                        'shares' => $d['shares'] ?? null,
                        'saves' => $d['saves'] ?? null,
                        'posted_at' => $d['posted_at'] ?? null,
                        'music' => (string)($d['music'] ?? ''),
                        'music_cover' => (string)($d['music_cover'] ?? ''),
                        'region' => (string)($d['region'] ?? ''),
                        'video_width' => (int)($d['video_width'] ?? 0),
                        'video_height' => (int)($d['video_height'] ?? 0),
                        'comments_sample' => is_array($d['comments_sample'] ?? null) ? $d['comments_sample'] : [],
                    ]];
            }
            return ['ok' => false, 'error' => 'apify_incomplete (tikwm: ' . $tikwmErr . ')',
                'source' => '', 'author' => [], 'video' => []];
        }
        return ['ok' => false,
            'error' => 'tikwm: ' . $tikwmErr . '; apify: ' . (string)($res2['error'] ?? 'failed'),
            'source' => '', 'author' => [], 'video' => []];
    }

    /**
     * Fetched video ko author profile mein store karo (merge/create)
     * aur feed item wapas do. $video mein cover_path/music_cover_path/
     * local_path pehle se set hon (downloads run() karta hai).
     * Returns ['profile_id'=>int,'video_index'=>int,'item'=>array].
     */
    public static function storeFetched(int $wsId, int $userId, array $author, array $video, string $avatarPath): array {
        $username = trim((string)($author['username'] ?? ''));
        $pdo = Database::pdo();
        $st = $pdo->prepare(
            'SELECT * FROM profiles WHERE workspace_id=? AND LOWER(username)=LOWER(?) ORDER BY id DESC LIMIT 1');
        $st->execute([$wsId, $username]);
        $profile = $st->fetch(PDO::FETCH_ASSOC);
        if ($profile === false) {
            $review = ProfileService::reviewFromFetch([
                'username' => $username,
                'display_name' => (string)($author['display_name'] ?? ''),
                'bio' => (string)($author['bio'] ?? ''),
                'avatar_url' => (string)($author['avatar_url'] ?? ''),
                'following' => $author['following'] ?? null,
                'followers' => $author['followers'] ?? null,
                'likes' => $author['likes'] ?? null,
                'video_count' => $author['video_count'] ?? null,
                'verified' => $author['verified'] ?? null,
            ], $username, $avatarPath, [$video]);
            $pid = ProfileService::createFromReview($wsId, $userId, $review);
            $profile = ProfileService::find($wsId, $pid);
            $index = 0;
            // createFromReview temp videos se grid top-up karta hai;
            // hamari real video index 0 par hi rehti hai — verify.
            $videos = is_array($profile['videos'] ?? null) ? $profile['videos'] : [];
            foreach ($videos as $i => $v) {
                if (is_array($v) && (string)($v['video_id'] ?? '') === (string)$video['video_id']) { $index = (int)$i; break; }
            }
            return ['profile_id' => $pid, 'video_index' => $index,
                'item' => FeedService::itemFromVideo($profile, $videos[$index] ?? $video, $index, false)];
        }
        $pid = (int)$profile['id'];
        $videos = json_decode((string)($profile['videos'] ?? ''), true);
        if (!is_array($videos)) $videos = [];
        $index = null;
        foreach ($videos as $i => $v) {
            if (!is_array($v)) continue;
            if ((string)($v['video_id'] ?? '') === (string)$video['video_id']
                || ((string)($v['video_url'] ?? '') !== '' && (string)($v['video_url'] ?? '') === (string)($video['video_url'] ?? ''))) {
                $index = (int)$i; break;
            }
        }
        if ($index !== null) {
            // Same video dobara: fresh data win, lekin download fail
            // ho to purana local_path/cover aur liked/saved flags
            // kabhi wipe nahi hote.
            $old = $videos[$index];
            foreach (['local_path', 'cover_path', 'music_cover_path'] as $k) {
                if ((string)($video[$k] ?? '') === '' && (string)($old[$k] ?? '') !== '') $video[$k] = $old[$k];
            }
            foreach (['liked', 'saved', 'repostPill'] as $k) {
                if (isset($old[$k])) $video[$k] = $old[$k];
            }
            $videos[$index] = array_merge($old, $video);
        } else {
            $videos[] = $video;
            $index = count($videos) - 1;
        }
        $sets = ['videos=?', "updated_at=datetime('now')"];
        $params = [json_encode(array_values($videos))];
        if ($avatarPath !== '') { $sets[] = 'avatar_path=?'; $params[] = $avatarPath; }
        if ((string)($author['avatar_url'] ?? '') !== '') { $sets[] = 'avatar_url=?'; $params[] = (string)$author['avatar_url']; }
        if ((string)($author['display_name'] ?? '') !== '') { $sets[] = 'display_name=?'; $params[] = (string)$author['display_name']; }
        if (($author['verified'] ?? null) !== null) { $sets[] = 'verified=?'; $params[] = !empty($author['verified']) ? 1 : 0; }
        $params[] = $pid; $params[] = $wsId;
        $pdo->prepare('UPDATE profiles SET ' . implode(', ', $sets) . ' WHERE id=? AND workspace_id=?')
            ->execute($params);
        FeedService::clearAllProfilesCache();
        $profile = ProfileService::find($wsId, $pid);
        $stored = is_array($profile['videos'] ?? null) ? ($profile['videos'][$index] ?? $video) : $video;
        return ['profile_id' => $pid, 'video_index' => $index,
            'item' => FeedService::itemFromVideo($profile, $stored, $index, false)];
    }

    /**
     * Run execute karo (worker process). Sequential: fetch ->
     * cover/avatar/music cover -> video file download -> profile
     * store -> result likho. Akhir mein successes se Home/Friends
     * set replace (FeedService::replaceHomeSet), warm-up request,
     * backup request. Never throws.
     */
    public static function run(int $runId): void {
        set_time_limit(0);
        $st = Database::pdo()->prepare('SELECT * FROM home_link_runs WHERE id=?');
        $st->execute([$runId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row === false) return;
        $wsId = (int)$row['workspace_id'];
        $userId = (int)$row['user_id'];
        $links = json_decode((string)($row['links'] ?? ''), true) ?: [];
        $results = []; $items = []; $done = 0; $failed = 0;
        $dir = FetchJobService::videoDownloadDir();
        if (!is_dir($dir)) @mkdir($dir, 0770, true);
        foreach ($links as $link) {
            $link = (string)$link;
            $result = ['link' => $link, 'status' => 'failed', 'author' => '',
                'downloaded' => false, 'source' => '', 'detail' => ''];
            try {
                $fetched = self::fetchOne($link);
                if (!($fetched['ok'] ?? false)) {
                    $result['detail'] = (string)($fetched['error'] ?? 'fetch_failed');
                    $failed++;
                    $results[] = $result;
                    self::saveProgress($runId, $done, $failed, $results);
                    continue;
                }
                $author = $fetched['author'];
                $video = $fetched['video'];
                $result['author'] = '@' . (string)$author['username'];
                $result['source'] = (string)$fetched['source'];
                // Cover + music cover local store (instant thumbnail/
                // disc, expiring remote URL par depend nahi).
                $video['cover_path'] = '';
                if ((string)($video['cover_url'] ?? '') !== '') {
                    $p = self::$coverFetcher !== null
                        ? (self::$coverFetcher)((string)$video['cover_url'])
                        : ThumbnailStore::fetchToStorage((string)$video['cover_url'], 0);
                    if ($p !== null && $p !== '') $video['cover_path'] = $p;
                }
                $video['music_cover_path'] = '';
                if ((string)($video['music_cover'] ?? '') !== '') {
                    $p = self::$coverFetcher !== null
                        ? (self::$coverFetcher)((string)$video['music_cover'])
                        : ThumbnailStore::fetchToStorage((string)$video['music_cover'], 0);
                    if ($p !== null && $p !== '') $video['music_cover_path'] = $p;
                }
                $avatarPath = '';
                if ((string)($author['avatar_url'] ?? '') !== '') {
                    $avatarPath = ThumbnailStore::fetchAvatarToStorage(
                        (string)$author['avatar_url'], 3, self::$avatarFetcher) ?? '';
                }
                // Video file download — instant play ki shart.
                $video['local_path'] = '';
                $url = (string)($video['video_url'] ?? '');
                $stored = null;
                if ($url !== '' && YtDlpDownload::isTikTokUrl($url)) {
                    for ($attempt = 1; $attempt <= 3 && $stored === null; $attempt++) {
                        $stored = YtDlpDownload::download($url, 0, $dir,
                            YtDlpDownload::MAX_BYTES, self::$downloadRunner);
                    }
                }
                if ($stored !== null) {
                    $video['local_path'] = '/storage/profile-videos/' . basename($stored);
                    $result['downloaded'] = true;
                    try {
                        $dims = class_exists('VideoDims') ? VideoDims::probeFile($stored) : null;
                    } catch (Throwable) { $dims = null; }
                    if ($dims !== null) { $video['video_width'] = $dims[0]; $video['video_height'] = $dims[1]; }
                }
                unset($video['on_demand']);
                $storedProfile = self::storeFetched($wsId, $userId, $author, $video, $avatarPath);
                $isOwn = FeedService::isOwnUsername($wsId, (string)$author['username']); // fix354
                if ($isOwn) {
                    $result['status'] = 'stored_own';
                    $result['detail'] = 'Apni video profile mein store ho gayi; Home set mein own videos nahi aati (sirf Profile mein dikhti hain).';
                } else {
                    $items[] = $storedProfile['item'];
                    $result['status'] = 'ok';
                    $result['detail'] = $result['downloaded']
                        ? 'Fetched + downloaded — Home/Friends set mein hai, instantly play hogi.'
                        : 'Fetched, lekin video file download nahi hui — set mein hai, play par stream/warm-up se load hogi.';
                }
                $done++;
            } catch (Throwable $e) {
                $result['detail'] = 'worker_error: ' . $e->getMessage();
                $failed++;
                error_log('Insight Studio home links run ' . $runId . ': ' . $link . ' failed — ' . $e->getMessage());
            }
            $results[] = $result;
            self::saveProgress($runId, $done, $failed, $results);
        }
        $setCount = 0;
        if ($items !== []) {
            $setCount = FeedService::replaceHomeSet($wsId, $items);
            // Files pehle se downloaded hain; warm-up sirf missing
            // (download-fail wali) ko dobara try karega. Guarded —
            // warm-up fail run ko fail na kare.
            try { FeedWarmupService::requestWarmup($wsId); } catch (Throwable) {}
            // Set + profiles DB mein hain — backup taake deploy ke
            // baad bhi wohi 10 videos wapas aayen.
            try { Backup::requestBackup(); } catch (Throwable) {}
        }
        $status = $items !== [] ? 'finished' : 'failed';
        $error = $items !== [] ? '' : 'no_video_fetched';
        self::saveProgress($runId, $done, $failed, $results);
        self::finishRun($runId, $status, $error);
        error_log('Insight Studio home links run ' . $runId . ': ' . $done . ' ok, '
            . $failed . ' failed, Home set = ' . $setCount . ' videos');
    }
}
