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
        return ['ok' => true, 'data' => [
            'title' => $item['text'] ?? $item['desc'] ?? '',
            'author' => $item['authorMeta']['name'] ?? $item['author']['uniqueId'] ?? '',
            'video_url' => $url,
            // Cover image: the board hero renders this instead of the grey
            // placeholder (stored locally by the fetch route — never
            // hotlinked, and never invented when the actor gives none).
            'thumbnail_url' => $item['videoMeta']['coverUrl'] ?? $item['covers']['default'] ?? $item['coverUrl'] ?? $item['video']['cover'] ?? '',
            'duration_s' => isset($item['videoMeta']['duration']) ? (float)$item['videoMeta']['duration'] : null,
            // createTime is a UTC epoch: keep the TIME, converted to the
            // app timezone (APP_TZ), so the board shows "Posted on
            // Dec 3, 2026, 7:49 AM" like the reference — not date-only.
            'posted_at' => isset($item['createTime']) ? date('Y-m-d H:i:s', (int)$item['createTime']) : null,
            'views' => isset($item['playCount']) ? (int)$item['playCount'] : null,
            'likes' => isset($item['diggCount']) ? (int)$item['diggCount'] : null,
            'comments' => isset($item['commentCount']) ? (int)$item['commentCount'] : null,
            'shares' => isset($item['shareCount']) ? (int)$item['shareCount'] : null,
            'saves' => isset($item['collectCount']) ? (int)$item['collectCount'] : null,
        ]];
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
