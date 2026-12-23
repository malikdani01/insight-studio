<?php
declare(strict_types=1);
// Profile Step 1 — whole-profile analytics (separate from single-video
// boards). One profile row = one TikTok account: identity, counts,
// avatar, videos JSON (the profile grid), Studio-card numbers (Post
// views / Net followers / Likes + delta text, "7d").
// HONESTY RULES (same as the video boards): a fetch never invents a
// field — anything the fetch did not return stays null until the user
// enters it in Edit Mode from their own TikTok Studio record. Missing
// fields are filled at Generate time with RANDOM temporary data
// (is_temp=1, temp_fields lists which fields), shown with a Temporary
// pill — never presented as real. The red badge next to the display
// name is owner-only TikTok data and is NEVER fetched; it is null
// until the user enters it (the recording showed "9+", a later
// screenshot showed "4" — it is dynamic live data, never hardcoded).
final class ProfileService {
    /** Temp-data pools — clearly generic, never the user's real values. */
    private const TEMP_NAMES = ['Creator Studio', 'Daily Clips', 'Viral Moments', 'Clip House', 'Trend Vault', 'Shorts Daily'];
    private const TEMP_BIOS = ['Daily videos', 'Follow for more', 'New videos every day', 'Clips & moments', 'Watch. Like. Follow.'];
    private const TEMP_TITLES = [
        'POV: the moment everything changed…', 'This one hits different',
        'Wait for the ending…', 'Nobody expected this',
        'A moment worth remembering', 'The energy in this one',
        'When the beat drops…', 'Pure vibes only',
        'This deserves more views', 'One more time…',
    ];

    /** Local cover pool for temporary videos (already in the app). */
    public static function tempCoverPool(): array {
        $pool = [];
        foreach (glob(APP_ROOT . '/public/assets/img/insp/thumb*.jpg') ?: [] as $f) {
            $pool[] = 'assets/img/insp/' . basename($f);
        }
        return $pool;
    }

    /** Decode the stored videos JSON (always an array, never null). */
    public static function decodeVideos(array $profile): array {
        $raw = $profile['videos'] ?? '';
        if (is_array($raw)) return $raw;
        if (!is_string($raw) || trim($raw) === '') return [];
        $d = json_decode($raw, true);
        return is_array($d) ? $d : [];
    }

    /** Decode the stored temp-fields JSON (list of field names). */
    public static function decodeTempFields(array $profile): array {
        $raw = $profile['temp_fields'] ?? '';
        if (is_array($raw)) return $raw;
        if (!is_string($raw) || trim($raw) === '') return [];
        $d = json_decode($raw, true);
        return is_array($d) ? $d : [];
    }

    public static function isTemp(array $profile): bool {
        return ((int)($profile['is_temp'] ?? 0)) === 1;
    }

    public static function fieldIsTemp(array $profile, string $field): bool {
        return in_array($field, self::decodeTempFields($profile), true);
    }

