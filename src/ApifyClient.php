<?php
declare(strict_types=1);
// TikTok link fetch via Apify — PLACEHOLDER / UNTESTED without credentials.
// Only public fields are ever mapped (title, thumbnail, duration, posted
// date, author, views, likes, comments, shares, saves). Retention,
// traffic sources, gender/age/locations and likes-timing are NOT
// provided by a public link fetch and are never invented here.
// No official TikTok API endpoint is used or claimed: see docs/api-integration.md.
final class ApifyClient {
    // fix217: max public scraping actors (profile + comments + Novi), budget-capped.
    public const DEFAULT_ACTOR_ID = 'socialscrapers/tiktok-scraper';
    /**
     * Second actor, run on EVERY fetch (not only when actor 1 returns
     * no video URL). Actor 1 (socialscrapers) returns the public counts
     * + cover and usually a video URL — but that URL may fail to
     * download (live proof: playUrl from v16-webapp-prime got HTTP 403
     * from the Render server), and the old trigger ("run actor 2 only
     * when actor 1 yields NO candidate") meant actor 2 NEVER ran in
     * that case, so there was no second chance. The friend's site runs
     * both actors every time and so do we now; the review page already
     * claimed that. Actor 2 is a preview source only — counts, title,
     * author, duration and posted date always stay actor 1's.
     *
     * The two actors take DIFFERENT video-URL input fields (zero-bug
     * loop round 6 — the live actor-2 failure): socialscrapers takes
     * `videoUrls`, clockworks takes `postURLs` (its input schema has
     * no videoUrls field at all, verified against Apify's public actor
     * build metadata). runInput() below picks the field per actor.
     */
    public const SECOND_ACTOR_ID = 'clockworks/tiktok-scraper';

    /**
     * Test-only HTTP transport for api(): when set, api() calls it
     * instead of curl (same shape as GeminiClient's $http seam). The
     * transport receives ($method, $path, $body) and returns the
     * api-shaped array ['ok'=>bool,'data'=>...] / ['ok'=>false,
     * 'error'=>...]. Null restores the real curl transport.
     */
    private static $apiTransport = null;

    public static function setApiTransport(?callable $transport): void {
        self::$apiTransport = $transport;
    }

    /**
     * Resolution order: Admin Panel form (settings table) first, then env
     * vars, then the default actor. The $env* parameters exist so tests
     * can exercise the fallback without touching the real environment.
     */
    public static function apiKey(?string $envKey = null): string {
        // fix341: is user ki apni key pehle (context set ho to),
        // warna Admin Panel settings, warna env — purana order.
        if (class_exists('UserApiKeys')) {
            $own = UserApiKeys::contextKey('apify');
            if ($own !== '') return $own;
            // fix353: non-owner context mein apni key na ho to owner
            // ki system key par fallback NAHI — khaali key, taake us
            // ke credits kabhi na katein. Owner/admin par ye nahi.
            if (UserApiKeys::contextStrictOwnOnly()) return '';
        }
        $db = Settings::get('apify_api_key');
        if ($db !== '') return $db;
        return $envKey ?? APIFY_API_KEY;
    }

    public static function actorId(?string $envActor = null): string {
        $db = Settings::get('apify_actor_id');
        if ($db !== '') return $db;
        $env = $envActor ?? APIFY_ACTOR_ID;
        return $env !== '' ? $env : self::DEFAULT_ACTOR_ID;
    }

    /** Where the effective key comes from: 'database' | 'env' | 'none'. */
    public static function apiKeySource(): string {
        if (class_exists('UserApiKeys') && UserApiKeys::contextKey('apify') !== '') return 'user';
        if (class_exists('UserApiKeys') && UserApiKeys::contextStrictOwnOnly()) return 'none'; // fix353
        if (Settings::get('apify_api_key') !== '') return 'database';
        if (APIFY_API_KEY !== '') return 'env';
        return 'none';
    }

    /** Where the effective actor comes from: 'database' | 'env' | 'default'. */
    public static function actorSource(): string {
        if (Settings::get('apify_actor_id') !== '') return 'database';
        if (APIFY_ACTOR_ID !== '') return 'env';
        return 'default';
    }

    /**
     * Resolution order for the second actor: Admin Panel form (settings
     * table) first, then env vars, then the default actor. The $envActor
     * parameter exists so tests can exercise the fallback without
     * touching the real environment.
     */
    public static function actor2Id(?string $envActor = null): string {
        $db = Settings::get('apify_actor2_id');
        if ($db !== '') return $db;
        $env = $envActor ?? APIFY_ACTOR2_ID;
        return $env !== '' ? $env : self::SECOND_ACTOR_ID;
    }

    /** Where the effective second actor comes from: 'database' | 'env' | 'default'. */
    public static function actor2Source(): string {
        if (Settings::get('apify_actor2_id') !== '') return 'database';
        if (APIFY_ACTOR2_ID !== '') return 'env';
        return 'default';
    }

    /** The only form in which a saved key is ever displayed: last 4 chars. */
    public static function maskedKey(): string {
        // fix341: user ki apni key ka koi hissa kabhi show nahi.
        if (class_exists('UserApiKeys') && UserApiKeys::contextKey('apify') !== '') return '••••';
        $k = self::apiKey();
        if ($k === '') return '';
        return '••••' . substr($k, -4);
    }

    public static function configured(): bool {
        return self::apiKey() !== '' && self::actorId() !== '';
    }

    /**
     * Profile Step 1 — fetch a TikTok PROFILE (not a video) via Apify
     * actor 1 (socialscrapers/tiktok-scraper). SOURCE DECISION (verified
     * 2026-12-06, see proof): the actor's own published example input
     * (Apify public API, no token) is `{"profiles": ["nasa"],
     * "maxVideosPerProfile": 10}` and its description says it scrapes
     * "profiles... creator/profile metadata (followers, totals, bio,
     * avatar...)". So actor 1 takes a `profiles` input (usernames) —
     * no second actor and no new Apify actor is needed. tikwm was
     * considered as the fallback, but it is NOT reachable from this
     * environment (the sandbox proxy terminates the connection with an
     * empty reply) and no Apify credentials exist locally (local .env
     * key length 0 — the live key lives in Render env / Admin
     * settings), so no live profile run could be executed here; the
     * fetch is built on the actor's documented input + defensive
     * mapping and is testable via the injected transport + fixtures.
     * The run polls longer than a video fetch (max ~120s — a profile
     * timeline is slower); the route sets a 300s time limit.
     * $usernameOrUrl accepts a bare username ("vaultclips9", with or
     * without @) or a profile URL (https://www.tiktok.com/@vaultclips9).
     * Returns ['ok'=>true,'data'=>mapProfileItems(...)] or
     * ['ok'=>false,'error'=>...]. Only what the actor returns is ever
     * mapped — the red badge next to the display name is NOT fetchable
     * (owner-only TikTok data) and stays null until the user enters it
     * in Edit Mode; Studio-card numbers are likewise never fetched.
     * @return array{ok:bool,error?:string,data?:array}
     */
    public static function fetchProfile(string $usernameOrUrl): array {
        if (!self::configured()) {
            return ['ok' => false, 'error' => 'not_configured'];
        }
        $username = self::profileUsername($usernameOrUrl);
        if ($username === '') {
            return ['ok' => false, 'error' => 'invalid_profile'];
        }
        $run = self::runActorInput(self::actorId(),
            ['profiles' => [$username], 'maxVideosPerProfile' => 25], 40);
        if (!$run['ok']) return ['ok' => false, 'error' => $run['error']];
        $mapped = self::mapProfileItems($run['items'] ?? [], $username);
        // fix217: Clockworks Profile Scraper bhi har fetch par (subtitles
        // sections ke saath), empty-only merge; budget khatam ho to skip.
        $extra = self::runActorInput(ScrapeAnalytics::PROFILE_ACTOR, [
            'profiles' => [$username], 'resultsPerPage' => 25,
            'profileScrapeSections' => ['videos'], 'shouldDownloadSubtitles' => true,
            'shouldDownloadVideos' => false, 'shouldDownloadCovers' => false,
        ], 25);
        if (($extra['ok'] ?? false) === true) {
            $mapped = ScrapeAnalytics::mergeProfile($mapped, self::mapProfileItems($extra['items'] ?? [], $username));
            $mapped['_sources'][] = 'clockworks_profile';
        } else {
            $mapped['_source_errors']['clockworks_profile'] = (string)($extra['error'] ?? 'failed');
        }
        // fix217: top 10 videos ke 10-10 comments — top words/sample ke liye.
        $urls = [];
        foreach (array_slice((array)($mapped['videos'] ?? []), 0, 10) as $v) {
            $u = (string)($v['video_url'] ?? '');
            if ($u === '' && !empty($v['video_id'])) $u = 'https://www.tiktok.com/@' . $username . '/video/' . $v['video_id'];
            if ($u !== '') $urls[] = $u;
        }
        if ($urls) {
            $comments = self::fetchComments($urls, 10);
            if (($comments['ok'] ?? false) === true) {
                $mapped = ScrapeAnalytics::attachComments($mapped, $comments['data']);
                $mapped['_sources'][] = 'clockworks_comments';
            } else {
                $mapped['_source_errors']['clockworks_comments'] = (string)($comments['error'] ?? 'failed');
            }
        }
        if (($mapped['username'] ?? '') === '' && ($mapped['videos'] ?? []) === []) {
            return ['ok' => false, 'error' => 'apify_no_data'];
        }
        return ['ok' => true, 'data' => $mapped];
    }

