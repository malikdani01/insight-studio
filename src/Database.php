<?php
declare(strict_types=1);
// PDO wrapper — SQLite local dev. MySQL schema is in migrations/mysql_schema.sql.
final class Database {
    private static ?PDO $pdo = null;

    public static function pdo(): PDO {
        if (self::$pdo === null) {
            $path = DB_PATH;
            $dir = dirname($path);
            if (!is_dir($dir)) mkdir($dir, 0775, true);
            self::$pdo = new PDO('sqlite:' . $path);
            self::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            self::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            // fix62 (2026-12-09) — a fetch worker writes its progress
            // row after EVERY video while the UI poll (sweepStale
            // UPDATE every ~3s), the warm-up worker and a backup
            // VACUUM INTO all touch the same file. Without a busy
            // timeout ANY transient lock makes the write throw
            // immediately and the whole 10-minute fetch dies with the
            // generic "stopped unexpectedly" banner. Ride out transient
            // locks instead (a VACUUM INTO holds its lock for seconds;
            // a poll write for ms). PHP's pdo_sqlite already defaults
            // this to 60s — the pragma makes the requirement explicit
            // so a different build cannot silently reintroduce the
            // fail-fast behaviour.
            self::$pdo->exec('PRAGMA busy_timeout = 60000');
            self::$pdo->exec('PRAGMA foreign_keys = ON');
            // fix344 instant: WAL - fetch/backup worker likh raha ho to
            // page reads writer ke peeche queue nahi hotay (rollback
            // journal mein reader/writer ek dusre ko rokte thay, yahi
            // page late khulne ki ek asal wajah thi). synchronous
            // NORMAL WAL ke saath safe + tez; temp/cache memory mein.
            foreach (['PRAGMA journal_mode = WAL', 'PRAGMA synchronous = NORMAL',
                      'PRAGMA temp_store = MEMORY', 'PRAGMA cache_size = -8000'] as $pragma) {
                try { self::$pdo->exec($pragma); } catch (Throwable) {}
            }
        }
        return self::$pdo;
    }

    /** fix254: busy_timeout set karke purani value wapas — caller restore kare. */
    public static function setBusyTimeout(int $ms): int {
        $pdo = self::pdo();
        $prev = 60000;
        try {
            $st = $pdo->query('PRAGMA busy_timeout');
            $prev = (int)$st->fetchColumn();
            $st->closeCursor();
        } catch (Throwable) {}
        try { $pdo->exec('PRAGMA busy_timeout = ' . max(0, $ms)); } catch (Throwable) {}
        return $prev;
    }

