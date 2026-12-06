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
        $fill('display_name', self::TEMP_NAMES[array_rand(self::TEMP_NAMES)]);
        $fill('username', 'creator_' . random_int(10000, 99999));
        $fill('bio', self::TEMP_BIOS[array_rand(self::TEMP_BIOS)]);
        $fill('following', random_int(10, 500));
        $fill('followers', random_int(100, 50000));
        $fill('likes', random_int(1000, 500000));
        // Badge: random small count or "9+" style overflow — the real
        // badge is dynamic live data (9+ in the recording, 4 later);
        // the temp value is random, never the user's real number.
        $fill('badge_count', random_int(0, 1) === 1 ? random_int(1, 9) : '9+');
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
        $fill('studio_post_views', random_int(1000, 50000));
        $fill('studio_post_views_delta', '+' . random_int(20, 120) . '%');
        $fill('studio_net_followers', random_int(-20, 50));
        $fill('studio_net_followers_delta', random_int(0, 10) . '%');
        $fill('studio_likes', random_int(10, 500));
        $fill('studio_likes_delta', '-' . random_int(10, 60) . '%');
        return [$f, array_values(array_unique($temp))];
    }

    /** Session-review shape from a fetch (same pattern as the video fetch review). */
    public static function reviewFromFetch(array $d, string $username, string $avatarPath, array $videos): array {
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
            'videos' => $videos,
            'fetched_at' => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * Create the profile from a reviewed fetch. Missing fields are
     * filled with random temporary data (tempFill) — fetched values
     * are never overwritten. Returns the new profile id.
     */
    public static function createFromReview(int $wsId, int $userId, array $review): int {
        [$fields, $tempFields] = self::tempFill([
            'username' => (string)($review['username'] ?? ''),
            'display_name' => (string)($review['display_name'] ?? ''),
            'bio' => (string)($review['bio'] ?? ''),
            'avatar_path' => (string)($review['avatar_path'] ?? ''),
            'following' => $review['following'] ?? null,
            'followers' => $review['followers'] ?? null,
            'likes' => $review['likes'] ?? null,
            'video_count' => $review['video_count'] ?? null,
            'videos' => $review['videos'] ?? [],
        ]);
        $pdo = Database::pdo();
        $st = $pdo->prepare('INSERT INTO profiles (workspace_id, user_id, username, display_name, bio, avatar_path, following, followers, likes, video_count, badge_count, videos, is_temp, temp_fields, studio_post_views, studio_post_views_delta, studio_net_followers, studio_net_followers_delta, studio_likes, studio_likes_delta, source_type, source_label) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $st->execute([
            $wsId, $userId,
            (string)$fields['username'], (string)$fields['display_name'], (string)$fields['bio'],
            (string)($fields['avatar_path'] ?? ''),
            $fields['following'], $fields['followers'], $fields['likes'], $fields['video_count'],
            $fields['badge_count'] ?? null,
            json_encode($fields['videos'] ?? []),
            $tempFields === [] ? 0 : 1, json_encode($tempFields),
            $fields['studio_post_views'] ?? null, (string)($fields['studio_post_views_delta'] ?? ''),
            $fields['studio_net_followers'] ?? null, (string)($fields['studio_net_followers_delta'] ?? ''),
            $fields['studio_likes'] ?? null, (string)($fields['studio_likes_delta'] ?? ''),
            'integration', 'Apify fetch — TikTok Profile Link',
        ]);
        // Step 3: a profile was created — back it up (fire-and-forget;
        // no-op when backup is not configured). Without this, a profile
        // created live is lost on the next deploy/restart: the boot
        // restore overwrites the DB with the last backup snapshot,
        // which predates the profile (proven live 2026-12-06: profile
        // 1 was gone after deploy #5 because no profile write ever
        // triggered a backup).
        Backup::requestBackup();
        return (int)$pdo->lastInsertId();
    }

    /**
     * Save whole-profile edits (pencil / hamburger Edit Mode). Only the
     * listed fields are writable; every saved value clears that field's
     * temp flag (its provenance flips to user-entered). is_temp clears
     * entirely once no temp field remains. Badge count accepts an int
     * or the "9+" overflow form (stored as text then, hence the cast).
     * Returns validation errors (empty = saved).
     */
    public static function update(int $id, array $input): array {
        $errs = [];
        $username = trim((string)($input['username'] ?? ''));
        if ($username === '') $errs[] = 'Username is required.';
        elseif (!preg_match('/^[A-Za-z0-9._]{1,24}$/', ltrim($username, '@'))) $errs[] = 'Username may only contain letters, numbers, dots and underscores (max 24).';
        $displayName = trim((string)($input['display_name'] ?? ''));
        if ($displayName === '') $errs[] = 'Display name is required.';
        foreach (['following' => 'Following', 'followers' => 'Followers', 'likes' => 'Likes'] as $k => $label) {
            $v = trim((string)($input[$k] ?? ''));
            if ($v !== '' && (!is_numeric($v) || (float)$v < 0)) $errs[] = $label . ' must be a number ≥ 0.';
        }
        $badgeRaw = trim((string)($input['badge_count'] ?? ''));
        $badge = null;
        if ($badgeRaw !== '') {
            if ($badgeRaw === '9+') $badge = '9+';
            elseif (is_numeric($badgeRaw) && (int)$badgeRaw >= 0) $badge = (int)$badgeRaw;
            else $errs[] = 'Badge must be a number ≥ 0, or "9+".';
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
            $put($k, $v === '' ? null : (int)$v);
        }
        $put('badge_count', $badge);
        $temp = array_values(array_diff($temp, ['badge_count']));
        $vals[] = $temp === [] ? 0 : 1;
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
            if ($v === '' || !is_numeric($v)) $errs[] = $label . ' is required — enter it from your own TikTok Studio record.';
            else $nums[$k] = (int)$v;
        }
        if ($errs) return $errs;
        $row = Database::pdo()->prepare('SELECT * FROM profiles WHERE id=?');
        $row->execute([$id]);
        $profile = $row->fetch(PDO::FETCH_ASSOC);
        if (!$profile) return ['Profile not found.'];
        $temp = self::decodeTempFields($profile);
        $temp = array_values(array_diff($temp, ['studio_post_views', 'studio_post_views_delta', 'studio_net_followers', 'studio_net_followers_delta', 'studio_likes', 'studio_likes_delta']));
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
                return $d;
            }
        }
        $seed['is_temp'] = true;
        return $seed;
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
        return self::fmtCount($raw);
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

    /**
     * Content data for one range: the seed's four ranked lists, each row
     * enriched with its metric/date lines and a cover. Always Temporary
     * (is_temp = true) — the seed is the recording's Dec 4, 2026 ledger,
     * not live data, and Content has no Editor Mode.
     */
    public static function contentFor(array $profile, string $range): array {
        $range = self::overviewRange($range);
        $seed = self::contentSeed()[$range] ?? [];
        $videos = self::decodeVideos($profile);
        $pool = self::tempCoverPool();
        if ($pool === []) $pool = ['assets/img/insp/thumb1.jpg'];
        $out = ['is_temp' => true, 'sorts' => []];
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
     * Validate + save one range's Overview edits (Editor Mode). Input:
     * tiles[i][raw|delta_abs|delta_pct] (6 tiles, seed order),
     * traffic[i][label|pct] (5 rows), series[metric] = comma-separated
     * per-day numbers (exactly `days` values, each >= 0). Rewards raw
     * may be empty (renders "-"). Returns errors (empty = saved).
     */
    public static function updateOverview(int $id, string $range, array $input): array {
        $range = self::overviewRange($range);
        $seed = self::overviewSeed()[$range];
        $errs = [];
        $tilesIn = $input['tiles'] ?? [];
        $tiles = [];
        foreach ($seed['tiles'] as $i => $t) {
            $rawIn = trim((string)($tilesIn[$i]['raw'] ?? ''));
            $key = self::OVERVIEW_KEYS[$i];
            if ($rawIn === '' && $key === 'rewards') {
                $raw = null;
            } elseif ($rawIn === '' || !is_numeric($rawIn) || (float)$rawIn < 0) {
                $errs[] = $t['label'] . ' must be a number ≥ 0.';
                continue;
            } else {
                $raw = $key === 'rewards' ? (float)$rawIn : (int)$rawIn;
            }
            $dAbs = trim((string)($tilesIn[$i]['delta_abs'] ?? ''));
            $dPct = trim((string)($tilesIn[$i]['delta_pct'] ?? ''));
            $dir = null;
            if ($dAbs !== '') $dir = str_starts_with($dAbs, '-') ? 'down' : 'up';
            $tiles[] = [
                'label' => $t['label'],
                'display' => self::overviewTileDisplay($key, $raw),
                'raw' => $raw,
                'delta_abs' => $dAbs === '' ? null : $dAbs,
                'delta_pct' => $dPct === '' ? null : $dPct,
                'dir' => $dir,
            ];
        }
        $trafficIn = $input['traffic'] ?? [];
        $traffic = [];
        foreach ($seed['traffic'] as $i => $row) {
            $label = trim((string)($trafficIn[$i]['label'] ?? ''));
            $pctIn = trim((string)($trafficIn[$i]['pct'] ?? ''));
            if ($label === '') $errs[] = 'Traffic row ' . ($i + 1) . ' needs a label.';
            if ($pctIn === '' || !is_numeric($pctIn) || (float)$pctIn < 0 || (float)$pctIn > 100) {
                $errs[] = 'Traffic "' . ($label !== '' ? $label : $row['label']) . '" must be a percentage 0–100.';
                continue;
            }
            $traffic[] = ['label' => $label !== '' ? $label : $row['label'], 'pct' => (float)$pctIn];
        }
        $seriesIn = $input['series'] ?? [];
        $series = [];
        foreach (self::OVERVIEW_KEYS as $key) {
            $text = trim((string)($seriesIn[$key] ?? ''));
            if ($text === '') {
                // Empty series keeps the current one (seed or saved).
                $series[$key] = $seed['series'][$key];
                continue;
            }
            $parts = array_map('trim', explode(',', $text));
            $vals = [];
            $bad = false;
            foreach ($parts as $p) {
                if ($p === '' || !is_numeric($p) || (float)$p < 0) {
                    $bad = true;
                    break;
                }
                $vals[] = (float)$p;
            }
            if ($bad || count($vals) !== (int)$seed['days']) {
                $errs[] = 'The ' . $key . ' chart series must have exactly ' . $seed['days'] . ' numbers (one per day), each ≥ 0.';
                continue;
            }
            $series[$key] = $vals;
        }
        if ($errs) return $errs;
        if (count($tiles) !== 6 || count($traffic) !== 5) return ['Overview data is incomplete — please fill every field.'];
        $row = Database::pdo()->prepare('SELECT id FROM profiles WHERE id=?');
        $row->execute([$id]);
        if (!$row->fetch()) return ['Profile not found.'];
        $data = $seed;
        $data['tiles'] = $tiles;
        $data['traffic'] = $traffic;
        $data['series'] = $series;
        $data['_edited'] = true;
        $col = self::overviewColumn($range);
        Database::pdo()->prepare("UPDATE profiles SET {$col}=?, updated_at=datetime('now') WHERE id=?")
            ->execute([json_encode($data), $id]);
        // Step 3: the Overview numbers changed — back it up (see createFromReview).
        Backup::requestBackup();
        return [];
    }
}
