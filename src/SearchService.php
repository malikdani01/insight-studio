<?php
declare(strict_types=1);
// fix33 (2026-12-08): real search — the four search buttons were DEAD
// (plain <button type="button"> with no handler since Step 9; live
// verified on deploy #30: three taps on /home, nothing happened).
// This service searches ONLY the workspace's real fetched data:
// profiles (by display name / username) and their real fetched videos
// (by title). It NEVER invents results: a query with no match returns
// empty lists, and the empty-query state shows the real fetched
// profile pool (the same pool the Inbox Find sheet lists) as
// suggestions — never trending/random/fake suggestions.
final class SearchService {
    public const MAX_PROFILES = 10;
    public const MAX_VIDEOS = 20;
    public const MAX_SUGGESTIONS = 10;

    /** Normalize a query for matching: trim, strip a leading @, lowercase. */
    public static function normalize(string $q): string {
        $q = trim($q);
        if (str_starts_with($q, '@')) $q = substr($q, 1);
        $q = trim($q);
        if ($q === '') return '';
        return function_exists('mb_strtolower') ? mb_strtolower($q, 'UTF-8') : strtolower($q);
    }

    /** Case-insensitive substring match (multibyte-aware when available). */
    private static function matches(string $haystack, string $needle): bool {
        if ($needle === '') return false;
        if (function_exists('mb_stripos')) return mb_stripos($haystack, $needle, 0, 'UTF-8') !== false;
        return stripos($haystack, $needle) !== false;
    }

    /** Avatar src for a profile row: local file first, remote URL second (same as /inbox). */
    public static function avatarSrc(array $p): string {
        $a = thumb_src((string)($p['avatar_path'] ?? ''));
        if ($a === '' && ($p['avatar_url'] ?? '') !== '') $a = (string)$p['avatar_url'];
        return $a;
    }

    /** Cover src for a video row: 240px variant, then full cover, then remote URL (same as the profile grid). */
    public static function coverSrc(array $v): string {
        $path = (string)($v['cover_path'] ?? '');
        if ($path !== '') {
            $small = ThumbnailStore::smallVariantSrc($path);
            if ($small !== '') return $small;
            $s = thumb_src($path);
            if ($s !== '') return $s;
            if (str_starts_with($path, 'assets/')) return '/' . $path;
        }
        return (string)($v['cover_url'] ?? '');
    }