    /** fix249: LIGHT pool fetch — sirf actor 1, koi clockworks
        profile/comments actors nahi. Pool ke 10 accounts full
        fix217 pipeline (3 actors + comments ~$0.30/profile) se
        fetch hon to monthly cap khatam aur Home kabhi load nahi
        hota tha. Actor 1 hi avatar/caption/counts/music/cover
        deta hai; TikWM enrich baad mein free mein fill karta hai. */
    public static function fetchProfileLight(string $usernameOrUrl): array {
        if (!self::configured()) return ['ok' => false, 'error' => 'not_configured'];
        $username = self::profileUsername($usernameOrUrl);
        if ($username === '') return ['ok' => false, 'error' => 'invalid_profile'];
        $run = self::runActorInput(self::actorId(),
            ['profiles' => [$username], 'maxVideosPerProfile' => 25], 40);
        if (!$run['ok']) return ['ok' => false, 'error' => $run['error']];
        $mapped = self::mapProfileItems($run['items'] ?? [], $username);
        if (($mapped['username'] ?? '') === '' && ($mapped['videos'] ?? []) === []) {
            return ['ok' => false, 'error' => 'apify_no_data'];
        }
        $mapped['_sources'][] = 'apify_light';
        return ['ok' => true, 'data' => $mapped];
    }

    /**
     * p9corr — profile header fields via the NOVI actor
     * (novi/tiktok-user-info-api), the BACKUP second source. Used ONLY
     * when TikWM fails for a fetch (see ProfileService::
     * enrichFromSecondSources): same Apify key, ~$0.0056/profile from
     * the existing $5/month free credit, fallback-only so credits last.
     * Input (per Novi's docs/tutorial): {"usernames": ["<handle>"]}
     * ("uniqueId" is the official key; "usernames" is accepted for
     * backward compatibility and is what the tutorial runs use).
     * The run is capped at 10 polls (~30s) — a slow Novi run must not
     * block the fetch for minutes; the caller finishes with what it has
     * (Apify + TikWM) and the missing fields stay Temporary.
     * Returns ['ok'=>bool,'error'?(string),'data'?=>array] with data
     * keys only for fields the actor actually returned.
     */
    public static function fetchProfileViaNovi(string $usernameOrUrl): array {
        if (self::apiKey() === '') {
            return ['ok' => false, 'error' => 'not_configured'];
        }
        $username = self::profileUsername($usernameOrUrl);
        if ($username === '') {
            return ['ok' => false, 'error' => 'invalid_profile'];
        }
        $run = self::runActorInput('novi/tiktok-user-info-api',
            ['usernames' => [$username]], 10);
        if (!$run['ok']) return ['ok' => false, 'error' => $run['error']];
        $item = $run['items'][0] ?? null;
        if (!is_array($item)) return ['ok' => false, 'error' => 'apify_no_data'];
        $mapped = self::mapNoviItem($item);
        if ($mapped === []) return ['ok' => false, 'error' => 'apify_no_data'];
        // fix50: self-diagnosing — when the mapped record carries no
        // avatar, hand the caller the raw item's keys (truncated) so
        // the run Detail names exactly what Novi returned. If this
        // round's shape guess is still wrong, the next live run
        // reveals the real shape instead of another bare 'no avatar'.
        $ret = ['ok' => true, 'data' => $mapped];
        if (($mapped['avatar_url'] ?? '') === '') $ret['debug_keys'] = self::noviDebugKeys($item);
        return $ret;
    }

    /**
     * fix50 — describe a Novi item's shape for the run Detail when no
     * avatar was found: top-level keys, plus — for any ARRAY value —
     * the nested keys that contain 'avatar' (or the first few nested
     * keys when none do). Truncated to ~220 chars; keys only, never
     * values, so no IDs, URLs or PII leak into the Detail.
     */
    private static function noviDebugKeys(array $item): string {
        $parts = [];
        foreach ($item as $k => $v) {
            if (is_array($v)) {
                $nested = [];
                foreach (array_keys($v) as $nk) {
                    if (str_contains((string)$nk, 'avatar')) $nested[] = (string)$nk;
                }
                if ($nested === []) $nested = array_slice(array_map('strval', array_keys($v)), 0, 3);
                $parts[] = (string)$k . '{' . implode(',', $nested) . '}';
            } else {
                $parts[] = (string)$k;
            }
        }
        $s = implode(',', $parts);
        return mb_strlen($s) > 220 ? mb_substr($s, 0, 217) . '...' : $s;
    }

