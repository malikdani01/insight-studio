<?php
declare(strict_types=1);
// Board domain logic: create / read / update-metadata / delete (soft),
// search + pagination, dashboard counts, demo dataset. Metrics are
// source data: they are written only at import/fetch time, never edited
// through the metadata editor. Time-series points for a board whose
// source is manual/csv/demo (the user's own records) may be corrected
// via the data-points editor; every such edit is audited and the source
// label never changes.
final class BoardService {
    /**
     * $extra (Phase 2, all optional, stored only when the source provides them):
     *  retention: [['t'=>s,'pct'=>%],...], engagement: ['likes'=>[...]],
     *  search: [['label'=>query,'pct'=>%],...], children: [['parent'=>..,'label'=>..,'pct'=>..],...].
     */
    public static function create(int $wsId, int $userId, array $board, ?array $metrics, array $series = [], array $audience = [], array $words = [], array $extra = []): int {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare(
                'INSERT INTO analytics_boards (workspace_id, user_id, title, description, platform, source_type, source_label, video_url, status, period_start, period_end)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?)');
            $st->execute([
                $wsId, $userId, $board['title'], $board['description'] ?? '',
                'tiktok', $board['source_type'], source_label($board['source_type']),
                $board['video_url'] ?? '', $board['status'] ?? 'published',
                $board['period_start'] ?? null, $board['period_end'] ?? null,
            ]);
            $id = (int)$pdo->lastInsertId();
            if (!empty($board['metrics_updated_on']) || !empty($board['custom_text'])) {
                $pdo->prepare('UPDATE analytics_boards SET metrics_updated_on=?, custom_text=? WHERE id=?')
                    ->execute([$board['metrics_updated_on'] ?? null, $board['custom_text'] ?? null, $id]);
            }
            if ($metrics) self::saveMetrics($id, $metrics);
            self::saveSeries($id, $series);
            self::saveAudience($id, $audience);
            self::saveWords($id, $words);
            if (!empty($extra['retention'])) self::saveRetention($id, $extra['retention']);
            foreach (['likes'] as $kind) {
                if (!empty($extra['engagement'][$kind])) self::saveEngagement($id, $kind, $extra['engagement'][$kind]);
            }
            if (!empty($extra['search'])) self::saveSearch($id, $extra['search']);
            if (!empty($extra['children'])) self::saveChildren($id, $extra['children']);
            // Round 19: per-metric trend series (other four metrics;
            // views lives in time_series) + Creation Inspiration list.
            if (!empty($extra['trends'])) foreach ($extra['trends'] as $kind => $pts) self::saveMetricSeries($id, $kind, $pts);
            if (!empty($extra['inspiration'])) self::saveInspiration($id, $extra['inspiration']);
            // Round 61: pick the 3 random "View data for other posts"
            // thumbnails AT CREATION (6 Inspiration thumbs + the board's
            // own thumbnail when the caller passes it in
            // $board['thumbnail_path'] — create() never inserts that key
            // itself) and store them, fixed per board.
            self::storeOtherPostsThumbs($id, self::pickOtherPostsThumbs($board['thumbnail_path'] ?? null));
            // Per-field provenance at creation: fetched / csv / manual / demo.
            $prov = source_to_provenance($board['source_type']);
            $keys = [];
            if ($metrics) foreach (array_keys($metrics) as $c) { if (($metrics[$c] ?? '') !== '' && $metrics[$c] !== null) $keys[] = 'metrics.' . $c; }
            if ($series) $keys[] = 'series.views';
            foreach (array_keys($audience) as $k) $keys[] = 'audience.' . $k;
            if ($words) $keys[] = 'top_words';
            if (!empty($extra['retention'])) $keys[] = 'retention';
            foreach (['likes'] as $k) if (!empty($extra['engagement'][$k])) $keys[] = 'engagement.' . $k;
            if (!empty($extra['search'])) $keys[] = 'search';
            if (!empty($extra['children'])) $keys[] = 'locations.children';
            if (!empty($extra['trends'])) foreach (array_keys($extra['trends']) as $k) $keys[] = 'series.' . $k;
            if (!empty($extra['inspiration'])) $keys[] = 'inspiration';
            if ($keys) self::markProvenanceMany($id, $keys, $prov);
            Audit::log($wsId, $userId, 'board.create', 'board', $id, $board['title'] . ' (' . $board['source_type'] . ')');
            $pdo->commit();
            // Step 3: a board was created — back it up (fire-and-forget;
            // no-op when backup is not configured).
            Backup::requestBackup();
            return $id;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Parse a Create-form POST into the analysis shape validateAnalysis()
     * takes (metrics / series / retention / likes_series /
     * search / children / words / audience + title / description /
     * posted_date / metrics_updated_on / custom_text). Raw values
     * are kept as typed (human formats like "5k", "1d:5h:13m", "0:07"
     * pass through — normalizeForCreate() converts them after validation).
     * Flat legacy field names (views, likes, ...) are read for the basic
     * metrics; the new sections use the same editor-style names as
     * /boards/{id}/analysis (series[label][], audience[gender][pct][]...).
     * The old Viewer Split Overrides (ov_*) still work as shortcuts: they
     * only fill a kind when no explicit rows were submitted for it.
     */
    public static function parseCreateForm(array $p): array {
        $zip2 = function (array $arr, string $k1, string $k2): array {
            $out = [];
            $a = $arr[$k1] ?? []; $b = $arr[$k2] ?? [];
            for ($i = 0, $n = max(count($a), count($b)); $i < $n; $i++) {
                $out[] = [$k1 => $a[$i] ?? '', $k2 => $b[$i] ?? ''];
            }
            return $out;
        };
        $zip3 = function (array $arr, string $k1, string $k2, string $k3): array {
            $out = [];
            $a = $arr[$k1] ?? []; $b = $arr[$k2] ?? []; $c = $arr[$k3] ?? [];
            for ($i = 0, $n = max(count($a), count($b), count($c)); $i < $n; $i++) {
                $out[] = [$k1 => $a[$i] ?? '', $k2 => $b[$i] ?? '', $k3 => $c[$i] ?? ''];
            }
            return $out;
        };
        $uploadedAt = trim((string)($p['uploaded_at'] ?? ''));
        $posted = ''; $postedTime = '';
        if ($uploadedAt !== '' && preg_match('/^(\d{4}-\d{2}-\d{2})(?: (\d{1,2}):(\d{2}))?/', str_replace('T', ' ', $uploadedAt), $mm)) {
            $posted = $mm[1];
            // Keep the time the user picked (or the fetch stored) — the
            // board shows "Posted on Aug 4, 2026, 2:55 PM" when a time
            // exists, date-only when it does not. Never fabricated.
            if (isset($mm[2], $mm[3])) $postedTime = sprintf('%02d:%02d', (int)$mm[2], (int)$mm[3]);
        }
        $input = [
            'title' => trim((string)($p['title'] ?? '')),
            'description' => trim((string)($p['description'] ?? '')),
            'video_url' => trim((string)($p['video_url'] ?? '')),
            'posted_date' => $posted,
            'posted_time' => $postedTime,
            'uploaded_at' => $uploadedAt,
            'metrics_updated_on' => trim((string)($p['metrics_updated_on'] ?? '')),
            'custom_text' => trim((string)($p['custom_text'] ?? '')),
            'metrics' => [
                'views' => $p['views'] ?? '', 'likes' => $p['likes'] ?? '',
                'comments' => $p['comments'] ?? '', 'shares' => $p['shares'] ?? '',
                'saves' => $p['saves'] ?? '',
                'avg_watch_time_s' => $p['avg_watch_time_s'] ?? '',
                'video_duration_s' => $p['video_duration_s'] ?? '',
                'new_followers' => $p['new_followers'] ?? '',
                'total_play_time_s' => $p['total_play_time_s'] ?? '',
                'watched_full_pct' => $p['watched_full_pct'] ?? '',
                'avg_watched_pct' => $p['avg_watched_pct'] ?? '',
                'most_stopped_at' => trim((string)($p['most_stopped_at'] ?? '')),
                'most_liked_at' => trim((string)($p['most_liked_at'] ?? '')),
                'total_viewers' => $p['total_viewers'] ?? '',
                'total_viewers_delta' => $p['total_viewers_delta'] ?? '',
                'total_viewers_delta_label' => trim((string)($p['total_viewers_delta_label'] ?? '')),
            ],
            'series' => $zip2($p['series'] ?? [], 'label', 'value'),
            // Round 19 trend series (views stays in 'series').
            'trend_total_play' => $zip2($p['trend_total_play'] ?? [], 'label', 'value'),
            'trend_avg_watch' => $zip2($p['trend_avg_watch'] ?? [], 'label', 'value'),
            'trend_watched_full' => $zip2($p['trend_watched_full'] ?? [], 'label', 'value'),
            'trend_new_followers' => $zip2($p['trend_new_followers'] ?? [], 'label', 'value'),
            'inspiration' => $zip3($p['inspiration'] ?? [], 'title', 'author', 'likes'),
            'retention' => $zip2($p['retention'] ?? [], 't', 'pct'),
            'likes_series' => $zip2($p['likes_series'] ?? [], 't', 'pct'),
            'search' => $zip2($p['search'] ?? [], 'label', 'pct'),
            'children' => $zip3($p['children'] ?? [], 'parent', 'label', 'pct'),
            'words' => $zip2($p['words'] ?? [], 'word', 'cnt'),
            'country_preset' => trim((string)($p['country_preset'] ?? 'Tier 1 mostly')),
            'country_limit' => $p['country_limit'] ?? 10,
            'ov_new_viewers' => $p['ov_new_viewers'] ?? '',
            'ov_followers' => $p['ov_followers'] ?? '',
            'ov_male' => $p['ov_male'] ?? '',
            'ov_locations' => trim((string)($p['ov_locations'] ?? '')),
        ];
        $aud = [];
        foreach (['gender', 'age', 'location', 'traffic', 'viewer_type'] as $k) {
            $aud[$k] = $zip2($p['audience'][$k] ?? [], 'label', 'pct');
        }
        $hasRows = function (array $rows): bool {
            foreach ($rows as $r) {
                if (trim((string)($r['label'] ?? '')) !== '' || trim((string)($r['pct'] ?? '')) !== '') return true;
            }
            return false;
        };
        // Legacy shortcuts — only when the user did not fill the full rows.
        if (!$hasRows($aud['viewer_type'])) {
            $vt = [];
            if (($p['ov_new_viewers'] ?? '') !== '' && is_numeric($p['ov_new_viewers'])) {
                $n = (float)$p['ov_new_viewers'];
                $vt[] = ['label' => 'New viewers', 'pct' => $n];
                $vt[] = ['label' => 'Returning viewers', 'pct' => 100 - $n];
            }
            if (($p['ov_followers'] ?? '') !== '' && is_numeric($p['ov_followers'])) {
                $f = (float)$p['ov_followers'];
                $vt[] = ['label' => 'Followers', 'pct' => $f];
                $vt[] = ['label' => 'Non-followers', 'pct' => 100 - $f];
            }
            if ($vt) $aud['viewer_type'] = $vt;
        }
        if (!$hasRows($aud['gender']) && ($p['ov_male'] ?? '') !== '' && is_numeric($p['ov_male'])) {
            $m = (float)$p['ov_male'];
            $aud['gender'] = [['label' => 'Male', 'pct' => $m], ['label' => 'Female', 'pct' => 100 - $m]];
        }
        if (!$hasRows($aud['location']) && trim((string)($p['ov_locations'] ?? '')) !== '') {
            $limit = max(1, min(20, (int)($p['country_limit'] ?? 10)));
            $pairs = CsvImport::parsePairs(str_replace("\n", ';', trim((string)$p['ov_locations'])));
            if ($pairs !== null) $aud['location'] = array_slice($pairs, 0, $limit);
        }
        $input['audience'] = $aud;
        return $input;
    }

    /** Convert a validated create-form input's human formats ("5k",
     * "1d:5h:13m", "21s", "0%", "0:07") to plain numbers. Values that do
     * not parse are left as-is (validation already rejected them). */
    public static function normalizeForCreate(array $input): array {
        return self::normalizeAnalysisInput($input);
    }

    /**
     * Generate AI — starter retention curve (server-side twin of the
     * editor's Auto graph in public/assets/js/app.js; keep the two in
     * sync). Formula: with avg-watched A% (0 < A < 100), decay power
     * p = 100/A − 1 and pct(t) = 100 · (1 − t/duration)^p at 9 evenly
     * spaced times t = 0..duration. If a most-stopped time S is given,
     * points after S are multiplied by 0.6 (the sharp drop where most
     * viewers left). At t=0 pct is 100; at t=duration pct is 0. Derived
     * ONLY from the user's own entered avg-watched % / duration /
     * most-stopped time — nothing else is read, and traffic, gender, age,
     * locations, search and top words are never filled by this. Every
     * point stays editable in Editor Mode afterwards.
     */
    public static function starterRetention(float $duration, ?float $avgWatchedPct, ?string $mostStoppedAt): array {
        $avg = $avgWatchedPct ?? 50.0;
        $p = ($avg > 0 && $avg < 100) ? (100 / $avg - 1) : 1.0;
        $stopped = ($mostStoppedAt !== null && trim($mostStoppedAt) !== '') ? parse_mmss($mostStoppedAt) : null;
        $rows = [];
        for ($i = 0; $i <= 8; $i++) {
            $t = round($duration * $i / 8, 1);
            $pct = 100 * pow(1 - $t / $duration, $p);
            if ($stopped !== null && $t > $stopped) $pct *= 0.6;
            $rows[] = ['t' => $t, 'pct' => max(0, round($pct, 1))];
        }
        return $rows;
    }

    /**
     * Generate AI — starter likes-timing curve (server-side twin of the
     * editor's Auto graph). Rises linearly from 20% at 0:00 to 100% at
     * the most-liked time, then falls linearly to 0% at the end of the
     * video. 8 evenly spaced points. Only from the user's own entered
     * most-liked time + duration. Every point stays editable afterwards.
     */
    public static function starterLikes(float $duration, ?string $mostLikedAt): array {
        $peak = ($mostLikedAt !== null && trim($mostLikedAt) !== '') ? parse_mmss($mostLikedAt) : null;
        // No most-liked time given: peak mid-video (a curve peaking at
        // 0:00 looks suspicious — the reference peaks mid-video). 4/7 of
        // the duration is a sample point of the 8-point curve, so the
        // peak lands exactly on a point.
        $peak = $peak ?? $duration * 4 / 7;
        $rows = [];
        for ($i = 0; $i <= 7; $i++) {
            $t = round($duration * $i / 7, 1);
            if ($t <= $peak) $pct = $peak > 0 ? 20 + 80 * ($t / $peak) : 100;
            else $pct = $duration > $peak ? 100 * (1 - ($t - $peak) / ($duration - $peak)) : 0;
            $rows[] = ['t' => $t, 'pct' => max(0, round($pct, 1))];
        }
        return $rows;
    }

    /**
     * Create a board from a validated + normalized create-form input
     * (see parseCreateForm / normalizeForCreate). Returns
     * ['id'=>int, 'ai_notes'=>[...], 'ai_source'=>string].
     * $mode: 'exact' (save exactly what was entered), 'ai' (Generate AI —
     * Gemini fills empty curves + derived total play, local starter
     * formulas when Gemini is not configured or fails), 'graphs'
     * (Generate Graphs — curves only, no other field filled). $ai=true
     * is the old spelling of 'ai'. Everything else empty stays empty
     * and shows as Not available. The caller (route) owns uploads,
     * audit and the flash message.
     */
    public static function createFromForm(int $wsId, int $userId, array $input, bool|string $ai = false, ?callable $http = null, string $sourceType = 'manual', string $thumbnailPath = ''): array {
        $mode = $ai === true || $ai === 'ai' ? 'ai' : ($ai === 'graphs' ? 'graphs' : 'exact');
        $timed = function (array $rows): array {
            $out = [];
            foreach ($rows as $p) {
                if (($p['t'] ?? '') === '' || ($p['pct'] ?? '') === '' || $p['t'] === null || $p['pct'] === null) continue;
                $out[] = ['t' => (float)$p['t'], 'pct' => (float)$p['pct']];
            }
            return $out;
        };
        $series = [];
        foreach ($input['series'] ?? [] as $p) {
            // fix275: label/date optional — empty label + value still a point.
            if (($p['value'] ?? '') === '' || $p['value'] === null) continue;
            $series[] = ['label' => trim((string)($p['label'] ?? '')), 'value' => (float)$p['value']];
        }
        $retention = $timed($input['retention'] ?? []);
        $likes = $timed($input['likes_series'] ?? []);
        $aud = [];
        foreach (['gender', 'age', 'location', 'traffic', 'viewer_type'] as $k) {
            $rows = [];
            foreach (($input['audience'][$k] ?? []) as $r) {
                if (trim((string)($r['label'] ?? '')) === '' || ($r['pct'] ?? '') === '' || $r['pct'] === null) continue;
                $rows[] = ['label' => trim((string)$r['label']), 'pct' => (float)$r['pct']];
            }
            if ($rows) $aud[$k] = $rows;
        }
        $search = [];
        foreach ($input['search'] ?? [] as $r) {
            if (trim((string)($r['label'] ?? '')) === '' || ($r['pct'] ?? '') === '' || $r['pct'] === null) continue;
            $search[] = ['label' => trim((string)$r['label']), 'pct' => (float)$r['pct']];
        }
        $children = [];
        foreach ($input['children'] ?? [] as $r) {
            if (trim((string)($r['parent'] ?? '')) === '' || trim((string)($r['label'] ?? '')) === '' || ($r['pct'] ?? '') === '' || $r['pct'] === null) continue;
            $children[] = ['parent' => trim((string)$r['parent']), 'label' => trim((string)$r['label']), 'pct' => (float)$r['pct']];
        }
        $words = [];
        foreach ($input['words'] ?? [] as $w) {
            if (trim((string)($w['word'] ?? '')) === '' || ($w['cnt'] ?? '') === '' || $w['cnt'] === null) continue;
            $words[] = ['word' => trim((string)$w['word']), 'cnt' => (int)$w['cnt']];
        }
        // Round 19 trend series (one per-day table per metric) +
        // Creation Inspiration rows. Trend values are plain numbers
        // (hours / seconds / % / counts — parse_human already ran in
        // normalizeForCreate); a trend with no rows stays empty.
        $trends = [];
        foreach (self::TREND_KINDS as $kind) {
            $pts = [];
            foreach ($input['trend_' . $kind] ?? [] as $p) {
                if (($p['value'] ?? '') === '' || $p['value'] === null) continue; // fix275 label optional
                $pts[] = ['label' => trim((string)($p['label'] ?? '')), 'value' => (float)$p['value']];
            }
            if ($pts) $trends[$kind] = $pts;
        }
        $inspiration = [];
        foreach ($input['inspiration'] ?? [] as $r) {
            if (trim((string)($r['title'] ?? '')) === '') continue;
            $inspiration[] = ['title' => trim((string)$r['title']), 'author' => trim((string)($r['author'] ?? '')), 'likes' => ($r['likes'] ?? '') === '' ? null : (float)$r['likes']];
        }
        // Round 19 auto-sort (follow-up): Traffic / Search / Locations
        // order is DERIVED from their values — biggest % on top — so
        // the stored order is already sorted at creation, not only at
        // render. Locations pin "Other" last. Gender/age/viewer types
        // keep their fixed order and are never value-sorted.
        if (!empty($aud['traffic'])) $aud['traffic'] = self::sortPctRowsDesc($aud['traffic']);
        if (!empty($aud['location'])) $aud['location'] = self::sortPctRowsDesc($aud['location'], true);
        if (!empty($aud['gender'])) $aud['gender'] = self::pinGenderOtherLast($aud['gender']);
        if ($search) $search = self::sortPctRowsDesc($search);
        if ($children) {
            $byParent = [];
            foreach ($children as $c) $byParent[$c['parent']][] = $c;
            $children = [];
            foreach ($byParent as $list) foreach (self::sortPctRowsDesc($list, true) as $c) $children[] = $c;
        }
        $metrics = $input['metrics'] ?? [];
        // Generate AI / Generate Graphs — fill only the tables the user
        // left empty. Gemini first when a key is configured; otherwise
        // (or when Gemini fails / returns nothing usable) the local
        // starter formulas. Traffic, gender, age, locations, search and
        // top words are never filled by either path.
        $aiNotes = [];
        $aiSource = 'none';
        if ($mode !== 'exact') {
            $fill = GeminiClient::completeCurves($input, $mode, $http);
            $aiSource = $fill['source'];
            $aiNotes = $fill['notes'];
            $fd = $fill['data'];
            if (!empty($fd['retention']) && !$retention) $retention = array_map(fn($p) => ['t' => (float)$p['t'], 'pct' => (float)$p['pct']], $fd['retention']);
            if (!empty($fd['likes_series']) && !$likes) $likes = array_map(fn($p) => ['t' => (float)$p['t'], 'pct' => (float)$p['pct']], $fd['likes_series']);
            if (!empty($fd['series']) && !$series) $series = $fd['series'];
            if (isset($fd['total_play_time_s']) && ($metrics['total_play_time_s'] ?? '') === '') {
                $metrics['total_play_time_s'] = $fd['total_play_time_s'];
            }
        }
        $extra = array_filter([
            'retention' => $retention,
            'engagement' => array_filter(['likes' => $likes]),
            'search' => $search,
            'children' => $children,
            'trends' => $trends,
            'inspiration' => $inspiration,
        ]);
        $posted = trim((string)($input['posted_date'] ?? ''));
        // A human-typed date ("12/2/2026") is normalised to ISO here so
        // what is stored — and validated — is always YYYY-MM-DD.
        if ($posted !== '') $posted = parse_human_date($posted) ?? $posted;
        $postedTime = trim((string)($input['posted_time'] ?? ''));
        if ($posted !== '' && $postedTime !== '' && preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $postedTime)) {
            $posted .= ' ' . $postedTime . ':00';
        }
        $updatedOn = trim((string)($input['metrics_updated_on'] ?? ''));
        if ($updatedOn !== '') $updatedOn = parse_human_date($updatedOn) ?? $updatedOn;
        $custom = trim((string)($input['custom_text'] ?? ''));
        // Round 23: a board created from a reviewed fetch records
        // source Apify fetch ('integration'), never Manual entry — the
        // loop test saw the archive badge and the Inspiration footer
        // both read "Manual entry" for a fetched board. Only the two
        // sources a form can honestly produce are accepted here.
        $sourceType = in_array($sourceType, ['manual', 'integration'], true) ? $sourceType : 'manual';
        $id = self::create($wsId, $userId, [
            'title' => trim((string)$input['title']),
            'description' => trim((string)($input['description'] ?? '')),
            'source_type' => $sourceType,
            'video_url' => trim((string)($input['video_url'] ?? '')),
            // Round 61: an uploaded thumbnail (passed by the route, which
            // stores the upload before creating the board) joins the
            // creation-time "other posts" pick (create() uses this key
            // for the pick only).
            'thumbnail_path' => $thumbnailPath,
            'status' => 'published',
            'period_start' => $posted !== '' ? $posted : null,
            'period_end' => $posted !== '' ? $posted : null,
            'metrics_updated_on' => $updatedOn !== '' ? $updatedOn : null,
            'custom_text' => $custom !== '' ? $custom : null,
        ], $metrics, $series, $aud, $words, $extra);
        // AUTO-FILL ON GENERATE (user flow, 2026-12-03): every section
        // the user left empty is filled with placeholder values so the
        // complete analytic opens at once — no separate step. Fetched /
        // entered values are never overwritten (addPlaceholders only
        // touches empty fields); everything filled is provenance
        // 'temporary' and the board shows the single small Draft pill
        // until each value is corrected in Editor Mode.
        $created = self::find($wsId, $id);
        if ($created) self::addPlaceholders($wsId, $userId, $created);
        self::refreshPeriodEnd($wsId, $id);
        return ['id' => $id, 'ai_notes' => $aiNotes, 'ai_source' => $aiSource];
    }

