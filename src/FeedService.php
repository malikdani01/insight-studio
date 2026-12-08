<?php
declare(strict_types=1);
// Step 9 (Home / Friends) — daily feed builder.
//
// The feeds are built ONLY from the system's own fetched profile videos
// (the profiles table, videos JSON) — never invented creators, never a
// live TikTok feed.
//   fix36 (2026-12-08): the day's 25 reels are picked ONCE by
//     PoolService::dailyPicks — ONE video from EACH pool account
//     (one seeded shuffle, no repeats, rotation) — and SHARED by
//     both feeds: Home = first 15, Friends = last 10. The per-kind
//     profile settings (include_home/include_friends, followed)
//     filter the shared pick before slicing.
//   fix38 (2026-12-08): the legacy backfill is GONE — the user's
//     instruction (11:12 PKT): his own videos show ONLY in his
//     Profile, NEVER on Home/Friends. The fix36 backfill (own videos
//     for Home, all profiles for Friends) was the transition
//     behaviour that kept serving Vault Clips while the pool was
//     unfetched — it is what the user complained about, so it is
//     removed outright: a short pool means a SHORT feed (honest),
//     never own videos. The selection for a day is stored in
//     feed_days (one row per workspace/day/kind) and reused all day;
//     it is never re-picked per load. The pool pick itself is cached
//     in feed_pool_days and cleared alongside feed_days by
//     invalidateToday(). Videos carry the same fields the profile
//     player uses (play_urls, local_path, video_url, cover, counts,
//     music, region) so the feed player reuses the on-demand download
//     route.
final class FeedService {
    public const DAILY_COUNT = 25;

    /** All profiles in this workspace, videos decoded, oldest first. */
    public static function allProfiles(int $wsId): array {
        $st = Database::pdo()->prepare(
            'SELECT * FROM profiles WHERE workspace_id=? ORDER BY id ASC');
        $st->execute([$wsId]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['videos'] = ProfileService::decodeVideos($r);
        }
        unset($r);
        return $rows;
    }

    /** The user's own profile: the NEWEST vaultclips9 row, else the first profile.
        fix55 (2026-12-08): Generate supersedes older duplicates, so the
        latest row is the canonical one — the nav Profile link must
        follow the newest Generate, not the oldest row (which may be a
        board-kept older duplicate). allProfiles is id ASC, so the last
        vaultclips9 match wins. */
    public static function ownProfile(int $wsId): ?array {
        $all = self::allProfiles($wsId);
        if ($all === []) return null;
        $own = null;
        foreach ($all as $p) {
            if (strcasecmp((string)($p['username'] ?? ''), 'vaultclips9') === 0) $own = $p;
        }
        return $own ?? $all[0];
    }

    /** s9corr: drop today's stored picks (both kinds) so the next
        feed view rebuilds from the freshest videos. Called on profile
        generate only (the route — never inside createFromReview, so
        Step 10's lazy board creation does not reshuffle the feed).
        fix36: the shared pool pick (feed_pool_days) is cleared too,
        so the next build re-picks from the pool. */
    public static function invalidateToday(int $wsId): void {
        Database::pdo()->prepare(
            'DELETE FROM feed_days WHERE workspace_id=? AND day=?')
            ->execute([$wsId, date('Y-m-d')]);
        Database::pdo()->prepare(
            'DELETE FROM feed_pool_days WHERE workspace_id=? AND day=?')
            ->execute([$wsId, date('Y-m-d')]);
    }

