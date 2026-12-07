<?php
declare(strict_types=1);
// Step 9 (Home / Friends) — daily feed builder.
//
// The feeds are built ONLY from the system's own fetched profile videos
// (the profiles table, videos JSON) — never invented creators, never a
// live TikTok feed. Each day, 25 reels are picked per feed by a seeded
// shuffle (seed = day + kind + salt), so the same day shows the same
// reels and Home and Friends get DIFFERENT reels; the Admin Panel can
// re-shuffle (new salt) and can include/exclude profiles per feed.
//   Home pool: the user's own profile (vaultclips9) — his own videos,
//     shuffled. Falls back to all profiles when there is no own profile.
//   Friends pool: every included fetched profile (vaultclips9, Farhan,
//     Syed, Fadi live) — the followed accounts' videos, shuffled.
//     A profile marked "suggested" in the Admin Panel renders the red +
//     badge + the "Not interested" / "Follow" row (spec §2.2); a profile
//     marked "followed" renders no + badge and no Follow row.
// The selection for a day is stored in feed_days (one row per
// workspace/day/kind) and reused all day; it is never re-picked per
// load. Videos carry the same fields the profile player uses
// (play_urls, local_path, video_url, cover, counts, music, region) so
// the feed player reuses the on-demand download route.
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

    /** The user's own profile: vaultclips9 first, else the first profile. */
    public static function ownProfile(int $wsId): ?array {
        $all = self::allProfiles($wsId);
        if ($all === []) return null;
        foreach ($all as $p) {
            if (strcasecmp((string)($p['username'] ?? ''), 'vaultclips9') === 0) return $p;
        }
        return $all[0];
    }

    /** s9corr: the FRESHEST own profile — the LAST vaultclips9 row
        (highest id). Home must show the newest fetch, not the oldest:
        profile 1 was fetched Dec 6 pre-p9corr (no play_urls, no
        engagement), while profiles 8/14 carry 25/25 real CDN play
        URLs. ownProfile() is untouched — the nav Profile link + the
        Friends/Inbox own avatar keep profile 1 (user-corrected). */
    public static function freshestOwnProfile(int $wsId): ?array {
        $own = null;
        foreach (self::allProfiles($wsId) as $p) {
            if (strcasecmp((string)($p['username'] ?? ''), 'vaultclips9') === 0) $own = $p;
        }
        return $own;
    }

    /** s9corr: ANY vaultclips9 profile counts as "own" — a re-fetch
        must not show a + badge or a Follow row in Friends. */
    public static function isOwnProfile(array $p): bool {
        return strcasecmp((string)($p['username'] ?? ''), 'vaultclips9') === 0;
    }

    /** s9corr: drop today's stored picks (both kinds) so the next
        feed view rebuilds from the freshest videos. Called on profile
        generate only (the route — never inside createFromReview, so
        Step 10's lazy board creation does not reshuffle the feed). */
    public static function invalidateToday(int $wsId): void {
        Database::pdo()->prepare(
            'DELETE FROM feed_days WHERE workspace_id=? AND day=?')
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
            if (is_array($items)) return self::refreshAvatars($wsId, self::dedupeItems($items, false));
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
        return self::refreshAvatars($wsId, $items);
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
     * Build one day's pick. Pool: Home = own profile's videos (or all
     * profiles when there is no own profile); Friends = every included
     * profile's videos. Seeded shuffle (mt_srand on crc32 of
     * day|kind|salt) so the pick is stable for the day and differs
     * between the two feeds.
     */
    public static function buildDay(int $wsId, string $kind, string $day, string $salt): array {
        $kind = $kind === 'friends' ? 'friends' : 'home';
        $settings = self::profileSettings($wsId);
        $profiles = self::allProfiles($wsId);
        $pool = [];
        // s9corr: Home pools the FRESHEST own fetch (not the oldest);
        // ownProfile() stays the nav/avatar profile (profile 1).
        $own = self::freshestOwnProfile($wsId);
        foreach ($profiles as $p) {
            $pid = (int)$p['id'];
            // No saved row yet = suggested (matches the Admin page
            // default and the Follow/Not-interested helpers): the
            // creator shows the red + badge + the Follow row until
            // the user follows them (or the Admin marks them followed).
            $s = $settings[$pid] ?? ['include_home' => true, 'include_friends' => true, 'friends_status' => 'suggested'];
            if ($kind === 'home') {
                // Home is the user's own videos; other profiles only
                // when there is no own profile at all.
                if ($own !== null && $pid !== (int)$own['id']) continue;
                if (!$s['include_home']) continue;
                $followed = false; // For You: creators are unfollowed (rail + badge).
            } else {
                if (!$s['include_friends']) continue;
                $followed = $s['friends_status'] === 'followed'
                    || self::isOwnProfile($p); // own videos: no + badge (any re-fetch).
            }
            $videos = is_array($p['videos'] ?? null) ? $p['videos'] : [];
            foreach ($videos as $i => $v) {
                if (!is_array($v)) continue;
                $pool[] = self::itemFromVideo($p, $v, (int)$i, $followed);
            }
        }
        // fix26 (P2): same video in several same-username fetches —
        // dedupe by video_id, keeping the freshest (pool is
        // oldest-first, so keepLast=true).
        $pool = self::dedupeItems($pool, true);
        mt_srand(crc32($day . '|' . $kind . '|' . $salt));
        shuffle($pool);
        mt_srand(); // restore non-deterministic seeding for the rest of the request
        return array_slice($pool, 0, self::DAILY_COUNT);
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