    /**
     * Map one Novi actor row to our profile-header shape. Field names
     * are accepted in both spellings the docs show (snake_case
     * follower_count / camelCase followerCount) — the row carries ~70
     * fields; only the ones the profile page can use are mapped.
     * Category / bio link / social handles are returned by the actor
     * but have no profile-page field yet — listed in the fetch audit,
     * not mapped.
     */
    public static function mapNoviItem(array $item): array {
        $firstStr = function (array $cands): string {
            foreach ($cands as $c) {
                if (is_string($c) && trim($c) !== '') return trim($c);
            }
            return '';
        };
        $firstInt = function (array $cands): ?int {
            foreach ($cands as $c) {
                if (is_numeric($c)) return (int)$c;
            }
            return null;
        };
        $out = [];
        $u = $firstStr([$item['unique_id'] ?? null, $item['uniqueId'] ?? null]);
        if ($u !== '') $out['username'] = $u;
        $n = $firstStr([$item['nickname'] ?? null, $item['nickName'] ?? null]);
        if ($n !== '') $out['display_name'] = $n;
        $b = $firstStr([$item['signature'] ?? null, $item['bio'] ?? null]);
        if ($b !== '') $out['bio'] = $b;
        // Avatar: largest first (up to 1080x1080 per Novi's docs).
        // fix50 (2026-12-08) — Novi returns the avatar as a NESTED
        // object, not a plain string: {"uri": "...", "url_list":
        // ["https://...webp?...", "https://...jpeg?..."],
        // "url_prefix": null} (Novi's own tutorials: novihub.net
        // 2026-11-29 and novidevelop.github.io Sep 2025 'nike' sample
        // record). The old $firstStr required is_string, so EVERY
        // nested avatar object was dropped and the live deploy #39 run
        // reported "Novi: no avatar" for all 57 profiles even though
        // the actor returned a full user record. firstUrl() accepts
        // strings, nested {url_list|urlList} objects and plain lists,
        // so route every spelling/size through it — largest first.
        $av = self::firstUrl([$item['avatar_larger'] ?? null, $item['avatarLarger'] ?? null,
            $item['avatar_medium'] ?? null, $item['avatarMedium'] ?? null,
            $item['avatar_300x300'] ?? null, $item['avatar_168x168'] ?? null,
            $item['avatar_thumb'] ?? null, $item['avatarThumb'] ?? null,
            $item['avatar'] ?? null, $item['avatar_url'] ?? null, $item['avatarUrl'] ?? null]);
        if ($av !== '') $out['avatar_url'] = $av;
        // fix56 — the Novi record may also carry its counts under a
        // `stats` sub-object (TikTok's raw user shape) and under
        // further spellings (followersCount / totalFavorited /
        // awemeCount). diggCount is deliberately NOT a likes
        // candidate: in TikTok's stats it counts the videos the user
        // LIKED, not the hearts their videos RECEIVED (heartCount /
        // total_favorited). Nothing is invented — only tried.
        $st = is_array($item['stats'] ?? null) ? $item['stats'] : [];
        $v = $firstInt([$item['follower_count'] ?? null, $item['followerCount'] ?? null,
            $item['followersCount'] ?? null, $item['followers_count'] ?? null,
            $st['follower_count'] ?? null, $st['followerCount'] ?? null, $st['followers'] ?? null]);
        if ($v !== null) $out['followers'] = $v;
        $v = $firstInt([$item['following_count'] ?? null, $item['followingCount'] ?? null,
            $item['following'] ?? null, $st['following_count'] ?? null,
            $st['followingCount'] ?? null, $st['following'] ?? null]);
        if ($v !== null) $out['following'] = $v;
        $v = $firstInt([$item['total_favorited'] ?? null, $item['totalFavorited'] ?? null,
            $item['heartCount'] ?? null, $item['heart_count'] ?? null, $item['heart'] ?? null,
            $st['total_favorited'] ?? null, $st['totalFavorited'] ?? null,
            $st['heartCount'] ?? null, $st['heart_count'] ?? null, $st['heart'] ?? null]);
        if ($v !== null) $out['likes'] = $v;
        $v = $firstInt([$item['aweme_count'] ?? null, $item['awemeCount'] ?? null,
            $item['videoCount'] ?? null, $item['video_count'] ?? null, $item['video'] ?? null,
            $st['aweme_count'] ?? null, $st['awemeCount'] ?? null,
            $st['videoCount'] ?? null, $st['video_count'] ?? null]);
        if ($v !== null) $out['video_count'] = $v;
        $ver = $item['verified'] ?? null;
        if (is_bool($ver)) $out['verified'] = $ver;
        elseif ($ver === 1 || $ver === 0) $out['verified'] = (bool)$ver;
        // fix217: Novi ke extra public fields bhi rakho.
        foreach (['region'=>'region','category'=>'category','bio_link'=>'bio_link','bioLink'=>'bio_link'] as $src=>$dst) {
            $v=$firstStr([$item[$src] ?? null]); if($v!=='') $out[$dst]=$v;
        }
        return $out;
    }

    /**
     * Normalise a profile input to a bare TikTok username: a profile
     * URL (https://www.tiktok.com/@name, with or without trailing
     * path/query) yields its @handle; a bare handle yields itself
     * (leading @ stripped). Returns '' when nothing usable is found.
     */
    public static function profileUsername(string $input): string {
        $s = trim($input);
        if ($s === '') return '';
        if (preg_match('#tiktok\.com/@([A-Za-z0-9._]{1,24})#i', $s, $m)) return strtolower($m[1]);
        $s = ltrim($s, '@');
        if (preg_match('/^[A-Za-z0-9._]{1,24}$/', $s)) return strtolower($s);
        return '';
    }