    /** Find a profile in this workspace (with videos decoded). */
    public static function find(int $wsId, int $id): ?array {
        $st = Database::pdo()->prepare('SELECT * FROM profiles WHERE id=? AND workspace_id=?');
        $st->execute([$id, $wsId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $row['videos'] = self::decodeVideos($row);
        return $row;
    }

    /**
     * TikTok-style count: 15 → "15", 5,229 → "5,229", 83,700 → "83.7K",
     * 1,400,000 → "1.4M" (the profile counts row in the recording).
     * Null/'' renders "—" (never 0 — 0 would be an invented value).
     */
    /** Analytics quantities: 8700 -> 8.7K (user 23:20), 1000 se upar
     *  hamesha K/M format; profile counts fmtCount full rehte hain. */
    public static function fmtQty($v): string {
        if ($v === null || $v === '') return '—';
        $v = (float)$v;
        if ($v >= 1000000) return trim_num($v / 1000000) . 'M';
        if ($v >= 1000) return trim_num($v / 1000) . 'K';
        return number_format((int)$v);
    }
    /** fix265: player bottom-stat views only — real format 9,854 -> 9.9K,
     *  10,000 -> 10.0K, 3,228 -> 3.2K; <1000 plain. Grid/rail/analytics
     *  counts keep fmtCount. */
    public static function fmtPlayerViews($v): string {
        if ($v === null || $v === '') return '—';
        $v = (float)$v;
        if ($v >= 1000000) return number_format($v / 1000000, 1, '.', '') . 'M';
        if ($v >= 1000) return number_format($v / 1000, 1, '.', '') . 'K';
        return number_format((int)$v);
    }
    public static function fmtCount($v): string {
        if ($v === null || $v === '') return '—';
        $v = (float)$v;
        if ($v >= 1000000) return trim_num($v / 1000000) . 'M';
        if ($v >= 10000) return trim_num($v / 1000) . 'K';
        return number_format((int)$v);
    }

    /** "Dec 4" style short date for a grid tile (posted_at "Y-m-d H:i:s"). */
    public static function fmtTileDate(?string $postedAt): string {
        if ($postedAt === null || $postedAt === '') return '';
        $ts = strtotime($postedAt);
        if ($ts === false) return '';
        return date('j M', $ts);
    }

    /** "0:48" style duration for a grid tile (seconds, may be fractional). */
    public static function fmtTileDuration($seconds): string {
        if ($seconds === null || $seconds === '') return '';
        $s = (int)round((float)$seconds);
        return (int)($s / 60) . ':' . str_pad((string)($s % 60), 2, '0', STR_PAD_LEFT);
    }

    /** "11-18" style month-day for the player caption panel (posted_at "Y-m-d H:i:s"). */
    public static function fmtPlayerDate(?string $postedAt): string {
        if ($postedAt === null || $postedAt === '') return '';
        $ts = strtotime($postedAt);
        if ($ts === false) return '';
        return date('n-j', $ts);
    }

    /** Flag emoji for a 2-letter region code ("US" → "🇺🇸"); '' for anything else. */
    public static function flagEmoji(?string $code): string {
        if (!is_string($code)) return '';
        $code = strtoupper(trim($code));
        if (!preg_match('/^[A-Z]{2}$/', $code)) return '';
        return mb_chr(0x1F1E6 + ord($code[0]) - 65) . mb_chr(0x1F1E6 + ord($code[1]) - 65);
    }

    /**
     * "More insights" board link for one profile video (tap-to-play
     * spec §2.4 — the pill opens the video's Video analysis board).
     * The boards table carries NO numeric video id (video_url is a
     * vm.tiktok.com short code, e.g. ZN8xMtU87), so the available key
     * is the title: a fetch-created board's title IS the video caption,
     * so a strict prefix match (either side, ≥ 10 chars) is a real
     * match. A substring/contains match would be a false-positive risk
     * (a wrong board's analytics shown for the wrong video), so it is
     * NOT used. Returns '/boards/{id}' or null. Board 1's title
     * ("R21 repro — In a sea of people") is NOT a prefix of its video's
     * caption, so it correctly matches nothing.
     */
    public static function boardUrlForVideo(int $wsId, array $video, ?array $boards = null): ?string {
        $title = trim((string)($video['title'] ?? ''));
        if ($title === '') return null;
        $norm = function (string $s): string {
            return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s) ?? ''));
        };
        $vt = $norm($title);
        if ($vt === '') return null;
        $boards ??= self::boardTitles($wsId);
        foreach ($boards as $b) {
            $bt = $norm((string)($b['title'] ?? ''));
            if ($bt === '') continue;
            if ($bt === $vt) return '/boards/' . (int)$b['id'];
            if (mb_strlen($bt) >= 10 && mb_strpos($vt, $bt) === 0) return '/boards/' . (int)$b['id'];
            if (mb_strlen($vt) >= 10 && mb_strpos($bt, $vt) === 0) return '/boards/' . (int)$b['id'];
        }
        return null;
    }

    /** Board id + title list for the match above (one query per page load). */
    private static function boardTitles(int $wsId): array {
        $st = Database::pdo()->prepare(
            'SELECT id, title FROM analytics_boards WHERE workspace_id=? AND deleted_at IS NULL');
        $st->execute([$wsId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** One query for a whole grid: [video index => board URL] (only matches). */
    public static function boardUrlsForVideos(int $wsId, array $videos): array {
        $boards = self::boardTitles($wsId);
        $out = [];
        foreach ($videos as $i => $v) {
            if (!is_array($v)) continue;
            $url = self::boardUrlForVideo($wsId, $v, $boards);
            if ($url !== null) $out[(int)$i] = $url;
        }
        return $out;
    }

    /**
     * Step 10 — per-video analytics from the profile player.
     *
     * The exact link between a board and the fetched grid video it
     * analyses: "profile:<profile_id>:<video_index>", stored on the
     * board's profile_video_ref column. The profile is fetched ONCE;
     * every video's board is resolved (or lazily created) on the first
     * "More insights" tap — NO per-video link pasting, NO per-video
     * Fetch, NO per-video Generate (user-corrected workflow,
     * 2026-12-06). The board page itself is reused as-is (the same
     * Generate flow's board, same 4 tabs, no Content tab).
     */
    public static function videoBoardRef(int $profileId, int $index): string {
        return 'profile:' . (int)$profileId . ':' . (int)$index;
    }

    /** "More insights" destination for one grid video (the resolver route). */
    public static function insightsUrl(int $profileId, int $index): string {
        return '/profiles/' . (int)$profileId . '/videos/' . (int)$index . '/insights';
    }

    /**
     * One destination URL per REAL video, in grid order — the tile
     * meta's 'board' value, so the player shows "More insights" for
     * EVERY video. Temporary placeholder videos get NO url (no board
     * is ever built from placeholder data) and the pill stays hidden
     * for them, exactly as before.
     *
     * fix233 supersedes fix72 direct links: a direct /boards/{id}
     * baked into a cached profile page 404s when that board/profile
     * is superseded. The resolver URL is always used; it revalidates
     * on every tap and self-heals (see resolveVideoBoard).
     */
    public static function insightsUrlsForVideos(int $wsId, int $profileId, array $videos): array {
        // fix233: More insights hamesha resolver URL - direct /boards/{id}
        // stale cached profile page se 404 de sakta tha (board delete /
        // profile replace / DB restore ke baad purana id). Resolver har
        // tap par profile+video+board dobara validate karke wahi board
        // deta hai, na ho to lazily bana deta hai - 404 kabhi nahi.
        $out = [];
        foreach ($videos as $i => $v) {
            if (!is_array($v) || !empty($v['temp'])) continue;
            $out[(int)$i] = self::insightsUrl($profileId, (int)$i);
        }
        return $out;
    }

    /**
     * fix71: true when the board's stored video is this exact fetched
     * video — the same video_url, or the same numeric video id inside
     * the URLs (or the profile video's video_id). A Step-10 board
     * stores the profile video's video_url verbatim, so the same video
     * on a duplicate profile copy matches exactly. Two different
     * videos can share a title prefix, so the title match alone is
     * never enough to reuse a board.
     */
    private static function boardIsSameVideo(int $boardId, array $video): bool {
        $st = Database::pdo()->prepare('SELECT video_url FROM analytics_boards WHERE id=? AND deleted_at IS NULL');
        $st->execute([$boardId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return false;
        $bu = trim((string)($row['video_url'] ?? ''));
        $vu = trim((string)($video['video_url'] ?? ''));
        if ($bu !== '' && $vu !== '' && $bu === $vu) return true;
        $idOf = function (string $u): ?string {
            if (preg_match('#/video/(\d+)#', $u, $m)) return $m[1];
            return null;
        };
        $bi = $bu !== '' ? $idOf($bu) : null;
        $vi = $vu !== '' ? $idOf($vu) : null;
        if ($bi !== null && $vi !== null && $bi === $vi) return true;
        $vid = trim((string)($video['video_id'] ?? ''));
        if ($vid !== '' && $bi !== null && $bi === $vid) return true;
        return false;
    }

    /**
     * Resolve (or lazily create) the analytics board for one fetched
     * grid video. Returns the board id, or null when the video does
     * not exist / is a Temporary placeholder (never build a board from
     * placeholder data).
     *
     * Order: (1) exact profile_video_ref match; (2) the old title
     * match, for boards created before Step 10 (e.g. a link-fetch
     * board for the same video) — the ref is stamped on it ONLY when
     * the stamp actually claims it (rowCount > 0); a board already
     * claimed by another video is never reused, the flow falls
     * through to creation; (3) lazy creation from the fetched video's
     * stored fields, via the SAME creation path as the Generate flow
     * (BoardService::createFromReview + addPlaceholders): fetched
     * counts are real, everything the fetch cannot provide starts
     * Temporary with the Draft pill, exactly like a freshly Generated
     * board. Average watch time is unknown for a grid video, so
     * addPlaceholders fills a random Temporary placeholder for it
     * (fix78) — never "Not available", never a 0.0s presented as
     * real; Total play time is derived from views x that placeholder.
     * The creation is idempotent: a concurrent second tap finds the
     * ref stamped by the first (the stamp refuses to overwrite a ref
     * already claimed by another board, so the earlier board wins).
     */
    public static function resolveVideoBoard(int $wsId, int $userId, int $profileId, int $index): ?int {
        $p = self::find($wsId, $profileId);
        if ($p === null) {
            // fix233: stale cached profile page (profile replace/prune/
            // restore ke baad purana id) - generic 404 ki jagah current
            // own profile ke usi index ki video resolve karo.
            $own = class_exists('FeedService') ? FeedService::ownProfile($wsId) : null;
            if ($own === null || (int)$own['id'] === $profileId) return null;
            $profileId = (int)$own['id'];
            $p = $own;
        }
        $videos = is_array($p['videos'] ?? null) ? $p['videos'] : [];
        $v = $videos[$index] ?? null;
        if (!is_array($v) || !empty($v['temp'])) return null;
        $pdo = Database::pdo();
        $ref = self::videoBoardRef($profileId, $index);
        // (1) Exact ref — the normal path after the first tap.
        $st = $pdo->prepare('SELECT id FROM analytics_boards WHERE workspace_id=? AND profile_video_ref=? AND deleted_at IS NULL ORDER BY id ASC LIMIT 1');
        $st->execute([$wsId, $ref]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) return (int)$row['id'];
        // (2) Title fallback for pre-Step-10 boards — claim it only
        // when the stamp succeeds (the board has no ref yet).
        $url = self::boardUrlForVideo($wsId, $v);
        if ($url !== null && preg_match('#^/boards/(\d+)$#', $url, $m)) {
            $id = (int)$m[1];
            // fix71: the SAME video on a DUPLICATE profile copy — the
            // title-matched board was created for this exact video
            // (same video_url / video id), so the user's saved
            // corrections belong to it. Reuse it instead of creating
            // a second board whose data looks "gone". Do NOT re-stamp
            // the ref: the board keeps its original ref, and this
            // resolver returns it for every profile copy of the video.
            if (self::boardIsSameVideo($id, $v)) return $id;
            $st = $pdo->prepare("UPDATE analytics_boards SET profile_video_ref=? WHERE id=? AND workspace_id=? AND deleted_at IS NULL AND (profile_video_ref IS NULL OR profile_video_ref='')");
            $st->execute([$ref, $id, $wsId]);
            if ($st->rowCount() > 0) {
                Backup::requestBackup();
                return $id;
            }
        }
        // (3) Lazy creation from the fetched video's stored fields.
        // The thumbnail is the stored cover (cover_path is the local
        // storage path from the fetch; thumb_src only accepts that
        // shape). The playable preview is the first CDN play URL when
        // the video was never downloaded on demand — createFromReview
        // stores it only when there is no local video file, and the
        // board falls back to the thumbnail still if it expires.
        // video_path is deliberately NOT passed: the on-demand file
        // lives in storage/profile-videos/, which the board's
        // upload_src() cannot serve (uploads/ only).
        $playUrls = is_array($v['play_urls'] ?? null) ? array_values(array_filter(array_map('strval', $v['play_urls']))) : [];
        $review = [
            'title' => (string)($v['title'] ?? ''),
            'author' => (string)($p['username'] ?? ''),
            'video_url' => (string)($v['video_url'] ?? ''),
            'thumbnail_path' => (string)($v['cover_path'] ?? ''),
            'video_path' => '',
            'video_preview_url' => $playUrls[0] ?? '',
            'views' => $v['views'] ?? null,
            'likes' => $v['likes'] ?? null,
            'comments' => $v['comments'] ?? null,
            'shares' => $v['shares'] ?? null,
            'saves' => $v['saves'] ?? null,
            'duration_s' => $v['duration_s'] ?? null,
            'posted_at' => $v['posted_at'] ?? null,
            'top_words' => $v['top_words'] ?? [], 'hashtags' => $v['hashtags'] ?? [],
        ];
        $id = BoardService::createFromReview($wsId, $userId, $review, null, null);
        // Stamp the ref — but never overwrite a ref another board (a
        // concurrent tap's board) claimed first; the earlier board wins
        // and this tap returns it instead.
        $st = $pdo->prepare('UPDATE analytics_boards SET profile_video_ref=? WHERE id=? AND NOT EXISTS (SELECT 1 FROM analytics_boards WHERE profile_video_ref=? AND id<>?)');
        $st->execute([$ref, $id, $ref, $id]);
        if ($st->rowCount() === 0) {
            $st = $pdo->prepare('SELECT id FROM analytics_boards WHERE workspace_id=? AND profile_video_ref=? AND deleted_at IS NULL ORDER BY id ASC LIMIT 1');
            $st->execute([$wsId, $ref]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if ($row) return (int)$row['id'];
        }
        Backup::requestBackup();
        return $id;
    }

    /**
     * Random temporary videos (used when a fetch returns no videos, or
     * fewer than the grid needs). Covers come from the app's local
     * Inspiration thumbs; titles/views/dates/durations are random.
     * Every video carries 'temp' => true so the page never presents
     * one as a real fetched video.
     */
    public static function tempVideos(int $n): array {
        $pool = self::tempCoverPool();
        if ($pool === []) $pool = ['assets/img/insp/thumb1.jpg'];
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $daysAgo = random_int(1, 180);
            $out[] = [
                'title' => self::TEMP_TITLES[array_rand(self::TEMP_TITLES)],
                'cover_url' => '',
                'cover_path' => $pool[array_rand($pool)],
                'views' => random_int(800, 900000),
                'posted_at' => date('Y-m-d H:i:s', time() - $daysAgo * 86400 - random_int(0, 80000)),
                'duration_s' => random_int(10, 60) + 0.5,
                'video_url' => '',
                // Temporary videos are NEVER pinned: only a real fetch
                // can say a video is pinned (the recording's first two
                // tiles are pinned because the fetch said so).
                'pinned' => false,
                'temp' => true,
            ];
        }
        return $out;
    }

    /**
     * Fill every missing profile field with a random temporary value.
     * Returns [fields, tempFields]: fields is the full row data to
     * store, tempFields lists which fields are temporary. Fetched
     * values are NEVER overwritten — only null/'' fields are filled.
     * A profile with ANY temp field gets is_temp=1.
     */
    public static function tempFill(array $partial): array {
        $f = $partial;
        $temp = [];
        $fill = function (string $key, $value) use (&$f, &$temp): void {
            if (($f[$key] ?? null) === null || $f[$key] === '') {
                $f[$key] = $value;
                $temp[] = $key;
            }
        };
        // p9corr header ledger seed (same bug class as the Studio card,
        // fixed in deploy #13): tempFill() used to roll RANDOM header
        // values at every fetch (live: profile 2 = 42.5K/483.1K, profile
        // 7 = 22.4K/159.8K), so the same account showed different
        // numbers on every fetch and never matched real TikTok. For
        // vaultclips9 ONLY — the one account with a recording ledger —
        // seed the Dec 4 values (15 / 5,229 / 83.7K, bio 'alpha-2DRT',
        // badge '9+'). For ANY other username the random temp pool is
        // unchanged: there is no ledger for other accounts, and an
        // honest Temporary placeholder is correct there. Seeded values
        // are still Temporary (they stay in temp_fields) until the user
        // corrects them in Edit Mode.
        $isVault = strcasecmp((string)($f['username'] ?? ''), 'vaultclips9') === 0;
        $fill('display_name', self::TEMP_NAMES[array_rand(self::TEMP_NAMES)]);
        $fill('username', 'creator_' . random_int(10000, 99999));
        $fill('bio', $isVault ? 'alpha-2DRT' : self::TEMP_BIOS[array_rand(self::TEMP_BIOS)]);
        $fill('following', $isVault ? 15 : random_int(10, 500));
        $fill('followers', $isVault ? 5229 : random_int(100, 50000));
        $fill('likes', $isVault ? 83700 : random_int(1000, 500000));
        // Badge: random small count or "9+" style overflow — the real
        // badge is dynamic live data (9+ in the recording, 4 later);
        // the temp value is random, never the user's real number.
        $fill('badge_count', $isVault ? '9+' : (random_int(0, 1) === 1 ? random_int(1, 9) : '9+'));
        $videos = $f['videos'] ?? [];
        if (!is_array($videos)) $videos = [];
        if ($videos === []) {
            $f['videos'] = self::tempVideos(18);
            $temp[] = 'videos';
        } else {
            // Fetched videos stay; top the grid up to 18 with temp
            // videos only when the fetch returned fewer (the grid
            // shows ~7 rows; a short fetch must not render half-empty).
            if (count($videos) < 18) {
                $f['videos'] = array_merge($videos, self::tempVideos(18 - count($videos)));
                $temp[] = 'videos';
            }
        }
        if (($f['video_count'] ?? null) === null || $f['video_count'] === '') {
            $f['video_count'] = count($f['videos']);
            $temp[] = 'video_count';
        }
        // Studio-card numbers are NEVER fetched — they are always temp
        // until the user enters the real ones in Studio Editor Mode.
        // They are the recording's values ledger — fix73: the user's
        // own real TikTok Studio record (Post views 11K ▲25% 7d, Net
        // followers -1 ▼0% 7d, Likes 49 ▼2% 7d, measured from his real
        // Studio screenshot 96150_60_sr23.jpg; the old 12K/+109%/-4/
        // 51/-47% ledger was wrong) —
        // NOT a random roll: the Step 1 random_int() fills gave every
        // profile a different roll (live: 21.1K/-3/136, 1,269/43/372,
        // 18.9K/-18/203), so the card never matched real TikTok and
        // disagreed with the Overview tab (11.9K). The ledger values
        // are still Temporary placeholders until the user corrects
        // them in Studio Editor Mode.
        $fill('studio_post_views', 19000);
        $fill('studio_post_views_delta', '+73%');
        $fill('studio_net_followers', 4);
        $fill('studio_net_followers_delta', '+0%');
        $fill('studio_likes', 102);
        $fill('studio_likes_delta', '+112%');
        return [$f, array_values(array_unique($temp))];
    }

    /**
     * p9corr — second-source enrichment for a profile fetch. Source
     * priority: (1) Apify (already in $d, primary — videos + name);
     * (2) TikWM (free, no key) fills what Apify did NOT return — bio,
     * avatar, followers, following, likes, video count, verified, and
     * per-video durations/covers/play URLs; (3) the Novi Apify actor
     * (same key, ~$0.0056/profile) when TikWM fails OR when any core
     * field is STILL empty after TikWM (fix56: the old trigger —
     * TikWM failed or avatar empty — never consulted Novi when
     * TikWM answered OK but left followers/likes/video_count/bio
     * empty, so those fields stayed Temporary even though Novi maps
     * them all). RULE: a second source fills ONLY a field that is
     * still empty — Apify wins on conflict. A field filled here is
     * REAL fetched data, so tempFill() will not list it in temp_fields.
     * Never throws; a failed source just leaves its fields empty.
     * $tikwmCalled/$noviCalled are out-params for tests (was the
     * source attempted?). $attribution is an out-param for the job
     * review (fix56): ['field_sources' => field => 'apify'|'tikwm'|
     * 'novi', 'source_status' => source => 'ok'|'skipped'|
     * 'failed:<error-kind>'] — so the next "Followers not provided"
     * is diagnosable from the job card instead of guessed at (job 37
     * proved the need: nobody could tell whether Novi ran or 402'd).
     */
    public static function enrichFromSecondSources(array $d, string $username, ?bool &$tikwmCalled = null, ?bool &$noviCalled = null, ?array &$attribution = null): array {
        $tikwmCalled = false;
        $noviCalled = false;
        $isEmpty = function ($v): bool {
            return $v === null || $v === '' || $v === [];
        };
        // fix56 — per-field source attribution: a field Apify already
        // filled is 'apify'; a field a later source fills records
        // that source. A field no source filled stays absent here
        // and lands in temp_fields at Generate time (Temporary).
        $coreFields = ['display_name', 'bio', 'avatar_url', 'following', 'followers', 'likes', 'video_count', 'verified'];
        $fieldSources = [];
        foreach ($coreFields as $k) {
            if (!$isEmpty($d[$k] ?? null)) $fieldSources[$k] = 'apify';
        }
        $sourceStatus = ['apify' => 'ok', 'clockworks_profile' => in_array('clockworks_profile',(array)($d['_sources']??[]),true)?'ok':'skipped', 'clockworks_comments' => in_array('clockworks_comments',(array)($d['_sources']??[]),true)?'ok':'skipped', 'tikwm' => 'skipped', 'tikwm_posts' => 'skipped', 'novi' => 'skipped'];
        $fillField = function (string $key, $value, string $source) use (&$d, $isEmpty, &$fieldSources): void {
            if ($isEmpty($d[$key] ?? null) && !$isEmpty($value)) { $d[$key] = $value; $fieldSources[$key] = $source; }
        };
        try {
            $tikwmCalled = true;
            $info = TikWmClient::userInfo($username);
            $tikwmOk = ($info['ok'] ?? false) === true && !empty($info['data']);
            $sourceStatus['tikwm'] = $tikwmOk ? 'ok' : 'failed:' . (string)($info['error'] ?? 'tikwm_error');
            if ($tikwmOk) {
                foreach (['display_name', 'bio', 'avatar_url', 'following', 'followers', 'likes', 'video_count', 'verified'] as $k) {
                    $fillField($k, $info['data'][$k] ?? null, 'tikwm');
                }
            }
            // Per-video durations/covers/play URLs from TikWM posts.
            // Match by video id when both sides carry it; otherwise by
            // list position (both lists are newest-first) only when the
            // counts are equal — never guess a pairing.
            $posts = TikWmClient::userPosts($username, 25);
            $sourceStatus['tikwm_posts'] = ($posts['ok'] ?? false) === true ? 'ok' : 'failed:' . (string)($posts['error'] ?? 'tikwm_error');
            if (($posts['ok'] ?? false) === true && !empty($posts['videos'])) {
                $byId = [];
                foreach ($posts['videos'] as $pv) {
                    if (!empty($pv['video_id'])) $byId[(string)$pv['video_id']] = $pv;
                }
                $videos = is_array($d['videos'] ?? null) ? $d['videos'] : [];
                $byPosition = count($videos) === count($posts['videos']);
                foreach ($videos as $i => &$v) {
                    if (!is_array($v)) continue;
                    $pv = null;
                    if (!empty($v['video_id']) && isset($byId[(string)$v['video_id']])) $pv = $byId[(string)$v['video_id']];
                    elseif ($byPosition) $pv = $posts['videos'][$i];
                    if ($pv === null) continue;
                    if ($isEmpty($v['duration_s'] ?? null) && isset($pv['duration_s'])) $v['duration_s'] = $pv['duration_s'];
                    if ($isEmpty($v['cover_url'] ?? null) && !empty($pv['cover_url'])) $v['cover_url'] = $pv['cover_url'];
                    if ($isEmpty($v['play_urls'] ?? null) && !empty($pv['play_url'])) $v['play_urls'] = [$pv['play_url']];
                    if ($isEmpty($v['posted_at'] ?? null) && !empty($pv['posted_at'])) $v['posted_at'] = $pv['posted_at'];
                    if ($isEmpty($v['views'] ?? null) && isset($pv['views'])) $v['views'] = $pv['views'];
                    // s9corr: per-video engagement + music from TikWM
                    // (mapPost already extracts all six). Same
                    // empty-only rule as the fields above — a fetched
                    // value is never overwritten, and the pairing is
                    // the same matched $pv (by id, else by position
                    // only when counts are equal). Without this the
                    // feed rail shows "—" and the music row/disc stay
                    // empty for every freshly fetched video.
                    if ($isEmpty($v['likes'] ?? null) && isset($pv['likes'])) $v['likes'] = $pv['likes'];
                    if ($isEmpty($v['comments'] ?? null) && isset($pv['comments'])) $v['comments'] = $pv['comments'];
                    if ($isEmpty($v['shares'] ?? null) && isset($pv['shares'])) $v['shares'] = $pv['shares'];
                    if ($isEmpty($v['saves'] ?? null) && isset($pv['saves'])) $v['saves'] = $pv['saves'];
                    if ($isEmpty($v['music'] ?? null) && !empty($pv['music'])) $v['music'] = $pv['music'];
                    if ($isEmpty($v['music_cover'] ?? null) && !empty($pv['music_cover'])) $v['music_cover'] = $pv['music_cover'];
                    // h10: region (mapPost sets it from TikWM) — the
                    // same empty-only rule. Without it the player
                    // "· 🇺🇸 US" flag never shows (the feed who-line
                    // reads the same field).
                    if ($isEmpty($v['region'] ?? null) && !empty($pv['region'])) $v['region'] = $pv['region'];
                    // fix32 (2026-12-08): video_id + video_url from
                    // TikWM — the same empty-only rule. TikWM's mapPost
                    // already computes both (the canonical watch URL
                    // from video_id + author), but this loop never
                    // copied them, so a video Apify returned WITHOUT
                    // an id AND without a watch URL stayed
                    // un-downloadable forever: the download route and
                    // the probe both 422 with no_video_url (proven
                    // live on Farhan's profile 4, indices 0/1/3/4,
                    // deploy #29). Filling them here repairs the row
                    // at fetch time — the download route can then use
                    // the canonical URL. Never overwrites a filled
                    // value; same matched $pv as the fields above.
                    if ($isEmpty($v['video_id'] ?? null) && !empty($pv['video_id'])) $v['video_id'] = $pv['video_id'];
                    if ($isEmpty($v['video_url'] ?? null) && !empty($pv['video_url'])) $v['video_url'] = $pv['video_url'];
                }
                unset($v);
                $d['videos'] = $videos;
            }
            // Novi is the backup: when TikWM's profile call failed,
            // OR when any core field is STILL empty after TikWM
            // (fix56 — the old trigger also fired when TikWM answered
            // but carried no avatar; the widened rule covers every
            // field Novi maps, not just the avatar: a TikWM "ok" that
            // left followers/likes/video_count/bio empty used to end
            // the fetch with those fields Temporary even though Novi
            // had them). A failed posts call alone does not trigger
            // Novi — Novi returns no videos. The fill below is
            // empty-only, so widening the condition only ever ADDS
            // real fields from a second source. Cost: at most one
            // extra Novi run (~$0.0056) per fetch where TikWM left a
            // core field empty; no Novi call when TikWM filled all.
            // fix217: Novi har fetch par (budget guard andar hai) — max data.
            $needsNovi = true;
            if ($needsNovi) {
                $noviCalled = true;
                $novi = ApifyClient::fetchProfileViaNovi($username);
                if (($novi['ok'] ?? false) === true && !empty($novi['data'])) {
                    $sourceStatus['novi'] = 'ok';
                    foreach (['bio', 'avatar_url', 'following', 'followers', 'likes', 'video_count', 'verified', 'display_name', 'region', 'category', 'bio_link'] as $k) {
                        $fillField($k, $novi['data'][$k] ?? null, 'novi');
                    }
                } else {
                    $sourceStatus['novi'] = 'failed:' . (string)($novi['error'] ?? 'apify_no_data');
                }
            }
        } catch (Throwable) {
            // Enrichment must never break the fetch: Apify's data stands.
        }
        $attribution = ['field_sources' => $fieldSources, 'source_status' => $sourceStatus];
        return $d;
    }

    /**
     * h10 — backfill a profile from the freshest fetch of the SAME
     * username. Profiles fetched before the s9corr TikWM enrichment
     * (profile 1, fetched 2026-12-06) carry no per-video engagement
     * (likes/comments/shares/saves/music/music_cover/region) and no
     * avatar_url, so the profile player rail reads 0/—/0 and the
     * avatar is a silhouette — while the feed, pooled from the
     * freshest fetch, shows the real counts. Copies, EMPTY-ONLY,
     * from the freshest same-username profile (matched by video_id,
     * else by list position only when the counts are equal — the
     * same pairing rule as enrichFromSecondSources): the profile's
     * avatar_url (when the stored one is empty) + each video's
     * engagement/music/region/play URLs. Nothing is ever overwritten
     * or invented; the target profile keeps its own videos and order.
     * Returns the number of videos that gained at least one field,
     * or null when no fresher fetch of the same username exists.
     */
    public static function backfillFromFreshest(int $wsId, int $profileId): ?int {
        $target = self::find($wsId, $profileId);
        if ($target === null) return null;
        $username = (string)($target['username'] ?? '');
        if ($username === '') return null;
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT id FROM profiles WHERE workspace_id = ? AND LOWER(username) = LOWER(?) AND id <> ? ORDER BY id DESC LIMIT 1');
        $st->execute([$wsId, $username, $profileId]);
        $sourceId = (int)($st->fetchColumn() ?: 0);
        if ($sourceId === 0) return null;
        $source = self::find($wsId, $sourceId);
        if ($source === null) return null;
        $isEmpty = static fn($v): bool => $v === null || $v === '' || $v === [];
        $filled = 0;
        // Avatar URL: stored only when the target has none.
        if ($isEmpty($target['avatar_url'] ?? null) && !empty($source['avatar_url'])) {
            $upd = $pdo->prepare('UPDATE profiles SET avatar_url = ? WHERE id = ?');
            $upd->execute([(string)$source['avatar_url'], $profileId]);
            $filled++;
        }
        $targetVideos = is_array($target['videos'] ?? null) ? $target['videos'] : [];
        $sourceVideos = is_array($source['videos'] ?? null) ? $source['videos'] : [];
        if ($targetVideos === [] || $sourceVideos === []) return $filled;
        $byId = [];
        foreach ($sourceVideos as $sv) {
            if (is_array($sv) && !empty($sv['video_id'])) $byId[(string)$sv['video_id']] = $sv;
        }
        $byPosition = count($targetVideos) === count($sourceVideos);
        foreach ($targetVideos as $i => &$v) {
            if (!is_array($v)) continue;
            $sv = null;
            if (!empty($v['video_id']) && isset($byId[(string)$v['video_id']])) $sv = $byId[(string)$v['video_id']];
            elseif ($byPosition) $sv = $sourceVideos[$i];
            if ($sv === null || !is_array($sv)) continue;
            $gained = false;
            foreach (['likes', 'comments', 'shares', 'saves', 'duration_s', 'posted_at', 'views'] as $k) {
                if ($isEmpty($v[$k] ?? null) && isset($sv[$k])) { $v[$k] = $sv[$k]; $gained = true; }
            }
            // fix67: the stored disc-cover FILE path travels with the
            // remote music_cover URL — a re-fetch that stored the disc
            // cover propagates it to older rows (the file is shared,
            // and the views fall back to the URL when it is gone).
            foreach (['cover_url', 'music', 'music_cover', 'music_cover_path', 'region', 'play_url'] as $k) {
                if ($isEmpty($v[$k] ?? null) && !empty($sv[$k])) { $v[$k] = $sv[$k]; $gained = true; }
            }
            if ($isEmpty($v['play_urls'] ?? null) && !empty($sv['play_url'])) { $v['play_urls'] = [$sv['play_url']]; $gained = true; }
            if ($isEmpty($v['play_urls'] ?? null) && !empty($sv['play_urls'])) { $v['play_urls'] = $sv['play_urls']; $gained = true; }
            if ($isEmpty($v['video_url'] ?? null) && !empty($sv['video_url'])) { $v['video_url'] = $sv['video_url']; $gained = true; }
            // fix32 (2026-12-08): also fill video_id (was video_url
            // only). A row with no video_id cannot be trusted even
            // when its video_url is non-empty — it may be a
            // placeholder (profile 1 video 0 carries the h10 test
            // URL .../7000000000000000000 with no video_id, and
            // yt-dlp fails it while the real video downloads fine).
            // Filling the id lets the download route derive the
            // canonical URL instead of trusting the stored one.
            if ($isEmpty($v['video_id'] ?? null) && !empty($sv['video_id'])) { $v['video_id'] = $sv['video_id']; $gained = true; }
            if ($gained) $filled++;
        }
        unset($v);
        if ($filled > 0) {
            $upd = $pdo->prepare('UPDATE profiles SET videos = ? WHERE id = ?');
            $upd->execute([json_encode($targetVideos), $profileId]);
        }
        return $filled;
    }

    // --- fix55 (2026-12-08) — auto-delete superseded duplicate profiles ---
    // User rule: "Har baar new create karein to pichla data khatm hota
    // jaya kare." When Generate creates a new profile for a username,
    // the older duplicates of that SAME username are removed
    // automatically (row + stored files) — one profile per username:
    // the latest. Old duplicates are never opened, only add load and
    // waste space. Safeguards, all enforced by pruneSupersededProfiles:
    //   (a) user-corrected values are CARRIED FORWARD into the new
    //       profile before anything is deleted (a re-fetch never
    //       overwrites a user edit; missing fetched data is NOT a
    //       blocker — Edit Mode exists on every page and the user
    //       corrects Temporary values himself);
    //   (b) a profile a board references (profile_video_ref) is KEPT,
    //       never deleted — boards must not break;
    //   (c) only the SAME username, and never a pool account's profile
    //       (the pool owns its profiles);
    //   (d) stored files are deleted too — that is the space saving —
    //       but only files no surviving profile or board references,
    //       and only inside storage/ (app assets are never touched);
    //   (e) the removal is reported (returned + audit-logged by the
    //       route), never silent.
    // Existing duplicates are NOT deleted by this code on its own —
    // it runs only at Generate time. duplicateAudit() lists what is
    // there now (used by the fix55 summary + a future admin cleanup).

    /** Normalised username for duplicate matching (case-insensitive, '@'-tolerant). */
    private static function normUsername(string $u): string {
        return strtolower(trim(ltrim(trim($u), '@')));
    }

    /** Board ids referencing each profile id (non-deleted boards only): [profileId => [boardId, ...]]. */
    private static function boardReferencedProfiles(int $wsId): array {
        $out = [];
        $st = Database::pdo()->prepare(
            "SELECT id, profile_video_ref FROM analytics_boards WHERE workspace_id=? AND deleted_at IS NULL AND profile_video_ref LIKE 'profile:%'");
        $st->execute([$wsId]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $b) {
            if (preg_match('/^profile:(\d+):\d+$/', (string)($b['profile_video_ref'] ?? ''), $m)) {
                $out[(int)$m[1]][] = (int)$b['id'];
            }
        }
        return $out;
    }

    /** Profile ids with a user Edit Mode / Studio save in the audit trail (user-approved values). */
    private static function editedProfileIds(int $wsId, array $ids): array {
        $out = [];
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) return $out;
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $st = Database::pdo()->prepare(
            "SELECT DISTINCT entity_id FROM audit_logs WHERE workspace_id=? AND entity_type='profile' AND action IN ('profile.edit','profile.studio.edit','profile.analytics.edit','profile.player.edit') AND entity_id IN ($ph)");
        $st->execute(array_merge([$wsId], $ids));
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $eid) $out[(int)$eid] = true;
        return $out;
    }

    /** Active pool usernames, normalised: [username => true]. */
    private static function poolUsernames(int $wsId): array {
        $out = [];
        $st = Database::pdo()->prepare("SELECT username FROM feed_pool WHERE workspace_id=? AND status='active'");
        $st->execute([$wsId]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $u) {
            $n = self::normUsername((string)$u);
            if ($n !== '') $out[$n] = true;
        }
        return $out;
    }

    /**
     * A storage path this rule may delete, normalised ('storage/...',
     * no leading slash), or '' when the path is not ours to delete:
     * app assets (assets/...) and remote URLs are never deletable,
     * and only uploads/ thumbnails + profile-videos/ media count.
     */
    private static function deletableStoragePath(string $p): string {
        $p = ltrim(trim($p), '/');
        if ((bool)preg_match('#^storage/(uploads/[A-Za-z0-9._-]+\.(jpg|jpeg|png|webp|gif)|profile-videos/[A-Za-z0-9._-]+\.(mp4|webm|mov))$#i', $p)) return $p;
        return '';
    }

    /** Stored files a profile row references (avatar + per-video local_path/cover_path), normalised. */
    private static function profileFiles(array $profile): array {
        $out = [];
        $ap = self::deletableStoragePath((string)($profile['avatar_path'] ?? ''));
        if ($ap !== '') $out[] = $ap;
        foreach (self::decodeVideos($profile) as $v) {
            if (!is_array($v)) continue;
            foreach (['local_path', 'cover_path'] as $k) {
                $p = self::deletableStoragePath((string)($v[$k] ?? ''));
                if ($p !== '') $out[] = $p;
            }
        }
        return array_values(array_unique($out));
    }

    private static function humanBytes(int $b): string {
        if ($b < 1024) return $b . ' B';
        if ($b < 1024 * 1024) return round($b / 1024, 1) . ' KB';
        return round($b / (1024 * 1024), 1) . ' MB';
    }

    /**
     * All duplicate groups in this workspace (username with >1 profile),
     * each profile classified for the fix55 cleanup decision: edited
     * (user Edit Mode save), board_refs (boards that would break),
     * is_pool (pool-owned), in_feed_today (in today's stored feed).
     * Read-only — it deletes nothing.
     */
    public static function duplicateAudit(int $wsId): array {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT * FROM profiles WHERE workspace_id=? ORDER BY id ASC');
        $st->execute([$wsId]);
        $all = $st->fetchAll(PDO::FETCH_ASSOC);
        $boardRefs = self::boardReferencedProfiles($wsId);
        $allIds = array_map(fn($r) => (int)$r['id'], $all);
        $edited = self::editedProfileIds($wsId, $allIds);
        $pool = self::poolUsernames($wsId);
        $inFeed = [];
        $fst = $pdo->prepare('SELECT payload FROM feed_days WHERE workspace_id=? AND day=?');
        $fst->execute([$wsId, date('Y-m-d')]);
        foreach ($fst->fetchAll(PDO::FETCH_COLUMN) as $payload) {
            $items = json_decode((string)$payload, true);
            if (!is_array($items)) continue;
            foreach ($items as $it) {
                if (is_array($it) && isset($it['profile_id'])) $inFeed[(int)$it['profile_id']] = true;
            }
        }
        $groups = [];
        foreach ($all as $r) {
            $un = self::normUsername((string)($r['username'] ?? ''));
            if ($un === '') continue;
            $groups[$un][] = $r;
        }
        $out = [];
        foreach ($groups as $un => $list) {
            if (count($list) < 2) continue;
            $profiles = [];
            foreach ($list as $r) {
                $id = (int)$r['id'];
                $profiles[] = [
                    'id' => $id,
                    'created_at' => (string)($r['created_at'] ?? ''),
                    'is_temp' => ((int)($r['is_temp'] ?? 0)) === 1,
                    'temp_fields' => self::decodeTempFields($r),
                    'edited' => isset($edited[$id]),
                    'board_refs' => $boardRefs[$id] ?? [],
                    'is_pool' => isset($pool[$un]),
                    'in_feed_today' => isset($inFeed[$id]),
                    'following' => $r['following'],
                    'followers' => $r['followers'],
                    'likes' => $r['likes'],
                    'has_avatar' => (string)($r['avatar_path'] ?? '') !== '',
                ];
            }
            $out[] = ['username' => $un, 'count' => count($list), 'profiles' => $profiles];
        }
        return $out;
    }

    /**
     * Delete the older duplicates superseded by a freshly Generated
     * profile, after carrying the user's corrected values forward.
     * Called ONLY from the /profiles/generate route — never from
     * createFromReview itself (pool auto-generate and Step 10 lazy
     * board creation share that path and must not prune). Returns the
     * report: username, skipped ('not_found' | 'no_username' | 'pool'
     * | ''), carried [field => source profile id], carried_flags
     * (liked/saved flags moved by video_id), deleted [ids], kept
     * [id => reason], files_deleted, bytes_freed (+ human string).
     * Never deletes a board-referenced profile, a pool profile, a
     * profile of another username, or a file a survivor references.
     */
    public static function pruneSupersededProfiles(int $wsId, int $newProfileId): array {
        $pdo = Database::pdo();
        $report = ['username' => '', 'new_profile_id' => $newProfileId, 'skipped' => '',
            'carried' => [], 'carried_flags' => 0, 'deleted' => [], 'kept' => [],
            'files_deleted' => 0, 'bytes_freed' => 0, 'bytes_freed_human' => '0 B'];
        $new = self::find($wsId, $newProfileId);
        if ($new === null) { $report['skipped'] = 'not_found'; return $report; }
        $username = self::normUsername((string)($new['username'] ?? ''));
        if ($username === '') { $report['skipped'] = 'no_username'; return $report; }
        $report['username'] = $username;
        if (isset(self::poolUsernames($wsId)[$username])) { $report['skipped'] = 'pool'; return $report; }
        $st = $pdo->prepare('SELECT * FROM profiles WHERE workspace_id=? AND LOWER(username)=LOWER(?) AND id<>? ORDER BY id DESC');
        $st->execute([$wsId, $username, $newProfileId]);
        $dups = $st->fetchAll(PDO::FETCH_ASSOC);
        if ($dups === []) return $report;
        foreach ($dups as &$d) {
            $d['videos'] = self::decodeVideos($d);
            $d['_temp'] = self::decodeTempFields($d);
        }
        unset($d);
        $boardRefs = self::boardReferencedProfiles($wsId);
        $edited = self::editedProfileIds($wsId, array_map(fn($d) => (int)$d['id'], $dups));
        $newTemp = self::decodeTempFields($new);

        // --- Carry-forward (BEFORE any deletion) ---
        // Header + Studio fields. Priority per field: (1) the newest
        // user-corrected source — a re-fetch never overwrites a user
        // edit; (2) the new profile's own fetched value when it is
        // real (not Temporary); (3) the newest duplicate's real value
        // when the new one is Temporary/missing. A Temporary marker
        // is never carried — a placeholder is not a value.
        $carryFields = ['following', 'followers', 'likes', 'bio', 'display_name', 'badge_count',
            'avatar_path', 'avatar_url',
            'studio_post_views', 'studio_post_views_delta', 'studio_net_followers',
            'studio_net_followers_delta', 'studio_likes', 'studio_likes_delta'];
        $isEmpty = static fn($v): bool => $v === null || $v === '';
        $fieldUsable = static function (array $src, string $f) use ($isEmpty): bool {
            if (in_array($f, $src['_temp'] ?? [], true)) return false;
            if ($isEmpty($src[$f] ?? null)) return false;
            if ($f === 'avatar_path') {
                $p = self::deletableStoragePath((string)$src[$f]);
                if ($p === '' || !is_file(APP_ROOT . '/' . $p)) return false;
            }
            return true;
        };
        $updates = [];
        $carried = [];
        $confirmTemp = [];
        foreach ($carryFields as $f) {
            $src = null;
            foreach ($dups as $d) {
                if (!isset($edited[(int)$d['id']])) continue;
                if ($fieldUsable($d, $f)) { $src = $d; break; }
            }
            if ($src !== null) {
                if ((string)($new[$f] ?? '') !== (string)$src[$f]) {
                    $updates[$f] = $src[$f];
                    $carried[$f] = (int)$src['id'];
                } elseif (in_array($f, $newTemp, true)) {
                    // Same value the user already confirmed on the old
                    // profile (e.g. vaultclips9's seeded 5,229): the
                    // number is not lost, but its Temporary marker
                    // would force a pointless re-confirm — clear it.
                    $confirmTemp[] = $f;
                    $carried[$f] = (int)$src['id'];
                }
                continue;
            }
            if (!in_array($f, $newTemp, true) && !$isEmpty($new[$f] ?? null)) continue;
            foreach ($dups as $d) {
                if ($fieldUsable($d, $f)) { $src = $d; break; }
            }
            if ($src !== null) {
                $updates[$f] = $src[$f];
                $carried[$f] = (int)$src['id'];
            }
        }
        // fix214: Profile Analytics blobs bhi carry — root cause of
        // profile73 reset: prune sirf header/studio carry karta tha,
        // analytics blobs (Overview/Content/Viewers/Followers har
        // range) nayi profile par NULL reh jate thay aur seed/random
        // dikhta tha, khaas taur par jab purana cached app.js sync=1
        // flag nahi bhejta tha (fix213 preserve chalta hi nahi tha).
        // Same-username generate/sync par newest duplicate ka
        // non-empty blob hamesha carry hoga — user ke Editor Mode
        // saved edits reload se kabhi reset nahi honge. Nayi profile
        // ka apna blob hamesha khali hota hai (createFromReview
        // analytics nahi likhta), is liye overwrite ka risk nahi.
        $blobFields = ['analytics_reviewed'];
        foreach (['overview', 'content', 'viewers', 'followers'] as $tab) {
            foreach (['7d', '28d', '60d', '365d'] as $range) $blobFields[] = $tab . '_' . $range;
        }
        foreach ($blobFields as $f) {
            foreach ($dups as $d) {
                if ($isEmpty($d[$f] ?? null)) continue;
                $oldBlob = json_decode((string)$d[$f], true);
                $newBlob = json_decode((string)($new[$f] ?? ''), true);
                $oldEdited = $f === 'analytics_reviewed' || !empty($oldBlob['_edited']) || empty($oldBlob['_derived']);
                if ($isEmpty($new[$f] ?? null) || ($oldEdited && !empty($newBlob['_derived']))) {
                    $updates[$f] = $d[$f];
                    $carried[$f] = (int)$d['id'];
                }
                break;
            }
        }
        // Liked/saved flags are user actions, not fetch data — carry
        // them by video_id, OR-ed across duplicates (a newer row that
        // merely lacks the flag must not block an older row that has
        // it), never clear one.
        $newVideos = is_array($new['videos'] ?? null) ? $new['videos'] : [];
        $flagByVideoId = [];
        foreach ($dups as $d) {
            foreach ($d['videos'] as $v) {
                if (!is_array($v) || empty($v['video_id'])) continue;
                $vid = (string)$v['video_id'];
                $cur = $flagByVideoId[$vid] ?? ['liked' => false, 'saved' => false, 'repostPill' => false];
                foreach (['liked', 'saved', 'repostPill'] as $k) {
                    if (!empty($v[$k])) $cur[$k] = true;
                }
                $flagByVideoId[$vid] = $cur;
            }
        }
        $flagsCarried = 0;
        foreach ($newVideos as $i => $v) {
            if (!is_array($v) || empty($v['video_id'])) continue;
            $fl = $flagByVideoId[(string)$v['video_id']] ?? null;
            if ($fl === null) continue;
            foreach (['liked', 'saved', 'repostPill'] as $k) {
                if (!empty($fl[$k]) && empty($v[$k])) { $newVideos[$i][$k] = true; $flagsCarried++; }
            }
        }
        if ($updates !== [] || $flagsCarried > 0 || $confirmTemp !== []) {
            $set = [];
            $vals = [];
            foreach ($updates as $col => $val) { $set[] = $col . '=?'; $vals[] = $val; }
            $newTempAfter = array_values(array_diff($newTemp, array_keys($updates), $confirmTemp));
            $set[] = 'is_temp=?';
            $vals[] = $newTempAfter === [] ? 0 : 1;
            $set[] = 'temp_fields=?';
            $vals[] = json_encode($newTempAfter);
            if ($flagsCarried > 0) { $set[] = 'videos=?'; $vals[] = json_encode($newVideos); }
            $set[] = "updated_at=datetime('now')";
            $vals[] = $newProfileId;
            $vals[] = $wsId;
            $pdo->prepare('UPDATE profiles SET ' . implode(', ', $set) . ' WHERE id=? AND workspace_id=?')->execute($vals);
            $new = self::find($wsId, $newProfileId);
        }
        $report['carried'] = $carried;
        $report['carried_flags'] = $flagsCarried;

        // --- Delete (board-referenced duplicates are kept) ---
        // Files a survivor still references are protected: collect
        // them AFTER the carry UPDATE, so a carried avatar survives.
        $protected = [];
        $collect = static function (?array $profile) use (&$protected): void {
            if ($profile === null) return;
            foreach (self::profileFiles($profile) as $f) $protected[$f] = true;
        };
        $collect($new);
        foreach ($dups as $d) {
            if (isset($boardRefs[(int)$d['id']])) $collect($d);
        }
        $dupIds = array_map(fn($d) => (int)$d['id'], $dups);
        $st = $pdo->prepare('SELECT * FROM profiles WHERE workspace_id=? AND id<>?');
        $st->execute([$wsId, $newProfileId]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (in_array((int)$row['id'], $dupIds, true)) continue;
            $collect($row);
        }
        $bst = $pdo->prepare('SELECT thumbnail_path, video_path FROM analytics_boards WHERE workspace_id=? AND deleted_at IS NULL');
        $bst->execute([$wsId]);
        foreach ($bst->fetchAll(PDO::FETCH_ASSOC) as $b) {
            foreach (['thumbnail_path', 'video_path'] as $k) {
                $p = self::deletableStoragePath((string)($b[$k] ?? ''));
                if ($p !== '') $protected[$p] = true;
            }
        }
        $filesToDelete = [];
        foreach ($dups as $d) {
            $did = (int)$d['id'];
            if (isset($boardRefs[$did])) {
                $report['kept'][$did] = 'board ' . implode(', ', $boardRefs[$did]);
                continue;
            }
            foreach (self::profileFiles($d) as $f) {
                if (!isset($protected[$f])) $filesToDelete[$f] = true;
            }
            $pdo->prepare('DELETE FROM profiles WHERE id=? AND workspace_id=?')->execute([$did, $wsId]);
            $report['deleted'][] = $did;
        }
        // Unlink only inside storage/ (realpath guard) — a path that
        // escapes it is never deleted, however it got stored.
        $storageRoot = realpath(APP_ROOT . '/storage');
        foreach (array_keys($filesToDelete) as $f) {
            $full = realpath(APP_ROOT . '/' . $f);
            if ($full === false || $storageRoot === false || !str_starts_with($full, $storageRoot . DIRECTORY_SEPARATOR)) continue;
            $size = filesize($full);
            if (@unlink($full)) {
                $report['files_deleted']++;
                $report['bytes_freed'] += $size === false ? 0 : (int)$size;
            }
        }
        $report['bytes_freed_human'] = self::humanBytes((int)$report['bytes_freed']);
        if ($report['deleted'] !== []) Backup::requestBackup();
        return $report;
    }


    /** fix125: pencil-popup Generate replaces the current profile —
        old profile row + its unreferenced stored files are deleted,
        new profile stays in its place. Files referenced by another
        profile/board are protected. */
    public static function deleteReplacedProfile(int $wsId, int $oldId, int $newId): array {
        $report = ['deleted' => [], 'files_deleted' => 0];
        if ($oldId <= 0 || $oldId === $newId) return $report;
        $old = self::find($wsId, $oldId);
        if ($old === null) return $report;
        $protected = [];
        $st = Database::pdo()->prepare('SELECT * FROM profiles WHERE workspace_id=? AND id<>?');
        $st->execute([$wsId, $oldId]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            foreach (self::profileFiles($row) as $f) $protected[$f] = true;
        }
        $bst = Database::pdo()->prepare('SELECT thumbnail_path, video_path FROM analytics_boards WHERE workspace_id=? AND deleted_at IS NULL');
        $bst->execute([$wsId]);
        foreach ($bst->fetchAll(PDO::FETCH_ASSOC) as $b) {
            foreach (['thumbnail_path','video_path'] as $k) {
                $f = self::deletableStoragePath((string)($b[$k] ?? ''));
                if ($f !== '') $protected[$f] = true;
            }
        }
        $files = [];
        foreach (self::profileFiles($old) as $f) if (!isset($protected[$f])) $files[] = $f;
        Database::pdo()->prepare('DELETE FROM profiles WHERE id=? AND workspace_id=?')->execute([$oldId, $wsId]);
        $report['deleted'][] = $oldId;
        $root = realpath(APP_ROOT . '/storage');
        foreach ($files as $f) {
            $full = realpath(APP_ROOT . '/' . $f);
            if ($full === false || $root === false || !str_starts_with($full, $root . DIRECTORY_SEPARATOR)) continue;
            if (@unlink($full)) $report['files_deleted']++;
        }
        Backup::requestBackup();
        return $report;
    }

    /** fix213: Profile pull-refresh (sync) preserve — user rule
        2026-12-15: pull-down sensing sirf PROFILE page refresh kare
        (videos quantities/captions, followers/following/likes, name,
        avatar — fetched latest). TikTok Studio quantities, Profile
        Analytics (Overview/Content/Viewers/Followers har range) aur
        Video Analytics boards jo user ne Editor Mode mein correct
        karke Save kiye hain, woh reload/change NA hon — jaisay hain
        waisay hi nayi profile par carry hon. Pencil se naya username
        fetch (sync flag nahi) = purana full-replace behaviour, sab
        fresh. $old = replace se PEHLE ka snapshot (prune old row
        delete kar sakta hai), $fresh = createFromReview ke foran
        baad ka snapshot (fetched header values, prune carry se pehle).
        Sirf same-username sync par chalta hai. */
    public static function preserveOnSync(int $wsId, array $old, array $fresh, int $newId): array {
        $report = ['preserved' => [], 'boards_repointed' => 0];
        $oldId = (int)($old['id'] ?? 0);
        if ($oldId <= 0 || $oldId === $newId) return $report;
        if (self::normUsername((string)($old['username'] ?? '')) !== self::normUsername((string)($fresh['username'] ?? ''))) return $report;
        $pdo = Database::pdo();
        $cols = [];
        foreach ($pdo->query('PRAGMA table_info(profiles)')->fetchAll(PDO::FETCH_ASSOC) as $r) $cols[$r['name']] = true;
        // Studio + Profile Analytics blobs + reviewed stamps + badge:
        // user-corrected, sync inhein kabhi overwrite nahi karega.
        $preserve = ['badge_count', 'analytics_reviewed',
            'studio_post_views', 'studio_post_views_delta', 'studio_net_followers',
            'studio_net_followers_delta', 'studio_likes', 'studio_likes_delta'];
        foreach (['overview', 'content', 'viewers', 'followers'] as $tab) {
            foreach (['7d', '28d', '60d', '365d'] as $range) $preserve[] = $tab . '_' . $range;
        }
        $updates = [];
        foreach ($preserve as $f) {
            if (!isset($cols[$f]) || !array_key_exists($f, $old)) continue;
            $updates[$f] = $old[$f];
            $report['preserved'][] = $f;
        }
        // Profile header = fetched latest (prune ka edited-carry sync
        // par nahi chalega — sensing ka matlab hi latest real hai).
        foreach (['display_name', 'bio', 'avatar_path', 'avatar_url', 'following',
                  'followers', 'likes', 'video_count', 'verified'] as $f) {
            if (isset($cols[$f]) && array_key_exists($f, $fresh)) $updates[$f] = $fresh[$f];
        }
        // Temp markers: fresh fetch ke markers, lekin preserved studio
        // fields purani profile par corrected thay to marker hata do.
        $temp = self::decodeTempFields($fresh);
        $oldTemp = self::decodeTempFields($old);
        foreach (['studio_post_views', 'studio_post_views_delta', 'studio_net_followers',
                  'studio_net_followers_delta', 'studio_likes', 'studio_likes_delta'] as $f) {
            if (!in_array($f, $oldTemp, true)) $temp = array_values(array_diff($temp, [$f]));
        }
        $updates['temp_fields'] = json_encode($temp);
        $updates['is_temp'] = $temp === [] ? 0 : 1;
        $set = []; $vals = [];
        foreach ($updates as $col => $val) { $set[] = $col . '=?'; $vals[] = $val; }
        $set[] = "updated_at=datetime('now')";
        $vals[] = $newId; $vals[] = $wsId;
        $pdo->prepare('UPDATE profiles SET ' . implode(', ', $set) . ' WHERE id=? AND workspace_id=?')->execute($vals);
        // Video Analytics boards: purani profile ref nayi par repoint,
        // video_id se match (nayi video top par aane se index shift
        // ho sakta hai — board wahi video dikhaye jo pehle tha).
        $oldVideos = self::decodeVideos($old);
        $newRow = self::find($wsId, $newId);
        $newVideos = $newRow ? self::decodeVideos($newRow) : [];
        $idxByVid = [];
        foreach ($newVideos as $i => $v) {
            if (is_array($v) && !empty($v['video_id'])) $idxByVid[(string)$v['video_id']] = $i;
        }
        $bst = $pdo->prepare("SELECT id, profile_video_ref FROM analytics_boards WHERE workspace_id=? AND deleted_at IS NULL AND profile_video_ref LIKE ?");
        $bst->execute([$wsId, 'profile:' . $oldId . ':%']);
        foreach ($bst->fetchAll(PDO::FETCH_ASSOC) as $b) {
            if (!preg_match('/^profile:\d+:(\d+)$/', (string)$b['profile_video_ref'], $m)) continue;
            $idx = (int)$m[1];
            $vid = (string)($oldVideos[$idx]['video_id'] ?? '');
            if ($vid !== '' && isset($idxByVid[$vid])) $idx = $idxByVid[$vid];
            $pdo->prepare('UPDATE analytics_boards SET profile_video_ref=? WHERE id=? AND workspace_id=?')
                ->execute(['profile:' . $newId . ':' . $idx, (int)$b['id'], $wsId]);
            $report['boards_repointed']++;
        }
        // Admin main-profile selection bhi nayi profile par le jao.
        try {
            if (AdminControl::text('main_profile_id') === (string)$oldId) {
                Settings::set('admin_main_profile_id', (string)$newId);
            }
        } catch (Throwable) {}
        Backup::requestBackup();
        return $report;
    }

    /**
     * fix44 (2026-12-08) — profiles whose rail avatar has no usable
     * LOCAL file (avatar_path empty, or the file gone/invalid), so the
     * feed rail falls back to the remote TikTok CDN URL — a signed URL
     * that expires, and the rail's <img onerror="this.remove()"> then
     * deletes it, leaving the grey silhouette for every reel. Used by
     * the Admin → Feed avatar backfill (count for the button, list
     * for the worker). Returns id/username/avatar_url rows, id ASC.
     * A profile whose avatar_path points at a VALID stored file is
     * not missing — thumb_src() is the same existence check the rail
     * uses, so the list and the rail can never disagree.
     */
    /**
     * fix49 (2026-12-08) — the freshest video's author avatar for a
     * profile, from its own stored videos JSON (ApifyClient maps
     * author_avatar per video row; the profile's own avatar is the
     * same account's photo, never invented). The videos are newest
     * first, so the first non-empty author_avatar is the freshest.
     * '' when no video carries one (live pre-fix49 profiles: the
     * mapper dropped it, so their videos carry none).
     */
    public static function videoAuthorAvatar(array $profile): string {
        foreach (self::decodeVideos($profile) as $v) {
            if (!is_array($v)) continue;
            $a = trim((string)($v['author_avatar'] ?? ''));
            if ($a !== '') return $a;
        }
        return '';
    }

    public static function missingAvatarProfiles(int $wsId): array {
        $out = [];
        foreach (FeedService::allProfiles($wsId) as $p) {
            if (thumb_src((string)($p['avatar_path'] ?? '')) !== '') continue;
            $out[] = [
                'profile_id' => (int)$p['id'],
                'username' => (string)($p['username'] ?? ''),
                'avatar_url' => (string)($p['avatar_url'] ?? ''),
                // fix49: the profile's own videos may carry the
                // avatar (see videoAuthorAvatar) — a free in-DB
                // source the backfill tries before any live lookup.
                'video_avatar_url' => self::videoAuthorAvatar($p),
            ];
        }
        return $out;
    }

    /**
     * fix44 (2026-12-08) + fix49 (2026-12-08) — backfill the missing
     * local avatars found by missingAvatarProfiles(): download each
     * profile's avatar photo into storage/uploads/ (the backed-up
     * area — never storage/profile-videos/, which redeploys wipe)
     * and store the local path on the profile, so the rail serves a
     * durable local file instead of the expiring remote URL. Per
     * profile, in order (fix49: the live deploy #38 run finished in
     * 8s with 0/57 stored because the DB held avatar_url='' for all
     * 57 AND TikWM returned nothing — there was no URL to download
     * at all, so the yt-dlp fallback never ran):
     *   (1) the STORED avatar_url first;
     *   (2) the freshest video's author_avatar from the profile's
     *       OWN stored videos (free, in-DB — Apify maps it per video
     *       row since fix49; pre-fix49 profiles have none);
     *   (3) a FRESH avatar URL from TikWM userInfo (free; browser UA
     *       since fix49 — Cloudflare blocks the old generic UA);
     *   (4) Novi (paid Apify actor run, ~$0.0056 per username — last
     *       resort, only when every free source failed).
     * One lookup per USERNAME (fix49): the missing list holds many
     * duplicate profiles of one account (live: 21 vaultclips9 rows)
     * — TikWM and Novi are account-level lookups, so resolving once
     * and reusing the URL saves time and Novi credits; the download
     * is likewise done once per URL and the stored path shared.
     * When no source yields a URL the profile is honestly
     * 'no_avatar' (never invented); when URLs exist but every
     * download fails it is 'failed'. The Detail names the source
     * that stored the photo, or — for no_avatar/failed — the exact
     * TikWM/Novi error kinds, so the next live run is diagnosable
     * from the Admin run card alone. Idempotent: a profile that
     * already has a valid local avatar is skipped, so re-running is
     * safe. Videos, counts, bio and every other field are never
     * touched. Never throws per profile — a failure lands as status
     * 'failed' with the reason. Returns one result row per missing
     * profile: ['profile_id','username','status' =>
     * 'stored'|'skipped'|'no_avatar'|'failed','detail' => <stored
     * path + source | reason>]. $tikwmFetcher / $downloader /
     * $noviFetcher are the test seams (same callable shapes as
     * TikWmClient::userInfo / ThumbnailStore::fetchAvatarToStorage /
     * ApifyClient::fetchProfileViaNovi); production passes none.
     * $onResult, when given, is called with each result row as it is
     * produced (fix48: the CLI records it into the run row so Admin
     * → Feed shows live progress).
     */
    public static function backfillMissingAvatars(int $wsId, ?callable $tikwmFetcher = null, ?callable $downloader = null, ?callable $onResult = null, ?callable $noviFetcher = null): array {
        $pdo = Database::pdo();
        $results = [];
        $fetchTikwm = $tikwmFetcher ?? static fn(string $u): array => TikWmClient::userInfo($u);
        $fetchNovi = $noviFetcher ?? static fn(string $u): array => ApifyClient::fetchProfileViaNovi($u);
        $download = $downloader ?? static fn(string $u): ?string => ThumbnailStore::fetchAvatarToStorage($u);
        // fix49: per-username lookup memo (see docblock) + per-URL
        // download memo. $tikwmByUser/$noviByUser hold
        // ['url' => resolved avatar URL or '', 'error' => TikWM/Novi
        // error kind or ''].
        $tikwmByUser = [];
        $noviByUser = [];
        $storedByUrl = [];
        $tryDownload = function (string $url) use (&$storedByUrl, $download): ?string {
            if (array_key_exists($url, $storedByUrl)) return $storedByUrl[$url];
            $storedByUrl[$url] = $download($url);
            return $storedByUrl[$url];
        };
        $resolveTikwm = function (string $username) use (&$tikwmByUser, $fetchTikwm): array {
            if (!array_key_exists($username, $tikwmByUser)) {
                $info = $fetchTikwm($username);
                $tikwmByUser[$username] = [
                    'url' => ($info['ok'] ?? false) === true ? (string)($info['data']['avatar_url'] ?? '') : '',
                    'error' => ($info['ok'] ?? false) === true ? '' : (string)($info['error'] ?? 'tikwm_error'),
                ];
            }
            return $tikwmByUser[$username];
        };
        $resolveNovi = function (string $username) use (&$noviByUser, $fetchNovi): array {
            if (!array_key_exists($username, $noviByUser)) {
                $novi = $fetchNovi($username);
                $noviByUser[$username] = [
                    'url' => ($novi['ok'] ?? false) === true ? (string)($novi['data']['avatar_url'] ?? '') : '',
                    'error' => ($novi['ok'] ?? false) === true ? '' : (string)($novi['error'] ?? 'novi_error'),
                    // fix50: the raw Novi item's keys when the actor
                    // returned a record with no avatar (see
                    // ApifyClient::fetchProfileViaNovi) — the Detail
                    // names them so the next live run reveals Novi's
                    // real shape instead of a bare 'no avatar'.
                    'keys' => ($novi['ok'] ?? false) === true ? (string)($novi['debug_keys'] ?? '') : '',
                ];
            }
            return $noviByUser[$username];
        };
        foreach (self::missingAvatarProfiles($wsId) as $row) {
            $pid = (int)$row['profile_id'];
            $username = (string)$row['username'];
            $storedUrl = (string)$row['avatar_url'];
            $videoUrl = (string)($row['video_avatar_url'] ?? '');
            $result = ['profile_id' => $pid, 'username' => $username, 'status' => 'failed', 'detail' => ''];
            try {
                $stored = null;
                $usedUrl = '';
                $via = '';
                $tried = [];
                // (1) Stored URL.
                if ($storedUrl !== '') {
                    $tried[] = 'stored URL';
                    $stored = $tryDownload($storedUrl);
                    if ($stored !== null && $stored !== '') { $usedUrl = $storedUrl; $via = 'stored URL'; }
                    else $stored = null;
                }
                // (2) Freshest video's author_avatar (in-DB, free).
                if ($stored === null && $videoUrl !== '' && $videoUrl !== $storedUrl) {
                    $tried[] = 'video author_avatar';
                    $stored = $tryDownload($videoUrl);
                    if ($stored !== null && $stored !== '') { $usedUrl = $videoUrl; $via = 'video author_avatar'; }
                    else $stored = null;
                }
                // (3) TikWM userInfo (free).
                $tikwmError = '';
                $tikwmUrl = '';
                if ($stored === null) {
                    $tikwm = $resolveTikwm($username);
                    $tikwmUrl = (string)$tikwm['url'];
                    $tikwmError = (string)$tikwm['error'];
                    if ($tikwmUrl !== '' && $tikwmUrl !== $storedUrl && $tikwmUrl !== $videoUrl) {
                        $tried[] = 'TikWM';
                        $stored = $tryDownload($tikwmUrl);
                        if ($stored !== null && $stored !== '') { $usedUrl = $tikwmUrl; $via = 'TikWM'; }
                        else $stored = null;
                    }
                }
                // (4) Novi (paid Apify actor run — last resort only).
                $noviError = '';
                $noviUrl = '';
                $noviKeys = '';
                if ($stored === null) {
                    $novi = $resolveNovi($username);
                    $noviUrl = (string)$novi['url'];
                    $noviError = (string)$novi['error'];
                    $noviKeys = (string)($novi['keys'] ?? '');
                    if ($noviUrl !== '' && $noviUrl !== $storedUrl && $noviUrl !== $videoUrl && $noviUrl !== $tikwmUrl) {
                        $tried[] = 'Novi';
                        $stored = $tryDownload($noviUrl);
                        if ($stored !== null && $stored !== '') { $usedUrl = $noviUrl; $via = 'Novi'; }
                        else $stored = null;
                    }
                }
                if ($stored === null) {
                    $anyUrl = $storedUrl !== '' || $videoUrl !== '' || $tikwmUrl !== '' || $noviUrl !== '';
                    $result['status'] = !$anyUrl ? 'no_avatar' : 'failed';
                    $result['detail'] = $result['status'] === 'no_avatar'
                        ? 'no avatar found (TikWM: ' . ($tikwmError !== '' ? $tikwmError : 'no avatar')
                            . '; Novi: ' . ($noviError !== '' ? $noviError : 'no avatar') . ')'
                            . ($noviKeys !== '' ? ' Novi item keys: ' . $noviKeys : '')
                        : 'avatar download failed for: ' . implode(', ', $tried);
                    $results[] = $result;
                    if ($onResult !== null) $onResult($result);
                    continue;
                }
                $upd = $pdo->prepare('UPDATE profiles SET avatar_path = ?, avatar_url = ? WHERE id = ?');
                $upd->execute([(string)$stored, $usedUrl, $pid]);
                $result['status'] = 'stored';
                $result['detail'] = (string)$stored . ' (via ' . $via . ')';
            } catch (Throwable $e) {
                $result['status'] = 'failed';
                $result['detail'] = 'backfill error: ' . $e->getMessage();
            }
            $results[] = $result;
            if ($onResult !== null) $onResult($result);
        }
        return $results;
    }

    /**
     * fix48 (2026-12-08) — avatar backfill RUNS (observability).
     * fix44's backfill was invisible: no run record, an
     * unconditional "started" flash, and a log file nobody could
     * read — so a run that finished in seconds with every profile
     * failed looked identical to a worker that never started (live,
     * deploy #37: 57 missing at 19:11, still 57 at 19:31, zero
     * stored). Every run is now a row in avatar_backfill_runs with
     * live counts + the profile it is currently on, and one row per
     * profile in avatar_backfill_results (stored / no_avatar /
     * failed + reason). Admin → Feed renders the latest run from
     * these rows, so progress is visible while it runs and the
     * outcome is visible after it finishes. A 'running' row older
     * than AVATAR_RUN_STALE_SECONDS means the worker died (a deploy
     * or restart killed it) — it is closed honestly and a new run
     * may start. The stale window is 2h because a 57-profile
     * worst-case run (hanging downloads) is ~105 min, so a genuinely
     * running worker is never mistaken for stale.
     */
    public const AVATAR_RUN_STALE_SECONDS = 7200;

    /** Claim a run: returns the new run id, or null when a fresh
     * running row already exists (duplicate click / duplicate
     * worker). BEGIN IMMEDIATE serialises two simultaneous claims. */
    public static function startAvatarBackfillRun(int $wsId, int $total): ?int {
        $pdo = Database::pdo();
        // Close stale rows first so a dead run never blocks a new one.
        self::closeStaleAvatarBackfillRuns($wsId);
        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT id FROM avatar_backfill_runs WHERE workspace_id = ? AND status = 'running' AND started_at >= datetime('now', '-" . self::AVATAR_RUN_STALE_SECONDS . " seconds') ORDER BY id DESC LIMIT 1");
            $st->execute([$wsId]);
            if ($st->fetchColumn() !== false) { $pdo->rollBack(); return null; }
            $ins = $pdo->prepare("INSERT INTO avatar_backfill_runs (workspace_id, status, total) VALUES (?, 'running', ?)");
            $ins->execute([$wsId, $total]);
            $id = (int)$pdo->lastInsertId();
        if (!empty($derived['blobs'])) {
            $set=[];$vals=[];
            foreach ($derived['blobs'] as $col=>$blob) { $set[]=$col.'=?'; $vals[]=json_encode($blob); }
            $vals[]=$id;
            $pdo->prepare('UPDATE profiles SET '.implode(',',$set).' WHERE id=?')->execute($vals);
        }
            $pdo->commit();
            return $id;
        } catch (Throwable) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            return null;
        }
    }

    /** The fresh running row for the workspace, or null. */
    public static function runningAvatarBackfillRun(int $wsId): ?array {
        $pdo = Database::pdo();
        $st = $pdo->prepare("SELECT * FROM avatar_backfill_runs WHERE workspace_id = ? AND status = 'running' AND started_at >= datetime('now', '-" . self::AVATAR_RUN_STALE_SECONDS . " seconds') ORDER BY id DESC LIMIT 1");
        $st->execute([$wsId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** The latest run (any status), closing stale 'running' rows
     * first so the page never shows a dead run as running forever. */
    public static function latestAvatarBackfillRun(int $wsId): ?array {
        self::closeStaleAvatarBackfillRuns($wsId);
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT * FROM avatar_backfill_runs WHERE workspace_id = ? ORDER BY id DESC LIMIT 1');
        $st->execute([$wsId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** Per-profile rows of a run, in processing order (capped). */
    public static function avatarBackfillRunResults(int $runId, int $limit = 200): array {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT * FROM avatar_backfill_results WHERE run_id = ? ORDER BY id ASC LIMIT ?');
        $st->bindValue(1, $runId, PDO::PARAM_INT);
        $st->bindValue(2, $limit, PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Record one per-profile result and bump the run's live counts
     * + current profile, so Admin → Feed shows progress as the run
     * goes. Never throws (a recording failure must not kill the run). */
    public static function recordAvatarBackfillResult(int $runId, array $result): void {
        try {
            $pdo = Database::pdo();
            $status = (string)($result['status'] ?? 'failed');
            if (!in_array($status, ['stored', 'no_avatar', 'failed'], true)) $status = 'failed';
            $pdo->prepare('INSERT INTO avatar_backfill_results (run_id, profile_id, username, status, detail) VALUES (?,?,?,?,?)')
                ->execute([$runId, (int)($result['profile_id'] ?? 0), (string)($result['username'] ?? ''), $status, (string)($result['detail'] ?? '')]);
            $col = $status === 'stored' ? 'stored' : ($status === 'no_avatar' ? 'no_avatar' : 'failed');
            $pdo->prepare("UPDATE avatar_backfill_runs SET {$col} = {$col} + 1, last_profile_id = ?, last_username = ? WHERE id = ?")
                ->execute([(int)($result['profile_id'] ?? 0), (string)($result['username'] ?? ''), $runId]);
        } catch (Throwable) {
            // Recording must never kill the run; the CLI log still
            // carries the per-profile line.
        }
    }

    /** Mark a run finished (with an optional error note). */
    public static function finishAvatarBackfillRun(int $runId, string $error = ''): void {
        try {
            Database::pdo()->prepare("UPDATE avatar_backfill_runs SET status = 'finished', finished_at = datetime('now'), error = ? WHERE id = ? AND status = 'running'")
                ->execute([$error, $runId]);
        } catch (Throwable) {
            // Best effort only.
        }
    }

    /** Close 'running' rows older than the stale window — their
     * worker died (deploy/restart) and will never report again. */
    public static function closeStaleAvatarBackfillRuns(int $wsId): void {
        try {
            Database::pdo()->prepare("UPDATE avatar_backfill_runs SET status = 'finished', finished_at = datetime('now'), error = 'worker stopped before finishing (deploy or restart?)' WHERE workspace_id = ? AND status = 'running' AND started_at < datetime('now', '-" . self::AVATAR_RUN_STALE_SECONDS . " seconds')")
                ->execute([$wsId]);
        } catch (Throwable) {
            // Best effort only.
        }
    }

    /**
     * fix32 (2026-12-08) — resolve the downloadable URL for a profile
     * video, falling back to the freshest fetch of the SAME username
     * when the stored row cannot be trusted. A stored video with NO
     * video_id cannot be trusted even when its video_url is non-empty:
     * it may be a placeholder (profile 1 video 0 carries the h10 test
     * URL .../7000000000000000000 with no video_id; yt-dlp fails it
     * in ~3s with "IP blocked" while the real video — profile 14
     * index 0, video_id 7709293671266438422 — downloads in 7s).
     * The freshest same-username profile is the best source for the
     * real video: matched by list position when the counts are equal
     * (same-account re-fetches preserve order), else by exact title.
     * Returns ['video_url'=>..., 'video_id'=>...] for the video to
     * download, or null when the index does not exist. Never writes
     * the stored row — the caller uses the returned URL for this
     * download only. A video WITH an id short-circuits (no extra
     * query): its own data is trustworthy.
     */
    public static function resolveDownloadVideo(int $wsId, array $profile, int $idx): ?array
    {
        $videos = is_array($profile['videos'] ?? null) ? $profile['videos'] : [];
        $v = is_array($videos) ? ($videos[$idx] ?? null) : null;
        if (!is_array($v)) return null;
        $url = (string)($v['video_url'] ?? '');
        $vid = (string)($v['video_id'] ?? '');
        if ($vid !== '') return ['video_url' => $url, 'video_id' => $vid];
        $username = (string)($profile['username'] ?? '');
        $profileId = (int)($profile['id'] ?? 0);
        if ($username !== '' && $profileId > 0) {
            $pdo = Database::pdo();
            $st = $pdo->prepare('SELECT id FROM profiles WHERE workspace_id = ? AND LOWER(username) = LOWER(?) AND id <> ? ORDER BY id DESC LIMIT 1');
            $st->execute([$wsId, $username, $profileId]);
            $sourceId = (int)($st->fetchColumn() ?: 0);
            if ($sourceId > 0) {
                $source = self::find($wsId, $sourceId);
                $svideos = is_array($source['videos'] ?? null) ? $source['videos'] : [];
                $sv = null;
                if (count($svideos) === count($videos) && isset($svideos[$idx]) && is_array($svideos[$idx])) {
                    $sv = $svideos[$idx];
                } else {
                    $title = trim((string)($v['title'] ?? ''));
                    if ($title !== '') {
                        foreach ($svideos as $cand) {
                            if (is_array($cand) && trim((string)($cand['title'] ?? '')) === $title) { $sv = $cand; break; }
                        }
                    }
                }
                if (is_array($sv)) {
                    $surl = (string)($sv['video_url'] ?? '');
                    $svid = (string)($sv['video_id'] ?? '');
                    if ($svid !== '' || $surl !== '') return ['video_url' => $surl, 'video_id' => $svid];
                }
            }
        }
        return ['video_url' => $url, 'video_id' => ''];
    }

    /** Session-review shape from a fetch (same pattern as the video fetch review). */
    /**
     * fix56 — $attribution (from enrichFromSecondSources) is carried
     * into the stored review so the job card can say, per field,
     * which source supplied it — and, when a field is Temporary,
     * which second source was tried and why it failed. Keys are
     * source names / short error kinds only, never values or URLs.
     */
    public static function reviewFromFetch(array $d, string $username, string $avatarPath, array $videos, ?array $attribution = null): array {
        return [
            'username' => (string)($d['username'] ?? $username),
            'display_name' => (string)($d['display_name'] ?? ''),
            'bio' => (string)($d['bio'] ?? ''),
            'avatar_url' => (string)($d['avatar_url'] ?? ''),
            'avatar_path' => $avatarPath,
            'following' => $d['following'] ?? null,
            'followers' => $d['followers'] ?? null,
            'likes' => $d['likes'] ?? null,
            'video_count' => $d['video_count'] ?? null,
            'verified' => $d['verified'] ?? null,
            'videos' => $videos,
            'fetched_at' => date('Y-m-d H:i:s'),
            'field_sources' => is_array($attribution['field_sources'] ?? null) ? $attribution['field_sources'] : [],
            'source_status' => is_array($attribution['source_status'] ?? null) ? $attribution['source_status'] : [],
            'scraped_meta' => array_filter(['region'=>$d['region']??null,'category'=>$d['category']??null,'bio_link'=>$d['bio_link']??null]),
        ];
    }

    /**
     * Create the profile from a reviewed fetch. Missing fields are
     * filled with random temporary data (tempFill) — fetched values
     * are never overwritten. Returns the new profile id.
     */
    public static function createFromReview(int $wsId, int $userId, array $review): int {
        // fix217: scraped public videos se Studio + Profile Analytics auto-fill.
        $derived = ScrapeAnalytics::deriveProfile($review, [
            'overview'=>self::overviewSeed(),'viewers'=>self::viewersSeed(),'followers'=>self::followersSeed()]);
        $review = array_merge($review, (array)($derived['studio'] ?? []));
        [$fields, $tempFields] = self::tempFill([
            'username' => (string)($review['username'] ?? ''),
            'display_name' => (string)($review['display_name'] ?? ''),
            'bio' => (string)($review['bio'] ?? ''),
            'avatar_path' => (string)($review['avatar_path'] ?? ''),
            'avatar_url' => (string)($review['avatar_url'] ?? ''),
            'following' => $review['following'] ?? null,
            'followers' => $review['followers'] ?? null,
            'likes' => $review['likes'] ?? null,
            'video_count' => $review['video_count'] ?? null,
            'verified' => $review['verified'] ?? null,
            'videos' => $review['videos'] ?? [],
            'studio_post_views' => $review['studio_post_views'] ?? null,
            'studio_post_views_delta' => $review['studio_post_views_delta'] ?? null,
            'studio_likes' => $review['studio_likes'] ?? null,
            'studio_likes_delta' => $review['studio_likes_delta'] ?? null,
        ]);
        $pdo = Database::pdo();
        $st = $pdo->prepare('INSERT INTO profiles (workspace_id, user_id, username, display_name, bio, avatar_path, avatar_url, following, followers, likes, video_count, badge_count, videos, is_temp, temp_fields, studio_post_views, studio_post_views_delta, studio_net_followers, studio_net_followers_delta, studio_likes, studio_likes_delta, verified, source_type, source_label) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $st->execute([
            $wsId, $userId,
            (string)$fields['username'], (string)$fields['display_name'], (string)$fields['bio'],
            (string)($fields['avatar_path'] ?? ''), (string)($fields['avatar_url'] ?? ''),
            $fields['following'], $fields['followers'], $fields['likes'], $fields['video_count'],
            $fields['badge_count'] ?? null,
            json_encode($fields['videos'] ?? []),
            $tempFields === [] ? 0 : 1, json_encode($tempFields),
            $fields['studio_post_views'] ?? null, (string)($fields['studio_post_views_delta'] ?? ''),
            $fields['studio_net_followers'] ?? null, (string)($fields['studio_net_followers_delta'] ?? ''),
            $fields['studio_likes'] ?? null, (string)($fields['studio_likes_delta'] ?? ''),
            !empty($fields['verified']) ? 1 : 0,
            'integration', 'Apify fetch — TikTok Profile Link',
        ]);
        // Capture the id NOW: lastInsertId() is per-connection and
        // returns the rowid of the most recent INSERT on it — the
        // Step 9 Inbox hook below inserts ~17 inbox_chats rows, so
        // reading it after that hook would return an inbox id, not
        // this profile's id.
        $id = (int)$pdo->lastInsertId();
        // fix239: profile fetch Inbox ko change nahi karta — existing
        // roster stable rehta hai, sirf empty seed / 10 pool contacts
        // pehli dafa complete honay par ensureReady complete karta hai.
        // Never throws — a roster failure must not break the profile
        // creation that just succeeded. Runs BEFORE the backup
        // hook: with BACKUP_SYNC=1 (tests) the backup snapshots inline,
        // and the snapshot must already contain the roster rows, or
        // the next backup run would see changes and not be a no-op.
        try { InboxService::ensureReady($wsId); } catch (Throwable) {}
        // Step 3: a profile was created — back it up (fire-and-forget;
        // no-op when backup is not configured). Without this, a profile
        // created live is lost on the next deploy/restart: the boot
        // restore overwrites the DB with the last backup snapshot,
        // which predates the profile (proven live 2026-12-06: profile
        // 1 was gone after deploy #5 because no profile write ever
        // triggered a backup).
        Backup::requestBackup();
        return $id;
    }

    /**
     * p9corr tap-to-play — record an on-demand downloaded video for one
     * grid tile. $localPath is a web path like
     * /storage/profile-videos/video_<id>_<hex>.mp4 (files live in
     * storage/profile-videos/, OUTSIDE uploads/, so they never bloat
     * the GitHub backup snapshot and are never restored — a stale
     * pointer self-heals because the download route verifies the file
     * exists on disk before returning it).
     * fix68 (2026-12-09) — this write does NOT trigger a backup, unlike
     * every other ProfileService write: local_path is TRANSIENT (the
     * warm-up re-downloads the file, the download route re-resolves
     * it), and the video file itself is NOT in the backup set — so a
     * backup here saves nothing durable. Worse, it fired after EVERY
     * video download (warm-up: 50 videos; on-demand: every tap), and
     * on a fresh container each backup does a FULL git clone of the
     * backup repo (ensureRepo) — ~139 MB peak, ~90 s — concurrent
     * with Apache + the warm-up/fetch workers, which OOM-crash-looped
     * the 512 MB container 6x after deploy #48 (12:09–12:27). The
     * database still gets backed up on every REAL write (profile
     * create, board/key/settings change); a local_path-only change is
     * rebuilt, never lost.
     * Returns true on success.
     */
    public static function setVideoLocalPath(int $wsId, int $id, int $index, string $localPath, ?array $dims = null): bool {
        $p = self::find($wsId, $id);
        if ($p === null) return false;
        // find() already decodes videos to an array — json_decode() on
        // that array would yield null ("Array" is not JSON), so accept
        // the array as-is and only decode a raw JSON string.
        $videos = $p['videos'] ?? null;
        if (is_string($videos)) $videos = json_decode($videos, true);
        if (!is_array($videos) || !isset($videos[$index]) || !is_array($videos[$index])) return false;
        $videos[$index]['local_path'] = $localPath;
        // fix66 — a stored file means this video is no longer
        // on-demand (it was downloaded, whether by the fetch, the
        // warm-up, or a tap-to-load). Only when a real path is
        // stored: clearing a path must NOT drop the marker.
        if ($localPath !== '') unset($videos[$index]['on_demand']);
        // fix53 (2026-12-08): the on-demand download route passes the
        // ffprobe dimensions of the file it just stored ([w, h]) — the
        // same write, so the video's TRUE aspect is captured the first
        // time it is ever downloaded. Null/absent dims leave any
        // previously stored dims untouched.
        if (is_array($dims) && count($dims) === 2 && (int)$dims[0] > 0 && (int)$dims[1] > 0) {
            $videos[$index]['video_width'] = (int)$dims[0];
            $videos[$index]['video_height'] = (int)$dims[1];
        }
        $st = Database::pdo()->prepare('UPDATE profiles SET videos=? WHERE id=? AND workspace_id=?');
        $st->execute([json_encode($videos), $id, $wsId]);
        // fix68 — NO backup request here (see the doc comment above):
        // a backup per video download clones the backup repo on a
        // fresh container and OOMs the 512 MB service.
        return true;
    }

    // p9corr (spec 3 §4): the like toggle. Records whether this video
    // is liked by the viewer (liked = red filled heart, count +1) and
    // whether the "🔁 Repost to followers" pill was shown (it appears
    // after a double-tap like and persists). A fetch never returns these
    // flags (owner-only), so they default false and only the toggles
    // write them. Like setVideoSaved, this is a profile write, so it
    // requests a backup.
    public static function setVideoLiked(int $wsId, int $id, int $index, bool $liked, bool $repostPill): bool {
        $p = self::find($wsId, $id);
        if ($p === null) return false;
        $videos = $p['videos'] ?? null;
        if (is_string($videos)) $videos = json_decode($videos, true);
        if (!is_array($videos) || !isset($videos[$index]) || !is_array($videos[$index])) return false;
        $videos[$index]['liked'] = $liked;
        $videos[$index]['repostPill'] = $repostPill;
        $st = Database::pdo()->prepare('UPDATE profiles SET videos=? WHERE id=? AND workspace_id=?');
        $st->execute([json_encode($videos), $id, $wsId]);
        Backup::requestBackup();
        return true;
    }
    // p9corr (spec 2 §3): the bookmark toggle. Records whether this
    // video is saved by the viewer (saved = yellow filled, count +1).
    // A fetch never returns this flag (owner-only), so it defaults
    // unsaved and only the toggle writes it. Like setVideoLocalPath,
    // this is a profile write, so it requests a backup.
    public static function setVideoSaved(int $wsId, int $id, int $index, bool $saved): bool {
        $p = self::find($wsId, $id);
        if ($p === null) return false;
        $videos = $p['videos'] ?? null;
        if (is_string($videos)) $videos = json_decode($videos, true);
        if (!is_array($videos) || !isset($videos[$index]) || !is_array($videos[$index])) return false;
        $videos[$index]['saved'] = $saved;
        $st = Database::pdo()->prepare('UPDATE profiles SET videos=? WHERE id=? AND workspace_id=?');
        $st->execute([json_encode($videos), $id, $wsId]);
        Backup::requestBackup();
        return true;
    }

    // fix131: Player Editor Mode save (search icon) — pura page
    // editable, values persist on the video row + display_name.
    public static function updatePlayerVideo(int $wsId, int $id, int $index, array $input): bool {
        $p = self::find($wsId, $id);
        if ($p === null) return false;
        $videos = $p['videos'] ?? null;
        if (is_string($videos)) $videos = json_decode($videos, true);
        if (!is_array($videos) || !isset($videos[$index]) || !is_array($videos[$index])) return false;
        foreach (['likes', 'comments', 'saves', 'views', 'shares'] as $k) {
            if (isset($input[$k]) && trim((string)$input[$k]) !== '') {
                $pv = self::parseQuantity($input[$k]);
                if ($pv === null || $pv < 0) return false;
                $videos[$index][$k] = (int)round($pv);
            }
        }
        if (isset($input['title'])) $videos[$index]['title'] = trim((string)$input['title']);
        if (isset($input['music'])) $videos[$index]['music'] = trim((string)$input['music']);
        $name = trim((string)($input['display_name'] ?? ''));
        if ($name !== '') {
            Database::pdo()->prepare('UPDATE profiles SET videos=?, display_name=? WHERE id=? AND workspace_id=?')
                ->execute([json_encode($videos), $name, $id, $wsId]);
        } else {
            Database::pdo()->prepare('UPDATE profiles SET videos=? WHERE id=? AND workspace_id=?')
                ->execute([json_encode($videos), $id, $wsId]);
        }
        Backup::requestBackup();
        return true;
    }

    /**
     * Save whole-profile edits (pencil / hamburger Edit Mode). Only the
     * listed fields are writable; every saved value clears that field's
     * temp flag (its provenance flips to user-entered). fix255: a
     * successful Save clears ALL temp markers (is_temp=0) so the
     * Temporary pill/labels vanish instantly and the screen is clear. Badge count accepts an int
     * or the "9+" overflow form (stored as text then, hence the cast).
     * Returns validation errors (empty = saved).
     */
    public static function bumpEditVersion(int $id): void { try { Database::pdo()->prepare("UPDATE profiles SET edit_version=COALESCE(edit_version,0)+1 WHERE id=?")->execute([$id]); } catch (Throwable) {} } // fix275
    public static function update(int $id, array $input): array {
        $errs = [];
        $username = trim((string)($input['username'] ?? ''));
        if ($username === '') $errs[] = 'Username is required.';
        elseif (!preg_match('/^[A-Za-z0-9._]{1,24}$/', ltrim($username, '@'))) $errs[] = 'Username may only contain letters, numbers, dots and underscores (max 24).';
        $displayName = trim((string)($input['display_name'] ?? ''));
        if ($displayName === '') $errs[] = 'Display name is required.';
        foreach (['following' => 'Following', 'followers' => 'Followers', 'likes' => 'Likes'] as $k => $label) {
            $v = trim((string)($input[$k] ?? ''));
            // fix195: 83.7K / 5,209 jaisa likha bhi save ho.
            if ($v !== '' && (self::parseQuantity($v) === null || self::parseQuantity($v) < 0)) $errs[] = $label . ' must be a number ≥ 0.';
        }
        $badgeRaw = trim((string)($input['badge_count'] ?? ''));
        $badge = null;
        if ($badgeRaw !== '') {
            if ($badgeRaw === '9+') $badge = '9+';
            elseif (is_numeric($badgeRaw) && (int)$badgeRaw >= 0) $badge = (int)$badgeRaw;
            else $errs[] = 'Badge must be a number ≥ 0, or "9+".';
        }
        if (isset($input['video_views']) && is_array($input['video_views'])) {
            foreach ($input['video_views'] as $vv) {
                $vv = trim((string)$vv);
                if ($vv !== '' && (self::parseQuantity($vv) === null || self::parseQuantity($vv) < 0)) { $errs[] = 'Video views must be a number ≥ 0.'; break; }
            }
        }
        if ($errs) return $errs;
        $row = Database::pdo()->prepare('SELECT * FROM profiles WHERE id=?');
        $row->execute([$id]);
        $profile = $row->fetch(PDO::FETCH_ASSOC);
        if (!$profile) return ['Profile not found.'];
        $temp = self::decodeTempFields($profile);
        $set = [];
        $vals = [];
        $put = function (string $col, $val) use (&$set, &$vals, &$temp): void {
            $set[] = $col . '=?';
            $vals[] = $val;
            $temp = array_values(array_diff($temp, [$col]));
        };
        $put('username', ltrim($username, '@'));
        $put('display_name', $displayName);
        $put('bio', trim((string)($input['bio'] ?? '')));
        if (isset($input['avatar_path']) && (string)$input['avatar_path'] !== '') {
            $put('avatar_path', (string)$input['avatar_path']);
            $temp = array_values(array_diff($temp, ['avatar_path']));
        }
        foreach (['following', 'followers', 'likes'] as $k) {
            $v = trim((string)($input[$k] ?? ''));
            $put($k, $v === '' ? null : (int)round(self::parseQuantity($v) ?? 0));
        }
        $put('badge_count', $badge);
        if (isset($input['video_views']) && is_array($input['video_views'])) {
            $videos = self::decodeVideos($profile);
            foreach ($input['video_views'] as $idx => $vv) {
                $idx = (int)$idx; $vv = trim((string)$vv);
                if (isset($videos[$idx]) && is_array($videos[$idx]) && $vv !== '') $videos[$idx]['views'] = (int)round(self::parseQuantity($vv) ?? 0);
            }
            $set[] = 'videos=?'; $vals[] = json_encode($videos);
        }
        $temp = array_values(array_diff($temp, ['badge_count']));
        // fix255 (user 2026-12-16): Editor Mode ON + Save = Temporary
        // pill/labels INSTANTLY khatam, screen bilkul clear (recording
        // mein fake na lage). Root: profile Save sirf profile fields ke
        // markers hatata tha; studio_* markers (fetch par hamesha temp)
        // reh jatay thay, to correct karke Save karne ke baad bhi
        // profile par Temporary pill dikhta rehta tha. Ab successful
        // Save saaray markers clear karta hai - values waisi hi rehti
        // hain, sirf label/pill jata hai. Board Draft (reviewed_at) aur
        // Profile Analytics pill (analytics_reviewed) pehle hi Save par
        // clear hotay thay.
        $temp = [];
        $vals[] = 0;
        $set[] = 'is_temp=?';
        $vals[] = json_encode($temp);
        $set[] = 'temp_fields=?';
        $set[] = "updated_at=datetime('now')";
        $vals[] = $id;
        Database::pdo()->prepare('UPDATE profiles SET ' . implode(', ', $set) . ' WHERE id=?')->execute($vals);
        // Step 3: the profile was edited — back it up (see createFromReview).
        Backup::requestBackup();
        return [];
    }

    /**
     * Save Studio-card edits (gear Edit Mode on the Studio page): the
     * three top numbers + their delta texts. All three numbers are
     * required (they are the page's whole content); deltas are free
     * text ("+109%", "-47%", "0%") — validated only as non-empty when
     * a number is given. Saving clears the Studio temp flags.
     */
    public static function updateStudio(int $id, array $input): array {
        $errs = [];
        $nums = [];
        foreach (['studio_post_views' => 'Post views', 'studio_net_followers' => 'Net followers', 'studio_likes' => 'Likes'] as $k => $label) {
            $v = trim((string)($input[$k] ?? ''));
            if ($v === '' || self::parseQuantity($v) === null) $errs[] = $label . ' is required — enter it from your own TikTok Studio record.';
            else $nums[$k] = (int)round(self::parseQuantity($v));
        }
        if ($errs) return $errs;
        $row = Database::pdo()->prepare('SELECT * FROM profiles WHERE id=?');
        $row->execute([$id]);
        $profile = $row->fetch(PDO::FETCH_ASSOC);
        if (!$profile) return ['Profile not found.'];
        $temp = self::decodeTempFields($profile);
        $temp = array_values(array_diff($temp, ['studio_post_views', 'studio_post_views_delta', 'studio_net_followers', 'studio_net_followers_delta', 'studio_likes', 'studio_likes_delta']));
        // fix255: Studio Editor Save par bhi saaray Temporary markers
        // clear (upar update() wala note) - profile pill + studio note
        // dono instantly gayab, screen clear.
        $temp = [];
        Database::pdo()->prepare("UPDATE profiles SET studio_post_views=?, studio_post_views_delta=?, studio_net_followers=?, studio_net_followers_delta=?, studio_likes=?, studio_likes_delta=?, is_temp=?, temp_fields=?, updated_at=datetime('now') WHERE id=?")
            ->execute([
                $nums['studio_post_views'], trim((string)($input['studio_post_views_delta'] ?? '')),
                $nums['studio_net_followers'], trim((string)($input['studio_net_followers_delta'] ?? '')),
                $nums['studio_likes'], trim((string)($input['studio_likes_delta'] ?? '')),
                $temp === [] ? 0 : 1, json_encode($temp), $id,
            ]);
        // Step 3: the Studio numbers changed — back it up (see createFromReview).
        Backup::requestBackup();
        return [];
    }

    // --- Profile Step 2 — Analytics Overview (spec §3) ---
    // The Overview numbers are TEMPORARY seed data from the recording's
    // values ledger (the user's own real vaultclips9 numbers, so they
    // are the correct seed) until the user corrects them in Editor
    // Mode. Per-day chart series are pixel-extracted from the recording
    // frames (see ../p2/extract_chart.py + proof); other metrics reuse
    // the Post-views curve shape scaled to their ledger totals. The
    // 365d deltas are NOT in the recording (the frames show blank delta
    // areas — TikTok shows no previous-period comparison at 365 days),
    // so 365d tiles render with NO delta line, and Est. rewards at 365d
    // is "-" (no data), both as the frames show.
    public const OVERVIEW_RANGES = ['7d', '28d', '60d', '365d'];
    public const OVERVIEW_KEYS = ['post_views', 'profile_views', 'likes', 'comments', 'shares', 'rewards'];

    // fix102: every Overview text is editable in Editor Mode (nothing
    // locked). Defaults are the real TikTok labels; a saved range
    // stores its own 'texts' in the overview blob, overviewFor()
    // fills any missing key from here so old saves keep rendering.
    public const OVERVIEW_TEXT_DEFAULTS = [
        'km_heading' => 'Key metrics',
        'traffic_heading' => 'Traffic source',
        'search_heading' => 'Search queries',
        'search_body' => 'Each search query has low traffic at the moment. Information will be available once at least 1 query has enough traffic.',
        'want_heading' => 'Want more traffic?',
        'want_body' => 'Use Promote to grow your audience.',
        'rewards_btn' => 'View rewards analytics',
        'rewards_note' => 'Rewards data is only available for the last 60 days.',
        'article_heading' => 'Article link metrics',
    ];

    /** Overview section texts with defaults filled (fix102). */
    public static function overviewTexts(array $d): array {
        $out = self::OVERVIEW_TEXT_DEFAULTS;
        foreach (($d['texts'] ?? []) as $k => $v) {
            if (isset($out[$k]) && trim((string)$v) !== '') $out[$k] = (string)$v;
        }
        return $out;
    }

    /**
     * fix102: parse a quantity the way the user reads it on real
     * TikTok — "11.8K", "1.2M", "$1,234.50", "58.9%", "+1.8K",
     * "-46" all round-trip. Null when not a number.
     */
    public static function parseQuantity($in): ?float {
        $s = trim((string)$in);
        if ($s === '') return null;
        $s = str_replace([',', '$', '%', ' '], '', $s);
        $mult = 1.0;
        if (preg_match('/^([+-]?[0-9]*\.?[0-9]+)([KMB])$/i', $s, $m)) {
            $mult = ['k' => 1000.0, 'm' => 1000000.0, 'b' => 1000000000.0][strtolower($m[2])];
            $s = $m[1];
        }
        if (!is_numeric($s)) return null;
        return (float)$s * $mult;
    }

    private static ?array $overviewSeedCache = null;

    /** The static Overview seed (src/overview_seed.php, generated). */
    public static function overviewSeed(): array {
        if (self::$overviewSeedCache === null) {
            self::$overviewSeedCache = require __DIR__ . '/overview_seed.php';
        }
        return self::$overviewSeedCache;
    }

    /** Normalise a range key ('7d' default). */
    public static function overviewRange(string $range): string {
        return in_array($range, self::OVERVIEW_RANGES, true) ? $range : '7d';
    }

    /** Analytics tab keys (exactly 5 — NO Live tab, user rule). */
    public const ANALYTICS_TABS = ['inspiration', 'overview', 'content', 'viewers', 'followers'];

    /** Normalise an Analytics tab key ('overview' default). */
    public static function analyticsTab(string $tab): string {
        return in_array($tab, self::ANALYTICS_TABS, true) ? $tab : 'overview';
    }

    public static function overviewColumn(string $range): string {
        return 'overview_' . self::overviewRange($range);
    }

    /**
     * Per-tab "reviewed" stamps for Profile Analytics (fix78).
     * analytics_reviewed is JSON on the profile:
     * {"overview": "<iso>", "viewers": "...", "followers": "...",
     * "content": "..."}. A successful Editor Mode save on a tab
     * stamps that tab; its Temporary pill then clears for EVERY
     * range, even while the per-range is_temp markers stay truthful
     * (the user corrects only what was wrong and confirms the rest
     * by saving). Inspiration has no editor, so it is never stamped
     * and its pill honestly stays.
     */
    public static function analyticsReviewed(array $profile): array {
        $raw = (string)($profile['analytics_reviewed'] ?? '');
        $dec = $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($dec)) $dec = [];
        $out = [];
        foreach (['inspiration', 'overview', 'content', 'viewers', 'followers'] as $tab) {
            $out[$tab] = !empty($dec[$tab]);
        }
        return $out;
    }

    /** True when this profile's tab was reviewed (saved) in Editor Mode. */
    public static function isTabReviewed(array $profile, string $tab): bool {
        $r = self::analyticsReviewed($profile);
        return !empty($r[$tab]);
    }

    /**
     * Stamp reviewed on a successful Editor Mode save (fix117).
     * User rule 2026-12-10: one save confirms the whole analytics —
     * Temporary labels/marks clear on Inspiration, Overview, Content,
     * Viewers AND Followers together (he knows which data is right;
     * what he did not touch is already correct). So any tab's save
     * stamps every tab.
     */
    public static function markTabReviewed(int $profileId, string $tab): void {
        if (!in_array($tab, ['inspiration', 'overview', 'content', 'viewers', 'followers'], true)) return;
        $st = Database::pdo()->prepare('SELECT analytics_reviewed FROM profiles WHERE id=?');
        $st->execute([$profileId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return;
        $dec = json_decode((string)($row['analytics_reviewed'] ?? ''), true);
        if (!is_array($dec)) $dec = [];
        $now = gmdate('Y-m-d\TH:i:s\Z');
        foreach (['inspiration', 'overview', 'content', 'viewers', 'followers'] as $t) $dec[$t] = $now;
        Database::pdo()->prepare('UPDATE profiles SET analytics_reviewed=? WHERE id=?')
            ->execute([json_encode($dec), $profileId]);
    }

    /**
     * Overview data for one range: the stored JSON when the user saved
     * edits in Editor Mode, otherwise the seed. The returned array
     * carries 'is_temp' (true = seed, still to be corrected).
     */
    public static function overviewFor(array $profile, string $range): array {
        $range = self::overviewRange($range);
        $seed = self::overviewSeed()[$range];
        $raw = $profile[self::overviewColumn($range)] ?? '';
        if (is_string($raw) && trim($raw) !== '') {
            $d = json_decode($raw, true);
            if (is_array($d) && isset($d['tiles'], $d['traffic'], $d['series'], $d['days'])) {
                $d['is_temp'] = !($d['_edited'] ?? false);
                $d['texts'] = self::overviewTexts($d);
                return self::sortOverviewTraffic(self::fillOverviewEmpties($d));
            }
        }
        $seed['is_temp'] = true;
        $seed['texts'] = self::overviewTexts($seed);
        return self::sortOverviewTraffic(self::fillOverviewEmpties($seed));
    }

    /**
     * fix78: "Not available" / empty must never show. The 365d seed
     * leaves Est. rewards raw NULL (renders '—'); a stored save may
     * also leave it empty. Fill $0.00 — the value every other range
     * already shows — as a Temporary placeholder (is_temp is set by
     * the caller and stays truthful; the user corrects it in Editor
     * Mode). Deterministic, not a fresh roll.
     */
    private static function fillOverviewEmpties(array $d): array {
        foreach (($d['tiles'] ?? []) as $i => $t) {
            if (($t['label'] ?? '') === 'Est. rewards' && ($t['raw'] ?? null) === null) {
                $d['tiles'][$i]['raw'] = 0;
                $d['tiles'][$i]['display'] = '$0.00';
            }
        }
        return $d;
    }

    /**
     * Deterministic Temporary Age split for Viewers (fix78). The 365d
     * seed never showed Age (null = honest empty state). Fill a
     * 5-bucket split summing to 100, jittered slightly per profile
     * (crc32 of the profile id) so profiles differ but the split is
     * stable across reloads. Temporary placeholder — the user
     * corrects it from real TikTok Studio data.
     */
    private static function tempAgeSplit(int $profileId): array {
        $j = (int)(crc32('fix78:viewers-age:' . $profileId) % 7) - 3; // -3..+3
        $rows = [[35 + $j, '18 - 24'], [30 - $j, '25 - 34'], [18, '35 - 44'], [10, '45 - 54'], [7, '55+']];
        $out = [];
        foreach ($rows as [$pct, $label]) $out[] = ['label' => $label, 'pct' => (float)$pct];
        return $out;
    }

    /**
     * fix79: real TikTok sorts the Traffic-source rows descending by %
     * in EVERY range (7d Search first, 28d For You first, 60d Search
     * first) — the row ORDER is data-driven, the row LAYOUT never moves.
     * Sort here (the single source for the server render and the JS
     * DATA payload) so an edited/out-of-order save still renders in
     * real order. Stable: ties keep their stored order (PHP 8 usort).
     * Composed with fix78's fillOverviewEmpties in overviewFor() —
     * both apply (fill first, then sort).
     */
    private static function sortOverviewTraffic(array $d): array {
        if (isset($d['traffic']) && is_array($d['traffic'])) {
            usort($d['traffic'], function ($a, $b) {
                return (float)($b['pct'] ?? 0) <=> (float)($a['pct'] ?? 0);
            });
        }
        return $d;
    }

    /** Nearest standard range for a custom date span (by day count). */
    public static function customBaseRange(string $start, string $end): string {
        $days = (int)((strtotime($end) - strtotime($start)) / 86400) + 1;
        if ($days < 1) $days = 1;
        $best = '7d';
        $bestDiff = PHP_INT_MAX;
        foreach (self::overviewSeed() as $key => $r) {
            $diff = abs((int)$r['days'] - $days);
            if ($diff < $bestDiff) {
                $bestDiff = $diff;
                $best = $key;
            }
        }
        return $best;
    }

    /** "Dec 6 – Dec 5 (365 days)" style label for an applied custom range. */
    public static function customLabel(string $start, string $end): string {
        $days = (int)((strtotime($end) - strtotime($start)) / 86400) + 1;
        if ($days < 1) $days = 1;
        return date('M j', strtotime($start)) . ' – ' . date('M j', strtotime($end)) . ' (' . $days . ' days)';
    }

    /** Display value for an Overview tile (counts via fmtCount; rewards are dollars). */
    public static function overviewTileDisplay(string $key, $raw): string {
        if ($raw === null || $raw === '') return '—';
        if ($key === 'rewards') return '$' . number_format((float)$raw, 2);
        return self::fmtQty($raw);
    }


    /** fix105: default Y axis for one Overview metric — thirds of
     *  max x 8/7 (JS axisForMetric mirror); Post views keeps its
     *  stored/seed axis. Corrected chart_labels win over defaults. */
    public static function overviewAxisDefault(array $d, string $key, ?array $series = null): array {
        if ($key === 'post_views' && !empty($d['y_axis']) && is_array($d['y_axis'])) {
            return array_values(array_map('strval', $d['y_axis']));
        }
        $max = 0.0;
        foreach (($series ?? $d['series'][$key] ?? []) as $v) $max = max($max, (float)$v);
        if ($max <= 0) return ['3', '2', '1'];
        $third = ceil($max * 8 / 7 / 3 * 10) / 10;
        if ($third < 10) $third = ceil($third);
        $out = [];
        foreach ([3, 2, 1] as $m) {
            $v = $third * $m;
            $out[] = $v >= 10000 ? rtrim(rtrim(number_format($v / 1000, 1, '.', ''), '0'), '.') . 'K'
                : rtrim(rtrim(number_format(round($v * 10) / 10, 1, '.', ''), '0'), '.');
        }
        return $out;
    }
    public static function overviewAxisFor(array $d, string $key): array {
        $cl = $d['chart_labels'][$key]['y_axis'] ?? null;
        if (is_array($cl) && count($cl) === 3) return array_values(array_map('strval', $cl));
        return self::overviewAxisDefault($d, $key);
    }
    /** fix105: default X start/end labels for one metric. */
    public static function overviewXDefault(array $d, string $key, ?array $labels = null): array {
        $labs = $labels ?? ($d['series_labels'][$key] ?? null);
        if (is_array($labs) && $labs) {
            // fix275: first/last LABELLED point dates (skip empties);
            // all-empty labels -> blank axis dates, no fallback date.
            $filled = array_values(array_filter(array_map(fn($x) => trim((string)$x), $labs), fn($x) => $x !== ''));
            return $filled ? [$filled[0], $filled[count($filled) - 1]] : ['', ''];
        }
        $xs = (string)($d['x_start'] ?? ''); $xe = (string)($d['x_end'] ?? '');
        if ($key === 'rewards') { // fix101: rewards dates shift +1 day
            foreach ([&$xs, &$xe] as &$x) {
                $ts = strtotime($x);
                if ($ts !== false) $x = date('M j', $ts + 86400);
            }
        }
        return [$xs, $xe];
    }
    public static function overviewXFor(array $d, string $key): array {
        $cl = $d['chart_labels'][$key] ?? [];
        $def = self::overviewXDefault($d, $key);
        // fix276: first/last labelled point wins over stale override.
        $labs = $d['series_labels'][$key] ?? null;
        $filled = is_array($labs) ? array_values(array_filter(array_map(fn($x) => trim((string)$x), $labs), fn($x) => $x !== '')) : [];
        if ($filled) return [$filled[0], $filled[count($filled) - 1]];
        return [(string)($cl['x_start'] ?? $def[0]), (string)($cl['x_end'] ?? $def[1])];
    }
    public static function overviewChartStartFor(array $d, string $key): string {
        return (string)($d['chart_labels'][$key]['chart_start'] ?? $d['chart_start'] ?? '');
    }

    /** Per-day dates for a range's chart series (chart_start + days). */
    public static function overviewDates(array $rangeData): array {
        $out = [];
        $ts = strtotime((string)($rangeData['chart_start'] ?? ''));
        if ($ts === false) return $out;
        for ($i = 0; $i < (int)$rangeData['days']; $i++) {
            $out[] = date('Y-m-d', $ts + $i * 86400);
        }
        return $out;
    }

    // --- Profile Analytics Step 3: Content tab ("Your top posts") ---
    // The tab ranks the profile's posts per range (7/28/60/365 days) and
    // sort (Most views / Most new viewers / Most likes / New followers).
    // Per-range values are TikTok Studio data the profile fetch does NOT
    // return, so the lists come from the recording's ledger
    // (src/content_seed.php) and are always Temporary — there is NO
    // editing on this tab (user brief). Rows the recording does not show
    // are omitted, never invented: some lists are shorter than 10 and
    // some start at rank > 1. Thumbnails come from the fetched grid when
    // a seed row matches a grid video (same posted date + title prefix);
    // unmatched rows use a deterministic temp-pool cover (cover_temp).
    public const CONTENT_SORTS = ['views', 'new_viewers', 'likes', 'followers'];
    public const CONTENT_SORT_LABELS = [
        'views' => 'Most views', 'new_viewers' => 'Most new viewers',
        'likes' => 'Most likes', 'followers' => 'New followers'];
    public const CONTENT_RANGE_DAYS = ['7d' => 7, '28d' => 28, '60d' => 60, '365d' => 365];

    private static ?array $contentSeedCache = null;

    /** The static Content seed (src/content_seed.php, generated). */
    public static function contentSeed(): array {
        if (self::$contentSeedCache === null) {
            self::$contentSeedCache = require __DIR__ . '/content_seed.php';
        }
        return self::$contentSeedCache;
    }

    /** Normalise a Content sort key ('views' default). */
    public static function contentSort(string $sort): string {
        return in_array($sort, self::CONTENT_SORTS, true) ? $sort : 'views';
    }

    /**
     * "9,036 views in the last 7 days" / "1 like in the last 7 days" /
     * "1 new follower in the last 28 days" — the metric line under each
     * title (spec §4, frames). Singular for a value of 1.
     */
    public static function contentMetricLine(string $sort, int $value, string $range): string {
        $sort = self::contentSort($sort);
        $days = self::CONTENT_RANGE_DAYS[self::overviewRange($range)] ?? 7;
        $unit = match ($sort) {
            'views' => 'views',
            'new_viewers' => 'new viewers',
            'likes' => $value === 1 ? 'like' : 'likes',
            'followers' => $value === 1 ? 'new follower' : 'new followers',
        };
        return self::fmtCount($value) . ' ' . $unit . ' in the last ' . $days . ' days';
    }

    /**
     * The posted-date line (spec §4, frames). Recent posts are relative
     * ("3w ago" for 22 days, "1mo ago" for 26 days, both observed);
     * older posts are absolute ("Posted on Aug 4", with the year when it
     * differs from the current year: "Posted on Dec 31, 2025"). The
     * relative→absolute boundary (31 days) is INFERRED — the recording
     * shows "1mo ago" at 26 days and "Posted on Oct 13" at 54 days, and
     * nothing in between. '' renders '' (date unknown — one row).
     */
    public static function contentDateLabel(string $posted): string {
        if ($posted === '') return '';
        $ts = strtotime($posted);
        if ($ts === false) return '';
        $today = strtotime(date('Y-m-d'));
        $days = (int)floor(($today - $ts) / 86400);
        if ($days <= 0) return 'Today';
        if ($days <= 6) return $days . 'd ago';
        if ($days <= 30) {
            $w = (int)round($days / 7);
            return $w >= 4 ? '1mo ago' : $w . 'w ago';
        }
        $label = 'Posted on ' . date('M j', $ts);
        if ((int)date('Y', $ts) !== (int)date('Y', $today)) $label .= ', ' . date('Y', $ts);
        return $label;
    }

    /** Resolve a grid video's cover to a usable src (mirrors pf_cover_src). */
    public static function contentCoverSrc(array $video): string {
        $path = (string)($video['cover_path'] ?? '');
        if ($path !== '') {
            // Step 8-thumb: Content thumbnails use the 240px variant
            // too (same cover files as the grid) — falls back to the
            // full cover when the variant is missing.
            $small = ThumbnailStore::smallVariantSrc($path);
            if ($small !== '') return $small;
            $s = thumb_src($path);
            if ($s !== '') return $s;
            if (str_starts_with($path, 'assets/')) return '/' . $path;
        }
        return (string)($video['cover_url'] ?? '');
    }

    /**
     * Find the fetched grid video for a seed row: same posted date
     * (Y-m-d) and the seed title is a prefix of the video's title (the
     * seed stores the recording's truncated title). '' titles match by
     * date only when exactly one grid video has that date. Null when no
     * unambiguous match — the caller then uses a temp-pool cover.
     */
    public static function contentMatchVideo(array $videos, array $row): ?array {
        $wantDate = substr((string)($row['d'] ?? ''), 0, 10);
        if ($wantDate === '') return null;
        $wantTitle = rtrim((string)($row['t'] ?? ''), '…');
        $wantTitle = trim($wantTitle);
        $matches = [];
        foreach ($videos as $v) {
            if (!is_array($v)) continue;
            $posted = substr((string)($v['posted_at'] ?? ''), 0, 10);
            if ($posted !== $wantDate) continue;
            if ($wantTitle === '') { $matches[] = $v; continue; }
            $title = (string)($v['title'] ?? '');
            if ($title !== '' && str_starts_with($title, $wantTitle)) $matches[] = $v;
        }
        if (count($matches) === 1) return $matches[0];
        // Several videos on the same date (or several title matches) is
        // ambiguous — no cover rather than a wrong one.
        return null;
    }

    public static function contentColumn(string $range): string {
        return 'content_' . self::overviewRange($range);
    }

    /**
     * Content data for one range: the seed's four ranked lists (or the
     * saved lists when this range was corrected in Editor Mode), each
     * row enriched with its metric/date lines and a cover. Temporary
     * (is_temp = true) until corrected in Editor Mode (per range) —
     * Step 7 closed the Step 3 open item: the seed is the recording's
     * Dec 4, 2026 ledger, not live data.
     */
    public static function contentFor(array $profile, string $range): array {
        $range = self::overviewRange($range);
        // fix110 (user 2026-12-10): Content edit ki zaroorat nahi —
        // fetched videos ka data auto setup. Most views/likes jis
        // video par zyada, wahi top rank 1,2...; range hisaab se
        // value + recency weight auto manage. Thumbnails/captions/
        // dates real fetched; per-range value derived (Temporary).
        $fetched = array_values(array_filter(self::decodeVideos($profile),
            fn($v) => is_array($v) && ((int)($v['views'] ?? 0) > 0 || (int)($v['likes'] ?? 0) > 0)));
        if (count($fetched) >= 3) {
            $days = self::CONTENT_RANGE_DAYS[$range] ?? 7;
            $factor = [7 => 0.10, 28 => 0.30, 60 => 0.55, 365 => 1.0][$days] ?? 0.10;
            $out = ['is_temp' => true, 'auto' => true, 'sorts' => []];
            foreach (self::CONTENT_SORTS as $sort) {
                $scored = [];
                foreach ($fetched as $v) {
                    $views = (int)($v['views'] ?? 0); $likes = (int)($v['likes'] ?? 0);
                    $base = match ($sort) {
                        'views' => $views,
                        'new_viewers' => (int)round($views * 0.86),
                        'likes' => $likes,
                        'followers' => (int)round($likes * 0.12),
                    };
                    $posted = substr((string)($v['posted_at'] ?? $v['posted'] ?? $v['date'] ?? ''), 0, 10);
                    $age = $posted !== '' && strtotime($posted) !== false
                        ? max(1, (int)floor((strtotime(date('Y-m-d')) - strtotime($posted)) / 86400)) : 365;
                    $weight = $age <= $days ? 1.0 : max(0.15, $days / $age);
                    $value = (int)round($base * $factor * $weight);
                    $cover = self::contentCoverSrc($v);
                    if ($cover === '' && !empty($v['cover'])) $cover = (string)$v['cover'];
                    $scored[] = ['value' => $value, 'views' => $views,
                        'title' => (string)($v['title'] ?? $v['caption'] ?? ''),
                        'posted' => $posted, 'cover' => $cover];
                }
                usort($scored, fn($a, $b) => [$b['value'], $b['views']] <=> [$a['value'], $a['views']]);
                $rows = [];
                foreach (array_slice($scored, 0, 10) as $i => $r) {
                    $rows[] = ['rank' => $i + 1, 'title' => $r['title'], 'posted' => $r['posted'],
                        'value' => $r['value'], 'cover' => $r['cover'], 'cover_temp' => $r['cover'] === '',
                        'metric' => self::contentMetricLine($sort, $r['value'], $range),
                        'date' => self::contentDateLabel($r['posted'])];
                }
                $out['sorts'][$sort] = $rows;
            }
            return $out;
        }
        $seed = self::contentSeed()[$range] ?? [];
        // A saved range stores the edited lists (seed shape + _edited).
        $isTemp = true;
        $raw = $profile[self::contentColumn($range)] ?? '';
        if (is_string($raw) && trim($raw) !== '') {
            $dec = json_decode($raw, true);
            if (is_array($dec) && !empty($dec['_edited'])) {
                $ok = true;
                foreach (self::CONTENT_SORTS as $sort) {
                    if (!isset($dec[$sort]) || !is_array($dec[$sort])) { $ok = false; break; }
                }
                if ($ok) { $seed = $dec; $isTemp = false; }
            }
        }
        $videos = self::decodeVideos($profile);
        $pool = self::tempCoverPool();
        if ($pool === []) $pool = ['assets/img/insp/thumb1.jpg'];
        $out = ['is_temp' => $isTemp, 'sorts' => []];
        foreach (self::CONTENT_SORTS as $sort) {
            $rows = [];
            foreach ($seed[$sort] ?? [] as $row) {
                $value = (int)($row['v'] ?? 0);
                $match = self::contentMatchVideo($videos, $row);
                if ($match !== null) {
                    $cover = self::contentCoverSrc($match);
                    $coverTemp = false;
                } else {
                    $cover = '';
                    $coverTemp = true;
                }
                if ($cover === '') {
                    // No usable cover on the matched video either — the
                    // deterministic temp-pool cover stands in.
                    $cover = '/' . $pool[((int)($row['r'] ?? 1) - 1) % count($pool)];
                    $coverTemp = true;
                }
                $rows[] = [
                    'rank' => (int)($row['r'] ?? 0),
                    'title' => (string)($row['t'] ?? ''),
                    'posted' => (string)($row['d'] ?? ''),
                    'value' => $value,
                    'cover' => $cover,
                    'cover_temp' => $coverTemp,
                    'metric' => self::contentMetricLine($sort, $value, $range),
                    'date' => self::contentDateLabel((string)($row['d'] ?? '')),
                ];
            }
            $out['sorts'][$sort] = $rows;
        }
        return $out;
    }

    /**
     * Step 7 — correct the Content tab's ranked lists in Editor Mode
     * (closes the Step 3 open item: seeded Content values could not be
     * corrected, unlike Overview/Viewers/Followers). Input names are
     * crows[sort][i][title|value|posted] — the c- prefix keeps them
     * apart from every other tab's inputs in the shared edit form (P5
     * collision lesson). Ranks are NOT editable: they are the
     * recording's true ranks, fixed per row; rows keep the seed's
     * order and count (an empty seed list stays empty — the recording
     * simply shows nothing there). Titles are stored verbatim ('' =
     * no title shown, one row); values are integers ≥ 0; posted is
     * '' (unknown) or a strict YYYY-MM-DD date. Saves per range and
     * clears Temporary for that range only, like the other tabs.
     */
    public static function updateContent(int $id, string $range, array $input): array {
        // fix110: Content auto-ranked from fetched videos — no editing.
        // fix117: a Content save still confirms the analytics, so the
        // Temporary marks clear on every tab like any other save.
        self::markTabReviewed($id, 'content');
        return [];
    }

    private static ?array $inspirationSeedCache = null;

    /** The static Inspiration seed (src/inspiration_seed.php). */
    public static function inspirationSeed(): array {
        if (self::$inspirationSeedCache === null) {
            self::$inspirationSeedCache = require __DIR__ . '/inspiration_seed.php';
        }
        return self::$inspirationSeedCache;
    }

    /**
     * Inspiration data: the seed's Trending topics list, each row with
     * a cover from the deterministic temp pool (by rank — the recording
     * shows real TikTok thumbnails we cannot fetch, so the pool stands
     * in, exactly like the Content tab's unmatched rows). Always
     * Temporary (is_temp = true) — the seed is the recording's Dec 7,
     * 2026 ledger, not live data, and Inspiration has no Editor Mode
     * (user brief: the tab is auto/random; randomisation rules come in
     * Step 8). No profile write path is added here, so no Backup hook
     * is needed (P3 rule: every profile WRITE hooks backup — this step
     * writes nothing).
     */
    public static function inspirationFor(array $profile): array {
        $seed = self::inspirationSeed();
        $pool = self::tempCoverPool();
        if ($pool === []) $pool = ['assets/img/insp/thumb1.jpg'];
        $rows = [];
        foreach ($seed['topics'] ?? [] as $row) {
            $rank = (int)($row['r'] ?? 0);
            $rows[] = [
                'rank' => $rank,
                'title' => (string)($row['t'] ?? ''),
                'views' => (string)($row['v'] ?? ''),
                'cover' => '/' . $pool[($rank - 1) % count($pool)],
                'cover_temp' => true,
            ];
        }
        return ['is_temp' => true, 'topics' => $rows];
    }

    /**
     * Validate + save one range's Overview edits (Editor Mode). Input:
     * tiles[i][label|raw|delta_abs|delta_pct] (6 tiles),
     * traffic[i][label|pct] (5 rows), series[metric] = comma-separated
     * per-day numbers (exactly `days` values, each >= 0),
     * texts[key] section headings/bodies, date_label, x_start, x_end,
     * y_axis[3], chart_start (fix102: everything editable, nothing
     * locked). Quantities accept K/M/B, $, %, commas (parseQuantity).
     * Rewards raw may be empty (renders "-"/filled). Missing new
     * fields keep their current saved values (old forms/tests).
     * Returns errors (empty = saved).
     */
    public static function updateOverview(int $id, string $range, array $input): array {
        $range = self::overviewRange($range);
        $seed = self::overviewSeed()[$range];
        $row = Database::pdo()->prepare('SELECT * FROM profiles WHERE id=?');
        $row->execute([$id]);
        $profile = $row->fetch(PDO::FETCH_ASSOC);
        if (!$profile) return ['Profile not found.'];
        $current = self::overviewFor($profile, $range);
        $errs = [];
        $tilesIn = $input['tiles'] ?? [];
        $tiles = [];
        foreach ($seed['tiles'] as $i => $t) {
            $rawIn = trim((string)($tilesIn[$i]['raw'] ?? ''));
            $key = self::OVERVIEW_KEYS[$i];
            // fix104 user rule: section/tile NAMES are not editable —
            // the name stays whatever is stored/seeded, a posted
            // label never renames a tile (values/deltas stay editable).
            $label = (string)($current['tiles'][$i]['label'] ?? $t['label']);
            $parsed = self::parseQuantity($rawIn);
            if ($rawIn === '' && $key === 'rewards') {
                $raw = null;
            } elseif ($parsed === null || $parsed < 0) {
                $errs[] = $label . ' must be a number ≥ 0 (e.g. 11800, 11.8K, $0.00).';
                continue;
            } else {
                $raw = $key === 'rewards' ? $parsed : (int)round($parsed);
            }
            $dAbs = trim((string)($tilesIn[$i]['delta_abs'] ?? ''));
            $dPct = trim((string)($tilesIn[$i]['delta_pct'] ?? ''));
            foreach ([[$dAbs, 'change'], [$dPct, 'change percent']] as [$dv, $dn]) {
                if ($dv !== '' && self::parseQuantity($dv) === null) {
                    $errs[] = $label . ' ' . $dn . ' must be a number (e.g. +1.8K, -46, +18.3%).';
                }
            }
            $dir = null;
            if ($dAbs !== '') $dir = str_starts_with($dAbs, '-') ? 'down' : 'up';
            $tiles[] = [
                'label' => $label,
                'display' => self::overviewTileDisplay($key, $raw),
                'raw' => $raw,
                'delta_abs' => $dAbs === '' ? null : $dAbs,
                'delta_pct' => $dPct === '' ? null : $dPct,
                'dir' => $dir,
            ];
        }
        $trafficIn = array_values(is_array($input['traffic'] ?? null) ? $input['traffic'] : []);
        $traffic = [];
        // fix102: traffic rows are add/delete/reorder-able (board
        // data-points pattern) — 1..10 rows, fully-empty rows skipped.
        foreach ($trafficIn as $i => $trowIn) {
            if (trim((string)($trowIn['label'] ?? '')) === '' && trim((string)($trowIn['pct'] ?? '')) === '') continue;
            $trow = $seed['traffic'][$i] ?? ['label' => 'Source ' . ($i + 1)];
            $label = trim((string)($trowIn['label'] ?? ''));
            $pctIn = trim((string)($trowIn['pct'] ?? ''));
            $pct = self::parseQuantity($pctIn);
            if ($label === '') $errs[] = 'Traffic row ' . ($i + 1) . ' needs a label.';
            if ($pct === null || $pct < 0 || $pct > 100) {
                $errs[] = 'Traffic "' . ($label !== '' ? $label : $trow['label']) . '" must be a percentage 0–100.';
                continue;
            }
            $traffic[] = ['label' => $label !== '' ? $label : $trow['label'], 'pct' => $pct];
        }
        $seriesIn = $input['series'] ?? [];
        $series = [];
        foreach (self::OVERVIEW_KEYS as $key) {
            $text = trim((string)($seriesIn[$key] ?? ''));
            if ($text === '') {
                // Empty series keeps the CURRENT one (saved or seed) —
                // fix102: was seed-only, silently reverting saved data.
                $series[$key] = $current['series'][$key] ?? $seed['series'][$key];
                continue;
            }
            $parts = array_map('trim', explode(',', $text));
            $vals = [];
            $bad = false;
            foreach ($parts as $part) {
                $v = self::parseQuantity($part);
                if ($v === null || $v < 0) { $bad = true; break; }
                $vals[] = $v;
            }
            if ($bad || count($vals) < 2 || count($vals) > 400) {
                $errs[] = 'The ' . $key . ' chart series needs 2–400 numbers, each ≥ 0.';
                continue;
            }
            $series[$key] = $vals;
        }
        // fix102: data-points rows (board pattern) ride in
        // points_json[metric] = [{label,value},...] — one hidden field
        // per graph so 365-day rows stay under max_input_vars.
        $seriesLabels = $current['series_labels'] ?? [];
        foreach (($input['points_json'] ?? []) as $key => $json) {
            if (!in_array($key, self::OVERVIEW_KEYS, true)) continue;
            // fix195: khaali points_json (JS na chala ho) poori Save
            // block nahi karega - current graph waisa hi rahega, baqi
            // typed numbers save honge.
            if (trim((string)$json) === '') continue;
            $rows = json_decode((string)$json, true);
            if (!is_array($rows) || count($rows) < 2 || count($rows) > 400) {
                $errs[] = 'The ' . $key . ' graph needs 2–400 data points.';
                continue;
            }
            $vals = []; $labels = []; $bad = false;
            foreach ($rows as $r) {
                $v = self::parseQuantity($r['value'] ?? '');
                if ($v === null || $v < 0) { $bad = true; break; }
                $vals[] = $v;
                $labels[] = mb_substr(trim((string)($r['label'] ?? '')), 0, 30);
            }
            if ($bad) { $errs[] = 'The ' . $key . ' graph points must be numbers ≥ 0.'; continue; }
            $series[$key] = $vals;
            $seriesLabels[$key] = $labels;
        }
        // fix102: section texts / date / axis labels — editable,
        // missing keys keep current values.
        $texts = self::overviewTexts($current);
        foreach (($input['texts'] ?? []) as $k => $v) {
            if (!isset(self::OVERVIEW_TEXT_DEFAULTS[$k])) continue;
            // fix104 user rule: section NAMES (Key metrics / Traffic
            // source / Article link metrics) and Search queries /
            // Want more traffic are NOT editable — fixed texts,
            // a posted value never changes them.
            if (in_array($k, ['km_heading', 'traffic_heading', 'search_heading', 'search_body', 'want_heading', 'want_body', 'article_heading'], true)) continue;
            $v = trim((string)$v);
            if ($v === '') { $errs[] = 'The "' . self::OVERVIEW_TEXT_DEFAULTS[$k] . '" text cannot be empty.'; continue; }
            $texts[$k] = mb_substr($v, 0, 300);
        }
        $data = $current;
        unset($data['is_temp']);
        foreach (['date_label', 'x_start', 'x_end'] as $f) {
            if (isset($input[$f])) {
                $v = trim((string)$input[$f]);
                if ($v === '') $errs[] = 'The ' . str_replace('_', ' ', $f) . ' cannot be empty.';
                else $data[$f] = mb_substr($v, 0, 60);
            }
        }
        if (isset($input['y_axis']) && is_array($input['y_axis'])) {
            $axis = [];
            foreach ([0, 1, 2] as $ai) {
                $v = trim((string)($input['y_axis'][$ai] ?? ''));
                $pv = self::parseQuantity($v);
                if ($v === '' || $pv === null || $pv < 0) $errs[] = 'Chart Y-axis labels must be numbers (e.g. 2.4K, 1.6K, 809).';
                else $axis[] = $v;
            }
            if (count($axis) === 3) $data['y_axis'] = $axis;
        }
        if (isset($input['chart_start']) && trim((string)$input['chart_start']) !== '') {
            $cs = trim((string)$input['chart_start']);
            $parts = explode('-', $cs);
            if (count($parts) !== 3 || !checkdate((int)$parts[1], (int)$parts[2], (int)$parts[0])) {
                $errs[] = 'Chart start date must be a valid date.';
            } else {
                $data['chart_start'] = $cs;
                $data['chart_end'] = date('Y-m-d', strtotime($cs) + ((int)$seed['days'] - 1) * 86400);
            }
        }
        // fix105: per-graph chart labels for ALL six metrics.
        // Only fields differing from BOTH old and new defaults are
        // stored, so untouched graphs keep rescaling on drag and
        // corrected labels survive. Legacy post_views fields sync.
        if (isset($input['chart_labels']) && is_array($input['chart_labels'])) {
            $clAll = is_array($data['chart_labels'] ?? null) ? $data['chart_labels'] : [];
            foreach (self::OVERVIEW_KEYS as $key) {
                $in = $input['chart_labels'][$key] ?? null;
                if (!is_array($in)) continue;
                $entry = [];
                if (isset($in['y_axis']) && is_array($in['y_axis'])) {
                    $axis = [];
                    foreach ([0, 1, 2] as $ai) {
                        $v = trim((string)($in['y_axis'][$ai] ?? ''));
                        $pv = self::parseQuantity($v);
                        if ($v === '' || $pv === null || $pv < 0) $errs[] = 'Chart Y-axis labels must be numbers (e.g. 2.4K, 1.6K, 809).';
                        else $axis[] = $v;
                    }
                    if (count($axis) === 3) {
                        $oldDef = self::overviewAxisFor($current, $key);
                        // new default: thirds of new series (post_views
                        // default is its stored axis, handled above)
                        $tmpD = $current; unset($tmpD['chart_labels'][$key]);
                        if ($key !== 'post_views') unset($tmpD['y_axis']);
                        $newDef = self::overviewAxisDefault($tmpD, $key, $series[$key] ?? []);
                        if ($axis !== $oldDef && $axis !== $newDef) $entry['y_axis'] = $axis;
                        elseif (isset($clAll[$key]['y_axis']) && $axis === $clAll[$key]['y_axis']) $entry['y_axis'] = $axis;
                        if ($key === 'post_views' && isset($entry['y_axis'])) $data['y_axis'] = $axis;
                    }
                }
                $oldX = self::overviewXFor($current, $key);
                $tmpD = $current; unset($tmpD['chart_labels'][$key]);
                $newX = self::overviewXDefault($tmpD, $key, $seriesLabels[$key] ?? null);
                foreach (['x_start' => 0, 'x_end' => 1] as $f => $xi) {
                    if (!isset($in[$f])) continue;
                    $v = trim((string)$in[$f]);
                    if ($v === '') { $errs[] = 'Chart X-axis labels cannot be empty.'; continue; }
                    $v = mb_substr($v, 0, 60);
                    // fix276: labelled points own axis, no stale override
                    $labsFilled = array_filter(array_map(fn($x) => trim((string)$x), $seriesLabels[$key] ?? []), fn($x) => $x !== '');
                    if (!$labsFilled && $v !== $oldX[$xi] && $v !== $newX[$xi]) $entry[$f] = $v;
                    elseif (!$labsFilled && ($clAll[$key][$f] ?? null) === $v) $entry[$f] = $v;
                    if ($key === 'post_views' && isset($entry[$f])) $data[$f] = $v;
                }
                if (isset($in['chart_start']) && trim((string)$in['chart_start']) !== '') {
                    $cs = trim((string)$in['chart_start']);
                    $parts = explode('-', $cs);
                    if (count($parts) !== 3 || !checkdate((int)$parts[1], (int)$parts[2], (int)$parts[0])) {
                        $errs[] = 'Chart start date must be a valid date.';
                    } else {
                        $oldCs = self::overviewChartStartFor($current, $key);
                        if ($cs !== $oldCs && $cs !== (string)($current['chart_start'] ?? '')) $entry['chart_start'] = $cs;
                        elseif (($clAll[$key]['chart_start'] ?? null) === $cs) $entry['chart_start'] = $cs;
                        if ($key === 'post_views' && isset($entry['chart_start'])) {
                            $data['chart_start'] = $cs;
                            $data['chart_end'] = date('Y-m-d', strtotime($cs) + ((int)$seed['days'] - 1) * 86400);
                        }
                    }
                }
                if ($entry) $clAll[$key] = $entry; else unset($clAll[$key]);
            }
            if ($clAll) $data['chart_labels'] = $clAll; else unset($data['chart_labels']);
        }
        if ($errs) return $errs;
        if (count($tiles) !== 6 || count($traffic) < 1 || count($traffic) > 10) return ['Overview data is incomplete — traffic needs 1–10 rows.'];
        $data['tiles'] = $tiles;
        // Auto-sort traffic descending % on commit (established rule).
        usort($traffic, fn($a, $b) => $b['pct'] <=> $a['pct']);
        $data['traffic'] = $traffic;
        $data['series'] = $series;
        if ($seriesLabels) $data['series_labels'] = $seriesLabels;
        $data['texts'] = $texts;
        $data['days'] = (int)$seed['days'];
        $data['_edited'] = true;
        $col = self::overviewColumn($range);
        Database::pdo()->prepare("UPDATE profiles SET {$col}=?, updated_at=datetime('now') WHERE id=?")
            ->execute([json_encode($data), $id]);
        // fix78: a successful Overview save = the user confirming the
        // Overview tab as reviewed; its Temporary pill clears for
        // every range (per-range is_temp stays truthful). Stamped
        // BEFORE the backup below, so the snapshot includes it.
        self::markTabReviewed($id, 'overview');
        // Step 3: the Overview numbers changed — back it up (see createFromReview).
        Backup::requestBackup();
        return [];
    }

    // --- Profile Analytics Step 4: Viewers tab ---
    // Total + New viewers per range (tiles + per-day Total/New/Returning
    // series), Gender donut, Age bars, Locations (top 5 inline, full
    // sheet, cities sheets, Others sheets), Most active times (Hours /
    // Days bar charts), Creators row + Posts list. Per-range values are
    // TikTok Studio data the profile fetch does NOT return, so they come
    // from the recording's ledger (src/viewers_seed.php) and are always
    // Temporary until corrected in Editor Mode (per range). Most active
    // times + Creators + Posts are RANGE-INDEPENDENT in the recording
    // (identical at 7/28/60/365d) — they live on the 7d blob as the
    // single source of truth and viewersFor() reads them from there for
    // every range. Editing them never clears a range's Temporary pill
    // (they carry their own '_shared_edited' flag on the 7d blob).
    // Rules (video-board rules, applied here): Locations auto-sort desc
    // by % on COMMIT with Other pinned last; Gender + Age NEVER
    // auto-sort (fixed order, Other last in Gender); Gender 3-way
    // auto-complement to 100 (Other is the remainder; editing Other
    // directly adjusts Female); Age 5 buckets must total 100 (live
    // total in the editor, Save error if != 100, NO bucket adjusted).
    public const VIEWERS_HOURS_LABELS = ['12a', '1a', '2a', '3a', '4a', '5a', '6a', '7a', '8a', '9a', '10a', '11a', '12p', '1p', '2p', '3p', '4p', '5p', '6p'];
    public const VIEWERS_DAYS_LABELS = ['Dec 03', '04', '05', '06', '07', '08', '09'];

    private static ?array $viewersSeedCache = null;

    /** The static Viewers seed (src/viewers_seed.php, generated). */
    public static function viewersSeed(): array {
        if (self::$viewersSeedCache === null) {
            self::$viewersSeedCache = require __DIR__ . '/viewers_seed.php';
        }
        return self::$viewersSeedCache;
    }

    public static function viewersColumn(string $range): string {
        return 'viewers_' . self::overviewRange($range);
    }

    /** "3.7K" / "602.3K" / "1.2M" — the axis-label format (1 decimal). */
    public static function viewersAxisLabel(float $v): string {
        if ($v >= 1000000) return rtrim(rtrim(number_format($v / 1000000, 1), '0'), '.') . 'M';
        if ($v >= 1000) return rtrim(rtrim(number_format($v / 1000, 1), '0'), '.') . 'K';
        return (string)(int)round($v);
    }

    /**
     * Y-axis thirds for a series never shown in the recording (28d/365d
     * New): series max x 8/7, then thirds — the same rule the video
     * board's views axis uses (Round 43). The measured New axes (7d
     * 2.1K/1.4K/715, 60d 18.9K/12.6K/6.3K) sit at ~1.2x their series
     * max, so 8/7 (1.14x) lands in the same band.
     */
    public static function viewersYAxis(array $series): array {
        $max = 0;
        foreach ($series as $v) $max = max($max, (float)$v);
        if ($max <= 0) $max = 1;
        $top = $max * 8 / 7;
        return [self::viewersAxisLabel($top), self::viewersAxisLabel($top * 2 / 3), self::viewersAxisLabel($top / 3)];
    }

    /**
     * Viewers data for one range: the stored JSON when the user saved
     * edits in Editor Mode, otherwise the seed. 'is_temp' is per range
     * (the range's own '_edited'). Most active times + Creators + Posts
     * are read from the 7d blob (range-independent, see above). A null
     * y_axis_new is derived from the New series (28d/365d were never
     * shown with New selected in the recording).
     */
    public static function viewersFor(array $profile, string $range): array {
        $range = self::overviewRange($range);
        $seed = self::viewersSeed()[$range];
        $raw = $profile[self::viewersColumn($range)] ?? '';
        $d = null;
        if (is_string($raw) && trim($raw) !== '') {
            $dec = json_decode($raw, true);
            if (is_array($dec) && isset($dec['tiles'], $dec['series'], $dec['gender'], $dec['locations'], $dec['most_active'])) {
                $d = $dec;
            }
        }
        if ($d === null) $d = $seed;
        // fix210: 28d x-axis bug repair — stored blob seed se Dec 7
        // (7d copy) le aaya tha jabke range Nov 16 - Dec 13 hai.
        // Sirf ye known-wrong combo correct hota hai; editor ki baqi
        // saari data (tiles/series/axis/gender) preserve rehti hai.
        if ($range === '28d' && ($d['date_label'] ?? '') === 'Nov 16 - Dec 13'
            && ($d['x_start'] ?? '') === 'Dec 7') {
            $d['x_start'] = 'Nov 16';
            if (($d['chart_start'] ?? '') === '2026-12-07') $d['chart_start'] = '2026-11-16';
        }
        $d['age'] = $d['age'] ?? $seed['age'];
        // fix78: the 365d seed never showed Age (null). Fill the
        // deterministic Temporary split (tempAgeSplit) instead of an
        // empty section — still Temporary (is_temp below), still
        // correctable in Editor Mode.
        if ($d['age'] === null) $d['age'] = self::tempAgeSplit((int)($profile['id'] ?? 0));
        $d['y_axis_total'] = $d['y_axis_total'] ?? $seed['y_axis_total'];
        $d['y_axis_new'] = $d['y_axis_new'] ?? $seed['y_axis_new'];
        // Shared sections always come from the 7d blob.
        $raw7 = $profile[self::viewersColumn('7d')] ?? '';
        $shared = $seed;
        if (is_string($raw7) && trim($raw7) !== '') {
            $dec7 = json_decode($raw7, true);
            if (is_array($dec7) && isset($dec7['most_active'])) $shared = $dec7;
        }
        if ($range === '7d') $shared = $d;
        $d['most_active'] = $shared['most_active'];
        $d['creators'] = $shared['creators'] ?? $seed['creators'];
        $d['posts'] = $shared['posts'] ?? $seed['posts'];
        if (empty($d['y_axis_new'])) {
            $d['y_axis_new'] = self::viewersYAxis($d['series']['new'] ?? []);
        }
        $d['is_temp'] = !($d['_edited'] ?? false);
        return $d;
    }


    /** fix206: Other auto remainder to 100 (gender/locations/cities). */
    private static function applyOtherRemainder(array &$rows, array &$errs, string $what): void {
        $sum = 0.0;
        foreach ($rows as $r) if (mb_strtolower(trim((string)$r['label'])) !== 'other') $sum += (float)$r['pct'];
        foreach ($rows as $i => $r) {
            if (mb_strtolower(trim((string)$r['label'])) === 'other') {
                if ($sum > 100.05) $errs[] = $what . ' total over 100% — Other cannot be negative.';
                $rows[$i]['pct'] = round(max(0.0, 100.0 - $sum), 1);
            }
        }
    }

    /** Sort location/city rows desc by % with the 'Other' row pinned last. */
    private static function viewersSortLocations(array $rows): array {
        $other = null;
        $rest = [];
        foreach ($rows as $r) {
            if (strtolower(trim((string)($r['label'] ?? ''))) === 'other') $other = $r;
            else $rest[] = $r;
        }
        usort($rest, fn($a, $b) => (float)($b['pct'] ?? 0) <=> (float)($a['pct'] ?? 0));
        if ($other !== null) $rest[] = $other;
        return $rest;
    }


    /**
     * fix204: Locations editor dynamic rows. Country/city add-remove
     * har Viewers/Followers range mein permanent save hota hai; fixed
     * seed row-count par lock nahi. Blank added rows ignore hoti hain,
     * aadhi bhari row error deti hai. Other sorted list ke end par
     * pinned rehta hai.
     */
    private static function parseEditorLocations(array $locIn, array $citiesIn, array &$errs): array {
        $locations = [];
        $seenCountries = [];
        ksort($locIn, SORT_NUMERIC);
        foreach ($locIn as $i => $row) {
            if (!is_array($row)) continue;
            $label = trim((string)($row['label'] ?? ''));
            $pctIn = trim((string)($row['pct'] ?? ''));
            $cityRows = is_array($citiesIn[$i] ?? null) ? $citiesIn[$i] : [];
            ksort($cityRows, SORT_NUMERIC);
            $hasCityInput = false;
            foreach ($cityRows as $c) {
                if (is_array($c) && (trim((string)($c['label'] ?? '')) !== '' || trim((string)($c['pct'] ?? '')) !== '')) {
                    $hasCityInput = true; break;
                }
            }
            if ($label === '' && $pctIn === '' && !$hasCityInput) continue;
            if ($label === '') $errs[] = 'Location row needs a country name.';
            if (mb_strtolower($label) === 'other' && $pctIn === '') $pctIn = '0'; // fix206 auto remainder
            if ($pctIn === '' || !is_numeric($pctIn) || (float)$pctIn < 0 || (float)$pctIn > 100) {
                $errs[] = 'Location "' . ($label !== '' ? $label : 'row') . '" must be a percentage 0–100.';
                continue;
            }
            $countryKey = mb_strtolower($label);
            if (isset($seenCountries[$countryKey])) {
                $errs[] = 'Location "' . $label . '" is already in the list.';
                continue;
            }
            $seenCountries[$countryKey] = true;
            $loc = ['label' => mb_substr($label, 0, 80), 'pct' => (float)$pctIn];
            $cities = [];
            $seenCities = [];
            foreach ($cityRows as $c) {
                if (!is_array($c)) continue;
                $cl = trim((string)($c['label'] ?? ''));
                $cp = trim((string)($c['pct'] ?? ''));
                if ($cl === '' && $cp === '') continue;
                if ($cl === '') $errs[] = 'City row of "' . $label . '" needs a city name.';
                if (mb_strtolower($cl) === 'other' && $cp === '') $cp = '0'; // fix206 auto remainder
                if ($cp === '' || !is_numeric($cp) || (float)$cp < 0 || (float)$cp > 100) {
                    $errs[] = 'City "' . ($cl !== '' ? $cl : 'row') . '" in "' . $label . '" must be a percentage 0–100.';
                    continue;
                }
                $cityKey = mb_strtolower($cl);
                if (isset($seenCities[$cityKey])) {
                    $errs[] = 'City "' . $cl . '" is already listed in "' . $label . '".';
                    continue;
                }
                $seenCities[$cityKey] = true;
                $cities[] = ['label' => mb_substr($cl, 0, 80), 'pct' => (float)$cp];
                if (count($cities) > 6) { $errs[] = 'Too many cities in "' . $label . '" (maximum 5 cities + Other).'; break; }
            }
            $namedCities = array_filter($cities, fn($c) => mb_strtolower($c['label']) !== 'other');
            if (count($namedCities) > 5) $errs[] = 'Too many cities in "' . $label . '" (maximum 5 cities + Other).';
            // fix206: city Other auto remainder to 100.
            $citySum = array_sum(array_column($namedCities, 'pct'));
            foreach ($cities as $ci => $c) {
                if (mb_strtolower($c['label']) === 'other') {
                    if ($citySum > 100.05) $errs[] = 'Cities in "' . $label . '" total over 100% — Other cannot be negative.';
                    $cities[$ci]['pct'] = round(max(0.0, 100.0 - $citySum), 1);
                }
            }
            if ($cities !== []) $loc['cities'] = self::viewersSortLocations($cities);
            $locations[] = $loc;
            if (count($locations) > 30) { $errs[] = 'Too many locations (maximum 30).'; break; }
        }
        if ($locations === []) $errs[] = 'Add at least one location.';
        // fix206: Locations Other auto remainder to 100 (Viewers+Followers).
        $namedSum = 0.0;
        foreach ($locations as $l) if (mb_strtolower($l['label']) !== 'other') $namedSum += (float)$l['pct'];
        foreach ($locations as $li => $l) {
            if (mb_strtolower($l['label']) === 'other') {
                if ($namedSum > 100.05) $errs[] = 'Locations total over 100% — Other cannot be negative.';
                $locations[$li]['pct'] = round(max(0.0, 100.0 - $namedSum), 1);
            }
        }
        return self::viewersSortLocations($locations);
    }

    /**
     * Validate + save one range's Viewers edits (Editor Mode). Input:
     * tiles[i][raw|delta_abs|delta_pct] (2 tiles), series[total|new|
     * returning] = comma-separated per-day numbers (exactly `days`
     * values, each >= 0; empty keeps the current series), gender[i]
     * [label|pct] (3 rows, auto-complement to 100), age[i][label|pct]
     * (5 rows, must total 100), locations[i][label|pct] (dynamic rows,
     * auto-sorted desc with Other last) + cities[i][j][label|pct] for
     * every country, most_active[sentence|hours|days]
     * (shared — saved to the 7d blob, see viewersFor). Returns errors
     * (empty = saved).
     */
    public static function updateViewers(int $id, string $range, array $input): array {
        $range = self::overviewRange($range);
        $seed = self::viewersSeed()[$range];
        // fix210: current stored blob se shuru karo — pehle $data=$seed
        // tha, har Editor Save axis/x-labels/chart dates seed par
        // revert kar deta tha (28d x_start Dec 7 bug isi se wapas aata
        // tha). Editor data preserve, sirf posted fields badalte hain.
        $profStmt = Database::pdo()->prepare('SELECT * FROM profiles WHERE id=?');
        $profStmt->execute([$id]);
        $profRow0 = $profStmt->fetch(PDO::FETCH_ASSOC);
        $current = $profRow0 ? self::viewersFor($profRow0, $range) : $seed;
        $errs = [];
        // --- Tiles (2) ---
        $tilesIn = $input['vtiles'] ?? [];
        $tiles = [];
        foreach ($seed['tiles'] as $i => $t) {
            $rawIn = trim((string)($tilesIn[$i]['raw'] ?? ''));
            if ($rawIn === '' || !is_numeric($rawIn) || (float)$rawIn < 0) {
                $errs[] = $t['label'] . ' must be a number ≥ 0.';
                continue;
            }
            $dAbs = trim((string)($tilesIn[$i]['delta_abs'] ?? ''));
            $dPct = trim((string)($tilesIn[$i]['delta_pct'] ?? ''));
            $dir = null;
            if ($dAbs !== '') $dir = str_starts_with($dAbs, '-') ? 'down' : 'up';
            $tiles[] = [
                'label' => $t['label'],
                'display' => self::fmtQty((int)$rawIn),
                'raw' => (int)$rawIn,
                'delta_abs' => $dAbs === '' ? null : $dAbs,
                'delta_pct' => $dPct === '' ? null : $dPct,
                'dir' => $dir,
            ];
        }
        // --- Series (Total / New / Returning, exactly `days` values) ---
        $seriesIn = $input['series'] ?? [];
        $series = [];
        foreach (['total', 'new', 'returning'] as $key) {
            $text = trim((string)($seriesIn[$key] ?? ''));
            if ($text === '') {
                $series[$key] = $current['series'][$key] ?? $seed['series'][$key];
                continue;
            }
            $vals = [];
            $bad = false;
            foreach (array_map('trim', explode(',', $text)) as $p) {
                $pv = self::parseQuantity($p); // fix210: 3.7K bhi exact
                if ($p === '' || $pv === null || $pv < 0) { $bad = true; break; }
                $vals[] = $pv;
            }
            if ($bad || count($vals) < 2) {
                $errs[] = 'The ' . $key . ' viewers series must have at least 2 numbers, each ≥ 0.';
                continue;
            }
            $series[$key] = $vals;
        }
        // --- Gender (3 rows, auto-complement to 100) ---
        $genderIn = $input['gender'] ?? [];
        $gender = [];
        foreach ($seed['gender'] as $i => $row) {
            $label = trim((string)($genderIn[$i]['label'] ?? ''));
            $pctIn = trim((string)($genderIn[$i]['pct'] ?? ''));
            if ($label === '') $errs[] = 'Gender row ' . ($i + 1) . ' needs a label.';
            if (mb_strtolower($label) === 'other' && $pctIn === '') $pctIn = '0'; // fix206 auto remainder
            if ($pctIn === '' || !is_numeric($pctIn) || (float)$pctIn < 0 || (float)$pctIn > 100) {
                $errs[] = 'Gender "' . ($label !== '' ? $label : $row['label']) . '" must be a percentage 0–100.';
                continue;
            }
            $gender[] = ['label' => $label !== '' ? $label : $row['label'], 'pct' => (float)$pctIn];
        }
        self::applyOtherRemainder($gender, $errs, 'Gender'); // fix206 gender Other auto remainder
        // --- Age (5 rows, must total 100 — NO bucket auto-adjusted) ---
        $ageIn = $input['age'] ?? [];
        $age = null;
        if ($seed['age'] !== null) {
            $age = [];
            foreach ($seed['age'] as $i => $row) {
                $label = trim((string)($ageIn[$i]['label'] ?? ''));
                $pctIn = trim((string)($ageIn[$i]['pct'] ?? ''));
                if ($label === '') $errs[] = 'Age row ' . ($i + 1) . ' needs a label.';
            if ($pctIn === '' || !is_numeric($pctIn) || (float)$pctIn < 0 || (float)$pctIn > 100) {
                    $errs[] = 'Age "' . ($label !== '' ? $label : $row['label']) . '" must be a percentage 0–100.';
                    continue;
                }
                $age[] = ['label' => $label !== '' ? $label : $row['label'], 'pct' => (float)$pctIn];
            }
            // fix195: Age total 100 na ho to bhi Save hoga (user rule:
            // jo amount likha wahi permanent save; total sirf warning
            // hai, poori save rokna nahi).
        }
        // --- Locations (fix204 dynamic country/city rows) ---
        $locations = isset($input['locations']) && is_array($input['locations'])
            ? self::parseEditorLocations($input['locations'], is_array($input['cities'] ?? null) ? $input['cities'] : [], $errs)
            : ($current['locations'] ?? $seed['locations']);
        // --- Most active times (shared: sentence + 19 hours + 7 days) ---
        $maIn = $input['most_active'] ?? [];
        $sentence = trim((string)($maIn['sentence'] ?? ''));
        if ($sentence === '') $errs[] = 'The “most active” sentence must not be empty.';
        $hours = [];
        $hoursIn = $maIn['hours'] ?? [];
        foreach ($seed['most_active']['hours'] as $i => $v) {
            $hIn = trim((string)($hoursIn[$i] ?? ''));
            if ($hIn === '' || !is_numeric($hIn) || (float)$hIn < 0) {
                $errs[] = 'Hour "' . self::VIEWERS_HOURS_LABELS[$i] . '" must be a number ≥ 0.';
                continue;
            }
            $hours[] = (float)$hIn;
        }
        $days = [];
        $daysIn = $maIn['days'] ?? [];
        foreach ($seed['most_active']['days'] as $i => $v) {
            $dIn = trim((string)($daysIn[$i] ?? ''));
            if ($dIn === '' || !is_numeric($dIn) || (float)$dIn < 0) {
                $errs[] = 'Day "' . self::VIEWERS_DAYS_LABELS[$i] . '" must be a number ≥ 0.';
                continue;
            }
            $days[] = (float)$dIn;
        }
        if ($errs) return $errs;
        if (count($tiles) !== 2 || count($gender) !== 3 || $locations === []
            || count($hours) !== 19 || count($days) !== 7
            || ($seed['age'] !== null && count($age ?? []) !== 5)) {
            return ['Viewers data is incomplete — please fill every field.'];
        }
        $row = Database::pdo()->prepare('SELECT id FROM profiles WHERE id=?');
        $row->execute([$id]);
        if (!$row->fetch()) return ['Profile not found.'];
        // Range blob (tiles/series/gender/age/locations) — per range.
        // fix210: current preserve (axis/x/chart dates/creators/posts).
        $data = $current;
        unset($data['is_temp']);
        $data['tiles'] = $tiles;
        $data['series'] = $series;
        $data['gender'] = $gender;
        $data['age'] = $age;
        $data['locations'] = $locations;
        // fix210: chart axis editor (Viewers mein pehle tha hi nahi —
        // axis set kiye baghair graph exact banana mumkin nahi tha).
        foreach (['vaxis_total' => 'y_axis_total', 'vaxis_new' => 'y_axis_new', 'vaxis_returning' => 'y_axis_returning'] as $inKey => $field) {
            if (isset($input[$inKey]) && is_array($input[$inKey])) {
                $axis = [];
                foreach ([0, 1, 2] as $ai) {
                    $v = trim((string)($input[$inKey][$ai] ?? ''));
                    if ($v === '' || self::parseQuantity($v) === null || self::parseQuantity($v) < 0) $errs[] = 'Chart Y-axis labels must be numbers (e.g. 16.9K, 11.3K, 5.6K).';
                    else $axis[] = $v;
                }
                if (count($axis) === 3) $data[$field] = $axis;
            }
        }
        // fix275: per-point labels (empty allowed) persist per metric.
        foreach (($input['vpoints_json'] ?? []) as $k => $json) {
            if (!in_array($k, ['total', 'new', 'returning'], true)) continue;
            $rows = json_decode((string)$json, true);
            if (!is_array($rows) || !$rows) continue;
            $data['series_labels'][$k] = array_map(
                fn($r) => mb_substr(trim((string)($r['label'] ?? '')), 0, 30), $rows);
        }
        foreach (['vx_start' => 'x_start', 'vx_end' => 'x_end'] as $inKey => $field) {
            if (isset($input[$inKey]) && trim((string)$input[$inKey]) !== '') {
                $data[$field] = mb_substr(trim((string)$input[$inKey]), 0, 60);
            }
        }
        // fix276: first/last labelled point sets axis dates on Save.
        $fx276Labs = array_values(array_filter(array_map(fn($x) => trim((string)$x), $data['series_labels']['total'] ?? []), fn($x) => $x !== ''));
        if ($fx276Labs) { $data['x_start'] = $fx276Labs[0]; $data['x_end'] = $fx276Labs[count($fx276Labs) - 1]; }
        if (isset($input['vchart_start']) && trim((string)$input['vchart_start']) !== '') {
            $cs = trim((string)$input['vchart_start']);
            $parts = explode('-', $cs);
            if (count($parts) !== 3 || !checkdate((int)$parts[1], (int)$parts[2], (int)$parts[0])) {
                $errs[] = 'Chart start date must be a valid date.';
            } else {
                $data['chart_start'] = $cs;
                $data['chart_end'] = date('Y-m-d', strtotime($cs) + ((int)($seed['days'] ?? 7) - 1) * 86400);
            }
        }
        if ($errs) return $errs;
        if (empty($data['y_axis_new'])) {
            $data['y_axis_new'] = self::viewersYAxis($series['new']);
        }
        $data['_edited'] = true;
        // fix201: Viewers date ka apna field (vdate_label) — pehle
        // Overview/Viewers dono name=date_label thay, ek form mein
        // PHP aakhri (Viewers) value leta tha aur Overview Key
        // metrics date Save par revert ho jati thi.
        $dl = trim((string)($input['vdate_label'] ?? $input['date_label'] ?? ''));
        if ($dl !== '') $data['date_label'] = mb_substr($dl, 0, 60);
        $col = self::viewersColumn($range);
        Database::pdo()->prepare("UPDATE profiles SET {$col}=?, updated_at=datetime('now') WHERE id=?")
            ->execute([json_encode($data), $id]);
        // Shared sections (most_active) go to the 7d blob only — they are
        // range-independent and viewersFor() reads them from there.
        // Creators/Posts are random temp data with NO editing (user brief).
        $profRow = Database::pdo()->prepare('SELECT * FROM profiles WHERE id=?');
        $profRow->execute([$id]);
        $profile = $profRow->fetch(PDO::FETCH_ASSOC) ?: null;
        $seven = $profile !== null ? self::viewersFor($profile, '7d') : $seed;
        $seven['most_active'] = [
            'sentence' => $sentence,
            'hours_date' => trim((string)($maIn['hours_date'] ?? '')) !== '' ? trim((string)$maIn['hours_date']) : $seed['most_active']['hours_date'],
            'hours_y_axis' => $seed['most_active']['hours_y_axis'],
            'hours' => $hours,
            'hours_labels' => self::VIEWERS_HOURS_LABELS,
            'hours_peak' => array_search(max($hours), $hours, true),
            'days_y_axis' => $seed['most_active']['days_y_axis'],
            'days' => $days,
            'days_labels' => self::VIEWERS_DAYS_LABELS,
            'days_peak' => array_search(max($days), $days, true),
        ];
        // fix110: creators + posts editable (shared sections).
        $crIn = $input['creators'] ?? [];
        if (is_array($crIn) && $crIn !== []) {
            $creators = [];
            foreach (($seven['creators'] ?? []) as $i => $cr) {
                $creators[] = ['name' => trim((string)($crIn[$i]['name'] ?? $cr['name'] ?? '')),
                    'followers' => trim((string)($crIn[$i]['followers'] ?? $cr['followers'] ?? ''))];
            }
            $seven['creators'] = $creators;
        }
        $poIn = $input['posts'] ?? [];
        if (is_array($poIn) && $poIn !== []) {
            $posts = [];
            foreach (($seven['posts'] ?? []) as $i => $po) {
                $posts[] = ['title' => trim((string)($poIn[$i]['title'] ?? $po['title'] ?? '')),
                    'views' => trim((string)($poIn[$i]['views'] ?? $po['views'] ?? '')),
                    'creator' => trim((string)($poIn[$i]['creator'] ?? $po['creator'] ?? ''))];
            }
            $seven['posts'] = $posts;
        }
        $seven['_shared_edited'] = true;
        // Keep the 7d range's own _edited flag as it was (a shared-only
        // edit must not clear the 7d Temporary pill).
        if ($range === '7d') $seven['_edited'] = true;
        unset($seven['is_temp']); // derived on read, never stored
        Database::pdo()->prepare("UPDATE profiles SET viewers_7d=?, updated_at=datetime('now') WHERE id=?")
            ->execute([json_encode($seven), $id]);
        // fix78: a successful Viewers save marks the Viewers tab
        // reviewed; its Temporary pill clears for every range.
        // Stamped BEFORE the backup below, so the snapshot includes it.
        self::markTabReviewed($id, 'viewers');
        // Step 4: the Viewers numbers changed — back it up (P3 rule:
        // every profile write triggers a backup).
        Backup::requestBackup();
        return [];
    }

    // --- Profile Analytics Step 5: Followers tab ---
    // Total + Net followers per range (tiles + per-day Total/Net
    // series), Gender donut, Age bars, Locations (top 5 inline, full
    // sheet, cities sheets for Romania + Italy, Others sheets), Most
    // active times (Hours 24 bars / Days 7 bars). Per-range values are
    // TikTok Studio data the profile fetch does NOT return, so they come
    // from the recording's ledger (src/followers_seed.php) and are always
    // Temporary until corrected in Editor Mode (per range). Most active
    // times are RANGE-INDEPENDENT in the recording (identical at
    // 7/28/60/365d) — they live on the 7d blob as the single source of
    // truth and followersFor() reads them from there for every range.
    // Editing them never clears a range's Temporary pill (they carry
    // their own '_shared_edited' flag on the 7d blob).
    // Rules (video-board rules, applied here): Locations auto-sort desc
    // by % on COMMIT with Other pinned last; Gender + Age NEVER
    // auto-sort (fixed order, Other last in Gender); Gender 3-way
    // auto-complement to 100 (Other is the remainder; editing Other
    // directly adjusts Female); Age 5 buckets must total 100 (live
    // total in the editor, Save error if != 100, NO bucket adjusted).
    // The Net series may go NEGATIVE (unlike every Viewers series), so
    // its validation allows negatives; the Net tile raw may be negative
    // too, and its display abbreviates at 1K ("5.2K") with NO "+" sign
    // ("77", not "+77"). The Total tile has NO delta — its sub-label
    // is the static "All time". The Net delta is a grey circled arrow
    // (↓/↑) in the UI; a zero delta ("0 (0%)") shows no arrow.
    public const FOLLOWERS_HOURS_LABELS = ['12a', '1a', '2a', '3a', '4a', '5a', '6a', '7a', '8a', '9a', '10a', '11a', '12p', '1p', '2p', '3p', '4p', '5p', '6p', '7p', '8p', '9p', '10p', '11p'];
    public const FOLLOWERS_DAYS_LABELS = ['Dec 03', '04', '05', '06', '07', '08', '09'];

    private static ?array $followersSeedCache = null;

    /** The static Followers seed (src/followers_seed.php, generated). */
    public static function followersSeed(): array {
        if (self::$followersSeedCache === null) {
            self::$followersSeedCache = require __DIR__ . '/followers_seed.php';
        }
        return self::$followersSeedCache;
    }

    public static function followersColumn(string $range): string {
        return 'followers_' . self::overviewRange($range);
    }

    /**
     * Net-chart Y-axis (4 labels, 0 line at 3/4 down): top is the
     * smallest multiple of 3 covering the series max x 8/7 AND the
     * series min (so -top/3 <= min); labels [top, 2top/3, top/3,
     * -top/3]. Reproduces both frame-verified axes exactly (60d max 21
     * -> 24/16/8/-8; 365d max 588 -> 672/448/224/-224) and gives the
     * inferred 7d/28d axes (6/4/2/-2 and 9/6/3/-3).
     */
    public static function followersYAxisNet(array $series): array {
        $mx = 0.0;
        $mn = 0.0;
        foreach ($series as $v) {
            $mx = max($mx, (float)$v);
            $mn = min($mn, (float)$v);
        }
        $top = 3 * max((int)ceil($mx * 8 / 7 / 3), (int)ceil(-$mn));
        if ($top <= 0) $top = 3;
        return [(string)$top, (string)(int)($top * 2 / 3), (string)(int)($top / 3), (string)(int)(-$top / 3)];
    }

    /** Followers tiles FULL number (user 23:44: 5,229 / 5,200, K nahi);
     *  Viewers/Overview fmtQty K format rehta hai. No "+" sign. */
    public static function followersNetDisplay(int $raw): string {
        return number_format($raw);
    }

    /**
     * Followers data for one range: the stored JSON when the user saved
     * edits in Editor Mode, otherwise the seed. 'is_temp' is per range
     * (the range's own '_edited'). Most active times are read from the
     * 7d blob (range-independent, see above). A null y_axis_net is
     * derived from the Net series.
     */
    public static function followersFor(array $profile, string $range): array {
        $range = self::overviewRange($range);
        $seed = self::followersSeed()[$range];
        $raw = $profile[self::followersColumn($range)] ?? '';
        $d = null;
        if (is_string($raw) && trim($raw) !== '') {
            $dec = json_decode($raw, true);
            if (is_array($dec) && isset($dec['tiles'], $dec['series'], $dec['gender'], $dec['locations'], $dec['most_active'])) {
                $d = $dec;
            }
        }
        if ($d === null) $d = $seed;
        $d['age'] = $d['age'] ?? $seed['age'];
        $d['y_axis_total'] = $d['y_axis_total'] ?? $seed['y_axis_total'];
        $d['y_axis_net'] = $d['y_axis_net'] ?? $seed['y_axis_net'];
        // Shared sections always come from the 7d blob.
        $raw7 = $profile[self::followersColumn('7d')] ?? '';
        $shared = $seed;
        if (is_string($raw7) && trim($raw7) !== '') {
            $dec7 = json_decode($raw7, true);
            if (is_array($dec7) && isset($dec7['most_active'])) $shared = $dec7;
        }
        if ($range === '7d') $shared = $d;
        $d['most_active'] = $shared['most_active'];
        if (empty($d['y_axis_net'])) {
            $d['y_axis_net'] = self::followersYAxisNet($d['series']['net'] ?? []);
        }
        $d['is_temp'] = !($d['_edited'] ?? false);
        return $d;
    }

    /** Sort location/city rows desc by % with the 'Other' row pinned last. */
    private static function followersSortLocations(array $rows): array {
        $other = null;
        $rest = [];
        foreach ($rows as $r) {
            if (strtolower(trim((string)($r['label'] ?? ''))) === 'other') $other = $r;
            else $rest[] = $r;
        }
        usort($rest, fn($a, $b) => (float)($b['pct'] ?? 0) <=> (float)($a['pct'] ?? 0));
        if ($other !== null) $rest[] = $other;
        return $rest;
    }

    /**
     * Validate + save one range's Followers edits (Editor Mode). Input
     * uses f-prefixed names (the edit form shares tiles[]/series[]
     * between the Overview and Viewers panels, so the Followers panel
     * uses its own names to avoid a third copy colliding): ftiles[i]
     * [raw|delta_abs|delta_pct] (2 tiles; Total raw >= 0 with the
     * static "All time" sub-label, Net raw may be negative), fseries
     * [total|net] = comma-separated per-day numbers (exactly `days`
     * values; Total each >= 0, Net may be negative; empty keeps the
     * current series), fgender[i][label|pct] (3 rows, auto-complement
     * to 100), fage[i][label|pct] (5 rows, must total 100), flocations
     * [i][label|pct] (dynamic rows, auto-sorted desc with Other last) +
     * fcities[i][j][label|pct] for every country,
     * fmost_active[sentence|hours|days] (shared — saved to the 7d
     * blob, see followersFor). Returns errors (empty = saved).
     */
    public static function updateFollowers(int $id, string $range, array $input): array {
        $range = self::overviewRange($range);
        $seed = self::followersSeed()[$range];
        // fix210: current preserve (viewers wala hi bug yahan bhi tha).
        $profStmt = Database::pdo()->prepare('SELECT * FROM profiles WHERE id=?');
        $profStmt->execute([$id]);
        $profRow0 = $profStmt->fetch(PDO::FETCH_ASSOC);
        $current = $profRow0 ? self::followersFor($profRow0, $range) : $seed;
        $errs = [];
        // --- Tiles (2) ---
        $tilesIn = $input['ftiles'] ?? [];
        $tiles = [];
        foreach ($seed['tiles'] as $i => $t) {
            $rawIn = trim((string)($tilesIn[$i]['raw'] ?? ''));
            $isNet = $i === 1;
            if ($rawIn === '' || !is_numeric($rawIn) || (!$isNet && (float)$rawIn < 0)) {
                $errs[] = $t['label'] . ' must be a number' . ($isNet ? '.' : ' ≥ 0.');
                continue;
            }
            $dAbs = trim((string)($tilesIn[$i]['delta_abs'] ?? ''));
            $dPct = trim((string)($tilesIn[$i]['delta_pct'] ?? ''));
            $dir = null;
            if ($dAbs !== '') {
                if (str_starts_with($dAbs, '-')) $dir = 'down';
                elseif (preg_match('/^\+?[1-9]/', $dAbs)) $dir = 'up';
            }
            $tiles[] = [
                'label' => $t['label'],
                'display' => number_format((int)$rawIn), // fix156c Followers full number
                'raw' => (int)$rawIn,
                'sub' => $t['sub'] ?? null,
                'delta_abs' => $dAbs === '' ? null : $dAbs,
                'delta_pct' => $dPct === '' ? null : $dPct,
                'dir' => $dir,
            ];
        }
        // --- Series (Total >= 0 per day; Net may be negative) ---
        $seriesIn = $input['fseries'] ?? [];
        $series = [];
        foreach (['total', 'net'] as $key) {
            $text = trim((string)($seriesIn[$key] ?? ''));
            if ($text === '') {
                $series[$key] = $current['series'][$key] ?? $seed['series'][$key];
                continue;
            }
            $vals = [];
            $bad = false;
            foreach (array_map('trim', explode(',', $text)) as $p) {
                $pv = self::parseQuantity($p); // fix210: K/M exact
                if ($p === '' || $pv === null || ($key === 'total' && $pv < 0)) { $bad = true; break; }
                $vals[] = $pv;
            }
            if ($bad || count($vals) < 2) {
                $errs[] = 'The ' . $key . ' followers series must have at least 2 numbers (one per day)' . ($key === 'total' ? ', each ≥ 0.' : '.');
                continue;
            }
            $series[$key] = $vals;
        }
        // --- Gender (3 rows, auto-complement to 100) ---
        $genderIn = $input['fgender'] ?? [];
        $gender = [];
        foreach ($seed['gender'] as $i => $row) {
            $label = trim((string)($genderIn[$i]['label'] ?? ''));
            $pctIn = trim((string)($genderIn[$i]['pct'] ?? ''));
            if ($label === '') $errs[] = 'Gender row ' . ($i + 1) . ' needs a label.';
            if (mb_strtolower($label) === 'other' && $pctIn === '') $pctIn = '0'; // fix206 auto remainder
            if ($pctIn === '' || !is_numeric($pctIn) || (float)$pctIn < 0 || (float)$pctIn > 100) {
                $errs[] = 'Gender "' . ($label !== '' ? $label : $row['label']) . '" must be a percentage 0–100.';
                continue;
            }
            $gender[] = ['label' => $label !== '' ? $label : $row['label'], 'pct' => (float)$pctIn];
        }
        self::applyOtherRemainder($gender, $errs, 'Gender'); // fix206 gender Other auto remainder
        // --- Age (5 rows, must total 100 — NO bucket auto-adjusted) ---
        $ageIn = $input['fage'] ?? [];
        $age = null;
        if ($seed['age'] !== null) {
            $age = [];
            foreach ($seed['age'] as $i => $row) {
                $label = trim((string)($ageIn[$i]['label'] ?? ''));
                $pctIn = trim((string)($ageIn[$i]['pct'] ?? ''));
                if ($label === '') $errs[] = 'Age row ' . ($i + 1) . ' needs a label.';
            if ($pctIn === '' || !is_numeric($pctIn) || (float)$pctIn < 0 || (float)$pctIn > 100) {
                    $errs[] = 'Age "' . ($label !== '' ? $label : $row['label']) . '" must be a percentage 0–100.';
                    continue;
                }
                $age[] = ['label' => $label !== '' ? $label : $row['label'], 'pct' => (float)$pctIn];
            }
            // fix195: Age total 100 na ho to bhi Save hoga (user rule:
            // jo amount likha wahi permanent save; total sirf warning
            // hai, poori save rokna nahi).
        }
        // --- Locations (fix204 dynamic country/city rows) ---
        $locations = isset($input['flocations']) && is_array($input['flocations'])
            ? self::parseEditorLocations($input['flocations'], is_array($input['fcities'] ?? null) ? $input['fcities'] : [], $errs)
            : ($current['locations'] ?? $seed['locations']);
        // --- Most active times (shared: sentence + 24 hours + 7 days) ---
        $maIn = $input['fmost_active'] ?? [];
        $sentence = trim((string)($maIn['sentence'] ?? ''));
        if ($sentence === '') $errs[] = 'The “most active” sentence must not be empty.';
        $hours = [];
        $hoursIn = $maIn['hours'] ?? [];
        foreach ($seed['most_active']['hours'] as $i => $v) {
            $hIn = trim((string)($hoursIn[$i] ?? ''));
            if ($hIn === '' || !is_numeric($hIn) || (float)$hIn < 0) {
                $errs[] = 'Hour "' . self::FOLLOWERS_HOURS_LABELS[$i] . '" must be a number ≥ 0.';
                continue;
            }
            $hours[] = (float)$hIn;
        }
        $days = [];
        $daysIn = $maIn['days'] ?? [];
        foreach ($seed['most_active']['days'] as $i => $v) {
            $dIn = trim((string)($daysIn[$i] ?? ''));
            if ($dIn === '' || !is_numeric($dIn) || (float)$dIn < 0) {
                $errs[] = 'Day "' . self::FOLLOWERS_DAYS_LABELS[$i] . '" must be a number ≥ 0.';
                continue;
            }
            $days[] = (float)$dIn;
        }
        if ($errs) return $errs;
        if (count($tiles) !== 2 || count($gender) !== 3 || $locations === []
            || count($hours) !== 24 || count($days) !== 7
            || ($seed['age'] !== null && count($age ?? []) !== 5)) {
            return ['Followers data is incomplete — please fill every field.'];
        }
        $row = Database::pdo()->prepare('SELECT id FROM profiles WHERE id=?');
        $row->execute([$id]);
        if (!$row->fetch()) return ['Profile not found.'];
        // Range blob (tiles/series/gender/age/locations) — per range.
        // fix210: current preserve + chart axis editor inputs.
        $data = $current;
        unset($data['is_temp']);
        $data['tiles'] = $tiles;
        $data['series'] = $series;
        $data['gender'] = $gender;
        $data['age'] = $age;
        $data['locations'] = $locations;
        foreach (['faxis_total' => ['y_axis_total', 3], 'faxis_net' => ['y_axis_net', 4]] as $inKey => [$field, $cnt]) {
            if (isset($input[$inKey]) && is_array($input[$inKey])) {
                $axis = [];
                for ($ai = 0; $ai < $cnt; $ai++) {
                    $v = trim((string)($input[$inKey][$ai] ?? ''));
                    if ($v === '' || self::parseQuantity($v) === null) $errs[] = 'Chart Y-axis labels must be numbers (e.g. 6K, 4K, 2K).';
                    else $axis[] = $v;
                }
                if (count($axis) === $cnt) $data[$field] = $axis;
            }
        }
        // fix275: per-point labels (empty allowed) persist per metric.
        foreach (($input['fpoints_json'] ?? []) as $k => $json) {
            if (!in_array($k, ['total', 'net'], true)) continue;
            $rows = json_decode((string)$json, true);
            if (!is_array($rows) || !$rows) continue;
            $data['series_labels'][$k] = array_map(
                fn($r) => mb_substr(trim((string)($r['label'] ?? '')), 0, 30), $rows);
        }
        foreach (['fx_start' => 'x_start', 'fx_end' => 'x_end'] as $inKey => $field) {
            if (isset($input[$inKey]) && trim((string)$input[$inKey]) !== '') {
                $data[$field] = mb_substr(trim((string)$input[$inKey]), 0, 60);
            }
        }
        // fix276: first/last labelled point sets axis dates on Save.
        $fx276Labs = array_values(array_filter(array_map(fn($x) => trim((string)$x), $data['series_labels']['total'] ?? []), fn($x) => $x !== ''));
        if ($fx276Labs) { $data['x_start'] = $fx276Labs[0]; $data['x_end'] = $fx276Labs[count($fx276Labs) - 1]; }
        if (isset($input['fchart_start']) && trim((string)$input['fchart_start']) !== '') {
            $cs = trim((string)$input['fchart_start']);
            $parts = explode('-', $cs);
            if (count($parts) !== 3 || !checkdate((int)$parts[1], (int)$parts[2], (int)$parts[0])) {
                $errs[] = 'Chart start date must be a valid date.';
            } else {
                $data['chart_start'] = $cs;
                $data['chart_end'] = date('Y-m-d', strtotime($cs) + ((int)($seed['days'] ?? 7) - 1) * 86400);
            }
        }
        if ($errs) return $errs;
        if (empty($data['y_axis_net'])) {
            $data['y_axis_net'] = self::followersYAxisNet($series['net']);
        }
        $dl = trim((string)($input['fdate_label'] ?? '')); if ($dl !== '') $data['date_label'] = $dl;
        $data['days'] = max(count($series['total']), count($series['net']));
        $data['_edited'] = true;
        $col = self::followersColumn($range);
        Database::pdo()->prepare("UPDATE profiles SET {$col}=?, updated_at=datetime('now') WHERE id=?")
            ->execute([json_encode($data), $id]);
        // Shared sections (most_active) go to the 7d blob only — they are
        // range-independent and followersFor() reads them from there.
        $profRow = Database::pdo()->prepare('SELECT * FROM profiles WHERE id=?');
        $profRow->execute([$id]);
        $profile = $profRow->fetch(PDO::FETCH_ASSOC) ?: null;
        $seven = $profile !== null ? self::followersFor($profile, '7d') : $seed;
        $seven['most_active'] = [
            'sentence' => $sentence,
            'hours_date' => (trim((string)($maIn['hours_date'] ?? '')) !== '' ? trim((string)$maIn['hours_date']) : $seed['most_active']['hours_date']),
            'hours_y_axis' => $seed['most_active']['hours_y_axis'],
            'hours' => $hours,
            'hours_labels' => self::FOLLOWERS_HOURS_LABELS,
            'hours_peak' => array_search(max($hours), $hours, true),
            'days_y_axis' => $seed['most_active']['days_y_axis'],
            'days' => $days,
            'days_labels' => self::FOLLOWERS_DAYS_LABELS,
            'days_peak' => array_search(max($days), $days, true),
        ];
        $seven['_shared_edited'] = true;
        // Keep the 7d range's own _edited flag as it was (a shared-only
        // edit must not clear the 7d Temporary pill).
        if ($range === '7d') $seven['_edited'] = true;
        unset($seven['is_temp']); // derived on read, never stored
        Database::pdo()->prepare("UPDATE profiles SET followers_7d=?, updated_at=datetime('now') WHERE id=?")
            ->execute([json_encode($seven), $id]);
        // fix78: a successful Followers save marks the Followers tab
        // reviewed; its Temporary pill clears for every range.
        // Stamped BEFORE the backup below, so the snapshot includes it.
        self::markTabReviewed($id, 'followers');
        // Step 5: the Followers numbers changed — back it up (P3 rule:
        // every profile write triggers a backup).
        Backup::requestBackup();
        return [];
    }
}
