<?php
declare(strict_types=1);
// TikTok link fetch via Apify — PLACEHOLDER / UNTESTED without credentials.
// Only public fields are ever mapped (title, thumbnail, duration, posted
// date, author, views, likes, comments, shares, saves). Retention,
// traffic sources, gender/age/locations and likes-timing are NOT
// provided by a public link fetch and are never invented here.
// No official TikTok API endpoint is used or claimed: see docs/api-integration.md.
final class ApifyClient {
    public const DEFAULT_ACTOR_ID = 'socialscrapers/tiktok-scraper';

    /**
     * Resolution order: Admin Panel form (settings table) first, then env
     * vars, then the default actor. The $env* parameters exist so tests
     * can exercise the fallback without touching the real environment.
     */
    public static function apiKey(?string $envKey = null): string {
        $db = Settings::get('apify_api_key');
        if ($db !== '') return $db;
        return $envKey ?? APIFY_API_KEY;
    }

    public static function actorId(?string $envActor = null): string {
        $db = Settings::get('apify_actor_id');
        if ($db !== '') return $db;
        $env = $envActor ?? APIFY_ACTOR_ID;
        return $env !== '' ? $env : self::DEFAULT_ACTOR_ID;
    }

    /** Where the effective key comes from: 'database' | 'env' | 'none'. */
    public static function apiKeySource(): string {
        if (Settings::get('apify_api_key') !== '') return 'database';
        if (APIFY_API_KEY !== '') return 'env';
        return 'none';
    }

    /** Where the effective actor comes from: 'database' | 'env' | 'default'. */
    public static function actorSource(): string {
        if (Settings::get('apify_actor_id') !== '') return 'database';
        if (APIFY_ACTOR_ID !== '') return 'env';
        return 'default';
    }

    /** The only form in which a saved key is ever displayed: last 4 chars. */
    public static function maskedKey(): string {
        $k = self::apiKey();
        if ($k === '') return '';
        return '••••' . substr($k, -4);
    }

    public static function configured(): bool {
        return self::apiKey() !== '' && self::actorId() !== '';
    }

    /** @return array{ok:bool,error?:string,data?:array} */
    public static function fetchVideo(string $url): array {
        if (!self::configured()) {
            return ['ok' => false, 'error' => 'not_configured'];
        }
        if (!filter_var($url, FILTER_VALIDATE_URL)
            || !preg_match('#tiktok\.com/#i', $url)) {
            return ['ok' => false, 'error' => 'invalid_url'];
        }
        $run = self::api('POST', '/v2/acts/' . rawurlencode(self::actorId()) . '/runs', [
            'videoUrls' => [$url],
        ]);
        if (!$run['ok']) return $run;
        $runId = $run['data']['data']['id'] ?? null;
        $datasetId = $run['data']['data']['defaultDatasetId'] ?? null;
        if (!$runId || !$datasetId) return ['ok' => false, 'error' => 'apify_unexpected_response'];
        // Poll for completion (max ~60s).
        for ($i = 0; $i < 20; $i++) {
            sleep(3);
            $st = self::api('GET', '/v2/actor-runs/' . rawurlencode($runId));
            if (!$st['ok']) return $st;
            if (($st['data']['data']['status'] ?? '') === 'SUCCEEDED') break;
            if (in_array($st['data']['data']['status'] ?? '', ['FAILED', 'ABORTED', 'TIMED-OUT'], true)) {
                return ['ok' => false, 'error' => 'apify_run_failed'];
            }
        }
        $items = self::api('GET', '/v2/datasets/' . rawurlencode($datasetId) . '/items');
        if (!$items['ok']) return $items;
        $item = $items['data'][0] ?? null;
        if (!$item) return ['ok' => false, 'error' => 'apify_no_data'];
        $mapped = self::mapItem($item, $url);
        // When the actor returns no playable URL, say why in the server
        // log (field names + present/empty/absent only — never values,
        // never the key) so a missing preview can be diagnosed without
        // guessing; the review screen keeps the thumbnail fallback.
        if (($mapped['video_preview_url'] ?? '') === '') {
            error_log('Insight Studio fetch: no playable video URL in Apify item for ' . $url
                . ' (item keys: ' . implode(',', array_keys($item)) . '; preview fields: ' . self::previewFieldReport($item) . ')');
        } else {
            // Log WHICH field supplied the preview — host + first path
            // segment only, never the full URL or query tokens (those
            // are expiring CDN credentials). A player that later fails
            // to load can be traced to the field instead of guessed at.
            $pu = $mapped['video_preview_url'];
            $phost = parse_url($pu, PHP_URL_HOST) ?: '';
            $ppath = parse_url($pu, PHP_URL_PATH) ?: '';
            $pfirst = explode('/', trim($ppath, '/'))[0] ?? '';
            error_log('Insight Studio fetch: playable preview from ' . self::previewFieldUsed($item)
                . ' host=' . $phost . ' path=/' . $pfirst . '/... for ' . $url);
        }
        return ['ok' => true, 'data' => $mapped];
    }