    /**
     * Search the workspace's real fetched profiles + videos.
     * Returns ['profiles' => [...], 'videos' => [...]]; both lists are
     * empty when nothing matches (the view renders the honest empty
     * state). An empty query returns empty lists — the caller shows
     * suggestions() instead.
     * Profiles are deduped by username, keeping the FIRST (oldest) row
     * — the same convention as the Inbox Find sheet, and the app's
     * own-profile convention (profile 1 is canonical for vaultclips9).
     */
    public static function search(int $wsId, string $q): array {
        $needle = self::normalize($q);
        $out = ['profiles' => [], 'videos' => []];
        if ($needle === '') return $out;
        $seen = [];
        // fix35 (2026-12-08): video dedupe. A re-fetch stores the
        // SAME video under every profile row for that username, so
        // without this the same video is emitted once per row — live
        // on deploy #31, "EVERY" returned the same two Vault Clips
        // videos 9 times. A video is a duplicate if its video_id was
        // already emitted OR its (username, title) was already
        // emitted — either hit catches the mixed case (one row carries
        // the id, another row the same title without it). First row
        // wins, the same convention as the profile dedupe above.
        $seenVideos = [];
        foreach (FeedService::allProfiles($wsId) as $p) {
            $unameKey = strtolower((string)($p['username'] ?? ''));
            // Duplicate username (a re-fetch): its videos still belong
            // to the same person, so they are searchable under their
            // own profile row; only the profile ROW is skipped.
            $isDup = $unameKey !== '' && isset($seen[$unameKey]);
            if ($unameKey !== '') $seen[$unameKey] = true;
            if (!$isDup && count($out['profiles']) < self::MAX_PROFILES) {
                $name = (string)($p['display_name'] ?? '');
                $uname = (string)($p['username'] ?? '');
                if (self::matches($name, $needle) || self::matches($uname, $needle)) {
                    $out['profiles'][] = self::profileRow($p);
                }
            }
            // Videos: searched on every profile row (including a
            // re-fetch's own videos — they are real fetched videos).
            if (count($out['videos']) >= self::MAX_VIDEOS) continue;
            $videos = ProfileService::decodeVideos($p);
            foreach ($videos as $idx => $v) {
                if (!is_array($v)) continue;
                if (count($out['videos']) >= self::MAX_VIDEOS) break;
                $title = (string)($v['title'] ?? '');
                if ($title === '' || !self::matches($title, $needle)) continue;
                $vid = (string)($v['video_id'] ?? '');
                $idKey = $vid !== '' ? 'id:' . $vid : null;
                $titleKey = 'title:' . $unameKey . '|' . self::normalize($title);
                // fix35: record BOTH keys even for a skipped video —
                // a video skipped by title may still carry an id that
                // a later row reuses under a different title; if the
                // id is not recorded here, that later video escapes
                // the dedupe (proven by the suite: the re-fetch sea
                // video shares its id with the repost-titled video).
                $alreadySeen = ($idKey !== null && isset($seenVideos[$idKey])) || isset($seenVideos[$titleKey]);
                if ($idKey !== null) $seenVideos[$idKey] = true;
                $seenVideos[$titleKey] = true;
                if ($alreadySeen) continue;
                $out['videos'][] = self::videoRow($p, (int)$idx, $v);
            }
        }
        return $out;
    }

    /**
     * Empty-query suggestions: the workspace's real fetched-profile
     * pool, deduped by username (first row wins, as in the Inbox Find
     * sheet), capped at MAX_SUGGESTIONS. Never invented.
     */
    public static function suggestions(int $wsId): array {
        $out = [];
        $seen = [];
        foreach (FeedService::allProfiles($wsId) as $p) {
            if (count($out) >= self::MAX_SUGGESTIONS) break;
            $unameKey = strtolower((string)($p['username'] ?? ''));
            if ($unameKey !== '' && isset($seen[$unameKey])) continue;
            if ($unameKey !== '') $seen[$unameKey] = true;
            $out[] = self::profileRow($p);
        }
        return $out;
    }

    private static function profileRow(array $p): array {
        return [
            'id' => (int)$p['id'],
            'username' => (string)($p['username'] ?? ''),
            'display_name' => (string)($p['display_name'] ?? ''),
            'followers' => ProfileService::fmtCount($p['followers'] ?? null),
            'following' => ProfileService::fmtCount($p['following'] ?? null),
            'likes' => ProfileService::fmtCount($p['likes'] ?? null),
            'avatar' => self::avatarSrc($p),
        ];
    }

    private static function videoRow(array $p, int $idx, array $v): array {
        return [
            'profile_id' => (int)$p['id'],
            'profile_username' => (string)($p['username'] ?? ''),
            'profile_name' => (string)(($p['display_name'] ?? '') !== '' ? $p['display_name'] : '@' . ($p['username'] ?? '')),
            'profile_avatar' => self::avatarSrc($p),
            'index' => $idx,
            'title' => (string)($v['title'] ?? ''),
            'cover' => self::coverSrc($v),
            'views' => ProfileService::fmtCount($v['views'] ?? null),
            'likes' => ProfileService::fmtCount($v['likes'] ?? null),
            'comments' => ProfileService::fmtCount($v['comments'] ?? null),
            'shares' => ProfileService::fmtCount($v['shares'] ?? null),
            'duration_s' => $v['duration_s'] ?? null,
            'posted_at' => (string)($v['posted_at'] ?? ''),
        ];
    }
}
