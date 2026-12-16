<?php
declare(strict_types=1);
// Step 9 (Inbox) — demo roster + chat threads.
//
// HONESTY BOUNDARY (binding): real TikTok DMs can NEVER be fetched by
// any API — they are private. The Inbox roster below is DEMO content
// built per the user's explicit instruction (15–20 chats whose people
// randomly change on every profile fetch) and must NEVER be presented
// as real fetched DMs. The fixed rows (Activity, System notifications,
// Message requests, the pinned GAMING groups, Clipping World and the
// other named chats) are the user's OWN inbox from his recording
// (tap-to-play-recording.mp4) — his own data, like the R37 Inspiration
// list — and the profile-based rows are derived from the system's own
// fetched profiles. The Clipping World thread is the thread documented
// in the Step 9 spec §4 (also from his recording). Everything else is
// a minimal demo thread built from the row's own preview text.
// fix239: roster har profile fetch par re-randomize NAHI hota. User
// rule hai Inbox har key/profile mein waisa hi ready rahe: existing
// roster stable hai, sirf empty roster seed hota hai, aur jab 10 pool
// contacts pehli dafa complete hon to roster ek dafa complete hota hai.
// Demo personas/unread deterministic hain.
// fix36 (2026-12-08): the profile-based rows are the feed pool's
// real contacts (PoolService::poolContacts) — one row per pool
// username, max 10, real avatar + real name, "shared a video ·
// <latest video date>". While the pool is not yet fetched, the other
// real fetched profiles top the roster up to 10 contacts (same
// "shared a video" rows, cap 2 per display name). No invented DM
// contents; a pool account with no fetched videos yet is skipped,
// never faked.
final class InboxService {
    /** Demo personas sampled into the roster (names from the user's own inbox recording). */
    private const DEMO_PERSONAS = [
        ['name' => 'Alexander', 'preview' => 'Keep chatting to unlock a St…', 'time' => 'Nov 19', 'kind' => 'initials', 'text' => 'A'],
        ['name' => 'Movies World', 'preview' => 'Keep chatting to unlock a St…', 'time' => 'Nov 19', 'kind' => 'initials', 'text' => 'M'],
        ['name' => 'TINY TALK USA', 'preview' => 'Keep chatting to unlock a Str…', 'time' => 'Nov 7', 'kind' => 'initials', 'text' => 'T'],
        ['name' => '👑 Queen alya', 'preview' => 'Say hi to 👑 Queen alya', 'time' => '', 'kind' => 'initials', 'text' => 'Q'],
        ['name' => 'user57704655144', 'preview' => 'sent a sticker', 'time' => 'Nov 3', 'kind' => 'generic', 'text' => ''],
        ['name' => 'TTV_TopG123', 'preview' => 'shared a video', 'time' => 'Oct 7', 'kind' => 'initials', 'text' => 'T'],
        ['name' => 'user85494983058', 'preview' => 'Sent', 'time' => '', 'kind' => 'generic', 'text' => ''],
        ['name' => 'Групата на тошко 🔥 5', 'preview' => 'TTV_TopG123 shared a LIVE', 'time' => '1h', 'kind' => 'initials', 'text' => 'Г', 'muted' => 1],
    ];

    /** All rows, pinned first, then by sort order. */
    public static function list(int $wsId): array {
        // s9fix (deploy #16 live gap): the roster is created only by
        // regenerateOnFetch() (a profile fetch), but the table is
        // created empty by the boot migrate — so /inbox showed "No
        // chats" until the next fetch. Lazy-seed on first view, the
        // same on-demand pattern FeedService::feedItems() uses.
        // list() must NEVER throw: it runs on every page render (the
        // nav badge reads unreadTotal, and the list page reads this),
        // so a seeding failure falls through to whatever rows exist.
        try { self::ensureSeeded($wsId); } catch (Throwable) {}
        try { return self::refreshContactAvatars($wsId, self::rowsFor($wsId)); } catch (Throwable) { return []; }
    }


