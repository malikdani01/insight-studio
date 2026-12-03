<?php
declare(strict_types=1);
// Server-side video download: the playable preview for a fetched TikTok
// link is DOWNLOADED into our own storage (like the friend's site)
// instead of hotlinking TikTok's expiring CDN URL. Hotlinking kept
// failing in the live player ("Unable to play media.") while the same
// URL played on the friend's site — a downloaded copy served
// same-origin always plays. Returns the stored path or null on ANY
// failure (bad URL, HTTP error, too big, not a video) — the caller
// then falls back to the thumbnail still + the honest note, never a
// dead player. The URL itself is never logged (expiring CDN
// credentials); failures log only the HTTP code / size / reason.
final class MediaDownload {
    public const MAX_BYTES = 25 * 1024 * 1024; // 25 MB — a 48s TikTok clip is a few MB.

    /**
     * Download a remote video file into storage/uploads/ (or $dir for
     * tests) as video_<boardId>_<hex>.<ext>. Validates the bytes are
     * really a video before keeping them: MP4/MOV carries 'ftyp' at
     * offset 4, WebM starts with the EBML header — an error page or an
     * image served under a video name is rejected.
     *
     * TikTok's CDN refused the Render server outright (live: HTTP 403,
     * size 524) with the first header set — so a failure is NOT the
     * end: the same URL is retried with header variants before giving
     * up (no Referer, then a Range request, then a mobile UA). Each
     * variant logs host + HTTP code only, never the URL. The first
     * variant that stores a real video wins.
     */
    public static function downloadVideo(string $url, int $boardId, ?string $dir = null, int $maxBytes = self::MAX_BYTES): ?string {
        if (!filter_var($url, FILTER_VALIDATE_URL)
            || (!preg_match('#^https?://#i', $url) && !str_starts_with($url, 'file://'))) {
            return null;
        }
        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        // Prove the URL is sent EXACTLY as the actor returned it (no
        // query-param stripping, no re-encoding): log the query-param
        // NAMES once, never the values (expiring CDN credentials).
        // curl_init($url) below passes the URL through untouched; this
        // line is the audit trail for it.
        if ($scheme === 'http' || $scheme === 'https') {
            parse_str((string)(parse_url($url, PHP_URL_QUERY) ?? ''), $qp);
            error_log('Insight Studio video download for board ' . $boardId . ': host '
                . (string)(parse_url($url, PHP_URL_HOST) ?? '?') . ', query params ['
                . implode(',', array_keys($qp)) . '] — URL sent exactly as returned by the actor.');
        }
        // file:// fixtures (tests) have no headers to vary — one
        // attempt, exactly as before.
        if ($scheme === 'file') {
            return self::attemptDownload($url, $boardId, $dir, $maxBytes, 1, self::variantHeaders(1));
        }
        $variants = [1, 2, 3, 4];
        foreach ($variants as $v) {
            $stored = self::attemptDownload($url, $boardId, $dir, $maxBytes, $v, self::variantHeaders($v));
            if ($stored !== null) {
                if ($v > 1) {
                    $host = (string)(parse_url($url, PHP_URL_HOST) ?? '?');
                    error_log('Insight Studio video download succeeded for board ' . $boardId
                        . ' on header variant ' . $v . ' (host ' . $host . ').');
                }
                return $stored;
            }
        }
        return null;
    }

    /**
     * One header set per variant. V1 is the original set (browser UA +
     * TikTok Referer); V2 drops the Referer (some CDN edges 403 a
     * foreign Referer); V3 adds a Range request + full browser Accept
     * headers; V4 pretends to be an iPhone (a different client class
     * entirely — some edges treat mobile and desktop differently).
     */
    private static function variantHeaders(int $variant): array {
        $chromeUa = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';
        $iphoneUa = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';
        return match ($variant) {
            2 => [
                'User-Agent: ' . $chromeUa,
                'Accept: video/*,*/*;q=0.8',
            ],
            3 => [
                'User-Agent: ' . $chromeUa,
                'Accept: */*',
                'Accept-Language: en-US,en;q=0.9',
                'Range: bytes=0-',
                'Referer: https://www.tiktok.com/',
            ],
            4 => [
                'User-Agent: ' . $iphoneUa,
                'Accept: video/*,*/*;q=0.8',
                'Referer: https://www.tiktok.com/',
            ],
            default => [
                'User-Agent: ' . $chromeUa,
                'Accept: video/*,*/*;q=0.8',
                'Referer: https://www.tiktok.com/',
            ],
        };
    }