    public static function saveMetrics(int $boardId, array $m): void {
        $cols = ['views','likes','comments','shares','saves','avg_watch_time_s','video_duration_s',
            'new_followers','total_play_time_s','watched_full_pct','avg_watched_pct',
            'most_stopped_at','most_liked_at','total_viewers','total_viewers_delta',
            'total_viewers_delta_label'];
        $vals = [];
        foreach ($cols as $c) $vals[] = ($m[$c] ?? '') === '' ? null : $m[$c];
        Database::pdo()->prepare(
            'INSERT INTO board_metrics (board_id,' . implode(',', $cols) . ')
             VALUES (?,' . implode(',', array_fill(0, count($cols), '?')) . ')')
            ->execute(array_merge([$boardId], $vals));
    }

    public static function saveSeries(int $boardId, array $series): void {
        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM time_series WHERE board_id=?')->execute([$boardId]);
        $st = $pdo->prepare('INSERT INTO time_series (board_id, label, value, sort_order) VALUES (?,?,?,?)');
        foreach ($series as $i => $p) $st->execute([$boardId, $p['label'], $p['value'], $i]);
    }
    public static function saveAudience(int $boardId, array $audience): void {
        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM audience_breakdown WHERE board_id=?')->execute([$boardId]);
        $st = $pdo->prepare('INSERT INTO audience_breakdown (board_id, kind, label, pct, sort_order) VALUES (?,?,?,?,?)');
        foreach ($audience as $kind => $rows) {
            foreach ($rows as $i => $r) $st->execute([$boardId, $kind, $r['label'], $r['pct'], $i]);
        }
    }
    public static function saveWords(int $boardId, array $words): void {
        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM top_words WHERE board_id=?')->execute([$boardId]);
        $st = $pdo->prepare('INSERT INTO top_words (board_id, word, cnt) VALUES (?,?,?)');
        foreach ($words as $w) $st->execute([$boardId, $w['word'], $w['cnt']]);
    }
    /** Phase 2 series/detail writers. All replace the board's stored rows
     *  for that kind (the caller owns the transaction / audit). */
    public static function saveRetention(int $boardId, array $points): void {
        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM retention_points WHERE board_id=?')->execute([$boardId]);
        $st = $pdo->prepare('INSERT INTO retention_points (board_id, t_seconds, pct, sort_order) VALUES (?,?,?,?)');
        foreach ($points as $i => $p) $st->execute([$boardId, $p['t'], $p['pct'], $i]);
    }
    public static function saveEngagement(int $boardId, string $kind, array $points): void {
        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM engagement_series WHERE board_id=? AND kind=?')->execute([$boardId, $kind]);
        $st = $pdo->prepare('INSERT INTO engagement_series (board_id, kind, t_seconds, pct, sort_order) VALUES (?,?,?,?,?)');
        foreach ($points as $i => $p) $st->execute([$boardId, $kind, $p['t'], $p['pct'], $i]);
    }
    public static function saveSearch(int $boardId, array $rows): void {
        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM search_queries WHERE board_id=?')->execute([$boardId]);
        $st = $pdo->prepare('INSERT INTO search_queries (board_id, query, pct, sort_order) VALUES (?,?,?,?)');
        foreach ($rows as $i => $r) $st->execute([$boardId, $r['label'], $r['pct'], $i]);
    }
    public static function saveChildren(int $boardId, array $rows): void {
        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM location_children WHERE board_id=?')->execute([$boardId]);
        $st = $pdo->prepare('INSERT INTO location_children (board_id, parent_label, label, pct, sort_order) VALUES (?,?,?,?,?)');
        foreach ($rows as $i => $r) $st->execute([$boardId, $r['parent'], $r['label'], $r['pct'], $i]);
    }
    /**
     * Round 19 — trend-series writer/reader. Views reuses time_series;
     * the other four kinds live in metric_series (DELETE-then-INSERT,
     * mirroring saveEngagement). $kind ∈ total_play|avg_watch|
     * watched_full|new_followers. Provenance key: 'series.<kind>'.
     */
    public const TREND_KINDS = ['total_play', 'avg_watch', 'watched_full', 'new_followers'];
    public static function saveMetricSeries(int $boardId, string $kind, array $points): void {
        if (!in_array($kind, self::TREND_KINDS, true)) return;
        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM metric_series WHERE board_id=? AND kind=?')->execute([$boardId, $kind]);
        $st = $pdo->prepare('INSERT INTO metric_series (board_id, kind, label, value, sort_order) VALUES (?,?,?,?,?)');
        foreach ($points as $i => $p) $st->execute([$boardId, $kind, $p['label'], $p['value'], $i]);
    }
    public static function metricSeries(int $boardId, string $kind): array {
        $st = Database::pdo()->prepare('SELECT label, value FROM metric_series WHERE board_id=? AND kind=? ORDER BY sort_order');
        $st->execute([$boardId, $kind]);
        return array_map(fn($r) => ['label' => $r['label'], 'value' => (float)$r['value']], $st->fetchAll());
    }
    /** [$kind => [points]] for all four trend kinds. */
    public static function trends(int $boardId): array {
        $out = [];
        foreach (self::TREND_KINDS as $k) $out[$k] = self::metricSeries($boardId, $k);
        return $out;
    }

    /** fix104: every board graph that carries axis labels, in editor
     * section order (Overview trends, Retention, Engagement Likes). */
    public const CHART_LABEL_KINDS = ['views', 'total_play', 'avg_watch', 'watched_full', 'new_followers', 'retention', 'likes'];

    /** fix104: stored user-corrected chart labels (decoded JSON). */
    public static function chartLabels(array $board): array {
        $raw = $board['chart_labels'] ?? '';
        if (is_array($raw)) return $raw;
        $d = json_decode((string)$raw, true);
        return is_array($d) ? $d : [];
    }

    /** fix104: points for a chart-label kind from a find() board. */
    public static function chartPoints(array $board, string $kind): array {
        return match ($kind) {
            'views' => $board['series'] ?? [],
            'retention' => $board['retention'] ?? [],
            'likes' => $board['engagement']['likes'] ?? [],
            default => $board['trends'][$kind] ?? [],
        };
    }

    /** fix104: computed default labels for a graph — exactly what
     * view mode renders untouched. Editor prefills these; a save
     * stores only fields that differ, so untouched graphs keep
     * rescaling when points are dragged/edited. */
    public static function chartLabelDefaults(array $board, string $kind): array {
        $pts = self::chartPoints($board, $kind);
        $dur = (float)($board['metrics']['video_duration_s'] ?? 0);
        if ($kind === 'retention' || $kind === 'likes') {
            return ['y' => Chart::pctYLabels($pts, $dur), 'x_start' => '', 'x_end' => '', 'start_date' => ''];
        }
        [$first, $last] = Chart::firstLastLabels($pts); // fix275 skip empty labels
        // Chart start date: first point label ("Aug 4") in the posted
        // year, else the posted date itself.
        $start = '';
        $posted = substr((string)($board['period_start'] ?? ''), 0, 10);
        if ($first !== '' && ($ts = strtotime($first . ' ' . substr($posted !== '' ? $posted : date('Y'), 0, 4))) !== false) {
            $start = date('Y-m-d', $ts);
        } elseif ($posted !== '') {
            $start = $posted;
        }
        return ['y' => Chart::areaYLabels($pts, $kind), 'x_start' => $first, 'x_end' => $last, 'start_date' => $start];
    }
    /** Round 19 — Creation Inspiration ranked list (rank = stored order). */
    public static function saveInspiration(int $boardId, array $rows): void {
        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM inspiration_posts WHERE board_id=?')->execute([$boardId]);
        $st = $pdo->prepare('INSERT INTO inspiration_posts (board_id, title, author, likes, sort_order) VALUES (?,?,?,?,?)');
        foreach ($rows as $i => $r) $st->execute([$boardId, $r['title'], $r['author'] ?? '', ($r['likes'] ?? '') === '' ? null : $r['likes'], $i]);
    }
    public static function inspiration(int $boardId): array {
        $st = Database::pdo()->prepare('SELECT title, author, likes FROM inspiration_posts WHERE board_id=? ORDER BY sort_order');
        $st->execute([$boardId]);
        return array_map(fn($r) => ['title' => $r['title'], 'author' => $r['author'] ?? '', 'likes' => $r['likes'] === null ? null : (float)$r['likes']], $st->fetchAll());
    }

    /**
     * Round 61 — "View data for other posts": exactly 3 thumbnails,
     * picked RANDOMLY at board creation from the 6 Inspiration thumbs
     * + the board's own thumbnail, stored as JSON on the board, FIXED
     * per board (never re-picked per page load). The user directed
     * random images here (the section is only for looking original /
     * real) — this supersedes the "only from actual other posts" rule
     * for THIS card only. An entry is stored raw: '/assets/img/insp/
     * thumbN.jpg' for an Inspiration thumb, 'storage/uploads/xxx.jpg'
     * for the board's own thumbnail. otherPostsThumbs() resolves each
     * entry to a renderable src (storage entries via thumb_src, so a
     * deleted upload never renders a broken image).
     */
    public static function pickOtherPostsThumbs(?string $ownThumb): array {
        $pool = array_column(Inspiration::POSTS, 'thumb');
        $own = trim((string)($ownThumb ?? ''));
        if ($own !== '' && thumb_src($own) !== '') $pool[] = $own;
        $pool = array_values(array_unique($pool));
        shuffle($pool);
        return array_slice($pool, 0, 3);
    }

    /** Resolve one stored other-posts entry to a renderable img src ('' when it no longer resolves). */
    public static function otherPostsThumbSrc(string $entry): string {
        $entry = trim($entry);
        if ($entry === '') return '';
        if (str_starts_with($entry, '/assets/img/insp/')) {
            $full = APP_ROOT . '/public' . $entry;
            return (is_file($full) && filesize($full) > 0) ? $entry : '';
        }
        return thumb_src($entry);
    }

    public static function storeOtherPostsThumbs(int $boardId, array $thumbs): void {
        Database::pdo()->prepare('UPDATE analytics_boards SET other_posts_thumbs=? WHERE id=?')
            ->execute([json_encode(array_values($thumbs)), $boardId]);
    }

    /**
     * The board's 3 "View data for other posts" thumbnails, as
     * renderable srcs. Reads the stored set; when it is missing or
     * any entry no longer resolves (e.g. the board's own thumbnail
     * was deleted), picks a fresh set ONCE, stores it, and returns it
     * — so old boards are backfilled on first view and a reload always
     * shows the same 3. Never re-picks a valid stored set.
     */
    public static function otherPostsThumbs(int $boardId, ?string $ownThumb): array {
        $row = Database::pdo()->prepare('SELECT other_posts_thumbs FROM analytics_boards WHERE id=?');
        $row->execute([$boardId]);
        $stored = $row->fetchColumn();
        $thumbs = is_string($stored) && $stored !== '' ? (json_decode($stored, true) ?? null) : null;
        if (is_array($thumbs) && count($thumbs) === 3) {
            $srcs = [];
            foreach ($thumbs as $t) {
                $src = self::otherPostsThumbSrc((string)$t);
                if ($src === '') break;
                $srcs[] = $src;
            }
            if (count($srcs) === 3) return $srcs;
        }
        $picked = self::pickOtherPostsThumbs($ownThumb);
        self::storeOtherPostsThumbs($boardId, $picked);
        $srcs = [];
        foreach ($picked as $t) {
            $src = self::otherPostsThumbSrc((string)$t);
            if ($src !== '') $srcs[] = $src;
        }
        return $srcs;
    }
    /**
     * Round 19 auto-sort: rows sorted by value, descending (stable —
     * ties keep stored order). $otherLast pins a row labelled "Other"
     * last however big it is (Locations/cities). Used on save so the
     * stored order always matches what view mode renders.
     */
    public static function sortPctRowsDesc(array $rows, bool $otherLast = false): array {
        $rows = array_values($rows);
        usort($rows, function ($a, $b) use ($otherLast) {
            if ($otherLast) {
                $aO = strtolower(trim((string)($a['label'] ?? ''))) === 'other';
                $bO = strtolower(trim((string)($b['label'] ?? ''))) === 'other';
                if ($aO !== $bO) return $aO ? 1 : -1;
            }
            return (float)($b['pct'] ?? 0) <=> (float)($a['pct'] ?? 0);
        });
        return $rows;
    }
    /**
     * Round 19 — Gender "Other" is ALWAYS last, even after a manual
     * reorder (same pin as Locations Other). Moves the row labelled
     * 'Other' (case-insensitive) to the end, leaving the rest in
     * their submitted order. Gender is never value-sorted.
     */
    public static function pinGenderOtherLast(array $rows): array {
        $other = null;
        $rest = [];
        foreach ($rows as $r) {
            if ($other === null && strtolower(trim((string)($r['label'] ?? ''))) === 'other') $other = $r;
            else $rest[] = $r;
        }
        if ($other !== null) $rest[] = $other;
        return $rest;
    }
    /** Record where a field's value came from (per-field provenance). */
    public static function markProvenance(int $boardId, string $fieldKey, string $source): void {
        Database::pdo()->prepare(
            "INSERT INTO field_sources (board_id, field_key, source) VALUES (?,?,?)
             ON CONFLICT(board_id, field_key) DO UPDATE SET source=excluded.source, updated_at=datetime('now')")
            ->execute([$boardId, $fieldKey, $source]);
    }
    public static function markProvenanceMany(int $boardId, array $fieldKeys, string $source): void {
        foreach ($fieldKeys as $k) self::markProvenance($boardId, $k, $source);
    }
    /** [field_key => source] for a board. */
    public static function fieldSources(int $boardId): array {
        $st = Database::pdo()->prepare('SELECT field_key, source FROM field_sources WHERE board_id=?');
        $st->execute([$boardId]);
        $out = [];
        foreach ($st->fetchAll() as $r) $out[$r['field_key']] = $r['source'];
        return $out;
    }
    /**
     * Provenance of one section: 'corrected' wins if any field in the
     * section was overridden (a fetched value corrected from the user's
     * own TikTok Studio record), then 'manual', else the first recorded
     * source, else the board's own source_type. Returns a source key
     * ('fetched'|'manual'|'corrected'|'csv'|'demo').
     */
    public static function sectionProvenance(array $sources, array $keys, string $boardSourceType): string {
        $found = [];
        foreach ($keys as $k) if (!empty($sources[$k])) $found[] = $sources[$k];
        if (in_array('corrected', $found, true)) return 'corrected';
        if (in_array('manual', $found, true)) return 'manual';
        if ($found) return $found[0];
        return source_to_provenance($boardSourceType);
    }

    /**
     * Which optional analysis sections have data on this board
     * (BoardService::find() output). View mode hides every optional
     * section with no data — real TikTok Studio only shows Search when
     * searches exist, and so on. Core sections (headline counts, Key
     * metrics) are not listed here and are always shown. Editor Mode
     * ignores this (it always shows every section so missing values can
     * be filled in). Applies to form-created and fetched boards alike.
     */
    public static function visibleSections(array $board): array {
        $m = $board['metrics'] ?? [];
        $aud = $board['audience'] ?? [];
        $eng = $board['engagement'] ?? [];
        return [
            'series' => !empty($board['series']),
            'retention' => !empty($board['retention'])
                || (($m['avg_watched_pct'] ?? null) !== null && ($m['avg_watched_pct'] ?? '') !== '')
                || (($m['most_stopped_at'] ?? '') !== ''),
            'traffic' => !empty($aud['traffic']),
            'search' => !empty($board['search']) || !empty($board['reviewed_at']), // fix219 empty search state persists
            'total_viewers' => (($m['total_viewers'] ?? null) !== null && ($m['total_viewers'] ?? '') !== '') || stripos((string)($m['total_viewers_delta_label'] ?? ''), 'Processing') !== false || !empty($board['reviewed_at']), // fix221 empty = Processing
            'viewer_types' => !empty($aud['viewer_type']),
            'gender' => !empty($aud['gender']),
            'age' => !empty($aud['age']),
            'locations' => !empty($aud['location']),
            'words' => !empty($board['words']),
            'likes' => !empty($eng['likes'])
                || (($m['most_liked_at'] ?? '') !== '')
                || !empty($board['video_path']),
            // Round 19: per-metric trend flags + Inspiration list.
            'trend_total_play' => !empty($board['trends']['total_play'] ?? []),
            'trend_avg_watch' => !empty($board['trends']['avg_watch'] ?? []),
            'trend_watched_full' => !empty($board['trends']['watched_full'] ?? []),
            'trend_new_followers' => !empty($board['trends']['new_followers'] ?? []),
            'inspiration' => !empty($board['inspiration'] ?? []),
        ];
    }

    public static function find(int $wsId, int $id): ?array {
        $st = Database::pdo()->prepare(
            'SELECT * FROM analytics_boards WHERE workspace_id=? AND id=? AND deleted_at IS NULL');
        $st->execute([$wsId, $id]);
        $b = $st->fetch();
        if (!$b) return null;
        $b['metrics'] = self::metrics($id);
        $b['series'] = self::series($id);
        $b['trends'] = self::trends($id);
        $b['inspiration'] = self::inspiration($id);
        $b['audience'] = self::audience($id);
        $b['words'] = self::words($id);
        $b['retention'] = self::retention($id);
        $b['engagement'] = ['likes' => self::engagement($id, 'likes')];
        $b['search'] = self::search($id);
        $b['children'] = self::children($id);
        $b['field_sources'] = self::fieldSources($id);
        $b['chart_labels'] = self::chartLabels($b);
        return $b;
    }
    public static function retention(int $boardId): array {
        $st = Database::pdo()->prepare('SELECT t_seconds AS t, pct FROM retention_points WHERE board_id=? ORDER BY sort_order');
        $st->execute([$boardId]);
        return array_map(fn($r) => ['t' => (float)$r['t'], 'pct' => (float)$r['pct']], $st->fetchAll());
    }
    public static function engagement(int $boardId, string $kind): array {
        $st = Database::pdo()->prepare('SELECT t_seconds AS t, pct FROM engagement_series WHERE board_id=? AND kind=? ORDER BY sort_order');
        $st->execute([$boardId, $kind]);
        return array_map(fn($r) => ['t' => (float)$r['t'], 'pct' => (float)$r['pct']], $st->fetchAll());
    }
    public static function search(int $boardId): array {
        $st = Database::pdo()->prepare('SELECT query AS label, pct FROM search_queries WHERE board_id=? ORDER BY sort_order');
        $st->execute([$boardId]);
        return array_map(fn($r) => ['label' => $r['label'], 'pct' => (float)$r['pct']], $st->fetchAll());
    }
    public static function children(int $boardId): array {
        $st = Database::pdo()->prepare('SELECT parent_label AS parent, label, pct FROM location_children WHERE board_id=? ORDER BY parent_label, sort_order');
        $st->execute([$boardId]);
        $out = [];
        foreach ($st->fetchAll() as $r) $out[$r['parent']][] = ['label' => $r['label'], 'pct' => (float)$r['pct']];
        return $out;
    }
    public static function metrics(int $boardId): array {
        $st = Database::pdo()->prepare('SELECT * FROM board_metrics WHERE board_id=?');
        $st->execute([$boardId]);
        return $st->fetch() ?: [];
    }
    public static function series(int $boardId): array {
        $st = Database::pdo()->prepare('SELECT label, value FROM time_series WHERE board_id=? ORDER BY sort_order');
        $st->execute([$boardId]);
        return $st->fetchAll();
    }
    public static function audience(int $boardId): array {
        $st = Database::pdo()->prepare('SELECT kind, label, pct FROM audience_breakdown WHERE board_id=? ORDER BY kind, sort_order');
        $st->execute([$boardId]);
        $out = [];
        foreach ($st->fetchAll() as $r) $out[$r['kind']][] = ['label' => $r['label'], 'pct' => (float)$r['pct']];
        return $out;
    }
    public static function words(int $boardId): array {
        $st = Database::pdo()->prepare('SELECT word, cnt FROM top_words WHERE board_id=? ORDER BY cnt DESC');
        $st->execute([$boardId]);
        return $st->fetchAll();
    }

    /** Search + filter + pagination. $page is 1-based, 20 per page. */
    public static function list(int $wsId, string $q = '', string $source = '', int $page = 1, int $per = 20): array {
        $where = 'workspace_id=? AND deleted_at IS NULL';
        $params = [$wsId];
        if ($q !== '') { $where .= ' AND (title LIKE ? OR description LIKE ?)'; $params[] = "%{$q}%"; $params[] = "%{$q}%"; }
        if ($source !== '') { $where .= ' AND source_type=?'; $params[] = $source; }
        $pdo = Database::pdo();
        $st = $pdo->prepare("SELECT COUNT(*) FROM analytics_boards WHERE {$where}");
        $st->execute($params);
        $total = (int)$st->fetchColumn();
        $pages = max(1, (int)ceil($total / $per));
        $page = max(1, min($page, $pages));
        $st = $pdo->prepare(
            "SELECT * FROM analytics_boards WHERE {$where} ORDER BY updated_at DESC, id DESC LIMIT ? OFFSET ?");
        $st->execute(array_merge($params, [$per, ($page - 1) * $per]));
        return ['rows' => $st->fetchAll(), 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    public static function counts(int $wsId): array {
        $pdo = Database::pdo();
        $one = fn(string $sql, array $p = []) => (int)$pdo->prepare($sql)->execute($p) ?: 0;
        $q = function (string $sql, array $p = []) use ($pdo): int {
            $st = $pdo->prepare($sql); $st->execute($p); return (int)$st->fetchColumn();
        };
        return [
            'today' => $q("SELECT COUNT(*) FROM analytics_boards WHERE workspace_id=? AND deleted_at IS NULL AND date(created_at)=date('now')", [$wsId]),
            'week' => $q("SELECT COUNT(*) FROM analytics_boards WHERE workspace_id=? AND deleted_at IS NULL AND created_at >= datetime('now','-7 days')", [$wsId]),
            'total' => $q('SELECT COUNT(*) FROM analytics_boards WHERE workspace_id=? AND deleted_at IS NULL', [$wsId]),
        ];
    }

    /**
     * Step 3, Phase B — Admin Panel boards overview: every board with its
     * owner and its key stats (views/likes/comments/shares/saves).
     * Deleted boards are excluded (delete() only soft-deletes).
     */
    public static function adminList(int $wsId): array {
        $st = Database::pdo()->prepare(
            'SELECT b.*, u.display_name AS owner_name, m.views, m.likes, m.comments, m.shares, m.saves
             FROM analytics_boards b
             LEFT JOIN users u ON u.id = b.user_id
             LEFT JOIN board_metrics m ON m.board_id = b.id
             WHERE b.workspace_id=? AND b.deleted_at IS NULL
             ORDER BY b.updated_at DESC, b.id DESC');
        $st->execute([$wsId]);
        return $st->fetchAll();
    }

    /** Step 3, Phase B — totals across all boards (counts + summed stats). */
    public static function adminTotals(int $wsId): array {
        $pdo = Database::pdo();
        $sum = function (string $col) use ($pdo, $wsId): int {
            $st = $pdo->prepare("SELECT COALESCE(SUM(m.{$col}),0) FROM board_metrics m
                JOIN analytics_boards b ON b.id = m.board_id
                WHERE b.workspace_id=? AND b.deleted_at IS NULL");
            $st->execute([$wsId]);
            return (int)$st->fetchColumn();
        };
        return array_merge(self::counts($wsId), [
            'views' => $sum('views'), 'likes' => $sum('likes'), 'comments' => $sum('comments'),
            'shares' => $sum('shares'), 'saves' => $sum('saves'),
        ]);
    }

    /**
     * Editor Mode — manual completion of a board's real data.
     * $input is the parsed editor form (see the /boards/{id}/analysis route
     * for the exact shape). Only owner/admin/editor may call this (the
     * route enforces the role; this method also refuses viewer boards by
     * requiring the caller to pass a can-edit flag — see updateAnalysis()).
     * Returns ['ok'=>bool, 'errors'=>[...], 'changed'=>[field keys]].
     * Validation: percentages 0–100 and group totals 99–101 when a group
     * is filled in; retention/likes pct 0–100 and t within the video
     * duration when known; dates YYYY-MM-DD; numbers >= 0.
     * Nothing is saved when validation fails (all-or-nothing). Every
     * saved field is marked 'manual' provenance and audited.
     */
    /**
     * Normalize editor input: the editor accepts the human formats TikTok
     * Studio shows ("5k", "1.4M", "21s", "1d:5h:13m", "0%", "0:07") and
     * converts them to plain numbers. A value that does not parse is left
     * as-is so validation rejects it — never silently guessed.
     */
    private static function normalizeAnalysisInput(array $input): array {
        // fix220: real TikTok shows "Processing..." instead of a Total
        // viewers number. Typing that exact text into the Total viewers
        // (or its change) field must not fail numeric validation and
        // reject the whole save — it means: no number yet, label
        // 'Processing...'. '-'/'-%' likewise means no number.
        // fix221: Processing label (even legacy 'Processing... -% vs 1d ago')
        // or both boxes emptied means no number/delta at all.
        if (($input['metrics']['total_viewers_mode'] ?? '') === 'processing' || (($input['metrics']['total_viewers_mode'] ?? '') !== 'numbers' && stripos((string)($input['metrics']['total_viewers_delta_label'] ?? ''), 'Processing') !== false)
            || (array_key_exists('total_viewers', $input['metrics'] ?? []) && trim((string)$input['metrics']['total_viewers']) === ''
                && array_key_exists('total_viewers_delta', $input['metrics'] ?? []) && trim((string)$input['metrics']['total_viewers_delta']) === '')) {
            $input['metrics']['total_viewers'] = '';
            $input['metrics']['total_viewers_delta'] = '';
            $input['metrics']['total_viewers_delta_label'] = 'Processing...';
        }
        if (($input['metrics']['total_viewers_mode'] ?? '') === 'numbers'
            && stripos((string)($input['metrics']['total_viewers_delta_label'] ?? ''), 'Processing') !== false) {
            $input['metrics']['total_viewers_delta_label'] = 'vs 1d ago';
        }
        // fix225: delta khaali = delta row hi nahi (arrow + "(vs 1d ago)"
        // dono hide, card height auto choti). Label bhi clear taaki
        // placeholder/ purani label dobara row na bana de. Total viewers
        // number bhara ho to ye Processing NAHI hai — sirf delta gayab.
        if (($input['metrics']['total_viewers_mode'] ?? '') !== 'processing'
            && array_key_exists('total_viewers_delta', $input['metrics'] ?? [])
            && trim((string)$input['metrics']['total_viewers_delta']) === ''
            && array_key_exists('total_viewers', $input['metrics'] ?? [])
            && trim((string)$input['metrics']['total_viewers']) !== '') {
            $input['metrics']['total_viewers_delta_label'] = '';
        }
        foreach (['total_viewers', 'total_viewers_delta'] as $f) {
            $v = trim((string)($input['metrics'][$f] ?? ''));
            if (preg_match('/^processing\.?\.?\.?$/i', $v)) {
                $input['metrics'][$f] = '';
                $input['metrics']['total_viewers'] = '';
                $input['metrics']['total_viewers_delta'] = '';
                $input['metrics']['total_viewers_delta_label'] = 'Processing...';
            } elseif (in_array($v, ['-', '-%'], true)) {
                $input['metrics'][$f] = '';
            }
        }
        $numFields = ['views','likes','comments','shares','saves','new_followers',
            'total_viewers','total_viewers_delta',
            'watched_full_pct','avg_watched_pct'];
        foreach ($numFields as $f) {
            if (isset($input['metrics'][$f]) && $input['metrics'][$f] !== '') {
                $p = parse_human($input['metrics'][$f]);
                if ($p !== null) $input['metrics'][$f] = $p;
            }
        }
        // fix71: the three duration fields accept what a user actually
        // types ("5:30", "5h 30m", "90m", "4s") — parse_human() only
        // knows "5h:30m", and worse it reads "90m" as 90 MILLION, so
        // durations are parsed here FIRST, never through parse_human.
        // A natural format used to fail validation and reject the whole
        // save, losing every value the user had entered.
        foreach (['total_play_time_s','avg_watch_time_s','video_duration_s'] as $f) {
            if (isset($input['metrics'][$f]) && $input['metrics'][$f] !== '') {
                $p = parse_duration($input['metrics'][$f]);
                if ($p !== null) $input['metrics'][$f] = $p;
            }
        }
        foreach (($input['series'] ?? []) as $i => $p) {
            if (($p['value'] ?? '') !== '') {
                $v = parse_human($p['value']);
                if ($v !== null) $input['series'][$i]['value'] = $v;
            }
        }
        // Round 19 trend series: same plain-number parse as the views
        // series (hours / seconds / % / counts all parse as numbers).
        foreach (self::TREND_KINDS as $kind) {
            foreach (($input['trend_' . $kind] ?? []) as $i => $p) {
                if (($p['value'] ?? '') !== '') {
                    $v = parse_human($p['value']);
                    if ($v !== null) $input['trend_' . $kind][$i]['value'] = $v;
                }
            }
        }
        foreach (($input['inspiration'] ?? []) as $i => $r) {
            if (($r['likes'] ?? '') !== '') {
                $v = parse_human($r['likes']);
                if ($v !== null) $input['inspiration'][$i]['likes'] = $v;
            }
        }
        foreach (['retention','likes_series'] as $kind) {
            foreach (($input[$kind] ?? []) as $i => $p) {
                if (($p['t'] ?? '') !== '') {
                    $t = parse_mmss($p['t']);
                    if ($t !== null) $input[$kind][$i]['t'] = $t;
                }
                if (($p['pct'] ?? '') !== '') {
                    $v = parse_human($p['pct']);
                    if ($v !== null) $input[$kind][$i]['pct'] = $v;
                }
            }
        }
        foreach (['gender','age','location','traffic','viewer_type'] as $k) {
            foreach (($input['audience'][$k] ?? []) as $i => $r) {
                if ($k === 'viewer_type' && in_array(trim((string)($r['pct'] ?? '')), ['', '-', '-%'], true)) $input['audience'][$k][$i]['pct'] = -1; // fix221 empty pct = -%
                elseif (($r['pct'] ?? '') !== '') {
                    $v = parse_human($r['pct']);
                    if ($v !== null) $input['audience'][$k][$i]['pct'] = $v;
                }
            }
        }
        // fix221: viewer-type pair empty on either side = both -% / '-' / grey halves
        foreach ([['New viewers','Returning viewers'],['Non-followers','Followers']] as $pair) {
            $idx=[]; foreach (($input['audience']['viewer_type'] ?? []) as $i=>$r) if (in_array(trim((string)($r['label'] ?? '')), $pair, true)) $idx[]=$i;
            if (count($idx)===2 && ((float)($input['audience']['viewer_type'][$idx[0]]['pct'] ?? 0) < 0 || (float)($input['audience']['viewer_type'][$idx[1]]['pct'] ?? 0) < 0)) {
                $input['audience']['viewer_type'][$idx[0]]['pct']=-1; $input['audience']['viewer_type'][$idx[1]]['pct']=-1;
            }
        }
        // Fixed-label kinds (gender / age / viewer types) have
        // positional labels that never vary — a submitted label that is
        // blank or purely numeric (a corrupted / mistargeted edit) can
        // only be a mistake, so restore the positional label instead
        // of storing "50" / "37" / "80" as a label (REMAINING 2: the
        // live test saw exactly those as labels after Generate +
        // Save). Traffic / locations / search have free-form names, so
        // they pass through untouched. A row past the fixed list (a
        // user-added extra) keeps whatever label it was given.
        $fixedLabels = [
            'gender' => ['Male', 'Female', 'Other'],
            // Stored age canonicals stay '18-24' (existing tests pin
            // this); view mode renders both forms with spaces via
            // fmt_age_label(). The Create/Editor pre-filled defaults
            // teach the spaced form.
            'age' => ['18-24', '25-34', '35-44', '45-54', '55+'],
            'viewer_type' => ['New viewers', 'Returning viewers', 'Non-followers', 'Followers'],
        ];
        foreach ($fixedLabels as $k => $defaults) {
            foreach (($input['audience'][$k] ?? []) as $i => $r) {
                $lab = trim((string)($r['label'] ?? ''));
                if (($lab === '' || is_numeric($lab)) && isset($defaults[$i])) {
                    $input['audience'][$k][$i]['label'] = $defaults[$i];
                }
            }
        }
        foreach (($input['search'] ?? []) as $i => $r) {
            if (($r['pct'] ?? '') !== '') {
                $v = parse_human($r['pct']);
                if ($v !== null) $input['search'][$i]['pct'] = $v;
            }
        }
        foreach (($input['children'] ?? []) as $i => $r) {
            if (($r['pct'] ?? '') !== '') {
                $v = parse_human($r['pct']);
                if ($v !== null) $input['children'][$i]['pct'] = $v;
            }
        }
        foreach (($input['words'] ?? []) as $i => $w) {
            if (($w['cnt'] ?? '') !== '') {
                $v = parse_human($w['cnt']);
                if ($v !== null) $input['words'][$i]['cnt'] = (int)$v;
            }
        }
        return $input;
    }

    public static function validateAnalysis(array $input, ?float $duration): array {
        $input = self::normalizeAnalysisInput($input);
        $errs = [];
        $num = function ($v) { return $v === null || $v === '' ? null : (is_numeric($v) ? (float)$v : false); };
        $m = $input['metrics'] ?? [];
        foreach (['views','likes','comments','shares','saves','new_followers','total_viewers'] as $f) {
            $v = $num($m[$f] ?? null);
            if ($v === false) $errs[] = ucfirst(str_replace('_', ' ', $f)) . ' must be a number.';
            elseif ($v !== null && $v < 0) $errs[] = ucfirst(str_replace('_', ' ', $f)) . ' cannot be negative.';
        }
        // fix71: durations name their accepted formats — a bare "must
        // be a number" gave the user no way to fix a rejected save,
        // and a rejected save discards EVERY value entered.
        foreach (['total_play_time_s' => 'Total play time', 'avg_watch_time_s' => 'Average watch time', 'video_duration_s' => 'Video duration'] as $f => $label) {
            $v = $num($m[$f] ?? null);
            if ($v === false) $errs[] = $label . ' must be a duration like 5h:30m, 5:30, 90m or 4s.';
            elseif ($v !== null && $v < 0) $errs[] = $label . ' cannot be negative.';
        }
        $dv = $num($m['total_viewers_delta'] ?? null);
        if ($dv === false) $errs[] = 'Total viewers delta must be a number.';
        if (isset($m['total_viewers_delta_label']) && strlen((string)$m['total_viewers_delta_label']) > 40) {
            $errs[] = 'Total viewers delta label must be 40 characters or fewer.';
        }
        if (isset($input['metrics_updated_on']) && trim((string)$input['metrics_updated_on']) !== ''
            && parse_human_date($input['metrics_updated_on']) === null) {
            $errs[] = 'Metrics updated date not recognised — use YYYY-MM-DD or M/D/YYYY like 12/2/2026.';
        }
        if (isset($input['custom_text']) && strlen((string)$input['custom_text']) > 500) {
            $errs[] = 'Custom text must be 500 characters or fewer.';
        }
        foreach (['watched_full_pct','avg_watched_pct'] as $f) {
            $v = $num($m[$f] ?? null);
            if ($v === false) $errs[] = ucfirst(str_replace('_', ' ', $f)) . ' must be a number.';
            elseif ($v !== null && ($v < 0 || $v > 100)) $errs[] = ucfirst(str_replace('_', ' ', $f)) . ' must be 0–100%.';
        }
        foreach (['most_stopped_at','most_liked_at'] as $f) {
            $v = trim((string)($m[$f] ?? ''));
            if ($v !== '' && !preg_match('/^\d+:\d{2}$/', $v)) $errs[] = ucfirst(str_replace('_', ' ', $f)) . ' must be M:SS (e.g. 0:07).';
        }
        $dur = $num($m['video_duration_s'] ?? null);
        if ($dur === false) $dur = null;
        $effDur = ($dur !== null && $dur > 0) ? $dur : $duration;
        // Series times may run to the rounded-up duration: a 47.97s
        // video shows its last point at 0:48.
        $effDurCeil = $effDur !== null ? (float)ceil($effDur) : null;
        foreach (['retention','likes_series'] as $kind) {
            foreach (($input[$kind] ?? []) as $p) {
                if (($p['t'] ?? '') === '' || ($p['pct'] ?? '') === '') continue;
                if (!is_numeric($p['t']) || !is_numeric($p['pct'])) { $errs[] = ucfirst($kind) . ' points must be numbers.'; break; }
                if ((float)$p['t'] < 0) { $errs[] = ucfirst($kind) . ' time cannot be negative.'; break; }
                if ($effDurCeil !== null && (float)$p['t'] > $effDurCeil) { $errs[] = ucfirst($kind) . ' time is beyond the video duration.'; break; }
                if ((float)$p['pct'] < 0 || (float)$p['pct'] > 100) { $errs[] = ucfirst($kind) . ' % must be 0–100.'; break; }
            }
        }
        foreach (($input['series'] ?? []) as $p) {
            if (($p['value'] ?? '') === '') continue; // fix275 label optional
            if (!is_numeric($p['value']) || (float)$p['value'] < 0) { $errs[] = 'Views-over-time values must be numbers ≥ 0.'; break; }
        }
        // Round 19 trend series: values ≥ 0; watched-full is a % (0–100).
        foreach (self::TREND_KINDS as $kind) {
            foreach (($input['trend_' . $kind] ?? []) as $p) {
                if (($p['value'] ?? '') === '') continue; // fix275 label optional
                if (!is_numeric($p['value']) || (float)$p['value'] < 0) { $errs[] = 'Trend values must be numbers ≥ 0.'; break 2; }
                if ($kind === 'watched_full' && (float)$p['value'] > 100) { $errs[] = 'Watched-full trend values must be 0–100%.'; break 2; }
            }
        }
        foreach (($input['inspiration'] ?? []) as $r) {
            if (($r['title'] ?? '') === '') continue;
            if (($r['likes'] ?? '') !== '' && (!is_numeric($r['likes']) || (float)$r['likes'] < 0)) { $errs[] = 'Inspiration likes must be a number ≥ 0.'; break; }
        }
        // Audience groups: each filled group must total ~100%. These are
        // WARNINGS, not hard errors (see validateWarnings): the reference
        // editor saves totals like 101.3% anyway and shows no error, so
        // blocking the save here would stop the user correcting a board
        // from their real record. Per-value 0–100 checks below stay hard.
        $rangeCheck = function (array $rows, string $name) use (&$errs) {
            foreach ($rows as $r) {
                if (($r['label'] ?? '') === '' || ($r['pct'] ?? '') === '') continue;
                if (!is_numeric($r['pct']) || (float)$r['pct'] < 0 || (float)$r['pct'] > 100) { $errs[] = "{$name}: each % must be 0–100."; return; }
            }
        };
        foreach (['gender' => 'Gender', 'age' => 'Age', 'traffic' => 'Traffic sources', 'location' => 'Locations'] as $k => $name) {
            $rangeCheck($input['audience'][$k] ?? [], $name);
        }
        $vt = $input['audience']['viewer_type'] ?? [];
        foreach ([['New viewers', 'Returning viewers'], ['Followers', 'Non-followers']] as $pair) {
            foreach ($vt as $r) {
                if (in_array($r['label'] ?? '', $pair, true) && ($r['pct'] ?? '') !== '') {
                    if (!is_numeric($r['pct']) || ((float)$r['pct'] < 0 && (float)$r['pct'] !== -1.0) || (float)$r['pct'] > 100) { $errs[] = implode(' + ', $pair) . ': each % must be 0–100.'; break; }
                }
            }
        }
        foreach (($input['search'] ?? []) as $r) {
            if (($r['label'] ?? '') === '' || ($r['pct'] ?? '') === '') continue;
            if (!is_numeric($r['pct']) || (float)$r['pct'] < 0 || (float)$r['pct'] > 100) { $errs[] = 'Search queries: each % must be 0–100.'; break; }
        }
        foreach (($input['children'] ?? []) as $r) {
            if (($r['label'] ?? '') === '' || ($r['pct'] ?? '') === '') continue;
            if (!is_numeric($r['pct']) || (float)$r['pct'] < 0 || (float)$r['pct'] > 100) { $errs[] = 'City drill-down: each % must be 0–100.'; break; }
        }
        foreach (($input['words'] ?? []) as $w) {
            if (($w['word'] ?? '') === '' || ($w['cnt'] ?? '') === '') continue;
            if (!is_numeric($w['cnt']) || (int)$w['cnt'] < 1) { $errs[] = 'Top words: count must be 1 or more.'; break; }
        }
        if (isset($input['posted_date']) && trim((string)$input['posted_date']) !== ''
            && parse_human_date($input['posted_date']) === null) {
            $errs[] = 'Posted date not recognised — use YYYY-MM-DD or M/D/YYYY like 12/2/2026.';
        }
        if (isset($input['posted_time']) && trim((string)$input['posted_time']) !== ''
            && !preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', trim((string)$input['posted_time']))) {
            $errs[] = 'Posted time must be HH:MM (24-hour).';
        }
        if (trim((string)($input['title'] ?? '')) === '' && array_key_exists('title', $input)) {
            $errs[] = 'Title is required.';
        }
        return $errs;
    }

    /**
     * Group-total WARNINGS (not errors): a filled group whose % values
     * do not total ~100%. Shown visibly after a save but never blocking
     * it — the reference editor saves totals like 101.3% with no error,
     * and the user must be able to save a board whose real record has a
     * rounding gap. Returns strings like "Gender must total 100%
     * (currently 90%)."
     */
    public static function validateWarnings(array $input): array {
        $input = self::normalizeAnalysisInput($input);
        $warn = [];
        $sum = function (array $rows, string $name) use (&$warn) {
            $vals = [];
            foreach ($rows as $r) {
                if (($r['label'] ?? '') === '' || ($r['pct'] ?? '') === '') continue;
                if (!is_numeric($r['pct'])) return;
                $vals[] = (float)$r['pct'];
            }
            if (count($vals) >= 2) {
                $s = array_sum($vals);
                if ($s < 99 || $s > 101) $warn[] = "{$name} must total 100% (currently " . rtrim(rtrim(number_format($s, 1), '0'), '.') . "%).";
            }
        };
        foreach (['gender' => 'Gender', 'age' => 'Age', 'traffic' => 'Traffic sources', 'location' => 'Locations'] as $k => $name) {
            $sum($input['audience'][$k] ?? [], $name);
        }
        $vt = $input['audience']['viewer_type'] ?? [];
        foreach ([['New viewers', 'Returning viewers'], ['Followers', 'Non-followers']] as $pair) {
            $vals = [];
            foreach ($vt as $r) {
                if (in_array($r['label'] ?? '', $pair, true) && ($r['pct'] ?? '') !== '') $vals[] = (float)$r['pct'];
            }
            if (count($vals) === 2) {
                $s = array_sum($vals);
                if ($s < 99 || $s > 101) $warn[] = implode(' + ', $pair) . ' must total 100%.';
            }
        }
        return $warn;
    }

    /**
     * Derived values from the curves, the way the reference editor works:
     * the CURVE is the source of truth and its summary numbers are
     * recomputed from it — a reshaped curve never contradicts its own
     * summary. Pure function (also mirrored in JS for the live editor).
     * - avg_watched_pct: area under the retention curve / duration
     *   (trapezoid; flat extension to t=0 and t=duration), 1 decimal.
     * - most_stopped_at: time of the steepest drop between two
     *   consecutive retention points (M:SS); unchanged when the curve
     *   never drops.
     * - watched_full_pct: pct of the last retention point.
     * - most_liked_at: time of the highest likes point (M:SS).
     * Only curves present in $input are used; a missing/empty curve
     * leaves its summary values untouched. Nothing is invented: no
     * curve, no derivation.
     * $skip lists metric names a typed summary must keep: a value the
     * user explicitly typed wins over a curve-derived recompute
     * (recompute only when the user changed the curve itself).
     */
    public static function deriveFromCurves(array $input, array $skip = []): array {
        return self::deriveLikes(self::deriveRetention($input, $skip), $skip);
    }

    /** Retention half of deriveFromCurves (see above). */
    public static function deriveRetention(array $input, array $skip = []): array {
        $dur = isset($input['metrics']['video_duration_s']) && is_numeric($input['metrics']['video_duration_s'])
            ? (float)$input['metrics']['video_duration_s'] : null;
        $ret = self::timedRows($input['retention'] ?? []);
        if ($ret && $dur !== null && $dur > 0) {
            $area = 0.0; $prevT = 0.0; $prevP = $ret[0]['pct'];
            foreach ($ret as $p) {
                $area += ($p['t'] - $prevT) * ($prevP + $p['pct']) / 2;
                $prevT = $p['t']; $prevP = $p['pct'];
            }
            if ($prevT < $dur) $area += ($dur - $prevT) * $prevP;
            if (!in_array('avg_watched_pct', $skip, true)) $input['metrics']['avg_watched_pct'] = round($area / $dur, 1);
            $worst = 0.0; $worstT = null;
            for ($i = 1; $i < count($ret); $i++) {
                $drop = $ret[$i - 1]['pct'] - $ret[$i]['pct'];
                if ($drop > $worst) { $worst = $drop; $worstT = $ret[$i]['t']; }
            }
            if ($worstT !== null && !in_array('most_stopped_at', $skip, true)) $input['metrics']['most_stopped_at'] = fmt_mmss($worstT);
            if (!in_array('watched_full_pct', $skip, true)) $input['metrics']['watched_full_pct'] = round($ret[count($ret) - 1]['pct'], 1);
        }
        return $input;
    }

    /** Likes half of deriveFromCurves (see above). */
    public static function deriveLikes(array $input, array $skip = []): array {
        $likes = self::timedRows($input['likes_series'] ?? []);
        if ($likes) {
            $peak = $likes[0];
            foreach ($likes as $p) if ($p['pct'] > $peak['pct']) $peak = $p;
            if (!in_array('most_liked_at', $skip, true)) $input['metrics']['most_liked_at'] = fmt_mmss($peak['t']);
        }
        return $input;
    }

    /** Normalize timed rows (t/pct) to sorted float pairs, skipping blanks. */
    private static function timedRows(array $rows): array {
        $out = [];
        foreach ($rows as $p) {
            if (($p['t'] ?? '') === '' || ($p['pct'] ?? '') === '' || $p['t'] === null || $p['pct'] === null) continue;
            if (!is_numeric($p['t']) || !is_numeric($p['pct'])) continue;
            $out[] = ['t' => (float)$p['t'], 'pct' => (float)$p['pct']];
        }
        usort($out, fn($a, $b) => $a['t'] <=> $b['t']);
        return $out;
    }

    /**
     * Post-fetch review flow (friend-site flow): normalize an Apify fetch
     * result into the review shape the Create page shows BEFORE any board
     * exists. No board is created here — the user reviews the fetched
     * public details, fills the one missing required value (average
     * watch time), then Generate creates the board (createFromReview).
     * The thumbnail is downloaded to local storage by the route first;
     * its local path rides along so the board keeps the real thumbnail.
     */
    public static function reviewFromFetch(array $d, string $url, string $thumbnailPath = '', string $videoPath = '', ?array $videoDims = null): array {
        return [
            'tiktok_url' => $url,
            'title' => (string)($d['title'] ?? ''),
            'author' => (string)($d['author'] ?? ''),
            'thumbnail_url' => (string)($d['thumbnail_url'] ?? ''),
            'thumbnail_path' => $thumbnailPath,
            // The downloaded playable video (same-origin storage) —
            // set by the route after MediaDownload succeeds; empty when
            // every candidate failed, and the review then shows the
            // thumbnail still + the honest note instead of a dead player.
            'video_path' => $videoPath,
            // Round 19: the downloaded video's real [width, height]
            // (probed by the fetch route with ffprobe) — rides along
            // so the board stores it for the players' aspect ratio.
            'video_width' => $videoDims[0] ?? null,
            'video_height' => $videoDims[1] ?? null,
            // Expiring CDN preview link: kept on the board by
            // createFromReview when no downloaded video exists, so the
            // Retention/Likes players can try it on every fresh load
            // (the link may expire — the board then shows the
            // thumbnail still instead of a dead player).
            'video_preview_url' => (string)($d['video_preview_url'] ?? ''),
            // Which actor field supplied it — for the server log only.
            'video_preview_field' => (string)($d['video_preview_field'] ?? ''),
            'video_url' => (string)($d['video_url'] ?? $url),
            'duration_s' => isset($d['duration_s']) && is_numeric($d['duration_s']) ? (float)$d['duration_s'] : null,
            'posted_at' => $d['posted_at'] ?? null,
            'views' => $d['views'] ?? null,
            'likes' => $d['likes'] ?? null,
            'comments' => $d['comments'] ?? null,
            'shares' => $d['shares'] ?? null,
            'saves' => $d['saves'] ?? null,
        ];
    }

    /**
     * Validate the review screen's Generate: average watch time is the
     * one required value the fetch cannot provide. It must be a number,
     * greater than 0, and no longer than the video itself. New followers
     * is optional but must be a number ≥ 0 when given.
     */
    public static function validateReviewGenerate(array $review, $avgWatch, $newFollowers): array {
        $errs = [];
        if ($avgWatch === null || trim((string)$avgWatch) === '' || !is_numeric($avgWatch)) {
            $errs[] = 'Average watch time (s) is required — the fetch cannot provide it; enter it from your own TikTok Studio record.';
        } else {
            $v = (float)$avgWatch;
            if ($v <= 0) $errs[] = 'Average watch time (s) must be greater than 0.';
            elseif (($review['duration_s'] ?? null) !== null && $v > (float)$review['duration_s']) {
                $errs[] = 'Average watch time (s) cannot be longer than the video duration (' . fmt_duration($review['duration_s']) . ').';
            }
        }
        if ($newFollowers !== null && trim((string)$newFollowers) !== '') {
            if (!is_numeric($newFollowers) || (float)$newFollowers < 0) $errs[] = 'New followers must be a number ≥ 0.';
        }
        return $errs;
    }

    /**
     * Round 23: the Generate gate for the FULL form when a fetch review
     * is in session ("Review in form"). The link-tab review already
     * refuses Generate without average watch time
     * (validateReviewGenerate); the form had no gate at all, so a board
     * was created with Average watch time "Not available" (loop test
     * 22). $input is the NORMALISED form input, so human formats
     * ("21s") already parse to numbers. Pure manual entry (no review
     * in session) is NOT gated — blank stays Not available there.
     */
    public static function validateFormGenerateGate(array $input, bool $fromReview): array {
        if (!$fromReview) return [];
        $v = $input['metrics']['avg_watch_time_s'] ?? null;
        if ($v === null || $v === '' || !is_numeric($v) || (float)$v <= 0) {
            return ['Average watch time (s) is required — the fetch cannot provide it; enter it from your own TikTok Studio record.'];
        }
        return [];
    }

    /**
     * Create the board from a reviewed fetch + the average watch time the
     * user entered. Only the fetched public fields + the entered average
     * watch time (+ optional new followers) are stored directly here.
     * Total play time, watched-full %, retention, traffic,
     * demographics, search and likes-timing are NOT derived or filled
     * in this direct store — addPlaceholders (called below) fills
     * them as Temporary placeholders, so nothing shows "Not
     * available" (fix78: a random average watch when none was
     * entered, Total play derived from views x avg). The user
     * corrects the placeholders from their own TikTok Studio record
     * in Editor Mode. Returns the new board id.
     */
    public static function createFromReview(int $wsId, int $userId, array $review, ?float $avgWatch = null, $newFollowers = null): int {
        // Step 10: $avgWatch is NULL when the fetch cannot provide it
        // (a profile grid video has no average watch time — the Generate
        // flow requires the user to enter one, so it always passes a
        // float there). NULL flows through to saveMetrics as NULL;
        // addPlaceholders (below) then fills a random Temporary
        // placeholder (fix78), so the board never shows "Not
        // available" and the field stays Temporary instead of a 0.0s
        // average watch presented as fetched data.
        $posted = $review['posted_at'] ?? null;
        $id = self::create($wsId, $userId, [
            'title' => ($review['title'] ?? '') !== '' ? (string)$review['title'] : 'TikTok video',
            // Author only when the fetch actually returned one — never a
            // dangling blank "Author:" (the live-board complaint).
            'description' => ($review['author'] ?? '') !== ''
                ? 'Fetched from TikTok link. Author: @' . $review['author']
                : 'Fetched from TikTok link.',
            'source_type' => 'integration', 'video_url' => (string)($review['video_url'] ?? $review['tiktok_url'] ?? ''),
            // Round 61: the fetched thumbnail rides along so the
            // creation-time "other posts" pick can include the board's
            // own thumbnail (create() uses this key for the pick only).
            'thumbnail_path' => (string)($review['thumbnail_path'] ?? ''),
            'status' => 'published',
            'period_start' => $posted, 'period_end' => $posted,
        ], [
            'views' => $review['views'] ?? null, 'likes' => $review['likes'] ?? null,
            'comments' => $review['comments'] ?? null, 'shares' => $review['shares'] ?? null,
            'saves' => $review['saves'] ?? null, 'video_duration_s' => $review['duration_s'] ?? null,
            'avg_watch_time_s' => $avgWatch,
            'new_followers' => ($newFollowers === null || trim((string)$newFollowers) === '') ? null : $newFollowers,
        ], [], [], is_array($review['top_words'] ?? null) ? $review['top_words'] : [], []);
        if (($review['thumbnail_path'] ?? '') !== '') {
            Database::pdo()->prepare('UPDATE analytics_boards SET thumbnail_path=? WHERE id=?')
                ->execute([$review['thumbnail_path'], $id]);
        }
        // The downloaded playable video rides along with the thumbnail —
        // the board's Retention/Likes previews play our stored copy.
        // Old boards (and reviews whose download failed) have no
        // video_path and keep the previous behaviour (cover still).
        if (($review['video_path'] ?? '') !== '') {
            Database::pdo()->prepare('UPDATE analytics_boards SET video_path=? WHERE id=?')
                ->execute([$review['video_path'], $id]);
            // Round 19: store the downloaded video's real dimensions
            // with the path, so the players render in its own aspect
            // ratio (probed at download time; old boards fall back to
            // a render-time probe, then the thumbnail dimensions).
            if (!empty($review['video_width']) && !empty($review['video_height'])) {
                Database::pdo()->prepare('UPDATE analytics_boards SET video_width=?, video_height=? WHERE id=?')
                    ->execute([(int)$review['video_width'], (int)$review['video_height'], $id]);
            }
        }
        // No download but a hotlink preview URL (zero-bug loop round 5):
        // keep the URL ON the board so Retention/Likes render the
        // <video> on every fresh load — not only while the fetch
        // session lives (the session-only preview vanished on a fresh
        // load, and the board fell back to a still). A stored video
        // always wins, so the URL is kept only when there is none.
        // The link may expire; the board's JS error fallback then swaps
        // in the thumbnail still instead of a dead player.
        if (($review['video_path'] ?? '') === '' && ($review['video_preview_url'] ?? '') !== '') {
            Database::pdo()->prepare('UPDATE analytics_boards SET video_preview_url=? WHERE id=?')
                ->execute([(string)$review['video_preview_url'], $id]);
            // Zero-bug loop round 6: the live log showed only the
            // session stash ("preview stashed in session") and never
            // said whether the column was written — log the store
            // (host only, never the URL) so a missing player on a
            // fresh load is diagnosable from the log alone.
            error_log('Insight Studio fetch: video_preview_url stored on board ' . $id
                . ' (host ' . (string)(parse_url((string)$review['video_preview_url'], PHP_URL_HOST) ?? '?') . ').');
        }
        // AUTO-FILL ON GENERATE: same as the form — every section the
        // fetch could not provide is filled with placeholder values
        // (provenance 'temporary', Draft pill until corrected). Fetched
        // public fields are never overwritten.
        $created = self::find($wsId, $id);
        if ($created) self::addPlaceholders($wsId, $userId, $created);
        self::refreshPeriodEnd($wsId, $id);
        return $id;
    }

    /**
     * Parse a views-chart label ("Aug 10" or "2026-08-10") as a timestamp
     * at the posted time of day, or false when the label is not a date.
     */
    private static function labelDate(string $label, int $start): int|false {
        if (preg_match('/^[A-Za-z]{3,9} \d{1,2}$/', $label)) {
            $t = strtotime($label . ' ' . date('Y', $start) . ' ' . date('H:i:s', $start));
            return $t === false ? false : $t;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $label)) {
            $t = strtotime($label . ' ' . date('H:i:s', $start));
            return $t === false ? false : $t;
        }
        return false;
    }

    /**
     * The analysis period spans posted date -> last views-chart point
     * date (Aug 4 -> Aug 10 for the first 7 days). A single-point or
     * empty chart keeps a single-day period. The end is never before
     * the start: a chart whose last point predates the posted date
     * (posted date moved past the chart) keeps a single day. Non-date
     * labels ("Day 1"…) span by point count.
     */
    public static function computePeriodEnd(?string $posted, array $series): ?string {
        if ($posted === null || trim($posted) === '' || empty($series)) return $posted;
        $posted = trim($posted);
        $start = strtotime($posted);
        if ($start === false) return $posted;
        [$first, $lastLabel] = Chart::firstLastLabels($series); // fix275 skip empty labels
        $end = false;
        $parsedFirst = $first !== '' ? self::labelDate($first, $start) : false;
        $parsedLast = $lastLabel !== '' ? self::labelDate($lastLabel, $start) : false;
        if ($parsedLast !== false) {
            // Year wrap: a chart starting Dec 30 can end Jan 1. Only
            // retry the next year when the chart is anchored at the
            // posted date — otherwise an earlier last label is a stale
            // chart, not a wrap (never span a year into the future).
            if ($parsedLast < $start && $parsedFirst !== false
                && date('m-d', $parsedFirst) === date('m-d', $start)) {
                $retry = self::labelDate($lastLabel, $start + 366 * 86400);
                if ($retry !== false && $retry >= $start) $parsedLast = $retry;
            }
            if ($parsedLast >= $start) $end = $parsedLast;
        }
        if ($end === false) {
            // Labels are not dates at all: the chart is a (count)-point
            // window starting at the posted date. Date labels that are
            // merely stale keep the single-day period (never guess).
            $anyDateLabel = false;
            foreach ($series as $p) {
                if (self::labelDate(trim((string)($p['label'] ?? '')), $start) !== false) { $anyDateLabel = true; break; }
            }
            if (!$anyDateLabel) $end = $start + (count($series) - 1) * 86400;
        }
        if ($end === false) return $posted;
        return date(strlen($posted) > 10 ? 'Y-m-d H:i:s' : 'Y-m-d', $end);
    }

    /** Recompute period_end from the stored series after a create/save. */
    public static function refreshPeriodEnd(int $wsId, int $boardId): void {
        $board = self::find($wsId, $boardId);
        if (!$board) return;
        $end = self::computePeriodEnd($board['period_start'] ?? null, $board['series'] ?? []);
        if ($end !== ($board['period_end'] ?? null)) {
            Database::pdo()->prepare('UPDATE analytics_boards SET period_end=? WHERE id=?')->execute([$end, $boardId]);
        }
    }

    /**
     * Temporary placeholders — filled AUTOMATICALLY on Generate (form or
     * review screen) for every section the user left empty / the fetch
     * could not provide, so the complete analytic opens at once. Every
     * filled value is stored with provenance 'temporary' and the board
     * shows the single small Draft pill until it is corrected in Editor
     * Mode; editing a placeholder flips it to 'corrected'
     * (updateAnalysis marks any changed field that had a stored value
     * as 'corrected'). Fetched / entered values are NEVER overwritten —
     * only empty fields are filled. Returns the list of filled section
     * labels (empty when nothing was missing — the fill is idempotent).
     */
    /**
     * Deterministic pseudo-random Temporary value (fix78). "Not
     * available" must never show: a missing Key metric gets a random
     * plausible placeholder instead, marked 'temporary' so the user
     * corrects it from real TikTok Studio data. The value is derived
     * from a crc32 of (board id + field key) — the same board+field
     * always rolls the same value, so a re-fill (or a race) never
     * changes the number, and no global RNG state is touched. The
     * STORED value is what renders after the first fill, so the
     * number is stable across reloads by construction.
     */
    private static function tempRoll(int $boardId, string $key, float $min, float $max, float $step): float {
        $h = crc32('fix78:' . $boardId . ':' . $key);
        $steps = (int)floor(($max - $min) / $step);
        return round($min + (($h % ($steps + 1)) * $step), 1);
    }

    /**
     * True when a board still has a fillable gap (fix78 backfill
     * gate). addPlaceholders only fills empty sections, so the gate
     * is a cheap read-only check: a NULL average watch / total play
     * (the "Not available" Key metrics), or an empty views chart,
     * retention curve, traffic, or search section. A board with no
     * gaps is never rewritten on view.
     */
    public static function needsPlaceholders(array $board): bool {
        $m = $board['metrics'] ?? [];
        if (($m['avg_watch_time_s'] ?? null) === null) return true;
        if (($m['total_play_time_s'] ?? null) === null) return true;
        if (empty($board['series'])) return true;
        if (empty($board['retention'])) return true;
        if (empty($board['audience']['traffic'] ?? [])) return true;
        if (empty($board['search']) && empty($board['reviewed_at'])) return true; // fix219
        return false;
    }

    public static function addPlaceholders(int $wsId, int $userId, array $board): array {
        $id = (int)$board['id'];
        $m = $board['metrics'] ?? [];
        $aud = $board['audience'] ?? [];
        $eng = $board['engagement'] ?? [];
        $dur = isset($m['video_duration_s']) && $m['video_duration_s'] !== null ? (float)$m['video_duration_s'] : null;
        $views = isset($m['views']) && $m['views'] !== null ? (float)$m['views'] : null;
        $avg = isset($m['avg_watch_time_s']) && $m['avg_watch_time_s'] !== null ? (float)$m['avg_watch_time_s'] : null;
        $filled = [];
        $prov = [];
        $fillMetrics = [];
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            // --- Views-over-time: 7 points over the first 7 days from
            // the posted date, weighted like a real launch spike. ---
            // fix220: a reviewed (user-saved) board never gets its views
            // chart regenerated as placeholder decay, even if empty.
            if (empty($board['series']) && empty($board['reviewed_at']) && $views !== null && $views > 0) {
                $weights = [0.35, 0.25, 0.12, 0.10, 0.08, 0.06, 0.04];
                $base = !empty($board['period_start']) ? strtotime((string)$board['period_start']) : time();
                $pts = [];
                foreach ($weights as $i => $w) $pts[] = ['label' => date('M j', $base + $i * 86400), 'value' => (int)round($views * $w)];
                self::saveSeries($id, $pts);
                $filled[] = 'views chart'; $prov[] = 'series.views';
            }
            // --- Round 19 Creation Inspiration: clearly-marked
            // placeholder rows (never presented as real posts) until
            // the user enters real trending posts in Editor Mode.
            if (empty($board['inspiration'] ?? [])) {
                self::saveInspiration($id, [
                    ['title' => 'Trending post 1', 'author' => '', 'likes' => null],
                    ['title' => 'Trending post 2', 'author' => '', 'likes' => null],
                    ['title' => 'Trending post 3', 'author' => '', 'likes' => null],
                ]);
                $filled[] = 'inspiration'; $prov[] = 'inspiration';
            }
            // --- Retention curve + its summaries (curve is the source
            // of truth, same derivation as the editor). ---
            if (empty($board['retention']) && $dur !== null && $dur > 0) {
                $curve = self::starterRetention($dur, 9.0, '0:01');
                self::saveRetention($id, $curve);
                $drv = self::deriveRetention(['metrics' => ['video_duration_s' => $dur], 'retention' => $curve]);
                if (($m['avg_watched_pct'] ?? null) === null) $fillMetrics['avg_watched_pct'] = $drv['metrics']['avg_watched_pct'] ?? 9.0;
                if (($m['most_stopped_at'] ?? '') === '') $fillMetrics['most_stopped_at'] = $drv['metrics']['most_stopped_at'] ?? '0:01';
                if (($m['watched_full_pct'] ?? null) === null) $fillMetrics['watched_full_pct'] = $drv['metrics']['watched_full_pct'] ?? 1.0;
                $filled[] = 'retention'; $prov[] = 'retention';
                foreach (['avg_watched_pct', 'most_stopped_at', 'watched_full_pct'] as $k) {
                    if (array_key_exists($k, $fillMetrics)) $prov[] = 'metrics.' . $k;
                }
            }
            // --- Likes timing curve. ---
            if (empty($eng['likes']) && $dur !== null && $dur > 0) {
                self::saveEngagement($id, 'likes', self::starterLikes($dur, null));
                if (($m['most_liked_at'] ?? '') === '') $fillMetrics['most_liked_at'] = fmt_mmss($dur * 4 / 7);
                $filled[] = 'likes timing'; $prov[] = 'engagement.likes';
                if (array_key_exists('most_liked_at', $fillMetrics)) $prov[] = 'metrics.most_liked_at';
            }
            // --- Key metrics that can be derived from what is known. ---
            // fix78: "Not available" must NEVER show. Average watch
            // time is the one Key metric the fetch can never provide
            // and nothing above fills — a NULL here left both it and
            // Total play time (views x avg) as "Not available". Fill
            // a random plausible placeholder (2.0–8.0s, one decimal,
            // never above 80% of the video's own duration) with
            // provenance 'temporary', so the user corrects it from
            // real TikTok Studio data. Deterministic per board+field
            // (tempRoll) and STORED, so the number never moves.
            $effAvg = $avg;
            if (($m['avg_watch_time_s'] ?? null) === null) {
                $avgFill = self::tempRoll($id, 'avg_watch_time_s', 2.0, 8.0, 0.1);
                if ($dur !== null && $dur > 0) $avgFill = min($avgFill, max(1.0, round($dur * 0.8, 1)));
                $fillMetrics['avg_watch_time_s'] = $avgFill;
                $effAvg = $avgFill;
            }
            if (($m['total_play_time_s'] ?? null) === null && $views !== null && $effAvg !== null) {
                $fillMetrics['total_play_time_s'] = (int)round($views * $effAvg);
            }
            // No views to derive from: a random plausible total play
            // time (10–300 hours + 0–59 minutes) instead of "Not
            // available". Still 'temporary', still correctable.
            if (($m['total_play_time_s'] ?? null) === null && $views === null
                && !array_key_exists('total_play_time_s', $fillMetrics)) {
                $fillMetrics['total_play_time_s'] = (int)self::tempRoll($id, 'total_play_time_s', 10, 300, 1) * 3600
                    + (int)self::tempRoll($id, 'total_play_mins', 0, 59, 1) * 60;
            }
            if (($m['watched_full_pct'] ?? null) === null && empty($board['retention'])) {
                $fillMetrics['watched_full_pct'] = 1.0;
            }
            if (($m['new_followers'] ?? null) === null) $fillMetrics['new_followers'] = 0;
            if (($m['total_viewers'] ?? null) === null && empty($board['reviewed_at']) && stripos((string)($m['total_viewers_delta_label'] ?? ''), 'Processing') === false && $views !== null && $views > 0) { // fix219 Processing persists
                $fillMetrics['total_viewers'] = (int)round($views * 0.85);
            }
            // fix225: delta placeholder NAHI bharna — real TikTok kai
            // videos par delta dikhata hi nahi (sirf Total viewers
            // number). Khaali delta = row hide + card height auto.
            // Pehle yahan views ka 1% fake delta ban jata tha, is liye
            // user delta khaali karta tha phir bhi row wapas aa jati thi.
            foreach (['total_play_time_s', 'avg_watch_time_s', 'watched_full_pct', 'new_followers', 'total_viewers', 'total_viewers_delta'] as $k) {
                if (array_key_exists($k, $fillMetrics)) $prov[] = 'metrics.' . $k;
            }
            if ($fillMetrics) {
                $cols = ['views','likes','comments','shares','saves','avg_watch_time_s','video_duration_s',
                    'new_followers','total_play_time_s','watched_full_pct','avg_watched_pct',
                    'most_stopped_at','most_liked_at','total_viewers','total_viewers_delta',
                    'total_viewers_delta_label'];
                $vals = [];
                foreach ($cols as $c) $vals[] = array_key_exists($c, $fillMetrics) ? $fillMetrics[$c] : ($m[$c] ?? null);
                $placeholders = implode(',', array_fill(0, count($cols), '?'));
                $excluded = implode(',', array_map(fn($c) => "{$c}=excluded.{$c}", $cols));
                $pdo->prepare("INSERT INTO board_metrics (board_id," . implode(',', $cols) . ") VALUES (?," . $placeholders . ")\n                    ON CONFLICT(board_id) DO UPDATE SET {$excluded}, updated_at=datetime('now')")
                    ->execute(array_merge([$id], $vals));
            }
            // --- Round 19 trend series (the other four tiles). Runs
            // AFTER the metrics upsert above, because total play /
            // watched-full are often derived there (a fill that ran
            // before it saw them as null and skipped them — the
            // second fill then filled them, breaking idempotence).
            // Same 7-day labels as the views chart (now filled above
            // when it was empty), derived ONLY from the scalars:
            // total play split by the launch weights, avg watch /
            // watched-full flat at the scalar, new followers split by
            // the weights (summing exactly to the total). All
            // provenance 'temporary', Draft pill until the user enters
            // the real per-day values from TikTok.
            $trendLabels = [];
            if (!empty($board['series'])) $trendLabels = array_column($board['series'], 'label');
            else {
                $base = !empty($board['period_start']) ? strtotime((string)$board['period_start']) : time();
                for ($i = 0; $i < 7; $i++) $trendLabels[] = date('M j', $base + $i * 86400);
            }
            $trendWeights = [0.35, 0.25, 0.12, 0.10, 0.08, 0.06, 0.04];
            $trends = $board['trends'] ?? [];
            $effTotalPlay = $fillMetrics['total_play_time_s'] ?? $m['total_play_time_s'] ?? null;
            $effWatchedFull = $fillMetrics['watched_full_pct'] ?? $m['watched_full_pct'] ?? null;
            $effFollowers = $fillMetrics['new_followers'] ?? $m['new_followers'] ?? null;
            if (empty($trends['total_play']) && $effTotalPlay !== null) {
                $pts = [];
                foreach ($trendLabels as $i => $lab) $pts[] = ['label' => $lab, 'value' => round(((float)$effTotalPlay * $trendWeights[$i]) / 3600, 2)];
                self::saveMetricSeries($id, 'total_play', $pts);
                $filled[] = 'total play trend'; $prov[] = 'series.total_play';
            }
            // fix78: the avg-watch trend uses the EFFECTIVE avg
            // (the random Temporary fill when the fetch gave none),
            // not just the originally-stored $avg — otherwise a
            // board whose avg was just filled still shows no trend.
            if (empty($trends['avg_watch']) && $effAvg !== null) {
                $pts = [];
                foreach ($trendLabels as $lab) $pts[] = ['label' => $lab, 'value' => $effAvg];
                self::saveMetricSeries($id, 'avg_watch', $pts);
                $filled[] = 'avg watch trend'; $prov[] = 'series.avg_watch';
            }
            if (empty($trends['watched_full']) && $effWatchedFull !== null) {
                $pts = [];
                foreach ($trendLabels as $lab) $pts[] = ['label' => $lab, 'value' => (float)$effWatchedFull];
                self::saveMetricSeries($id, 'watched_full', $pts);
                $filled[] = 'watched-full trend'; $prov[] = 'series.watched_full';
            }
            if (empty($trends['new_followers']) && $effFollowers !== null) {
                $total = (int)$effFollowers;
                $pts = [];
                $sum = 0;
                foreach ($trendLabels as $i => $lab) {
                    $v = $i === count($trendLabels) - 1 ? $total - $sum : (int)round($total * $trendWeights[$i]);
                    $sum += $v;
                    $pts[] = ['label' => $lab, 'value' => $v];
                }
                self::saveMetricSeries($id, 'new_followers', $pts);
                $filled[] = 'new followers trend'; $prov[] = 'series.new_followers';
            }
            // --- Audience breakdowns (only kinds that are empty). ---
            $audFill = [
                'traffic' => [['label' => 'For You', 'pct' => 85.0], ['label' => 'Search', 'pct' => 5.0], ['label' => 'Personal profile', 'pct' => 7.0], ['label' => 'Following', 'pct' => 3.0]],
                'gender' => [['label' => 'Male', 'pct' => 50.0], ['label' => 'Female', 'pct' => 48.0], ['label' => 'Other', 'pct' => 2.0]],
                'age' => [['label' => '18-24', 'pct' => 35.0], ['label' => '25-34', 'pct' => 35.0], ['label' => '35-44', 'pct' => 15.0], ['label' => '45-54', 'pct' => 8.0], ['label' => '55+', 'pct' => 7.0]],
                'location' => [['label' => 'United States', 'pct' => 20.0], ['label' => 'United Kingdom', 'pct' => 12.0], ['label' => 'Pakistan', 'pct' => 10.0], ['label' => 'India', 'pct' => 8.0], ['label' => 'Egypt', 'pct' => 6.0], ['label' => 'Indonesia', 'pct' => 5.0], ['label' => 'Türkiye', 'pct' => 4.0], ['label' => 'Saudi Arabia', 'pct' => 3.0], ['label' => 'Nepal', 'pct' => 2.0], ['label' => 'Bangladesh', 'pct' => 2.0], ['label' => 'Other', 'pct' => 28.0]],
                'viewer_type' => [['label' => 'New viewers', 'pct' => 80.0], ['label' => 'Returning viewers', 'pct' => 20.0], ['label' => 'Non-followers', 'pct' => 90.0], ['label' => 'Followers', 'pct' => 10.0]],
            ];
            $audLabels = ['traffic' => 'traffic', 'gender' => 'gender', 'age' => 'age', 'location' => 'locations', 'viewer_type' => 'viewer types'];
            $st = $pdo->prepare('INSERT INTO audience_breakdown (board_id, kind, label, pct, sort_order) VALUES (?,?,?,?,?)');
            foreach ($audFill as $kind => $rows) {
                if (!empty($aud[$kind])) continue;
                if ($kind === 'viewer_type' && !empty($board['reviewed_at'])) continue; // fix219 -% persists
                foreach ($rows as $i => $r) $st->execute([$id, $kind, $r['label'], $r['pct'], $i]);
                $filled[] = $audLabels[$kind]; $prov[] = 'audience.' . $kind;
            }
            // --- US city drill-down (only when locations were filled). ---
            if (empty($board['children']) && in_array('locations', $filled, true)) {
                $cities = [['parent' => 'United States', 'label' => 'Austin', 'pct' => 8.0], ['parent' => 'United States', 'label' => 'New York', 'pct' => 5.0], ['parent' => 'United States', 'label' => 'Atlanta', 'pct' => 3.0], ['parent' => 'United States', 'label' => 'Other', 'pct' => 84.0]];
                self::saveChildren($id, $cities);
                $prov[] = 'locations.children';
            }
            // --- Search queries + top words from the video title words. ---
            $words = self::titleWords((string)($board['title'] ?? ''), 5);
            if ($words && empty($board['search']) && empty($board['reviewed_at'])) { // fix219 empty search persists
                $pcts = [5.0, 3.0, 2.0, 1.5, 1.0];
                $rows = [];
                foreach ($words as $i => $w) $rows[] = ['label' => $w, 'pct' => $pcts[$i] ?? 1.0];
                self::saveSearch($id, $rows);
                $filled[] = 'search queries'; $prov[] = 'search';
            }
            if ($words && empty($board['words']) && empty($board['reviewed_at'])) { // fix219 empty top words persists
                $cnts = [12, 8, 5, 3, 2];
                $rows = [];
                foreach ($words as $i => $w) $rows[] = ['word' => $w, 'cnt' => $cnts[$i] ?? 1];
                self::saveWords($id, $rows);
                $filled[] = 'top words'; $prov[] = 'top_words';
            }
            foreach (array_unique($prov) as $k) self::markProvenance($id, $k, 'temporary');
            if ($filled) {
                Audit::log($wsId, $userId, 'board.placeholders', 'board', $id,
                    'Temporary placeholders auto-filled on Generate (NOT real data): ' . implode(', ', $filled) . '. Replace with real TikTok Studio numbers in Editor Mode.');
            }
            $pdo->commit();
            return array_values(array_unique($filled));
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** Words from a video title (hashtags/URLs stripped), for placeholder search queries + top words. */
    private static function titleWords(string $title, int $n): array {
        $t = preg_replace('/https?:\/\/\S+/', ' ', $title) ?? '';
        $t = str_replace('#', ' ', $t);
        $parts = preg_split('/[^\p{L}\p{N}]+/u', $t) ?: [];
        $out = [];
        $seen = [];
        foreach ($parts as $w) {
            $w = trim((string)$w);
            if (mb_strlen($w) < 3) continue;
            $lw = mb_strtolower($w);
            if (in_array($lw, $seen, true)) continue;
            $seen[] = $lw; $out[] = $w;
            if (count($out) >= $n) break;
        }
        return $out;
    }

    /** True when ANY stored field on the board is a temporary placeholder.
     * fix78 (2026-12-09): the Draft condition is board-level, not
     * field-level. A board the user has REVIEWED (reviewed_at set by a
     * successful Editor Mode save) is no longer a Draft even while
     * untouched per-field Temporary markers stay truthful — the user
     * corrects only the 1–2 sections that were wrong and confirms the
     * rest as correct by saving. The field-level markers are NOT
     * flipped here (fix71 behaviour, unchanged): only the pill
     * condition honours the review. A never-reviewed board is a Draft
     * while ANY stored field is still a placeholder. */
    public static function hasTemporary(array $board): bool {
        if (!empty($board['reviewed_at'])) return false;
        foreach (($board['field_sources'] ?? []) as $k => $s) {
            // Round 37: stored inspiration rows are inert (the fixed
            // list renders instead, and the section has no editor
            // fields) — a 'temporary' inspiration marker could never
            // be cleared, so it must not keep the Draft pill on.
            if ($k === 'inspiration') continue;
            if ($s === 'temporary') return true;
        }
        return false;
    }

    /**
     * Back URL for a board (fix78): the video player for THAT video —
     * /profiles/{id}?video={index} (the ?video=N deep-link opens the
     * player at that video; the player's own back button closes it to
     * the profile grid). A board without a profile_video_ref has no
     * video to return to, so it falls back to the boards list (the
     * old behaviour). The button's appearance never changes — this
     * only picks its destination.
     */
    public static function playerUrl(array $board): string {
        if (preg_match('/^profile:(\d+):(\d+)$/', (string)($board['profile_video_ref'] ?? ''), $m)) {
            return '/profiles/' . (int)$m[1] . '?video=' . (int)$m[2];
        }
        return '/boards';
    }

    /**
     * Editor 'touched' input → list of touched field keys. Accepts the
     * comma-separated string the editor sends, or an array.
     */
    public static function touchedKeys($raw): array {
        if (is_array($raw)) $parts = array_map(fn($v) => trim((string)$v), $raw);
        elseif (is_string($raw) && trim($raw) !== '') $parts = array_map('trim', explode(',', $raw));
        else $parts = [];
        return array_values(array_unique(array_filter($parts)));
    }

    /**
     * Touched field keys → provenance keys (the names field_sources
     * uses). Editor kinds map: series→series.views, retention→retention,
     * likes_series→engagement.likes,
     * search→search, children→locations.children, words→top_words;
     * metrics.* and audience.* pass through unchanged.
     */
    public static function touchedProvenanceKeys(array $touched): array {
        $map = ['series' => 'series.views', 'retention' => 'retention', 'likes_series' => 'engagement.likes',
            'search' => 'search', 'children' => 'locations.children', 'words' => 'top_words',
            'trend_total_play' => 'series.total_play', 'trend_avg_watch' => 'series.avg_watch',
            'trend_watched_full' => 'series.watched_full', 'trend_new_followers' => 'series.new_followers',
            'inspiration' => 'inspiration', 'chart_labels' => 'chart_labels'];
        $out = [];
        foreach ($touched as $t) {
            if (isset($map[$t])) $out[] = $map[$t];
            elseif (str_starts_with($t, 'metrics.') || str_starts_with($t, 'audience.')) $out[] = $t;
        }
        return array_values(array_unique($out));
    }

    /** True when any of the given section keys is a temporary placeholder. */
    public static function sectionIsTemporary(array $sources, array $keys): bool {
        foreach ($keys as $k) if (($sources[$k] ?? '') === 'temporary') return true;
        return false;
    }

    /**
     * Apply a validated editor save. $board is BoardService::find() output.
     * $input is the same shape validateAnalysis() takes. Returns the
     * validateAnalysis result; on success the board is updated in one
     * transaction, changed fields are marked 'manual', and one audit row
     * lists who/when/what was changed.
     */
    public static function updateAnalysis(int $wsId, int $userId, array $board, array $input): array {
        $id = (int)$board['id'];
        $input = self::normalizeAnalysisInput($input);
        // Fields the user typed in (hidden 'touched' input from the
        // editor): a typed summary always wins over a curve recompute,
        // and a placeholder the user reviewed and saved — even with the
        // same value — counts as corrected (its Draft marker clears).
        $touched = self::touchedKeys($input['touched'] ?? '');
        // fix104: Typed chart values (optional, Overview-editor
        // pattern) + chart start date. A typed list that differs
        // from the data-points values replaces the point VALUES
        // (labels kept; extra points get daily labels from the
        // start date / last label). A changed start date relabels
        // the trend points day by day ("Aug 4", "Aug 5", ...).
        // Both run before derivation/validation so the rest of the
        // save sees the final points.
        if (!empty($input['typed_values']) && is_array($input['typed_values'])) {
            $kindInput = ['views' => 'series', 'total_play' => 'trend_total_play', 'avg_watch' => 'trend_avg_watch',
                'watched_full' => 'trend_watched_full', 'new_followers' => 'trend_new_followers',
                'retention' => 'retention', 'likes' => 'likes_series'];
            foreach ($kindInput as $kind => $inKey) {
                $raw = trim((string)($input['typed_values'][$kind] ?? ''));
                if ($raw === '' || !isset($input[$inKey]) || !is_array($input[$inKey])) continue;
                $vals = [];
                foreach (preg_split('/[\s,;]+/', $raw) as $tok) {
                    if ($tok === '') continue;
                    $v = parse_human($tok);
                    if ($v !== null) $vals[] = $v;
                }
                if (!$vals) continue;
                $isPct = $kind === 'retention' || $kind === 'likes';
                $cur = [];
                foreach ($input[$inKey] as $pt) $cur[] = (float)($pt[$isPct ? 'pct' : 'value'] ?? 0);
                if (json_encode($cur) === json_encode(array_map('floatval', $vals))) continue;
                // fix220 ROOT (graph regeneration): the typed textarea is
                // PREFILLED with the stored points. When the user edits
                // the data-point table or drags dots, the untouched
                // textarea still holds the OLD (placeholder decay) values,
                // which differ from the edited table — and the old code
                // let typed win, regenerating the decay curve and losing
                // the exact edited shape on every save. Typed values may
                // only win when they were actually changed from the
                // stored points AND (the typed field itself was touched
                // OR the table still equals the stored points). An
                // untouched prefill (= stored) never overwrites a
                // table/drag edit.
                $storedVals = [];
                foreach (self::chartPoints($board, $kind) as $pt) $storedVals[] = (float)($pt[$isPct ? 'pct' : 'value'] ?? 0);
                $typedChanged = json_encode($storedVals) !== json_encode(array_map('floatval', $vals));
                $tableChanged = json_encode($storedVals) !== json_encode($cur);
                $typedTouched = in_array('typed_values[' . $kind . ']', $touched, true)
                    || in_array('typed_values.' . $kind, $touched, true);
                if (!$typedChanged) continue;
                if ($tableChanged && !$typedTouched) continue;
                $rows = array_values($input[$inKey]);
                $out = [];
                foreach ($vals as $i => $v) {
                    if (isset($rows[$i])) {
                        $r = $rows[$i];
                        $r[$isPct ? 'pct' : 'value'] = $v;
                        $out[] = $r;
                    } elseif ($isPct) {
                        $lastT = $out ? (float)$out[count($out) - 1]['t'] : 0;
                        $out[] = ['t' => $lastT + 1, 'pct' => $v];
                    } else {
                        $lastLab = $out ? (string)$out[count($out) - 1]['label'] : '';
                        $ts = $lastLab !== '' ? strtotime($lastLab . ' +1 day') : false;
                        $out[] = ['label' => $ts ? date('M j', $ts) : ('Day ' . ($i + 1)), 'value' => $v];
                    }
                }
                $input[$inKey] = $out;
            }
        }
        if (!empty($input['chart_labels']) && is_array($input['chart_labels'])) {
            $kindInput = ['views' => 'series', 'total_play' => 'trend_total_play', 'avg_watch' => 'trend_avg_watch',
                'watched_full' => 'trend_watched_full', 'new_followers' => 'trend_new_followers'];
            foreach ($kindInput as $kind => $inKey) {
                $sd = trim((string)($input['chart_labels'][$kind]['start_date'] ?? ''));
                if ($sd === '' || !isset($input[$inKey]) || !is_array($input[$inKey]) || !$input[$inKey]) continue;
                $def = self::chartLabelDefaults($board, $kind);
                if ($sd === ($def['start_date'] ?? '') || ($ts = strtotime($sd)) === false) continue;
                foreach (array_values($input[$inKey]) as $i => $pt) {
                    if (trim((string)($pt['label'] ?? '')) === '') continue; // fix275 empty stays empty
                    $input[$inKey][$i]['label'] = date('M j', strtotime($sd . ' +' . $i . ' days'));
                }
            }
        }
        $skipMetrics = [];
        foreach ($touched as $t) if (str_starts_with($t, 'metrics.')) $skipMetrics[] = substr($t, 8);
        // Paste path: the touched tracker only fires on keyboard input
        // events, so a pasted value arrives with an empty touched list.
        // A summary the user typed (or that was set from a real value)
        // is never overwritten by a curve recompute — derive only when
        // the field is still empty or a placeholder (loop test 12:
        // deleting the peak Likes point silently moved "Most liked at"
        // 0:26 -> 0:20, because only 'corrected' provenance was
        // protected and a value typed in an earlier session — stored
        // as 'manual' — was re-derived). So a summary is skipped when
        // the submitted value is non-empty and either differs from the
        // stored one (typed/pasted this session) or stands on a real
        // value (any stored provenance except 'temporary'). Blanking
        // the field lets the curve derive it again; a placeholder
        // ('temporary') always re-derives.
        $storedMetrics = $board['metrics'] ?? [];
        $storedSources = $board['field_sources'] ?? [];
        foreach (['avg_watched_pct', 'most_stopped_at', 'watched_full_pct', 'most_liked_at'] as $k) {
            if (in_array($k, $skipMetrics, true)) continue;
            $sub = $input['metrics'][$k] ?? null;
            if ($sub === null || $sub === '') continue;
            $prov = $storedSources['metrics.' . $k] ?? '';
            if ((string)$sub !== (string)($storedMetrics[$k] ?? null) || $prov !== 'temporary') $skipMetrics[] = $k;
        }
        // Derived values (reference editor): when the submitted retention
        // or likes curve DIFFERS from the stored one, the curve is the
        // source of truth and its summary numbers are recomputed from it.
        // When a curve is unchanged, the submitted summary values stand —
        // so opening the editor and saving without touching a curve
        // changes nothing (no-op saves stay no-ops).
        // The curve is over the BOARD's video: when the submission does
        // not carry a duration (a partial save only sends the curve),
        // use the stored one — otherwise derivation has nothing to
        // divide by and silently does nothing. Same value written back
        // is not recorded as a change.
        if (!isset($input['metrics']['video_duration_s']) || $input['metrics']['video_duration_s'] === '' || $input['metrics']['video_duration_s'] === null) {
            $input['metrics']['video_duration_s'] = $board['metrics']['video_duration_s'] ?? null;
        }
        // Snapshot the user-submitted summaries BEFORE derivation, so
        // we can tell a computed value from an entered one afterwards.
        $preDeriveSummaries = [];
        foreach (['avg_watched_pct', 'most_stopped_at', 'watched_full_pct', 'most_liked_at'] as $k) {
            $preDeriveSummaries[$k] = $input['metrics'][$k] ?? null;
        }
        if (array_key_exists('retention', $input)) {
            $newRet = self::timedRows($input['retention']);
            $oldRet = self::timedRows($board['retention'] ?? []);
            if ($newRet && json_encode($newRet) !== json_encode($oldRet)) $input = self::deriveRetention($input, $skipMetrics);
        }
        if (array_key_exists('likes_series', $input)) {
            $newLk = self::timedRows($input['likes_series']);
            $oldLk = self::timedRows($board['engagement']['likes'] ?? []);
            if ($newLk && json_encode($newLk) !== json_encode($oldLk)) $input = self::deriveLikes($input, $skipMetrics);
        }
        // Keys derivation itself rewrote: computed, not user-entered.
        // Their provenance must stay as stored — a curve-derived number
        // is not a manual entry, so it must never be marked 'corrected'
        // by the change tracker or the save-confirm flip below, or the
        // NEXT curve edit would be blocked from recomputing them by
        // the 'corrected' skip above (a curve-only edit must keep
        // deriving its summaries).
        $derivedKeys = [];
        foreach (['avg_watched_pct', 'most_stopped_at', 'watched_full_pct', 'most_liked_at'] as $k) {
            if (!in_array($k, $skipMetrics, true)
                && (string)($input['metrics'][$k] ?? '') !== (string)($preDeriveSummaries[$k] ?? '')) {
                $derivedKeys[] = $k;
            }
        }
        $oldDur = isset($board['metrics']['video_duration_s']) && $board['metrics']['video_duration_s'] !== null
            ? (float)$board['metrics']['video_duration_s'] : null;
        $errs = self::validateAnalysis($input, $oldDur);
        if ($errs) return ['ok' => false, 'errors' => $errs, 'warnings' => [], 'changed' => []];
        $warnings = self::validateWarnings($input);
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $changed = [];
            // Per-field provenance + audit diffs (fetch-correction workflow):
            // a field that HAD a stored value and was changed is 'corrected'
            // ("Manual entry — corrected from user's own TikTok Studio
            // record"); a field that was empty and got filled is 'manual'.
            // The audit records the old value and the new value.
            $provMap = [];
            $diffs = [];
            $show = function ($v): string {
                if ($v === null || $v === '') return '(empty)';
                $s = (string)$v;
                return strlen($s) > 40 ? substr($s, 0, 37) . '…' : $s;
            };
            $noteChange = function (string $key, bool $isChange, bool $hadOld, string $diff) use (&$changed, &$provMap, &$diffs) {
                if (!$isChange) return;
                $changed[] = $key;
                $provMap[$key] = $hadOld ? 'corrected' : 'manual';
                $diffs[] = $diff;
            };
            // Normalize a stored row list for comparison (floats, trimmed).
            $normRows = fn(array $rows, array $keys) => array_map(
                fn($r) => array_combine($keys, array_map(fn($k) => $k === 'label' || $k === 'word' || $k === 'parent'
                    ? trim((string)($r[$k] ?? '')) : (float)($r[$k] ?? 0), $keys)), $rows);
            // --- Key metrics (upsert; metrics are the board's own record) ---
            $m = $input['metrics'] ?? [];
            $cols = ['views','likes','comments','shares','saves','avg_watch_time_s','video_duration_s',
                'new_followers','total_play_time_s','watched_full_pct','avg_watched_pct',
                'most_stopped_at','most_liked_at','total_viewers','total_viewers_delta',
                'total_viewers_delta_label'];
            $old = $board['metrics'] ?? [];
            $vals = [];
            foreach ($cols as $c) {
                // A field present in the editor form but left empty means
                // "clear it" (back to Not available); a field absent from
                // the form entirely keeps its old value.
                if (array_key_exists($c, $m)) {
                    $new = ($m[$c] === null || $m[$c] === '') ? null : $m[$c];
                    $vals[] = $new;
                    $oldV = $old[$c] ?? null;
                    // A summary derivation rewrote is computed, not
                    // entered: write the value but do not mark it
                    // 'corrected'/'manual' (see $derivedKeys above).
                    if (!in_array($c, $derivedKeys, true)) {
                        $noteChange('metrics.' . $c,
                            (string)($oldV ?? '') !== (string)($new ?? ''),
                            $oldV !== null && $oldV !== '',
                            'metrics.' . $c . ': ' . $show($oldV) . ' → ' . $show($new));
                    }
                } else {
                    $vals[] = $old[$c] ?? null;
                }
            }
            $placeholders = implode(',', array_fill(0, count($cols), '?'));
            $excluded = implode(',', array_map(fn($c) => "{$c}=excluded.{$c}", $cols));
            $pdo->prepare("INSERT INTO board_metrics (board_id," . implode(',', $cols) . ") VALUES (?," . $placeholders . ")
                ON CONFLICT(board_id) DO UPDATE SET {$excluded}, updated_at=datetime('now')")
                ->execute(array_merge([$id], $vals));
            // --- Views-over-time series ---
            if (array_key_exists('series', $input)) {
                $pts = [];
                foreach ($input['series'] as $p) {
                    if (($p['value'] ?? '') === '') continue; // fix275 label optional
                    $pts[] = ['label' => trim((string)($p['label'] ?? '')), 'value' => (float)$p['value']];
                }
                $oldPts = $normRows($board['series'] ?? [], ['label', 'value']);
                $noteChange('series.views', json_encode($oldPts) !== json_encode($normRows($pts, ['label', 'value'])), count($oldPts) > 0,
                    'series.views: ' . count($oldPts) . ' points → ' . count($pts) . ' points');
                self::saveSeries($id, $pts);
            }
            // --- Round 19 trend series (views stays in time_series) ---
            foreach (self::TREND_KINDS as $trendKind) {
                $inKey = 'trend_' . $trendKind;
                if (array_key_exists($inKey, $input)) {
                    $pts = [];
                    foreach ($input[$inKey] as $p) {
                        if (($p['value'] ?? '') === '') continue; // fix275 label optional
                        $pts[] = ['label' => trim((string)($p['label'] ?? '')), 'value' => (float)$p['value']];
                    }
                    $oldPts = $normRows($board['trends'][$trendKind] ?? [], ['label', 'value']);
                    $noteChange('series.' . $trendKind, json_encode($oldPts) !== json_encode($normRows($pts, ['label', 'value'])), count($oldPts) > 0,
                        'series.' . $trendKind . ': ' . count($oldPts) . ' points → ' . count($pts) . ' points');
                    self::saveMetricSeries($id, $trendKind, $pts);
                }
            }
            // --- Round 19 Creation Inspiration ranked list ---
            if (array_key_exists('inspiration', $input)) {
                $rows = [];
                foreach ($input['inspiration'] as $r) {
                    if (($r['title'] ?? '') === '') continue;
                    $rows[] = ['title' => trim($r['title']), 'author' => trim((string)($r['author'] ?? '')), 'likes' => ($r['likes'] ?? '') === '' ? null : (float)$r['likes']];
                }
                $oldRows = array_map(fn($r) => ['title' => trim((string)($r['title'] ?? '')), 'author' => trim((string)($r['author'] ?? '')), 'likes' => $r['likes'] === null ? 0.0 : (float)$r['likes']], $board['inspiration'] ?? []);
                $newRows = array_map(fn($r) => ['title' => $r['title'], 'author' => $r['author'], 'likes' => $r['likes'] === null ? 0.0 : (float)$r['likes']], $rows);
                $noteChange('inspiration', json_encode($oldRows) !== json_encode($newRows), count($oldRows) > 0,
                    'inspiration: ' . count($oldRows) . ' posts → ' . count($rows) . ' posts');
                self::saveInspiration($id, $rows);
            }
            // --- Retention / likes timing ---
            if (array_key_exists('retention', $input)) {
                $pts = [];
                foreach ($input['retention'] as $p) {
                    if (($p['t'] ?? '') === '' || ($p['pct'] ?? '') === '') continue;
                    $pts[] = ['t' => (float)$p['t'], 'pct' => (float)$p['pct']];
                }
                $oldPts = $normRows($board['retention'] ?? [], ['t', 'pct']);
                $noteChange('retention', json_encode($oldPts) !== json_encode($normRows($pts, ['t', 'pct'])), count($oldPts) > 0,
                    'retention: ' . count($oldPts) . ' points → ' . count($pts) . ' points');
                self::saveRetention($id, $pts);
            }
            foreach (['likes_series' => 'likes'] as $inKey => $kind) {
                if (array_key_exists($inKey, $input)) {
                    $pts = [];
                    foreach ($input[$inKey] as $p) {
                        if (($p['t'] ?? '') === '' || ($p['pct'] ?? '') === '') continue;
                        $pts[] = ['t' => (float)$p['t'], 'pct' => (float)$p['pct']];
                    }
                    $oldPts = $normRows($board['engagement'][$kind] ?? [], ['t', 'pct']);
                    $noteChange('engagement.' . $kind, json_encode($oldPts) !== json_encode($normRows($pts, ['t', 'pct'])), count($oldPts) > 0,
                        'engagement.' . $kind . ': ' . count($oldPts) . ' points → ' . count($pts) . ' points');
                    self::saveEngagement($id, $kind, $pts);
                }
            }
            // --- Audience breakdowns ---
            if (array_key_exists('audience', $input)) {
                $aud = [];
                $submittedKinds = array_keys($input['audience']);
                foreach (['gender','age','location','traffic','viewer_type'] as $k) {
                    $rows = [];
                    foreach (($input['audience'][$k] ?? []) as $r) {
                        if (($r['label'] ?? '') === '') continue;
                        if (($r['pct'] ?? '') === '' && strtolower(trim((string)$r['label'])) !== 'other' && $k !== 'traffic') continue; // fix206 Other auto; fix223 traffic 0% rows show after save
                        if (($r['pct'] ?? '') === '') $r['pct'] = '0';
                        $rows[] = ['label' => trim($r['label']), 'pct' => (float)$r['pct']];
                    }
                    // A submitted kind with zero rows means "clear it".
                    if (in_array($k, $submittedKinds, true)) {
                        $aud[$k] = $rows;
                        $oldRows = $normRows($board['audience'][$k] ?? [], ['label', 'pct']);
                        $noteChange('audience.' . $k, json_encode($oldRows) !== json_encode($normRows($rows, ['label', 'pct'])), count($oldRows) > 0,
                            'audience.' . $k . ': ' . count($oldRows) . ' rows → ' . count($rows) . ' rows');
                    }
                }
                // Round 19 auto-sort (follow-up): Traffic / Locations
                // order is DERIVED from their values — biggest % on
                // top, "Other" last for Locations. Gender / age /
                // viewer types keep their fixed order, never sorted.
                if (isset($aud['traffic'])) $aud['traffic'] = self::sortPctRowsDesc($aud['traffic']);
                if (isset($aud['location'])) {
                    // fix206 video analytics: Locations Other auto remainder to 100.
                    $locSum = 0.0;
                    foreach ($aud['location'] as $r) if (strtolower(trim((string)$r['label'])) !== 'other') $locSum += (float)$r['pct'];
                    foreach ($aud['location'] as $i => $r) if (strtolower(trim((string)$r['label'])) === 'other') $aud['location'][$i]['pct'] = round(max(0.0, 100.0 - $locSum), 1);
                    $aud['location'] = self::sortPctRowsDesc($aud['location'], true);
                }
                // Round 19 — Gender "Other" is ALWAYS last, even after
                // a manual reorder (pinned on save, like Locations).
                if (isset($aud['gender'])) $aud['gender'] = self::pinGenderOtherLast($aud['gender']);
                // Round 19 auto-complement (follow-up): each
                // viewer-type pair totals 100%. The side that CHANGED
                // vs stored wins; the other becomes 100 − it. (The
                // editor also complements on commit; this is the
                // safety net for saves where the commit never ran,
                // e.g. a direct POST.)
                if (isset($aud['viewer_type'])) {
                    $storedVt = [];
                    foreach ($board['audience']['viewer_type'] ?? [] as $r) $storedVt[trim((string)$r['label'])] = (float)$r['pct'];
                    foreach ([['New viewers', 'Returning viewers'], ['Non-followers', 'Followers']] as $pair) {
                        $idx = [];
                        foreach ($aud['viewer_type'] as $i => $r) if (in_array(trim((string)$r['label']), $pair, true)) $idx[trim((string)$r['label'])] = $i;
                        if (count($idx) !== 2) continue;
                        if ((float)$aud['viewer_type'][$idx[$pair[0]]]['pct'] < 0 || (float)$aud['viewer_type'][$idx[$pair[1]]]['pct'] < 0) continue; // fix219 -% pair
                        [$a, $b] = $pair;
                        $aChanged = !isset($storedVt[$a]) || (float)$aud['viewer_type'][$idx[$a]]['pct'] !== $storedVt[$a];
                        $bChanged = !isset($storedVt[$b]) || (float)$aud['viewer_type'][$idx[$b]]['pct'] !== $storedVt[$b];
                        if ($aChanged && !$bChanged) $aud['viewer_type'][$idx[$b]]['pct'] = round(100 - (float)$aud['viewer_type'][$idx[$a]]['pct'], 1);
                        elseif ($bChanged && !$aChanged) $aud['viewer_type'][$idx[$a]]['pct'] = round(100 - (float)$aud['viewer_type'][$idx[$b]]['pct'], 1);
                    }
                }
                // Round 19 gender 3-way complement (follow-up): Male +
                // Female + Other = 100. Other is the remainder bucket:
                // a Male/Female edit recomputes Other = 100 − M − F
                // (clamped 0–100; M+F over 100 leaves Other 0 and the
                // group-total warning fires). Editing Other directly
                // adjusts Female instead (last-edited wins). The
                // editor also complements on commit; this is the
                // safety net for saves where the commit never ran.
                if (isset($aud['gender'])) {
                    $storedG = [];
                    foreach ($board['audience']['gender'] ?? [] as $r) $storedG[trim((string)$r['label'])] = (float)$r['pct'];
                    $gIdx = [];
                    foreach ($aud['gender'] as $i => $r) if (in_array(trim((string)$r['label']), ['Male', 'Female', 'Other'], true)) $gIdx[trim((string)$r['label'])] = $i;
                    if (count($gIdx) === 3) {
                        $gChanged = [];
                        foreach (['Male', 'Female', 'Other'] as $lab) {
                            $gChanged[$lab] = !isset($storedG[$lab]) || (float)$aud['gender'][$gIdx[$lab]]['pct'] !== $storedG[$lab];
                        }
                        if (($gChanged['Male'] || $gChanged['Female']) && !$gChanged['Other']) {
                            $aud['gender'][$gIdx['Other']]['pct'] = max(0, min(100, round(100 - (float)$aud['gender'][$gIdx['Male']]['pct'] - (float)$aud['gender'][$gIdx['Female']]['pct'], 1)));
                        } elseif ($gChanged['Other'] && !$gChanged['Male'] && !$gChanged['Female']) {
                            $aud['gender'][$gIdx['Female']]['pct'] = max(0, min(100, round(100 - (float)$aud['gender'][$gIdx['Male']]['pct'] - (float)$aud['gender'][$gIdx['Other']]['pct'], 1)));
                        }
                    }
                }
                if ($submittedKinds) {
                    $pdo->prepare('DELETE FROM audience_breakdown WHERE board_id=? AND kind IN (' . implode(',', array_fill(0, count($submittedKinds), '?')) . ')')
                        ->execute(array_merge([$id], $submittedKinds));
                    $st = $pdo->prepare('INSERT INTO audience_breakdown (board_id, kind, label, pct, sort_order) VALUES (?,?,?,?,?)');
                    foreach ($aud as $k => $rows) foreach ($rows as $i => $r) $st->execute([$id, $k, $r['label'], $r['pct'], $i]);
                }
            }
            // --- Search queries ---
            if (array_key_exists('search', $input)) {
                $rows = [];
                foreach ($input['search'] as $r) {
                    if (($r['label'] ?? '') === '' || ($r['pct'] ?? '') === '') continue;
                    $rows[] = ['label' => trim($r['label']), 'pct' => (float)$r['pct']];
                }
                // Round 19 auto-sort: biggest % on top (view renders
                // the same order — the stored order must match it).
                $rows = self::sortPctRowsDesc($rows);
                $oldRows = $normRows($board['search'] ?? [], ['label', 'pct']);
                $noteChange('search', json_encode($oldRows) !== json_encode($normRows($rows, ['label', 'pct'])), count($oldRows) > 0,
                    'search: ' . count($oldRows) . ' queries → ' . count($rows) . ' queries');
                self::saveSearch($id, $rows);
            }
            // --- Location drill-down ---
            if (array_key_exists('children', $input)) {
                $rows = [];
                foreach ($input['children'] as $r) {
                    if (($r['parent'] ?? '') === '' || ($r['label'] ?? '') === '') continue;
                    if (($r['pct'] ?? '') === '' && strtolower(trim((string)$r['label'])) !== 'other') continue; // fix206 Other auto
                    if (($r['pct'] ?? '') === '') $r['pct'] = '0';
                    $rows[] = ['parent' => trim($r['parent']), 'label' => trim($r['label']), 'pct' => (float)$r['pct']];
                }
                // Round 19 auto-sort: cities sort by % desc within
                // each country, "Other" pinned last in its country.
                // fix206 video analytics: city Other auto remainder to 100 per country.
                $citySums = [];
                foreach ($rows as $c) if (strtolower(trim((string)$c['label'])) !== 'other') $citySums[$c['parent']] = ($citySums[$c['parent']] ?? 0.0) + (float)$c['pct'];
                foreach ($rows as $i => $c) if (strtolower(trim((string)$c['label'])) === 'other') $rows[$i]['pct'] = round(max(0.0, 100.0 - ($citySums[$c['parent']] ?? 0.0)), 1);
                $byParent = [];
                foreach ($rows as $c) $byParent[$c['parent']][] = $c;
                $rows = [];
                foreach ($byParent as $list) foreach (self::sortPctRowsDesc($list, true) as $c) $rows[] = $c;
                $oldFlat = [];
                foreach ($board['children'] ?? [] as $par => $list) foreach ($list as $c) $oldFlat[] = ['parent' => $par, 'label' => $c['label'], 'pct' => (float)$c['pct']];
                $noteChange('locations.children', json_encode($normRows($oldFlat, ['parent', 'label', 'pct'])) !== json_encode($normRows($rows, ['parent', 'label', 'pct'])), count($oldFlat) > 0,
                    'locations.children: ' . count($oldFlat) . ' cities → ' . count($rows) . ' cities');
                self::saveChildren($id, $rows);
            }
            // --- Top words ---
            if (array_key_exists('words', $input)) {
                $rows = [];
                foreach ($input['words'] as $w) {
                    if (($w['word'] ?? '') === '' || ($w['cnt'] ?? '') === '') continue;
                    $rows[] = ['word' => trim($w['word']), 'cnt' => (int)$w['cnt']];
                }
                $oldRows = $normRows($board['words'] ?? [], ['word', 'cnt']);
                $noteChange('top_words', json_encode($oldRows) !== json_encode($normRows($rows, ['word', 'cnt'])), count($oldRows) > 0,
                    'top_words: ' . count($oldRows) . ' words → ' . count($rows) . ' words');
                self::saveWords($id, $rows);
            }
            // --- Posted date / title / notes ---
            // (No eligibility notice: it is not analytics and is never
            // stored or shown — user reversal, 2026-12-03. A notice
            // key in the input is ignored entirely.)
            $meta = [];
            $metaKeys = [
                'title' => 'board.title', 'description' => 'board.description',
                'period_start' => 'board.posted_date', 'metrics_updated_on' => 'board.metrics_updated_on',
                'custom_text' => 'board.custom_text', 'trend_note_visible' => 'board.trend_note_visible', 'thumbnail_path' => 'board.thumbnail_path',
                'video_path' => 'board.video_path',
            ];
            $metaVals = [];
            if (array_key_exists('title', $input) && trim((string)$input['title']) !== '') $metaVals['title'] = trim((string)$input['title']);
            if (array_key_exists('description', $input)) $metaVals['description'] = trim((string)$input['description']);
            if (array_key_exists('posted_date', $input)) {
                // Posted time rides with the posted date (never
                // fabricated: a date with no time stays date-only).
                $posted = trim((string)$input['posted_date']);
                // A human-typed date ("12/2/2026") is normalised to ISO
                // here so what is stored is always YYYY-MM-DD.
                if ($posted !== '') $posted = parse_human_date($posted) ?? $posted;
                $postedTime = trim((string)($input['posted_time'] ?? ''));
                if ($posted !== '' && $postedTime !== '' && preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $postedTime)) {
                    $posted .= ' ' . $postedTime . ':00';
                }
                $metaVals['period_start'] = $posted !== '' ? $posted : null;
            }
            if (array_key_exists('metrics_updated_on', $input)) {
                $updatedOn = trim((string)$input['metrics_updated_on']);
                if ($updatedOn !== '') $updatedOn = parse_human_date($updatedOn) ?? $updatedOn;
                $metaVals['metrics_updated_on'] = (($input['metrics_updated_mode'] ?? '') === 'realtime' || $updatedOn === '') ? null : $updatedOn;
            }
            if (array_key_exists('custom_text', $input)) $metaVals['custom_text'] = trim((string)$input['custom_text']) !== '' ? trim((string)$input['custom_text']) : null;
            // fix222: 7-days trend note tick/untick (hidden present marker
            // distinguishes unticked checkbox from field not submitted).
            if (array_key_exists('trend_note_visible', $input) || !empty($input['trend_note_visible_present']))
                $metaVals['trend_note_visible'] = !empty($input['trend_note_visible']) ? 1 : 0;
            if (array_key_exists('thumbnail_path', $input)) $metaVals['thumbnail_path'] = (string)$input['thumbnail_path'];
            if (array_key_exists('video_path', $input)) $metaVals['video_path'] = (string)$input['video_path'];
            foreach ($metaVals as $f => $v) {
                $oldV = $board[$f] ?? null;
                $noteChange($metaKeys[$f],
                    (string)($oldV ?? '') !== (string)($v ?? ''),
                    $oldV !== null && $oldV !== '',
                    $metaKeys[$f] . ': ' . $show($oldV) . ' → ' . $show($v));
                $meta[$f] = $v;
            }
            if (array_key_exists('posted_date', $input)) {
                // The period for a video board is its posted day: the
                // end follows the posted date (a stale end made
                // Inspiration read "Aug 15 → Aug 4").
                $meta['period_end'] = $metaVals['period_start'] ?? null;
            }
            if ($meta) {
                $sets = []; $params = [];
                foreach ($meta as $f => $v) { $sets[] = "{$f}=?"; $params[] = $v; }
                $params[] = $id;
                $pdo->prepare('UPDATE analytics_boards SET ' . implode(',', $sets) . ", updated_at=datetime('now') WHERE id=?")->execute($params);
            }
            // fix104: chart labels — store ONLY fields differing
            // from the computed defaults for the submitted points,
            // so untouched graphs keep rescaling on drag/edit and
            // user-corrected labels are never overwritten by a
            // rescale. Clearing a field back to the default (or
            // blank) removes its override.
            if (isset($input['chart_labels']) && is_array($input['chart_labels'])) {
                $tmpBoard = $board;
                // fix275: empty-label points count too (shape/max);
                // defaults skip their labels via firstLastLabels.
                $tmpBoard['series'] = array_values(array_map(
                    fn($pt) => ['label' => trim((string)($pt['label'] ?? '')), 'value' => (float)($pt['value'] ?? 0)],
                    $input['series'] ?? $board['series'] ?? []));
                foreach (self::TREND_KINDS as $tk) {
                    $tmpBoard['trends'][$tk] = array_values(array_map(
                        fn($pt) => ['label' => trim((string)($pt['label'] ?? '')), 'value' => (float)($pt['value'] ?? 0)],
                        $input['trend_' . $tk] ?? $board['trends'][$tk] ?? []));
                }
                $tmpBoard['retention'] = $input['retention'] ?? $board['retention'] ?? [];
                $tmpBoard['engagement']['likes'] = $input['likes_series'] ?? $board['engagement']['likes'] ?? [];
                if (isset($input['metrics']['video_duration_s'])) $tmpBoard['metrics']['video_duration_s'] = $input['metrics']['video_duration_s'];
                $newLabels = [];
                foreach (self::CHART_LABEL_KINDS as $kind) {
                    $sub = $input['chart_labels'][$kind] ?? null;
                    if (!is_array($sub)) continue;
                    $def = self::chartLabelDefaults($tmpBoard, $kind);
                    // Prefilled inputs carry the OLD defaults: a
                    // field equal to either the old or the new
                    // computed default was not user-corrected (a
                    // typed-values/start-date change moves the
                    // defaults under untouched inputs).
                    $defOld = self::chartLabelDefaults($board, $kind);
                    $keep = [];
                    $ySub = array_values((array)($sub['y'] ?? []));
                    $yKeep = [];
                    foreach ($ySub as $yi => $yv) {
                        $yv = mb_substr(trim((string)$yv), 0, 20);
                        $yKeep[] = ($yv !== '' && $yv !== (string)($def['y'][$yi] ?? '') && $yv !== (string)($defOld['y'][$yi] ?? '')) ? $yv : '';
                    }
                    while ($yKeep && end($yKeep) === '') array_pop($yKeep);
                    if (array_filter($yKeep, fn($t) => $t !== '')) $keep['y'] = $yKeep;
                    foreach (['x_start', 'x_end'] as $xf) {
                        $xv = mb_substr(trim((string)($sub[$xf] ?? '')), 0, 30);
                        // fix276: labelled points own the axis — never
                        // store an x override that can go stale.
                        if (($def[$xf] ?? '') === '' && $xv !== '' && $xv !== (string)($defOld[$xf] ?? '')) $keep[$xf] = $xv;
                    }
                    $sd = trim((string)($sub['start_date'] ?? ''));
                    if ($sd !== '' && $sd !== (string)($def['start_date'] ?? '') && strtotime($sd) !== false) $keep['start_date'] = $sd;
                    if ($keep) $newLabels[$kind] = $keep;
                }
                $oldLabels = self::chartLabels($board);
                if (json_encode($oldLabels) !== json_encode($newLabels)) {
                    $noteChange('chart_labels', true, !empty($oldLabels),
                        'chart_labels: ' . count($oldLabels) . ' graphs → ' . count($newLabels) . ' graphs corrected');
                    foreach (array_keys($newLabels + $oldLabels) as $kind) {
                        $pk = $kind === 'views' ? 'series.views'
                            : ($kind === 'retention' ? 'retention'
                            : ($kind === 'likes' ? 'engagement.likes' : 'series.' . $kind));
                        if (($oldSources[$pk] ?? '') === 'temporary') $provMap[$pk] = 'corrected';
                    }
                }
                $pdo->prepare('UPDATE analytics_boards SET chart_labels=? WHERE id=?')
                    ->execute([$newLabels ? json_encode($newLabels) : '', $id]);
            }
            // Touched-but-unchanged: the user reviewed this field in the
            // editor and saved it — a placeholder value that happens to
            // equal the real one (avg 9%, stopped 0:01) is still a
            // correction, not a leftover, so its Draft marker clears.
            $oldSources = $board['field_sources'] ?? [];
            foreach (self::touchedProvenanceKeys($touched) as $k) {
                if (($oldSources[$k] ?? '') === 'temporary' && !isset($provMap[$k])) {
                    $provMap[$k] = 'corrected';
                    $changed[] = $k;
                    $diffs[] = $k . ': confirmed (value unchanged)';
                }
            }
            // fix71: the blanket flip is REMOVED. The old "paste path"
            // block below flipped EVERY submitted Temporary key to
            // 'corrected' — but the editor form submits the FULL board,
            // so one save cleared the Draft pill even when the user had
            // only corrected two fields and never touched the rest.
            // A Temporary marker now clears only when the field's value
            // actually changed (the $noteChange tracking above) or the
            // user typed in that field this session (the touched loop
            // above — a placeholder that happens to equal the real
            // value still counts as reviewed). Merely re-submitting an
            // untouched placeholder no longer clears it.
            if ($changed) {
                // Corrected vs filled: a changed field that had a stored
                // value is a correction of that value, not a fresh fill.
                foreach ($provMap as $k => $s) self::markProvenance($id, $k, $s);
                Audit::log($wsId, $userId, 'board.analysis.update', 'board', $id,
                    'Editor Mode: ' . implode('; ', $diffs) . ' — manual entry (from user\'s own TikTok Studio record; overridden values are corrections, never TikTok-verified)');
            }
            // The period spans posted date -> last views-chart point
            // date; recompute it after every editor save (a posted-date
            // move or a chart edit can change the span).
            self::refreshPeriodEnd($wsId, $id);
            // fix78: a successful Editor Mode save = the user
            // confirming the board as reviewed. Stamp reviewed_at so
            // the board-level Draft pill clears (hasTemporary) while
            // the per-field Temporary markers stay truthful — the
            // user corrected the sections that were wrong and knows
            // the rest is correct. Set on ANY successful save, even
            // one with no value changes (reviewing everything and
            // finding it correct is still a review); a failed save
            // never reaches here (validation returns before commit).
            $pdo->prepare("UPDATE analytics_boards SET reviewed_at=datetime('now'), edit_version=COALESCE(edit_version,0)+1 WHERE id=?")->execute([$id]); // fix275 first-save permanence
            $pdo->commit();
            // Step 3: the analysis changed — back it up.
            Backup::requestBackup();
            return ['ok' => true, 'errors' => [], 'warnings' => $warnings, 'changed' => array_values(array_unique($changed))];
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function updateMetadata(int $wsId, int $userId, int $id, array $fields): bool {
        $allowed = ['title', 'description', 'status', 'period_start', 'period_end'];
        $sets = []; $params = [];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $fields)) { $sets[] = "{$f}=?"; $params[] = $fields[$f] === '' ? null : $fields[$f]; }
        }
        if (!$sets) return false;
        $params[] = $wsId; $params[] = $id;
        $st = Database::pdo()->prepare(
            'UPDATE analytics_boards SET ' . implode(',', $sets) . ", updated_at=datetime('now')
             WHERE workspace_id=? AND id=? AND deleted_at IS NULL");
        $ok = $st->execute($params);
        if ($ok) Audit::log($wsId, $userId, 'board.update', 'board', $id, 'metadata updated');
        // Step 3: metadata changed — back it up.
        if ($ok) Backup::requestBackup();
        return $ok;
    }

    public static function delete(int $wsId, int $userId, int $id): bool {
        $st = Database::pdo()->prepare(
            "UPDATE analytics_boards SET deleted_at=datetime('now') WHERE workspace_id=? AND id=? AND deleted_at IS NULL");
        $ok = $st->execute([$wsId, $id]);
        $deleted = $ok && $st->rowCount() > 0;
        if ($deleted) Audit::log($wsId, $userId, 'board.delete', 'board', $id, 'board deleted');
        // Step 3: a board was deleted — back it up.
        if ($deleted) Backup::requestBackup();
        return $deleted;
    }

    /** Demo dataset — clearly labelled DEMO DATA, never real analytics. */
    public static function seedDemo(int $wsId, int $userId): int {
        $n = 0;
        $demo = [
            ['title' => 'Demo board — Morning routine POV', 'views' => 5000, 'likes' => 300, 'comments' => 45, 'shares' => 120, 'saves' => 89,
             'avg' => 21.0, 'dur' => 26.0, 'followers' => 12, 'play' => 105000, 'full' => 35.0, 'stopped' => '0:07', 'liked' => '0:26',
             'series' => [['label' => '5h', 'value' => 800], ['label' => '10h', 'value' => 1200], ['label' => '15h', 'value' => 950], ['label' => '22h', 'value' => 1300]],
             'aud' => ['gender' => [['label' => 'Male', 'pct' => 54.3], ['label' => 'Female', 'pct' => 45.7]],
                        'age' => [['label' => '18-24', 'pct' => 56.7], ['label' => '25-34', 'pct' => 23.2], ['label' => '35-44', 'pct' => 12.5], ['label' => '45-54', 'pct' => 7.6]],
                        'location' => [['label' => 'Pakistan', 'pct' => 100.0]],
                        'traffic' => [['label' => 'For You', 'pct' => 85.5], ['label' => 'Search', 'pct' => 0.5], ['label' => 'Personal profile', 'pct' => 12.7], ['label' => 'Following', 'pct' => 1.3]],
                        'viewer_type' => [['label' => 'New viewers', 'pct' => 52.8], ['label' => 'Returning viewers', 'pct' => 47.2]]]],
            ['title' => 'Demo board — Dance clip', 'views' => 12400, 'likes' => 980, 'comments' => 61, 'shares' => 210, 'saves' => 140,
             'avg' => 14.0, 'dur' => 18.0, 'followers' => 30, 'play' => 173600, 'full' => 48.0, 'stopped' => '0:09', 'liked' => '0:12',
             'series' => [['label' => '5h', 'value' => 2100], ['label' => '10h', 'value' => 3400], ['label' => '15h', 'value' => 2900], ['label' => '22h', 'value' => 4100]],
             'aud' => ['gender' => [['label' => 'Female', 'pct' => 61.0], ['label' => 'Male', 'pct' => 39.0]],
                        'age' => [['label' => '18-24', 'pct' => 62.0], ['label' => '25-34', 'pct' => 25.0], ['label' => '35-44', 'pct' => 13.0]],
                        'location' => [['label' => 'United Kingdom', 'pct' => 44.7], ['label' => 'United States', 'pct' => 25.5], ['label' => 'Bangladesh', 'pct' => 10.5]],
                        'traffic' => [['label' => 'For You', 'pct' => 93.1], ['label' => 'Search', 'pct' => 0.3], ['label' => 'Sound', 'pct' => 5.7], ['label' => 'Other', 'pct' => 0.9]],
                        'viewer_type' => [['label' => 'New viewers', 'pct' => 60.3], ['label' => 'Returning viewers', 'pct' => 39.7]]]],
            // Full Phase 2 demo — every section filled, so the analysis tabs
            // can be previewed. Still DEMO DATA, never real analytics.
            ['title' => 'Demo board — Full video analysis', 'views' => 1400000, 'likes' => 11000, 'comments' => 66, 'shares' => 1233, 'saves' => 738,
             'avg' => 4.2, 'dur' => 47.97, 'followers' => 707, 'play' => 7587720, 'full' => 0.63, 'avg_watched' => 9.0, 'stopped' => '0:01', 'liked' => '0:00',
             'total_viewers' => 1200000, 'total_viewers_delta' => 1500, 'total_viewers_delta_label' => 'vs 1d ago',
             'period_start' => '2026-08-04',
             'series' => [['label' => 'Aug 4', 'value' => 12100], ['label' => 'Aug 5', 'value' => 24300], ['label' => 'Aug 7', 'value' => 10400], ['label' => 'Aug 10', 'value' => 10200]],
             'aud' => ['gender' => [['label' => 'Male', 'pct' => 37.0], ['label' => 'Female', 'pct' => 61.0], ['label' => 'Other', 'pct' => 2.0]],
                        'age' => [['label' => '18-24', 'pct' => 37.0], ['label' => '25-34', 'pct' => 37.0], ['label' => '35-44', 'pct' => 14.0], ['label' => '45-54', 'pct' => 6.0], ['label' => '55+', 'pct' => 6.0]],
                        'location' => [['label' => 'Egypt', 'pct' => 8.6], ['label' => 'United States', 'pct' => 5.8], ['label' => 'United Kingdom', 'pct' => 5.6], ['label' => 'Indonesia', 'pct' => 5.4], ['label' => 'Nepal', 'pct' => 4.8], ['label' => 'Saudi Arabia', 'pct' => 4.3], ['label' => 'Iraq', 'pct' => 4.2], ['label' => 'Algeria', 'pct' => 3.6], ['label' => 'Sri Lanka', 'pct' => 2.9], ['label' => 'Türkiye', 'pct' => 2.9], ['label' => 'Other', 'pct' => 51.9]],
                        'traffic' => [['label' => 'Search', 'pct' => 95.2], ['label' => 'For You', 'pct' => 4.4], ['label' => 'Other', 'pct' => 0.3], ['label' => 'Personal profile', 'pct' => 0.1], ['label' => 'Sound', 'pct' => 0.0], ['label' => 'Following', 'pct' => 0.0]],
                        'viewer_type' => [['label' => 'New viewers', 'pct' => 83.0], ['label' => 'Returning viewers', 'pct' => 17.0], ['label' => 'Non-followers', 'pct' => 100.0], ['label' => 'Followers', 'pct' => 0.0]]],
             'extra' => ['retention' => [['t' => 0, 'pct' => 100], ['t' => 7, 'pct' => 18], ['t' => 11, 'pct' => 10], ['t' => 27, 'pct' => 2], ['t' => 43, 'pct' => 1], ['t' => 47, 'pct' => 0]],
                         'engagement' => ['likes' => [['t' => 0, 'pct' => 82], ['t' => 9, 'pct' => 0]]],
                         'search' => [['label' => 'romantic videos best romance', 'pct' => 6.6], ['label' => 'Best romantic videos', 'pct' => 1.8], ['label' => 'love', 'pct' => 1.1], ['label' => 'Çok Romantik Aşk Videoları', 'pct' => 1.0], ['label' => 'yêu nhau', 'pct' => 0.7]],
                         // Round 19 — demo trend series use the axis
                         // scale of the tile-tap recording (max 28.68h /
                         // 9s / 0.7% / 3). DEMO DATA: the exact per-day
                         // values are unreadable from the recording and
                         // must be read off real TikTok Studio.
                         'trends' => [
                             'total_play' => [['label' => 'Aug 4', 'value' => 28.68], ['label' => 'Aug 5', 'value' => 24.30], ['label' => 'Aug 6', 'value' => 19.12], ['label' => 'Aug 7', 'value' => 15.40], ['label' => 'Aug 8', 'value' => 12.10], ['label' => 'Aug 9', 'value' => 9.56], ['label' => 'Aug 10', 'value' => 6.20]],
                             'avg_watch' => [['label' => 'Aug 4', 'value' => 9], ['label' => 'Aug 5', 'value' => 7.5], ['label' => 'Aug 6', 'value' => 6], ['label' => 'Aug 7', 'value' => 5], ['label' => 'Aug 8', 'value' => 4.5], ['label' => 'Aug 9', 'value' => 3.5], ['label' => 'Aug 10', 'value' => 3]],
                             'watched_full' => [['label' => 'Aug 4', 'value' => 0.7], ['label' => 'Aug 5', 'value' => 0.6], ['label' => 'Aug 6', 'value' => 0.5], ['label' => 'Aug 7', 'value' => 0.4], ['label' => 'Aug 8', 'value' => 0.3], ['label' => 'Aug 9', 'value' => 0.2], ['label' => 'Aug 10', 'value' => 0.1]],
                             'new_followers' => [['label' => 'Aug 4', 'value' => 3], ['label' => 'Aug 5', 'value' => 2], ['label' => 'Aug 6', 'value' => 2], ['label' => 'Aug 7', 'value' => 1], ['label' => 'Aug 8', 'value' => 1], ['label' => 'Aug 9', 'value' => 1], ['label' => 'Aug 10', 'value' => 0]],
                         ],
                         // Round 19 — demo Inspiration rows from the
                         // real TikTok recording (ranks 1–4 as seen).
                         'inspiration' => [
                             ['title' => 'First time flipping a pancake… rate my flip out of 10:', 'author' => 'Lenny', 'likes' => 6900000],
                             ['title' => 'Did that silver car just drive into a learner sitting at a red light? …', 'author' => 'UB1UB2', 'likes' => 145000],
                             ['title' => 'Such an incredible lady! Her Husband made it clear that he st…', 'author' => 'Psychic Medium Dean', 'likes' => 170000],
                             ['title' => 'Plastic Amie', 'author' => 'Plastic Amie', 'likes' => 306200],
                         ],
                         'children' => [['parent' => 'United States', 'label' => 'Austin', 'pct' => 8.0], ['parent' => 'United States', 'label' => 'Sauk Rapids', 'pct' => 5.0], ['parent' => 'United States', 'label' => 'Atlanta', 'pct' => 2.3], ['parent' => 'United States', 'label' => 'Cleveland', 'pct' => 2.3], ['parent' => 'United States', 'label' => 'New York', 'pct' => 1.4], ['parent' => 'United States', 'label' => 'Other', 'pct' => 81.0]]]],
        ];
        foreach ($demo as $d) {
            $createdId = self::create($wsId, $userId, [
                'title' => $d['title'], 'description' => 'Sample demo board.',
                'source_type' => 'demo', 'status' => 'published',
                'period_start' => $d['period_start'] ?? null, 'period_end' => $d['period_start'] ?? null,
            ], [
                'views' => $d['views'], 'likes' => $d['likes'], 'comments' => $d['comments'],
                'shares' => $d['shares'], 'saves' => $d['saves'], 'avg_watch_time_s' => $d['avg'],
                'video_duration_s' => $d['dur'], 'new_followers' => $d['followers'],
                'total_play_time_s' => $d['play'], 'watched_full_pct' => $d['full'],
                'avg_watched_pct' => $d['avg_watched'] ?? null,
                'most_stopped_at' => $d['stopped'], 'most_liked_at' => $d['liked'],
                'total_viewers' => $d['total_viewers'] ?? null,
                'total_viewers_delta' => $d['total_viewers_delta'] ?? null,
                'total_viewers_delta_label' => $d['total_viewers_delta_label'] ?? null,
            ], $d['series'], $d['aud'], [], $d['extra'] ?? []);
            // Round 19: the 1.4M loop-test video is 576x1024 portrait
            // (proven by the yt-dlp download of ZN8xMtU87) — its
            // players render 9:16, exactly as before this change.
            if (($d['views'] ?? null) === 1400000) {
                Database::pdo()->prepare('UPDATE analytics_boards SET video_width=576, video_height=1024 WHERE id=?')
                    ->execute([$createdId]);
            }
            $n++;
        }
        return $n;
    }
}