    /**
     * Map Apify profile-run dataset items to our profile shape. Pure
     * function (unit-tested with fixtures) because the actor's output
     * shape varies by run: (a) video rows carrying authorMeta (the
     * profile timeline — profile info comes from the first row's
     * authorMeta, videos from every row); (b) a dataType='profile' row
     * (profile fields directly, videos from its `videos` array or from
     * sibling video rows); (c) a single item with a `videos` array.
     * Field names are accepted in native AND clockworks styles
     * (authorMeta.fans / followerCount, authorMeta.heart / heartCount,
     * authorMeta.signature / bio, authorMeta.avatar / avatarUrl) AND
     * under an `author` object (author.fans / author.heart / ...) —
     * the actor's author block varies by run, so every spelling is
     * tried before a field is left null. Anything the actor does not
     * give stays null — never invented.
     * Videos are mapped through mapItem (same video shape) so titles,
     * covers, views, durations and posted dates follow the video
     * fetch's rules; `pinned` is read from the item when present.
     */
    public static function mapProfileItems(array $items, string $username): array {
        $profileRow = null;
        $videoRows = [];
        foreach ($items as $it) {
            if (!is_array($it)) continue;
            if (($it['dataType'] ?? '') === 'profile') { $profileRow = $it; continue; }
            $videoRows[] = $it;
        }
        // (c) A single item carrying its own videos array is both the
        // profile row and the video list.
        if ($profileRow === null && count($items) === 1 && is_array($items[0]['videos'] ?? null)) {
            $profileRow = $items[0];
        }
        // fix56 (2026-12-08) — maximum fetching: profile fields are
        // scanned across EVERY row, not just the first. The actor's
        // author block varies by run AND by row: the first row's
        // authorMeta may carry no counts while a later row does, and
        // job 37 (2026-12-08) imported Following 16 but Followers/
        // Likes "not provided" — a first-row-only read drops any
        // field the first row happens to lack. Tiers, in priority
        // order: row top-level, authorMeta, author, then each tier's
        // `stats` sub-object (TikTok's raw user shape: stats:
        // {followerCount, followingCount, heartCount, videoCount}).
        // First non-empty value wins; nothing is invented.
        $rows = [];
        if ($profileRow !== null) $rows[] = $profileRow;
        foreach ($videoRows as $vr) $rows[] = $vr;
        $tiers = [[], [], []];
        foreach ($rows as $r) {
            $tiers[0][] = $r;
            $tiers[1][] = is_array($r['authorMeta'] ?? null) ? $r['authorMeta'] : [];
            $tiers[2][] = is_array($r['author'] ?? null) ? $r['author'] : [];
        }
        $statsTiers = [];
        foreach ($tiers as $blocks) {
            $s = [];
            foreach ($blocks as $b) { if (is_array($b['stats'] ?? null)) $s[] = $b['stats']; }
            $statsTiers[] = $s;
        }
        $pick = function (array $keys) use ($tiers, $statsTiers) {
            foreach (array_merge($tiers, $statsTiers) as $blocks) {
                foreach ($blocks as $b) {
                    foreach ($keys as $k) {
                        $v = $b[$k] ?? null;
                        if (is_string($v) && trim($v) !== '') return trim($v);
                        if (is_numeric($v)) return $v;
                        if (is_bool($v)) return $v;
                    }
                }
            }
            return null;
        };
        $uname = $pick(['uniqueId', 'username', 'name']) ?? $username;
        $dname = $pick(['nickname', 'nickName', 'displayName']);
        $bio = $pick(['signature', 'bio']);
        // fix49/fix50 avatar spellings, now scanned across all rows
        // (same largest-first order, same firstUrl() nested-object
        // handling) — the profile row's avatar wins, then the
        // freshest video row's.
        $avatarKeys = ['avatar_larger', 'avatarLarger', 'avatar_medium', 'avatarMedium',
            'avatar_300x300', 'avatar_168x168', 'avatar_thumb', 'avatarThumb', 'avatarUrl', 'avatar'];
        $avatarCands = [];
        foreach ($tiers as $blocks) {
            foreach ($blocks as $b) {
                foreach ($avatarKeys as $k) $avatarCands[] = $b[$k] ?? null;
            }
        }
        $avatar = self::firstUrl($avatarCands);
        $num = function ($v): ?int {
            if ($v === null || $v === '') return null;
            return is_numeric($v) ? (int)$v : null;
        };
        $following = $num($pick(['followingCount', 'following', 'following_count']));
        $followers = $num($pick(['followerCount', 'followers', 'followersCount', 'follower_count', 'fans']));
        $likes = $num($pick(['heartCount', 'heart_count', 'heart', 'totalLikes', 'total_favorited', 'totalFavorited', 'likes']));
        $videoCount = $num($pick(['videoCount', 'video_count', 'video', 'aweme_count', 'awemeCount']));
        // fix56 — verified was NEVER mapped from the actor: the
        // returned array had no 'verified' key at all, so when TikWM
        // and Novi both failed the review kept verified=null even
        // when the actor returned it. Bool or 0/1; null when absent.
        $verRaw = $pick(['verified']);
        $verified = is_bool($verRaw) ? $verRaw : (($verRaw === 1 || $verRaw === 0) ? (bool)$verRaw : null);
        // Videos: the profile row's own array first, else every video
        // row in run order (the actor returns the timeline newest-first,
        // which is the profile grid's order).
        $rawVideos = [];
        if (is_array($profileRow['videos'] ?? null)) $rawVideos = $profileRow['videos'];
        elseif ($videoRows !== []) $rawVideos = $videoRows;
        $videos = [];
        foreach ($rawVideos as $v) {
            if (!is_array($v)) continue;
            $mv = self::mapItem($v, (string)($v['webVideoUrl'] ?? $v['videoUrl'] ?? ''));
            $videos[] = [
                'title' => (string)($mv['title'] ?? ''),
                'cover_url' => (string)($mv['thumbnail_url'] ?? ''),
                'cover_path' => '',
                'views' => $mv['views'] ?? null,
                'posted_at' => $mv['posted_at'] ?? null,
                'duration_s' => $mv['duration_s'] ?? null,
                'video_url' => (string)($mv['video_url'] ?? ''),
                'pinned' => !empty($v['pinned']) || !empty($v['isPinned']),
                // p9corr: the actor's play-URL candidates were dropped
                // here before — the grid player needs them (tap-to-play
                // plays the CDN URL directly; they expire, so the
                // player falls back to an on-demand download when every
                // candidate fails). Per-video engagement + id + music
                // are stored too: they are real fetched fields, and the
                // Content tab may use the likes later (it currently
                // uses its own per-range seed — no behaviour change).
                'play_urls' => array_values(array_filter(array_map('strval', (array)($mv['video_preview_urls'] ?? [])))),
                'video_id' => $mv['video_id'] ?? null,
                // fix53 (2026-12-08): the video's TRUE dimensions, as
                // mapped by mapItem (actor width/height when present,
                // else null — ffprobe fills them at download time).
                'video_width' => $mv['video_width'] ?? null,
                'video_height' => $mv['video_height'] ?? null,
                'music' => (string)($mv['music'] ?? ''),
                'music_cover' => (string)($mv['music_cover'] ?? ''),
                'region' => $mv['region'] ?? null,
                'likes' => $mv['likes'] ?? null,
                'comments' => $mv['comments'] ?? null,
                'shares' => $mv['shares'] ?? null,
                'saves' => $mv['saves'] ?? null,
                // fix49 (2026-12-08) — the author's avatar, as carried
                // by the video row (mapItem). It was mapped by mapItem
                // but DROPPED here, so the stored videos JSON never
                // carried an avatar URL — and the backfill had no
                // in-DB source to try when the profile's own
                // avatar_url was empty (live: all 57). The freshest
                // video's author_avatar is the profile's own avatar
                // (same account), never invented.
                'author_avatar' => (string)($mv['author_avatar'] ?? ''),
                'hashtags' => $mv['hashtags'] ?? [],
                'mentions' => $mv['mentions'] ?? [],
                'subtitle_text' => $mv['subtitle_text'] ?? '',
                'music_id' => $mv['music_id'] ?? '',
            ];
        }
        // fix56 — do NOT synthesise video_count from count($videos):
        // a derived 25 is not the account's real total (e.g. 229),
        // and fill-only-missing enrichment would then treat it as
        // filled and never ask TikWM/Novi for the real total.
        // tempFill() still falls back to count($videos) at Generate
        // time when no source supplied a real total.
        return [
            'username' => is_string($uname) ? (string)$uname : '',
            'display_name' => is_string($dname) ? (string)$dname : '',
            'bio' => is_string($bio) ? (string)$bio : '',
            'avatar_url' => $avatar,
            'following' => $following,
            'followers' => $followers,
            'likes' => $likes,
            'video_count' => $videoCount,
            'verified' => $verified,
            // The red badge next to the display name is owner-only
            // TikTok data — no fetch source returns it. Null until the
            // user enters it in Edit Mode (never guessed).
            'badge_count' => null,
            'videos' => $videos,
        ];
    }

    /** @return array{ok:bool,error?:string,data?:array} */
    public static function fetchVideo(string $url): array {
        if (!self::configured()) {
            return ['ok' => false, 'error' => 'not_configured'];
        }
        if (!filter_var($url, FILTER_VALIDATE_URL)
            || !preg_match('#tiktok\.com/#i', $url)) {
            return ['ok' => false, 'error' => 'invalid_url'];
        }
        $first = self::runActor(self::actorId(), $url);
        if (!$first['ok']) return ['ok' => false, 'error' => $first['error']];
        $mapped = self::mapItem($first['item'], $url);
        // Both actors run on EVERY fetch (REMAINING 5-A): actor 1's
        // preview URL may exist yet fail to download (live: playUrl
        // from v16-webapp-prime got HTTP 403), and actor 2 is the
        // second chance — a different URL, possibly a different host
        // that does download. A second-actor failure never fails the
        // fetch — the counts are still good.
        $second = self::runActor(self::actor2Id(), $url, 12);
        if ($second['ok'] && $second['item']) {
            $before = count($mapped['video_preview_urls'] ?? []);
            $mapped = self::mergeSecondActor($mapped, $second['item']);
            $after = count($mapped['video_preview_urls'] ?? []);
            error_log('Insight Studio fetch: second actor ' . self::actor2Id()
                . ' ran for ' . $url . ' — preview candidates ' . $before . ' → ' . $after
                . (($mapped['video_preview_url'] ?? '') !== '' ? ' (primary: ' . ($mapped['video_preview_field'] ?? '?') . ')' : ' (still none)'));
        } else {
            error_log('Insight Studio fetch: second actor ' . self::actor2Id()
                . ' failed for ' . $url . ' (' . ($second['error'] ?? 'no item') . ') — keeping actor 1 data only.');
        }
        // When the actor returns no playable URL, say why in the server
        // log (field names + present/empty/absent only — never values,
        // never the key) so a missing preview can be diagnosed without
        // guessing; the review screen keeps the thumbnail fallback.
        if (($mapped['video_preview_url'] ?? '') === '') {
            error_log('Insight Studio fetch: no playable video URL in Apify item for ' . $url
                . ' (item keys: ' . implode(',', array_keys($first['item'])) . '; preview fields: ' . self::previewFieldReport($first['item']) . ')');
        } else {
            // Log WHICH field supplied the preview — host + first path
            // segment only, never the full URL or query tokens (those
            // are expiring CDN credentials). A player that later fails
            // to load can be traced to the field instead of guessed at.
            $pu = $mapped['video_preview_url'];
            $phost = parse_url($pu, PHP_URL_HOST) ?: '';
            $ppath = parse_url($pu, PHP_URL_PATH) ?: '';
            $pfirst = explode('/', trim($ppath, '/'))[0] ?? '';
            error_log('Insight Studio fetch: playable preview from ' . ($mapped['video_preview_field'] ?? self::previewFieldUsed($first['item']))
                . ' host=' . $phost . ' path=/' . $pfirst . '/... for ' . $url);
        }
        // fix217: single video par bhi comments scrape (20) -> top words.
        $comments = self::fetchComments([$url], 20);
        if (($comments['ok'] ?? false) === true) {
            $rows = [];
            foreach ($comments['data'] as $list) $rows = array_merge($rows, $list);
            $mapped['comments_sample'] = array_slice($rows, 0, 20);
            $mapped['top_words'] = ScrapeAnalytics::topWords(array_column($rows, 'text'));
            $mapped['_sources'][] = 'clockworks_comments';
        }
        return ['ok' => true, 'data' => $mapped];
    }