    /** Per-profile feed settings: [profile_id => [include_home, include_friends, friends_status]]. */
    public static function profileSettings(int $wsId): array {
        $st = Database::pdo()->prepare(
            'SELECT profile_id, include_home, include_friends, friends_status FROM feed_profiles WHERE workspace_id=?');
        $st->execute([$wsId]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int)$r['profile_id']] = [
                'include_home' => (int)$r['include_home'] === 1,
                'include_friends' => (int)$r['include_friends'] === 1,
                'friends_status' => in_array($r['friends_status'], ['followed', 'suggested'], true)
                    ? $r['friends_status'] : 'followed',
            ];
        }
        return $out;
    }

    public static function saveProfileSettings(int $wsId, int $profileId, bool $home, bool $friends, string $status): void {
        $status = $status === 'suggested' ? 'suggested' : 'followed';
        Database::pdo()->prepare(
            'INSERT INTO feed_profiles (workspace_id, profile_id, include_home, include_friends, friends_status)
             VALUES (?,?,?,?,?)
             ON CONFLICT(workspace_id, profile_id) DO UPDATE SET
             include_home=excluded.include_home, include_friends=excluded.include_friends,
             friends_status=excluded.friends_status')
            ->execute([$wsId, $profileId, $home ? 1 : 0, $friends ? 1 : 0, $status]);
    }

    /** Friends feed: the Follow button marks the creator followed
        (in place — the JS hides the Follow row and the rail + badge;
        tomorrow's pick treats the creator as followed). */
    public static function markFollowed(int $wsId, int $profileId): bool {
        foreach (self::allProfiles($wsId) as $p) {
            if ((int)$p['id'] === $profileId) {
                $row = self::profileSettings($wsId)[$profileId] ?? ['include_home' => true, 'include_friends' => true, 'friends_status' => 'suggested'];
                self::saveProfileSettings($wsId, $profileId, (bool)$row['include_home'], (bool)$row['include_friends'], 'followed');
                return true;
            }
        }
        return false;
    }

    /** Friends feed: "Not interested" hides the creator's videos from
        tomorrow's Friends feed (today's stored pick is unchanged). */
    public static function markNotInterested(int $wsId, int $profileId): bool {
        foreach (self::allProfiles($wsId) as $p) {
            if ((int)$p['id'] === $profileId) {
                $row = self::profileSettings($wsId)[$profileId] ?? ['include_home' => true, 'include_friends' => true, 'friends_status' => 'suggested'];
                self::saveProfileSettings($wsId, $profileId, (bool)$row['include_home'], false, (string)$row['friends_status']);
                return true;
            }
        }
        return false;
    }

    /** "12h ago" / "5d ago" for the feed username line (posted_at "Y-m-d H:i:s"). */
    public static function postedAgo(?string $postedAt, ?int $now = null): string {
        if ($postedAt === null || $postedAt === '') return '';
        $ts = strtotime($postedAt);
        if ($ts === false) return '';
        $now ??= time();
        $diff = $now - $ts;
        if ($diff < 0) $diff = 0;
        if ($diff < 3600) {
            $m = max(1, (int)($diff / 60));
            return $m . 'm ago';
        }
        if ($diff < 86400) return (int)($diff / 3600) . 'h ago';
        if ($diff < 30 * 86400) return (int)($diff / 86400) . 'd ago';
        return date('M j', $ts);
    }

    /** One feed item from a stored video row + its author profile. */
    public static function itemFromVideo(array $profile, array $video, int $index, bool $isFollowed): array {
        $v = is_array($video) ? $video : [];
        $cover = '';
        // Same resolution as pf_cover_src() in views/profiles/show.php
        // (small 240px variant first, then the full cover, then the
        // remote URL) — the view function is not loaded in this context.
        $path = (string)($v['cover_path'] ?? '');
        if ($path !== '') {
            $small = ThumbnailStore::smallVariantSrc($path);
            if ($small !== '') $cover = $small;
            else {
                $s = thumb_src($path);
                if ($s !== '') $cover = $s;
                elseif (str_starts_with($path, 'assets/')) $cover = '/' . $path;
            }
        }
        if ($cover === '') $cover = (string)($v['cover_url'] ?? '');
        $avatar = thumb_src((string)($profile['avatar_path'] ?? ''));
        if ($avatar === '' && ($profile['avatar_url'] ?? '') !== '') $avatar = (string)$profile['avatar_url'];
        $playUrls = [];
        if (!empty($v['play_urls']) && is_array($v['play_urls'])) {
            $playUrls = array_values(array_filter(array_map('strval', $v['play_urls'])));
        }
        return [
            'profile_id' => (int)$profile['id'],
            'video_index' => $index,
            'author_name' => (string)($profile['display_name'] !== '' ? $profile['display_name'] : '@' . $profile['username']),
            'author_username' => (string)$profile['username'],
            'author_avatar' => $avatar,
            'author_verified' => !empty($profile['verified']),
            'title' => (string)($v['title'] ?? ''),
            'cover' => $cover,
            'views' => ProfileService::fmtCount($v['views'] ?? null),
            'views_raw' => (int)($v['views'] ?? 0),
            'likes' => ProfileService::fmtCount($v['likes'] ?? null),
            'likes_raw' => (int)($v['likes'] ?? 0),
            'liked' => !empty($v['liked']),
            'comments' => ProfileService::fmtCount($v['comments'] ?? null),
            'comments_raw' => (int)($v['comments'] ?? 0),
            'saves' => ProfileService::fmtCount($v['saves'] ?? null),
            'saves_raw' => (int)($v['saves'] ?? 0),
            'saved' => !empty($v['saved']),
            'shares' => ProfileService::fmtCount($v['shares'] ?? null),
            'duration' => ProfileService::fmtTileDuration($v['duration_s'] ?? null),
            'duration_s' => $v['duration_s'] ?? null,
            'posted_ago' => self::postedAgo(isset($v['posted_at']) ? (string)$v['posted_at'] : null),
            'posted_date' => ProfileService::fmtPlayerDate(isset($v['posted_at']) ? (string)$v['posted_at'] : null),
            'region' => (string)($v['region'] ?? ''),
            'music' => (string)($v['music'] ?? ''),
            'music_cover' => (string)($v['music_cover'] ?? ''),
            'play_urls' => $playUrls,
            'local_path' => (string)($v['local_path'] ?? ''),
            'video_url' => (string)($v['video_url'] ?? ''),
            'video_id' => (string)($v['video_id'] ?? ''),
            // fix53 (2026-12-08): the video's TRUE dimensions, as
            // stored on the video row (actor width/height, or ffprobe
            // at download time). 0 = unknown — the JS then falls back
            // to cover/metadata, and refreshDims() fills these at
            // render time from the current profile rows.
            'video_width' => (int)($v['video_width'] ?? 0),
            'video_height' => (int)($v['video_height'] ?? 0),
            'is_followed' => $isFollowed,
            // Photo posts (spec §1.3) render in the same feed; the fetch
            // returns videos only, so real items are never photos — the
            // branch exists for the renderer + the test seed only.
            'is_photo' => !empty($v['is_photo']),
            'photo_count' => (int)($v['photo_count'] ?? 0),
            'photo_index' => (int)($v['photo_index'] ?? 1),
            'filter_label' => (string)($v['filter_label'] ?? ''),
            'ai_generated' => !empty($v['ai_generated']),
        ];
    }

    /**
     * The day's items for a feed kind ('home' | 'friends'). Reads the
     * stored feed_days row when today is already picked; otherwise
     * builds the pick (seeded shuffle) and stores it. Returns the
     * item list (up to DAILY_COUNT).
     */
    public static function feedItems(int $wsId, string $kind, ?string $day = null): array {
        $kind = $kind === 'friends' ? 'friends' : 'home';
        $day ??= date('Y-m-d');
        $pdo = Database::pdo();
        $st = $pdo->prepare(
            'SELECT payload FROM feed_days WHERE workspace_id=? AND day=? AND kind=?');
        $st->execute([$wsId, $day, $kind]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row && ($row['payload'] ?? '') !== '') {
            $items = json_decode((string)$row['payload'], true);
            if (is_array($items)) return self::refreshDims($wsId, self::refreshLocalPaths($wsId, self::refreshCounts($wsId, self::refreshAvatars($wsId, self::dedupeItems($items, false)))));
        }
        $items = self::buildDay($wsId, $kind, $day, '');
        $pdo->prepare(
            'INSERT INTO feed_days (workspace_id, day, kind, salt, payload) VALUES (?,?,?,?,?)
             ON CONFLICT(workspace_id, day, kind) DO UPDATE SET payload=excluded.payload')
            ->execute([$wsId, $day, $kind, '', json_encode($items)]);
        // instant (2026-12-07): the fresh build must go through the
        // same refresh — otherwise the FIRST visit after a regen shows
        // a silhouette for an avatar-less re-fetch (profile 19) while
        // the SECOND visit shows the photo (stored payload path).
        return self::refreshDims($wsId, self::refreshLocalPaths($wsId, self::refreshCounts($wsId, self::refreshAvatars($wsId, $items))));
    }

    /**
     * fix53 (2026-12-08) — fill MISSING video dimensions at render
     * time from the CURRENT profile rows (same pattern as
     * refreshAvatars / refreshCounts: the stored day payload bakes
     * the dims from build time, and rows fetched before fix53 carry
     * none). Fill empty only — an item that already carries dims is
     * never touched. Matched by video_id else the canonical video_url
     * (the same key dedupeItems uses); the freshest non-empty value
     * wins (allProfiles is id ASC, so the last write wins). Photo
     * posts carry no video file, so a photo item without stored dims
     * takes the dimensions of its stored cover file (the cover IS the
     * photo — the only case where cover dimensions are the content's
     * true aspect). A video item with no stored dims keeps none — the
     * JS falls back to cover/metadata, never to a cover-derived fake.
     */
    private static function refreshDims(int $wsId, array $items): array {
        $byKey = [];
        foreach (self::allProfiles($wsId) as $p) {
            $videos = is_array($p['videos'] ?? null) ? $p['videos'] : [];
            foreach ($videos as $v) {
                if (!is_array($v)) continue;
                $key = (string)($v['video_id'] ?? '');
                if ($key === '') $key = (string)($v['video_url'] ?? '');
                if ($key === '') continue;
                $w = (int)($v['video_width'] ?? 0);
                $h = (int)($v['video_height'] ?? 0);
                $cp = (string)($v['cover_path'] ?? '');
                if ($w > 0 && $h > 0) { $byKey[$key] = [$w, $h, $cp]; continue; }
                if (!isset($byKey[$key])) $byKey[$key] = [0, 0, $cp];
                elseif ($byKey[$key][2] === '' && $cp !== '') $byKey[$key][2] = $cp;
            }
        }
        if ($byKey === []) return $items;
        foreach ($items as &$it) {
            if (!is_array($it)) continue;
            if ((int)($it['video_width'] ?? 0) > 0 && (int)($it['video_height'] ?? 0) > 0) continue;
            $key = (string)($it['video_id'] ?? '');
            if ($key === '') $key = (string)($it['video_url'] ?? '');
            if ($key === '' || !isset($byKey[$key])) continue;
            [$w, $h, $coverPath] = $byKey[$key];
            if ($w > 0 && $h > 0) {
                $it['video_width'] = $w;
                $it['video_height'] = $h;
                continue;
            }
            if (!empty($it['is_photo']) && $coverPath !== '') {
                [$cw, $ch] = thumb_dims($coverPath);
                if ($cw && $ch) { $it['video_width'] = $cw; $it['video_height'] = $ch; }
            }
        }
        unset($it);
        return $items;
    }


    /**
     * fix54 (2026-12-08) — resolve each item's local_path from the
     * CURRENT profile videos JSON at render time (same pattern as
     * refreshAvatars/refreshCounts above). The stored day payload
     * bakes local_path from build time, so after a deploy wipes
     * storage/profile-videos/ the payload still names files that no
     * longer exist: the player then tries the stale path (404), then
     * every dead CDN candidate, then a ~20s on-demand download — the
     * user's "Loading video…" on every reel. And the reverse: a file
     * the warm-up downloaded AFTER the build never reached the feed
     * until the next regen. Resolved from the profile's own row
     * first, else the freshest same-username row carrying the SAME
     * video (video_id else video_url) — and kept ONLY when the file
     * is actually on disk. A stale path is cleared to '' so the
     * player goes straight to the download/prewarm path instead of
     * wasting round-trips on a 404 + dead CDN URLs.
     */
    public static function refreshLocalPaths(int $wsId, array $items): array {
        $byId = [];
        $byKey = [];
        foreach (self::allProfiles($wsId) as $p) {
            $pid = (int)$p['id'];
            $byId[$pid] = $p;
            $videos = is_array($p['videos'] ?? null) ? $p['videos'] : [];
            foreach ($videos as $v) {
                if (!is_array($v)) continue;
                $key = (string)($v['video_id'] ?? '');
                if ($key === '') $key = (string)($v['video_url'] ?? '');
                if ($key === '') continue;
                $local = (string)($v['local_path'] ?? '');
                // allProfiles is id ASC, so the last write is the freshest.
                if ($local !== '') $byKey[$key] = $local;
            }
        }
        if ($byId === []) return $items;
        foreach ($items as &$it) {
            if (!is_array($it)) continue;
            $pid = (int)($it['profile_id'] ?? 0);
            $idx = (int)($it['video_index'] ?? 0);
            $local = '';
            $p = $byId[$pid] ?? null;
            if ($p !== null) {
                $vs = is_array($p['videos'] ?? null) ? $p['videos'] : [];
                $local = (string)($vs[$idx]['local_path'] ?? '');
            }
            if ($local === '') {
                $key = (string)($it['video_id'] ?? '');
                if ($key === '') $key = (string)($it['video_url'] ?? '');
                if ($key !== '' && isset($byKey[$key])) $local = $byKey[$key];
            }
            if ($local !== '' && str_starts_with($local, '/storage/profile-videos/')) {
                $fname = substr($local, strlen('/storage/profile-videos/'));
                if (preg_match('#^[A-Za-z0-9._-]+$#', $fname) && is_file(APP_ROOT . '/storage/profile-videos/' . $fname)) {
                    $it['local_path'] = $local;
                    continue;
                }
            }
            $it['local_path'] = '';
        }
        unset($it);
        return $items;
    }

    /** cmpdec7 (P0-3): the stored day payload bakes the author avatar
        from build time — a later avatar upload (profiles 1 + 17, Dec
        7) left the Home/Friends rail a silhouette until the next
        regen. Refresh each item's avatar from its profile's CURRENT
        avatar at render time (a profile with no avatar keeps the
        stored value, never wiped to empty).
        instant (2026-12-07): a fresh fetch creates a NEW profile row
        for the same username with NO avatar (TikWM returns no avatar
        for vaultclips9 — profile 19, fetched after deploy #22, is
        avatar-less while profile 18 carries the avatar the user
        uploaded). Live Home showed 25/25 silhouettes even though the
        avatar exists on the older row. Fall back to the avatar of the
        LATEST profile with the SAME username (same account, same
        photo — never invented data). The profile's own avatar still
        wins when it has one. */
    private static function refreshAvatars(int $wsId, array $items): array {
        $avatars = [];
        $byUsername = [];
        $usernameById = [];
        foreach (self::allProfiles($wsId) as $p) {
            $pid = (int)$p['id'];
            $un = strtolower(trim((string)($p['username'] ?? '')));
            if ($un !== '') $usernameById[$pid] = $un;
            $a = thumb_src((string)($p['avatar_path'] ?? ''));
            if ($a === '' && ($p['avatar_url'] ?? '') !== '') $a = (string)$p['avatar_url'];
            if ($a === '') continue;
            $avatars[$pid] = $a;
            // allProfiles is id ASC, so the latest row wins.
            if ($un !== '') $byUsername[$un] = $a;
        }
        if ($avatars === []) return $items;
        foreach ($items as &$it) {
            if (!is_array($it)) continue;
            $pid = (int)($it['profile_id'] ?? 0);
            if (isset($avatars[$pid])) { $it['author_avatar'] = $avatars[$pid]; continue; }
            $un = strtolower(trim((string)($it['author_username'] ?? '')));
            if ($un === '') $un = $usernameById[$pid] ?? '';
            if ($un !== '' && isset($byUsername[$un])) $it['author_avatar'] = $byUsername[$un];
        }
        unset($it);
        return $items;
    }

    /**
     * fix38 (B) — fill EMPTY rail counts from the SAME video in
     * another fetch of the SAME account. The live Friends rail showed
     * heart "—", bookmark "0", share "Share" while Home showed real
     * numbers (24 / 54 / 57): the Friends item came from a stored
     * row whose video carries no engagement (an older/pre-enrichment
     * fetch), while the SAME video_id in a fresher same-username row
     * carries the real counts. Same pattern as refreshAvatars above
     * and ProfileService::backfillFromFreshest: EMPTY-ONLY (an item
     * whose count is already set is never touched), matched by
     * video_id else the canonical video_url (the same key
     * dedupeItems uses), never invented — a video with no sibling
     * row keeps its honest "—" / "0" / "Share" / "Add 1st". Only
     * POSITIVE sibling values fill (a sibling 0 is as empty as a
     * null here — the rail's zero rules in _item.php render 0 as
     * "0"/"Share"/"Add 1st" anyway). The freshest non-empty value
     * wins (allProfiles is id ASC, so the last write wins). Updates
     * BOTH the formatted string the rail renders and the _raw int
     * _item.php derives its zero rules from (likes_raw /
     * comments_raw / saves_raw); shares has no _raw on the item.
     */
    private static function refreshCounts(int $wsId, array $items): array {
        $byKey = [];
        foreach (self::allProfiles($wsId) as $p) {
            $videos = is_array($p['videos'] ?? null) ? $p['videos'] : [];
            foreach ($videos as $v) {
                if (!is_array($v)) continue;
                $key = (string)($v['video_id'] ?? '');
                if ($key === '') $key = (string)($v['video_url'] ?? '');
                if ($key === '') continue;
                foreach (['likes', 'comments', 'saves', 'shares'] as $f) {
                    $val = $v[$f] ?? null;
                    if ($val === null || $val === '' || (int)$val <= 0) continue;
                    $byKey[$key][$f] = (int)$val;
                }
            }
        }
        if ($byKey === []) return $items;
        foreach ($items as &$it) {
            if (!is_array($it)) continue;
            $key = (string)($it['video_id'] ?? '');
            if ($key === '') $key = (string)($it['video_url'] ?? '');
            if ($key === '' || !isset($byKey[$key])) continue;
            $fill = $byKey[$key];
            if ((string)($it['likes'] ?? '') === '—' && isset($fill['likes'])) {
                $it['likes'] = ProfileService::fmtCount($fill['likes']);
                $it['likes_raw'] = $fill['likes'];
            }
            if ((string)($it['comments'] ?? '') === '—' && isset($fill['comments'])) {
                $it['comments'] = ProfileService::fmtCount($fill['comments']);
                $it['comments_raw'] = $fill['comments'];
            }
            if ((string)($it['saves'] ?? '') === '—' && isset($fill['saves'])) {
                $it['saves'] = ProfileService::fmtCount($fill['saves']);
                $it['saves_raw'] = $fill['saves'];
            }
            if (in_array((string)($it['shares'] ?? ''), ['', '—', '0'], true) && isset($fill['shares'])) {
                $it['shares'] = ProfileService::fmtCount($fill['shares']);
            }
        }
        unset($it);
        return $items;
    }

    /** Re-pick today's feed with a fresh salt (Admin "Regenerate"). */
    public static function regenerateDay(int $wsId, string $kind, ?string $day = null): array {
        $kind = $kind === 'friends' ? 'friends' : 'home';
        $day ??= date('Y-m-d');
        $salt = bin2hex(random_bytes(4));
        $items = self::buildDay($wsId, $kind, $day, $salt);
        Database::pdo()->prepare(
            'INSERT INTO feed_days (workspace_id, day, kind, salt, payload) VALUES (?,?,?,?,?)
             ON CONFLICT(workspace_id, day, kind) DO UPDATE SET salt=excluded.salt, payload=excluded.payload')
            ->execute([$wsId, $day, $kind, $salt, json_encode($items)]);
        return $items;
    }

    /** Today's stored pick, if any (for the Admin page preview counts). */
    public static function dayInfo(int $wsId, string $kind, ?string $day = null): array {
        $kind = $kind === 'friends' ? 'friends' : 'home';
        $day ??= date('Y-m-d');
        $st = Database::pdo()->prepare(
            'SELECT salt, payload, created_at FROM feed_days WHERE workspace_id=? AND day=? AND kind=?');
        $st->execute([$wsId, $day, $kind]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return ['count' => 0, 'salt' => '', 'created_at' => ''];
        $items = json_decode((string)($row['payload'] ?? ''), true);
        return [
            'count' => is_array($items) ? count($items) : 0,
            'salt' => (string)($row['salt'] ?? ''),
            'created_at' => (string)($row['created_at'] ?? ''),
        ];
    }

    /**
     * Build one day's pick. fix36: the day's 25 is picked ONCE by
     * PoolService::dailyPicks (one video per pool account, one seeded
     * shuffle, no repeats) and SHARED by both feeds — Home takes the
     * first 15 of the shared pick, Friends the next 10. The per-kind
     * profile settings filter the shared pick BEFORE slicing, so an
     * excluded profile never occupies a slot in that feed.
     * fix38: NO BACKFILL — the legacy pool (own videos for Home, all
     * profiles for Friends) is removed outright. The user's
     * instruction (2026-12-08 11:12 PKT): his own videos show ONLY
     * in his Profile, NEVER on Home/Friends. A short pool therefore
     * means a SHORT feed (Home takes the first 15 of the shared
     * pick, Friends the next 10 — so Friends stays empty until 16+
     * pool accounts are fetched), never padded with own videos.
     * The pool's single seeded shuffle IS the day's order: buildDay
     * must NOT re-shuffle, or Home/Friends would split the 25
     * differently.
     */
    public static function buildDay(int $wsId, string $kind, string $day, string $salt): array {
        $kind = $kind === 'friends' ? 'friends' : 'home';
        $settings = self::profileSettings($wsId);
        $filtered = [];
        foreach (PoolService::dailyPicks($wsId, $day, $salt) as $pick) {
            if (!is_array($pick)) continue;
            $pid = (int)($pick['profile_id'] ?? 0);
            // No saved row yet = suggested (matches the Admin page
            // default and the Follow/Not-interested helpers).
            $s = $settings[$pid] ?? ['include_home' => true, 'include_friends' => true, 'friends_status' => 'suggested'];
            if ($kind === 'home' && !$s['include_home']) continue;
            if ($kind === 'friends' && !$s['include_friends']) continue;
            $pick['is_followed'] = $kind === 'friends'
                && ($s['friends_status'] === 'followed'
                    || strcasecmp((string)($pick['author_username'] ?? ''), 'vaultclips9') === 0);
            $filtered[] = $pick;
        }
        // This feed's slice of the SHARED pick: Home = first 15,
        // Friends = next 10. A short pick slices short (fix38: no
        // backfill fills it — the feed is honest about the pool).
        $take = $kind === 'home'
            ? array_slice($filtered, 0, PoolService::HOME_COUNT)
            : array_slice($filtered, PoolService::HOME_COUNT, PoolService::FRIENDS_COUNT);
        // fix26 (P2) safety net: same video in several same-username
        // fetches — dedupe by video_id, keeping the freshest.
        return self::dedupeItems($take, true);
    }

    /**
     * fix26 (P2): dedupe feed items by video_id (keep the freshest).
     * The same TikTok video can sit in several same-username profile
     * fetches (profiles 18/19/21 all hold the same 25 videos) and a
     * stored day payload can carry the same video twice — the live
     * browser saw "Some love stories feel like magic" three times in
     * Home. Key = video_id, else the canonical video_url. Items with
     * neither key are kept (nothing to dedupe on). $keepLast=true
     * (buildDay: pool is oldest-first, so the last occurrence is the
     * freshest fetch); false keeps the first occurrence (stored
     * payload: preserves the visible feed order).
     */
    public static function dedupeItems(array $items, bool $keepLast): array {
        $seen = [];
        $out = [];
        $order = $keepLast ? array_reverse($items, true) : $items;
        foreach ($order as $k => $it) {
            if (!is_array($it)) continue;
            $key = (string)($it['video_id'] ?? '');
            if ($key === '') $key = (string)($it['video_url'] ?? '');
            if ($key === '') { $out[$k] = $it; continue; }
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            $out[$k] = $it;
        }
        ksort($out);
        return array_values($out);
    }
}