    /** fix239: Inbox hamesha ready, existing roster hamesha stable.
        Empty ho to seed; 10 pool contacts complete ho jayen aur roster
        mein na hon to sirf tab complete rebuild; warna rows untouched. */
    public static function ensureReady(int $wsId): int {
        try {
            $rows = self::list($wsId);
            $contacts = PoolService::poolContacts($wsId);
            if (count($contacts) >= PoolService::CONTACT_COUNT) {
                $present = [];
                foreach ($rows as $r) {
                    if (($r['row_kind'] ?? '') === 'chat' && ($r['avatar_kind'] ?? '') === 'photo') {
                        $present[strtolower(trim((string)($r['name'] ?? '')))] = true;
                    }
                }
                $missing = 0;
                foreach ($contacts as $c) {
                    if (!isset($present[strtolower(trim((string)($c['name'] ?? '')))])) $missing++;
                }
                if ($missing > 0) {
                    self::regenerateOnFetch($wsId);
                    $rows = self::rowsFor($wsId);
                }
            }
            return count($rows);
        } catch (Throwable) {
            try { return count(self::rowsFor($wsId)); } catch (Throwable) { return 0; }
        }
    }

    /**
     * fix52 (2026-12-08) — resolve pool-contact avatars at RENDER
     * time, from the CURRENT profile rows. The roster bakes
     * avatar_url into inbox_chats at fetch time (regenerateOnFetch)
     * and list()/find() used to return the stored rows verbatim —
     * so a backfill that stored avatars AFTER the roster was built
     * never showed on /inbox: the 58/58 deploy #40 backfill stored
     * every pool avatar, but the roster still carried the empty
     * values baked at the 16:25 pool fetch, and _avatar.php rendered
     * the grey silhouette. This is the same pattern as
     * FeedService::refreshAvatars (cmpdec7 P0-3): the feed re-reads
     * avatars from the live profiles on every view, which is why
     * Home showed 15/15 photos after the same backfill while Inbox
     * showed 0/10. Matched by display name (the roster stores
     * names, not usernames): pool contacts first (each contact
     * already resolves to its profile's own avatar, else the latest
     * same-username profile), then any other fetched profile —
     * photo-carrying first, freshest wins, mirroring the roster
     * builder's ranking. In-memory only: the stored row is never
     * rewritten. Only 'photo' rows are touched (demo rows keep
     * their own initials/generic avatars), and a row whose account
     * has no current avatar keeps its stored value — never wiped
     * to empty (no_avatar stays an honest silhouette).
     */
    private static function refreshContactAvatars(int $wsId, array $rows): array {
        $byName = [];
        foreach (PoolService::poolContacts($wsId) as $c) {
            $n = strtolower(trim((string)($c['name'] ?? '')));
            $a = (string)($c['avatar'] ?? '');
            if ($n !== '' && $a !== '' && !isset($byName[$n])) $byName[$n] = $a;
        }
        foreach (FeedService::allProfiles($wsId) as $p) {
            $dn = trim((string)($p['display_name'] ?? ''));
            $n = strtolower($dn !== '' ? $dn : '@' . (string)($p['username'] ?? ''));
            if ($n === '' || isset($byName[$n])) continue;
            $a = thumb_src((string)($p['avatar_path'] ?? ''));
            if ($a === '' && (string)($p['avatar_url'] ?? '') !== '') $a = (string)$p['avatar_url'];
            if ($a === '') continue;
            // allProfiles is id ASC: overwrite, so the freshest
            // photo-carrying profile wins for the name.
            $byName[$n] = $a;
        }
        foreach ($rows as &$r) {
            if (($r['avatar_kind'] ?? '') !== 'photo') continue;
            $n = strtolower(trim((string)($r['name'] ?? '')));
            if ($n !== '' && isset($byName[$n])) $r['avatar_url'] = $byName[$n];
        }
        unset($r);
        return $rows;
    }

    /** Raw SELECT (no seeding) — the shared read behind list() and
     *  regenerateOnFetch()'s read-state scan. */
    private static function rowsFor(int $wsId): array {
        // s9corr: the order is the fixed real-TikTok order (measured
        // from the official Inbox shot) — follow → Activity → 3×
        // GAMING → System → group → Message requests — and the pin
        // icon comes from the pinned flag, NOT from the sort order.
        // (The old ORDER BY pinned-first would have put the GAMING
        // rows on top regardless of sort.)
        $st = Database::pdo()->prepare(
            'SELECT * FROM inbox_chats WHERE workspace_id=? ORDER BY sort ASC, id ASC');
        $st->execute([$wsId]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['messages'] = self::decodeMessages($r);
        }
        unset($r);
        return $rows;
    }

