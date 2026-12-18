<?php
declare(strict_types=1);
// fix270/271/272: daily 06:00-08:00 PKT Home/Friends bundle.
// fix271: first window failed live (old 10 kept): sequential fetch
// discarded incomplete progress, retry restarted from zero and the
// 08:00 cutoff stopped it. Now partial progress persists same-day,
// complete fetched candidates are reused first, only missing are
// fetched, and an incomplete today retries after 08:00 until done.
// fix272: 2026-12-18 live still old 10 after 08:57 Home opens —
// fix271's after-08 retry required state date/partial_date = today,
// but that state lives only in the ephemeral DB (saveState bypasses
// backup) and the 08:55 redeploy restored an older DB without it,
// so due() was false all day and no worker ever spawned. Now any
// day not yet done is due from 06:00 PKT onwards (window missed or
// state lost still retries same day until the 15 install).
// Exactly 15 NEW playable videos, 15 different European accounts,
// one each. The old bundle stays live until the new 15 are complete
// and verified; only then one atomic swap replaces it. Failure keeps
// the old bundle and retries inside the window. No paid service:
// existing light Apify (monthly ledger cap) + free TikWM fallback.
final class DailyHomeService {
    // fix272: test seam (FeedWarmupService pattern) — the suite
    // drives ensureAlwaysReady() and must never spawn a real
    // fetching worker; production default stays enabled.
    public static bool $spawnDisabled = false;
    public const COUNT = 15;
    public const TZ = 'Asia/Karachi';
    public const WINDOW_START_HOUR = 6;
    public const WINDOW_END_HOUR = 8;
    public const RETRY_COOLDOWN_SECONDS = 600;
    // Verified European pool accounts (existing PoolService seed).
    public const EUROPEAN_ACCOUNTS = [
        'europe1','adorable_caro','elisehoogerdijk','arnaldomangini',
        'paky__official','ornellazocco26','bbcnews','skynews','dailymail',
        'gbnews','thesun','itvnews','thetimes','dwnews','tagesschau',
        'france24','elpais','bild','ladbible','bundesliga','seriea',
        'ligue1','tiboinshape',
    ];

