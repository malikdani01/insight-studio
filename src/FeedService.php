<?php
declare(strict_types=1);
// Step 9 (Home / Friends) — weekly Home set builder (fix67).
//
// The feeds are built ONLY from the system's own fetched profile videos
// (the profiles table, videos JSON) — never invented creators, never a
// live TikTok feed.
//   fix67 (2026-12-09): Home shows EXACTLY 10 reels — one video from
//     each of 10 pool accounts, a STORED weekly set (feed_home_sets)
//     replaced once a week (7 days) with a NEW set from OTHER
//     accounts (accounts not used the previous week first). The set
//     is NOT re-picked per page load or per fetch. Friends shows the
//     SAME 10 videos as Home (same set, same order) — there is no
//     separate Friends set. The set's ORDER shuffles on EVERY profile
//     fetch (shuffleHomeFeedOrder); the set itself only changes
//     weekly. The profile's latest 10 stay in REAL order (never
//     shuffled) — that is fix66's domain, not this file's.
//   fix36 (2026-12-08): the day's 25 reels were picked ONCE by
//     PoolService::dailyPicks and shared by both feeds (Home 15 +
//     Friends 10) — SUPERSEDED by the weekly set above. dailyPicks
//     still exists (pool rotation engine, still tested) but no feed
//     build calls it anymore.
//   fix38 (2026-12-08): the legacy backfill is GONE — the user's
//     instruction (11:12 PKT): his own videos show ONLY in his
//     Profile, NEVER on Home/Friends. A short pool means a SHORT set
//     (honest), never own videos. The set is stored in feed_home_sets
//     and reused all week; the day's feed is stored in feed_days
//     (one row per workspace/day/kind) and reused all day. Videos
//     carry the same fields the profile player uses (play_urls,
//     local_path, video_url, cover, counts, music, region) so the
//     feed player reuses the on-demand download route.
final class FeedService {
    public const DAILY_COUNT = 25; // legacy: the old daily 25-video pick (fix36); superseded by the weekly Home set below.
    /** fix67: the Home feed is exactly this many reels, one per pool account. */
    public const HOME_SET_COUNT = 15; // fix270 daily bundle
    /** fix67: the Home set is replaced with a new set every this many days. */
    public const HOME_SET_DAYS = 1; // fix270 daily
    /** fix139: per-request cache — Home/Friends/Profile/Inbox har
        request mein allProfiles 6+ dafa call karte thay (feedItems
        refreshAvatars/Counts/LocalPaths/Dims + ownProfile + warmup),
        har dafa saare profiles SELECT + videos JSON decode. Live
        TTFB Home 4.5s/Friends 5s isi wajah se tha. Cache sirf web
        GET request ke andar (index.php request token set karta hai);
        CLI/tests/workers/POST hamesha fresh parhte hain, taake
        likhne ke baad purana data kabhi na mile. */
    private static array $allCache = [];
    /** fix239 test seam: ensureAlwaysReady queue bana sakta hai, lekin
        PHP suite real pool worker spawn na kare. */
    public static bool $readySpawnDisabled = false;
    /** fix257: topUp heal ne set badla ho to ensureAlwaysReady backup
        request kare (persisted set + playable files backup mein jayen). */
    private static bool $lastHealChanged = false;
    /** fix354: resolved own profile per workspace (id+username) —
        own ab sirf vaultclips9 nahi: pencil se jo profile fetch/
        generate ho wahi own/main hai, Home par uski videos kabhi
        nahi, Profile nav wahi kholta hai. */
    private static array $ownCache = [];
    public static function clearAllProfilesCache(): void { self::$allCache = []; self::$ownCache = []; }

    /** Pool/daily account usernames (lowercase set) — ye Home ke
        hain, own profile kabhi nahi (jab tak user khud fetch karke
        own mark na kare). */
    public static function poolUsernameSet(int $wsId): array {
        $set = [];
        foreach (PoolService::ACCOUNTS as [$u]) $set[strtolower((string)$u)] = true;
        try {
            $st = Database::pdo()->prepare('SELECT username FROM feed_pool WHERE workspace_id=?');
            $st->execute([$wsId]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $u) $set[strtolower(trim((string)$u))] = true;
        } catch (Throwable) {}
        return $set;
    }

    private static function ownSettingId(int $wsId): int {
        try { return (int)Settings::get('own_profile_id_' . $wsId, '0'); }
        catch (Throwable) { return 0; }
    }

    /** fix354: fetched/generated profile ko is workspace ki own/
        main profile mark karo (per-workspace setting) + Home se
        bahar (include_home/friends false) taake heal/picker uski
        videos Home set mein kabhi na dalein. */
    public static function markOwnProfile(int $wsId, int $profileId): void {
        if ($wsId <= 0 || $profileId <= 0) return;
        try { Settings::set('own_profile_id_' . $wsId, (string)$profileId); } catch (Throwable) {}
        try { self::saveProfileSettings($wsId, $profileId, false, false, 'followed'); } catch (Throwable) {}
        unset(self::$ownCache[$wsId]);
        self::clearAllProfilesCache();
    }

    /** fix354: ye username/profile is workspace ki own hai? */
    public static function isOwnUsername(int $wsId, string $username, int $profileId = 0): bool {
        $u = strtolower(trim($username));
        if ($u === 'vaultclips9') return true;
        $own = self::ownProfile($wsId);
        if ($own === null) return false;
        if ($profileId > 0 && (int)($own['id'] ?? 0) === $profileId) return true;
        return $u !== '' && $u === strtolower(trim((string)($own['username'] ?? '')));
    }

    /** fix254: read-path cache/heal writes best-effort hain —
        asal logic Database::bestEffortWrite mein hai (PoolService
        seed bhi wahi use karta hai). Lock ho to videos in-memory
        serve, fatal/hang kabhi nahi. */
    private static function setBusyTimeout(int $ms): int {
        return Database::setBusyTimeout($ms);
    }

    private static function bestEffortWrite(callable $fn, string $label): bool {
        return Database::bestEffortWrite($fn, $label);
    }