    /**
     * Seed the roster once, on first view, when the table is empty for
     * this workspace. Reuses regenerateOnFetch() — the roster logic
     * lives in exactly one place. Idempotent: BEGIN IMMEDIATE takes
     * the write lock first and the count is re-checked inside the
     * transaction, so two concurrent first-views cannot both insert.
     * On a truly empty table there is no read state to preserve.
     * Never throws (the caller swallows it); a lock failure just
     * means the other writer's rows appear on the next read.
     */
    private static function ensureSeeded(int $wsId): void {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT COUNT(*) FROM inbox_chats WHERE workspace_id=?');
        $st->execute([$wsId]);
        if ((int)$st->fetchColumn() > 0) return;
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $st = $pdo->prepare('SELECT COUNT(*) FROM inbox_chats WHERE workspace_id=?');
            $st->execute([$wsId]);
            if ((int)$st->fetchColumn() === 0) self::regenerateOnFetch($wsId);
            $pdo->exec('COMMIT');
        } catch (Throwable $e) {
            try { $pdo->exec('ROLLBACK'); } catch (Throwable) {}
            throw $e;
        }
    }

    public static function find(int $wsId, int $id): ?array {
        $st = Database::pdo()->prepare(
            'SELECT * FROM inbox_chats WHERE id=? AND workspace_id=?');
        $st->execute([$id, $wsId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $row['messages'] = self::decodeMessages($row);
        // fix52 — same render-time avatar refresh as list(): the
        // chat header must show the current avatar, not the value
        // baked at the last fetch. Best-effort: a refresh failure
        // falls back to the stored row, never to a crash.
        try { $row = self::refreshContactAvatars($wsId, [$row])[0]; } catch (Throwable) {}
        return $row;
    }

    public static function decodeMessages(array $row): array {
        $raw = $row['messages'] ?? '';
        if (is_array($raw)) return $raw;
        if (!is_string($raw) || trim($raw) === '') return [];
        $d = json_decode($raw, true);
        return is_array($d) ? $d : [];
    }

    /** Bottom-nav Inbox badge: "99+" when any row is 99+, else the sum (capped at 99+). */
    public static function unreadTotal(int $wsId): string {
        // fix198: Admin badge override ('' auto, '0' hide, warna fixed).
        if (class_exists('AdminControl')) {
            $override = AdminControl::text('inbox_badge_override');
            if ($override !== '') return $override === '0' ? '' : $override;
        }
        $st = Database::pdo()->prepare(
            'SELECT COALESCE(SUM(unread),0) AS total, MAX(unread) AS mx FROM inbox_chats WHERE workspace_id=?');
        $st->execute([$wsId]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        $total = (int)($r['total'] ?? 0);
        $mx = (int)($r['mx'] ?? 0);
        if ($mx >= 99 || $total >= 99) return '99+';
        if ($total <= 0) return '';
        return (string)$total;
    }

    public static function unreadLabel(int $unread): string {
        if ($unread <= 0) return '';
        if ($unread >= 99) return '99+';
        return (string)$unread;
    }

    /** Opening a chat clears its unread badge (pill rows become the camera icon, spec §3.3). */
    public static function markRead(int $wsId, int $id): bool {
        $row = self::find($wsId, $id);
        if ($row === null) return false;
        if ((int)$row['unread'] === 0 && $row['right_kind'] !== 'pill') return true;
        $right = $row['right_kind'] === 'pill' ? 'camera' : $row['right_kind'];
        Database::pdo()->prepare(
            "UPDATE inbox_chats SET unread=0, right_kind=?, updated_at=datetime('now') WHERE id=? AND workspace_id=?")
            ->execute([$right, $id, $wsId]);
        return true;
    }

    /** Append an outgoing text message to a chat (the input bar send). */
    public static function appendMessage(int $wsId, int $id, string $text): bool {
        $row = self::find($wsId, $id);
        if ($row === null) return false;
        $text = trim($text);
        if ($text === '' || mb_strlen($text) > 500) return false;
        $msgs = $row['messages'];
        $msgs[] = ['kind' => 'out', 'text' => $text];
        // The sent message becomes the row preview ("Sent" keeps the
        // recording's wording for a bare send; a text preview shows it).
        Database::pdo()->prepare(
            "UPDATE inbox_chats SET messages=?, preview=?, time='now', updated_at=datetime('now') WHERE id=? AND workspace_id=?")
            ->execute([json_encode($msgs), mb_substr($text, 0, 60), $id, $wsId]);
        return true;
    }

    /**
     * Rebuild the roster (fix239: sirf empty seed / pehli dafa 10 pool
     * contacts complete honay par; har fetch par nahi). Fixed
     * system/pinned rows stay; profile-based rows re-derive from the
     * fetched profiles; demo personas deterministic order/unread.
     * Rows the user has already read stay read when their identity
     * (name) survives the rebuild — a name shared by several rows
     * (the three GAMING rows) counts as read only when ALL of them
     * are read; Message requests is exempt, its count is the real
     * pending-requests count, not a read state.
     */
    public static function regenerateOnFetch(int $wsId): void {
        $pdo = Database::pdo();
        // s9corr: read state is per NAME — but the three GAMING rows
        // share one name, so a name counts as read only when ALL of
        // its rows are read. (The old rule — any single row at 0 —
        // let the two unread-0 GAMING rows erase the top row's count
        // on the next rebuild.)
        $read = [];
        foreach (self::rowsFor($wsId) as $r) {
            $name = (string)$r['name'];
            if (!isset($read[$name])) $read[$name] = true;
            if ((int)$r['unread'] !== 0) $read[$name] = false;
        }
        $own = FeedService::ownProfile($wsId);
        $cover = '';
        $firstVideo = null;
        if ($own !== null && !empty($own['videos']) && is_array($own['videos'])) {
            $first = $own['videos'][0];
            if (is_array($first)) {
                $firstVideo = FeedService::itemFromVideo($own, $first, 0, false);
                $cover = $firstVideo['cover'];
            }
        }
        if ($cover === '') {
            $pool = ProfileService::tempCoverPool();
            $cover = $pool !== [] ? (string)$pool[0] : '';
        }
        $rows = [];
        $sort = 0;
        $add = function (array $r) use (&$rows, &$sort, $read): void {
            $r['sort'] = ++$sort;
            // A row the user already read stays read (unread 0) —
            // EXCEPT Message requests: its count is the real number
            // of pending requests (3), not a read state, and the old
            // seed had it at 0, so the read rule would erase the new
            // "3" on the very first rebuild. (s9corr)
            if (!empty($read[(string)$r['name']]) && ($r['row_kind'] ?? '') !== 'requests') {
                $r['unread'] = 0;
                if ($r['right_kind'] === 'pill') $r['right_kind'] = 'camera';
            }
            $rows[] = $r;
        };
        // s9corr: the fixed real-TikTok order (official Inbox shot) —
        // follow → Activity → 3× GAMING → System → group → Message
        // requests → profile chats → Clipping World → demo. (The old
        // order had the pinned GAMING rows first; the pin icon still
        // comes from the pinned flag, not from the sort order.)
        // Follow notification (unread = the "16" pill, spec §3.3).
        $add(['name' => 'moeezjutt360 and 15 others', 'avatar_kind' => 'stacked', 'avatar_url' => '', 'avatar_text' => '',
            'preview' => 'started following you', 'time' => '', 'unread' => 16, 'right_kind' => 'pill',
            'row_kind' => 'follow', 'pinned' => 0, 'muted' => 0, 'online' => 0, 'live_ring' => 0, 'messages' => []]);
        // Activity hub + system (fixed).
        $add(['name' => 'Activity & new followers', 'avatar_kind' => 'activity', 'avatar_url' => '', 'avatar_text' => '',
            'preview' => 'PABLO mentioned you in a video.', 'time' => '', 'unread' => 999, 'right_kind' => 'pill',
            'row_kind' => 'activity', 'pinned' => 0, 'muted' => 0, 'online' => 0, 'live_ring' => 0, 'messages' => []]);
        // GAMING rows (spec §3.2 rows 3–5): plain grey silhouettes
        // (avatar_kind 'generic' on all three — the black gamepad
        // 'gaming' avatar is gone), NO online dot on row 1, and the
        // top row carries the unread count 12 (was 15).
        $add(['name' => 'GAMING INCENTIVE PROGRAM', 'avatar_kind' => 'generic', 'avatar_url' => '', 'avatar_text' => '',
            'preview' => 'KaeptnBaba sent a sticker', 'time' => '4d', 'unread' => 12, 'right_kind' => 'pill',
            'row_kind' => 'group', 'pinned' => 1, 'muted' => 0, 'online' => 0, 'live_ring' => 0, 'messages' => self::groupThread('KaeptnBaba sent a sticker', '4d')]);
        $add(['name' => 'GAMING INCENTIVE PROGRAM', 'avatar_kind' => 'generic', 'avatar_url' => '', 'avatar_text' => '',
            'preview' => 'User: shared a video', 'time' => 'Aug 5', 'unread' => 0, 'right_kind' => 'camera',
            'row_kind' => 'group', 'pinned' => 1, 'muted' => 0, 'online' => 0, 'live_ring' => 0, 'messages' => self::groupThread('User: shared a video', 'Aug 5')]);
        $add(['name' => 'GAMING INCENTIVE PROGRAM', 'avatar_kind' => 'generic', 'avatar_url' => '', 'avatar_text' => '',
            'preview' => 'You shared photos', 'time' => 'Jun 19', 'unread' => 0, 'right_kind' => 'none',
            'row_kind' => 'group', 'pinned' => 1, 'muted' => 0, 'online' => 0, 'live_ring' => 0, 'messages' => self::groupThread('You shared photos', 'Jun 19')]);
        $add(['name' => 'System notifications', 'avatar_kind' => 'system', 'avatar_url' => '', 'avatar_text' => '',
            'preview' => 'LIVE: Post your next video to …', 'time' => '5d', 'unread' => 0, 'right_kind' => 'dot',
            'row_kind' => 'system', 'pinned' => 0, 'muted' => 0, 'online' => 0, 'live_ring' => 0, 'messages' => []]);
        // The Cyrillic group row is FIXED here (it used to live only
        // in the demo pool, where it could appear twice / anywhere).
        $add(['name' => 'Групата на тошко 🔥 5', 'avatar_kind' => 'initials', 'avatar_url' => '', 'avatar_text' => 'Г',
            'preview' => 'TTV_TopG123 shared a LIVE', 'time' => '1h', 'unread' => 0, 'right_kind' => 'camera',
            'row_kind' => 'group', 'pinned' => 0, 'muted' => 1, 'online' => 0, 'live_ring' => 0,
            'messages' => self::simpleThread('TTV_TopG123 shared a LIVE', '1h')]);
        $add(['name' => 'Message requests', 'avatar_kind' => 'requests', 'avatar_url' => '', 'avatar_text' => '',
            'preview' => 'You have 3 requests', 'time' => '', 'unread' => 3, 'right_kind' => 'pill',
            'row_kind' => 'requests', 'pinned' => 0, 'muted' => 0, 'online' => 0, 'live_ring' => 0, 'messages' => []]);
        // fix36: 1:1 chats from the REAL fetched pool profiles — one
        // row per username, max 10, real avatar + real name, preview
        // "shared a video" + the latest video's date (no invented DM
        // contents). The old per-PROFILE rows flooded the list with
        // repeated "Vault Clips · 18 Nov" rows (every vaultclips9
        // re-fetch is a separate profile row); pool contacts are
        // deduped by username, so that repeat is gone. A pool account
        // with no fetched videos yet is skipped by poolContacts —
        // an empty row would be fake.
        // Top-up: while the pool is not yet fetched, the OTHER real
        // fetched profiles fill the roster up to 10 contacts (the old
        // per-profile rows, cap 2 per display name, photo avatar
        // first then freshest — the cmpdec7 rule), excluding any
        // username already covered by a pool contact. Once the pool
        // is fully fetched the top-up adds nothing.
        $poolContacts = PoolService::poolContacts($wsId);
        $poolUsernames = [];
        foreach ($poolContacts as $c) {
            $poolUsernames[strtolower((string)($c['username'] ?? ''))] = true;
            $add(['name' => $c['name'], 'avatar_kind' => 'photo', 'avatar_url' => $c['avatar'], 'avatar_text' => '',
                'preview' => 'shared a video', 'time' => $c['latest'], 'unread' => 0, 'right_kind' => 'camera',
                'row_kind' => 'chat', 'pinned' => 0, 'muted' => 0, 'online' => 0, 'live_ring' => 0,
                'messages' => self::simpleThread('shared a video', $c['latest'])]);
        }
        $shortfall = PoolService::CONTACT_COUNT - count($poolContacts);
        if ($shortfall > 0) {
            $profileRows = [];
            foreach (FeedService::allProfiles($wsId) as $p) {
                $un = strtolower(trim((string)($p['username'] ?? '')));
                if ($un !== '' && isset($poolUsernames[$un])) continue; // already a pool contact
                $name = (string)($p['display_name'] !== '' ? $p['display_name'] : '@' . $p['username']);
                $latest = '';
                $videos = is_array($p['videos'] ?? null) ? $p['videos'] : [];
                if ($videos !== [] && is_array($videos[0])) {
                    $latest = ProfileService::fmtTileDate(isset($videos[0]['posted_at']) ? (string)$videos[0]['posted_at'] : null);
                }
                $avatar = thumb_src((string)($p['avatar_path'] ?? ''));
                if ($avatar === '' && ($p['avatar_url'] ?? '') !== '') $avatar = (string)$p['avatar_url'];
                $profileRows[] = ['name' => $name, 'avatar_kind' => 'photo', 'avatar_url' => $avatar, 'avatar_text' => '',
                    'preview' => 'shared a video', 'time' => $latest, 'unread' => 0, 'right_kind' => 'camera',
                    'row_kind' => 'chat', 'pinned' => 0, 'muted' => 0, 'online' => 0, 'live_ring' => 0,
                    'messages' => self::simpleThread('shared a video', $latest),
                    '_pid' => (int)$p['id']];
            }
            // cmpdec7 (mismatch 5): cap each display name at 2 rows,
            // preferring a photo avatar then the freshest profile.
            $keepProfileRow = [];
            $byName = [];
            foreach ($profileRows as $i => $pr) $byName[$pr['name']][] = $i;
            foreach ($byName as $name => $idxs) {
                $ranked = $idxs;
                usort($ranked, function ($a, $b) use ($profileRows) {
                    $ha = ($profileRows[$a]['avatar_url'] ?? '') !== '' ? 1 : 0;
                    $hb = ($profileRows[$b]['avatar_url'] ?? '') !== '' ? 1 : 0;
                    if ($ha !== $hb) return $hb - $ha;
                    return $profileRows[$b]['_pid'] - $profileRows[$a]['_pid'];
                });
                foreach (array_slice($ranked, 0, 2) as $i) $keepProfileRow[$i] = true;
            }
            $added = 0;
            foreach ($profileRows as $i => $pr) {
                if ($added >= $shortfall) break;
                if (empty($keepProfileRow[$i])) continue;
                unset($pr['_pid']);
                $add($pr);
                $added++;
            }
        }
        // Clipping World — always present: its thread is the spec §4 chat.
        $add(['name' => 'Clipping World', 'avatar_kind' => 'initials', 'avatar_url' => '', 'avatar_text' => 'M',
            'preview' => 'Keep chatting to unlock a St…', 'time' => 'Nov 19', 'unread' => 5, 'right_kind' => 'pill',
            'row_kind' => 'chat', 'pinned' => 0, 'muted' => 0, 'online' => 0, 'live_ring' => 0,
            'messages' => self::clippingWorldThread($cover, $firstVideo)]);
        // Demo personas: fix239 deterministic order (har profile/key
        // mein Inbox waisa hi). The Cyrillic group is a FIXED row
        // above now — exclude it from the pool so it cannot appear
        // twice. (s9corr)
        $pool = array_values(array_filter(self::DEMO_PERSONAS,
            fn($d) => ($d['name'] ?? '') !== 'Групата на тошко 🔥 5'));
        $target = 17; // 15–20 chats; 17 keeps the list inside the target band.
        $need = max(0, $target - count($rows));
        $taken = array_slice($pool, 0, $need);
        foreach ($taken as $di => $d) {
            $unread = $di === 0 ? 2 : 0; // fix239 deterministic
            $add(['name' => $d['name'], 'avatar_kind' => $d['kind'], 'avatar_url' => '', 'avatar_text' => $d['text'],
                'preview' => $d['preview'], 'time' => $d['time'], 'unread' => $unread,
                'right_kind' => $unread > 0 ? 'pill' : 'camera',
                'row_kind' => !empty($d['muted']) ? 'group' : 'chat', 'pinned' => 0,
                'muted' => !empty($d['muted']) ? 1 : 0, 'online' => 0,
                'live_ring' => !empty($d['live_ring']) ? 1 : 0,
                'messages' => self::simpleThread($d['preview'], $d['time'])]);
        }
        $pdo->prepare('DELETE FROM inbox_chats WHERE workspace_id=?')->execute([$wsId]);
        $st = $pdo->prepare(
            'INSERT INTO inbox_chats (workspace_id, sort, name, avatar_kind, avatar_url, avatar_text,
             preview, time, unread, right_kind, row_kind, pinned, muted, online, live_ring, messages)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        foreach ($rows as $r) {
            $st->execute([$wsId, $r['sort'], $r['name'], $r['avatar_kind'], $r['avatar_url'], $r['avatar_text'],
                $r['preview'], $r['time'], (int)$r['unread'], $r['right_kind'], $r['row_kind'],
                (int)$r['pinned'], (int)$r['muted'], (int)$r['online'], (int)$r['live_ring'],
                json_encode($r['messages'])]);
        }
    }

    /** Minimal demo thread: a date separator + the preview as the last incoming message + the "Say hi" nudge. */
    public static function simpleThread(string $preview, string $time): array {
        $date = $time !== '' ? $time : 'Nov 19';
        $msgs = [['kind' => 'date', 'text' => $date . ', 10:39 AM']];
        if ($preview === 'sent a sticker') {
            $msgs[] = ['kind' => 'sticker', 'text' => 'sent a sticker'];
        } elseif ($preview === 'Sent') {
            $msgs[] = ['kind' => 'out', 'text' => 'Sent'];
        } elseif ($preview !== '') {
            $msgs[] = ['kind' => 'text', 'text' => $preview];
        }
        $msgs[] = ['kind' => 'system', 'text' => 'Keep interacting with each other to unlock a Streak 🔥', 'link' => 'Streak'];
        $msgs[] = ['kind' => 'nudge', 'text' => "It's been a while. Say hi!"];
        return $msgs;
    }

    /** Group thread: date + the preview as an incoming message + the streak system line. */
    public static function groupThread(string $preview, string $time): array {
        $date = $time !== '' ? $time : 'Nov 19';
        return [
            ['kind' => 'date', 'text' => $date . ', 10:39 AM'],
            ['kind' => 'text', 'text' => $preview],
            ['kind' => 'system', 'text' => 'Keep interacting with each other to unlock a Streak 🔥', 'link' => 'Streak'],
        ];
    }

    /**
     * The Clipping World thread, exactly as documented in the Step 9
     * spec §4 (the user's own recording): date separators, unavailable
     * shared posts, a shared video card, system lines, the "Say hi"
     * nudge and the "Hi~" ghost sticker suggestion. 'link' on a system
     * line is the substring rendered in blue. The shared video card
     * carries the own profile's first video (cover + playable URLs)
     * so the ▶ opens it inline.
     */
    public static function clippingWorldThread(string $cover, ?array $firstVideo = null): array {
        return [
            ['kind' => 'date', 'text' => 'Dec 28, 2025, 10:56 AM'],
            ['kind' => 'unavailable_post', 'author' => '@OluwaSeun 🐞'],
            ['kind' => 'unavailable_post', 'author' => '@OluwaSeun 🐞', 'avatar' => true],
            ['kind' => 'shared_video', 'cover' => $cover, 'caption' => '❤️ Saba Shami ❤️',
                'play_urls' => is_array($firstVideo['play_urls'] ?? null) ? $firstVideo['play_urls'] : [],
                'local_path' => (string)($firstVideo['local_path'] ?? '')],
            ['kind' => 'system', 'text' => 'Keep interacting with each other to unlock a Streak 🔥', 'link' => 'Streak'],
            ['kind' => 'system', 'text' => "Show your friends when you're active and see when they are too. Set activity status as visible to friends", 'link' => 'Set activity status as visible to friends'],
            ['kind' => 'system', 'text' => 'Set a wallpaper to personalise your chats', 'link' => 'Set a wallpaper to personalise your chats'],
            ['kind' => 'date', 'text' => 'Nov 19, 10:39 AM'],
            ['kind' => 'nudge', 'text' => "It's been a while. Say hi!"],
            ['kind' => 'sticker_suggestion', 'text' => 'Hi~'],
        ];
    }
}