    /**
     * First usable URL out of a string / list / {urlList:[...]} value.
     * Skips empty strings and non-URLs instead of returning them, so an
     * empty early field never blocks a real later one.
     */
    private static function firstUrl(mixed $v): string {
        if (is_string($v)) {
            $v = trim($v);
            return str_starts_with($v, 'http://') || str_starts_with($v, 'https://') ? $v : '';
        }
        if (is_array($v)) {
            if (isset($v['urlList']) && is_array($v['urlList'])) return self::firstUrl($v['urlList']);
            foreach ($v as $el) {
                $u = self::firstUrl($el);
                if ($u !== '') return $u;
            }
        }
        return '';
    }

    /**
     * The preview fields, in preference order (direct play first, low
     * quality last), labelled for the server log. previewUrl() and
     * previewFieldUsed() share this list so the logged field is always
     * the one that actually supplied the URL.
     */
    private static function previewCandidates(array $item): array {
        $video = is_array($item['video'] ?? null) ? $item['video'] : [];
        $videoMeta = is_array($item['videoMeta'] ?? null) ? $item['videoMeta'] : [];
        return [
            'video.playAddr' => $video['playAddr'] ?? null,
            'videoMeta.playAddr' => $videoMeta['playAddr'] ?? null,
            'video.downloadAddr' => $video['downloadAddr'] ?? null,
            'videoMeta.downloadAddr' => $videoMeta['downloadAddr'] ?? null,
            'video.playUrl' => $video['playUrl'] ?? null,
            'videoMeta.playUrl' => $videoMeta['playUrl'] ?? null,
            'videoUrl' => $item['videoUrl'] ?? null,
            'playAddr' => $item['playAddr'] ?? null,
            'downloadAddr' => $item['downloadAddr'] ?? null,
            'playUrl' => $item['playUrl'] ?? null,
            'mediaUrls' => $item['mediaUrls'] ?? null,
            'video.playAddrLow' => $video['playAddrLow'] ?? null,
            'videoMeta.playAddrLow' => $videoMeta['playAddrLow'] ?? null,
            'video(string)' => is_string($item['video'] ?? null) ? $item['video'] : null,
        ];
    }

    /**
     * The playable video URL for an actor item. Tries every field name
     * the actor is known to return, nested under video / videoMeta and
     * at the top level, in preference order (direct play first, low
     * quality last). Returns '' when the actor genuinely gives none —
     * the review screen then says so honestly instead of guessing.
     */
    public static function previewUrl(array $item): string {
        foreach (self::previewCandidates($item) as $c) {
            $u = self::firstUrl($c);
            if ($u !== '') return $u;
        }
        return '';
    }

