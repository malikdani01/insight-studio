<?php
declare(strict_types=1);
// Hero-thumbnail storage (fetch route + tests).
//
// Round 22 (2026-12-04) — the hero thumbnail must be the video's TRUE
// first frame (t=0), NOT the actor's cover. Loop test 21 proved the
// stored thumbnail was the WRONG frame by direct visual comparison:
// the fetch-preview first frame and both paused players at 00:00 all
// show the same tight close-up of the couple (no caption, "FOX"
// watermark top-right), while the stored thumb_0_*.png showed a
// DIFFERENT, later frame — wider framing with the large caption "YOU
// ARE WATER, I CAN'T HOLD YOU," (the ~1-second captioned frame).
// Root cause: the thumbnail was downloaded from the Apify actor's
// cover URL (ApifyClient::coverUrl picks TikTok's chosen cover first),
// and for this video TikTok's chosen cover IS that ~1s captioned
// frame — it is not t=0. The fix: when the fetch downloads the video
// itself (the yt-dlp route), extract the first frame from the video
// with ffmpeg (-ss 0) and store THAT as the thumbnail; the actor
// cover is only the fallback when no video was downloaded or the
// extraction fails. Never throws; every failure degrades to the
// fallback, never to an error. Only hosts are ever logged, never URLs.
final class ThumbnailStore {
    /** Stored-video path shape, same as VideoDims::probePath. */
    private const VIDEO_RE = '#^storage/uploads/[A-Za-z0-9._-]+\.(mp4|webm|mov)$#i';

    /**
     * Small grid variant: 240px wide, always JPEG quality 70.
     * The profile grid displays covers at ~120px wide, but the stored
     * covers are up to 800px (JPEG q80) or full-size PNGs (live: the
     * worst grid tile was a 1080x1454 PNG at 1.13 MB; the 25-tile grid
     * totalled 4.19 MB). On the user's ~16-20 KB/s phone link that is
     * 4+ minutes of thumbnails and Chrome gives up on some tiles,
     * leaving broken-image icons. The grid + Content tab therefore
     * serve the small variant (~10-25 KB each, grid total ~600 KB);
     * the FULL cover stays untouched on disk and keeps serving the
     * board hero + any full-size use.
     */
    public const SMALL_WIDTH = 240;
    public const SMALL_QUALITY = 70;

    /**
     * fix246: board hero + Retention/Likes poster variant: 480px wide
     * JPEG quality 72. Hero displays ~80 CSS px, poster ~180 CSS px,
     * lekin pehle dono FULL cover serve karte thay (800px tak, PNG
     * 1 MB tak) - user ki slow phone link par thumbnail/poster load
     * hi nahi hota tha, broken alt dikhta tha. 480px variant aam tor
     * par 25-50 KB hai: instant paint, phone par sharp bhi.
     */
    public const MEDIUM_WIDTH = 480;
    public const MEDIUM_QUALITY = 72;

    /**
     * Derive the small-variant relative path for a stored cover
     * (storage/uploads/<base>.<ext> -> storage/uploads/<base>_s.jpg),
     * or '' when the input is not a stored cover. A path that is
     * already a small variant maps to itself.
     */
    public static function smallVariantPath(string $relPath): string {
        return self::variantPath($relPath, '_s');
    }

    /** fix246: medium (board hero/poster) variant path, same rules. */
    public static function mediumVariantPath(string $relPath): string {
        return self::variantPath($relPath, '_m');
    }

    private static function variantPath(string $relPath, string $suffix): string {
        if (!preg_match('#^storage/uploads/([A-Za-z0-9._-]+)\.(jpg|jpeg|png|webp|gif)$#i', $relPath, $m)) return '';
        $base = $m[1];
        // Already a variant (_s/_m): derive from the full-cover base so
        // small<->medium never stack suffixes (base_s_m.jpg kabhi nahi).
        $lower = strtolower($base);
        if (str_ends_with($lower, '_s') || str_ends_with($lower, '_m')) $base = substr($base, 0, -2);
        return 'storage/uploads/' . $base . $suffix . '.jpg';
    }

    /**
     * Public URL for a cover's small variant, or '' when the variant
     * file is not on disk (yet) or is not a valid image. Callers fall
     * back to the full cover, never to a broken <img>.
     */
    public static function smallVariantSrc(string $relPath): string {
        return self::variantSrc(self::smallVariantPath($relPath));
    }

    /** fix246: medium variant URL or '' when not on disk yet. */
    public static function mediumVariantSrc(string $relPath): string {
        return self::variantSrc(self::mediumVariantPath($relPath));
    }

    private static function variantSrc(string $variant): string {
        if ($variant === '') return '';
        $full = APP_ROOT . '/' . $variant;
        if (!is_file($full) || filesize($full) === 0) return '';
        if (@getimagesize($full) === false) return '';
        return '/' . $variant;
    }

