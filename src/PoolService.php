<?php
declare(strict_types=1);
// fix36 (2026-12-08) — fetch + pool round: the feed pool.
//
// The pool is the 29 REAL TikTok accounts the feed draws ONE video
// each from: fix67 (2026-12-09) — Home shows a WEEKLY SET of exactly
// 10 reels (one video from each of 10 pool accounts, replaced once a
// week with a new set from OTHER accounts); Friends shows the SAME 10
// videos as Home (same set, same order) — there is no separate
// Friends set. (Before fix67 the day's 25 was split Home 15 +
// Friends 10 — superseded.) Every account below is a real profile
// from ~/workspace/profile-analytics/analysis/feed-pool-accounts.md — the
// user's 10 picks + 19 Muse-verified European daily posters (verified
// 2026-12-07 from real recent post dates). No invented accounts, no
// invented counts/DPs/captions: a pool account only enters the feed
// once it has been FETCHED as a profile (its real videos, real name,
// real DP, real counts, real caption, real music cover). An account
// with no stored profile contributes nothing — the feed shows ONLY
// pool videos (fix38: the legacy backfill is GONE — the user's own
// videos show only in his Profile, never on Home/Friends — so the
// feed is short until the pool is fetched, never padded with own
// videos).
//
// fix38 (2026-12-08) — the pool fetch AUTO-GENERATES: a completed
// pool job creates its profile at once (PoolService::
// generateCompletedJob, called by bin/pool-fetch.php after each
// runJob). The fix36 design left the review sitting on the job row
// until a human clicked Generate 28 times — the live 28-job pool
// fetch (started 04:34 PKT) produced ZERO pool profiles for exactly
// this reason, and Home/Friends kept serving the stale backfill.
// A completed pool job now also invalidates today's picks, so the
// next feed view rebuilds with the new account in it.
//
// Rotation: feed_shown records every (username, video) the day-pick
// served. Each build picks the NEWEST unshown video per account; when
// an account runs out of unshown videos it cycles to its OLDEST shown
// video (only after exhaustion). A profile re-fetch brings fresh
// video_ids, so the account yields new videos again. The daily pick
// (one 25-video list per day+salt) is cached in feed_pool_days and
// shared by Home and Friends — the split is one shuffle, not two, so
// the two feeds never show the same video on the same day.
//
// Auto-refresh: the pool is retired and replaced on a configurable
// interval (default 14 days — the interval is UNSETTLED with the user
// and must be confirmed before it is treated as agreed). Account
// DISCOVERY (finding new usernames) is a human step — the user sends
// links, the admin pastes them — because the app cannot invent
// accounts: the refresh mechanism retires the old pool, activates the
// supplied accounts, and fetches them; it never invents a username.
final class PoolService {
    /** fix67: the old daily split (Home 15 + Friends 10) is
        superseded by the weekly Home set (FeedService::
        HOME_SET_COUNT = 10; Friends shows the same 10). Kept so the
        daily-pick engine (dailyPicks, still tested) keeps its shape;
        no feed build reads them anymore. */
    public const HOME_COUNT = 15;
    public const FRIENDS_COUNT = 10;
    public const POOL_SIZE = 25;
    /** Inbox contacts from the pool: at most this many rows. */
    public const CONTACT_COUNT = 10;
    public const REFRESH_INTERVAL_DAYS_DEFAULT = 14;
    public const REFRESH_INTERVAL_MIN_DAYS = 1;
    public const REFRESH_INTERVAL_MAX_DAYS = 60;