    public static function fetchComments(array $urls, int $perPost = 10): array {
        if (self::apiKey() === '' || !$urls) return ['ok'=>false,'error'=>'not_configured'];
        $run = self::runActorInput(ScrapeAnalytics::COMMENTS_ACTOR, [
            'postURLs' => array_values($urls), 'commentsPerPost' => $perPost,
            'topLevelCommentsPerPost' => $perPost, 'maxRepliesPerComment' => 0,
        ], 25);
        if (!($run['ok'] ?? false)) return ['ok'=>false,'error'=>(string)($run['error'] ?? 'failed')];
        return ['ok'=>true,'data'=>ScrapeAnalytics::mapComments($run['items'] ?? [])];
    }

    /**
     * Per-actor run input (zero-bug loop round 6): the two actors take
     * DIFFERENT video-URL fields. socialscrapers/tiktok-scraper
     * accepts `videoUrls`; clockworks/tiktok-scraper has NO videoUrls
     * field in its input schema (34 fields, none named videoUrls) —
     * its video-URL field is `postURLs` ("Add the URLs of tiktok
     * videos you want to scrape"), verified against Apify's public
     * actor build metadata. Sending videoUrls to clockworks meant the
     * run had nothing to scrape and failed (apify_run_failed) with
     * zero items — the live failure at 2026-12-03 20:57 UTC. Unknown
     * actor ids default to videoUrls (actor 1's shape).
     */
    private static function runInput(string $actorId, string $url): array {
        if (str_contains(strtolower($actorId), 'clockworks')) {
            return ['postURLs' => [$url]];
        }
        return ['videoUrls' => [$url]];
    }

    /**
     * Scrub an Apify error message for the server log: strip anything
     * that looks like a URL (never log full URLs or query tokens) and
     * any token-shaped run, collapse whitespace, cap the length. The
     * API key is never in a response body; the token scrub is
     * defensive only.
     */
    private static function sanitizeApifyMessage(string $msg): string {
        $msg = preg_replace('#https?://\S+#', '[url]', $msg) ?? $msg;
        $msg = preg_replace('/[A-Za-z0-9_\-]{30,}/', '[token]', $msg) ?? $msg;
        $msg = preg_replace('/\s+/', ' ', trim($msg)) ?? '';
        return mb_substr($msg, 0, 200);
    }

    /**
     * Run ONE actor for a video URL and return its first dataset item.
     * $maxPolls bounds the wait (actor 1 gets the full ~60s, the
     * second actor a shorter ~36s — it runs on every fetch now, and
     * the fetch must not take forever).
     * @return array{ok:bool,error?:string,item?:array}
     */
    private static function runActor(string $actorId, string $url, int $maxPolls = 20): array {
        $input = self::runInput($actorId, $url);
        $estimate = ScrapeAnalytics::estimate($actorId, $input);
        if (self::$apiTransport === null && !ScrapeAnalytics::reserve($estimate)) return ['ok'=>false,'error'=>'apify_monthly_budget_cap'];
        $run = self::api('POST', '/v2/acts/' . rawurlencode($actorId) . '/runs?maxTotalChargeUsd=' . ScrapeAnalytics::runCap($actorId,$input), $input);
        if (!$run['ok']) return ['ok' => false, 'error' => $run['error'] ?? 'apify_http_error'];
        $runId = $run['data']['data']['id'] ?? null;
        $datasetId = $run['data']['data']['defaultDatasetId'] ?? null;
        if (!$runId || !$datasetId) return ['ok' => false, 'error' => 'apify_unexpected_response'];
        // Poll for completion (max ~3s per poll). In tests the transport
        // answers immediately, so the sleep is skipped there — the poll
        // still runs once and breaks on SUCCEEDED.
        for ($i = 0; $i < $maxPolls; $i++) {
            if (self::$apiTransport === null) sleep(3);
            $st = self::api('GET', '/v2/actor-runs/' . rawurlencode($runId));
            if (!$st['ok']) return ['ok' => false, 'error' => $st['error'] ?? 'apify_http_error'];
            if (($st['data']['data']['status'] ?? '') === 'SUCCEEDED') break;
            if (in_array($st['data']['data']['status'] ?? '', ['FAILED', 'ABORTED', 'TIMED-OUT'], true)) {
                // The old code returned a bare 'apify_run_failed' —
                // not enough to diagnose anything. Carry the run
                // status + Apify's own status message (sanitized) so
                // the server log says WHY the run failed.
                $status = (string)($st['data']['data']['status'] ?? '');
                $smsg = $st['data']['data']['statusMessage'] ?? '';
                $detail = is_string($smsg) && $smsg !== '' ? ': ' . self::sanitizeApifyMessage($smsg) : '';
                return ['ok' => false, 'error' => 'apify_run_failed: ' . $status . $detail];
            }
        }
        ScrapeAnalytics::reconcile($estimate, isset($st['data']['data']['usageTotalUsd']) ? (float)$st['data']['data']['usageTotalUsd'] : null);
        $items = self::api('GET', '/v2/datasets/' . rawurlencode($datasetId) . '/items');
        if (!$items['ok']) return ['ok' => false, 'error' => $items['error'] ?? 'apify_http_error'];
        $item = $items['data'][0] ?? null;
        if (!$item) return ['ok' => false, 'error' => 'apify_no_data'];
        return ['ok' => true, 'item' => $item];
    }