    /** fix254 (2026-12-16): database-is-locked fatal root. READ path
        ki cache/heal/seed writes (feed_days payload, home-set
        top-up/sanitize/pick, pool seed) pehle aam 60s busy_timeout ke
        saath chalti theen: pool worker/backup koi writer lock pakde
        ho to Home pehle 60s rukta, phir PDOException fatal screen
        aati thi — videos hone ke bawajood. Ye writes user data nahi:
        short timeout + chand retries, lock phir bhi na mile to log
        karke chhod do, page in-memory data se serve ho, agli visit
        dobara persist kar legi. Fatal/hang kabhi nahi. Transaction ke
        andar ho to seedha chalao (atomicity caller ki, swallow nahi).
        User-data writes (editor save/fetch) isay kabhi use na karein. */
    public static function bestEffortWrite(callable $fn, string $label): bool {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) { $fn(); return true; }
        $prev = self::setBusyTimeout(200);
        try {
            for ($attempt = 0; ; $attempt++) {
                try { $fn(); return true; }
                catch (PDOException $e) {
                    $msg = strtolower($e->getMessage());
                    $locked = str_contains($msg, 'locked') || str_contains($msg, 'busy');
                    if (!$locked || $attempt >= 1) {
                        error_log('fix254 best-effort write skipped (' . $label . '): ' . $e->getMessage());
                        return false;
                    }
                    usleep(100000);
                }
            }
        } catch (Throwable $e) {
            error_log('fix254 best-effort write skipped (' . $label . '): ' . $e->getMessage());
            return false;
        } finally {
            self::setBusyTimeout($prev);
        }
    }

    public static function migrate(): void {
        $sql = file_get_contents(APP_ROOT . '/migrations/schema.sql');
        self::pdo()->exec($sql);
        // Phase 2 correction provenance + 'temporary' placeholders:
        // field_sources.source must allow 'corrected' and 'temporary'.
        // SQLite cannot alter a CHECK, so rebuild the table once on
        // databases created before the value existed.
        $fsSql = (string)self::pdo()->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='field_sources'")->fetchColumn();
        if ($fsSql !== '' && !str_contains($fsSql, 'temporary')) {
            self::pdo()->exec('ALTER TABLE field_sources RENAME TO field_sources_old');
            self::pdo()->exec("CREATE TABLE field_sources (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                board_id INTEGER NOT NULL REFERENCES analytics_boards(id) ON DELETE CASCADE,
                field_key TEXT NOT NULL,
                source TEXT NOT NULL CHECK (source IN ('fetched','manual','corrected','csv','demo','temporary')),
                updated_at TEXT NOT NULL DEFAULT (datetime('now')),
                UNIQUE (board_id, field_key))");
            self::pdo()->exec('INSERT INTO field_sources (id, board_id, field_key, source, updated_at) SELECT id, board_id, field_key, source, updated_at FROM field_sources_old');
            self::pdo()->exec('DROP TABLE field_sources_old');
            self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_fs_board ON field_sources(board_id)');
        }
        // fix329: access key device/IP lock columns (idempotent).
        $akcols = [];
        foreach (self::pdo()->query('PRAGMA table_info(access_keys)')->fetchAll() as $r) $akcols[] = $r['name'];
        foreach (['device_hash' => 'TEXT', 'device_ua' => 'TEXT', 'bound_ip' => 'TEXT',
                  'bound_at' => 'TEXT', 'duration_label' => "TEXT NOT NULL DEFAULT ''"] as $col => $type) {
            if ($akcols !== [] && !in_array($col, $akcols, true)) {
                self::pdo()->exec("ALTER TABLE access_keys ADD COLUMN {$col} {$type}");
            }
        }
        $rtcols = [];
        foreach (self::pdo()->query('PRAGMA table_info(remember_tokens)')->fetchAll() as $r) $rtcols[] = $r['name'];
        if ($rtcols !== [] && !in_array('key_id', $rtcols, true)) {
            self::pdo()->exec('ALTER TABLE remember_tokens ADD COLUMN key_id INTEGER');
        }
        // Phase 2 columns on board_metrics (idempotent: only add if missing,
        // so re-running migrate on an existing Phase 1 database is safe).
        $cols = [];
        foreach (self::pdo()->query("PRAGMA table_info(board_metrics)")->fetchAll() as $r) $cols[] = $r['name'];
        $add = [
            'total_viewers' => 'INTEGER',
            'total_viewers_delta' => 'INTEGER',
            'total_viewers_delta_label' => 'TEXT',
        ];
        foreach ($add as $col => $type) {
            if (!in_array($col, $cols, true)) {
                self::pdo()->exec("ALTER TABLE board_metrics ADD COLUMN {$col} {$type}");
            }
        }
        // Phase 2 editor fields on analytics_boards (idempotent).
        $bcols = [];
        foreach (self::pdo()->query('PRAGMA table_info(analytics_boards)')->fetchAll() as $r) $bcols[] = $r['name'];
        $badd = ['metrics_updated_on' => 'TEXT', 'custom_text' => 'TEXT', 'trend_note_visible' => 'INTEGER DEFAULT 1',
            // Zero-bug loop round 5: the hotlink preview URL is kept on
            // the board so Retention/Likes render the <video> on every
            // fresh load, not only while the fetch session lives.
            'video_preview_url' => "TEXT DEFAULT ''",
            // Round 19: stored video dimensions (captured at download
            // time) so the preview players render in the video's own
            // aspect ratio. Nullable — old boards fall back to a
            // render-time ffprobe, then the thumbnail dimensions.
            'video_width' => 'INTEGER',
            'video_height' => 'INTEGER',
            // Round 61: "View data for other posts" — 3 random
            // thumbnails stored as JSON (see schema.sql); old boards
            // are backfilled on first view, never re-picked per load.
            'other_posts_thumbs' => "TEXT DEFAULT ''",
            // Step 10: exact link from a board to the fetched profile
            // video it analyses ("profile:<id>:<index>") — see
            // ProfileService::videoBoardRef. Empty for boards created
            // any other way.
            'profile_video_ref' => "TEXT DEFAULT ''",
            // fix78: board-level "reviewed" stamp. A successful Editor
            // Mode save = the user confirming the board as reviewed,
            // so the board-level Draft pill clears even while
            // untouched per-field Temporary markers stay truthful
            // (fix71 field-level behaviour, unchanged). NULL = never
            // reviewed (Draft shows while any temporary remains).
            'reviewed_at' => 'TEXT',
            // fix104: user-corrected chart axis labels (JSON per graph:
            // views/total_play/avg_watch/watched_full/new_followers/
            // retention/likes -> {y:[...],x_start,x_end,start_date}).
            // Only labels differing from computed defaults are stored.
            'chart_labels' => "TEXT DEFAULT ''", 'edit_version' => 'INTEGER NOT NULL DEFAULT 0'];
        foreach ($badd as $col => $type) {
            if (!in_array($col, $bcols, true)) {
                self::pdo()->exec("ALTER TABLE analytics_boards ADD COLUMN {$col} {$type}");
            }
        }
        // Profile Step 2 — Overview JSON per range (idempotent).
        $pcols = [];
        foreach (self::pdo()->query('PRAGMA table_info(profiles)')->fetchAll() as $r) $pcols[] = $r['name'];
        $padd = ['edit_version' => 'INTEGER NOT NULL DEFAULT 0', 'overview_7d' => 'TEXT', 'overview_28d' => 'TEXT',
            'overview_60d' => 'TEXT', 'overview_365d' => 'TEXT'];
        foreach ($padd as $col => $type) {
            if (!in_array($col, $pcols, true)) {
                self::pdo()->exec("ALTER TABLE profiles ADD COLUMN {$col} {$type}");
            }
        }
        // Profile Step 4 — Viewers JSON per range (idempotent).
        $vadd = ['viewers_7d' => 'TEXT', 'viewers_28d' => 'TEXT',
            'viewers_60d' => 'TEXT', 'viewers_365d' => 'TEXT'];
        foreach ($vadd as $col => $type) {
            if (!in_array($col, $pcols, true)) {
                self::pdo()->exec("ALTER TABLE profiles ADD COLUMN {$col} {$type}");
            }
        }
        // Profile Step 5 — Followers JSON per range (idempotent).
        $fadd = ['followers_7d' => 'TEXT', 'followers_28d' => 'TEXT',
            'followers_60d' => 'TEXT', 'followers_365d' => 'TEXT'];
        foreach ($fadd as $col => $type) {
            if (!in_array($col, $pcols, true)) {
                self::pdo()->exec("ALTER TABLE profiles ADD COLUMN {$col} {$type}");
            }
        }
        // Profile Step 7 — Content JSON per range (idempotent). The
        // Content tab's ranked lists become correctable in Editor Mode
        // (Step 3 open item); a saved range stores the edited lists
        // here, per range, like Overview/Viewers/Followers.
        $cadd = ['content_7d' => 'TEXT', 'content_28d' => 'TEXT',
            'content_60d' => 'TEXT', 'content_365d' => 'TEXT'];
        foreach ($cadd as $col => $type) {
            if (!in_array($col, $pcols, true)) {
                self::pdo()->exec("ALTER TABLE profiles ADD COLUMN {$col} {$type}");
            }
        }
        // fix78: per-tab "reviewed" stamp for Profile Analytics
        // (JSON: {"overview": "<iso>", "viewers": "...", ...}).
        // A successful Editor Mode save on a tab = the user
        // confirming that tab as reviewed, so its Temporary pill
        // clears for every range even while the per-range is_temp
        // markers stay truthful. Inspiration has no editor, so it
        // is never stamped and its pill honestly stays.
        if (!in_array('analytics_reviewed', $pcols, true)) {
            self::pdo()->exec("ALTER TABLE profiles ADD COLUMN analytics_reviewed TEXT NOT NULL DEFAULT ''");
        }
        // Profile p9corr — verified flag (TikWM/Novi fetch, 1 = the
        // account carries TikTok's blue verification check). Rendered
        // as a blue check next to the display name when 1; 0/absent
        // renders nothing (vaultclips9 is unverified, so nothing shows).
        if (!in_array('verified', $pcols, true)) {
            self::pdo()->exec('ALTER TABLE profiles ADD COLUMN verified INTEGER DEFAULT 0');
        }
        // h10 — avatar_url (TikWM avatar URL). schema.sql already
        // declares it, but migrate() never added it to existing DBs,
        // so live + fixture profiles have NO avatar_url column at all
        // (SELECT fails "no such column") and every avatar_url
        // fallback in the feed/player/profile views is dead.
        if (!in_array('avatar_url', $pcols, true)) {
            self::pdo()->exec("ALTER TABLE profiles ADD COLUMN avatar_url TEXT NOT NULL DEFAULT ''");
        }
        // Profile p9corr — header ledger backfill (same bug class as
        // the Studio card, deploy #13): Step 1 tempFill() gave the
        // header a fresh random_int() roll per profile (live: profile 2
        // = 42.5K/483.1K, profile 7 = 22.4K/159.8K), so the same account
        // showed different numbers on every fetch and never matched
        // real TikTok (5,229/83.7K/alpha-2DRT/badge 9+, Dec 4
        // recording). Correct ONLY vaultclips9 rows whose fields are
        // still listed in temp_fields (Temporary placeholders); a value
        // the user entered in Edit Mode is never in temp_fields, so it
        // is never touched (profile 1 keeps its 5,229/83.7K/alpha-2DRT/
        // badge 4). Other accounts are never touched — there is no
        // ledger for them. Corrected values STAY Temporary
        // (temp_fields untouched). No Backup::requestBackup() here:
        // migrate() runs on every container boot via bin/migrate.php
        // in docker-entrypoint.sh, AFTER bin/restore.php — so the
        // correction re-applies on every deploy/restart even if the
        // backup snapshot still holds the old random values.
        $headerLedger = [
            'following' => 15, 'followers' => 5229, 'likes' => 83700,
            'bio' => 'alpha-2DRT', 'badge_count' => '9+',
        ];
        foreach (self::pdo()->query("SELECT id, username, temp_fields, following, followers, likes, bio, badge_count FROM profiles WHERE LOWER(username) = 'vaultclips9'")->fetchAll() as $prow) {
            $ptemp = json_decode((string)($prow['temp_fields'] ?? ''), true);
            if (!is_array($ptemp)) $ptemp = [];
            $set = []; $vals = [];
            foreach ($headerLedger as $k => $v) {
                if (in_array($k, $ptemp, true) && (string)($prow[$k] ?? '') !== (string)$v) {
                    $set[] = $k . '=?'; $vals[] = $v;
                }
            }
            if ($set !== []) {
                $vals[] = $prow['id'];
                self::pdo()->prepare('UPDATE profiles SET ' . implode(', ', $set) . ' WHERE id=?')->execute($vals);
            }
        }
        // Profile Studio-card seed correction (Step 7-studio): the
        // Step 1 tempFill() gave the Studio card a fresh random_int()
        // roll per profile (live: 21.1K/-3/136, 1,269/43/372,
        // 18.9K/-18/203) while real TikTok shows the stable ledger
        // values (11K ▲25% / -1 ▼0% / 49 ▼2% — the user's own real
        // TikTok Studio record, fix73: measured from his real Studio
        // screenshot 96150_60_sr23.jpg; the old 12K/+109%/-4/51/-47%
        // ledger was wrong). Correct
        // ONLY fields still listed in temp_fields (Temporary
        // placeholders); a value the user entered in Studio Editor
        // Mode is never in temp_fields, so it is never touched.
        // Corrected values STAY Temporary (temp_fields untouched).
        // No Backup::requestBackup() here: migrate() runs on every
        // container boot via bin/migrate.php in docker-entrypoint.sh,
        // AFTER bin/restore.php — so the correction re-applies on
        // every deploy/restart even if the backup snapshot still
        // holds the old random values. (It does NOT run on every
        // request: public/index.php only calls migrate() when the
        // users table is missing, i.e. first setup.)
        if (in_array('studio_post_views', $pcols, true)) {
            $studioLedger = [
                'studio_post_views' => 19000, 'studio_post_views_delta' => '+73%',
                'studio_net_followers' => 4, 'studio_net_followers_delta' => '+0%',
                'studio_likes' => 102, 'studio_likes_delta' => '+112%',
            ];
            foreach (self::pdo()->query('SELECT id, temp_fields, studio_post_views, studio_post_views_delta, studio_net_followers, studio_net_followers_delta, studio_likes, studio_likes_delta FROM profiles')->fetchAll() as $prow) {
                $ptemp = json_decode((string)($prow['temp_fields'] ?? ''), true);
                if (!is_array($ptemp)) $ptemp = [];
                $set = []; $vals = [];
                foreach ($studioLedger as $k => $v) {
                    if (in_array($k, $ptemp, true) && (string)($prow[$k] ?? '') !== (string)$v) {
                        $set[] = $k . '=?'; $vals[] = $v;
                    }
                }
                if ($set !== []) {
                    $vals[] = $prow['id'];
                    self::pdo()->prepare('UPDATE profiles SET ' . implode(', ', $set) . ' WHERE id=?')->execute($vals);
                }
            }
        }
        // fix203 (2026-12-15): Viewers 7d/28d/60d graphs corrected
        // exact from the user's real TikTok screenshots. A stored
        // Editor Mode blob overrides the seed, so update ONLY the
        // graph fields (series + axis + chart dates) in stored
        // blobs once, marked _graph_fix203. Tiles, date_label,
        // gender/age/locations and every other user correction
        // stay untouched; after the mark, later Editor Mode graph
        // edits are never overwritten (updateViewers saves from
        // the seed, which carries the mark). No backup request:
        // migrate() re-applies on boot after restore until the
        // marked blob is in the backup snapshot.
        if (in_array('viewers_7d', $pcols, true) && is_file(APP_ROOT . '/src/viewers_seed.php')) {
            $fx203Seed = require APP_ROOT . '/src/viewers_seed.php';
            foreach (['7d', '28d', '60d'] as $fx203Range) {
                $fx203Col = 'viewers_' . $fx203Range;
                if (!in_array($fx203Col, $pcols, true)) continue;
                $fx203Graph = $fx203Seed[$fx203Range] ?? null;
                if (!is_array($fx203Graph)) continue;
                $fx203Rows = self::pdo()->query("SELECT id, {$fx203Col} AS blob FROM profiles WHERE {$fx203Col} IS NOT NULL AND {$fx203Col} != ''")->fetchAll();
                foreach ($fx203Rows as $fx203Row) {
                    $fx203Data = json_decode((string)$fx203Row['blob'], true);
                    if (!is_array($fx203Data) || !empty($fx203Data['_graph_fix203'])) continue;
                    foreach (['chart_start', 'chart_end', 'x_start', 'x_end', 'y_axis_total', 'y_axis_new', 'series'] as $fx203Key) {
                        $fx203Data[$fx203Key] = $fx203Graph[$fx203Key] ?? null;
                    }
                    $fx203Data['_graph_fix203'] = true;
                    self::pdo()->prepare("UPDATE profiles SET {$fx203Col}=? WHERE id=?")
                        ->execute([json_encode($fx203Data), $fx203Row['id']]);
                }
            }
        }
        // fix208 (2026-12-15): Most active Days last bar missing tha
        // (seed days[6]=0) — right side last light-blue bar ke baad
        // bara khali gap, real TikTok mein 7th bar y-axis labels ke
        // paas hai (97078: last bar right 322.6 CSS, labels 344.4).
        // Stored blob seed ko override karta hai, is liye one-time:
        // sirf jab last day 0 ho aur baqi din nonzero hon, last =
        // pichla din (Temporary, Editor Mode mein correct ho sakta
        // hai). _ma_fix208 mark ke baad later Editor edits (0 bhi)
        // kabhi overwrite nahi honge. Viewers + Followers dono.
        foreach (['viewers', 'followers'] as $fx208Kind) {
            foreach (['7d', '28d', '60d', '365d'] as $fx208Range) {
                $fx208Col = $fx208Kind . '_' . $fx208Range;
                if (!in_array($fx208Col, $pcols, true)) continue;
                $fx208Rows = self::pdo()->query("SELECT id, {$fx208Col} AS blob FROM profiles WHERE {$fx208Col} IS NOT NULL AND {$fx208Col} != ''")->fetchAll();
                foreach ($fx208Rows as $fx208Row) {
                    $fx208Data = json_decode((string)$fx208Row['blob'], true);
                    if (!is_array($fx208Data) || !empty($fx208Data['_ma_fix208'])) continue;
                    $fx208Days = $fx208Data['most_active']['days'] ?? null;
                    if (is_array($fx208Days) && count($fx208Days) === 7
                        && (float)($fx208Days[6] ?? 0) <= 0 && (float)($fx208Days[5] ?? 0) > 0) {
                        $fx208Data['most_active']['days'][6] = $fx208Days[5];
                        if (isset($fx208Data['most_active']['days_peak'])) {
                            $fx208Data['most_active']['days_peak'] = array_search(max($fx208Data['most_active']['days']), $fx208Data['most_active']['days'], true);
                        }
                    }
                    $fx208Data['_ma_fix208'] = true;
                    self::pdo()->prepare("UPDATE profiles SET {$fx208Col}=? WHERE id=?")
                        ->execute([json_encode($fx208Data), $fx208Row['id']]);
                }
            }
        }

        // fix209 (2026-12-15): Studio + Overview 7d + Viewers
        // 7d/28d/60d exact from the user's real TikTok screenshots
        // 97083-97087 (user: Editor Mode mein edit karke exact kar
        // do). Stored blobs seed ko override karte hain, is liye
        // one-time correction: Overview/Viewers blobs mein sirf
        // screenshot wale fields (date/tiles/deltas/axis/graph/
        // gender/traffic) seed se set, _fix209 mark — baad ke
        // Editor Mode edits kabhi overwrite nahi honge (seeds
        // mark carry karte hain). Age/Locations/Most active/
        // Creators/Posts untouched. Studio card columns ka koi
        // blob mark nahi, is liye settings flag one-time gate hai;
        // flag ke baad Studio Editor edits permanent rahenge.
        // No backup request: migrate() boot par restore ke baad
        // re-apply karta hai jab tak marked data backup mein na ho.
        if (in_array('studio_post_views', $pcols, true)) {
            self::pdo()->exec("CREATE TABLE IF NOT EXISTS settings (key TEXT PRIMARY KEY, value TEXT NOT NULL DEFAULT '', updated_at TEXT NOT NULL DEFAULT (datetime('now')))");
            $fx209Flag = self::pdo()->query("SELECT value FROM settings WHERE key='fix209_studio'")->fetchColumn();
            if ($fx209Flag === false) {
                self::pdo()->exec("UPDATE profiles SET studio_post_views=19000, studio_post_views_delta='+73%', studio_net_followers=4, studio_net_followers_delta='+0%', studio_likes=102, studio_likes_delta='+112%'");
                self::pdo()->prepare("INSERT INTO settings (key, value) VALUES ('fix209_studio', '1') ON CONFLICT(key) DO UPDATE SET value='1'")
                    ->execute();
            }
        }
        if (in_array('overview_7d', $pcols, true) && is_file(APP_ROOT . '/src/overview_seed.php')) {
            $fx209Ov = (require APP_ROOT . '/src/overview_seed.php')['7d'] ?? null;
            if (is_array($fx209Ov)) {
                $fx209Rows = self::pdo()->query("SELECT id, overview_7d AS blob FROM profiles WHERE overview_7d IS NOT NULL AND overview_7d != ''")->fetchAll();
                foreach ($fx209Rows as $fx209Row) {
                    $fx209Data = json_decode((string)$fx209Row['blob'], true);
                    if (!is_array($fx209Data) || !empty($fx209Data['_fix209'])) continue;
                    foreach (['date_label', 'chart_start', 'chart_end', 'x_start', 'x_end', 'y_axis', 'tiles', 'traffic', 'series'] as $fx209Key) {
                        $fx209Data[$fx209Key] = $fx209Ov[$fx209Key] ?? null;
                    }
                    unset($fx209Data['chart_labels'], $fx209Data['series_labels']);
                    $fx209Data['_fix209'] = true;
                    self::pdo()->prepare("UPDATE profiles SET overview_7d=? WHERE id=?")
                        ->execute([json_encode($fx209Data), $fx209Row['id']]);
                }
            }
        }
        if (in_array('viewers_7d', $pcols, true) && is_file(APP_ROOT . '/src/viewers_seed.php')) {
            $fx209Seed = require APP_ROOT . '/src/viewers_seed.php';
            foreach (['7d', '28d', '60d'] as $fx209Range) {
                $fx209Col = 'viewers_' . $fx209Range;
                if (!in_array($fx209Col, $pcols, true)) continue;
                $fx209Src = $fx209Seed[$fx209Range] ?? null;
                if (!is_array($fx209Src)) continue;
                $fx209Rows = self::pdo()->query("SELECT id, {$fx209Col} AS blob FROM profiles WHERE {$fx209Col} IS NOT NULL AND {$fx209Col} != ''")->fetchAll();
                foreach ($fx209Rows as $fx209Row) {
                    $fx209Data = json_decode((string)$fx209Row['blob'], true);
                    if (!is_array($fx209Data) || !empty($fx209Data['_fix209'])) continue;
                    foreach (['date_label', 'chart_start', 'chart_end', 'x_start', 'x_end', 'y_axis_total', 'y_axis_new', 'tiles', 'series', 'gender'] as $fx209Key) {
                        $fx209Data[$fx209Key] = $fx209Src[$fx209Key] ?? null;
                    }
                    $fx209Data['_fix209'] = true;
                    self::pdo()->prepare("UPDATE profiles SET {$fx209Col}=? WHERE id=?")
                        ->execute([json_encode($fx209Data), $fx209Row['id']]);
                }
            }
        }
        // Profile Step 8-thumb — small grid thumbnails (240px JPEG q70):
        // the profile grid used to serve 25 full-size covers (live:
        // 4.19 MB total, worst a 1080x1454 PNG at 1.13 MB) and on a
        // ~16-20 KB/s link Chrome gave up on some tiles, leaving
        // broken-image icons. New covers get a small variant at store
        // time (ThumbnailStore::storeBytes); this backfill creates the
        // variant for every pre-existing cover (jpg/jpeg/png/webp;
        // videos and GIFs skipped; only when the variant is missing).
        // Idempotent and safe on boot: GD-gated, per-file try/catch,
        // never throws, never touches the full files. No
        // Backup::requestBackup() here: this is not a profile write —
        // migrate() re-applies on every container boot after restore,
        // and the next write-triggered backup snapshots the variants.
        $updir = APP_ROOT . '/storage/uploads';
        if (is_dir($updir) && function_exists('imagecreatefromstring') && class_exists('ThumbnailStore')) {
            foreach (glob($updir . '/*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [] as $file) {
                $base = basename((string)$file);
                if (str_ends_with(strtolower($base), '_s.jpg') || str_ends_with(strtolower($base), '_m.jpg')) continue;
                try { ThumbnailStore::makeSmallVariant('storage/uploads/' . $base); } catch (Throwable) { /* next file */ }
                // fix246: board hero/poster 480px variant backfill bhi.
                try { ThumbnailStore::makeMediumVariant('storage/uploads/' . $base); } catch (Throwable) { /* next file */ }
            }
        }
    }

    public static function reset(): void {
        // Step 3 (backup/restore): after a restore replaces the DB file,
        // the already-open PDO still points at the old (unlinked) file —
        // drop it so the next pdo() call re-opens the restored file.
        self::$pdo = null;
    }

    public static function tableExists(string $table): bool {
        $st = self::pdo()->prepare("SELECT name FROM sqlite_master WHERE type='table' AND name=?");
        $st->execute([$table]);
        return (bool) $st->fetchColumn();
    }
}
