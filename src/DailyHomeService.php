<?php
declare(strict_types=1);
// fix279: Dec26 08:20 par sirf 11/15 new, install nahi hua.
// Sequential mehenga fetch asal wajah thi: TikWM fail par har
// (dead bhi) reserve handle Apify light minutes khata, 10 videos
// ke cover+disc, 2 files x 3 attempts x 90s, reuse stage mein
// bina cap materialize downloads, retry rounds tried dobara,
// warm sirf 3/10min aur bundle done na ho to din bhar warm band.
// Ab daily halka mode (FetchJobService env): TikWM-only pehle,
// Apify sirf aakhri capped pass, 3 covers, 1 file, 1 attempt;
// parallel-2 batches deadline ke saath; known-good pehle, fail
// counts yaad, tried dobara nahi; warm 6/5min target 20 ready.
// fix277: Dec24 2/15 + Dec25 no replace. Roots: backup spawn per
// partial item (OOM/slow on 512MB), 600s cooldown after worker death,
// no heartbeat respawn, 13 reserve fetches all at 06:00. Now backup
// throttled, cooldown 120s + stale-heartbeat respawn, worker self-
// retries, pool pre-warm din bhar. // fix270/271/272/274: daily 06:00-08:00 PKT Home/Friends bundle.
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
// fix274: Dec 18 set stuck Dec 19-21. Root: only 23 accounts and
// pool fetch downloads files for just the top-2 videos/account, so
// once the current 15 videos were excluded the remaining COMPLETE
// candidates (local file + avatar + music cover) numbered <15 —
// and after a redeploy/restore wiped profile-videos files, even
// those vanished while re-fetch only re-downloaded the same top-2
// (already excluded). Incomplete forever, old bundle kept. Now:
// 80+ European accounts seeded source='reserve'/status='retired'
// (feed_pool CHECK allows only active/retired; reserve+retired =
// daily-only, free TikWM route, weekly pool untouched),
// candidate = ANY complete video from ANY stored profile row for
// the account (newest first), a metadata-complete video whose file
// is missing gets its file downloaded on the spot, accounts not in
// the current bundle go first, and state/partial request a backup
// so progress survives redeploy/restore.
// fix275: Dec 21-23 pattern was exactly 2 new accounts + 13 repeat
// every day. Root: reuse-first filled 15 from the ~17 stored-complete
// accounts (15 yesterday + 2 others) so the fetch stage never ran and
// ~78 pool accounts were never fetched. Now reuse AND fetch consider
// ONLY accounts not in yesterday's bundle; yesterday's accounts are a
// last-resort fallback (different video, current keys still excluded)
// used only after every non-yesterday candidate was tried and 15 is
// still incomplete — Home/Friends never empty/incomplete, old bundle
// stays live until the atomic swap. Partial resume drops yesterday-
// account items so a retry keeps fetching new accounts first.
// Diagnostics/state record new vs overlap account counts.
// Exactly 15 NEW playable videos, 15 different European accounts,
// one each. The old bundle stays live until the new 15 are complete
// and verified; only then one atomic swap replaces it. Failure keeps
// the old bundle and retries inside the window. No paid service:
// existing light Apify (monthly ledger cap) + free TikWM fallback.
// fix336: Dec27 phir 11/15 partial, tried 68, fail remembered 69,
// warm ready 9/20. Wajahen: har account par posts+info do TikWM
// calls parallel burst mein (rate-limit), info fail = avatar
// khaali = poora account reject, daily sirf top-1 file download
// (top photo/music-missing to account zaya), covers/avatar
// retries aur 90s downloads se ~2min/account, pool 95 ki queue
// khatam honay wali, zinda worker par bhi respawn spawn, warm
// fail walon par waqt zaya. Hal DailyHomeService/FetchJobService/
// TikWmClient mein: avatar posts se (info call sirf zaroorat par),
// TikWM spacing+retry, pehli 3 mein se ek file, halki covers,
// 45s caps, pool bara, known-good ordering fail-aware, worker/
// warm guards. User panel/Editor/backend data untouched.
// fix351: Dec28 set replace nahi hua — Done Dec27, Status queued,
// Tried 0. ASAL wajah fix344 Settings request-cache: saveState DB
// mein seedha likhta tha lekin state() Settings::get cache se parhta
// tha — lamba worker process apni pehli snapshot par atka rehta,
// har saveState purani snapshot par merge karke status=queued /
// tried=[] DB mein wapas likh deta, rounds partial/tried bhool
// kar wohi accounts dobara fetch karte. Daily state cross-process
// coordination hai, cache kabhi nahi — state() ab seedha DB se.
// Saath hi queued ka matlab maybeSpawn ne state likha lekin worker
// run() tak nahi pahuncha: lock par exit (pre-06:00 warm worker
// lock liye hue), spawn fail, ya worker start par mara — aur
// maybeSpawn exec ka result check hi nahi karta tha, due() fresh
// heartbeat par 240s respawn rokta tha, is liye har keepalive par
// wohi nakam spawn dohrata raha, tried 0 raha. Hal: daily worker
// lock ke liye wait kare (exit nahi), warm 06:00 par daily ke liye
// ruk jaye, queued-stale 90s par respawn, spawn nohup+verify, worker
// lock miltay hi running/heartbeat likhe. Live set heal/topUp se
// badal sakta hai is liye diagnostics live_accounts alag dikhaye;
// exclusion pehle se live accounts column se hai (no-repeat barqarar).
// fix358: Dec29 diagnostics Done 15/15 New 12 Overlap 3 lekin live
// Home/Friends installed list se sirf 3/15 match (kal se 7 new /
// 8 overlap) — live set asal installed daily set nahi tha. Wajah:
// install ke baad purane heal/topUp/inherit rastay (fix257/259/239)
// feed_home_sets row ko stored candidates se overwrite kar sakte
// thay jab playable-on-disk <5 ho (deploy/restore file wipe ya
// refreshLocalPaths stale profile-row path par item ka apna local
// path bhi clear kar deta tha), aur feed_days full day-cache purana
// set serve karta rehta tha. Diagnostics live_accounts bhi sirf
// accounts column tha, payload/live asal set nahi, aur /admin/feed
// par mismatch line thi hi nahi. Hal: installed daily bundle
// LOCKED — heal/topUp/inherit usay kabhi replace nahi karte,
// mismatch ho to state ke installed_items (purani state par stored
// profiles) se wahi 15 accounts khud recover karke row+day-cache
// theek, feed_days cache installed accounts se match na kare to
// stale, diagnostics live payload se + mismatch dono admin pages
// par. Manual admin set protection clear karta hai (user ki choice
// daily recovery se wapas nahi hoti).
final class DailyHomeService {
    // fix272: test seam (FeedWarmupService pattern) — the suite
    // drives ensureAlwaysReady() and must never spawn a real
    // fetching worker; production default stays enabled.
    public static bool $spawnDisabled = false;
    public const COUNT = 15;
    public const TZ = 'Asia/Karachi';
    public const WINDOW_START_HOUR = 6;
    public const WINDOW_END_HOUR = 8;
    public const RETRY_COOLDOWN_SECONDS = 120; // fix277: 600 tha — worker mar jaye to 10min khamoshi
    public const HEARTBEAT_STALE_SECONDS = 240; // fix277
    public const QUEUED_STALE_SECONDS = 90; // fix351 worker start hi na ho to jaldi respawn
    public const LOCK_WAIT_SECONDS = 900; // fix351 daily worker lock ke liye wait, exit nahi
    public const BACKUP_THROTTLE_SECONDS = 900; // fix277
    public const WARM_COOLDOWN_SECONDS = 300; // fix279: 600 tha
    public const WARM_PER_RUN = 6; // fix279: 3 tha
    public const WARM_TARGET_READY = 20; // fix279: kal ke 15 + buffer
    public const FETCH_PARALLEL = 2; // fix279: 512MB par itna hi safe
    public const BATCH_DEADLINE_SECONDS = 300; // fix279 atka child kill
    public const MATERIALIZE_TIMEOUT_S = 45; // fix336: 60 tha
    public const MATERIALIZE_MAX_PER_ACCOUNT = 2; // fix279
    public const REUSE_MATERIALIZE_MAX = 4; // fix336: 8 tha — reuse downloads fetch stage se pehle subah khaate thay
    public const APIFY_PASS_MAX = 6; // fix279 aakhri pass cap
    public const FAIL_DEPRIORITIZE_AT = 3; // fix279 dead handle aakhir mein
    // European daily accounts (fix274: 80+). Media/sport/club
    // handles; an account only ever enters the bundle after a real
    // fetch returns its profile + a complete video — a dead/renamed
    // handle simply fails fetch and is skipped, never invented.
    public const EUROPEAN_ACCOUNTS = [
        // original verified pool
        'europe1','adorable_caro','elisehoogerdijk','arnaldomangini',
        'paky__official','ornellazocco26','bbcnews','skynews','dailymail',
        'gbnews','thesun','itvnews','thetimes','dwnews','tagesschau',
        'france24','elpais','bild','ladbible','bundesliga','seriea',
        'ligue1','tiboinshape',
        // UK / Ireland media
        'bbc','itv','channel4','channel5','guardian','independent',
        'telegraph','mirror','metro','standard','tntsports',
        'manchestereveningnews','liverpoolecho','walesonline','rte',
        'irishtimes','euronews',
        // France / Germany / Austria / Switzerland / Benelux
        'lemonde','lefigaro','liberation','rtl','prosieben','spiegel',
        'zeit','faz','welt','orf','srfnews','rtsinfo','nos',
        'rtl_nieuws','telegraaf',
        // Spain / Italy / Nordics
        'elmundo','lavanguardia','corriere','repubblica','gazzetta',
        'tv2norge','nrk','svt','tv4','drnyheder','yle',
        // European leagues + clubs
        'premierleague','championsleague','europaleague','laliga',
        'eredivisie','realmadrid','fcbarcelona','manchesterunited',
        'mancity','liverpoolfc','arsenal','chelsea','tottenham',
        'fcbayern','bvb','psg','juventus','acmilan','inter','napoli',
        'ajax','psv','slbenfica','sportingcp','fcporto','celticfc',
        'rangersfc','galatasaray','fenerbahce',
        // fix336: pool 95 -> bara. Dec27 tried 68/80 new candidates
        // aur sirf 11 complete thay — queue hi khatam honay wali
        // thi. Zyada European media/club handles = zyada mauqa;
        // dead handle fail-count se aakhir mein chala jata hai.
        'theguardian','bbcsport','skysports','channel4news','eurosport',
        'lequipe','marca','kicker','sportbild','gazzettadellosport',
        'corrieredellosport','footballitalia','goal','dazn','espnuk',
        'atleticomadrid','sevillafc','valenciacf','villarrealcf',
        'rbleipzig','bayerleverkusen','schalke04','herthabsc',
        'eintrachtfrankfurt','werderbremen','olympiquelyonnais',
        'asmonaco','olympiquemarseille','asroma','officialsslazio',
        'atalantabc','fiorentina','torinofc','newcastleunited',
        'westham','everton','astonvilla','brighton','wolves',
        'leedsunited','nottinghamforest','fulhamfc','brentfordfc',
        'afcbournemouth','southamptonfc','leicestercity','sunderlandafc',
        'norwichcity','watfordfc','burnleyfc',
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
        // fix351: hamesha DB se fresh — Settings request-cache
        // (fix344) is key ke liye kabhi nahi, warna worker/web
        // doosray process ki likhi state nahi dekhte aur saveState
        // purani snapshot merge karke queued/tried-0 wapas likhta hai.
        try {
            Settings::ensure();
            $st = Database::pdo()->prepare('SELECT value FROM settings WHERE key=?');
            $st->execute([self::stateKey($wsId)]);
            $raw = (string)($st->fetchColumn() ?: '');
        } catch (Throwable) { $raw = ''; }
        $d = $raw !== '' ? json_decode($raw, true) : null;
        return is_array($d) ? $d : [];
    }
    private static function saveState(int $wsId, array $patch, bool $backup = false): void {
        // fix277: pehle HAR transition (har partial item!) backup
        // spawn karta tha — git backup process 512MB par fetch worker
        // se takra kar OOM/slow karta tha, Dec24 sirf 2/15 hua.
        // Ab backup sirf install par + partial par 15min throttle se.
        Settings::ensure();
        $cur = self::state($wsId);
        if ($backup && time() - (int)($cur['last_backup_req_ts'] ?? 0) >= self::BACKUP_THROTTLE_SECONDS) {
            $patch['last_backup_req_ts'] = time();
        } else { $backup = false; }
        $next = array_merge($cur, $patch);
        Database::pdo()->prepare(
            "INSERT INTO settings (key,value,updated_at) VALUES (?,?,datetime('now'))
             ON CONFLICT(key) DO UPDATE SET value=excluded.value, updated_at=datetime('now')")
            ->execute([self::stateKey($wsId), json_encode($next)]);
        if ($backup) { try { Backup::requestBackup(); } catch (Throwable) {} }
    }
    /** fix274: seed daily accounts into feed_pool as
        source='reserve', status='retired' (CHECK-safe daily-only
        marker) so FetchJobService treats them as pool (free TikWM
        first, capped light Apify) without polluting the active
        weekly pool / inbox contacts. Existing active rows stay. */
    public static function seedDailyAccounts(int $wsId): void {
        try {
            $ins = Database::pdo()->prepare(
                "INSERT OR IGNORE INTO feed_pool (workspace_id, username, source, status) VALUES (?,?, 'reserve', 'retired')");
            $upd = Database::pdo()->prepare(
                "UPDATE feed_pool SET source='reserve' WHERE workspace_id=? AND LOWER(username)=LOWER(?) AND status='retired' AND source<>'reserve'");
            foreach (self::EUROPEAN_ACCOUNTS as $u) { $ins->execute([$wsId, $u]); $upd->execute([$wsId, $u]); }
        } catch (Throwable $e) { self::diag('seed daily failed: ' . $e->getMessage()); }
    }
    /** fix274 diagnostics for Admin + logs: today's state summary. */
    public static function diagnostics(int $wsId): array {
        // fix358: admin khultay hi installed set live se mismatch ho
        // to pehle recover — diagnostics jhooti tasveer na de.
        try { self::ensureInstalledLive($wsId); } catch (Throwable) {}
        $s = self::state($wsId);
        // fix275: new vs overlap accounts — installed bundle vs the
        // bundle it replaced (state), partial progress vs live bundle.
        // fix358: live = payload ke asal author accounts, sirf
        // accounts column nahi (dono alag ho sakte thay).
        $cur = self::currentPayloadAccounts($wsId);
        $installedAcc = array_values(array_map(
            fn($a) => strtolower((string)$a), (array)($s['accounts'] ?? [])));
        $liveAcc = array_keys($cur);
        $liveMismatch = $installedAcc !== []
            && array_diff($installedAcc, $liveAcc) !== []
            || $installedAcc !== [] && array_diff($liveAcc, $installedAcc) !== [];
        $partial = array_values((array)($s['partial_accounts'] ?? []));
        $partialOverlap = 0;
        foreach ($partial as $a) if (isset($cur[strtolower((string)$a)])) $partialOverlap++;
        return [
            'new_accounts' => (int)($s['new_count'] ?? 0),
            'overlap_accounts' => (int)($s['overlap_count'] ?? 0),
            'prev_accounts' => array_values((array)($s['prev_accounts'] ?? [])),
            'partial_new' => count($partial) - $partialOverlap,
            'partial_overlap' => $partialOverlap,
            'today' => self::todayPkt(), 'done_date' => (string)($s['done_date'] ?? ''),
            'status' => (string)($s['status'] ?? 'never'), 'got' => (int)($s['got'] ?? 0),
            'partial_accounts' => array_values((array)($s['partial_accounts'] ?? [])),
            'tried' => count((array)($s['tried_accounts'] ?? [])),
            'accounts' => array_values((array)($s['accounts'] ?? [])),
            'live_accounts' => $liveAcc, // fix358 payload se asal live set
            'live_mismatch' => $liveMismatch, // fix358 installed != live
            'installed_set_start' => (string)($s['installed_set_start'] ?? ($s['done_date'] ?? '')),
            'pool_size' => count(self::EUROPEAN_ACCOUNTS),
            'last_attempt_ts' => (int)($s['last_attempt_ts'] ?? 0),
            'due' => self::due($wsId),
            'heartbeat_ts' => (int)($s['heartbeat_ts'] ?? 0),
            'warm_last_ts' => (int)($s['warm_last_ts'] ?? 0),
            'warm_accounts' => array_values((array)($s['warm_accounts'] ?? [])),
            'warm_ready' => (int)($s['warm_ready'] ?? 0),
            'warm_target' => self::WARM_TARGET_READY,
            'fail_accounts' => count((array)($s['fail_counts'] ?? [])),
        ];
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
        $now = $ts ?? time();
        // fix277: worker queued/running tha lekin heartbeat ruk gaya
        // (OOM/restart) to cooldown ka wait nahi — foran respawn due.
        $hb = (int)($s['heartbeat_ts'] ?? 0);
        // fix336: worker zinda hai (fresh heartbeat) to due NAHI —
        // pehle cooldown guzarnay par har keepalive/Home open naya
        // worker spawn karta tha jo lock par exit hota lekin state
        // queued/heartbeat overwrite kar deta tha.
        // fix351: queued = worker abhi run() tak nahi pahuncha;
        // 90s mein running na ho to spawn nakam samjho, respawn.
        $staleAfter = ((string)($s['status'] ?? '') === 'queued')
            ? self::QUEUED_STALE_SECONDS : self::HEARTBEAT_STALE_SECONDS;
        if (in_array((string)($s['status'] ?? ''), ['queued','running'], true)
            && $hb > 0 && ($now - $hb) < $staleAfter) return false;
        if (in_array((string)($s['status'] ?? ''), ['queued','running','incomplete'], true)
            && $hb > 0 && ($now - $hb) >= $staleAfter) return true;
        $last = (int)($s['last_attempt_ts'] ?? 0);
        return $last === 0 || ($now - $last) >= self::RETRY_COOLDOWN_SECONDS;
    }
    /** fix351: worker lock miltay hi running/heartbeat likhe —
        queued rehna matlab worker start hi nahi hua, diagnostics
        aur respawn logic dono saaf rehte hain. */
    public static function markWorkerStarted(int $wsId, bool $warm): void {
        if ($warm) { self::saveState($wsId, ['warm_running_ts' => time()]); return; }
        self::saveState($wsId, ['status' => 'running', 'heartbeat_ts' => time(),
            'date' => self::todayPkt()]);
    }
    /** fix336 throttled heartbeat — lambi reuse/materialize stage
        mein worker zinda nazar aaye, respawn na ho. */
    private static int $lastBeatTouch = 0;
    private static function touchHeartbeat(int $wsId): void {
        if (time() - self::$lastBeatTouch < 60) return;
        self::$lastBeatTouch = time();
        self::saveState($wsId, ['heartbeat_ts' => time()]);
    }
    /** fix271 diagnostics: one log line per state transition. */
    private static function diag(string $msg): void {
        error_log('fix274 daily ' . $msg);
    }
    /** Validate persisted partial items: complete, European,
        distinct account, not in current bundle. fix275: items from
        yesterday-bundle accounts ($excludeAccounts, lowercase keys)
        are dropped on resume — they are fallback only, re-derivable
        at the end of an attempt, and must never block fetching new
        accounts on a retry. */
    public static function validatePartialItems(array $items, array $excludeKeys, array $excludeAccounts = []): array {
        $out = []; $used = [];
        foreach ($items as $it) {
            if (!is_array($it) || !self::itemComplete($it)) continue;
            $u = strtolower(trim((string)($it['author_username'] ?? '')));
            if ($u === '' || isset($used[$u])) continue;
            if (!in_array($u, self::EUROPEAN_ACCOUNTS, true)) continue;
            if (isset($excludeAccounts[$u])) continue; // fix275 fallback-only
            $k = (string)($it['video_id'] ?? '') !== '' ? 'id:' . $it['video_id']
                : ((string)($it['video_url'] ?? '') !== '' ? 'url:' . $it['video_url'] : '');
            if ($k !== '' && isset($excludeKeys[$k])) continue;
            $out[] = $it; $used[$u] = true;
            if (count($out) >= self::COUNT) break;
        }
        return $out;
    }
    private static function savePartial(int $wsId, string $day, array $items, array $tried, ?array $failCounts = null): void {
        self::saveState($wsId, ['status' => 'incomplete', 'date' => $day,
            'partial_date' => $day, 'partial_items' => array_values($items),
            'partial_accounts' => array_map(
                fn($it) => strtolower((string)($it['author_username'] ?? '')), $items),
            'tried_accounts' => array_values(array_unique($tried)),
            'got' => count($items), 'last_attempt_ts' => time(), 'heartbeat_ts' => time()]
            + ($failCounts !== null ? ['fail_counts' => $failCounts] : []), true);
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
            if ($wsId <= 0) return false;
            $warm = false;
            if (!self::due($wsId)) {
                if (!self::warmDue($wsId)) return false;
                $warm = true;
            }
            if ($warm) {
                self::saveState($wsId, ['warm_last_ts' => time()]);
            } else {
                self::saveState($wsId, ['last_attempt_ts' => time(), 'heartbeat_ts' => time(),
                    'status' => 'queued', 'date' => self::todayPkt()]);
            }
            $php = PHP_BINARY !== '' ? PHP_BINARY : 'php';
            $log = APP_ROOT . '/storage/daily-home.log';
            // fix351: nohup (Backup spawn jaisa) taake request/Apache
            // child recycle worker ko na mare; exec result verify —
            // pehle spawn fail bhi queued/heartbeat likh kar din bhar
            // khamosh rehta tha.
            $cmd = 'nohup ' . escapeshellarg($php) . ' ' . escapeshellarg(APP_ROOT . '/bin/daily-home-fetch.php')
                . ' ' . escapeshellarg((string)$wsId) . ' ' . escapeshellarg((string)$userId) . ($warm ? ' --warm' : '')
                . ' >> ' . escapeshellarg($log) . ' 2>&1 &';
            if (!function_exists('exec')) {
                self::diag('spawn failed: exec unavailable');
                if (!$warm) self::saveState($wsId, ['status' => 'spawn_failed', 'heartbeat_ts' => 0, 'last_attempt_ts' => 0]);
                return false;
            }
            @exec($cmd, $out, $code);
            self::diag('spawn ' . ($warm ? 'warm' : 'daily') . ' ws=' . $wsId . ' code=' . (int)$code);
            if ((int)$code !== 0) {
                if (!$warm) self::saveState($wsId, ['status' => 'spawn_failed', 'heartbeat_ts' => 0, 'last_attempt_ts' => 0]);
                return false;
            }
            return true;
        } catch (Throwable) { return false; }
    }
    /** Canonical workspace for unauthenticated keepalive trigger:
        workspace holding the own fetched profile, else first. */
    public static function canonicalWorkspaceId(): int {
        try {
            // fix354: own profile badal gayi ho to usi workspace mein
            // daily set jaye (own_profile_id setting pehle).
            $st = Database::pdo()->query(
                "SELECT p.workspace_id FROM settings s JOIN profiles p ON p.id = CAST(s.value AS INTEGER)
                 WHERE s.key LIKE 'own_profile_id_%' ORDER BY p.id DESC LIMIT 1");
            $id = (int)($st->fetchColumn() ?: 0);
            if ($id > 0) return $id;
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
    /** fix274: ANY complete video for this account, newest first,
        across ALL stored profile rows (not only the freshest — a
        re-fetch row may hold only excluded top-2 videos while an
        older row holds complete alternatives). A metadata-complete
        video whose local file is missing (restore wipe / below
        top-2 download) gets its file downloaded on the spot when
        $materialize is true (worker only, never a web request). */
    public static function candidateItem(int $wsId, string $username, array $excludeKeys, bool $materialize = false, &$materializeAttempts = null): ?array {
        $st = Database::pdo()->prepare(
            'SELECT * FROM profiles WHERE workspace_id=? AND LOWER(username)=LOWER(?) ORDER BY id DESC');
        $st->execute([$wsId, $username]);
        $rows = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $profile) {
            $videos = ProfileService::decodeVideos($profile);
            foreach ((is_array($videos) ? $videos : []) as $i => $v) {
                if (!is_array($v) || !empty($v['is_photo'])) continue;
                $key = PoolService::videoKey($v);
                if ($key === '' || isset($excludeKeys[$key])) continue;
                $rows[] = ['profile' => $profile, 'v' => $v, 'i' => (int)$i,
                    'ts' => strtotime((string)($v['posted_at'] ?? '')) ?: 0];
            }
        }
        usort($rows, fn($a, $b) => $b['ts'] <=> $a['ts']);
        $matStart = (int)($materializeAttempts ?? 0); // fix279 per-account cap
        $seen = [];
        foreach ($rows as $r) {
            $key = PoolService::videoKey($r['v']);
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            $item = FeedService::itemFromVideo($r['profile'], $r['v'], $r['i'], false);
            if (self::itemComplete($item)) return $item;
            if ($materialize && self::metadataComplete($item)
                && ($materializeAttempts === null
                    || ($materializeAttempts - $matStart) < self::MATERIALIZE_MAX_PER_ACCOUNT)) {
                $url = (string)($r['v']['video_url'] ?? '');
                if ($url === '' && (string)($r['v']['video_id'] ?? '') !== '')
                    $url = 'https://www.tiktok.com/@' . $username . '/video/' . $r['v']['video_id'];
                if ($url !== '' && class_exists('YtDlpDownload') && YtDlpDownload::isTikTokUrl($url)) {
                    $dir = Backup::videosDir();
                    if (!is_dir($dir)) @mkdir($dir, 0770, true);
                    if ($materializeAttempts !== null) $materializeAttempts++;
                    $stored = YtDlpDownload::download($url, 0, $dir, YtDlpDownload::MAX_BYTES,
                        null, null, self::MATERIALIZE_TIMEOUT_S); // fix279
                    if ($stored !== null) {
                        $item['local_path'] = '/storage/profile-videos/' . basename($stored);
                        if (self::itemComplete($item)) {
                            self::diag('materialized file @' . $username . ' ' . $key);
                            return $item;
                        }
                    }
                }
            }
        }
        return null;
    }
    /** Complete except possibly the local file (fix274). */
    private static function metadataComplete(array $it): bool {
        $probe = $it; $probe['local_path'] = '/storage/profile-videos/__probe__';
        // itemComplete also checks the file exists; check the rest
        // by mirroring its non-file conditions.
        if (!empty($it['is_photo'])) return false;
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
    /** Accounts in the current bundle (fix274 ordering). */
    private static function currentAccounts(int $wsId): array {
        $out = [];
        try {
            $st = Database::pdo()->prepare(
                'SELECT accounts FROM feed_home_sets WHERE workspace_id=? ORDER BY set_start DESC, id DESC LIMIT 1');
            $st->execute([$wsId]);
            foreach ((array)(json_decode((string)($st->fetchColumn() ?: ''), true) ?: []) as $a)
                $out[strtolower((string)$a)] = true;
        } catch (Throwable) {}
        return $out;
    }
    /** fix358: latest row ke payload ke asal author accounts. */
    private static function currentPayloadAccounts(int $wsId): array {
        $out = [];
        try {
            $st = Database::pdo()->prepare(
                'SELECT payload FROM feed_home_sets WHERE workspace_id=? ORDER BY set_start DESC, id DESC LIMIT 1');
            $st->execute([$wsId]);
            foreach ((array)(json_decode((string)($st->fetchColumn() ?: ''), true) ?: []) as $it) {
                if (!is_array($it)) continue;
                $u = strtolower(trim((string)($it['author_username'] ?? '')));
                if ($u !== '') $out[$u] = true;
            }
        } catch (Throwable) {}
        return $out;
    }
    /** fix358: installed daily bundle (locked) — state accounts 15
        hon to wahi asal set hai, chahe row heal se badal gayi ho.
        Legacy state (Dec29) mein installed_items nahi: set_start
        done_date se, items stored profiles se recover hotay hain. */
    public static function protectedInstalled(int $wsId): ?array {
        $s = self::state($wsId);
        $accounts = [];
        foreach ((array)($s['accounts'] ?? []) as $a) {
            $u = strtolower(trim((string)$a));
            if ($u !== '' && !in_array($u, $accounts, true)) $accounts[] = $u;
        }
        if (count($accounts) !== self::COUNT) return null;
        $setStart = (string)($s['installed_set_start'] ?? '');
        if ($setStart === '') $setStart = (string)($s['done_date'] ?? '');
        if ($setStart === '') return null;
        // Manual admin set ke baad protection clear hoti hai
        // (noteManualHomeSet installed_set_start khaali karta hai
        // lekin done_date rehta hai) — us surat mein locked nahi.
        if (array_key_exists('installed_set_start', $s)
            && (string)$s['installed_set_start'] === '') return null;
        $items = [];
        foreach ((array)($s['installed_items'] ?? []) as $it)
            if (is_array($it)) $items[] = $it;
        return ['accounts' => $accounts, 'items' => $items, 'set_start' => $setStart];
    }
    /** fix358: admin manual Home set (10 links) user ki choice hai —
        daily recovery usay wapas na kare, protection clear. */
    public static function noteManualHomeSet(int $wsId): void {
        try {
            self::saveState($wsId, ['installed_set_start' => '', 'installed_items' => []]);
        } catch (Throwable) {}
    }
    /** fix358: ek installed account ka recovery item — pehle
        complete candidate, warna stored profile ki newest video
        (file baad mein warm-up download kar lega, account wahi). */
    private static function recoveryItem(int $wsId, string $username): ?array {
        FeedService::clearAllProfilesCache();
        $item = self::candidateItem($wsId, $username, [], false);
        if ($item !== null) return $item;
        try {
            $st = Database::pdo()->prepare(
                'SELECT * FROM profiles WHERE workspace_id=? AND LOWER(username)=LOWER(?) ORDER BY id DESC');
            $st->execute([$wsId, $username]);
            $rows = [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $profile) {
                foreach ((array)ProfileService::decodeVideos($profile) as $i => $v) {
                    if (!is_array($v) || !empty($v['is_photo'])) continue;
                    if (PoolService::videoKey($v) === '') continue;
                    $rows[] = ['profile' => $profile, 'v' => $v, 'i' => (int)$i,
                        'ts' => strtotime((string)($v['posted_at'] ?? '')) ?: 0];
                }
            }
            usort($rows, fn($a, $b) => $b['ts'] <=> $a['ts']);
            if ($rows !== [])
                return FeedService::itemFromVideo($rows[0]['profile'], $rows[0]['v'], $rows[0]['i'], false);
        } catch (Throwable) {}
        return null;
    }
    /** fix358: live row installed daily set se mismatch ho (heal/
        inherit ne overwrite kiya ho) to wahi 15 accounts recover
        karke row likho + feed_days cache saaf — Home/Friends par
        installed set hi aaye. Match ho to row waisi hi wapas.
        15/15 recover na hon to null (purana rasta, mismatch
        diagnostics mein dikhta rahega, jhoota set nahi). */
    public static function ensureInstalledLive(int $wsId): ?array {
        $prot = self::protectedInstalled($wsId);
        if ($prot === null) return null;
        $pdo = Database::pdo();
        $st = $pdo->prepare(
            'SELECT * FROM feed_home_sets WHERE workspace_id=? ORDER BY set_start DESC, id DESC LIMIT 1');
        $st->execute([$wsId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        $st->closeCursor();
        $rowItems = $row ? (json_decode((string)($row['payload'] ?? ''), true) ?: []) : [];
        $rowAcc = [];
        foreach ((array)$rowItems as $it) {
            if (!is_array($it)) continue;
            $u = strtolower(trim((string)($it['author_username'] ?? '')));
            if ($u !== '' && !in_array($u, $rowAcc, true)) $rowAcc[] = $u;
        }
        if ($row && (string)($row['set_start'] ?? '') === $prot['set_start']
            && count($rowAcc) === self::COUNT
            && array_diff($prot['accounts'], $rowAcc) === []
            && array_diff($rowAcc, $prot['accounts']) === []) {
            $row['accounts'] = $rowAcc;
            $row['items'] = array_values((array)$rowItems);
            return $row;
        }
        // Recover: state installed_items pehle (exact wahi videos),
        // phir stored profiles se usi account ka item.
        $byAcc = [];
        foreach ($prot['items'] as $it) {
            $u = strtolower(trim((string)($it['author_username'] ?? '')));
            if ($u !== '' && !isset($byAcc[$u])) $byAcc[$u] = $it;
        }
        $items = [];
        foreach ($prot['accounts'] as $u) {
            $it = $byAcc[$u] ?? self::recoveryItem($wsId, $u);
            if ($it === null) return null;
            $items[] = $it;
        }
        if (count($items) !== self::COUNT) return null;
        $day = $prot['set_start'];
        $persisted = Database::bestEffortWrite(static function () use ($pdo, $wsId, $day, $prot, $items): void {
            $pdo->prepare(
                'INSERT INTO feed_home_sets (workspace_id,set_start,set_end,accounts,payload)
                 VALUES (?,?,?,?,?)
                 ON CONFLICT(workspace_id,set_start) DO UPDATE SET
                   set_end=excluded.set_end, accounts=excluded.accounts, payload=excluded.payload')
                ->execute([$wsId, $day, $day, json_encode($prot['accounts']),
                    json_encode(array_values($items))]);
            $pdo->prepare('DELETE FROM feed_home_sets WHERE workspace_id=? AND set_start<>?')
                ->execute([$wsId, $day]);
            // Purana day-cache installed set ko rokay nahi.
            $pdo->prepare('DELETE FROM feed_days WHERE workspace_id=?')->execute([$wsId]);
        }, 'fix358 installed recovery');
        if (!$persisted) return null;
        // Legacy state upgrade: exact items ab state mein bhi.
        try {
            self::saveState($wsId, ['installed_items' => array_values($items),
                'installed_set_start' => $day]);
        } catch (Throwable) {}
        self::diag('fix358 recovered installed set day=' . $day
            . ' accounts=' . implode(',', $prot['accounts']));
        try { Backup::requestBackup(); } catch (Throwable) {}
        return ['id' => (int)($row['id'] ?? 0), 'workspace_id' => $wsId,
            'set_start' => $day, 'set_end' => $day,
            'accounts' => $prot['accounts'], 'items' => array_values($items)];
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
    /** fix275 pure split: candidates not in yesterday's bundle
        (reuse/fetch stages) vs yesterday's accounts (fallback only).
        Order inside each list preserved (caller shuffles first). */
    public static function planOrder(array $candidates, array $curAcc): array {
        $new = []; $fallback = [];
        foreach ($candidates as $u) {
            if (isset($curAcc[strtolower((string)$u)])) $fallback[] = $u;
            else $new[] = $u;
        }
        return ['new' => $new, 'fallback' => $fallback];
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
        // fix275: outgoing bundle accounts, for new/overlap record.
        // fix358: prev = asal installed/live payload accounts,
        // heal se badli accounts column nahi — new/overlap sach ho.
        $protPrev = self::protectedInstalled($wsId);
        $prevAccounts = $protPrev !== null ? $protPrev['accounts']
            : array_keys(self::currentPayloadAccounts($wsId));
        $overlap = count(array_intersect($accounts, $prevAccounts));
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
            'accounts' => $accounts, 'prev_accounts' => $prevAccounts,
            // fix358: exact installed items state mein — row kabhi
            // heal se badlay to wahi set recover ho sakay.
            'installed_items' => array_values($items),
            'installed_set_start' => $day,
            'new_count' => self::COUNT - $overlap, 'overlap_count' => $overlap,
            'completed_ts' => time(),
            'partial_date' => '', 'partial_items' => [], 'partial_accounts' => [],
            'tried_accounts' => [], 'got' => self::COUNT]);
        self::diag('installed 15/15 day=' . $day . ' new=' . (self::COUNT - $overlap)
            . ' overlap=' . $overlap . ' accounts=' . implode(',', $accounts));
        try { Backup::requestBackup(); } catch (Throwable) {}
        return true;
    }
    /** fix279 pure fetch ordering: already-known accounts (stored
        profile row = fetch pehle kaam kar chuka hai) pehle, unknown
        reserve baad mein, baar baar fail honay walay (dead/renamed
        handle) sab se aakhir mein. Aaj tried walay excluded — retry
        round unhi dead accounts ko dobara fetch karke subah nahi
        khayega. Shuffle order groups ke andar barqarar (stable). */
    public static function orderFetchCandidates(array $cands, array $known, array $triedSet, array $failCounts): array {
        $out = [];
        foreach ($cands as $u) {
            $u = strtolower((string)$u);
            if ($u === '' || isset($triedSet[$u])) continue;
            $out[] = $u;
        }
        usort($out, function ($a, $b) use ($known, $failCounts) {
            // fix336: known lekin fail honay wala account saaf
            // known-good se peeche, unknown se aagay; fail count
            // kam wala pehle. Pehle har known account score 0 tha,
            // chahe kal hi fail hua ho.
            $score = function ($u) use ($known, $failCounts) {
                $f = (int)($failCounts[$u] ?? 0);
                if ($f >= self::FAIL_DEPRIORITIZE_AT) return 3;
                if (isset($known[$u]) && $f === 0) return 0;
                if (isset($known[$u])) return 1;
                return 2;
            };
            $d = $score($a) <=> $score($b);
            if ($d !== 0) return $d;
            return ((int)($failCounts[$a] ?? 0)) <=> ((int)($failCounts[$b] ?? 0));
        });
        return $out;
    }
    /** Accounts jinki stored profile row hai (fetch kabhi kaam kiya). */
    private static function storedUsernames(int $wsId): array {
        $out = [];
        try {
            $st = Database::pdo()->prepare('SELECT DISTINCT LOWER(username) FROM profiles WHERE workspace_id=?');
            $st->execute([$wsId]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $u) $out[strtolower((string)$u)] = true;
        } catch (Throwable) {}
        return $out;
    }
    /** Ek account fetch (sequential fallback / single). Daily halka
        mode env se FetchJobService ko milta hai (fix279). */
    private static function fetchOne(int $wsId, int $userId, string $username, bool $apify): bool {
        putenv('INSIGHT_DAILY_FETCH=1');
        putenv('INSIGHT_DAILY_APIFY=' . ($apify ? '1' : '0'));
        try {
            if (FetchJobService::hasLiveJob($wsId, $username)) return false;
            $jobId = FetchJobService::create($wsId, $userId, $username,
                'https://www.tiktok.com/@' . $username, 'system'); // fix353
            FetchJobService::runJob($jobId);
            $job = FetchJobService::findAny($jobId);
            if (($job['status'] ?? '') === 'complete') {
                PoolService::generateCompletedJob($wsId, $jobId);
                return true;
            }
            return false;
        } finally {
            putenv('INSIGHT_DAILY_FETCH');
            putenv('INSIGHT_DAILY_APIFY');
        }
    }
    /** fix279 limited parallel fetch: FETCH_PARALLEL child workers
        (bin/daily-fetch-one.php), har batch ki deadline — atka hua
        child kill, baqi aagay. 512MB par 2 se zyada nahi. proc_open
        na chale to sequential fallback, kaam kabhi rukta nahi.
        Parent heartbeat touch karta rehta hai taake respawn logic
        zinda worker ko mara hua na samjhe. */
    private static function fetchBatch(int $wsId, int $userId, array $usernames, bool $apify): void {
        $usernames = array_values(array_filter(array_map(
            fn($u) => strtolower((string)$u), $usernames)));
        if ($usernames === []) return;
        self::saveState($wsId, ['heartbeat_ts' => time()]);
        if (count($usernames) === 1 || !function_exists('proc_open')) {
            foreach ($usernames as $u) self::fetchOne($wsId, $userId, $u, $apify);
            return;
        }
        $php = PHP_BINARY !== '' ? PHP_BINARY : 'php';
        $env = getenv();
        if (!is_array($env)) $env = [];
        $env['INSIGHT_DAILY_FETCH'] = '1';
        $env['INSIGHT_DAILY_APIFY'] = $apify ? '1' : '0';
        $log = APP_ROOT . '/storage/daily-home.log';
        $procs = [];
        foreach ($usernames as $u) {
            if (FetchJobService::hasLiveJob($wsId, $u)) continue;
            $cmd = [$php, APP_ROOT . '/bin/daily-fetch-one.php',
                (string)$wsId, (string)$userId, $u];
            $proc = @proc_open($cmd,
                [['pipe', 'r'], ['file', $log, 'a'], ['file', $log, 'a']],
                $pipes, APP_ROOT, $env);
            if (is_resource($proc)) {
                fclose($pipes[0]);
                $procs[$u] = $proc;
            } else {
                self::diag('parallel spawn failed @' . $u . ' — sequential');
                self::fetchOne($wsId, $userId, $u, $apify);
            }
        }
        $deadline = time() + self::BATCH_DEADLINE_SECONDS;
        $lastBeat = time();
        while ($procs !== []) {
            foreach ($procs as $u => $proc) {
                $st = proc_get_status($proc);
                if (!$st['running']) { proc_close($proc); unset($procs[$u]); }
            }
            if ($procs === []) break;
            if (time() >= $deadline) {
                foreach ($procs as $u => $proc) {
                    self::diag('batch deadline kill @' . $u);
                    proc_terminate($proc, 9);
                    proc_close($proc);
                }
                break;
            }
            if (time() - $lastBeat >= 20) {
                $lastBeat = time();
                self::saveState($wsId, ['heartbeat_ts' => time()]);
            }
            usleep(500000);
        }
        self::saveState($wsId, ['heartbeat_ts' => time()]);
    }
    /** Worker body. fix271 resume-first:
        1) reload today's persisted partial items (validated);
        2) reuse already-complete fetched European candidates;
        3) fetch only the missing accounts, persisting after each;
        4) no 08:00 cutoff once started — run to 15 or exhausted.
        fix279: Dec26 08:20 par 11/15 — sequential mehenga fetch
        (Apify dead handles par, 20 covers, 2 files x3 attempts,
        reuse stage mein bina cap materialize downloads, retry
        rounds mein tried dobara). Ab: reuse pehle bina download,
        materialize capped, known-good pehle, tried dobara nahi,
        TikWM-only parallel-2 batches, Apify sirf aakhri pass mein
        chand accounts par, fallback kal walay hi aakhir mein. */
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
        self::saveState($wsId, ['status' => 'running', 'heartbeat_ts' => time(), 'date' => $day]);
        PoolService::seedPool($wsId);
        self::seedDailyAccounts($wsId); // fix274
        $exclude = self::currentVideoKeys($wsId);
        // fix275: yesterday's bundle accounts — excluded from reuse
        // and fetch, fallback only (see header).
        // fix358: exclusion asal installed set se — heal se badla
        // live set kal ke accounts ko new nahi bana sakta.
        $protRun = self::protectedInstalled($wsId);
        $curAcc = $protRun !== null
            ? array_fill_keys($protRun['accounts'], true)
            : self::currentPayloadAccounts($wsId);
        if ($protRun !== null) {
            foreach ($protRun['items'] as $it) {
                $k = (string)($it['video_id'] ?? '') !== '' ? 'id:' . $it['video_id']
                    : ((string)($it['video_url'] ?? '') !== '' ? 'url:' . $it['video_url'] : '');
                if ($k !== '') $exclude[$k] = true;
            }
        }
        // fix279: fail counts dinon ke paar yaad rehte hain.
        $failCounts = [];
        foreach ((array)($state['fail_counts'] ?? []) as $u => $n)
            if (is_string($u)) $failCounts[strtolower($u)] = (int)$n;
        $known = self::storedUsernames($wsId);
        // 1) Resume partial progress from earlier attempt today.
        $items = [];
        if (($state['partial_date'] ?? '') === $day
            && is_array($state['partial_items'] ?? null)) {
            $items = self::validatePartialItems($state['partial_items'], $exclude, $curAcc);
        }
        $tried = (($state['partial_date'] ?? '') === $day
            && is_array($state['tried_accounts'] ?? null))
            ? array_values(array_filter($state['tried_accounts'], 'is_string')) : [];
        $used = [];
        foreach ($items as $it) $used[strtolower((string)$it['author_username'])] = true;
        self::diag('run start day=' . $day . ' resumed=' . count($items)
            . '/' . self::COUNT . ' tried=' . count($tried)
            . ' in_window=' . (self::inWindow() ? '1' : '0') . ' pool=' . count(self::EUROPEAN_ACCOUNTS));
        $candidates = self::EUROPEAN_ACCOUNTS;
        shuffle($candidates);
        // fix275: reuse/fetch ONLY accounts not in yesterday's
        // bundle; yesterday's accounts are fallback-only, tried
        // after every new candidate (stage 4). This is what makes
        // the fetch stage actually run for reserve accounts.
        $plan = self::planOrder($candidates, $curAcc);
        $newCandidates = $plan['new'];
        $fallbackCandidates = $plan['fallback'];
        self::diag('plan new_candidates=' . count($newCandidates)
            . ' fallback_yesterday=' . count($fallbackCandidates));
        // 2) Reuse already-complete fetched NEW candidates, no fetch.
        // fix279 pass A bina download (stored-complete foran), pass B
        // materialize lekin total capped — pehle har candidate file
        // download try kar sakta tha, reuse stage hi ghanton khaati.
        $reused = 0;
        foreach ([false, true] as $materialize) {
            $matAttempts = 0;
            foreach ($newCandidates as $username) {
                self::touchHeartbeat($wsId); // fix336
                if (count($items) >= self::COUNT) break 2;
                if (isset($used[$username])) continue;
                if ($materialize && $matAttempts >= self::REUSE_MATERIALIZE_MAX) break;
                FeedService::clearAllProfilesCache();
                $item = self::candidateItem($wsId, $username, $exclude, $materialize, $matAttempts);
                if ($item === null) continue;
                $items[] = $item; $used[$username] = true; $reused++;
                unset($failCounts[$username]);
                self::diag('reuse complete @' . $username . ' -> '
                    . count($items) . '/' . self::COUNT);
                self::savePartial($wsId, $day, $items, $tried, $failCounts);
            }
        }
        // 3) Fetch missing NEW accounts: known-good pehle, aaj tried
        // dobara nahi, TikWM-only parallel batches (dead handle
        // seconds mein skip — Apify minutes nahi khayega).
        $triedSet = array_fill_keys(array_map('strtolower', $tried), true);
        $queue = self::orderFetchCandidates(
            array_values(array_filter($newCandidates, fn($u) => !isset($used[$u]))),
            $known, $triedSet, $failCounts);
        $fetched = 0; $failed = []; $tikwmFailed = [];
        while (count($items) < self::COUNT && $queue !== []) {
            $need = self::COUNT - count($items);
            $batch = array_splice($queue, 0, min(self::FETCH_PARALLEL, $need));
            foreach ($batch as $u) { $tried[] = $u; $fetched++; }
            self::fetchBatch($wsId, $userId, $batch, false);
            foreach ($batch as $username) {
                FeedService::clearAllProfilesCache();
                $mat = 0;
                $item = self::candidateItem($wsId, $username, $exclude, true, $mat);
                if ($item === null) {
                    $failed[] = $username . ':incomplete';
                    $tikwmFailed[] = $username;
                    $failCounts[$username] = (int)($failCounts[$username] ?? 0) + 1;
                    self::diag('fetch incomplete @' . $username . ' still '
                        . count($items) . '/' . self::COUNT);
                    continue;
                }
                $items[] = $item; $used[$username] = true;
                unset($failCounts[$username]);
                self::diag('fetched complete @' . $username . ' -> '
                    . count($items) . '/' . self::COUNT);
            }
            self::savePartial($wsId, $day, $items, $tried, $failCounts);
        }
        // 3b) fix279 Apify pass: TikWM se 15 na bane to hi capped
        // light Apify, sirf chand best failed accounts par — cap
        // mehfooz, dead handles par minutes zaya nahi.
        if (count($items) < self::COUNT && $tikwmFailed !== []) {
            $apifyQueue = array_slice(self::orderFetchCandidates(
                $tikwmFailed, $known, [], $failCounts), 0, self::APIFY_PASS_MAX);
            self::diag('apify pass accounts=' . implode(',', $apifyQueue));
            while (count($items) < self::COUNT && $apifyQueue !== []) {
                $need = self::COUNT - count($items);
                $batch = array_splice($apifyQueue, 0, min(self::FETCH_PARALLEL, $need));
                $fetched += count($batch);
                self::fetchBatch($wsId, $userId, $batch, true);
                foreach ($batch as $username) {
                    FeedService::clearAllProfilesCache();
                    $mat = 0;
                    $item = self::candidateItem($wsId, $username, $exclude, true, $mat);
                    if ($item === null) {
                        $failed[] = $username . ':apify_incomplete';
                        continue;
                    }
                    $items[] = $item; $used[$username] = true;
                    unset($failCounts[$username]);
                    self::diag('apify fetched complete @' . $username . ' -> '
                        . count($items) . '/' . self::COUNT);
                }
                self::savePartial($wsId, $day, $items, $tried, $failCounts);
            }
        }
        // 4) fix275 fallback: every new candidate tried and still
        // incomplete — only now may yesterday's accounts fill the
        // remaining slots (different video: current keys excluded),
        // so Home/Friends is never empty/incomplete. Stored-complete
        // first, then a fresh fetch of that account.
        $fallbackUsed = 0;
        if (count($items) < self::COUNT) {
            self::diag('fallback yesterday accounts needed got=' . count($items)
                . '/' . self::COUNT);
            $matAttempts = 0;
            foreach ($fallbackCandidates as $username) {
                if (count($items) >= self::COUNT) break;
                if (isset($used[$username])) continue;
                FeedService::clearAllProfilesCache();
                $item = self::candidateItem($wsId, $username, $exclude,
                    $matAttempts < self::REUSE_MATERIALIZE_MAX, $matAttempts);
                if ($item === null) continue;
                $items[] = $item; $used[$username] = true; $fallbackUsed++;
                self::diag('fallback yesterday @' . $username . ' -> '
                    . count($items) . '/' . self::COUNT);
                self::savePartial($wsId, $day, $items, $tried, $failCounts);
            }
            $fbQueue = array_values(array_filter($fallbackCandidates,
                fn($u) => !isset($used[$u]) && !in_array($u, $tried, true)));
            while (count($items) < self::COUNT && $fbQueue !== []) {
                $need = self::COUNT - count($items);
                $batch = array_splice($fbQueue, 0, min(self::FETCH_PARALLEL, $need));
                foreach ($batch as $u) { $tried[] = $u; $fetched++; }
                self::fetchBatch($wsId, $userId, $batch, false);
                foreach ($batch as $username) {
                    FeedService::clearAllProfilesCache();
                    $mat = 0;
                    $item = self::candidateItem($wsId, $username, $exclude, true, $mat);
                    if ($item === null) { $failed[] = $username . ':fallback_incomplete'; continue; }
                    $items[] = $item; $used[$username] = true; $fallbackUsed++;
                    self::diag('fallback fetched @' . $username . ' -> '
                        . count($items) . '/' . self::COUNT);
                }
                self::savePartial($wsId, $day, $items, $tried, $failCounts);
            }
        }
        $overlapNow = 0;
        foreach ($items as $it)
            if (isset($curAcc[strtolower((string)$it['author_username'])])) $overlapNow++;
        self::diag('run end got=' . count($items) . '/' . self::COUNT
            . ' new=' . (count($items) - $overlapNow) . ' overlap=' . $overlapNow
            . ' reused=' . $reused . ' fetch_attempts=' . $fetched
            . ' fallback_used=' . $fallbackUsed
            . ' failed=' . ($failed ? implode(',', $failed) : 'none'));
        if (count($items) !== self::COUNT) {
            self::savePartial($wsId, $day, $items, $tried, $failCounts);
            error_log('fix270 daily incomplete ' . count($items) . '/15 — old bundle kept');
            return ['ok' => false, 'reason' => 'incomplete', 'got' => count($items),
                'new' => count($items) - $overlapNow, 'overlap' => $overlapNow,
                'reused' => $reused, 'fetch_attempts' => $fetched,
                'fallback_used' => $fallbackUsed];
        }
        shuffle($items);
        $ok = self::installBundle($wsId, $items, $day);
        return ['ok' => $ok, 'reason' => $ok ? 'installed' : 'install_failed',
            'got' => 15, 'new' => 15 - $overlapNow, 'overlap' => $overlapNow,
            'reused' => $reused, 'fetch_attempts' => $fetched,
            'fallback_used' => $fallbackUsed];
    }
    /** fix277 pool pre-warm: subah 06:00 par 13 reserve accounts
        ek saath fetch karna hi asal bojh tha (Dec24 2/15). Din bhar
        keepalive par thoday thoday reserve accounts pehle se fetch
        karke stored-complete pool bara rakho, taake subah reuse se
        15 foran complete hon. Sirf tab jab aaj ka bundle done ho ya
        06:00 se pehle ho — daily run se kabhi takrao nahi (same lock).
        fix279: warm zyada (6/run, 5min cooldown, parallel-2, TikWM-
        only), target 20 ready accounts — kal ke 15 + buffer tayyar
        hon to warm ruk jata hai, fail walay accounts skip. */
    public static function warmDue(int $wsId, ?int $ts = null): bool {
        $s = self::state($wsId); $now = $ts ?? time();
        if (self::due($wsId, $ts)) return false;
        // fix336: warm worker chal raha hai to dobara spawn nahi
        // (pehle har 5min spawn lock par exit hota aur warm_last
        // overwrite kar deta tha). 15min stale ho to phir due.
        $wr = (int)($s['warm_running_ts'] ?? 0);
        if ($wr > 0 && (int)($s['warm_done_ts'] ?? 0) < $wr
            && ($now - $wr) < 900) return false;
        if (($s['done_date'] ?? '') !== self::todayPkt($ts)
            && (int)self::nowPkt($ts)->format('G') >= self::WINDOW_START_HOUR) return false;
        return ($now - (int)($s['warm_last_ts'] ?? 0)) >= self::WARM_COOLDOWN_SECONDS;
    }
    /** fix351: warm daily ke rastay mein na aaye — 06:00 PKT ke
        baad aaj ka bundle done na ho to warm foran rukay, lock
        daily worker ke liye khaali ho. */
    public static function warmMustYield(int $wsId, ?int $ts = null): bool {
        $s = self::state($wsId);
        return ($s['done_date'] ?? '') !== self::todayPkt($ts)
            && (int)self::nowPkt($ts)->format('G') >= self::WINDOW_START_HOUR;
    }
    public static function warmRun(int $wsId, int $userId = 0): array {
        self::saveState($wsId, ['warm_running_ts' => time()]); // fix336
        PoolService::seedPool($wsId); self::seedDailyAccounts($wsId);
        $state = self::state($wsId);
        $failCounts = [];
        foreach ((array)($state['fail_counts'] ?? []) as $u => $n)
            if (is_string($u)) $failCounts[strtolower($u)] = (int)$n;
        // fix358: warm bhi installed set ke accounts skip kare.
        $protWarm = self::protectedInstalled($wsId);
        $curAcc = $protWarm !== null
            ? array_fill_keys($protWarm['accounts'], true)
            : self::currentPayloadAccounts($wsId);
        $exclude = self::currentVideoKeys($wsId);
        $cands = self::planOrder(self::EUROPEAN_ACCOUNTS, $curAcc)['new'];
        shuffle($cands);
        // Pehle gin lo kitne ready hain (bina download) — target
        // poora ho to fetch hi nahi, TikWM/Apify bacha.
        $ready = 0; $notReady = [];
        foreach ($cands as $username) {
            if (self::warmMustYield($wsId)) break; // fix351
            if ($ready >= self::WARM_TARGET_READY) break;
            FeedService::clearAllProfilesCache();
            if (self::candidateItem($wsId, $username, $exclude, false) !== null) $ready++;
            else $notReady[] = $username;
        }
        $warmed = [];
        if ($ready < self::WARM_TARGET_READY && $notReady !== []) {
            $known = self::storedUsernames($wsId);
            // fix336: baar baar fail walay warm mein bilkul skip —
            // warm ka waqt un accounts par lage jo ban sakte hain.
            $notReady = array_values(array_filter($notReady,
                fn($u) => (int)($failCounts[$u] ?? 0) < self::FAIL_DEPRIORITIZE_AT));
            $queue = array_slice(self::orderFetchCandidates(
                $notReady, $known, [], $failCounts), 0, self::WARM_PER_RUN);
            // Baar baar fail walay warm mein bhi aakhir mein hain;
            // queue sirf WARM_PER_RUN ki hai, dead par waqt zaya nahi.
            while ($queue !== []) {
                if (self::warmMustYield($wsId)) { // fix351 daily pehle
                    self::diag('warm yield: daily due, lock khaali');
                    break;
                }
                $batch = array_splice($queue, 0, self::FETCH_PARALLEL);
                self::fetchBatch($wsId, $userId, $batch, false);
                foreach ($batch as $username) {
                    FeedService::clearAllProfilesCache();
                    $mat = 0;
                    if (self::candidateItem($wsId, $username, $exclude, true, $mat) !== null) {
                        $warmed[] = $username; $ready++;
                        unset($failCounts[$username]);
                        self::diag('warm complete @' . $username . ' ready=' . $ready);
                    } else {
                        $failCounts[$username] = (int)($failCounts[$username] ?? 0) + 1;
                        self::diag('warm incomplete @' . $username);
                    }
                }
            }
        }
        self::saveState($wsId, ['warm_last_ts' => time(), 'warm_done_ts' => time(),
            'warm_accounts' => $warmed,
            'warm_ready' => $ready, 'fail_counts' => $failCounts]); // fix336
        self::diag('warm end ready=' . $ready . '/' . self::WARM_TARGET_READY
            . ' warmed=' . implode(',', $warmed));
        return ['ok' => true, 'warmed' => $warmed, 'ready' => $ready];
    }
}
