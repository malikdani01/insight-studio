<?php
declare(strict_types=1);
// TikTok link fetch via Apify — PLACEHOLDER / UNTESTED without credentials.
// Only public fields are ever mapped (title, thumbnail, duration, posted
// date, author, views, likes, comments, shares, saves). Retention,
// traffic sources, gender/age/locations and likes-timing are NOT
// provided by a public link fetch and are never invented here.
// No official TikTok API endpoint is used or claimed: see docs/api-integration.md.
final class ApifyClient {
    public static function configured(): bool {
        return APIFY_API_KEY !== '' && APIFY_ACTOR_ID !== '';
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
        $run = self::api('POST', '/v2/acts/' . rawurlencode(APIFY_ACTOR_ID) . '/runs', [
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
            'thumbnail_url' => $item['videoMeta']['coverUrl'] ?? $item['covers']['default'] ?? '',
            'duration_s' => isset($item['videoMeta']['duration']) ? (float)$item['videoMeta']['duration'] : null,
            'posted_at' => isset($item['createTime']) ? gmdate('Y-m-d', (int)$item['createTime']) : null,
            'views' => isset($item['playCount']) ? (int)$item['playCount'] : null,
            'likes' => isset($item['diggCount']) ? (int)$item['diggCount'] : null,
            'comments' => isset($item['commentCount']) ? (int)$item['commentCount'] : null,
            'shares' => isset($item['shareCount']) ? (int)$item['shareCount'] : null,
            'saves' => isset($item['collectCount']) ? (int)$item['collectCount'] : null,
        ]];
    }

    private static function api(string $method, string $path, ?array $body = null): array {
        $ch = curl_init('https://api.apify.com' . $path . '?token=' . rawurlencode(APIFY_API_KEY));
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