    /**
     * Run ONE actor with an explicit input array and return its dataset
     * items. PROFILE-ONLY: deliberately a duplicate of runActor's polling
     * flow (not a shared refactor — the video fetch path must stay
     * byte-identical). The profile fetch uses it with a `profiles` input
     * instead of a video URL. Returns ALL items (a profile run returns
     * one row per video, plus possibly a profile row), not just the first.
     * @return array{ok:bool,error?:string,items?:array}
     */
    private static function runActorInput(string $actorId, array $input, int $maxPolls = 20): array {
        $estimate = ScrapeAnalytics::estimate($actorId, $input);
        if (self::$apiTransport === null && !ScrapeAnalytics::reserve($estimate)) return ['ok'=>false,'error'=>'apify_monthly_budget_cap'];
        $run = self::api('POST', '/v2/acts/' . rawurlencode($actorId) . '/runs?maxTotalChargeUsd=' . ScrapeAnalytics::runCap($actorId,$input), $input);
        if (!$run['ok']) return ['ok' => false, 'error' => $run['error'] ?? 'apify_http_error'];
        $runId = $run['data']['data']['id'] ?? null;
        $datasetId = $run['data']['data']['defaultDatasetId'] ?? null;
        if (!$runId || !$datasetId) return ['ok' => false, 'error' => 'apify_unexpected_response'];
        // Poll for completion (max ~3s per poll). In tests the transport
        // answers immediately, so the sleep is skipped there — the poll
        // still runs once and breaks on SUCCEEDED.
        for ($i = 0; $i < $maxPolls; $i++) {
            if (self::$apiTransport === null) sleep(3);
            $st = self::api('GET', '/v2/actor-runs/' . rawurlencode($runId));
            if (!$st['ok']) return ['ok' => false, 'error' => $st['error'] ?? 'apify_http_error'];
            if (($st['data']['data']['status'] ?? '') === 'SUCCEEDED') break;
            if (in_array($st['data']['data']['status'] ?? '', ['FAILED', 'ABORTED', 'TIMED-OUT'], true)) {
                // The old code returned a bare 'apify_run_failed' —
                // not enough to diagnose anything. Carry the run
                // status + Apify's own status message (sanitized) so
                // the server log says WHY the run failed.
                $status = (string)($st['data']['data']['status'] ?? '');
                $smsg = $st['data']['data']['statusMessage'] ?? '';
                $detail = is_string($smsg) && $smsg !== '' ? ': ' . self::sanitizeApifyMessage($smsg) : '';
                return ['ok' => false, 'error' => 'apify_run_failed: ' . $status . $detail];
            }
        }
        ScrapeAnalytics::reconcile($estimate, isset($st['data']['data']['usageTotalUsd']) ? (float)$st['data']['data']['usageTotalUsd'] : null);
        $items = self::api('GET', '/v2/datasets/' . rawurlencode($datasetId) . '/items');
        if (!$items['ok']) return ['ok' => false, 'error' => $items['error'] ?? 'apify_http_error'];
        $list = $items['data'] ?? null;
        if (!is_array($list) || $list === []) return ['ok' => false, 'error' => 'apify_no_data'];
        return ['ok' => true, 'items' => array_values($list)];
    }

    /**
     * Merge a second actor's item into actor 1's mapped data — preview
     * source only. Actor 2's preview URLs are APPENDED to actor 1's
     * candidate list (deduped, actor 1 first): the download loop tries
     * them in order, so a second host gets its chance when actor 1's
     * URL 403s. The primary stays actor 1's whenever it has one — it
     * becomes actor 2's only when actor 1 gave none. The cover fills
     * ONLY when actor 1 had none. Counts, title, author, duration and
     * posted date are never touched: actor 1 stays authoritative for
     * everything except the playable video. Pure function (unit-tested
     * with fixtures).
     */
    public static function mergeSecondActor(array $mapped, array $item2): array {
        $urls2 = self::previewUrls($item2);
        if ($urls2 !== []) {
            $merged = array_values(array_unique(array_merge($mapped['video_preview_urls'] ?? [], $urls2)));
            $mapped['video_preview_urls'] = $merged;
            if (($mapped['video_preview_url'] ?? '') === '') {
                $mapped['video_preview_url'] = $merged[0];
                $mapped['video_preview_field'] = 'actor2:' . self::previewFieldUsed($item2);
            }
        }
        if (($mapped['thumbnail_url'] ?? '') === '') {
            $mapped['thumbnail_url'] = self::coverUrl($item2);
        }
        return $mapped;
    }

    /**
     * A TikTok web-page URL (www.tiktok.com/@user/video/…) is never a
     * playable media file: the actor's top-level videoUrl is the page,
     * not the CDN video. Skip it everywhere a preview/thumbnail URL is
     * picked, so a page URL can never render as a dead <video> player.
     * CDN hosts (v16-*.tiktok.com, *.akamaized.net, *.tiktokcdn.com)
     * are untouched — only the two page hosts are excluded.
     */
    private static function isPageUrl(string $u): bool {
        $host = strtolower((string)parse_url($u, PHP_URL_HOST));
        return $host === 'www.tiktok.com' || $host === 'tiktok.com';
    }

    /** The cover image for an actor item (shared by mapItem + mergeSecondActor). */
    private static function coverUrl(array $item): string {
        $videoMeta = is_array($item['videoMeta'] ?? null) ? $item['videoMeta'] : [];
        $video = is_array($item['video'] ?? null) ? $item['video'] : [];
        $covers = is_array($item['covers'] ?? null) ? $item['covers'] : [];
        foreach ([$videoMeta['coverUrl'] ?? null, $covers['default'] ?? null, $item['coverUrl'] ?? null,
            $video['cover'] ?? null, $videoMeta['cover'] ?? null, $video['originCover'] ?? null,
            $video['dynamicCover'] ?? null, $item['cover'] ?? null] as $c) {
            // Same rule as the preview: an empty early field must not
            // block a real later one.
            $thumb = self::firstUrl($c);
            if ($thumb !== '') return $thumb;
        }
        return '';
    }

    /**
     * First usable URL out of a string / list / {urlList:[...]} value.
     * Skips empty strings and non-URLs instead of returning them, so an
     * empty early field never blocks a real later one.
     */
    private static function firstUrl(mixed $v): string {
        if (is_string($v)) {
            $v = trim($v);
            if (!str_starts_with($v, 'http://') && !str_starts_with($v, 'https://')) return '';
            // A TikTok page URL is not media — never hand it out as a
            // preview/thumbnail (see isPageUrl).
            return self::isPageUrl($v) ? '' : $v;
        }
        if (is_array($v)) {
            // fix50: Novi (and TikTok's raw API) carry the avatar as a
            // NESTED object {uri, url_list:[...], url_prefix} — the
            // snake_case url_list spelling is the documented one
            // (novihub.net tutorial; novidevelop.github.io Sep 2025
            // sample record). The camelCase urlList spelling is kept
            // for older payloads.
            if (isset($v['urlList']) && is_array($v['urlList'])) return self::firstUrl($v['urlList']);
            if (isset($v['url_list']) && is_array($v['url_list'])) return self::firstUrl($v['url_list']);
            foreach ($v as $el) {
                $u = self::firstUrl($el);
                if ($u !== '') return $u;
            }
        }
        return '';
    }

    /**
     * The preview fields, in preference order (direct play first, low
     * quality last), labelled for the server log. previewUrl() and
     * previewFieldUsed() share this list so the logged field is always
     * the one that actually supplied the URL.
     */
    private static function previewCandidates(array $item): array {
        $video = is_array($item['video'] ?? null) ? $item['video'] : [];
        $videoMeta = is_array($item['videoMeta'] ?? null) ? $item['videoMeta'] : [];
        return [
            'video.playAddr' => $video['playAddr'] ?? null,
            'videoMeta.playAddr' => $videoMeta['playAddr'] ?? null,
            'video.downloadAddr' => $video['downloadAddr'] ?? null,
            'videoMeta.downloadAddr' => $videoMeta['downloadAddr'] ?? null,
            'video.playUrl' => $video['playUrl'] ?? null,
            'videoMeta.playUrl' => $videoMeta['playUrl'] ?? null,
            'videoUrl' => $item['videoUrl'] ?? null,
            'playAddr' => $item['playAddr'] ?? null,
            'downloadAddr' => $item['downloadAddr'] ?? null,
            'playUrl' => $item['playUrl'] ?? null,
            'mediaUrls' => $item['mediaUrls'] ?? null,
            'video.playAddrLow' => $video['playAddrLow'] ?? null,
            'videoMeta.playAddrLow' => $videoMeta['playAddrLow'] ?? null,
            'video(string)' => is_string($item['video'] ?? null) ? $item['video'] : null,
        ];
    }