    /** All profiles in this workspace, videos decoded, oldest first. */
    public static function allProfiles(int $wsId): array {
        $token = $GLOBALS['__is_req_token'] ?? null;
        $cacheable = is_string($token) && $token !== ''
            && (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET');
        $ck = $token . '|' . $wsId;
        if ($cacheable && isset(self::$allCache[$ck])) return self::$allCache[$ck];
        $st = Database::pdo()->prepare(
            'SELECT * FROM profiles WHERE workspace_id=? ORDER BY id ASC');
        $st->execute([$wsId]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['videos'] = ProfileService::decodeVideos($r);
        }
        unset($r);
        if ($cacheable) self::$allCache = [$ck => $rows];
        return $rows;
    }

    /** The user's own profile (fix354): pencil se fetch/generate
        ki hui profile hi own/main hai — per-workspace setting
        (markOwnProfile) pehle, phir Admin main select, phir newest
        vaultclips9, phir newest NON-pool profile (live heal: fix354
        se pehle fetch hui profile, maslan moviesworld027, setting
        ke baghair bhi own pehchani jaye), warna pehli profile.
        Pehle sirf vaultclips9 own tha: naya username fetch karne
        par Profile page khaali/fetch-form aur uski videos Home
        heal candidates ban jati theen. */
    public static function ownProfile(int $wsId): ?array {
        $all = self::allProfiles($wsId);
        if ($all === []) return null;
        // Cache sirf tab jab profile rows wahi hon (count+newest id) —
        // isi process mein naya profile insert ho to stale own nahi.
        $sig = count($all) . ':' . (int)$all[count($all) - 1]['id'];
        if ((self::$ownCache[$wsId]['sig'] ?? '') === $sig) return self::$ownCache[$wsId]['own'];
        $byId = [];
        foreach ($all as $p) $byId[(int)$p['id']] = $p;
        $own = null;
        $settingId = self::ownSettingId($wsId);
        if ($settingId > 0 && isset($byId[$settingId])) $own = $byId[$settingId];
        if ($own === null && class_exists('AdminControl')) {
            $mainId = (int)AdminControl::text('main_profile_id');
            if ($mainId > 0 && isset($byId[$mainId])) $own = $byId[$mainId];
        }
        if ($own === null) {
            foreach ($all as $p) {
                if (strcasecmp((string)($p['username'] ?? ''), 'vaultclips9') === 0) $own = $p;
            }
        }
        if ($own === null) {
            $pool = self::poolUsernameSet($wsId);
            foreach (array_reverse($all) as $p) {
                $u = strtolower(trim((string)($p['username'] ?? '')));
                if ($u !== '' && !isset($pool[$u])) { $own = $p; break; }
            }
        }
        $own ??= $all[0];
        self::$ownCache[$wsId] = ['sig' => $sig, 'own' => $own];
        return $own;
    }

    /** fix252: Profile nav redirect root. Nav ka Profile href render
        time par bake hota tha: workspace mein us waqt profile row na
        ho (new key / restored workspace / pool-only) to href
        /boards/new?tab=profile ban jata tha aur cached Home copy se
        tap seedha Studio Panel fetch form par le jata tha — jabke
        fetched own profile doosre workspace mein maujood thi.
        Ab nav hamesha /profile resolver par jata hai aur ye function
        tap-time par own profile resolve karta hai: current workspace
        ki vaultclips9 (ya Admin main) row, warna kisi doosre
        workspace ki newest vaultclips9 row clone karke (videos +
        saari analytics blobs same — re-fetch kabhi nahi, corrected
        data waisa hi). Own kahin bhi na ho to null (fetch form sirf
        tab, jab waqai koi fetched profile hai hi nahi). */
    public static function ensureOwnProfile(int $wsId, int $userId = 0): ?array {
        try {
            // Cheap existence check pehle (ensureAlwaysReady har
            // Home/Friends/Inbox request par bulata hai — profiles
            // decode wala heavy path sirf missing ho tab).
            $pdo0 = Database::pdo();
            // fix354: pencil-fetched own profile (setting) pehle.
            $settingId = self::ownSettingId($wsId);
            if ($settingId > 0) {
                $st = $pdo0->prepare('SELECT id FROM profiles WHERE workspace_id=? AND id=? LIMIT 1');
                $st->execute([$wsId, $settingId]);
                if ((int)($st->fetchColumn() ?: 0) > 0) return ['id' => $settingId];
            }
            if (class_exists('AdminControl')) {
                $mainId = (int)AdminControl::text('main_profile_id');
                if ($mainId > 0) {
                    $st = $pdo0->prepare('SELECT id FROM profiles WHERE workspace_id=? AND id=? LIMIT 1');
                    $st->execute([$wsId, $mainId]);
                    if ((int)($st->fetchColumn() ?: 0) > 0) return ['id' => $mainId];
                }
            }
            $st = $pdo0->prepare(
                "SELECT id FROM profiles WHERE workspace_id=?
                 AND LOWER(username)='vaultclips9' ORDER BY id DESC LIMIT 1");
            $st->execute([$wsId]);
            $ownId = (int)($st->fetchColumn() ?: 0);
            if ($ownId > 0) return ['id' => $ownId];
            // fix354 live heal: vaultclips9 replace ho chuki ho aur
            // nayi fetched profile (non-pool, newest) maujood ho to
            // wahi own hai — usay mark karke Profile wahi khole,
            // fetch form nahi.
            $pool = self::poolUsernameSet($wsId);
            $st = $pdo0->prepare('SELECT id, username FROM profiles WHERE workspace_id=? ORDER BY id DESC');
            $st->execute([$wsId]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $u = strtolower(trim((string)($r['username'] ?? '')));
                if ($u !== '' && !isset($pool[$u])) {
                    self::markOwnProfile($wsId, (int)$r['id']);
                    return ['id' => (int)$r['id']];
                }
            }
            $own = null;
            // Doosre workspaces mein newest vaultclips9 row dhoondo.
            $pdo = Database::pdo();
            $st = $pdo->prepare(
                "SELECT * FROM profiles WHERE workspace_id<>?
                 AND LOWER(username)='vaultclips9' ORDER BY id DESC LIMIT 1");
            $st->execute([$wsId]);
            $src = $st->fetch(PDO::FETCH_ASSOC);
            if (!is_array($src)) return null;
            $uid = self::readyUserId($wsId, $userId);
            if ($uid <= 0) return null;
            $cols = [];
            foreach ($pdo->query('PRAGMA table_info(profiles)')->fetchAll(PDO::FETCH_ASSOC) as $c) {
                if (($c['name'] ?? '') !== 'id') $cols[] = (string)$c['name'];
            }
            if ($cols === []) return null;
            $vals = [];
            foreach ($cols as $c) {
                $vals[] = $c === 'workspace_id' ? $wsId
                    : ($c === 'user_id' ? $uid : ($src[$c] ?? null));
            }
            $pdo->prepare('INSERT INTO profiles (' . implode(',', $cols) . ') VALUES ('
                . implode(',', array_fill(0, count($cols), '?')) . ')')->execute($vals);
            self::clearAllProfilesCache();
            try { Backup::requestBackup(); } catch (Throwable) {}
            foreach (self::allProfiles($wsId) as $p) {
                if (strcasecmp((string)($p['username'] ?? ''), 'vaultclips9') === 0) $own = $p;
            }
            return $own;
        } catch (Throwable $e) {
            error_log('fix252 ensureOwnProfile failed: ' . $e->getMessage());
            return null;
        }
    }

    /** s9corr: drop the stored picks for $day (both kinds) so the
        next feed view rebuilds from the freshest videos. Called on
        profile generate only (the route — never inside
        createFromReview, so Step 10's lazy board creation does not
        reshuffle the feed). fix36: the shared pool pick
        (feed_pool_days) is cleared too, so the next build re-picks
        from the pool. fix67: the WEEKLY HOME SET is NOT cleared here
        — the set survives invalidations (only its ORDER changes, via
        shuffleHomeFeedOrder); the day rows rebuild from the set. */
    public static function invalidateToday(int $wsId, ?string $day = null): void {
        $day ??= date('Y-m-d');
        Database::pdo()->prepare(
            'DELETE FROM feed_days WHERE workspace_id=? AND day=?')
            ->execute([$wsId, $day]);
        Database::pdo()->prepare(
            'DELETE FROM feed_pool_days WHERE workspace_id=? AND day=?')
            ->execute([$wsId, $day]);
    }


    // ---------- fix239: Home / Friends / Inbox always ready ----------
    //
    // User rule (2026-12-16): key gum/new key/new profile/deploy jo bhi
    // ho, Home ke 10 videos, Friends ke wahi 10 aur Inbox hamesha ready
    // rahen. Pehle ye teeno sirf current workspace ke pool profiles par
    // depend karte thay: fresh/restored workspace mein sirf own profile
    // fetch hota tha, pool profiles na hon to Home empty, aur empty day
    // payload cache ho kar us din dobara build bhi nahi hota tha.
    // ensureAlwaysReady() har Home/Friends/Inbox route + boot warm-up
    // par chalta hai aur isi order mein heal karta hai:
    //   1. dusre workspace ka canonical pool/Home set/Inbox inherit
    //      (profiles clone + ids remap; own analytics/profile kabhi
    //      copy nahi hota, sirf pool ready content),
    //   2. current workspace ka purana full Home set reactivate,
    //   3. phir bhi pool profiles 10 se kam hon to sirf utne missing
    //      pool accounts auto-fetch queue (poore 29 nahi, Apify cap
    //      protect karne ke liye), worker background mein.
    // Inbox existing ho to kabhi regenerate nahi hota; sirf empty ho
    // to canonical clone, warna deterministic seed.

    private static function readyUserId(int $wsId, int $userId): int {
        if ($userId > 0) return $userId;
        try {
            $st = Database::pdo()->prepare(
                "SELECT user_id FROM workspace_members WHERE workspace_id=?
                 ORDER BY CASE role WHEN 'owner' THEN 0 WHEN 'admin' THEN 1 WHEN 'editor' THEN 2 ELSE 3 END, id ASC LIMIT 1");
            $st->execute([$wsId]);
            return (int)($st->fetchColumn() ?: 0);
        } catch (Throwable) { return 0; }
    }

    private static function profileHasRealVideo(array $profile): bool {
        $videos = $profile['videos'] ?? null;
        if (is_string($videos)) $videos = json_decode($videos, true);
        foreach (is_array($videos) ? $videos : [] as $v) {
            if (is_array($v) && PoolService::videoKey($v) !== '') return true;
        }
        return false;
    }

    /** Freshest profile with a real video per active pool username. */
    private static function readyPoolProfileMap(int $wsId): array {
        $active = [];
        try {
            $st = Database::pdo()->prepare(
                "SELECT username FROM feed_pool WHERE workspace_id=? AND status='active' ORDER BY id ASC");
            $st->execute([$wsId]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $u) $active[strtolower((string)$u)] = true;
        } catch (Throwable) {}
        if ($active === []) {
            foreach (PoolService::ACCOUNTS as [$u]) $active[strtolower($u)] = true;
        }
        $map = [];
        foreach (self::allProfiles($wsId) as $p) {
            $u = strtolower(trim((string)($p['username'] ?? '')));
            if ($u === '' || !isset($active[$u]) || !self::profileHasRealVideo($p)) continue;
            $map[$u] = $p; // allProfiles id ASC: freshest wins
        }
        return $map;
    }

    private static function readyPayloadItems(string $payload, int $wsId = 0): array {
        $items = json_decode($payload, true);
        if (!is_array($items)) return [];
        $out = [];
        foreach ($items as $it) {
            if (!is_array($it)) continue;
            $u = strtolower(trim((string)($it['author_username'] ?? '')));
            // fix354: own profile ki videos Home/Friends par kabhi
            // nahi — stored set/day mein aa gayi hon to yahin drop
            // (sanitize/heal phir daily pool se bharta hai).
            if ($u === '' || $u === 'vaultclips9') continue;
            if ($wsId > 0 && self::isOwnUsername($wsId, $u, (int)($it['profile_id'] ?? 0))) continue;
            if (!empty($it['is_photo'])) continue; // fix257: Home/Friends sirf playable videos, images bilkul nahi
            $hasPlayable = (string)($it['video_id'] ?? '') !== ''
                || (string)($it['video_url'] ?? '') !== ''
                || (string)($it['local_path'] ?? '') !== ''
                || !empty($it['play_urls']);
            if (!$hasPlayable) continue;
            $out[] = $it;
        }
        return array_slice(self::dedupeItems($out, false), 0, self::HOME_SET_COUNT);
    }

    /** fix244: stored set ka raw count kabhi proof nahi - sirf
        playable, non-own, deduped items count hote hain. Malformed/
        placeholder 10-item payload pehle ensure ko "full" lagta tha,
        buildDay empty deta tha aur Home/Friends khaali rehte thay. */
    private static function usableHomeItems(array $items, int $wsId = 0): array {
        return self::readyPayloadItems((string)json_encode(array_values($items)), $wsId);
    }

    private static function bestStoredHomeItems(int $wsId): array {
        $best = [];
        try {
            $st = Database::pdo()->prepare(
                'SELECT payload FROM feed_home_sets WHERE workspace_id=? ORDER BY set_start DESC, id DESC');
            $st->execute([$wsId]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $payload) {
                $items = self::readyPayloadItems((string)$payload, $wsId);
                if (count($items) > count($best)) $best = $items;
                if (count($best) >= self::HOME_SET_COUNT) return $best;
            }
            $st = Database::pdo()->prepare(
                'SELECT payload FROM feed_days WHERE workspace_id=? ORDER BY day DESC, id DESC');
            $st->execute([$wsId]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $payload) {
                $items = self::readyPayloadItems((string)$payload, $wsId);
                if (count($items) > count($best)) $best = $items;
                if (count($best) >= self::HOME_SET_COUNT) break;
            }
        } catch (Throwable) {}
        return $best;
    }

    private static function storeReadyHomeSet(int $wsId, string $day, array $items): bool {
        // fix358: installed daily bundle locked — inherit/historical
        // heal usay kabhi overwrite nahi karega.
        if (class_exists('DailyHomeService')
            && DailyHomeService::protectedInstalled($wsId) !== null) return false;
        $items = array_slice(self::dedupeItems($items, false), 0, self::HOME_SET_COUNT);
        if ($items === []) return false;
        $accounts = [];
        foreach ($items as $it) {
            $u = strtolower(trim((string)($it['author_username'] ?? '')));
            if ($u !== '' && !in_array($u, $accounts, true)) $accounts[] = $u;
        }
        $pdo = Database::pdo();
        $end = date('Y-m-d', strtotime($day . ' +' . (self::HOME_SET_DAYS - 1) . ' days'));
        $active = self::homeSetRowFor($wsId, $day);
        if ($active !== null) {
            if (count(self::usableHomeItems(is_array($active['items'] ?? null) ? $active['items'] : [], $wsId)) >= count($items)) return false;
            $pdo->prepare('UPDATE feed_home_sets SET set_end=?, accounts=?, payload=? WHERE id=?')
                ->execute([$end, json_encode($accounts), json_encode(array_values($items)), (int)$active['id']]);
        } else {
            $pdo->prepare(
                'INSERT INTO feed_home_sets (workspace_id, set_start, set_end, accounts, payload) VALUES (?,?,?,?,?)
                 ON CONFLICT(workspace_id, set_start) DO UPDATE SET
                 set_end=excluded.set_end, accounts=excluded.accounts, payload=excluded.payload')
                ->execute([$wsId, $day, $end, json_encode($accounts), json_encode(array_values($items))]);
        }
        self::invalidateToday($wsId, $day);
        return true;
    }

    /** fix251: Admin 10-links fetch — fetched items ko current week
        ka Home/Friends set BANA do (force replace, storeReadyHomeSet
        ki tarah "active bara hai to chhodo" nahi: user ne khud ye
        videos chuni hain). Set aaj se 7 din ka hota hai; us ke baad
        weekly pool rotation wapas (ya admin naye 10 links de de).
        Sirf usable (playable, non-own, deduped) items, zyada se
        zyada HOME_SET_COUNT. Returns set mein gayi videos ki count;
        0 par purana set untouched rehta hai. */
    public static function replaceHomeSet(int $wsId, array $items, ?string $day = null): int {
        $day ??= date('Y-m-d');
        $items = array_slice(self::usableHomeItems($items, $wsId), 0, self::HOME_SET_COUNT);
        if ($items === []) return 0;
        $accounts = [];
        foreach ($items as $it) {
            $u = strtolower(trim((string)($it['author_username'] ?? '')));
            if ($u !== '' && !in_array($u, $accounts, true)) $accounts[] = $u;
        }
        $end = date('Y-m-d', strtotime($day . ' +' . (self::HOME_SET_DAYS - 1) . ' days'));
        Database::pdo()->prepare(
            'INSERT INTO feed_home_sets (workspace_id, set_start, set_end, accounts, payload) VALUES (?,?,?,?,?)
             ON CONFLICT(workspace_id, set_start) DO UPDATE SET
             set_end=excluded.set_end, accounts=excluded.accounts, payload=excluded.payload')
            ->execute([$wsId, $day, $end, json_encode($accounts), json_encode(array_values($items))]);
        self::invalidateToday($wsId, $day);
        // fix358: manual set user ki choice — daily recovery band.
        if (class_exists('DailyHomeService')) DailyHomeService::noteManualHomeSet($wsId);
        return count($items);
    }

    private static function canonicalReadyWorkspace(int $wsId): ?int {
        try {
            $ids = Database::pdo()->query('SELECT id FROM workspaces ORDER BY id ASC')
                ->fetchAll(PDO::FETCH_COLUMN) ?: [];
        } catch (Throwable) { return null; }
        $bestId = null; $bestScore = 0;
        foreach ($ids as $id) {
            $id = (int)$id;
            if ($id <= 0 || $id === $wsId) continue;
            $pool = count(self::readyPoolProfileMap($id));
            $home = count(self::bestStoredHomeItems($id));
            $inbox = 0;
            try {
                $st = Database::pdo()->prepare('SELECT COUNT(*) FROM inbox_chats WHERE workspace_id=?');
                $st->execute([$id]);
                $inbox = (int)$st->fetchColumn();
            } catch (Throwable) {}
            $score = $pool * 100 + min($home, self::HOME_SET_COUNT) * 10 + min($inbox, 20);
            if ($score > $bestScore) { $bestScore = $score; $bestId = $id; }
        }
        return $bestScore > 0 ? $bestId : null;
    }

    /** Clone canonical pool profiles/settings/Home set/Inbox into this
        workspace. Existing current profiles/settings/Inbox rows are
        never overwritten; only missing ready content is filled. */
    private static function inheritCanonicalReadyContent(int $wsId, int $userId, string $day): bool {
        $srcId = self::canonicalReadyWorkspace($wsId);
        if ($srcId === null) return false;
        $pdo = Database::pdo();
        $changed = false;
        $uid = self::readyUserId($wsId, $userId);

        // Pool account list/status from canonical workspace.
        try {
            $st = $pdo->prepare('SELECT username, source, status, retired_at FROM feed_pool WHERE workspace_id=? ORDER BY id ASC');
            $st->execute([$srcId]);
            $ins = $pdo->prepare(
                'INSERT INTO feed_pool (workspace_id, username, source, status, retired_at) VALUES (?,?,?,?,?)
                 ON CONFLICT(workspace_id, username) DO UPDATE SET
                 source=excluded.source, status=excluded.status, retired_at=excluded.retired_at');
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $ins->execute([$wsId, strtolower((string)$r['username']), (string)$r['source'],
                    (string)$r['status'], $r['retired_at']]);
                if ($ins->rowCount() > 0) $changed = true;
            }
        } catch (Throwable) {}
        PoolService::clearSeedCache();

        // Missing pool profiles (freshest source row per username).
        $sourceMap = self::readyPoolProfileMap($srcId);
        $currentMap = self::readyPoolProfileMap($wsId);
        $idByUsername = [];
        foreach ($currentMap as $u => $p) $idByUsername[$u] = (int)$p['id'];
        $cols = [];
        try {
            foreach ($pdo->query('PRAGMA table_info(profiles)')->fetchAll(PDO::FETCH_ASSOC) as $c) {
                if (($c['name'] ?? '') !== 'id') $cols[] = (string)$c['name'];
            }
        } catch (Throwable) {}
        if ($cols !== [] && $uid > 0) {
            $sql = 'INSERT INTO profiles (' . implode(',', $cols) . ') VALUES ('
                . implode(',', array_fill(0, count($cols), '?')) . ')';
            $ins = $pdo->prepare($sql);
            foreach ($sourceMap as $u => $p) {
                if (isset($idByUsername[$u])) continue;
                $vals = [];
                foreach ($cols as $c) {
                    $vals[] = $c === 'workspace_id' ? $wsId
                        : ($c === 'user_id' ? $uid
                        : ($c === 'videos' ? (is_string($p['videos'] ?? null) ? $p['videos'] : json_encode($p['videos'] ?? []))
                        : ($p[$c] ?? null)));
                }
                $ins->execute($vals);
                $idByUsername[$u] = (int)$pdo->lastInsertId();
                $changed = true;
            }
        }
        if ($changed) self::clearAllProfilesCache();

        // Feed settings for cloned profiles (missing rows only).
        try {
            $srcSettings = self::profileSettings($srcId);
            $curSettings = self::profileSettings($wsId);
            foreach ($sourceMap as $u => $p) {
                $newId = $idByUsername[$u] ?? 0;
                if ($newId <= 0 || isset($curSettings[$newId])) continue;
                $s = $srcSettings[(int)$p['id']] ?? null;
                if ($s === null) continue;
                self::saveProfileSettings($wsId, $newId, (bool)$s['include_home'],
                    (bool)$s['include_friends'], (string)$s['friends_status']);
                $changed = true;
            }
        } catch (Throwable) {}

        // Canonical Home set, profile ids remapped to cloned rows.
        $items = self::bestStoredHomeItems($srcId);
        if ($items !== []) {
            foreach ($items as &$it) {
                $u = strtolower(trim((string)($it['author_username'] ?? '')));
                if (isset($idByUsername[$u])) $it['profile_id'] = $idByUsername[$u];
            }
            unset($it);
            if (self::storeReadyHomeSet($wsId, $day, $items)) $changed = true;
        }

        // Inbox only when current workspace has none — existing roster
        // is the user's stable Inbox and is never replaced.
        try {
            $st = $pdo->prepare('SELECT COUNT(*) FROM inbox_chats WHERE workspace_id=?');
            $st->execute([$wsId]);
            if ((int)$st->fetchColumn() === 0) {
                $st = $pdo->prepare('SELECT * FROM inbox_chats WHERE workspace_id=? ORDER BY sort ASC, id ASC');
                $st->execute([$srcId]);
                $rows = $st->fetchAll(PDO::FETCH_ASSOC);
                if ($rows !== []) {
                    $ins = $pdo->prepare(
                        'INSERT INTO inbox_chats (workspace_id, sort, name, avatar_kind, avatar_url, avatar_text,
                         preview, time, unread, right_kind, row_kind, pinned, muted, online, live_ring, messages)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                    foreach ($rows as $r) {
                        $ins->execute([$wsId, (int)$r['sort'], (string)$r['name'], (string)$r['avatar_kind'],
                            (string)($r['avatar_url'] ?? ''), (string)($r['avatar_text'] ?? ''),
                            (string)($r['preview'] ?? ''), (string)($r['time'] ?? ''), (int)$r['unread'],
                            (string)$r['right_kind'], (string)$r['row_kind'], (int)$r['pinned'],
                            (int)$r['muted'], (int)$r['online'], (int)$r['live_ring'],
                            (string)($r['messages'] ?? '')]);
                    }
                    $changed = true;
                }
            }
        } catch (Throwable) {}
        return $changed;
    }

    private static function readySettingTs(string $key): int {
        try {
            Settings::ensure();
            $st = Database::pdo()->prepare('SELECT value FROM settings WHERE key=?');
            $st->execute([$key]);
            return (int)($st->fetchColumn() ?: 0);
        } catch (Throwable) { return 0; }
    }

    private static function setReadySettingTs(string $key, int $ts): void {
        try {
            Settings::ensure();
            Database::pdo()->prepare(
                "INSERT INTO settings (key, value, updated_at) VALUES (?,?,datetime('now'))
                 ON CONFLICT(key) DO UPDATE SET value=excluded.value, updated_at=datetime('now')")
                ->execute([$key, (string)$ts]);
        } catch (Throwable) {}
    }

    /** Queue only enough missing pool fetches to reach 10 ready pool
        profiles. fix249: pehle 6h blanket throttle tha — pehli
        queue fail/deploy-kill ho jaye to 6 ghante koi retry nahi,
        aur hamesha wahi pehle 10 accounts try hote thay (baaki 19
        kabhi nahi), is liye Home khaali rehta tha. Ab: per-account
        recent-failure (30 min) skip karke baaki pool accounts se
        need poori hoti hai; koi live job na ho to foran queue;
        queued job 2 min se purana aur running koi na ho to dead
        worker spawn throttle bypass karke revive hota hai. Apify
        cap fetch ke andar hi reserve hota hai, aur pool fetch
        light/TikWM-fallback hai (fix249), credit burn nahi hota. */
    private static function queueMissingPoolForReady(int $wsId, int $userId, int $minNeed = 0): int {
        $have = count(self::readyPoolProfileMap($wsId));
        // fix257: pool profiles 10 hon lekin Home playable <5 ho to bhi
        // missing pool accounts queue hon (stored heal ke baad bhi kami).
        $need = max(self::HOME_SET_COUNT - $have, $minNeed);
        if ($need <= 0) return 0;
        $uid = self::readyUserId($wsId, $userId);
        if ($uid <= 0 || !class_exists('FetchJobService')) return 0;
        try {
            FetchJobService::sweepStale($wsId);
            $live = [];
            $st = Database::pdo()->prepare(
                "SELECT LOWER(username) FROM fetch_jobs WHERE workspace_id=? AND status IN ('queued','running')");
            $st->execute([$wsId]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $u) $live[(string)$u] = true;
            $recentFail = [];
            // fix250: worker_error* SYSTEM ki ghalti hai (maslan
            // missing class), account ki nahi - deploy/fix ke baad
            // woh accounts 30 minute skip nahi honay chahiye, warna
            // fix live honay ke baad bhi Home khaali rehta hai.
            $st = Database::pdo()->prepare(
                "SELECT LOWER(username) FROM fetch_jobs WHERE workspace_id=? AND status='failed'
                 AND COALESCE(error,'') NOT LIKE 'worker_error%'
                 AND updated_at >= datetime('now','-30 minutes')");
            $st->execute([$wsId]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $u) $recentFail[(string)$u] = true;
            $queued = 0;
            if (count($live) < $need) {
                foreach (PoolService::missingProfileAccounts($wsId) as $username) {
                    if (count($live) >= $need) break;
                    $u = strtolower((string)$username);
                    if (isset($live[$u]) || isset($recentFail[$u])) continue;
                    FetchJobService::create($wsId, $uid, $u, 'https://www.tiktok.com/@' . $u, 'system'); // fix353
                    $live[$u] = true;
                    $queued++;
                }
            }
            $queuedJobs = FetchJobService::queuedJobs($wsId);
            if ($queuedJobs !== [] && !self::$readySpawnDisabled) {
                $spawnKey = 'fix239_pool_spawn_' . $wsId;
                $oldest = strtotime((string)($queuedJobs[0]['created_at'] ?? '')) ?: time();
                $running = 0;
                try {
                    $st = Database::pdo()->prepare(
                        "SELECT COUNT(*) FROM fetch_jobs WHERE workspace_id=? AND status='running'");
                    $st->execute([$wsId]);
                    $running = (int)$st->fetchColumn();
                } catch (Throwable) {}
                $deadWorker = $running === 0 && (time() - $oldest) >= 120;
                if ($deadWorker || time() - self::readySettingTs($spawnKey) >= 600) {
                    self::setReadySettingTs($spawnKey, time());
                    FetchJobService::spawnPoolWorker($wsId);
                }
            }
            return $queued;
        } catch (Throwable) { return 0; }
    }

    /** fix239 entry point — Home/Friends/Inbox routes + boot warm-up. */
    public static function ensureAlwaysReady(int $wsId, int $userId = 0, ?string $day = null): array {
        $day ??= date('Y-m-d');
        if (class_exists('DailyHomeService')) DailyHomeService::maybeSpawn($wsId, $userId); // fix270 window due-check
        $summary = ['home' => 0, 'playable' => 0, 'pool_profiles' => 0, 'inbox' => 0,
            'inherited' => false, 'reactivated' => false, 'healed' => false, 'queued' => 0];
        self::$lastHealChanged = false;
        // fix254: heal writes read path par hain — writer lock ho to
        // 60s hang/fatal kabhi nahi; 1s mein fail, agli visit heal
        // dobara try karegi. User-data writes ka 60s timeout waisa hi.
        $prevBusy = self::setBusyTimeout(1000);
        try {
            // fix252: own fetched profile is workspace mein na ho to
            // canonical workspace se clone inherit — Profile nav kabhi
            // fetch form par na jaye jab profile fetch ho chuki hai.
            // Fast-path se pehle (cheap check; clone sirf missing par).
            self::ensureOwnProfile($wsId, $userId);
            // fix248 speed fast-path: pichle 5 minute mein full ready
            // (Home 10 + Inbox + pool 10) verify ho chuka ho to heavy
            // check (seedPool + saare profiles decode + Inbox ensure)
            // har Home/Friends/Inbox request par dobara nahi chalega.
            // Full na ho to cache kabhi set nahi hota - heal har dafa.
            try {
                $st = Database::pdo()->prepare('SELECT value FROM settings WHERE key=?');
                $st->execute(['fix248_ready_' . $wsId . '_' . $day]);
                $ts = (int)($st->fetchColumn() ?: 0);
                if ($ts > 0 && time() - $ts < 300) {
                    // fix257: fast-path sirf tab jab set asal mein
                    // playable ho — deploy file wipe ke baad purana
                    // ready-cache 1-unplayable ko ready nahi keh sakta.
                    $fastSet = self::activeHomeSet($wsId, $day);
                    $fastItems = $fastSet === null ? [] : self::refreshLocalPaths($wsId,
                        self::usableHomeItems(is_array($fastSet['items'] ?? null) ? $fastSet['items'] : [], $wsId));
                    // fix259: blank music disc wala set fast-path
                    // ready nahi — full path cover heal/replace kare.
                    if (count($fastItems) >= 5 && self::playableCount($fastItems) >= 5
                        && self::blankDiscCount($fastItems) === 0) {
                        self::setBusyTimeout($prevBusy); // fix254 restore
                        return ['home' => count($fastItems), 'playable' => self::playableCount($fastItems),
                            'pool_profiles' => self::HOME_SET_COUNT, 'inbox' => 1,
                            'inherited' => false, 'reactivated' => false,
                            'healed' => self::$lastHealChanged, 'queued' => 0];
                    }
                }
            } catch (Throwable) {}
            PoolService::seedPool($wsId);
            $set = self::activeHomeSet($wsId, $day);
            $count = $set === null ? 0 : count(self::usableHomeItems(is_array($set['items'] ?? null) ? $set['items'] : [], $wsId));
            $inboxCount = 0;
            try {
                $st = Database::pdo()->prepare('SELECT COUNT(*) FROM inbox_chats WHERE workspace_id=?');
                $st->execute([$wsId]);
                $inboxCount = (int)$st->fetchColumn();
            } catch (Throwable) {}
            // fix358: installed daily set ho to inherit/historical
            // usay badal nahi sakte (usable kam ho tab bhi wahi set).
            $fx358Protected = class_exists('DailyHomeService')
                && DailyHomeService::protectedInstalled($wsId) !== null;
            if (!$fx358Protected && ($count < self::HOME_SET_COUNT || $inboxCount === 0)) {
                $summary['inherited'] = self::inheritCanonicalReadyContent($wsId, $userId, $day);
                self::clearAllProfilesCache();
                $set = self::activeHomeSet($wsId, $day);
                $count = $set === null ? 0 : count(self::usableHomeItems(is_array($set['items'] ?? null) ? $set['items'] : [], $wsId));
            }
            if (!$fx358Protected && $count < self::HOME_SET_COUNT) {
                $historical = self::bestStoredHomeItems($wsId);
                if (count($historical) > $count
                    && self::storeReadyHomeSet($wsId, $day, $historical)) {
                    $summary['reactivated'] = true;
                    $count = count($historical);
                }
            }
            // fix257: inherit/historical ke baad final set dobara lo
            // (topUp heal stored candidates se playable top-up karta hai).
            $set = self::activeHomeSet($wsId, $day);
            $finalItems = $set === null ? [] : self::refreshLocalPaths($wsId,
                self::usableHomeItems(is_array($set['items'] ?? null) ? $set['items'] : [], $wsId));
            $count = count($finalItems);
            $summary['playable'] = self::playableCount($finalItems);
            $summary['healed'] = self::$lastHealChanged;
            if (class_exists('InboxService')) {
                $summary['inbox'] = InboxService::ensureReady($wsId);
            }
            $summary['home'] = $count;
            $summary['pool_profiles'] = count(self::readyPoolProfileMap($wsId));
            if ($summary['pool_profiles'] < 10 || $count < 5) {
                $summary['queued'] = self::queueMissingPoolForReady($wsId, $userId,
                    max(0, 5 - $count));
            }
            if ($count >= self::HOME_SET_COUNT && $summary['playable'] >= 5 && $summary['inbox'] > 0
                && self::blankDiscCount($finalItems) === 0
                && $summary['pool_profiles'] >= 10) {
                try {
                    Database::pdo()->exec("CREATE TABLE IF NOT EXISTS settings (
                        key TEXT PRIMARY KEY, value TEXT NOT NULL DEFAULT '',
                        updated_at TEXT NOT NULL DEFAULT (datetime('now')))");
                    Database::pdo()->prepare(
                        "INSERT INTO settings (key, value, updated_at) VALUES (?,?,datetime('now'))
                         ON CONFLICT(key) DO UPDATE SET value=excluded.value, updated_at=datetime('now')")
                        ->execute(['fix248_ready_' . $wsId . '_' . $day, (string)time()]);
                } catch (Throwable) {}
            }
            if ($summary['inherited'] || $summary['reactivated'] || $summary['healed']) {
                try { Backup::requestBackup(); } catch (Throwable) {}
            }
        } catch (Throwable $e) {
            error_log('fix239 ensureAlwaysReady failed: ' . $e->getMessage());
        }
        self::setBusyTimeout($prevBusy); // fix254 restore
        return $summary;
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
            'comments_sample' => is_array($v['comments_sample'] ?? null) ? $v['comments_sample'] : [],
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
            // fix67 (2026-12-09): the REAL music-disc cover, stored as
            // a local file by the fetch (ThumbnailStore, like the
            // video cover) — the views prefer this over the remote
            // music_cover URL, so the spinning disc shows the real
            // cover reliably. '' when the source gave no disc cover:
            // the empty spinning disc is the honest fallback.
            'music_cover_path' => (string)($v['music_cover_path'] ?? ''),
            'music_id' => (string)($v['music_id'] ?? ''),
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
            // fix210: apni video par avatar plus hide (real TikTok).
            'is_own' => self::isOwnUsername((int)($profile['workspace_id'] ?? 0), (string)($profile['username'] ?? ''), (int)($profile['id'] ?? 0)), // fix354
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
     * builds the pick (the active weekly Home set) and stores it.
     * Returns the item list (up to HOME_SET_COUNT).
     */
    // fix211: share/deep link wali video Home feed ke TOP par pin —
    // splash ke baad wahi video chalti hai, pehle wali Home videos
    // neeche scroll mein (duplicate hata kar, total 10 hi rehta hai).
    public static function pinnedHomeItems(int $wsId, int $profileId, int $videoIndex): ?array {
        $profile = null;
        foreach (self::allProfiles($wsId) as $p) if ((int)$p['id'] === $profileId) { $profile = $p; break; }
        if ($profile === null) return null;
        $vids = is_array($profile['videos'] ?? null) ? $profile['videos'] : [];
        if (!isset($vids[$videoIndex]) || !is_array($vids[$videoIndex])) return null;
        $pin = self::itemFromVideo($profile, $vids[$videoIndex], $videoIndex, false);
        $rest = [];
        foreach (self::feedItems($wsId, 'home') as $it) {
            if ((int)($it['profile_id'] ?? 0) === $profileId && (int)($it['video_index'] ?? -1) === $videoIndex) continue;
            if (($pin['video_id'] ?? '') !== '' && (string)($it['video_id'] ?? '') === (string)$pin['video_id']) continue;
            $rest[] = $it;
        }
        return self::refreshMusicCovers($wsId, array_slice(array_merge([$pin], $rest), 0, 10));
    }

    // fix211: real TikTok video id se apni profile+video dhoondo
    // (APK/deep-link resolver: tiktok.com link ka id yahan match hota hai).
    public static function findByTkVid(int $wsId, string $tkVid): ?array {
        $tkVid = trim($tkVid);
        if ($tkVid === '') return null;
        foreach (self::allProfiles($wsId) as $p) {
            foreach ((is_array($p['videos'] ?? null) ? $p['videos'] : []) as $i => $v) {
                if (is_array($v) && (string)($v['video_id'] ?? '') === $tkVid)
                    return ['profile_id' => (int)$p['id'], 'video_index' => (int)$i];
            }
        }
        return null;
    }

    public static function feedItems(int $wsId, string $kind, ?string $day = null): array {
        $kind = $kind === 'friends' ? 'friends' : 'home';
        $day ??= date('Y-m-d');
        $pdo = Database::pdo();
        $st = $pdo->prepare(
            'SELECT payload FROM feed_days WHERE workspace_id=? AND day=? AND kind=?');
        $st->execute([$wsId, $day, $kind]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        $st->closeCursor(); // fix254: open read cursor shared lock pakde rakhta tha, neeche wali cache write usi se takrati thi
        $stored = [];
        if ($row && ($row['payload'] ?? '') !== '') {
            $decoded = json_decode((string)$row['payload'], true);
            if (is_array($decoded)) $stored = self::usableHomeItems($decoded, $wsId); // fix244 malformed full payload final nahi
            // fix239: empty/short day payload kabhi final cache nahi;
            // pool baad mein aaye to usi din dobara build. Full 10
            // stored se serve; short stored sirf tab jab fresh build
            // behtar na ho (fix53/54 stored behaviour safe).
            // fix259: full day-cache mein blank music disc ho to woh
            // final nahi — set heal (stored/TikWM cover, warna full-
            // cover candidate se replace) ke baad rebuild. Friends
            // cache ka order Home cache se alag ho to bhi rebuild,
            // taake Friends = Home wahi set, wahi order.
            $storedStale = self::blankDiscCount($stored) > 0;
            // fix358: day-cache installed daily accounts se match na
            // kare to stale — purana set Home/Friends par nahi chalega,
            // rebuild active (installed) set se hoga.
            if (!$storedStale && $stored !== [] && class_exists('DailyHomeService')) {
                $fx358Prot = DailyHomeService::protectedInstalled($wsId);
                if ($fx358Prot !== null) {
                    $fx358StoredAcc = [];
                    foreach ($stored as $fx358It) {
                        $fx358U = strtolower(trim((string)($fx358It['author_username'] ?? '')));
                        if ($fx358U !== '' && !in_array($fx358U, $fx358StoredAcc, true))
                            $fx358StoredAcc[] = $fx358U;
                    }
                    if (array_diff($fx358Prot['accounts'], $fx358StoredAcc) !== []
                        || array_diff($fx358StoredAcc, $fx358Prot['accounts']) !== [])
                        $storedStale = true;
                }
            }
            if (!$storedStale && $kind === 'friends' && count($stored) >= self::HOME_SET_COUNT) {
                $hst = $pdo->prepare(
                    'SELECT payload FROM feed_days WHERE workspace_id=? AND day=? AND kind=?');
                $hst->execute([$wsId, $day, 'home']);
                $hrow = $hst->fetch(PDO::FETCH_ASSOC);
                $hst->closeCursor();
                $homeStored = ($hrow && ($hrow['payload'] ?? '') !== '')
                    ? self::usableHomeItems(json_decode((string)$hrow['payload'], true) ?: [], $wsId) : [];
                if (count($homeStored) >= self::HOME_SET_COUNT
                    && array_column($homeStored, 'video_id') !== array_column($stored, 'video_id'))
                    $storedStale = true;
            }
            if (!$storedStale && count($stored) >= self::HOME_SET_COUNT) return self::refreshMusicCovers($wsId, self::refreshDims($wsId, self::refreshLocalPaths($wsId, self::refreshCounts($wsId, self::refreshAvatars($wsId, $stored)))));
        }
        $items = self::buildDay($wsId, $kind, $day, '');
        // fix358: stale (installed mismatch) stored kabhi fallback nahi.
        if (empty($storedStale) && ($items === [] || count($items) <= count($stored))) $items = $stored;
        // fix254: payload cache-write best-effort hai (bestEffortWrite) —
        // writer lock ho to bhi videos serve hongi, fatal/hang kabhi
        // nahi; identical payload dobara likhna bhi skip (pool fill ke
        // dauraan har request write karke lock contention barhta tha).
        if ($items !== []) {
            $payload = (string)json_encode($items);
            if (!$row || (string)($row['payload'] ?? '') !== $payload) {
                self::bestEffortWrite(static function () use ($pdo, $wsId, $day, $kind, $payload): void {
                    $pdo->prepare(
                        'INSERT INTO feed_days (workspace_id, day, kind, salt, payload) VALUES (?,?,?,?,?)
                         ON CONFLICT(workspace_id, day, kind) DO UPDATE SET payload=excluded.payload')
                        ->execute([$wsId, $day, $kind, '', $payload]);
                }, 'feed_days cache');
            }
        } elseif ($row) {
            // Empty pick store hi nahi hota (fix38 pool rule ki tarah).
            self::bestEffortWrite(static function () use ($pdo, $wsId, $day, $kind): void {
                $pdo->prepare('DELETE FROM feed_days WHERE workspace_id=? AND day=? AND kind=?')
                    ->execute([$wsId, $day, $kind]);
            }, 'feed_days empty delete');
        }
        // instant (2026-12-07): the fresh build must go through the
        // same refresh — otherwise the FIRST visit after a regen shows
        // a silhouette for an avatar-less re-fetch (profile 19) while
        // the SECOND visit shows the photo (stored payload path).
        return self::refreshMusicCovers($wsId, self::refreshDims($wsId, self::refreshLocalPaths($wsId, self::refreshCounts($wsId, self::refreshAvatars($wsId, $items)))));
    }


    /** fix258: music disc candidate stored data se. Exact video,
        phir music_id, phir exact music title/author. Local file
        candidate remote se pehle; fake/avatar/video cover kabhi nahi. */
    public static function refreshMusicCovers(int $wsId, array $items): array {
        $byVideo=[]; $byMusicId=[]; $byMusic=[];
        $norm=static fn(string $x): string => mb_strtolower(trim(preg_replace('/\s+/u',' ',$x) ?? $x));
        foreach (self::allProfiles($wsId) as $p) {
            foreach ((is_array($p['videos'] ?? null) ? $p['videos'] : []) as $v) {
                if (!is_array($v)) continue;
                $path=(string)($v['music_cover_path'] ?? '');
                $local=$path!=='' && thumb_src($path)!=='';
                $remote=trim((string)($v['music_cover'] ?? ''));
                if (!$local && $remote==='') continue;
                $cand=['music_cover_path'=>$local?$path:'','music_cover'=>$remote,
                    'music_id'=>(string)($v['music_id'] ?? ''),'local'=>$local];
                $put=static function(array &$map,string $key) use ($cand): void {
                    if ($key==='' ) return;
                    if (!isset($map[$key]) || ($cand['local'] && empty($map[$key]['local']))) $map[$key]=$cand;
                };
                $put($byVideo,(string)($v['video_id'] ?? ''));
                $put($byVideo,(string)($v['video_url'] ?? ''));
                $put($byMusicId,(string)($v['music_id'] ?? ''));
                $put($byMusic,$norm((string)($v['music'] ?? '')));
            }
        }
        foreach ($items as &$it) {
            if (!is_array($it)) continue;
            $path=(string)($it['music_cover_path'] ?? '');
            if ($path!=='' && thumb_src($path)!=='') continue;
            $cand=$byVideo[(string)($it['video_id'] ?? '')]
                ?? $byVideo[(string)($it['video_url'] ?? '')]
                ?? $byMusicId[(string)($it['music_id'] ?? '')]
                ?? $byMusic[$norm((string)($it['music'] ?? ''))] ?? null;
            if ($cand===null) continue;
            if (($cand['music_cover_path'] ?? '')!=='') $it['music_cover_path']=$cand['music_cover_path'];
            if (trim((string)($it['music_cover'] ?? ''))==='' && ($cand['music_cover'] ?? '')!=='')
                $it['music_cover']=$cand['music_cover'];
            if (trim((string)($it['music_id'] ?? ''))==='' && ($cand['music_id'] ?? '')!=='')
                $it['music_id']=$cand['music_id'];
        }
        unset($it);
        return $items;
    }

    /** fix258: shuffle server par, first byte se pehle. Pehle JS
        HTML first ko preload karke phir shuffle se doosri lazy-cover
        video first bana deta tha = black frame. Home fresh shuffle,
        Friends session order; first local+cover+disc ready rotate. */
    public static function orderForOpen(array $items, ?array $sessionOrder=null, bool $shuffle=false, array $avoidFirstKeys=[]): array {
        $items=array_values(array_filter($items,'is_array'));
        if (count($items)<2) return $items;
        if (!$shuffle && is_array($sessionOrder) && count($sessionOrder)===count($items)) {
            // fix259: Friends = Home wahi set, wahi order. Session
            // order video_id/video_url se bhi match ho (profile clone/
            // remap ya duplicate profile:index par purana match fail
            // ho kar Friends reorder kar deta tha).
            $by=[]; foreach($items as $it){
                $by[(int)($it['profile_id']??0).':'.(int)($it['video_index']??0)]=$it;
                if((string)($it['video_id']??'')!=='') $by['v:'.(string)$it['video_id']]=$it;
                if((string)($it['video_url']??'')!=='') $by['u:'.(string)$it['video_url']]=$it;
            }
            $sorted=[]; $used=[];
            foreach($sessionOrder as $k){
                $k=(string)$k; if(!isset($by[$k])) continue;
                $vk=(string)($by[$k]['video_id']??''); if($vk==='')$vk=(string)($by[$k]['video_url']??'');
                if($vk!=='' && isset($used[$vk])) continue;
                if($vk!=='') $used[$vk]=true;
                $sorted[]=$by[$k];
            }
            if(count($sorted)===count($items)) $items=$sorted;
        } elseif ($shuffle) {
            // fix355: har app open pehli videos lazmi alag. Pehle shuffle
            // ke BAAD ready-rotation wahi ready video first le aata tha,
            // avoidFirst bekaar ho jata tha. Ab ready/local pool pehle
            // shuffle, first 2 usi pool se aur pichli open ke first 3
            // se alag; baqi sab shuffle. Daily set wahi, sirf order.
            $keyOf=static fn($it)=>(string)($it['video_id']??'')!==''?'v:'.(string)$it['video_id']:((string)($it['video_url']??'')!==''?'u:'.(string)$it['video_url']:(int)($it['profile_id']??0).':'.(int)($it['video_index']??0));
            $isReady=static fn($it)=>(string)($it['local_path']??'')!=='' && (string)($it['cover']??'')!==''
                && ((string)($it['music_cover_path']??'')!=='' || (string)($it['music_cover']??'')!=='');
            $ready=array_values(array_filter($items,$isReady));
            $local=array_values(array_filter($items,fn($it)=>!$isReady($it) && (string)($it['local_path']??'')!==''));
            $rest=array_values(array_filter($items,fn($it)=>(string)($it['local_path']??'')===''));
            shuffle($ready); shuffle($local); shuffle($rest);
            $pool=array_merge($ready,$local);
            $avoid=array_flip(array_map('strval',$avoidFirstKeys));
            $first=[]; $poolRest=[];
            foreach($pool as $it){
                if(count($first)<2 && !isset($avoid[$keyOf($it)])) $first[]=$it; else $poolRest[]=$it;
            }
            // Pool chhota ho to avoid wale bhi chalenge, warna first khali.
            while(count($first)<min(2,count($items)) && $poolRest!==[]) $first[]=array_shift($poolRest);
            $tail=array_merge($poolRest,$rest); shuffle($tail);
            // First 2 ke baad pichli wali bhi foran na aayein agar mumkin.
            if(count($tail)>2){
                $head=array_slice($tail,0,2); $body=array_slice($tail,2);
                foreach($head as $i=>$it){
                    if(!isset($avoid[$keyOf($it)])) continue;
                    foreach($body as $j=>$cand){ if(!isset($avoid[$keyOf($cand)])){ $head[$i]=$cand; $body[$j]=$it; break; } }
                }
                $tail=array_merge($head,$body);
            }
            $items=array_values(array_merge($first,$tail));
            return $items; // rotation nahi — wahi repeat ki wajah thi
        }
        $readyAt=-1; $localAt=-1;
        foreach($items as $i=>$it){
            $local=(string)($it['local_path']??'')!=='';
            if($local && $localAt<0) $localAt=$i;
            $disc=(string)($it['music_cover_path']??'')!=='' || (string)($it['music_cover']??'')!=='';
            if($local && (string)($it['cover']??'')!=='' && $disc){$readyAt=$i;break;}
        }
        $at=$readyAt>=0?$readyAt:$localAt;
        if($at>0) $items=array_merge(array_slice($items,$at),array_slice($items,0,$at));
        return array_values($items);
    }

    /** fix258: actual first item ke head preloads. */
    public static function heroPreloads(array $items): array {
        // fix270: first+second dono instant — dono ke video/cover/disc/avatar preload
        $out=[]; $seen=[];
        $add=static function(string $as,string $href) use (&$out,&$seen): void {
            $href=trim($href); if($href===''||isset($seen[$as.'|'.$href]))return;
            $seen[$as.'|'.$href]=true; $out[]=['as'=>$as,'href'=>$href];
        };
        foreach(array_slice(array_values($items),0,2) as $it){
            if(!is_array($it)) continue;
            $add('image',(string)($it['cover']??''));
            $local=(string)($it['local_path']??'');
            if($local!=='') $add('video',$local);
            $disc=thumb_src((string)($it['music_cover_path']??''));
            if($disc==='') $disc=(string)($it['music_cover']??'');
            $add('image',$disc);
            $add('image',(string)($it['author_avatar']??''));
        }
        return $out;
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
            // fix358: teeno candidates bari bari — profile-row path
            // stale/missing file ho to byKey aur item ka apna path
            // bhi try ho. Pehle pehla non-empty stale path baaki
            // candidates rok kar local_path clear kar deta tha,
            // playable count girta aur heal daily set badal deta tha.
            $cands = [];
            $p = $byId[$pid] ?? null;
            if ($p !== null) {
                $vs = is_array($p['videos'] ?? null) ? $p['videos'] : [];
                $cands[] = (string)($vs[$idx]['local_path'] ?? '');
            }
            $key = (string)($it['video_id'] ?? '');
            if ($key === '') $key = (string)($it['video_url'] ?? '');
            if ($key !== '' && isset($byKey[$key])) $cands[] = $byKey[$key];
            // fix256: item ka apna stored local_path bhi candidate hai.
            $cands[] = (string)($it['local_path'] ?? '');
            $found = '';
            foreach ($cands as $local) {
                if ($local === '' || !str_starts_with($local, '/storage/profile-videos/')) continue;
                $fname = substr($local, strlen('/storage/profile-videos/'));
                if ($fname !== '' && $fname === basename($fname)
                    && is_file(Backup::videosDir() . '/' . $fname)
                    && (int)@filesize(Backup::videosDir() . '/' . $fname) > 0) {
                    $found = $local;
                    break;
                }
            }
            $it['local_path'] = $found;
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

    /** Re-shuffle the feed with a fresh salt (Admin "Regenerate").
        fix67: the Admin buttons reorder the WEEKLY SET (same 10
        videos, new order) — they do NOT pick a new set (the set
        itself rotates weekly). Friends is the same set as Home, so
        re-shuffling either kind reorders both. */
    public static function regenerateDay(int $wsId, string $kind, ?string $day = null): array {
        $kind = $kind === 'friends' ? 'friends' : 'home';
        $day ??= date('Y-m-d');
        self::shuffleHomeFeedOrder($wsId, $day);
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

    // ---------- fix67: the weekly Home set ----------

    /** The latest stored Home set row (any week), decoded, or null —
        the previous week's set when a new one must be picked. */
    private static function latestHomeSetRow(int $wsId): ?array {
        $st = Database::pdo()->prepare(
            'SELECT * FROM feed_home_sets WHERE workspace_id=? ORDER BY set_start DESC, id DESC LIMIT 1');
        $st->execute([$wsId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        $st->closeCursor(); // fix254 shared lock release
        if ($row === false) return null;
        $row['accounts'] = json_decode((string)($row['accounts'] ?? ''), true) ?: [];
        $row['items'] = json_decode((string)($row['payload'] ?? ''), true) ?: [];
        return $row;
    }

    /** The stored Home set whose week CONTAINS $day, decoded, or
        null. (Not the latest row: a set picked for a later week must
        never answer for an earlier day — the earlier week's set is
        the one that contains it.) */
    private static function homeSetRowFor(int $wsId, string $day): ?array {
        $st = Database::pdo()->prepare(
            'SELECT * FROM feed_home_sets WHERE workspace_id=? AND set_start<=? AND set_end>=? ORDER BY set_start DESC LIMIT 1');
        $st->execute([$wsId, $day, $day]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        $st->closeCursor(); // fix254 shared lock release
        if ($row === false) return null;
        $row['accounts'] = json_decode((string)($row['accounts'] ?? ''), true) ?: [];
        $row['items'] = json_decode((string)($row['payload'] ?? ''), true) ?: [];
        return $row;
    }

    /** All video keys (video_id else video_url) ever carried by a
        stored Home set for this workspace — the set picker prefers a
        video never shown in a set. Set history, NOT feed_shown: the
        shown ledger belongs to dailyPicks and its tests must not move
        when a set is picked. */
    private static function homeSetVideoKeys(int $wsId): array {
        $st = Database::pdo()->prepare(
            'SELECT payload FROM feed_home_sets WHERE workspace_id=?');
        $st->execute([$wsId]);
        $keys = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $items = json_decode((string)($r['payload'] ?? ''), true) ?: [];
            foreach ($items as $it) {
                if (!is_array($it)) continue;
                $key = (string)($it['video_id'] ?? '');
                if ($key === '') $key = (string)($it['video_url'] ?? '');
                if ($key !== '') $keys[$key] = true;
            }
        }
        return $keys;
    }

    /** Pick a NEW weekly Home set starting $day: up to
        HOME_SET_COUNT accounts (one random video each), preferring
        accounts NOT in the previous week's set, then videos never in
        a set. Returns the stored row (decoded) or null when no pool
        account has a fetched profile yet — an empty pick is NEVER
        stored (fix38 rule), so the next build re-picks once accounts
        exist. A concurrent build for the same week is harmless:
        INSERT OR IGNORE + re-read by set_start returns the stored
        row. */
    private static function pickHomeSet(int $wsId, string $day, ?array $prevRow): ?array {
        $prevAccounts = is_array($prevRow['accounts'] ?? null)
            ? array_map('strval', $prevRow['accounts']) : [];
        $settings = self::profileSettings($wsId);
        $candidates = [];
        foreach (PoolService::activeAccounts($wsId) as $acc) {
            $username = strtolower((string)($acc['username'] ?? ''));
            if ($username === '' || self::isOwnUsername($wsId, $username)) continue; // fix354 own Home par nahi
            $profile = PoolService::freshestProfileWithRealVideoFor($wsId, $username);
            if ($profile === null) continue;
            // The picker already honours the Admin include_home
            // toggle: an account excluded from Home never enters the
            // set, so the set stays exactly 10 (the next eligible
            // account takes the slot).
            $pid = (int)$profile['id'];
            $s = $settings[$pid] ?? ['include_home' => true, 'include_friends' => true, 'friends_status' => 'suggested'];
            if (!$s['include_home']) continue;
            $candidates[] = ['username' => $username, 'profile' => $profile];
        }
        if ($candidates === []) return null;
        $fresh = []; $used = [];
        foreach ($candidates as $c) {
            if (in_array($c['username'], $prevAccounts, true)) $used[] = $c; else $fresh[] = $c;
        }
        shuffle($fresh); shuffle($used);
        $chosen = array_slice(array_merge($fresh, $used), 0, self::HOME_SET_COUNT);
        $prevVideoKeys = self::homeSetVideoKeys($wsId);
        $items = []; $accounts = [];
        foreach ($chosen as $c) {
            $videos = is_array($c['profile']['videos'] ?? null) ? $c['profile']['videos'] : [];
            $pool = [];
            foreach ($videos as $i => $v) {
                if (!is_array($v) || !empty($v['is_photo'])) continue; // fix257 images nahi
                if ((float)($v['duration_s'] ?? 0) <= 0 && (string)($v['local_path'] ?? '') === '' && empty($v['play_urls'])) continue;
                $key = PoolService::videoKey($v);
                if ($key === '') continue;
                $pool[] = ['index' => (int)$i, 'video' => $v, 'used' => isset($prevVideoKeys[$key])];
            }
            if ($pool === []) continue;
            $freshPool = array_values(array_filter($pool, fn($p) => !$p['used']));
            $pickFrom = $freshPool !== [] ? $freshPool : $pool;
            $pick = $pickFrom[array_rand($pickFrom)];
            $items[] = self::itemFromVideo($c['profile'], $pick['video'], $pick['index'], false);
            $accounts[] = $c['username'];
        }
        if ($items === []) return null;
        $setEnd = date('Y-m-d', strtotime($day . ' +' . (self::HOME_SET_DAYS - 1) . ' days'));
        $pdo = Database::pdo();
        // fix254: persist best-effort — writer lock ho to bhi picked
        // set in-memory serve hoga (neeche fallback), fatal kabhi nahi.
        self::bestEffortWrite(static function () use ($pdo, $wsId, $day, $setEnd, $accounts, $items): void {
            $pdo->prepare(
                'INSERT OR IGNORE INTO feed_home_sets (workspace_id, set_start, set_end, accounts, payload) VALUES (?,?,?,?,?)')
                ->execute([$wsId, $day, $setEnd, json_encode($accounts), json_encode($items)]);
        }, 'home set pick');
        $st = $pdo->prepare(
            'SELECT * FROM feed_home_sets WHERE workspace_id=? AND set_start=?');
        $st->execute([$wsId, $day]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        $st->closeCursor(); // fix254 shared lock release
        if ($row === false) {
            // fix254: lock ki wajah se persist nahi hua — picked items
            // phir bhi serve karo; agli visit persist kar legi.
            return ['id' => 0, 'workspace_id' => $wsId, 'set_start' => $day,
                'set_end' => $setEnd, 'accounts' => $accounts, 'items' => $items];
        }
        $row['accounts'] = json_decode((string)($row['accounts'] ?? ''), true) ?: [];
        $row['items'] = json_decode((string)($row['payload'] ?? ''), true) ?: [];
        return $row;
    }

    /** The ACTIVE Home set for $day (rotates when the stored set is
        expired: $day is past set_end). Returns the decoded row or
        null when no pool account has a fetched profile yet (honest
        empty — the feed is short, never padded). */
    public static function activeHomeSet(int $wsId, ?string $day = null): ?array {
        $day ??= date('Y-m-d');
        // fix358: installed daily bundle hi live set hai — mismatch
        // recover karo, phir heal/topUp/sanitize ke baghair wahi
        // items serve karo (sirf own/photo usable filter).
        if (class_exists('DailyHomeService')) {
            $fx358Row = DailyHomeService::ensureInstalledLive($wsId);
            if ($fx358Row !== null) {
                $fx358Row['items'] = self::usableHomeItems(
                    is_array($fx358Row['items'] ?? null) ? $fx358Row['items'] : [], $wsId);
                $fx358Acc = [];
                foreach ($fx358Row['items'] as $fx358It) {
                    $fx358U = strtolower(trim((string)($fx358It['author_username'] ?? '')));
                    if ($fx358U !== '' && !in_array($fx358U, $fx358Acc, true)) $fx358Acc[] = $fx358U;
                }
                $fx358Row['accounts'] = $fx358Acc;
                return $fx358Row;
            }
        }
        $row = self::homeSetRowFor($wsId, $day);
        if ($row !== null && ($row['items'] ?? []) !== []) {
            // fix244: invalid/placeholder items set ko full nahi
            // banate - pehle sanitize, phir room ho to top-up.
            $usable = self::usableHomeItems(is_array($row['items'] ?? null) ? $row['items'] : [], $wsId);
            if (count($usable) !== count($row['items'])) {
                $accounts = [];
                foreach ($usable as $it) {
                    $u = strtolower(trim((string)($it['author_username'] ?? '')));
                    if ($u !== '' && !in_array($u, $accounts, true)) $accounts[] = $u;
                }
                $sanId = (int)$row['id'];
                self::bestEffortWrite(static function () use ($accounts, $usable, $sanId): void {
                    Database::pdo()->prepare('UPDATE feed_home_sets SET accounts=?, payload=? WHERE id=?')
                        ->execute([json_encode($accounts), json_encode(array_values($usable)), $sanId]);
                }, 'home set sanitize'); // fix254 lock par fatal nahi, in-memory saaf set serve
                $row['accounts'] = $accounts;
                $row['items'] = array_values($usable);
                self::bestEffortWrite(static function () use ($wsId, $day): void {
                    self::invalidateToday($wsId, $day);
                }, 'home set sanitize invalidate');
            }
            if ($row['items'] === []) return self::topUpHomeSet($wsId, $row); // fix244 empty row top-up se bhare, INSERT OR IGNORE wali empty row wapas nahi
            // A set with room grows when a NEW pool account is
            // fetched mid-week (topUpHomeSet below) — the stored
            // items are never re-picked, only appended to.
            return self::topUpHomeSet($wsId, $row);
        }
        // fix270: purana bundle tab tak live jab tak daily worker
        // naye verified 15 atomic install na kare — expired set
        // khud re-pick/gradual replace kabhi nahi.
        $latest = self::latestHomeSetRow($wsId);
        if ($latest !== null && count(self::usableHomeItems(is_array($latest['items'] ?? null) ? $latest['items'] : [], $wsId)) >= 5) {
            $latest['items'] = self::usableHomeItems($latest['items'], $wsId);
            return self::healHomeSetPlayable($wsId, $latest);
        }
        return self::pickHomeSet($wsId, $day, $latest);
    }

    /** fix257: item asal mein play hoga ya nahi — sirf local file
        on-disk proof hai. video_id/video_url/play_urls honay par bhi
        CDN expire ho sakta hai (live FRANCE 24 "Unable to play
        media"): usableHomeItems usay playable count karta tha, is
        liye 1-video set heal hi nahi hota tha. */
    private static function itemPlayableOnDisk(array $it): bool {
        $local = (string)($it['local_path'] ?? '');
        if ($local === '' || !str_starts_with($local, '/storage/profile-videos/')) return false;
        $fname = substr($local, strlen('/storage/profile-videos/'));
        // fix358: itemComplete jaisa hi check (basename file) —
        // regex se asal on-disk file unplayable ginna heal ko
        // daily set badalnay par majboor karta tha.
        return $fname !== '' && $fname === basename($fname)
            && is_file(Backup::videosDir() . '/' . $fname)
            && (int)@filesize(Backup::videosDir() . '/' . $fname) > 0;
    }

    private static function playableCount(array $items): int {
        $n = 0;
        foreach ($items as $it) if (is_array($it) && self::itemPlayableOnDisk($it)) $n++;
        return $n;
    }

    /** fix259: music disc asal mein dikhega ya blank grey rahega —
        local cover file maujood ho ya real remote music_cover ho.
        Dono na hon to blank disc (live Arnaldo Mangini). Fake/avatar/
        video-cover fallback kabhi nahi. */
    private static function itemHasMusicCover(array $it): bool {
        $path = (string)($it['music_cover_path'] ?? '');
        if ($path !== '' && thumb_src($path) !== '') return true;
        return trim((string)($it['music_cover'] ?? '')) !== '';
    }

    private static function blankDiscCount(array $items): int {
        $n = 0;
        foreach ($items as $it) if (is_array($it) && !self::itemHasMusicCover($it)) $n++;
        return $n;
    }

    /** fix259: healed set persist + day-cache invalidate + backup.
        Writer lock par best-effort (fix254): in-memory healed set
        serve hoga, agli visit dobara persist try karegi. */
    private static function persistHealedSet(int $wsId, array $row, array $merged, string $label): bool {
        $accounts = [];
        foreach ($merged as $it) {
            $u = strtolower(trim((string)($it['author_username'] ?? '')));
            if ($u !== '' && !in_array($u, $accounts, true)) $accounts[] = $u;
        }
        $rowId = (int)($row['id'] ?? 0);
        $start = (string)($row['set_start'] ?? date('Y-m-d'));
        $end = (string)($row['set_end'] ?? date('Y-m-d', strtotime($start . ' +' . (self::HOME_SET_DAYS - 1) . ' days')));
        $persisted = self::bestEffortWrite(static function () use ($wsId, $rowId, $start, $end, $accounts, $merged): void {
            if ($rowId > 0) {
                Database::pdo()->prepare('UPDATE feed_home_sets SET accounts=?, payload=? WHERE id=?')
                    ->execute([json_encode($accounts), json_encode(array_values($merged)), $rowId]);
            } else {
                Database::pdo()->prepare(
                    'INSERT INTO feed_home_sets (workspace_id, set_start, set_end, accounts, payload) VALUES (?,?,?,?,?)
                     ON CONFLICT(workspace_id, set_start) DO UPDATE SET
                     set_end=excluded.set_end, accounts=excluded.accounts, payload=excluded.payload')
                    ->execute([$wsId, $start, $end, json_encode($accounts), json_encode(array_values($merged))]);
            }
        }, $label);
        self::bestEffortWrite(static function () use ($wsId, $start): void {
            self::invalidateToday($wsId, $start);
            self::invalidateToday($wsId, date('Y-m-d'));
        }, $label . ' invalidate');
        if ($persisted) {
            self::$lastHealChanged = true;
            try { Backup::requestBackup(); } catch (Throwable) {}
        }
        return $persisted;
    }

    /** fix259 LAST fixing: blank music disc set mein na rahe.
        Pehle stored exact-video/music-id/title candidate se real
        cover (refreshMusicCovers; TikWM heal warm-up mein pehle se
        hai). Phir bhi blank ho to usi position par stored playable
        full-cover (music cover + video cover + avatar) candidate
        replace — baaki items/order bilkul untouched, fake cover
        kabhi nahi. Candidate na mile to item waisa hi (warm-up
        TikWM retry jaari, jhooti image nahi).
        Returns [items, changed]. */
    private static function healBlankDiscItems(int $wsId, array $items): array {
        if (self::blankDiscCount($items) === 0) return [$items, false];
        $refreshed = self::refreshMusicCovers($wsId, $items);
        $changed = $refreshed !== $items;
        $items = $refreshed;
        $blankAt = [];
        foreach ($items as $i => $it) if (!self::itemHasMusicCover($it)) $blankAt[] = $i;
        if ($blankAt === []) return [$items, $changed];
        $exclude = [];
        foreach ($items as $it) {
            foreach ([(string)($it['video_id'] ?? ''), (string)($it['video_url'] ?? '')] as $k)
                if ($k !== '') $exclude[$k] = true;
        }
        $cands = self::storedHealCandidates($wsId, $exclude,
            max(self::HOME_SET_COUNT, count($blankAt) * 3), true, true);
        // Full-cover pehle: playable + music cover + video cover + avatar.
        $full = array_values(array_filter($cands, fn($it) =>
            (string)($it['cover'] ?? '') !== '' && (string)($it['author_avatar'] ?? '') !== ''));
        $rest = array_values(array_filter($cands, fn($it) =>
            (string)($it['cover'] ?? '') === '' || (string)($it['author_avatar'] ?? '') === ''));
        $pool = array_merge($full, $rest);
        foreach ($blankAt as $i) {
            if ($pool === []) break;
            $items[$i] = array_shift($pool); // usi position par replace
            $changed = true;
        }
        return [array_values($items), $changed];
    }

    /** fix257: doosre workspace ka candidate profile current mein
        clone (missing ho tab hi; existing kabhi overwrite nahi) —
        canonical data first response par kaam aaye, re-fetch nahi. */
    private static function cloneProfileInto(int $wsId, array $p): ?array {
        $uid = self::readyUserId($wsId, 0);
        if ($uid <= 0) return null;
        $pdo = Database::pdo();
        $cols = [];
        try {
            foreach ($pdo->query('PRAGMA table_info(profiles)')->fetchAll(PDO::FETCH_ASSOC) as $c) {
                if (($c['name'] ?? '') !== 'id') $cols[] = (string)$c['name'];
            }
        } catch (Throwable) { return null; }
        if ($cols === []) return null;
        $vals = [];
        foreach ($cols as $c) {
            $vals[] = $c === 'workspace_id' ? $wsId
                : ($c === 'user_id' ? $uid
                : ($c === 'videos' ? (is_string($p['videos'] ?? null) ? $p['videos'] : json_encode($p['videos'] ?? []))
                : ($p[$c] ?? null)));
        }
        // fix254: clone write bhi best-effort — writer lock par Home
        // fatal/hang kabhi nahi, candidate item phir bhi serve hoga.
        $newId = 0;
        $ok = self::bestEffortWrite(static function () use ($pdo, $cols, $vals, &$newId): void {
            $pdo->prepare('INSERT INTO profiles (' . implode(',', $cols) . ') VALUES ('
                . implode(',', array_fill(0, count($cols), '?')) . ')')->execute($vals);
            $newId = (int)$pdo->lastInsertId();
        }, 'heal257 profile clone');
        if (!$ok || $newId <= 0) return null;
        $p['id'] = $newId;
        $p['workspace_id'] = $wsId;
        self::clearAllProfilesCache();
        return $p;
    }

    /** fix257: stored candidates — current workspace ke saaray
        non-own profiles (pool pehle), phir doosre workspaces
        (canonical). Sirf active-pool-naye-account wali purani top-up
        restored snapshot par fail thi: set mein FRANCE 24 tha, baaki
        stored profiles ya to pool-status/settings se bahar thay ya
        unki doosri videos kabhi consider hi nahi hoti theen.
        Playable-on-disk + full data (avatar/cover/music cover) pehle,
        distinct account pehle, phir usi account ki aur videos —
        taake pehli response par hi 5-10 scrollable playable hon. */
    private static function storedHealCandidates(int $wsId, array $excludeKeys, int $limit = 10, bool $playableOnly = false, bool $requireMusicCover = false): array {
        $poolUsers = [];
        foreach (PoolService::ACCOUNTS as [$u]) $poolUsers[strtolower($u)] = true;
        try {
            $st = Database::pdo()->prepare(
                "SELECT username FROM feed_pool WHERE workspace_id=? AND status='active'");
            $st->execute([$wsId]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $u) $poolUsers[strtolower((string)$u)] = true;
        } catch (Throwable) {}
        $settings = self::profileSettings($wsId);
        $profiles = [];
        foreach (self::allProfiles($wsId) as $p) $profiles[] = [$wsId, $p];
        $currentByUser = [];
        foreach (self::allProfiles($wsId) as $p) {
            $currentByUser[strtolower(trim((string)($p['username'] ?? '')))] = $p;
        }
        $cands = [];
        foreach ($profiles as [$srcWs, $p]) {
            $u = strtolower(trim((string)($p['username'] ?? '')));
            // fix354: own fetched profile heal candidate kabhi nahi.
            if ($u === '' || $u === 'vaultclips9' || self::isOwnUsername($wsId, $u, (int)$p['id'])) continue;
            if ($srcWs === $wsId) {
                $s = $settings[(int)$p['id']] ?? ['include_home' => true];
                if (empty($s['include_home'])) continue;
            }
            $videos = is_array($p['videos'] ?? null) ? $p['videos'] : [];
            foreach ($videos as $i => $v) {
                if (!is_array($v) || !empty($v['is_photo'])) continue;
                if ((float)($v['duration_s'] ?? 0) <= 0
                    && (string)($v['local_path'] ?? '') === ''
                    && empty($v['play_urls'])) continue; // static/image post
                $key = PoolService::videoKey($v);
                if ($key === '' || isset($excludeKeys[$key])) continue;
                $item = self::itemFromVideo($p, $v, (int)$i, false);
                $item = self::refreshLocalPaths($wsId, [$item])[0];
                $score = 0;
                if (($item['author_avatar'] ?? '') !== '') $score += 2;
                if (($item['cover'] ?? '') !== '') $score += 2;
                if (($item['music_cover_path'] ?? '') !== '' || ($item['music_cover'] ?? '') !== '') $score += 2;
                if (($item['music'] ?? '') !== '') $score++;
                if (($item['title'] ?? '') !== '') $score++;
                if ($playableOnly && !self::itemPlayableOnDisk($item)) continue;
                // fix259: blank-disc replacement candidate ka disc
                // cover asal mein maujood ho — blank se blank replace
                // kabhi nahi.
                if ($requireMusicCover && !self::itemHasMusicCover($item)) continue;
                $cands[] = ['item' => $item, 'username' => $u, 'src_ws' => $srcWs,
                    'profile' => $p, 'playable' => self::itemPlayableOnDisk($item),
                    'pool' => isset($poolUsers[$u]), 'score' => $score,
                    'pid' => (int)$p['id'], 'index' => (int)$i, 'key' => $key];
            }
        }
        usort($cands, static function (array $a, array $b) use ($wsId): int {
            return [$b['playable'], $b['pool'], $b['src_ws'] === $wsId, $b['score'], $b['pid'], -$b['index']]
                <=> [$a['playable'], $a['pool'], $a['src_ws'] === $wsId, $a['score'], $a['pid'], -$a['index']];
        });
        // Selection: distinct account pehle, phir baaki videos.
        $picked = []; $seenKey = []; $seenUser = [];
        foreach ([true, false] as $distinctPass) {
            foreach ($cands as $c) {
                if (isset($seenKey[$c['key']])) continue;
                if ($distinctPass && isset($seenUser[$c['username']])) continue;
                $seenKey[$c['key']] = true;
                $seenUser[$c['username']] = true;
                $picked[] = $c;
                if (count($picked) >= $limit) break 2;
            }
        }
        // Doosre workspace ke picked profiles clone/remap karo taake
        // profile_id current workspace ka ho (player/Profile sahi).
        $out = [];
        foreach ($picked as $c) {
            $item = $c['item'];
            if ($c['src_ws'] !== $wsId) {
                $cur = $currentByUser[$c['username']] ?? null;
                if ($cur === null) {
                    $cur = self::cloneProfileInto($wsId, $c['profile']);
                    if ($cur !== null) $currentByUser[$c['username']] = $cur;
                }
                if ($cur !== null) $item['profile_id'] = (int)$cur['id'];
            }
            $out[] = $item;
        }
        return $out;
    }

    /** fix257: set <5 ho ya playable-on-disk <5 ho to stored
        candidates se pehli response se pehle heal — playable existing
        pehle (order waisa), phir playable candidates, phir baaki.
        Persist + feed_days invalidate; backup ensureAlwaysReady
        request karta hai ($lastHealChanged). Koi stored candidate na
        ho to set waisa hi (queue/warm-up async, fake kabhi nahi). */
    private static function healHomeSetPlayable(int $wsId, array $row): array {
        // fix358: installed daily set heal se kabhi replace nahi —
        // sirf disc cover in-place refresh, accounts/videos wahi.
        if (class_exists('DailyHomeService')) {
            $fx358Prot = DailyHomeService::protectedInstalled($wsId);
            if ($fx358Prot !== null
                && (string)($row['set_start'] ?? '') === $fx358Prot['set_start']) {
                $row['items'] = array_values(self::refreshMusicCovers($wsId,
                    self::usableHomeItems(is_array($row['items'] ?? null) ? $row['items'] : [], $wsId)));
                return $row;
            }
        }
        $items = self::usableHomeItems(is_array($row['items'] ?? null) ? $row['items'] : [], $wsId);
        $items = self::refreshLocalPaths($wsId, $items);
        $playable = self::playableCount($items);
        $hasPhoto = false;
        foreach ($items as $it) if (!empty($it['is_photo'])) { $hasPhoto = true; break; }
        if (!$hasPhoto && count($items) >= 5 && $playable >= 5) {
            // fix259: playable full set mein bhi blank music disc ho
            // sakta hai (live 10 playable, 1 blank) — pehle cover
            // heal/replace, phir persist+backup. Blank na ho to set
            // bilkul untouched (locked).
            [$items, $discChanged] = self::healBlankDiscItems($wsId, $items);
            if ($discChanged) self::persistHealedSet($wsId, $row, $items, 'home set heal259 disc');
            $row['items'] = array_values($items);
            return $row;
        }
        $exclude = [];
        foreach ($items as $it) {
            $k = (string)($it['video_id'] ?? '');
            if ($k === '') $k = (string)($it['video_url'] ?? '');
            if ($k !== '') $exclude[$k] = true;
        }
        // fix257: count>=5 par sirf playable candidates (unplayable se
        // set churn/clone kabhi nahi — already-fixed set safe); count<5
        // par playable pehle, phir stored unplayable se scrollable top-up.
        $cands = count($items) >= 5
            ? self::storedHealCandidates($wsId, $exclude, self::HOME_SET_COUNT - $playable, true)
            : self::storedHealCandidates($wsId, $exclude, self::HOME_SET_COUNT - count($items), false);
        if ($cands === []) { $row['items'] = array_values($items); return $row; }
        $playExisting = array_values(array_filter($items, fn($it) => self::itemPlayableOnDisk($it)));
        $unplayExisting = array_values(array_filter($items, fn($it) => !self::itemPlayableOnDisk($it)));
        $playCands = array_values(array_filter($cands, fn($it) => self::itemPlayableOnDisk($it)));
        $unplayCands = array_values(array_filter($cands, fn($it) => !self::itemPlayableOnDisk($it)));
        // fix257 live: FRANCE 24 static/image post tha, video element
        // hi nahi — playable candidates kaafi hon to photo/static item
        // set mein na rahe (playable count mein kabhi tha hi nahi).
        $unplayExisting = array_values(array_filter($unplayExisting,
            fn($it) => empty($it['is_photo'])));
        $merged = array_slice(self::dedupeItems(
            array_merge($playExisting, $playCands, $unplayExisting, $unplayCands), false),
            0, self::HOME_SET_COUNT);
        if (count($merged) <= count($items) && self::playableCount($merged) <= $playable) {
            // fix259: merge behtar na ho tab bhi blank disc heal try.
            [$items, $discChanged] = self::healBlankDiscItems($wsId, $items);
            if ($discChanged) self::persistHealedSet($wsId, $row, $items, 'home set heal259 disc');
            $row['items'] = array_values($items);
            return $row;
        }
        // fix259: merged set mein blank disc na jaye.
        [$merged] = self::healBlankDiscItems($wsId, $merged);
        self::persistHealedSet($wsId, $row, $merged, 'home set heal257');
        $accounts = [];
        foreach ($merged as $it) {
            $u = strtolower(trim((string)($it['author_username'] ?? '')));
            if ($u !== '' && !in_array($u, $accounts, true)) $accounts[] = $u;
        }
        $row['accounts'] = $accounts;
        $row['items'] = array_values($merged);
        return $row;
    }

    /** Append newly-eligible pool accounts to an under-full set
        (fewer than HOME_SET_COUNT items) — a pool account fetched
        mid-week (auto-generate) enters the feed instead of waiting
        for next week's rotation, and a fresh install's feed fills up
        as the 29 pool jobs complete. The stored items/accounts are
        untouched (only appended to, up to 10); a full set is
        returned unchanged, so the set never re-picks within the
        week. Returns the (possibly grown) decoded row. */
    private static function topUpHomeSet(int $wsId, array $row): array {
        // fix358: installed daily set top-up se bhi nahi badlega.
        if (class_exists('DailyHomeService')) {
            $fx358Prot = DailyHomeService::protectedInstalled($wsId);
            if ($fx358Prot !== null
                && (string)($row['set_start'] ?? '') === $fx358Prot['set_start'])
                return self::healHomeSetPlayable($wsId, $row);
        }
        $items = is_array($row['items'] ?? null) ? $row['items'] : [];
        // fix257: full count bhi heal maang sakta hai (10 items lekin
        // playable-on-disk <5 = scroll/play fail) — heal khud decide
        // karta hai, healthy set untouched wapas aata hai.
        if (count($items) >= 5) return self::healHomeSetPlayable($wsId, $row); // fix270 gradual top-up nahi, daily atomic swap hi
        $inSet = array_map('strval', is_array($row['accounts'] ?? null) ? $row['accounts'] : []);
        $settings = self::profileSettings($wsId);
        $fresh = [];
        foreach (PoolService::activeAccounts($wsId) as $acc) {
            $username = strtolower((string)($acc['username'] ?? ''));
            if ($username === '' || in_array($username, $inSet, true) || self::isOwnUsername($wsId, $username)) continue; // fix354
            $profile = PoolService::freshestProfileWithRealVideoFor($wsId, $username);
            if ($profile === null) continue;
            $pid = (int)$profile['id'];
            $s = $settings[$pid] ?? ['include_home' => true, 'include_friends' => true, 'friends_status' => 'suggested'];
            if (!$s['include_home']) continue;
            $videos = is_array($profile['videos'] ?? null) ? $profile['videos'] : [];
            $pool = [];
            foreach ($videos as $i => $v) {
                if (!is_array($v) || !empty($v['is_photo'])) continue; // fix257 images nahi
                if ((float)($v['duration_s'] ?? 0) <= 0 && (string)($v['local_path'] ?? '') === '' && empty($v['play_urls'])) continue;
                if (PoolService::videoKey($v) === '') continue;
                $pool[] = ['index' => (int)$i, 'video' => $v];
            }
            if ($pool === []) continue;
            $pick = $pool[array_rand($pool)];
            $fresh[] = ['item' => self::itemFromVideo($profile, $pick['video'], $pick['index'], false), 'username' => $username];
        }
        if ($fresh === []) return self::healHomeSetPlayable($wsId, $row); // fix257 stored candidates
        shuffle($fresh);
        $room = self::HOME_SET_COUNT - count($items);
        foreach (array_slice($fresh, 0, $room) as $a) {
            $items[] = $a['item'];
            $inSet[] = $a['username'];
        }
        $topId = (int)$row['id'];
        self::bestEffortWrite(static function () use ($inSet, $items, $topId): void {
            Database::pdo()->prepare(
                'UPDATE feed_home_sets SET accounts=?, payload=? WHERE id=?')
                ->execute([json_encode($inSet), json_encode(array_values($items)), $topId]);
        }, 'home set top-up'); // fix254 lock par fatal nahi, grown set in-memory serve
        $row['accounts'] = $inSet;
        $row['items'] = array_values($items);
        return self::healHomeSetPlayable($wsId, $row); // fix257 playable<5 to stored heal
    }

    /** Current Home set summary (Admin page / tests): count, week
        range, accounts. */
    public static function homeSetInfo(int $wsId, ?string $day = null): array {
        $day ??= date('Y-m-d');
        $set = self::activeHomeSet($wsId, $day);
        if ($set === null) return ['count' => 0, 'accounts' => [], 'set_start' => '', 'set_end' => ''];
        return [
            'count' => count(is_array($set['items'] ?? null) ? $set['items'] : []),
            'accounts' => is_array($set['accounts'] ?? null) ? $set['accounts'] : [],
            'set_start' => (string)($set['set_start'] ?? ''),
            'set_end' => (string)($set['set_end'] ?? ''),
        ];
    }

    /** fix67 — shuffle the CURRENT Home set's order (the set's 10
     * videos/accounts are UNCHANGED — only their order moves, so the
     * bottom reel can land on top and the top reel in the middle).
     * Called on EVERY profile fetch completion
     * (FetchJobService::runJob, after complete()) and by the Admin
     * re-shuffle buttons. The Home videos are NOT re-downloaded —
     * only the stored order changes — and the day's feed_days rows
     * are invalidated so the next Home/Friends view rebuilds in the
     * new order. Returns false when there is no set (yet) or fewer
     * than 2 videos to order. Never throws (the runJob hook also
     * guards it — a shuffle must never fail a completed fetch). */
    public static function shuffleHomeFeedOrder(int $wsId, ?string $day = null): bool {
        $day ??= date('Y-m-d');
        try {
            $set = self::activeHomeSet($wsId, $day);
            if ($set === null) return false;
            $items = is_array($set['items'] ?? null) ? $set['items'] : [];
            if (count($items) < 2) return false;
            $before = array_column($items, 'video_id');
            $after = $items;
            // A random shuffle can (rarely) return the same order —
            // retry so the user SEES a different order after every
            // fetch.
            for ($attempt = 0; $attempt < 5; $attempt++) {
                shuffle($after);
                if (array_column($after, 'video_id') !== $before) break;
            }
            if (array_column($after, 'video_id') === $before) return false;
            Database::pdo()->prepare(
                'UPDATE feed_home_sets SET payload=? WHERE id=?')
                ->execute([json_encode(array_values($after)), (int)$set['id']]);
            // The stored feed_days rows bake the old order — drop
            // them so the next view rebuilds from the set (the set
            // itself is untouched by invalidateToday).
            self::invalidateToday($wsId, $day);
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Build one day's pick from the ACTIVE weekly Home set (fix67).
     * Home = the set's 10 items in stored order; Friends = the SAME
     * 10 items (same set, same order) — there is no separate Friends
     * set. The per-kind settings still drive the friends
     * is_followed flag, but they do NOT filter the set (the picker
     * already excluded include_home=false accounts, and filtering
     * Friends would break the "same 10" rule). $salt is kept for
     * signature compatibility (regenerateDay stores a fresh one) —
     * the set itself does not depend on it. A missing set means an
     * EMPTY feed (honest — never padded with own videos, fix38).
     */
    public static function buildDay(int $wsId, string $kind, string $day, string $salt): array {
        $kind = $kind === 'friends' ? 'friends' : 'home';
        $settings = self::profileSettings($wsId);
        $set = self::activeHomeSet($wsId, $day);
        if ($set === null) return [];
        $take = [];
        foreach (self::usableHomeItems(is_array($set['items'] ?? null) ? $set['items'] : [], $wsId) as $pick) {
            if (!is_array($pick)) continue;
            $pid = (int)($pick['profile_id'] ?? 0);
            // No saved row yet = suggested (matches the Admin page
            // default and the Follow/Not-interested helpers).
            $s = $settings[$pid] ?? ['include_home' => true, 'include_friends' => true, 'friends_status' => 'suggested'];
            $pick['is_followed'] = $kind === 'friends'
                && ($s['friends_status'] === 'followed'
                    || self::isOwnUsername($wsId, (string)($pick['author_username'] ?? ''), $pid)); // fix354
            $take[] = $pick;
        }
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