    public static function nowPkt(?int $ts = null): DateTimeImmutable {
        return (new DateTimeImmutable('@' . ($ts ?? time())))
            ->setTimezone(new DateTimeZone(self::TZ));
    }
    public static function inWindow(?int $ts = null): bool {
        $h = (int)self::nowPkt($ts)->format('G');
        return $h >= self::WINDOW_START_HOUR && $h < self::WINDOW_END_HOUR;
    }
    public static function todayPkt(?int $ts = null): string {
        return self::nowPkt($ts)->format('Y-m-d');
    }
    private static function stateKey(int $wsId): string { return 'fix270_daily_home_' . $wsId; }
    public static function state(int $wsId): array {
        $raw = Settings::get(self::stateKey($wsId));
        $d = $raw !== '' ? json_decode($raw, true) : null;
        return is_array($d) ? $d : [];
    }
    private static function saveState(int $wsId, array $patch): void {
        // Direct settings write without Settings::set backup spam;
        // bundle swap itself requests backup once.
        Settings::ensure();
        $next = array_merge(self::state($wsId), $patch);
        Database::pdo()->prepare(
            "INSERT INTO settings (key,value,updated_at) VALUES (?,?,datetime('now'))
             ON CONFLICT(key) DO UPDATE SET value=excluded.value, updated_at=datetime('now')")
            ->execute([self::stateKey($wsId), json_encode($next)]);
    }
    public static function due(int $wsId, ?int $ts = null): bool {
        $s = self::state($wsId);
        $today = self::todayPkt($ts);
        if (($s['done_date'] ?? '') === $today) return false;
        // fix272: due from 06:00 PKT until today's 15 are done —
        // no started-today requirement (state can be lost on
        // redeploy/restore, and a missed 06-08 window must not
        // kill the whole day). Before 06:00 never.
        if ((int)self::nowPkt($ts)->format('G') < self::WINDOW_START_HOUR) return false;
        $last = (int)($s['last_attempt_ts'] ?? 0);
        return $last === 0 || (($ts ?? time()) - $last) >= self::RETRY_COOLDOWN_SECONDS;
    }
    /** fix271 diagnostics: one log line per state transition. */
    private static function diag(string $msg): void {
        error_log('fix272 daily ' . $msg);
    }
    /** Validate persisted partial items: complete, European,
        distinct account, not in current bundle. */
    public static function validatePartialItems(array $items, array $excludeKeys): array {
        $out = []; $used = [];
        foreach ($items as $it) {
            if (!is_array($it) || !self::itemComplete($it)) continue;
            $u = strtolower(trim((string)($it['author_username'] ?? '')));
            if ($u === '' || isset($used[$u])) continue;
            if (!in_array($u, self::EUROPEAN_ACCOUNTS, true)) continue;
            $k = (string)($it['video_id'] ?? '') !== '' ? 'id:' . $it['video_id']
                : ((string)($it['video_url'] ?? '') !== '' ? 'url:' . $it['video_url'] : '');
            if ($k !== '' && isset($excludeKeys[$k])) continue;
            $out[] = $it; $used[$u] = true;
            if (count($out) >= self::COUNT) break;
        }
        return $out;
    }
    private static function savePartial(int $wsId, string $day, array $items, array $tried): void {
        self::saveState($wsId, ['status' => 'incomplete', 'date' => $day,
            'partial_date' => $day, 'partial_items' => array_values($items),
            'partial_accounts' => array_map(
                fn($it) => strtolower((string)($it['author_username'] ?? '')), $items),
            'tried_accounts' => array_values(array_unique($tried)),
            'got' => count($items), 'last_attempt_ts' => time()]);
        self::diag('partial saved ' . count($items) . '/' . self::COUNT
            . ' accounts=' . implode(',', array_map(
                fn($it) => (string)($it['author_username'] ?? ''), $items)));
    }
    /** App-side scheduler: keepalive /login + Home/Friends/Inbox
        requests call this. Render Free has no server cron; the
        existing 10-minute keepalive ping is the clock. Spawns the
        detached worker at most once per cooldown; never blocks. */
    public static function maybeSpawn(int $wsId, int $userId = 0): bool {
        try {
            if (self::$spawnDisabled) return false;
            if ($wsId <= 0 || !self::due($wsId)) return false;
            self::saveState($wsId, ['last_attempt_ts' => time(), 'status' => 'queued',
                'date' => self::todayPkt()]);
            $php = PHP_BINARY !== '' ? PHP_BINARY : 'php';
            $log = APP_ROOT . '/storage/daily-home.log';
            $cmd = escapeshellarg($php) . ' ' . escapeshellarg(APP_ROOT . '/bin/daily-home-fetch.php')
                . ' ' . escapeshellarg((string)$wsId) . ' ' . escapeshellarg((string)$userId)
                . ' >> ' . escapeshellarg($log) . ' 2>&1 &';
            @exec($cmd, $out, $code);
            return true;
        } catch (Throwable) { return false; }
    }
    /** Canonical workspace for unauthenticated keepalive trigger:
        workspace holding the own fetched profile, else first. */
    public static function canonicalWorkspaceId(): int {
        try {
            $st = Database::pdo()->query(
                "SELECT workspace_id FROM profiles WHERE LOWER(username)='vaultclips9' ORDER BY id DESC LIMIT 1");
            $id = (int)($st->fetchColumn() ?: 0);
            if ($id > 0) return $id;
            return (int)(Database::pdo()->query('SELECT id FROM workspaces ORDER BY id ASC LIMIT 1')->fetchColumn() ?: 0);
        } catch (Throwable) { return 0; }
    }
    public static function maybeSpawnFromKeepalive(): void {
        $wsId = self::canonicalWorkspaceId();
        if ($wsId > 0) self::maybeSpawn($wsId, 0);
    }

    private static function itemComplete(array $it): bool {
        if (!empty($it['is_photo'])) return false;
        $local = (string)($it['local_path'] ?? '');
        if (!str_starts_with($local, '/storage/profile-videos/')) return false;
        $file = Backup::videosDir() . '/' . basename($local);
        if (!is_file($file) || (int)@filesize($file) <= 0) return false;
        if (trim((string)($it['author_username'] ?? '')) === '') return false;
        if (trim((string)($it['author_avatar'] ?? '')) === ''
            && trim((string)($it['author_avatar_path'] ?? '')) === '') return false;
        if (trim((string)($it['music'] ?? '')) === '') return false;
        $disc = trim((string)($it['music_cover'] ?? ''));
        $discPath = (string)($it['music_cover_path'] ?? '');
        if ($disc === '' && ($discPath === '' || thumb_src($discPath) === '')) return false;
        if (trim((string)($it['cover'] ?? '')) === ''
            && trim((string)($it['cover_path'] ?? '')) === '') return false;
        return true;
    }
    /** Pick this account's newest complete playable video not in
        the current bundle. Null = account cannot join today. */
    public static function candidateItem(int $wsId, string $username, array $excludeKeys): ?array {
        $profile = PoolService::freshestProfileWithRealVideoFor($wsId, $username);
        if ($profile === null) return null;
        $videos = is_array($profile['videos'] ?? null) ? $profile['videos'] : [];
        foreach ($videos as $i => $v) {
            if (!is_array($v) || !empty($v['is_photo'])) continue;
            $key = PoolService::videoKey($v);
            if ($key === '' || isset($excludeKeys[$key])) continue;
            $item = FeedService::itemFromVideo($profile, $v, (int)$i, false);
            if (self::itemComplete($item)) return $item;
        }
        return null;
    }
    private static function currentVideoKeys(int $wsId): array {
        $keys = [];
        try {
            $st = Database::pdo()->prepare(
                'SELECT payload FROM feed_home_sets WHERE workspace_id=? ORDER BY set_start DESC, id DESC LIMIT 1');
            $st->execute([$wsId]);
            $items = json_decode((string)($st->fetchColumn() ?: ''), true) ?: [];
            foreach ((array)$items as $it) {
                if (!is_array($it)) continue;
                $k = (string)($it['video_id'] ?? '') !== '' ? 'id:' . $it['video_id']
                    : ((string)($it['video_url'] ?? '') !== '' ? 'url:' . $it['video_url'] : '');
                if ($k !== '') $keys[$k] = true;
            }
        } catch (Throwable) {}
        return $keys;
    }
    /** Atomic swap: only a complete verified 15 may replace. */
    public static function installBundle(int $wsId, array $items, string $day): bool {
        if (count($items) !== self::COUNT) return false;
        $accounts = [];
        foreach ($items as $it) {
            if (!is_array($it) || !self::itemComplete($it)) return false;
            $u = strtolower(trim((string)($it['author_username'] ?? '')));
            if ($u === '' || in_array($u, $accounts, true)) return false;
            $accounts[] = $u;
        }
        if (count($accounts) !== self::COUNT) return false;
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'INSERT INTO feed_home_sets (workspace_id,set_start,set_end,accounts,payload)
                 VALUES (?,?,?,?,?)
                 ON CONFLICT(workspace_id,set_start) DO UPDATE SET
                   set_end=excluded.set_end, accounts=excluded.accounts, payload=excluded.payload')
                ->execute([$wsId, $day, $day, json_encode($accounts), json_encode(array_values($items))]);
            // Old bundle removed only now, after new 15 installed.
            $pdo->prepare('DELETE FROM feed_home_sets WHERE workspace_id=? AND set_start<>?')
                ->execute([$wsId, $day]);
            $pdo->prepare('DELETE FROM feed_days WHERE workspace_id=? AND day=?')
                ->execute([$wsId, $day]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('fix270 install failed: ' . $e->getMessage());
            return false;
        }
        self::saveState($wsId, ['done_date' => $day, 'status' => 'done',
            'accounts' => $accounts, 'completed_ts' => time(),
            'partial_date' => '', 'partial_items' => [], 'partial_accounts' => [],
            'tried_accounts' => [], 'got' => self::COUNT]);
        self::diag('installed 15/15 day=' . $day . ' accounts=' . implode(',', $accounts));
        try { Backup::requestBackup(); } catch (Throwable) {}
        return true;
    }
    /** Worker body. fix271 resume-first:
        1) reload today's persisted partial items (validated);
        2) reuse already-complete fetched European candidates;
        3) fetch only the missing accounts, persisting after each;
        4) no 08:00 cutoff once started — run to 15 or exhausted. */
    public static function run(int $wsId, int $userId = 0, bool $force = false): array {
        $day = self::todayPkt();
        $state = self::state($wsId);
        if (!$force && ($state['done_date'] ?? '') === $day)
            return ['ok' => true, 'reason' => 'already_done'];
        // fix272: same gate as due() — run any time from 06:00 PKT
        // until done, even if the 06-08 window was missed or the
        // started-today state was lost in a redeploy/restore.
        if (!$force && (int)self::nowPkt()->format('G') < self::WINDOW_START_HOUR)
            return ['ok' => false, 'reason' => 'outside_window'];
        PoolService::seedPool($wsId);
        $exclude = self::currentVideoKeys($wsId);
        // 1) Resume partial progress from earlier attempt today.
        $items = [];
        if (($state['partial_date'] ?? '') === $day
            && is_array($state['partial_items'] ?? null)) {
            $items = self::validatePartialItems($state['partial_items'], $exclude);
        }
        $tried = (($state['partial_date'] ?? '') === $day
            && is_array($state['tried_accounts'] ?? null))
            ? array_values(array_filter($state['tried_accounts'], 'is_string')) : [];
        $used = [];
        foreach ($items as $it) $used[strtolower((string)$it['author_username'])] = true;
        self::diag('run start day=' . $day . ' resumed=' . count($items)
            . '/' . self::COUNT . ' tried=' . count($tried)
            . ' in_window=' . (self::inWindow() ? '1' : '0'));
        $candidates = self::EUROPEAN_ACCOUNTS;
        shuffle($candidates);
        // 2) Reuse already-complete fetched candidates, no fetch.
        $reused = 0;
        foreach ($candidates as $username) {
            if (count($items) >= self::COUNT) break;
            if (isset($used[$username])) continue;
            FeedService::clearAllProfilesCache();
            $item = self::candidateItem($wsId, $username, $exclude);
            if ($item === null) continue;
            $items[] = $item; $used[$username] = true; $reused++;
            self::diag('reuse complete @' . $username . ' -> '
                . count($items) . '/' . self::COUNT);
            self::savePartial($wsId, $day, $items, $tried);
        }
        // 3) Fetch only missing: untried first, then retry tried.
        $fetchOrder = array_merge(
            array_values(array_filter($candidates,
                fn($u) => !isset($used[$u]) && !in_array($u, $tried, true))),
            array_values(array_filter($candidates,
                fn($u) => !isset($used[$u]) && in_array($u, $tried, true))));
        $fetched = 0; $failed = [];
        foreach ($fetchOrder as $username) {
            if (count($items) >= self::COUNT) break;
            if (isset($used[$username])) continue;
            $tried[] = $username; $fetched++;
            if (!FetchJobService::hasLiveJob($wsId, $username)) {
                $jobId = FetchJobService::create($wsId, $userId, $username,
                    'https://www.tiktok.com/@' . $username);
                FetchJobService::runJob($jobId);
                $job = FetchJobService::findAny($jobId);
                if (($job['status'] ?? '') === 'complete') {
                    PoolService::generateCompletedJob($wsId, $jobId);
                } else {
                    $failed[] = $username . ':' . (string)($job['status'] ?? 'unknown');
                }
            } else {
                $failed[] = $username . ':live_job';
            }
            FeedService::clearAllProfilesCache();
            $item = self::candidateItem($wsId, $username, $exclude);
            if ($item === null) {
                self::diag('fetch incomplete @' . $username . ' still '
                    . count($items) . '/' . self::COUNT);
                self::savePartial($wsId, $day, $items, $tried);
                continue;
            }
            $items[] = $item; $used[$username] = true;
            self::diag('fetched complete @' . $username . ' -> '
                . count($items) . '/' . self::COUNT);
            self::savePartial($wsId, $day, $items, $tried);
        }
        self::diag('run end got=' . count($items) . '/' . self::COUNT
            . ' reused=' . $reused . ' fetch_attempts=' . $fetched
            . ' failed=' . ($failed ? implode(',', $failed) : 'none'));
        if (count($items) !== self::COUNT) {
            self::savePartial($wsId, $day, $items, $tried);
            error_log('fix270 daily incomplete ' . count($items) . '/15 — old bundle kept');
            return ['ok' => false, 'reason' => 'incomplete', 'got' => count($items),
                'reused' => $reused, 'fetch_attempts' => $fetched];
        }
        shuffle($items);
        $ok = self::installBundle($wsId, $items, $day);
        return ['ok' => $ok, 'reason' => $ok ? 'installed' : 'install_failed',
            'got' => 15, 'reused' => $reused, 'fetch_attempts' => $fetched];
    }
}