    /**
     * The playable video URL for an actor item. Tries every field name
     * the actor is known to return, nested under video / videoMeta and
     * at the top level, in preference order (direct play first, low
     * quality last). Returns '' when the actor genuinely gives none —
     * the review screen then says so honestly instead of guessing.
     */
    public static function previewUrl(array $item): string {
        foreach (self::previewCandidates($item) as $c) {
            $u = self::firstUrl($c);
            if ($u !== '') return $u;
        }
        return '';
    }

    /**
     * Every URL inside a candidate value — a string, a list, or
     * {urlList:[...]}. firstUrl() takes only the first; the download
     * wants all of them (a mediaUrls list may hold several mirrors).
     */
    private static function allUrls(mixed $v): array {
        $out = [];
        if (is_string($v)) {
            $v = trim($v);
            if ((str_starts_with($v, 'http://') || str_starts_with($v, 'https://')) && !self::isPageUrl($v)) $out[] = $v;
        } elseif (is_array($v)) {
            if (isset($v['urlList']) && is_array($v['urlList'])) {
                foreach ($v['urlList'] as $el) array_push($out, ...self::allUrls($el));
            } else {
                foreach ($v as $el) array_push($out, ...self::allUrls($el));
            }
        }
        return $out;
    }

    /**
     * Every preview URL the actor returned, in preference order
     * (duplicates removed). The fetch route tries them one by one for
     * the server-side download — the first candidate may be expired or
     * blocked while a later one still downloads.
     */
    public static function previewUrls(array $item): array {
        $out = [];
        foreach (self::previewCandidates($item) as $c) {
            foreach (self::allUrls($c) as $u) {
                if (!in_array($u, $out, true)) $out[] = $u;
            }
        }
        return $out;
    }

    /**
     * Which preview field supplied the URL ('' when none did). Logged
     * by fetchVideo so a broken player can be traced to the field
     * instead of guessed at.
     */
    public static function previewFieldUsed(array $item): string {
        foreach (self::previewCandidates($item) as $label => $c) {
            if (self::firstUrl($c) !== '') return $label;
        }
        return '';
    }

    /**
     * Keys-only report of which preview fields were present / empty /
     * absent in an actor item. Used by the server log when no preview
     * URL was found — never contains a value or a URL.
     */
    public static function previewFieldReport(array $item): string {
        $video = is_array($item['video'] ?? null) ? $item['video'] : [];
        $videoMeta = is_array($item['videoMeta'] ?? null) ? $item['videoMeta'] : [];
        $fields = [
            'video.playAddr' => $video['playAddr'] ?? null,
            'videoMeta.playAddr' => $videoMeta['playAddr'] ?? null,
            'video.downloadAddr' => $video['downloadAddr'] ?? null,
            'videoMeta.downloadAddr' => $videoMeta['downloadAddr'] ?? null,
            'video.playUrl' => $video['playUrl'] ?? null,
            'videoMeta.playUrl' => $videoMeta['playUrl'] ?? null,
            'videoUrl' => $item['videoUrl'] ?? null,
            'playAddr' => $item['playAddr'] ?? null,
            'downloadAddr' => $item['downloadAddr'] ?? null,
            'mediaUrls' => $item['mediaUrls'] ?? null,
            'video.playAddrLow' => $video['playAddrLow'] ?? null,
            'video(string)' => is_string($item['video'] ?? null) ? $item['video'] : null,
        ];
        $parts = [];
        foreach ($fields as $name => $v) {
            if ($v === null) $parts[] = $name . ':absent';
            elseif (self::firstUrl($v) !== '') $parts[] = $name . ':present';
            else $parts[] = $name . ':empty';
        }
        return implode(' ', $parts);
    }