    /**
     * Every URL inside a candidate value — a string, a list, or
     * {urlList:[...]}. firstUrl() takes only the first; the download
     * wants all of them (a mediaUrls list may hold several mirrors).
     */
    private static function allUrls(mixed $v): array {
        $out = [];
        if (is_string($v)) {
            $v = trim($v);
            if (str_starts_with($v, 'http://') || str_starts_with($v, 'https://')) $out[] = $v;
        } elseif (is_array($v)) {
            if (isset($v['urlList']) && is_array($v['urlList'])) {
                foreach ($v['urlList'] as $el) array_push($out, ...self::allUrls($el));
            } else {
                foreach ($v as $el) array_push($out, ...self::allUrls($el));
            }
        }
        return $out;
    }

    /**
     * Every preview URL the actor returned, in preference order
     * (duplicates removed). The fetch route tries them one by one for
     * the server-side download — the first candidate may be expired or
     * blocked while a later one still downloads.
     */
    public static function previewUrls(array $item): array {
        $out = [];
        foreach (self::previewCandidates($item) as $c) {
            foreach (self::allUrls($c) as $u) {
                if (!in_array($u, $out, true)) $out[] = $u;
            }
        }
        return $out;
    }

    /**
     * Which preview field supplied the URL ('' when none did). Logged
     * by fetchVideo so a broken player can be traced to the field
     * instead of guessed at.
     */
    public static function previewFieldUsed(array $item): string {
        foreach (self::previewCandidates($item) as $label => $c) {
            if (self::firstUrl($c) !== '') return $label;
        }
        return '';
    }

    /**
     * Keys-only report of which preview fields were present / empty /
     * absent in an actor item. Used by the server log when no preview
     * URL was found — never contains a value or a URL.
     */
    public static function previewFieldReport(array $item): string {
        $video = is_array($item['video'] ?? null) ? $item['video'] : [];
        $videoMeta = is_array($item['videoMeta'] ?? null) ? $item['videoMeta'] : [];
        $fields = [
            'video.playAddr' => $video['playAddr'] ?? null,
            'videoMeta.playAddr' => $videoMeta['playAddr'] ?? null,
            'video.downloadAddr' => $video['downloadAddr'] ?? null,
            'videoMeta.downloadAddr' => $videoMeta['downloadAddr'] ?? null,
            'video.playUrl' => $video['playUrl'] ?? null,
            'videoMeta.playUrl' => $videoMeta['playUrl'] ?? null,
            'videoUrl' => $item['videoUrl'] ?? null,
            'playAddr' => $item['playAddr'] ?? null,
            'downloadAddr' => $item['downloadAddr'] ?? null,
            'mediaUrls' => $item['mediaUrls'] ?? null,
            'video.playAddrLow' => $video['playAddrLow'] ?? null,
            'video(string)' => is_string($item['video'] ?? null) ? $item['video'] : null,
        ];
        $parts = [];
        foreach ($fields as $name => $v) {
            if ($v === null) $parts[] = $name . ':absent';
            elseif (self::firstUrl($v) !== '') $parts[] = $name . ':present';
            else $parts[] = $name . ':empty';
        }
        return implode(' ', $parts);
    }