    /** The seed pool: the user's 10 picks first, then the 19 verified
        European daily posters (feed-pool-accounts.md). 'user' =
        the user's own pick; 'verified' = Muse-verified 2026-12-07. */
    public const ACCOUNTS = [
        ['bandungfootballcom', 'user'],
        ['usatoday', 'user'],
        ['usanetwork', 'user'],
        ['europe1', 'user'],
        ['estherluxey', 'user'],
        ['adorable_caro', 'user'],
        ['elisehoogerdijk', 'user'],
        ['arnaldomangini', 'user'],
        ['paky__official', 'user'],
        ['ornellazocco26', 'user'],
        ['bbcnews', 'verified'],
        ['skynews', 'verified'],
        ['dailymail', 'verified'],
        ['gbnews', 'verified'],
        ['thesun', 'verified'],
        ['itvnews', 'verified'],
        ['thetimes', 'verified'],
        ['dwnews', 'verified'],
        ['tagesschau', 'verified'],
        ['france24', 'verified'],
        ['elpais', 'verified'],
        ['bild', 'verified'],
        ['ladbible', 'verified'],
        ['tntsports', 'verified'],
        ['bundesliga', 'verified'],
        ['seriea', 'verified'],
        ['ligue1', 'verified'],
        ['fifaworldcup', 'verified'],
        ['tiboinshape', 'verified'],
    ];

    /** fix140: per-request memo — seedPool har Inbox/Home request
        mein 2+ dafa chalta tha aur har dafa 29 INSERT OR IGNORE
        WRITE statements (live Inbox TTFB 2.4-2.7s, baqi pages ~1s).
        Ab: ek web GET request mein ek dafa check, aur sirf missing
        accounts insert (aam tor par zero writes). CLI/tests/workers
        (request token nahi) hamesha DB check karte hain. */
    private static array $seededFor = [];
    public static function clearSeedCache(): void { self::$seededFor = []; }