    /**
     * Map one Apify actor item to our public-fields shape. Pure function
     * (unit-tested with fixtures) because the actor's response shape
     * varies: author lives under authorMeta.name / author.uniqueId /
     * authorMeta.nickName depending on the actor version, duration under
     * videoMeta.duration or video.duration, the cover under
     * videoMeta.coverUrl / covers.default / video.cover / top-level
     * cover, and the playable video under video.playAddr /
     * videoMeta.playAddr / video.downloadAddr / video.playUrl /
     * top-level videoUrl / mediaUrls / video-as-string (an expiring CDN
     * link — shown on the review screen only, never stored as the
     * board's video). Anything the actor does not give stays null/'' —
     * never invented. Empty / non-URL values never block later fields.
     */
    public static function mapItem(array $item, string $url): array {
        $authorMeta = is_array($item['authorMeta'] ?? null) ? $item['authorMeta'] : [];
        $author = is_array($item['author'] ?? null) ? $item['author'] : [];
        $authorName = $authorMeta['name'] ?? $author['uniqueId'] ?? $authorMeta['nickName']
            ?? $authorMeta['uniqueId'] ?? $author['nickname'] ?? '';
        if (!is_string($authorName)) $authorName = '';
        $videoMeta = is_array($item['videoMeta'] ?? null) ? $item['videoMeta'] : [];
        $video = is_array($item['video'] ?? null) ? $item['video'] : [];
        $covers = is_array($item['covers'] ?? null) ? $item['covers'] : [];
        $duration = null;
        foreach ([$videoMeta['duration'] ?? null, $video['duration'] ?? null, $item['duration'] ?? null] as $c) {
            if (is_numeric($c)) { $duration = $c; break; }
        }
        // The actor sometimes reports the duration twice — once rounded
        // to whole seconds (videoMeta.duration = 47) and once exact
        // (47.97). A fractional candidate is the exact value: prefer
        // it, so the hero badge shows "47.97s" like the reference.
        foreach ([$videoMeta['duration'] ?? null, $video['duration'] ?? null, $item['duration'] ?? null] as $c) {
            if (is_numeric($c) && fmod((float)$c, 1.0) != 0.0) { $duration = $c; break; }
        }
        $thumb = self::coverUrl($item);
        // Playable preview: every field name the actor is known to
        // return (see previewUrl) — nested under video / videoMeta and
        // at the top level, strings, lists and {urlList:[...]} alike.
        $preview = self::previewUrl($item);
        // p9corr fetch-layer extension (shared by the video AND profile
        // fetches — the same fields help both): the video's numeric id
        // (lets TikWM /user/posts rows be matched by id, not by list
        // position), the music/sound, and the author's avatar +
        // verification (the profile fetch reads them from authorMeta
        // when the actor carries them; the board fetch ignores them).
        $musicMeta = is_array($item['musicMeta'] ?? null) ? $item['musicMeta'] : (is_array($item['music'] ?? null) ? $item['music'] : []);
        $mt = is_string($musicMeta['musicName'] ?? null) ? trim((string)$musicMeta['musicName']) : '';
        if ($mt === '' && is_string($musicMeta['title'] ?? null)) $mt = trim((string)$musicMeta['title']);
        $ma = is_string($musicMeta['musicAuthor'] ?? null) ? trim((string)$musicMeta['musicAuthor']) : '';
        if ($ma === '' && is_string($musicMeta['author'] ?? null)) $ma = trim((string)$musicMeta['author']);
        $music = $mt !== '' ? ($ma !== '' ? $mt . ' — ' . $ma : $mt) : '';
        // Music cover (the player's spinning disc) — the actor returns
        // it under cover/coverUrl when it returns one at all; the disc
        // falls back to a plain spinning disc when it does not.
        $mCover = $musicMeta['cover'] ?? $musicMeta['coverUrl'] ?? $musicMeta['musicCover'] ?? '';
        if (!is_string($mCover)) $mCover = '';
        // Region (2-letter code, e.g. "US") — the player caption panel
        // shows it as "🇺🇸 US" next to the post date (tap-to-play spec
        // §2.2). The video row carries it; the author's region is the
        // fallback. Anything that is not a 2-letter code is dropped.
        $region = $item['region'] ?? $authorMeta['region'] ?? $author['region'] ?? '';
        if (!is_string($region)) $region = '';
        $region = strtoupper(trim($region));
        if (!preg_match('/^[A-Z]{2}$/', $region)) $region = '';
        // fix49: same avatarLarger/avatarThumb spellings as the
        // profile mapper above — the actor's author block varies by
        // run, so every spelling is tried before the field is left
        // empty (before this fix only avatar/avatarMedium were tried).
        // fix50 (2026-12-08) — same nested-object shape as Novi (see
        // mapNoviItem): the avatar may be {uri, url_list:[...]}, and
        // the old string-only chain dropped every nested object (and
        // trim() below would fatal on an array in PHP 8). Route all
        // spellings/sizes through firstUrl(), largest first.
        $aAvatar = self::firstUrl([
            $authorMeta['avatar_larger'] ?? null, $authorMeta['avatarLarger'] ?? null,
            $authorMeta['avatar_medium'] ?? null, $authorMeta['avatarMedium'] ?? null,
            $authorMeta['avatar_300x300'] ?? null, $authorMeta['avatar_168x168'] ?? null,
            $authorMeta['avatar_thumb'] ?? null, $authorMeta['avatarThumb'] ?? null,
            $authorMeta['avatar'] ?? null,
            $author['avatar_larger'] ?? null, $author['avatarLarger'] ?? null,
            $author['avatar_medium'] ?? null, $author['avatarMedium'] ?? null,
            $author['avatar_300x300'] ?? null, $author['avatar_168x168'] ?? null,
            $author['avatar_thumb'] ?? null, $author['avatarThumb'] ?? null,
            $author['avatar'] ?? null,
        ]);
        $aVerified = $authorMeta['verified'] ?? $author['verified'] ?? null;
        $vid = $item['id'] ?? $item['awemeId'] ?? $item['aweme_id'] ?? null;
        // fix53 (2026-12-08): the video's TRUE dimensions. The TikTok
        // video object carries width/height (videoMeta/video) — the
        // feed sizes from THESE (stored at fetch time), NEVER from the
        // cover: TikTok covers are NOT the video's aspect (proven live
        // 2026-12-08: 486x648 3:4 covers for 1080x1920 9:16 videos —
        // Serie A + The Times render 0.68/0.74 instead of 9:16).
        // Null when the actor does not return them — ffprobe fills
        // them at download time (FetchJobService). Never invented.
        $vw = null; $vh = null;
        foreach ([$videoMeta['width'] ?? null, $video['width'] ?? null, $item['width'] ?? null, $videoMeta['videoWidth'] ?? null, $video['videoWidth'] ?? null] as $c) {
            if (is_numeric($c) && (int)$c > 0 && (int)$c <= 8192) { $vw = (int)$c; break; }
        }
        foreach ([$videoMeta['height'] ?? null, $video['height'] ?? null, $item['height'] ?? null, $videoMeta['videoHeight'] ?? null, $video['videoHeight'] ?? null] as $c) {
            if (is_numeric($c) && (int)$c > 0 && (int)$c <= 8192) { $vh = (int)$c; break; }
        }
        $hashtags = ScrapeAnalytics::hashtags((string)($item['text'] ?? $item['desc'] ?? ''), (array)($item['hashtags'] ?? $item['challenges'] ?? []));
        $mentions = [];
        foreach ((array)($item['mentions'] ?? []) as $men) $mentions[] = is_array($men) ? (string)($men['uniqueId'] ?? $men['name'] ?? '') : (string)$men;
        $subtitle = '';
        foreach (['subtitleText','subtitles','transcript'] as $sk) {
            if (is_string($item[$sk] ?? null)) { $subtitle = mb_substr(trim($item[$sk]),0,4000); break; }
            if (is_array($item[$sk] ?? null)) { $subtitle = mb_substr(trim(implode(' ', array_map(fn($x)=>is_array($x)?(string)($x['text']??''):(string)$x,$item[$sk]))),0,4000); break; }
        }
        return [
            'hashtags' => $hashtags,
            'mentions' => array_values(array_filter(array_unique($mentions))),
            'subtitle_text' => $subtitle,
            'music_id' => (string)($musicMeta['musicId'] ?? $musicMeta['id'] ?? ''),
            'title' => $item['text'] ?? $item['desc'] ?? '',
            'author' => trim($authorName),
            'video_url' => $url,
            'video_id' => ($vid !== null && $vid !== '') ? (string)$vid : null,
            'video_width' => $vw,
            'video_height' => $vh,
            'music' => $music,
            'music_cover' => trim($mCover),
            'region' => $region !== '' ? $region : null,
            'author_avatar' => trim($aAvatar),
            'author_verified' => is_bool($aVerified) ? $aVerified : null,
            // Cover image: the board hero renders this instead of the grey
            // placeholder (stored locally by the fetch route — never
            // hotlinked, and never invented when the actor gives none).
            'thumbnail_url' => $thumb,
            // Playable preview for the post-fetch review screen only.
            // Expiring CDN link — never persisted on the board.
            'video_preview_url' => $preview,
            // Every candidate URL, in preference order — the fetch route
            // downloads them one by one until one stores as a real
            // video (the first may be expired while a later one works).
            'video_preview_urls' => self::previewUrls($item),
            // Which actor field supplied it — logged by fetchVideo and
            // carried through the review so a broken player is traceable.
            'video_preview_field' => self::previewFieldUsed($item),
            'duration_s' => isset($duration) && is_numeric($duration) ? (float)$duration : null,
            // createTime is a UTC epoch: keep the TIME, converted to the
            // app timezone (APP_TZ), so the board shows "Posted on
            // Dec 3, 2026, 7:49 AM" like the reference — not date-only.
            'posted_at' => isset($item['createTime']) ? date('Y-m-d H:i:s', (int)$item['createTime']) : null,
            'views' => isset($item['playCount']) ? (int)$item['playCount'] : null,
            'likes' => isset($item['diggCount']) ? (int)$item['diggCount'] : null,
            'comments' => isset($item['commentCount']) ? (int)$item['commentCount'] : null,
            'shares' => isset($item['shareCount']) ? (int)$item['shareCount'] : null,
            'saves' => isset($item['collectCount']) ? (int)$item['collectCount'] : null,
        ];
    }

    private static function api(string $method, string $path, ?array $body = null): array {
        // Test seam (see setApiTransport): the injected transport
        // answers instead of curl, so fetchVideo is testable without
        // a real Apify account or network.
        if (self::$apiTransport !== null) {
            return (array)call_user_func(self::$apiTransport, $method, $path, $body);
        }
        $ch = curl_init('https://api.apify.com' . $path . (str_contains($path,'?')?'&':'?') . 'token=' . rawurlencode(self::apiKey()));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        ]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false || $code >= 400) {
            // The old code returned only 'apify_http_<code>' — the
            // reason for the failure stayed inside Apify's response
            // body and the log could not say why a run was rejected
            // (e.g. a wrong input field). Carry Apify's own error
            // message, sanitized — never a URL, never a token, never
            // the key.
            $msg = $err;
            if (is_string($raw) && $raw !== '') {
                $dec = json_decode($raw, true);
                $em = is_array($dec['error'] ?? null) ? ($dec['error']['message'] ?? '') : (is_string($dec['error'] ?? null) ? (string)$dec['error'] : '');
                if (is_string($em) && $em !== '') $msg = $em;
            }
            $msg = self::sanitizeApifyMessage((string)$msg);
            return ['ok' => false, 'error' => 'apify_http_' . $code . ($msg !== '' ? ': ' . $msg : '')];
        }
        $data = json_decode((string)$raw, true);
        return ['ok' => true, 'data' => $data];
    }
}