    /**
     * One download attempt with one header set. Returns the stored path
     * or null on ANY failure (bad URL, HTTP error, too big, not a
     * video) — the caller then tries the next variant or falls back to
     * the thumbnail still + the honest note, never a dead player. The
     * URL itself is never logged (expiring CDN credentials); failures
     * log only the variant, host, HTTP code and size.
     */
    private static function attemptDownload(string $url, int $boardId, ?string $dir, int $maxBytes, int $variant, array $headers): ?string {
        $dir = $dir ?? (APP_ROOT . '/storage/uploads');
        if (!is_dir($dir)) return null;
        $tmp = tempnam(sys_get_temp_dir(), 'isvid');
        if ($tmp === false) return null;
        $fp = fopen($tmp, 'wb');
        if ($fp === false) { @unlink($tmp); return null; }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FILE => $fp,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_NOPROGRESS => false,
            // Abort the transfer as soon as it passes the cap instead
            // of buffering a huge file into memory first.
            CURLOPT_PROGRESSFUNCTION => function ($ch, $dlTotal, $dlNow) use ($maxBytes) {
                return $dlNow > $maxBytes ? 1 : 0;
            },
            CURLOPT_HTTPHEADER => $headers,
        ]);
        $ok = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $ctype = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $cerr = curl_error($ch);
        curl_close($ch);
        fclose($fp);
        $size = filesize($tmp);
        // file:// URLs (the tests' fixture server) report code 0, not
        // 200 — accept 0 only for that scheme, never for http(s).
        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        $httpOk = $scheme === 'file' ? ($code === 0) : ($code === 200);
        if ($ok === false || !$httpOk || $size === false || $size < 1024 || $size > $maxBytes) {
            // Host + HTTP code + variant only, never the URL (expiring
            // CDN credentials) — enough to tell "the CDN refused us"
            // from "the link was dead" in the Render log.
            $host = (string)(parse_url($url, PHP_URL_HOST) ?? '?');
            error_log('Insight Studio video download failed for board ' . $boardId . ' (variant ' . $variant . '): host ' . $host . ' HTTP ' . $code
                . ' size ' . ($size === false ? '?' : (string)$size) . ($cerr !== '' ? ' (' . $cerr . ')' : ''));
            @unlink($tmp);
            return null;
        }
        $head = (string)file_get_contents($tmp, false, null, 0, 12);
        $ext = null;
        if (strlen($head) >= 8 && substr($head, 4, 4) === 'ftyp') $ext = 'mp4';
        elseif (strlen($head) >= 4 && substr($head, 0, 4) === "\x1A\x45\xDF\xA3") $ext = 'webm';
        if ($ext === null) {
            $host = (string)(parse_url($url, PHP_URL_HOST) ?? '?');
            error_log('Insight Studio video download failed for board ' . $boardId . ' (variant ' . $variant . ')'
                . ': host ' . $host . ' response is not a video file (content-type ' . ($ctype !== '' ? $ctype : '?') . ').');
            @unlink($tmp);
            return null;
        }
        $name = 'video_' . $boardId . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $dest = rtrim($dir, '/') . '/' . $name;
        if (!rename($tmp, $dest)) { @unlink($tmp); return null; }
        // The DB holds the relative workspace path for the default dir;
        // a custom dir (tests) gets the path as given.
        if ($dir === (APP_ROOT . '/storage/uploads')) return 'storage/uploads/' . $name;
        return $dest;
    }
}