    /** Seed the pool for this workspace (idempotent — existing rows
        kisi bhi status mein hon, dobara insert nahi hote, retired
        account resurrect nahi hota). */
    public static function seedPool(int $wsId): void {
        $token = $GLOBALS['__is_req_token'] ?? null;
        $ck = is_string($token) && $token !== '' ? $token . '|' . $wsId : null;
        if ($ck !== null && isset(self::$seededFor[$ck])) return;
        $st = Database::pdo()->prepare(
            'SELECT username FROM feed_pool WHERE workspace_id=?');
        $st->execute([$wsId]);
        $have = [];
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $u) $have[strtolower((string)$u)] = true;
        $missing = [];
        foreach (self::ACCOUNTS as [$username, $source]) {
            if (!isset($have[strtolower($username)])) $missing[] = [$username, $source];
        }
        // fix254: seed inserts read path par hain — writer lock ho to
        // Home 60s hang/fatal kabhi nahi; fail ho to seeded mark bhi
        // nahi, agli visit dobara seed try karegi.
        $seeded = $missing === [] || Database::bestEffortWrite(static function () use ($wsId, $missing): void {
            $ins = Database::pdo()->prepare(
                'INSERT OR IGNORE INTO feed_pool (workspace_id, username, source, status) VALUES (?,?,?,?)');
            foreach ($missing as [$username, $source]) {
                $ins->execute([$wsId, $username, $source, 'active']);
            }
        }, 'pool seed');
        if ($seeded && $ck !== null) self::$seededFor = [$ck => true];
    }

    /** Active pool accounts, seed order (the user's 10 first). */
    public static function activeAccounts(int $wsId): array {
        self::seedPool($wsId);
        $st = Database::pdo()->prepare(
            'SELECT * FROM feed_pool WHERE workspace_id=? AND status=? ORDER BY id ASC');
        $st->execute([$wsId, 'active']);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** All pool accounts (active + retired), seed order. */
    public static function allAccounts(int $wsId): array {
        self::seedPool($wsId);
        $st = Database::pdo()->prepare(
            'SELECT * FROM feed_pool WHERE workspace_id=? ORDER BY id ASC');
        $st->execute([$wsId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** All pool accounts with their fetched-profile state attached
        (has_profile / profile_id / video_count) — the data the Admin
        → Feed pool table renders. The fetched check is THE SAME one
        the fetch-missing queue uses (missingProfileAccounts →
        freshestProfileFor: a stored profile exists for the username),
        so the table and the queue can never disagree: an account the
        queue skips as "already fetched" also shows as fetched here.
        (fix37: the route used to pass the raw feed_pool rows, which
        carry no has_profile/profile_id/video_count at all, so the
        table showed EVERY account as "not fetched" — including
        @bbcnews after its live fetch + Generate created profile 30.) */
    public static function accountsWithProfiles(int $wsId): array {
        $out = [];
        foreach (self::allAccounts($wsId) as $row) {
            if (($row['source'] ?? '') === 'reserve') continue; // fix274 daily-only, not weekly pool table
            $username = (string)($row['username'] ?? '');
            $p = $username !== '' ? self::freshestProfileFor($wsId, $username) : null;
            $row['has_profile'] = $p !== null;
            $row['profile_id'] = $p !== null ? (int)$p['id'] : null;
            $row['video_count'] = $p !== null ? count(is_array($p['videos'] ?? null) ? $p['videos'] : []) : 0;
            $out[] = $row;
        }
        return $out;
    }

    /** Add one account to the pool (user-supplied link/username).
        Returns false for an invalid username or a duplicate. */
    public static function addAccount(int $wsId, string $username, string $source = 'user'): bool {
        $username = self::normalizeUsername($username);
        if ($username === '') return false;
        if (!in_array($source, ['user', 'verified', 'reserve'], true)) $source = 'user';
        try {
            $st = Database::pdo()->prepare(
                'INSERT INTO feed_pool (workspace_id, username, source, status) VALUES (?,?,?,?)');
            $st->execute([$wsId, $username, $source, 'active']);
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** Retire one account (it stops entering the daily pick). */
    public static function retireAccount(int $wsId, string $username): bool {
        $username = self::normalizeUsername($username);
        if ($username === '') return false;
        $st = Database::pdo()->prepare(
            "UPDATE feed_pool SET status='retired', retired_at=datetime('now') WHERE workspace_id=? AND username=? AND status='active'");
        $st->execute([$wsId, $username]);
        return $st->rowCount() > 0;
    }

    /** Extract a bare TikTok username from a pasted link, @handle or
        bare username. Returns '' when the token is not a plausible
        TikTok username (1–24 chars, letters/digits/._ only). */
    public static function normalizeUsername(string $input): string {
        $s = trim($input);
        if ($s === '') return '';
        // tiktok.com/@user or @user or user — take the part after the last '@'.
        if (str_contains($s, '@')) {
            $s = (string)substr($s, (int)strrpos($s, '@') + 1);
        }
        // Strip a trailing path/query (…/video/123, ?lang=en).
        // (Delimiter ~ : the class contains / and #, so neither / nor # can delimit it.)
        $s = (string)preg_split('~[/?#]~', $s, 2)[0];
        $s = trim($s);
        if (!preg_match('/^[A-Za-z0-9._]{1,24}$/', $s)) return '';
        return strtolower($s);
    }

    /** Parse pasted links/usernames (one per line, comma- or
        space-separated) into ['usernames' => deduped list, seed order
        preserved, capped at 40, 'invalid' => tokens that are not
        plausible TikTok usernames]. Invalid tokens are REPORTED, never
        silently stored — the admin sees exactly which lines were
        skipped. */
    public static function parseUsernames(string $text): array {
        $out = [];
        $invalid = [];
        foreach (preg_split('/[\s,;]+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $tok) {
            $u = self::normalizeUsername((string)$tok);
            if ($u !== '') {
                if (!in_array($u, $out, true)) $out[] = $u;
            } else {
                $invalid[] = (string)$tok;
            }
        }
        return ['usernames' => array_slice($out, 0, 40), 'invalid' => $invalid];
    }

    /** The freshest stored profile for a username (highest id), or
        null when the account has never been fetched. */
    public static function freshestProfileFor(int $wsId, string $username): ?array {
        $st = Database::pdo()->prepare(
            'SELECT * FROM profiles WHERE workspace_id=? AND LOWER(username)=LOWER(?) ORDER BY id DESC LIMIT 1');
        $st->execute([$wsId, $username]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $row['videos'] = ProfileService::decodeVideos($row);
        return $row;
    }

    /** fix244: freshest profile jisme asal playable video ho.
        Sirf freshest row dekhne se empty/placeholder re-fetch purani
        real profile ko shadow kar deta tha: ready count 10 lagta,
        picker ke paas koi video nahi hota, Home/Friends empty. */
    public static function freshestProfileWithRealVideoFor(int $wsId, string $username): ?array {
        $st = Database::pdo()->prepare(
            'SELECT * FROM profiles WHERE workspace_id=? AND LOWER(username)=LOWER(?) ORDER BY id DESC');
        $st->execute([$wsId, $username]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $row['videos'] = ProfileService::decodeVideos($row);
            foreach ((is_array($row['videos']) ? $row['videos'] : []) as $v) {
                if (is_array($v) && self::videoKey($v) !== '') return $row;
            }
        }
        return null;
    }

    /** The dedupe/download key for a video row: video_id first, else
        the canonical video_url. '' when the row carries neither — a
        Temporary placeholder video has no key and can never be
        downloaded or deduped, so the pool never picks it. */
    public static function videoKey(array $video): string {
        $id = (string)($video['video_id'] ?? '');
        if ($id !== '') return 'id:' . $id;
        $url = (string)($video['video_url'] ?? '');
        if ($url !== '') return 'url:' . $url;
        return '';
    }

    /** video_key => shown_day for one account's already-shown videos. */
    public static function shownMap(int $wsId, string $username): array {
        $st = Database::pdo()->prepare(
            'SELECT video_key, shown_day FROM feed_shown WHERE workspace_id=? AND username=?');
        $st->execute([$wsId, strtolower($username)]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(string)$r['video_key']] = (string)$r['shown_day'];
        }
        return $out;
    }

    private static function markShown(int $wsId, string $username, string $videoKey, string $day): void {
        Database::pdo()->prepare(
            'INSERT OR IGNORE INTO feed_shown (workspace_id, username, video_key, shown_day, kind) VALUES (?,?,?,?,?)')
            ->execute([$wsId, strtolower($username), $videoKey, $day, '']);
    }

    /**
     * The day's pool pick: ONE video per pool account (up to 25),
     * newest unshown first, cycling to the oldest shown video only
     * after an account's videos are exhausted. Cached per
     * (workspace, day, salt) in feed_pool_days and shared by Home
     * and Friends — the split is one shuffle, so the two feeds never
     * repeat a video on the same day. Accounts with no stored profile
     * contribute nothing (no invented data). An EMPTY pick is NEVER
     * cached (fix38): the fix36 code stored '[]' for the whole day,
     * so a feed built before the pool was fetched kept serving the
     * stale backfill even after accounts were fetched — the cache
     * only cleared on a manual Generate. With no empty cache, every
     * build re-picks until accounts exist.
     * Every picked video is recorded in feed_shown the day it is
     * picked — the day's pick IS the day's 25 videos.
     */
    public static function dailyPicks(int $wsId, string $day, string $salt): array {
        self::seedPool($wsId);
        $pdo = Database::pdo();
        $st = $pdo->prepare(
            'SELECT payload FROM feed_pool_days WHERE workspace_id=? AND day=? AND salt=?');
        $st->execute([$wsId, $day, $salt]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row && ($row['payload'] ?? '') !== '') {
            $items = json_decode((string)$row['payload'], true);
            if (is_array($items)) return $items;
        }
        $picks = [];
        foreach (self::activeAccounts($wsId) as $acc) {
            $username = (string)($acc['username'] ?? '');
            if ($username === '') continue;
            $profile = self::freshestProfileFor($wsId, $username);
            if ($profile === null) continue;
            $videos = is_array($profile['videos'] ?? null) ? $profile['videos'] : [];
            if ($videos === []) continue;
            $shown = self::shownMap($wsId, $username);
            $pick = null;
            $pickIndex = null;
            // Newest unshown first (videos are stored newest-first).
            foreach ($videos as $i => $v) {
                if (!is_array($v)) continue;
                $key = self::videoKey($v);
                if ($key === '') continue;
                if (!isset($shown[$key])) { $pick = $v; $pickIndex = (int)$i; break; }
            }
            if ($pick === null) {
                // Exhausted: cycle to the OLDEST shown video — the
                // one shown longest ago; ties break to the oldest
                // video (last in the newest-first array).
                $bestDay = null; $bestIdx = -1;
                foreach ($videos as $i => $v) {
                    if (!is_array($v)) continue;
                    $key = self::videoKey($v);
                    if ($key === '' || !isset($shown[$key])) continue;
                    $d = $shown[$key];
                    if ($bestDay === null || $d < $bestDay || ($d === $bestDay && (int)$i > $bestIdx)) {
                        $bestDay = $d; $bestIdx = (int)$i; $pick = $v; $pickIndex = (int)$i;
                    }
                }
            }
            if ($pick === null || $pickIndex === null) continue;
            $picks[] = FeedService::itemFromVideo($profile, $pick, $pickIndex, false);
        }
        // One shuffle for the whole day (seeded by day+salt, NOT by
        // kind — Home takes the first 15, Friends the last 10).
        mt_srand(crc32($day . '|pool|' . $salt));
        shuffle($picks);
        mt_srand();
        $picks = array_slice($picks, 0, self::POOL_SIZE);
        // fix38: never cache an EMPTY pick — a stored '[]' would be
        // returned all day (the read path above treats any non-empty
        // payload as a hit), so a feed built before the pool was
        // fetched would keep serving the stale backfill after
        // accounts were fetched. Uncached, every build re-picks.
        if ($picks !== []) {
            $pdo->prepare(
                'INSERT INTO feed_pool_days (workspace_id, day, salt, payload) VALUES (?,?,?,?)
                 ON CONFLICT(workspace_id, day, salt) DO UPDATE SET payload=excluded.payload')
                ->execute([$wsId, $day, $salt, json_encode($picks)]);
        }
        foreach ($picks as $it) {
            if (!is_array($it)) continue;
            $key = (string)($it['video_id'] ?? '') !== '' ? 'id:' . (string)$it['video_id']
                : ((string)($it['video_url'] ?? '') !== '' ? 'url:' . (string)$it['video_url'] : '');
            if ($key !== '') self::markShown($wsId, (string)($it['author_username'] ?? ''), $key, $day);
        }
        return $picks;
    }

    /** Drop the cached daily picks (a profile generate or a pool
        refresh reshuffles the feed, so the next build re-picks). */
    public static function invalidateDay(int $wsId, string $day): void {
        Database::pdo()->prepare(
            'DELETE FROM feed_pool_days WHERE workspace_id=? AND day=?')
            ->execute([$wsId, $day]);
    }

    /** Active pool accounts with NO stored profile yet — the ones a
        pool fetch must fetch before they can enter the feed. */
    public static function missingProfileAccounts(int $wsId): array {
        $out = [];
        foreach (self::activeAccounts($wsId) as $acc) {
            $username = (string)($acc['username'] ?? '');
            if ($username === '') continue;
            if (self::freshestProfileWithRealVideoFor($wsId, $username) === null) $out[] = $username; // fix244 placeholder profile fetched nahi
        }
        return $out;
    }

    /**
     * Inbox contacts from the pool: up to $limit real fetched pool
     * accounts, one per username, pool order (the user's 10 first),
     * each with its REAL display name, REAL avatar (profile's own,
     * else the latest same-username avatar) and the date of its
     * latest video. Accounts never fetched contribute nothing — no
     * invented contacts, no generic/letter avatars for pool rows.
     */
    public static function poolContacts(int $wsId, int $limit = 10): array {
        self::seedPool($wsId);
        // Latest avatar per username (allProfiles is id ASC, so the
        // last row wins) — the same fallback FeedService uses when a
        // re-fetch carries no avatar.
        $avatarByUsername = [];
        // fix140: freshest profile bhi isi ek allProfiles pass se
        // (id ASC, last wins = freshestProfileFor ka ORDER BY id DESC
        // LIMIT 1) — pehle har account ke liye alag SELECT + videos
        // JSON decode hota tha (Inbox par 10 extra queries).
        $freshestByUsername = [];
        foreach (FeedService::allProfiles($wsId) as $p) {
            $un = strtolower(trim((string)($p['username'] ?? '')));
            if ($un === '') continue;
            $freshestByUsername[$un] = $p;
            $a = thumb_src((string)($p['avatar_path'] ?? ''));
            if ($a === '' && ($p['avatar_url'] ?? '') !== '') $a = (string)$p['avatar_url'];
            if ($a !== '') $avatarByUsername[$un] = $a;
        }
        $out = [];
        foreach (self::activeAccounts($wsId) as $acc) {
            if (count($out) >= $limit) break;
            $username = (string)($acc['username'] ?? '');
            if ($username === '') continue;
            $p = $freshestByUsername[strtolower(trim($username))] ?? null;
            if ($p === null) continue;
            $name = (string)($p['display_name'] !== '' ? $p['display_name'] : '@' . $p['username']);
            $avatar = thumb_src((string)($p['avatar_path'] ?? ''));
            if ($avatar === '' && ($p['avatar_url'] ?? '') !== '') $avatar = (string)$p['avatar_url'];
            if ($avatar === '') $avatar = $avatarByUsername[strtolower($username)] ?? '';
            $latest = '';
            $videos = is_array($p['videos'] ?? null) ? $p['videos'] : [];
            if ($videos !== [] && is_array($videos[0])) {
                $latest = ProfileService::fmtTileDate(isset($videos[0]['posted_at']) ? (string)$videos[0]['posted_at'] : null);
            }
            $out[] = ['username' => $username, 'name' => $name, 'avatar' => $avatar, 'latest' => $latest];
        }
        return $out;
    }

    // ---------- Auto-refresh (mechanism; discovery stays human) ----------

    public const SETTING_INTERVAL = 'pool_refresh_interval_days';
    public const SETTING_LAST = 'pool_refresh_last_at';
    public const SETTING_NEXT = 'pool_refresh_next_at';

    public static function refreshIntervalDays(): int {
        $days = (int)Settings::get(self::SETTING_INTERVAL, (string)self::REFRESH_INTERVAL_DAYS_DEFAULT);
        if ($days < self::REFRESH_INTERVAL_MIN_DAYS) $days = self::REFRESH_INTERVAL_MIN_DAYS;
        if ($days > self::REFRESH_INTERVAL_MAX_DAYS) $days = self::REFRESH_INTERVAL_MAX_DAYS;
        return $days;
    }

    public static function setRefreshInterval(int $days): int {
        if ($days < self::REFRESH_INTERVAL_MIN_DAYS) $days = self::REFRESH_INTERVAL_MIN_DAYS;
        if ($days > self::REFRESH_INTERVAL_MAX_DAYS) $days = self::REFRESH_INTERVAL_MAX_DAYS;
        Settings::set(self::SETTING_INTERVAL, (string)$days);
        $last = Settings::get(self::SETTING_LAST, '');
        if ($last !== '') {
            Settings::set(self::SETTING_NEXT, date('Y-m-d', strtotime($last . ' +' . $days . ' days')));
        }
        return $days;
    }

    /** Refresh state: interval, last refresh, next refresh, due? */
    public static function refreshInfo(): array {
        $interval = self::refreshIntervalDays();
        $last = Settings::get(self::SETTING_LAST, '');
        $next = Settings::get(self::SETTING_NEXT, '');
        if ($next === '' && $last !== '') {
            $next = date('Y-m-d', strtotime($last . ' +' . $interval . ' days'));
        }
        $due = $next !== '' && $next <= date('Y-m-d');
        return ['interval_days' => $interval, 'last_at' => $last, 'next_at' => $next, 'due' => $due];
    }

    public static function refreshDue(): bool {
        return (bool)(self::refreshInfo()['due'] ?? false);
    }

    /**
     * Retire the current pool and activate the supplied usernames.
     * The new accounts come from the ADMIN (the user sends links —
     * the app cannot discover accounts by itself and never invents
     * one). Returns ['retired'=>n, 'added'=>[usernames],
     * 'skipped'=>n, 'next_at'=>date]. A refresh also invalidates
     * today's feeds so the next view rebuilds from the new pool.
     * The new accounts still need fetching (see
     * enqueueMissingFetches) before their videos can appear.
     */
    public static function refresh(int $wsId, array $newUsernames): array {
        // An empty list must NEVER wipe the pool: normalize first and
        // no-op when nothing valid was supplied (the admin form also
        // guards this, but the service must not retire 29 accounts
        // on an empty paste).
        $clean = [];
        foreach ($newUsernames as $u) {
            $n = self::normalizeUsername((string)$u);
            if ($n !== '' && !in_array($n, $clean, true)) $clean[] = $n;
        }
        if ($clean === []) {
            return ['retired' => 0, 'added' => [], 'skipped' => 0, 'next_at' => self::refreshInfo()['next_at'] ?? ''];
        }
        $pdo = Database::pdo();
        $retired = (int)$pdo->query(
            "SELECT COUNT(*) FROM feed_pool WHERE workspace_id=" . (int)$wsId . " AND status='active'")->fetchColumn();
        $pdo->prepare(
            "UPDATE feed_pool SET status='retired', retired_at=datetime('now') WHERE workspace_id=? AND status='active'")
            ->execute([$wsId]);
        $added = [];
        $skipped = 0;
        foreach ($clean as $u) {
            if (self::addAccount($wsId, (string)$u, 'user')) $added[] = strtolower((string)$u);
            else $skipped++;
        }
        $today = date('Y-m-d');
        Settings::set(self::SETTING_LAST, $today);
        $next = date('Y-m-d', strtotime($today . ' +' . self::refreshIntervalDays() . ' days'));
        Settings::set(self::SETTING_NEXT, $next);
        FeedService::invalidateToday($wsId);
        return ['retired' => $retired, 'added' => $added, 'skipped' => $skipped, 'next_at' => $next];
    }

    /**
     * Enqueue background fetch jobs for every active pool account
     * with no stored profile yet. Returns the created job ids. The
     * caller spawns the pool worker (bin/pool-fetch.php), which runs
     * them SEQUENTIALLY — one yt-dlp stream at a time, so the
     * concurrent-download burst fix28 proved trips TikTok's challenge
     * never happens. fix38: an account with a QUEUED or RUNNING job
     * is skipped — the pool worker is one-shot, so the admin
     * re-clicks "Fetch missing" after a dead worker, and without
     * this the same account would be fetched twice (two jobs, two
     * profiles, hours of duplicate downloads). A FAILED job is not
     * live, so it is re-queued on the next click (the retry path).
     */
    public static function enqueueMissingFetches(int $wsId, int $userId): array {
        $ids = [];
        foreach (self::missingProfileAccounts($wsId) as $username) {
            if (FetchJobService::hasLiveJob($wsId, $username)) continue;
            $ids[] = FetchJobService::create($wsId, $userId, $username, 'https://www.tiktok.com/@' . $username, 'system'); // fix353
        }
        return $ids;
    }

    /**
     * fix38 — AUTO-GENERATE a completed pool job: create the profile
     * from the job's review at once, invalidate today's picks so the
     * next feed view rebuilds with the new account, and delete the
     * consumed job. Returns the new profile id, or null when the job
     * is not a completed job with a review (not complete / no review
     * / wrong workspace — the caller just moves on) or when creation
     * fails (the job is LEFT complete with its review intact, so a
     * human can still Generate it by hand — a failed auto-generate
     * must never lose the fetched data). Mirrors the
     * /profiles/generate route's post-steps (createFromReview +
     * invalidateToday + Audit log), minus the session/flash — the
     * pool worker has no session. The single-fetch worker
     * (bin/fetch-worker.php) never calls this: a manual fetch keeps
     * its human review step.
     */
    public static function generateCompletedJob(int $wsId, int $jobId): ?int {
        $job = FetchJobService::findAny($jobId);
        if ($job === null) return null;
        if ((int)($job['workspace_id'] ?? 0) !== $wsId) return null;
        if ((string)($job['status'] ?? '') !== 'complete') return null;
        $review = $job['review'] ?? null;
        if (!is_array($review)) return null;
        try {
            $id = ProfileService::createFromReview($wsId, (int)($job['user_id'] ?? 0), $review);
        } catch (Throwable $e) {
            error_log('Insight Studio pool fetch: auto-generate failed for job ' . $jobId . ': ' . $e->getMessage());
            return null;
        }
        FeedService::invalidateToday($wsId);
        try {
            Audit::log($wsId, (int)($job['user_id'] ?? 0), 'profile.create', 'profile', $id,
                'pool fetch auto-generate; @' . ($review['username'] ?? ''));
        } catch (Throwable) {
            // The profile already exists — a failed audit row must
            // not block the consume below.
        }
        FetchJobService::delete($jobId);
        return $id;
    }
}