    /**
     * Create the small variant for a stored cover (or return the one
     * already on disk — never re-encodes an existing valid variant,
     * so the boot backfill is idempotent). Reads the FULL file,
     * downscales to 240px wide (keeps aspect), flattens transparency
     * onto black (grid tiles are dark, #111), encodes JPEG quality
     * 70. GIFs are skipped (animation lives in the full file; grid
     * tiles are static anyway). Never throws; returns the variant
     * relative path, or null when GD is missing, the source is
     * unreadable, or the encode fails — the caller keeps serving the
     * full cover in that case.
     */
    public static function makeSmallVariant(string $relPath): ?string {
        return self::makeVariant($relPath, '_s', self::SMALL_WIDTH, self::SMALL_QUALITY);
    }

    /** fix246: create the 480px board hero/poster variant. */
    public static function makeMediumVariant(string $relPath): ?string {
        return self::makeVariant($relPath, '_m', self::MEDIUM_WIDTH, self::MEDIUM_QUALITY);
    }

    private static function makeVariant(string $relPath, string $suffix, int $width, int $quality): ?string {
        if (!preg_match('#^storage/uploads/[A-Za-z0-9._-]+\.(jpg|jpeg|png|webp)$#i', $relPath)) return null;
        if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) return null;
        $variant = self::variantPath($relPath, $suffix);
        if ($variant === '') return null;
        $variantFull = APP_ROOT . '/' . $variant;
        if (is_file($variantFull) && filesize($variantFull) > 0 && @getimagesize($variantFull) !== false) return $variant;
        $full = APP_ROOT . '/' . $relPath;
        if (!is_file($full) || filesize($full) === 0) return null;
        try {
            $img = @imagecreatefromstring((string)file_get_contents($full));
            if ($img === false) return null;
            $w = imagesx($img); $h = imagesy($img);
            if ($w <= 0 || $h <= 0) { imagedestroy($img); return null; }
            $nw = min($w, $width);
            $nh = max(1, (int)round($h * $nw / $w));
            $dst = imagecreatetruecolor($nw, $nh);
            imagefill($dst, 0, 0, imagecolorallocate($dst, 0, 0, 0));
            imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($img);
            $ok = imagejpeg($dst, APP_ROOT . '/' . $variant, $quality);
            imagedestroy($dst);
            if (!$ok) return null;
            return $variant;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Download a remote image into storage/uploads/ as thumb_<id>_<hex>.<ext>.
     * Returns the relative path, or null on any failure. The detailed
     * form (fetchToStorageDetailed) also reports WHY it failed, so the
     * avatar retry logic can tell a deterministic 4xx (expired
     * signature — retries can never help) from a transient failure.
     */
    public static function fetchToStorage(string $url, int $boardId): ?string {
        return self::fetchToStorageDetailed($url, $boardId)['path'];
    }

    /** Same download as fetchToStorage, plus the failure kind:
     * 'ok' | 'http4xx' | 'http5xx' | 'timeout' | 'transport'.
     * 'timeout' is a curl timeout (the 15s CURLOPT_TIMEOUT); a
     * 4xx is deterministic for a signed URL (the signature expired). */
    public static function fetchToStorageDetailed(string $url, int $boardId): array {
        if (!filter_var($url, FILTER_VALIDATE_URL)
            || !preg_match('#^https?://#i', $url)) {
            error_log('InsightStudio thumbnail download skipped: invalid URL for board ' . $boardId);
            return ['path' => null, 'kind' => 'transport'];
        }
        $ch = curl_init($url);
        // h10: TikTok CDN (same Akamai family as the video play URLs
        // that 403 from non-TikTok clients) rejects the old generic
        // "InsightStudio/1.0" UA with no Referer. Send a real browser
        // UA + TikTok Referer + image Accept, as the browser does.
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_HTTPHEADER => [
                'User-Agent: Mozilla/5.0 (Linux; Android 13; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36',
                'Referer: https://www.tiktok.com/',
                'Accept: image/avif,image/webp,image/apng,image/*,*/*;q=0.8',
            ],
        ]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $cerr = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            $kind = (str_contains($cerr, 'timed out') || str_contains($cerr, 'timeout')) ? 'timeout' : 'transport';
            error_log('InsightStudio thumbnail download failed for board ' . $boardId . ': HTTP ' . $code . ($cerr !== '' ? ' (' . $cerr . ')' : '') . ' — the CDN may block this host; keeping the grey placeholder.');
            return ['path' => null, 'kind' => $kind];
        }
        if ($code !== 200) {
            $kind = ($code >= 400 && $code < 500) ? 'http4xx' : (($code >= 500) ? 'http5xx' : 'transport');
            error_log('InsightStudio thumbnail download failed for board ' . $boardId . ': HTTP ' . $code . ($cerr !== '' ? ' (' . $cerr . ')' : '') . ' — the CDN may block this host; keeping the grey placeholder.');
            return ['path' => null, 'kind' => $kind];
        }
        $path = self::storeBytes((string)$raw, $boardId);
        return ['path' => $path, 'kind' => $path !== null ? 'ok' : 'transport'];
    }

    /**
     * fix44 (2026-12-08) — download a profile AVATAR with retries.
     * Root cause of the missing feed-rail avatars: the only place a
     * local avatar file is ever created is FetchJobService::runJob,
     * and it called fetchToStorage ONCE (15 s, no retry). When that
     * single attempt failed — a slow/challenge-y CDN, or TikWM
     * returning no avatar_url at all (BBC News, profile 30) — the
     * profile kept only the remote TikTok CDN URL, a signed URL that
     * expires; the rail's <img> then 403s in the browser and
     * onerror="this.remove()" deletes it, leaving the grey silhouette
     * for every reel. Retrying the same URL up to $attempts times
     * (transient blips recover; a deterministic 403 still fails fast
     * per attempt) and letting the caller fall back to a FRESH TikWM
     * URL (ProfileService::backfillMissingAvatars) closes both gaps.
     *
     * fix48 (2026-12-08) — two changes, after the live backfill
     * stored 0/57 in 20 minutes (deploy #37): (1) a deterministic
     * 4xx is NOT retried — an expired signature fails the same way
     * three times, so the old code burned 45 s per dead URL before
     * even asking TikWM for a fresh one; only timeout/5xx/transport
     * failures are retried. (2) When curl is exhausted, yt-dlp gets
     * one attempt at the same URL (YtDlpDownload::downloadImage):
     * this codebase already establishes that TikTok's CDN refuses
     * server-side downloads of direct CDN URLs (HTTP 403) while
     * yt-dlp pulls the same CDN's bytes from the same Render host
     * (725 pool videos), so the avatar gets the transport that is
     * proven to work there. $fetcher is the test seam (legacy
     * fn(string $url): ?string as in fix44, or the detailed
     * fn(string $url): ['path' => ?string, 'kind' => string]);
     * $ytDlpFetcher is fn(string $url): ?string. Production passes
     * none and the real transports run. Returns the stored relative
     * path, or null when every transport failed.
     */
    public static function fetchAvatarToStorage(string $url, int $attempts = 3, ?callable $fetcher = null, ?callable $ytDlpFetcher = null): ?string {
        $attempts = max(1, $attempts);
        $doCurl = $fetcher ?? static fn(string $u): array => self::fetchToStorageDetailed($u, 0);
        $doYt = $ytDlpFetcher ?? static fn(string $u): ?string => YtDlpDownload::downloadImage($u, 0);
        for ($i = 1; $i <= $attempts; $i++) {
            try {
                $res = $doCurl($url);
            } catch (Throwable) {
                $res = null;
            }
            [$stored, $kind] = self::normaliseCurlResult($res);
            if ($stored !== null && $stored !== '') return $stored;
            // A 4xx is deterministic (expired signature) — retrying
            // the same URL cannot help; go straight to yt-dlp.
            if ($kind === 'http4xx') break;
            if ($i < $attempts) error_log('InsightStudio avatar download attempt ' . $i . '/' . $attempts . ' failed — retrying.');
        }
        try {
            $stored = $doYt($url);
        } catch (Throwable) {
            $stored = null;
        }
        if ($stored !== null && $stored !== '') return $stored;
        error_log('InsightStudio avatar download failed after ' . $attempts . ' attempt(s) — keeping the remote URL only.');
        return null;
    }

    // Normalise a curl seam result: the detailed form
    // ['path' => ?string, 'kind' => string], or the legacy fix44
    // form ?string (a string is a stored path; null is a retryable
    // transient failure — the old stubs never reported a kind).
    private static function normaliseCurlResult(mixed $res): array {
        if (is_array($res)) {
            $path = (string)($res['path'] ?? '');
            return [$path !== '' ? $path : null, (string)($res['kind'] ?? 'transport')];
        }
        if (is_string($res) && $res !== '') return [$res, 'ok'];
        return [null, 'transport'];
    }

    /**
     * Extract the TRUE first frame (t=0) of a stored video and store it
     * as the thumbnail. Returns the relative path, or null when ffmpeg
     * is missing, the video is unreadable, or the frame is not a valid
     * image — the caller keeps the actor-cover fallback in that case.
     * $runner is the test seam (same [code, out] shape as
     * VideoDims::defaultRunner); it receives the full shell command and
     * must write the frame PNG to the --output path embedded in it.
     */
    public static function extractFirstFrame(string $videoRelPath, int $boardId, ?callable $runner = null): ?string {
        if (!preg_match(self::VIDEO_RE, $videoRelPath)) return null;
        $full = APP_ROOT . '/' . $videoRelPath;
        if (!is_file($full) || filesize($full) === 0) return null;
        $tmp = sys_get_temp_dir() . '/insight-frame-' . bin2hex(random_bytes(6)) . '.png';
        // -ss 0 BEFORE -i seeks to the first frame (never the ~1s
        // captioned frame); scale caps the width at 800px, same policy
        // as storeBytes. The frame is written to a temp file first so
        // a failed extraction can never leave a partial thumbnail.
        $cmd = 'timeout 30 ffmpeg -v error -y -ss 0 -i ' . escapeshellarg($full)
            . ' -frames:v 1 -vf ' . escapeshellarg("scale='min(800,iw)':-2")
            . ' ' . escapeshellarg($tmp);
        try {
            [$code, $out] = ($runner ?? self::defaultRunner(...))($cmd);
        } catch (Throwable) {
            return null;
        }
        if ($code !== 0 || !is_file($tmp) || filesize($tmp) === 0) {
            if (is_file($tmp)) @unlink($tmp);
            if ($code !== 0) error_log('InsightStudio first-frame extraction failed for board ' . $boardId . ' (ffmpeg exit ' . $code . ') — keeping the actor cover.');
            return null;
        }
        $raw = file_get_contents($tmp);
        @unlink($tmp);
        if ($raw === false) return null;
        return self::storeBytes($raw, $boardId);
    }

    /**
     * Validate image bytes and store them as thumb_<id>_<hex>.<ext>.
     * Downscales huge images so the hero paints fast on first paint:
     * max 800px wide, JPEG quality 80 (photos); PNG/WebP scaled
     * in-format; GIF kept as-is (animation). Returns the relative path,
     * or null when the bytes are not a supported image.
     */
    public static function storeBytes(string $raw, int $boardId): ?string {
        if (strlen($raw) < 1024 || strlen($raw) > 5 * 1024 * 1024) {
            error_log('InsightStudio thumbnail store failed for board ' . $boardId . ': unexpected size ' . strlen($raw) . ' bytes.');
            return null;
        }
        $info = @getimagesizefromstring($raw);
        if ($info === false) {
            error_log('InsightStudio thumbnail store failed for board ' . $boardId . ': response is not a valid image.');
            return null;
        }
        $ext = match ($info['mime'] ?? '') {
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif',
            default => null,
        };
        if ($ext === null) {
            error_log('InsightStudio thumbnail store failed for board ' . $boardId . ': unsupported image type ' . ($info['mime'] ?? '?') . '.');
            return null;
        }
        if ($ext !== 'gif' && function_exists('imagecreatefromstring')) {
            $img = @imagecreatefromstring($raw);
            if ($img !== false) {
                $w = imagesx($img); $h = imagesy($img);
                if ($w > 800) {
                    $nw = 800; $nh = max(1, (int)round($h * 800 / $w));
                    $dst = imagecreatetruecolor($nw, $nh);
                    if ($ext === 'png' || $ext === 'webp') {
                        imagealphablending($dst, false); imagesavealpha($dst, true);
                        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
                    }
                    imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
                    ob_start();
                    $okEnc = $ext === 'jpg' ? imagejpeg($dst, null, 80)
                        : ($ext === 'png' ? imagepng($dst, null, 6) : imagewebp($dst, null, 80));
                    $enc = ob_get_clean();
                    if ($okEnc && is_string($enc) && $enc !== '') $raw = $enc;
                    imagedestroy($dst);
                }
                imagedestroy($img);
            }
        }
        $name = 'thumb_' . $boardId . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $dest = APP_ROOT . '/storage/uploads/' . $name;
        if (file_put_contents($dest, $raw) === false) return null;
        $rel = 'storage/uploads/' . $name;
        // Step 8-thumb: also write the 240px grid variant next to the
        // full cover (best-effort — a failed variant never fails the
        // store; the grid falls back to the full cover). The hero keeps
        // using the full file; the grid + Content tab use the variant.
        try { self::makeSmallVariant($rel); } catch (Throwable) { /* full cover still stored */ }
        // fix246: board hero/poster variant bhi store time par.
        try { self::makeMediumVariant($rel); } catch (Throwable) { /* full cover still stored */ }
        return $rel;
    }

    private static function defaultRunner(string $cmd): array {
        try {
            $out = [];
            $code = 0;
            exec($cmd . ' 2>&1', $out, $code);
            return [$code, implode("\n", $out)];
        } catch (Throwable) {
            return [127, 'exec unavailable'];
        }
    }
}