    /**
     * Map one Apify actor item to our public-fields shape. Pure function
     * (unit-tested with fixtures) because the actor's response shape
     * varies: author lives under authorMeta.name / author.uniqueId /
     * authorMeta.nickName depending on the actor version, duration under
     * videoMeta.duration or video.duration, the cover under
     * videoMeta.coverUrl / covers.default / video.cover / top-level
     * cover, and the playable video under video.playAddr /
     * videoMeta.playAddr / video.downloadAddr / video.playUrl /
     * top-level videoUrl / mediaUrls / video-as-string (an expiring CDN
     * link — shown on the review screen only, never stored as the
     * board's video). Anything the actor does not give stays null/'' —
     * never invented. Empty / non-URL values never block later fields.
     */
    public static function mapItem(array $item, string $url): array {
        $authorMeta = is_array($item['authorMeta'] ?? null) ? $item['authorMeta'] : [];
        $author = is_array($item['author'] ?? null) ? $item['author'] : [];
        $authorName = $authorMeta['name'] ?? $author['uniqueId'] ?? $authorMeta['nickName']
            ?? $authorMeta['uniqueId'] ?? $author['nickname'] ?? '';
        if (!is_string($authorName)) $authorName = '';
        $videoMeta = is_array($item['videoMeta'] ?? null) ? $item['videoMeta'] : [];
        $video = is_array($item['video'] ?? null) ? $item['video'] : [];
        $covers = is_array($item['covers'] ?? null) ? $item['covers'] : [];
        $duration = null;
        foreach ([$videoMeta['duration'] ?? null, $video['duration'] ?? null, $item['duration'] ?? null] as $c) {
            if (is_numeric($c)) { $duration = $c; break; }
        }
        // The actor sometimes reports the duration twice — once rounded
        // to whole seconds (videoMeta.duration = 47) and once exact
        // (47.97). A fractional candidate is the exact value: prefer
        // it, so the hero badge shows "47.97s" like the reference.
        foreach ([$videoMeta['duration'] ?? null, $video['duration'] ?? null, $item['duration'] ?? null] as $c) {
            if (is_numeric($c) && fmod((float)$c, 1.0) != 0.0) { $duration = $c; break; }
        }
        $thumb = '';
        foreach ([$videoMeta['coverUrl'] ?? null, $covers['default'] ?? null, $item['coverUrl'] ?? null,
            $video['cover'] ?? null, $videoMeta['cover'] ?? null, $video['originCover'] ?? null,
            $video['dynamicCover'] ?? null, $item['cover'] ?? null] as $c) {
            // Same rule as the preview: an empty early field must not
            // block a real later one.
            $thumb = self::firstUrl($c);
            if ($thumb !== '') break;
        }
        // Playable preview: every field name the actor is known to
        // return (see previewUrl) — nested under video / videoMeta and
        // at the top level, strings, lists and {urlList:[...]} alike.
        $preview = self::previewUrl($item);
        return [
            'title' => $item['text'] ?? $item['desc'] ?? '',
            'author' => trim($authorName),
            'video_url' => $url,
            // Cover image: the board hero renders this instead of the grey
            // placeholder (stored locally by the fetch route — never
            // hotlinked, and never invented when the actor gives none).
            'thumbnail_url' => $thumb,
            // Playable preview for the post-fetch review screen only.
            // Expiring CDN link — never persisted on the board.
            'video_preview_url' => $preview,
            // Every candidate URL, in preference order — the fetch route
            // downloads them one by one until one stores as a real
            // video (the first may be expired while a later one works).
            'video_preview_urls' => self::previewUrls($item),
            // Which actor field supplied it — logged by fetchVideo and
            // carried through the review so a broken player is traceable.
            'video_preview_field' => self::previewFieldUsed($item),
            'duration_s' => isset($duration) && is_numeric($duration) ? (float)$duration : null,
            // createTime is a UTC epoch: keep the TIME, converted to the
            // app timezone (APP_TZ), so the board shows "Posted on
            // Dec 3, 2026, 7:49 AM" like the reference — not date-only.
            'posted_at' => isset($item['createTime']) ? date('Y-m-d H:i:s', (int)$item['createTime']) : null,
            'views' => isset($item['playCount']) ? (int)$item['playCount'] : null,
            'likes' => isset($item['diggCount']) ? (int)$item['diggCount'] : null,
            'comments' => isset($item['commentCount']) ? (int)$item['commentCount'] : null,
            'shares' => isset($item['shareCount']) ? (int)$item['shareCount'] : null,
            'saves' => isset($item['collectCount']) ? (int)$item['collectCount'] : null,
        ];
    }

    private static function api(string $method, string $path, ?array $body = null): array {
        $ch = curl_init('https://api.apify.com' . $path . '?token=' . rawurlencode(self::apiKey()));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        ]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false || $code >= 400) {
            return ['ok' => false, 'error' => 'apify_http_' . $code . ($err ? ': ' . $err : '')];
        }
        $data = json_decode((string)$raw, true);
        return ['ok' => true, 'data' => $data];
    }
}
